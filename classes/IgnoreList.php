<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The global, per-language ignore list. Each entry is a word or a phrase:
 *
 * - a word ("gimp") is never flagged in a post of that language;
 * - a phrase ("steam deck") stops its words being flagged where the whole phrase
 *   is in the sentence. Aspell checks one word at a time, so it flags "Steam" and
 *   "Deck" separately; "Deck" elsewhere is still flagged
 *   (see Splecheh_SpellCheckReport::is_term_ignored()). Punctuation in a phrase
 *   does not matter ("Transformers: Battlegrounds"), and an entry without a
 *   space but made of two words ("gudlenieks.lv", "x-box") works as a phrase.
 *
 * Entries are stored lowercased with whitespace collapsed. Before 0.32.0 phrases
 * lived in a separate "Term Ignore List" option; migrate_terms() moves them here.
 */
class Splecheh_IgnoreList {

	const OPTION_KEY = 'splecheh_ignore_list';

	/** The pre-0.32.0 term ignore list, merged into this one by migrate_terms(). */
	const LEGACY_TERMS_KEY = 'splecheh_term_ignore_list';

	/**
	 * Returns the full ignore list, keyed by language code.
	 *
	 * @return array<string, string[]>
	 */
	public static function get_all(): array {
		return (array) get_option( self::OPTION_KEY, [] );
	}

	/**
	 * Every entry (words and phrases) for a language, lowercased.
	 *
	 * @return string[]
	 */
	public static function get_entries( string $language ): array {
		$all = self::get_all();
		return isset( $all[ $language ] ) ? array_values( array_map( [ self::class, 'normalize' ], (array) $all[ $language ] ) ) : [];
	}

	/**
	 * The single-word entries for a language.
	 *
	 * @return string[]
	 */
	public static function get_words( string $language ): array {
		return array_values( array_filter( self::get_entries( $language ), static fn( string $e ): bool => ! self::is_phrase( $e ) ) );
	}

	/**
	 * The phrase (multi-word) entries for a language.
	 *
	 * @return string[]
	 */
	public static function get_terms( string $language ): array {
		return array_values( array_filter( self::get_entries( $language ), [ self::class, 'is_phrase' ] ) );
	}

	/**
	 * Adds a word or phrase for a language, if not already present.
	 */
	public static function add_word( string $language, string $entry ): void {
		$entry = self::normalize( $entry );
		if ( $entry === '' || $language === '' ) {
			return;
		}

		$all = self::get_all();
		if ( ! isset( $all[ $language ] ) ) {
			$all[ $language ] = [];
		}
		if ( ! in_array( $entry, array_map( [ self::class, 'normalize' ], $all[ $language ] ), true ) ) {
			$all[ $language ][] = $entry;
			update_option( self::OPTION_KEY, $all, false );
		}
	}

	/**
	 * Removes a word or phrase from a language's list.
	 */
	public static function remove_word( string $language, string $entry ): void {
		$entry = self::normalize( $entry );
		$all   = self::get_all();
		if ( ! isset( $all[ $language ] ) ) {
			return;
		}

		$all[ $language ] = array_values( array_diff( array_map( [ self::class, 'normalize' ], (array) $all[ $language ] ), [ $entry ] ) );
		if ( empty( $all[ $language ] ) ) {
			unset( $all[ $language ] );
		}
		update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Lowercases and collapses whitespace, so "Steam  Deck" and "steam deck" are one entry.
	 */
	public static function normalize( string $entry ): string {
		$entry = trim( preg_replace( '/\s+/u', ' ', $entry ) ?? $entry );
		return mb_strtolower( $entry );
	}

	public static function is_phrase( string $entry ): bool {
		return strpos( self::normalize( $entry ), ' ' ) !== false;
	}

	/**
	 * Moves the pre-0.32.0 term ignore list into this list and deletes it. Runs on
	 * every request until the old option is gone (a missing option is cached by
	 * WordPress, so afterwards it costs nothing).
	 */
	public static function migrate_terms(): void {
		$legacy = get_option( self::LEGACY_TERMS_KEY, null );
		if ( null === $legacy ) {
			return;
		}
		foreach ( (array) $legacy as $language => $terms ) {
			foreach ( (array) $terms as $term ) {
				self::add_word( (string) $language, (string) $term );
			}
		}
		delete_option( self::LEGACY_TERMS_KEY );
	}
}
