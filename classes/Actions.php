<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Details pages' buttons do to a post — fix, fix everywhere, ignore —
 * without the request around it.
 *
 * The admin-ajax handlers in splecheh.php and the REST routes
 * (Splecheh_RestController) both call these, so a fix made through the API runs
 * exactly the code a click on the button runs. Each method takes values that
 * are already unslashed, returns the result array, and returns a WP_Error
 * (with an HTTP status in its data) when the request cannot be carried out.
 *
 * Callers check the capability (edit_post for the post) first.
 */
class Splecheh_Actions {

	/**
	 * Fixes spell check issues in a post: each item is {index, replacement},
	 * index into the saved report's errors.
	 *
	 * @return array{fixed: int, unapplied: int[], unresolved_count: int}|WP_Error
	 */
	public static function spell_fix( int $post_id, array $items ) {
		$context = self::context( $post_id, $items, 'spellcheck' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		[ $post, $report ] = $context;

		$content   = $post->post_content;
		$applied   = [];
		$unapplied = [];

		foreach ( $items as $item ) {
			$index       = isset( $item['index'] ) ? absint( $item['index'] ) : -1;
			$replacement = isset( $item['replacement'] ) ? sanitize_text_field( (string) $item['replacement'] ) : '';

			if ( $replacement === '' || ! isset( $report['errors'][ $index ] ) || ! empty( $report['errors'][ $index ]['resolved'] ) ) {
				continue;
			}

			$error   = $report['errors'][ $index ];
			$updated = Splecheh_SpellCheckReport::is_whitespace_error( $error )
				? Splecheh_SpellCheckReport::replace_whitespace_run( $content, $error['word'], $replacement )
				: Splecheh_SpellCheckReport::replace_occurrence( $content, $error['word'], $error['excerpt'], $replacement );

			// Not in the content any more (post edited since the check) — leave the issue
			// open and report it, rather than marking a fix that never reached the post.
			if ( $updated === null ) {
				$unapplied[] = $index;
				Splecheh_Logs::addLog(
					'spellcheck',
					"Fix not applied in post {$post_id}: text no longer found in the content",
					[ 'word' => $error['word'] ]
				);
				continue;
			}

			$content           = $updated;
			$applied[ $index ] = $replacement;
		}

		if ( ! empty( $applied ) ) {
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => wp_slash( $content ),
				]
			);

			foreach ( Splecheh_SpellCheckReport::find_unapplied_fixes( $post_id, $applied ) as $index ) {
				unset( $applied[ $index ] );
				$unapplied[] = $index;
				Splecheh_Logs::addLog(
					'spellcheck',
					"Fix did not survive saving post {$post_id}: text missing from the stored content",
					[ 'index' => $index ]
				);
			}
		}

		foreach ( $applied as $index => $replacement ) {
			$report['errors'][ $index ]['resolved'] = true;
			$report['errors'][ $index ]['fixed_to'] = $replacement;
		}

		$fixed = count( $applied );

		if ( $fixed > 0 ) {
			Splecheh_SpellCheckReport::update_report( $post_id, $report );
			Splecheh_Logs::addLog( 'spellcheck', "Fixed {$fixed} word(s) in post {$post_id}", [] );
		}

		return [
			'fixed'            => $fixed,
			'unapplied'        => array_values( $unapplied ),
			'unresolved_count' => Splecheh_SpellCheckReport::count_unresolved( $post_id ),
		];
	}

	/**
	 * "Fix everywhere in {language}": like spell_fix(), but replaces every
	 * occurrence of the word in the post and adds word → replacement to the
	 * language's auto-apply list, so later checks of any post fix it on their own.
	 * Whitespace issues are skipped: they are not a word pair worth learning.
	 *
	 * @return array{fixed: int, unresolved_count: int}|WP_Error
	 */
	public static function spell_fix_everywhere( int $post_id, array $items ) {
		$context = self::context( $post_id, $items, 'spellcheck' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		[ $post, $report ] = $context;

		$language = splecheh_get_language_code( $post_id );
		$content  = $post->post_content;
		$fixed    = 0;

		foreach ( $items as $item ) {
			$index       = isset( $item['index'] ) ? absint( $item['index'] ) : -1;
			$replacement = isset( $item['replacement'] ) ? sanitize_text_field( (string) $item['replacement'] ) : '';

			if ( $replacement === '' || ! isset( $report['errors'][ $index ] ) || ! empty( $report['errors'][ $index ]['resolved'] ) ) {
				continue;
			}

			$error = $report['errors'][ $index ];

			if ( Splecheh_SpellCheckReport::is_whitespace_error( $error ) ) {
				continue;
			}

			Splecheh_AutoApplyList::add_pair( $language, $error['word'], $replacement );
			$content = Splecheh_SpellCheckReport::replace_all_occurrences( $content, $error['word'], $replacement );

			$report['errors'][ $index ]['resolved'] = true;
			$report['errors'][ $index ]['fixed_to'] = $replacement;
			$fixed++;

			Splecheh_Logs::addAutoApplyLog(
				sprintf( 'Added to auto-apply list and fixed in post %d: "%s" → "%s"', $post_id, $error['word'], $replacement ),
				[ 'language' => $language ]
			);
		}

		if ( $fixed > 0 ) {
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => wp_slash( $content ),
				]
			);
			Splecheh_SpellCheckReport::update_report( $post_id, $report );
			Splecheh_Logs::addLog( 'spellcheck', "Fixed {$fixed} word(s) everywhere in post {$post_id} (auto-apply list, {$language})", [] );
		}

		return [
			'fixed'            => $fixed,
			'unresolved_count' => Splecheh_SpellCheckReport::count_unresolved( $post_id ),
		];
	}

	/**
	 * Ignores spell check issues in this post only (the post's ignored words).
	 *
	 * @param int[] $indices Indexes into the saved report's errors.
	 * @return array{ignored: int, unresolved_count: int}|WP_Error
	 */
	public static function spell_ignore_in_post( int $post_id, array $indices ) {
		$context = self::context( $post_id, $indices, 'spellcheck' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$report = $context[1];

		$ignored_words = (array) get_post_meta( $post_id, '_splecheh_ignored_words', true );
		$count         = 0;

		foreach ( $indices as $index ) {
			$index = absint( $index );
			if ( ! isset( $report['errors'][ $index ] ) || ! empty( $report['errors'][ $index ]['resolved'] ) ) {
				continue;
			}

			$word = mb_strtolower( $report['errors'][ $index ]['word'] );
			if ( ! in_array( $word, $ignored_words, true ) ) {
				$ignored_words[] = $word;
			}
			$report['errors'][ $index ]['resolved'] = true;
			$count++;
		}

		if ( $count > 0 ) {
			update_post_meta( $post_id, '_splecheh_ignored_words', $ignored_words );
			Splecheh_SpellCheckReport::update_report( $post_id, $report );
		}

		return [
			'ignored'          => $count,
			'unresolved_count' => Splecheh_SpellCheckReport::count_unresolved( $post_id ),
		];
	}

	/**
	 * Ignores spell check issues in every post of the post's language (the global
	 * ignore list). Whitespace issues are skipped.
	 *
	 * @param int[] $indices Indexes into the saved report's errors.
	 * @return array{ignored: int, unresolved_count: int}|WP_Error
	 */
	public static function spell_ignore_always( int $post_id, array $indices ) {
		$context = self::context( $post_id, $indices, 'spellcheck' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$report = $context[1];

		$language = splecheh_get_language_code( $post_id );
		$count    = 0;

		foreach ( $indices as $index ) {
			$index = absint( $index );
			if ( ! isset( $report['errors'][ $index ] ) || ! empty( $report['errors'][ $index ]['resolved'] ) ) {
				continue;
			}

			if ( Splecheh_SpellCheckReport::is_whitespace_error( $report['errors'][ $index ] ) ) {
				continue;
			}

			Splecheh_IgnoreList::add_word( $language, $report['errors'][ $index ]['word'] );
			$report['errors'][ $index ]['resolved'] = true;
			$count++;
		}

		if ( $count > 0 ) {
			Splecheh_SpellCheckReport::update_report( $post_id, $report );
		}

		return [
			'ignored'          => $count,
			'unresolved_count' => Splecheh_SpellCheckReport::count_unresolved( $post_id ),
		];
	}

	/**
	 * Applies interpunction fixes: each item is {index, fixed}, index into the
	 * saved report's issues, fixed the sentence to write. A post that has a spell
	 * check is checked again afterwards (see
	 * splecheh_refresh_spellcheck_after_interpunction_fix()).
	 *
	 * @return array{fixed: int, unapplied: int[], unresolved_count: int, spellcheck: array}|WP_Error
	 */
	public static function interpunction_fix( int $post_id, array $items ) {
		$context = self::context( $post_id, $items, 'interpunction' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		[ $post, $report ] = $context;

		$content    = $post->post_content;
		$applied    = [];
		$unapplied  = [];
		$spellcheck = [ 'ran' => false, 'issues' => 0, 'error' => '' ];

		foreach ( $items as $item ) {
			$index      = isset( $item['index'] ) ? absint( $item['index'] ) : -1;
			$fixed_text = isset( $item['fixed'] ) ? sanitize_textarea_field( (string) $item['fixed'] ) : '';

			if ( $fixed_text === '' || ! isset( $report['issues'][ $index ] ) || ! empty( $report['issues'][ $index ]['resolved'] ) ) {
				continue;
			}

			$issue   = $report['issues'][ $index ];
			$updated = Splecheh_InterpunctionReport::apply_fix( $content, $issue['original'], $fixed_text );

			// The sentence isn't in the content any more (edited since the check, or broken
			// up by inline markup). Leave the issue unresolved and say so, rather than
			// reporting a fix that never reached the post.
			if ( $updated === null ) {
				$unapplied[] = $index;
				Splecheh_Logs::addLog(
					'interpunction',
					"Fix not applied in post {$post_id}: sentence no longer found in the content",
					[ 'original' => $issue['original'] ]
				);
				continue;
			}

			$content           = $updated;
			$applied[ $index ] = $fixed_text;
		}

		if ( ! empty( $applied ) ) {
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => wp_slash( $content ),
				]
			);

			// Trust the saved post, not our own string replacement: drop anything that
			// didn't survive the write (kses, another plugin's content filter).
			foreach ( Splecheh_SpellCheckReport::find_unapplied_fixes( $post_id, $applied ) as $index ) {
				unset( $applied[ $index ] );
				$unapplied[] = $index;
				Splecheh_Logs::addLog(
					'interpunction',
					"Fix did not survive saving post {$post_id}: text missing from the stored content",
					[ 'index' => $index ]
				);
			}
		}

		foreach ( $applied as $index => $fixed_text ) {
			$report['issues'][ $index ]['resolved'] = true;
			$report['issues'][ $index ]['fixed']    = $fixed_text;
		}

		$fixed = count( $applied );

		if ( $fixed > 0 ) {
			Splecheh_InterpunctionReport::update_report( $post_id, $report );
			Splecheh_Logs::addLog( 'interpunction', "Fixed {$fixed} sentence(s) in post {$post_id}", [] );

			$spellcheck = splecheh_refresh_spellcheck_after_interpunction_fix( $post_id );
		}

		return [
			'fixed'            => $fixed,
			'unapplied'        => array_values( $unapplied ),
			'unresolved_count' => Splecheh_InterpunctionReport::count_unresolved( $post_id ),
			'spellcheck'       => $spellcheck,
		];
	}

	/**
	 * Ignores interpunction issues in this post (the post's ignored sentences).
	 *
	 * @param int[] $indices Indexes into the saved report's issues.
	 * @return array{ignored: int, unresolved_count: int}|WP_Error
	 */
	public static function interpunction_ignore_in_post( int $post_id, array $indices ) {
		$context = self::context( $post_id, $indices, 'interpunction' );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$report = $context[1];

		$ignored_sentences = (array) get_post_meta( $post_id, '_splecheh_interpunction_ignored_sentences', true );
		$count             = 0;

		foreach ( $indices as $index ) {
			$index = absint( $index );
			if ( ! isset( $report['issues'][ $index ] ) || ! empty( $report['issues'][ $index ]['resolved'] ) ) {
				continue;
			}

			$original = $report['issues'][ $index ]['original'];
			if ( ! in_array( $original, $ignored_sentences, true ) ) {
				$ignored_sentences[] = $original;
			}
			$report['issues'][ $index ]['resolved'] = true;
			$count++;
		}

		if ( $count > 0 ) {
			update_post_meta( $post_id, '_splecheh_interpunction_ignored_sentences', $ignored_sentences );
			Splecheh_InterpunctionReport::update_report( $post_id, $report );
		}

		return [
			'ignored'          => $count,
			'unresolved_count' => Splecheh_InterpunctionReport::count_unresolved( $post_id ),
		];
	}

	/**
	 * The post and its saved report, or the error the request gets.
	 *
	 * @param array  $items The items/indices of the request; empty is an error.
	 * @param string $check "spellcheck" or "interpunction".
	 * @return array{0: WP_Post, 1: array}|WP_Error
	 */
	private static function context( int $post_id, array $items, string $check ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return new WP_Error( 'splecheh_post_not_found', __( 'Post not found.', 'splecheh' ), [ 'status' => 404 ] );
		}

		$report = 'interpunction' === $check
			? Splecheh_InterpunctionReport::get_report( $post_id )
			: Splecheh_SpellCheckReport::get_report( $post_id );
		if ( ! $report ) {
			return new WP_Error( 'splecheh_no_report', __( 'Report not found.', 'splecheh' ), [ 'status' => 404 ] );
		}

		if ( empty( $items ) ) {
			return new WP_Error( 'splecheh_invalid_request', __( 'Invalid request.', 'splecheh' ), [ 'status' => 400 ] );
		}

		return [ $post, $report ];
	}
}
