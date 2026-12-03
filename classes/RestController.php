<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes under /wp-json/splecheh/v1 for what the admin screens do:
 * see which posts have issues, read a post's issues, run the checks, fix or
 * ignore issues, and edit the ignore, auto-apply and term lists.
 *
 * They authenticate like any REST request (an Application Password from a
 * script or the MCP server) and check the same capabilities as the admin
 * screens: edit_posts to look and to edit the lists, edit_post for the post
 * a route works on, manage_options to run a background batch. Fixes and
 * ignores go through Splecheh_Actions, the code the Details page buttons run.
 *
 * Issues are addressed by their index in the post's saved report, as listed
 * by GET /posts/{id}. A run replaces the report, so read the post again after
 * running a check before fixing anything.
 */
class Splecheh_RestController {

	const NS = 'splecheh/v1';

	/** Filters for GET /posts. */
	const LIST_STATUSES = [ 'issues', 'clean', 'checked', 'unchecked', 'any' ];

	/** How long a post handed out by /interpunction/next is kept from other agents. */
	const CLAIM_SECONDS = 30 * MINUTE_IN_SECONDS;

	/** What an agent doing the interpunction check is asked to do. */
	const AGENT_INSTRUCTIONS = 'You are a professional {language} editor. Fix only the punctuation and capitalization of each sentence; keep every word exactly as it is (no rewording, no spelling changes). Send back only the sentences that need a change, as changes: [{"index": <sentence index>, "fixed": "<the whole corrected sentence>", "explanation": "<short reason>"}]; an empty list means every sentence is correct. Pass the token back unchanged.';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
	}

	public static function register_routes(): void {
		$post  = '/posts/(?P<post_id>\d+)';
		$check = '(?P<check>spellcheck|interpunction)';
		$list  = '/lists/(?P<list>ignore|auto-apply|terms)';

		$routes = [
			'/status'                              => [ 'GET', 'get_status', 'can_view' ],
			'/posts'                               => [ 'GET', 'list_posts', 'can_view' ],
			$post                                  => [ 'GET', 'get_post', 'can_edit_post' ],
			"$post/$check/run"                     => [ 'POST', 'run_check', 'can_edit_post' ],
			"$post/$check/fix"                     => [ 'POST', 'fix', 'can_edit_post' ],
			"$post/$check/ignore"                  => [ 'POST', 'ignore', 'can_edit_post' ],
			"$post/$check/complete"                => [ 'POST', 'mark_complete', 'can_edit_post' ],
			$list                                  => [ 'GET', 'get_list', 'can_view' ],
			"$list/add"                            => [ 'POST', 'add_to_list', 'can_view' ],
			"$list/remove"                         => [ 'POST', 'remove_from_list', 'can_view' ],
			"/background/$check/run"               => [ 'POST', 'run_background', 'can_manage' ],
			'/interpunction/next'                  => [ 'GET', 'next_task', 'can_view' ],
			"$post/interpunction/submit"           => [ 'POST', 'submit_task', 'can_edit_post' ],
		];

		foreach ( $routes as $route => [ $method, $callback, $permission ] ) {
			register_rest_route(
				self::NS,
				$route,
				[
					'methods'             => $method,
					'callback'            => [ self::class, $callback ],
					'permission_callback' => [ self::class, $permission ],
				]
			);
		}
	}

	public static function can_view(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * edit_post for the post; for an ID with no post, edit_posts, so the
	 * route answers 404 rather than 403.
	 */
	public static function can_edit_post( WP_REST_Request $request ): bool {
		$post_id = (int) $request['post_id'];
		if ( ! get_post( $post_id ) ) {
			return current_user_can( 'edit_posts' );
		}
		return current_user_can( 'edit_post', $post_id );
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Settings and totals: what the dashboard widget and the background task
	 * boxes show.
	 */
	public static function get_status(): WP_REST_Response {
		return rest_ensure_response(
			[
				'version'       => SPLECHEH_VERSION,
				'site'          => home_url(),
				'post_types'    => splecheh_get_enabled_post_types(),
				'language'      => Splecheh_SpellCheckReport::get_language(),
				'settings'      => [
					'ignore_shortcodes'                 => splecheh_ignore_shortcodes_enabled(),
					'invalidate_on_version_change'      => splecheh_invalidate_on_version_change_enabled(),
					'whitespace_check'                  => splecheh_whitespace_check_mode(),
					'interpunction_enabled'             => splecheh_interpunction_enabled(),
					'interpunction_requires_clean_spellcheck' => splecheh_interpunction_require_spellcheck_clean_enabled(),
				],
				'spellcheck'    => [
					'summary'    => Splecheh_SpellCheckReport::get_dashboard_summary(),
					'background' => [ 'enabled' => Splecheh_Cron::is_enabled() ] + Splecheh_Cron::get_summary(),
				],
				'interpunction' => [
					'summary'    => Splecheh_InterpunctionReport::get_dashboard_summary(),
					'background' => [ 'enabled' => Splecheh_InterpunctionCron::is_enabled() ] + Splecheh_InterpunctionCron::get_summary(),
				],
			]
		);
	}

	/**
	 * Published posts of the checked post types with their check state.
	 *
	 * Query: check (spellcheck|interpunction, which check "status" filters by),
	 * status (issues|clean|checked|unchecked|any), search, post_type,
	 * per_page (1-200), page.
	 */
	public static function list_posts( WP_REST_Request $request ) {
		$check  = 'interpunction' === $request['check'] ? 'interpunction' : 'spellcheck';
		$status = (string) ( $request['status'] ?? 'issues' );
		if ( ! in_array( $status, self::LIST_STATUSES, true ) ) {
			return self::error( 'splecheh_bad_status', 'status must be one of: ' . implode( ', ', self::LIST_STATUSES ), 400 );
		}

		$types = splecheh_get_enabled_post_types();
		if ( $request['post_type'] ) {
			$types = array_values( array_intersect( $types, [ (string) $request['post_type'] ] ) );
		}
		if ( empty( $types ) ) {
			return rest_ensure_response( [ 'total' => 0, 'pages' => 0, 'posts' => [] ] );
		}

		$prefix   = 'interpunction' === $check ? '_splecheh_interpunction_' : '_splecheh_';
		$checked  = $prefix . 'checked_at';
		$count    = $prefix . 'issue_count';
		$per_page = max( 1, min( 200, (int) ( $request['per_page'] ?: 50 ) ) );

		$args = [
			'post_type'        => $types,
			'post_status'      => 'publish',
			'posts_per_page'   => $per_page,
			'paged'            => max( 1, (int) ( $request['page'] ?: 1 ) ),
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'suppress_filters' => true,
		];

		if ( $request['search'] ) {
			$args['s'] = (string) $request['search'];
		}

		switch ( $status ) {
			case 'issues':
				$args['meta_query'] = [ [ 'key' => $count, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ] ];
				$args['meta_key']   = $count;
				$args['orderby']    = 'meta_value_num';
				break;
			case 'clean':
				$args['meta_query'] = [
					[ 'key' => $checked, 'compare' => 'EXISTS' ],
					[ 'key' => $count, 'value' => 0, 'compare' => '=', 'type' => 'NUMERIC' ],
				];
				break;
			case 'checked':
				$args['meta_query'] = [ [ 'key' => $checked, 'compare' => 'EXISTS' ] ];
				break;
			case 'unchecked':
				$args['meta_query'] = [ [ 'key' => $checked, 'compare' => 'NOT EXISTS' ] ];
				break;
		}

		$query = new WP_Query( $args );

		return rest_ensure_response(
			[
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
				'posts' => array_map( [ self::class, 'post_summary' ], $query->posts ),
			]
		);
	}

	/**
	 * A post's state and every issue of both checks, each with the index the
	 * fix and ignore routes take.
	 */
	public static function get_post( WP_REST_Request $request ) {
		$post = get_post( (int) $request['post_id'] );
		if ( ! $post ) {
			return self::error( 'splecheh_post_not_found', __( 'Post not found.', 'splecheh' ), 404 );
		}

		$data = self::post_summary( $post );

		$report = Splecheh_SpellCheckReport::get_report( $post->ID );
		$data['spellcheck']['issues'] = $report ? self::spell_issues( $report ) : null;
		$data['spellcheck']['ignored_in_post'] = array_values( array_filter( (array) get_post_meta( $post->ID, '_splecheh_ignored_words', true ) ) );

		$report = Splecheh_InterpunctionReport::get_report( $post->ID );
		$data['interpunction']['issues'] = $report ? self::interpunction_issues( $report ) : null;
		$data['interpunction']['ignored_in_post'] = array_values( array_filter( (array) get_post_meta( $post->ID, '_splecheh_interpunction_ignored_sentences', true ) ) );
		if ( $report && isset( $report['chunks_total'] ) ) {
			$data['interpunction']['chunks'] = [
				'processed' => (int) ( $report['chunks_processed'] ?? 0 ),
				'total'     => (int) $report['chunks_total'],
			];
		}

		return rest_ensure_response( $data );
	}

	/**
	 * Runs the check on the post now, as the Re-run button does, and returns
	 * the new issues. The interpunction check calls the configured LLM backend
	 * and can take minutes on a long post.
	 */
	public static function run_check( WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];
		if ( ! get_post( $post_id ) ) {
			return self::error( 'splecheh_post_not_found', __( 'Post not found.', 'splecheh' ), 404 );
		}

		if ( 'interpunction' === $request['check'] ) {
			if ( ! splecheh_interpunction_enabled() ) {
				return self::interpunction_off();
			}
			$result = splecheh_run_interpunction_check_for_post( $post_id );
			$report = Splecheh_InterpunctionReport::get_report( $post_id );
			if ( is_wp_error( $result ) ) {
				// A run that fails partway still saves the chunks that succeeded.
				return self::error(
					$result->get_error_code(),
					$result->get_error_message(),
					422,
					$report ? [ 'chunks_processed' => $report['chunks_processed'] ?? null, 'chunks_total' => $report['chunks_total'] ?? null ] : []
				);
			}
			return rest_ensure_response(
				[
					'post_id' => $post_id,
					'issues'  => self::interpunction_issues( $result ),
				]
			);
		}

		$result = splecheh_run_spellcheck_for_post( $post_id );
		if ( is_wp_error( $result ) ) {
			$docs = (string) ( $result->get_error_data( 'missing_wordlist' )['docs_url'] ?? '' );
			return self::error( $result->get_error_code(), $result->get_error_message(), 422, $docs ? [ 'docs_url' => $docs ] : [] );
		}

		return rest_ensure_response(
			[
				'post_id' => $post_id,
				'issues'  => self::spell_issues( $result ),
			]
		);
	}

	/**
	 * Body: items [{index, replacement}] for spellcheck, [{index, fixed}] for
	 * interpunction (the replacement defaults to the first suggestion / the
	 * suggested sentence when left out). Spellcheck also takes
	 * everywhere: true, the "Fix everywhere" button: every occurrence in the
	 * post, and the pair goes to the language's auto-apply list.
	 */
	public static function fix( WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];
		$items   = $request['items'];
		if ( ! is_array( $items ) ) {
			return self::error( 'splecheh_invalid_request', 'items must be a list of {index, ...}.', 400 );
		}

		if ( 'interpunction' === $request['check'] ) {
			if ( ! splecheh_interpunction_enabled() ) {
				return self::interpunction_off();
			}
			$report = Splecheh_InterpunctionReport::get_report( $post_id );
			$items  = self::fill_defaults( $items, 'fixed', static fn( $i ) => $report['issues'][ $i ]['fixed'] ?? '' );
			return self::respond( Splecheh_Actions::interpunction_fix( $post_id, $items ) );
		}

		$report = Splecheh_SpellCheckReport::get_report( $post_id );
		$items  = self::fill_defaults( $items, 'replacement', static fn( $i ) => $report['errors'][ $i ]['suggestions'][0] ?? '' );

		return self::respond(
			$request['everywhere']
				? Splecheh_Actions::spell_fix_everywhere( $post_id, $items )
				: Splecheh_Actions::spell_fix( $post_id, $items )
		);
	}

	/**
	 * Body: indices [int]. Spellcheck also takes scope: "post" (default, this
	 * post only) or "language" (the global ignore list of the post's language).
	 */
	public static function ignore( WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];
		$indices = $request['indices'];
		if ( ! is_array( $indices ) ) {
			return self::error( 'splecheh_invalid_request', 'indices must be a list of issue indexes.', 400 );
		}

		if ( 'interpunction' === $request['check'] ) {
			return self::respond( Splecheh_Actions::interpunction_ignore_in_post( $post_id, $indices ) );
		}

		return self::respond(
			'language' === $request['scope']
				? Splecheh_Actions::spell_ignore_always( $post_id, $indices )
				: Splecheh_Actions::spell_ignore_in_post( $post_id, $indices )
		);
	}

	/**
	 * "Mark complete": resolves every issue left, so the post counts as
	 * reviewed.
	 */
	public static function mark_complete( WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];

		if ( 'interpunction' === $request['check'] ) {
			if ( ! splecheh_interpunction_enabled() ) {
				return self::interpunction_off();
			}
			$report = Splecheh_InterpunctionReport::mark_complete( $post_id );
			$what   = 'interpunction';
		} else {
			$report = Splecheh_SpellCheckReport::mark_complete( $post_id );
			$what   = 'spellcheck';
		}

		if ( is_wp_error( $report ) ) {
			return self::error( $report->get_error_code(), $report->get_error_message(), 404 );
		}

		Splecheh_Logs::addLog( $what, "Marked {$what} complete for post {$post_id}", [] );

		return rest_ensure_response( [ 'post_id' => $post_id, 'unresolved_count' => 0 ] );
	}

	/**
	 * A list by language: the ignore list (words), the auto-apply list
	 * (word => replacement) or the term ignore list. Query: language
	 * (optional; all languages when left out).
	 */
	public static function get_list( WP_REST_Request $request ) {
		$all = self::list_all( (string) $request['list'] );

		if ( $request['language'] ) {
			$language = (string) $request['language'];
			return rest_ensure_response( [ $language => $all[ $language ] ?? [] ] );
		}

		return rest_ensure_response( $all );
	}

	/**
	 * Body: language, and word (ignore), word + replacement (auto-apply) or
	 * term (terms).
	 */
	public static function add_to_list( WP_REST_Request $request ) {
		$list     = (string) $request['list'];
		$language = self::language( $request );
		$value    = trim( (string) ( 'terms' === $list ? $request['term'] : $request['word'] ) );
		if ( is_wp_error( $language ) ) {
			return $language;
		}
		if ( '' === $value ) {
			return self::error( 'splecheh_invalid_request', 'terms' === $list ? 'term is required.' : 'word is required.', 400 );
		}

		switch ( $list ) {
			case 'ignore':
				Splecheh_IgnoreList::add_word( $language, $value );
				break;
			case 'auto-apply':
				$replacement = trim( (string) $request['replacement'] );
				if ( '' === $replacement ) {
					return self::error( 'splecheh_invalid_request', 'replacement is required.', 400 );
				}
				Splecheh_AutoApplyList::add_pair( $language, $value, $replacement );
				break;
			case 'terms':
				Splecheh_TermIgnoreList::add_term( $language, $value );
				break;
		}

		return rest_ensure_response( [ $language => self::list_all( $list )[ $language ] ?? [] ] );
	}

	/**
	 * Body: language, and word (ignore, auto-apply) or term (terms).
	 */
	public static function remove_from_list( WP_REST_Request $request ) {
		$list     = (string) $request['list'];
		$language = self::language( $request );
		$value    = (string) ( 'terms' === $list ? $request['term'] : $request['word'] );
		if ( is_wp_error( $language ) ) {
			return $language;
		}

		switch ( $list ) {
			case 'ignore':
				Splecheh_IgnoreList::remove_word( $language, $value );
				break;
			case 'auto-apply':
				Splecheh_AutoApplyList::remove_word( $language, $value );
				break;
			case 'terms':
				Splecheh_TermIgnoreList::remove_term( $language, $value );
				break;
		}

		return rest_ensure_response( [ $language => self::list_all( $list )[ $language ] ?? [] ] );
	}

	/**
	 * Runs one background batch now (the "Run now" button) and returns the
	 * task's summary.
	 */
	public static function run_background( WP_REST_Request $request ) {
		if ( 'interpunction' === $request['check'] ) {
			if ( ! splecheh_interpunction_enabled() ) {
				return self::interpunction_off();
			}
			Splecheh_InterpunctionCron::run_batch();
			return rest_ensure_response( Splecheh_InterpunctionCron::get_summary() );
		}

		Splecheh_Cron::run_batch();
		return rest_ensure_response( Splecheh_Cron::get_summary() );
	}

	/**
	 * Hands an agent the next post to check for interpunction: its sentences,
	 * numbered, the instructions, and a token that ties the answer to this
	 * version of the post. The post is then kept from other agents for 30
	 * minutes (or until submitted).
	 *
	 * Query: post_id (optional: that post instead of the next one in the
	 * queue). The queue is the background task's: posts never checked or
	 * outdated, with a clean Spell Check when that is required, oldest first.
	 */
	public static function next_task( WP_REST_Request $request ) {
		if ( ! splecheh_interpunction_enabled() ) {
			return self::interpunction_off();
		}

		$post_id = (int) $request['post_id'];

		if ( $post_id ) {
			if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				return self::error( 'splecheh_post_not_found', __( 'Post not found.', 'splecheh' ), 404 );
			}
			if ( splecheh_interpunction_require_spellcheck_clean_enabled() && ! Splecheh_SpellCheckReport::is_clean( $post_id ) ) {
				return self::error( 'spellcheck_not_clean', __( 'Spell Check must be up to date with zero unresolved issues before Interpunction Check can run for this post.', 'splecheh' ), 409 );
			}
		} else {
			foreach ( Splecheh_InterpunctionCron::next_posts( 50 ) as $candidate ) {
				if ( ! get_transient( self::claim_key( $candidate ) ) && current_user_can( 'edit_post', $candidate ) ) {
					$post_id = $candidate;
					break;
				}
			}
			if ( ! $post_id ) {
				return rest_ensure_response( [ 'post_id' => null, 'pending' => Splecheh_InterpunctionCron::pending_count(), 'message' => 'No post is waiting for an interpunction check.' ] );
			}
		}

		$post      = get_post( $post_id );
		$language  = splecheh_get_language_code( $post_id );
		$sentences = Splecheh_InterpunctionReport::split_content_into_sentences( $post->post_content, splecheh_ignore_shortcodes_enabled() );

		set_transient( self::claim_key( $post_id ), get_current_user_id(), self::CLAIM_SECONDS );

		$numbered = [];
		foreach ( $sentences as $index => $text ) {
			$numbered[] = [ 'index' => $index, 'text' => $text ];
		}

		return rest_ensure_response(
			[
				'post_id'      => $post_id,
				'title'        => get_the_title( $post ),
				'language'     => $language,
				'link'         => get_permalink( $post ),
				'token'        => self::task_token( $sentences ),
				'instructions' => str_replace( '{language}', $language, self::AGENT_INSTRUCTIONS ),
				'sentences'    => $numbered,
				'pending'      => Splecheh_InterpunctionCron::pending_count(),
			]
		);
	}

	/**
	 * An agent's answer to /interpunction/next. Body: token (as handed out),
	 * changes [{index, fixed, explanation}] (only the sentences that need a
	 * fix; empty when all are fine), model (optional: who checked, kept in the
	 * report). Saves the report as a run would; the issues then wait on the
	 * Interpunction Details page (or fix_issues) like any others. Answers 409
	 * when the post changed after the task was handed out.
	 */
	public static function submit_task( WP_REST_Request $request ) {
		if ( ! splecheh_interpunction_enabled() ) {
			return self::interpunction_off();
		}

		$post_id = (int) $request['post_id'];
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return self::error( 'splecheh_post_not_found', __( 'Post not found.', 'splecheh' ), 404 );
		}

		$changes = $request['changes'] ?? [];
		if ( ! is_array( $changes ) ) {
			return self::error( 'splecheh_invalid_request', 'changes must be a list of {index, fixed, explanation}.', 400 );
		}

		$sentences = Splecheh_InterpunctionReport::split_content_into_sentences( $post->post_content, splecheh_ignore_shortcodes_enabled() );
		if ( ! hash_equals( self::task_token( $sentences ), (string) $request['token'] ) ) {
			return self::error( 'splecheh_post_changed', 'The post changed after this task was handed out (or the token is wrong). Get the task again.', 409 );
		}

		$model  = sanitize_text_field( (string) ( $request['model'] ?: 'agent' ) );
		$report = Splecheh_InterpunctionReport::save_external( $post_id, $changes, $model );
		if ( is_wp_error( $report ) ) {
			return self::error( $report->get_error_code(), $report->get_error_message(), 'invalid_index' === $report->get_error_code() ? 400 : 500 );
		}

		delete_transient( self::claim_key( $post_id ) );
		Splecheh_Logs::addLog( 'interpunction', "Interpunction check for post {$post_id} submitted by an agent ({$model})", [ 'issues' => count( $report['issues'] ) ] );

		return rest_ensure_response(
			[
				'post_id' => $post_id,
				'issues'  => self::interpunction_issues( $report ),
				'pending' => Splecheh_InterpunctionCron::pending_count(),
			]
		);
	}

	private static function claim_key( int $post_id ): string {
		return 'splecheh_agent_claim_' . $post_id;
	}

	/**
	 * Identifies the sentences a task was made from, so an answer to an older
	 * version of the post is refused rather than matched to the wrong sentences.
	 */
	private static function task_token( array $sentences ): string {
		return substr( hash( 'sha256', wp_json_encode( $sentences ) . '|' . wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * One post's line in a listing: where it is and how both checks stand.
	 */
	private static function post_summary( WP_Post $post ): array {
		$check_version = splecheh_invalidate_on_version_change_enabled();
		$state         = static function ( string $prefix ) use ( $post, $check_version ): array {
			$checked_at = (string) get_post_meta( $post->ID, $prefix . 'checked_at', true );
			if ( '' === $checked_at ) {
				return [ 'checked_at' => null, 'issue_count' => null, 'outdated' => null ];
			}
			$version = get_post_meta( $post->ID, $prefix . 'version', true );
			return [
				'checked_at'  => $checked_at,
				'issue_count' => (int) get_post_meta( $post->ID, $prefix . 'issue_count', true ),
				'outdated'    => Splecheh_SpellCheckReport::is_outdated( $checked_at, $post->post_modified_gmt, '' !== $version ? (string) $version : null, $check_version ),
			];
		};

		return [
			'id'            => $post->ID,
			'title'         => get_the_title( $post ),
			'type'          => $post->post_type,
			'language'      => splecheh_get_language_code( $post->ID ),
			'link'          => get_permalink( $post ),
			'edit_link'     => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
			'modified_gmt'  => $post->post_modified_gmt,
			'spellcheck'    => $state( '_splecheh_' ),
			'interpunction' => $state( '_splecheh_interpunction_' ),
		];
	}

	private static function spell_issues( array $report ): array {
		$issues = [];
		foreach ( (array) ( $report['errors'] ?? [] ) as $index => $error ) {
			$issues[] = [
				'index'       => $index,
				'word'        => $error['word'],
				'whitespace'  => Splecheh_SpellCheckReport::is_whitespace_error( $error ),
				'suggestions' => array_values( (array) ( $error['suggestions'] ?? [] ) ),
				'excerpt'     => (string) ( $error['excerpt'] ?? '' ),
				'resolved'    => ! empty( $error['resolved'] ),
				'fixed_to'    => $error['fixed_to'] ?? null,
			];
		}
		return $issues;
	}

	private static function interpunction_issues( array $report ): array {
		$issues = [];
		foreach ( (array) ( $report['issues'] ?? [] ) as $index => $issue ) {
			$issues[] = [
				'index'       => $index,
				'original'    => $issue['original'],
				'fixed'       => $issue['fixed'],
				'explanation' => (string) ( $issue['explanation'] ?? '' ),
				'resolved'    => ! empty( $issue['resolved'] ),
			];
		}
		return $issues;
	}

	/**
	 * Gives each item without a $key the report's own suggestion for it.
	 */
	private static function fill_defaults( array $items, string $key, callable $suggestion ): array {
		foreach ( $items as &$item ) {
			if ( ! is_array( $item ) ) {
				$item = [ 'index' => $item ];
			}
			if ( ! isset( $item[ $key ] ) || '' === trim( (string) $item[ $key ] ) ) {
				$item[ $key ] = isset( $item['index'] ) ? $suggestion( (int) $item['index'] ) : '';
			}
		}
		unset( $item );
		return $items;
	}

	private static function list_all( string $list ): array {
		switch ( $list ) {
			case 'auto-apply':
				return Splecheh_AutoApplyList::get_all();
			case 'terms':
				return Splecheh_TermIgnoreList::get_all();
			default:
				return Splecheh_IgnoreList::get_all();
		}
	}

	/**
	 * @return string|WP_Error
	 */
	private static function language( WP_REST_Request $request ) {
		$language = trim( (string) $request['language'] );
		if ( ! preg_match( '/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $language ) ) {
			return self::error( 'splecheh_bad_language', 'language must be a language code such as "lv" or "en_US".', 400 );
		}
		return $language;
	}

	/**
	 * @param array|WP_Error $result
	 */
	private static function respond( $result ) {
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	private static function interpunction_off(): WP_Error {
		return self::error( 'splecheh_interpunction_disabled', __( 'Interpunction Check is turned off in the Splecheh settings.', 'splecheh' ), 403 );
	}

	private static function error( string $code, string $message, int $status, array $data = [] ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => $status ] + $data );
	}
}
