<?php

use Lauzis\WpPackages\I18n\Language;

/**
 * Which language a post is checked in.
 *
 * The translation plugin's answer for the post (Polylang or WPML, through the
 * shared Language class), else the language chosen in Splecheh's settings,
 * else the site locale. Not the request's language: checks run from cron, REST
 * and the MCP, where the request has no language worth asking.
 */
class Splecheh_PostLanguage {

	public static function code( int $post_id ): string {
		if ( $post_id > 0 && class_exists( Language::class ) ) {
			$lang = Language::for_post( $post_id, false );

			if ( '' !== $lang ) {
				return $lang;
			}
		}

		return Splecheh_SpellCheckReport::get_language();
	}
}
