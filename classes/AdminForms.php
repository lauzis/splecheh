<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plain-form posts of the Ignore List, Auto-Apply List and Logs pages.
 *
 * They are handled on admin_init, before WordPress prints the admin header.
 * Inside the page callback (where they used to be) the header is already
 * out, so the redirect after saving could not happen and the page was left
 * blank. After handling, the editor goes back to the same page with a
 * notice saying what changed.
 */
class Splecheh_AdminForms {

	/** Query argument carrying the notice after the redirect. */
	public const NOTICE_ARG = 'splecheh_notice';

	/** Query argument carrying the word the notice is about. */
	public const WORD_ARG = 'splecheh_word';

	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'handle' ] );
	}

	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_GET['page'] ) ) {
			return;
		}

		$page = sanitize_key( wp_unslash( $_GET['page'] ) );

		if ( ! in_array( $page, [ 'splecheh-ignore-list', 'splecheh-auto-apply-list', 'splecheh-logs' ], true ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$language = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';
		$word     = isset( $_POST['word'] ) ? sanitize_text_field( wp_unslash( $_POST['word'] ) ) : '';
		$notice   = '';

		if ( 'splecheh-ignore-list' === $page ) {
			if ( isset( $_POST['splecheh_add_ignored'] ) && check_admin_referer( 'splecheh_add_ignored' ) ) {
				$notice = 'not_added';
				if ( '' !== $language && '' !== $word ) {
					Splecheh_IgnoreList::add_word( $language, $word );
					$notice = 'added';
				}
			} elseif ( isset( $_POST['splecheh_remove_ignored'] ) && check_admin_referer( 'splecheh_remove_ignored' ) ) {
				if ( '' !== $language && '' !== $word ) {
					Splecheh_IgnoreList::remove_word( $language, $word );
					$notice = 'removed';
				}
			}
		} elseif ( 'splecheh-auto-apply-list' === $page ) {
			$replacement = isset( $_POST['replacement'] ) ? sanitize_text_field( wp_unslash( $_POST['replacement'] ) ) : '';
			if ( isset( $_POST['splecheh_add_auto_apply'] ) && check_admin_referer( 'splecheh_add_auto_apply' ) ) {
				$notice = 'not_added';
				if ( '' !== $language && '' !== $word && '' !== $replacement ) {
					Splecheh_AutoApplyList::add_pair( $language, $word, $replacement );
					$notice = 'added';
				}
			} elseif ( isset( $_POST['splecheh_remove_auto_apply'] ) && check_admin_referer( 'splecheh_remove_auto_apply' ) ) {
				if ( '' !== $language && '' !== $word ) {
					Splecheh_AutoApplyList::remove_word( $language, $word );
					$notice = 'removed';
				}
			}
		} elseif ( isset( $_POST['splecheh_clear_logs'] ) && check_admin_referer( 'splecheh_clear_logs' ) ) {
			Splecheh_Logs::clearLogs();
			$notice = 'cleared';
		}

		if ( '' === $notice ) {
			return;
		}

		$args = [ self::NOTICE_ARG => $notice ];
		if ( '' !== $word && 'cleared' !== $notice ) {
			$args[ self::WORD_ARG ] = rawurlencode( $word );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}

	/**
	 * The notice for the redirect that brought the editor here, if any.
	 */
	public static function render_notice(): void {
		$notice = isset( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';
		$word   = isset( $_GET[ self::WORD_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::WORD_ARG ] ) ) : '';

		$messages = [
			/* translators: %s: the word or phrase. */
			'added'     => [ 'success', __( '"%s" added.', 'splecheh' ) ],
			/* translators: %s: the word or phrase. */
			'removed'   => [ 'success', __( '"%s" removed.', 'splecheh' ) ],
			'not_added' => [ 'error', __( 'Nothing added: fill in every field.', 'splecheh' ) ],
			'cleared'   => [ 'success', __( 'All log files deleted.', 'splecheh' ) ],
		];

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		[ $type, $text ] = $messages[ $notice ];
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( false !== strpos( $text, '%s' ) ? sprintf( $text, $word ) : $text )
		);
	}
}
