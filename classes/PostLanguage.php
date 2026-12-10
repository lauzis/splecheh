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

	/**
	 * The language picked in the admin's language filter (Polylang's "Show
	 * all languages" menu in the admin bar, WPML's switcher), or '' when every
	 * language is shown or the site has no translation plugin.
	 *
	 * Not Language::current(): that falls back to the locale, which in the
	 * admin is the editor's own interface language, not a filter.
	 */
	public static function admin_filter(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			$code = pll_current_language();

			return is_string( $code ) ? $code : '';
		}

		$code = apply_filters( 'wpml_current_language', null );

		return is_string( $code ) && 'all' !== $code ? $code : '';
	}

	/**
	 * The language a form on an admin list page starts with: the admin filter's,
	 * else the Settings language.
	 */
	public static function for_admin_list(): string {
		$code = self::admin_filter();

		return '' !== $code ? $code : Splecheh_SpellCheckReport::get_language();
	}

	/**
	 * The site's languages for a language picker: code => name. With no
	 * translation plugin, only the Settings language.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		$choices = [];

		if ( class_exists( Language::class ) ) {
			foreach ( Language::languages() as $code => $language ) {
				$choices[ (string) $code ] = (string) ( $language['name'] ?? $code );
			}
		}

		if ( ! $choices ) {
			$code             = Splecheh_SpellCheckReport::get_language();
			$choices[ $code ] = strtoupper( $code );
		}

		return $choices;
	}
}
