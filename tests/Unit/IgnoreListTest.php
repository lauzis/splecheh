<?php

declare(strict_types=1);

namespace Splecheh\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class IgnoreListTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['__splecheh_test_options'] = [];
	}

	public function test_entries_are_stored_lowercased_with_whitespace_collapsed(): void {
		\Splecheh_IgnoreList::add_word( 'lv', '  Steam   Deck ' );
		\Splecheh_IgnoreList::add_word( 'lv', 'GIMP' );

		$this->assertSame( [ 'steam deck', 'gimp' ], \Splecheh_IgnoreList::get_entries( 'lv' ) );
	}

	public function test_duplicates_differing_in_case_or_spacing_are_added_once(): void {
		\Splecheh_IgnoreList::add_word( 'lv', 'Steam Deck' );
		\Splecheh_IgnoreList::add_word( 'lv', 'steam  deck' );

		$this->assertSame( [ 'steam deck' ], \Splecheh_IgnoreList::get_entries( 'lv' ) );
	}

	public function test_words_and_phrases_are_split(): void {
		\Splecheh_IgnoreList::add_word( 'lv', 'gimp' );
		\Splecheh_IgnoreList::add_word( 'lv', 'Steam Deck' );
		\Splecheh_IgnoreList::add_word( 'lv', 't-rex' );

		$this->assertSame( [ 'gimp', 't-rex' ], \Splecheh_IgnoreList::get_words( 'lv' ) );
		$this->assertSame( [ 'steam deck' ], \Splecheh_IgnoreList::get_terms( 'lv' ) );
	}

	public function test_lists_are_language_scoped(): void {
		\Splecheh_IgnoreList::add_word( 'lv', 'Steam Deck' );
		\Splecheh_IgnoreList::add_word( 'en', 'gimp' );

		$this->assertSame( [ 'steam deck' ], \Splecheh_IgnoreList::get_entries( 'lv' ) );
		$this->assertSame( [ 'gimp' ], \Splecheh_IgnoreList::get_entries( 'en' ) );
		$this->assertSame( [], \Splecheh_IgnoreList::get_entries( 'ru' ) );
	}

	public function test_empty_entry_or_language_is_not_added(): void {
		\Splecheh_IgnoreList::add_word( 'lv', '   ' );
		\Splecheh_IgnoreList::add_word( '', 'gimp' );

		$this->assertSame( [], \Splecheh_IgnoreList::get_all() );
	}

	public function test_remove_matches_regardless_of_case_and_spacing(): void {
		\Splecheh_IgnoreList::add_word( 'lv', 'Steam Deck' );
		\Splecheh_IgnoreList::remove_word( 'lv', 'STEAM   deck' );

		$this->assertSame( [], \Splecheh_IgnoreList::get_all() );
	}

	public function test_migrate_terms_merges_the_old_term_list_and_deletes_it(): void {
		update_option( 'splecheh_ignore_list', [ 'lv' => [ 'gimp' ] ] );
		update_option(
			'splecheh_term_ignore_list',
			[
				'lv' => [ 'steam deck', 'gimp', 'obs' ],
				'en' => [ 'audacity' ],
			]
		);

		\Splecheh_IgnoreList::migrate_terms();

		$this->assertSame( [ 'gimp', 'steam deck', 'obs' ], \Splecheh_IgnoreList::get_entries( 'lv' ) );
		$this->assertSame( [ 'audacity' ], \Splecheh_IgnoreList::get_entries( 'en' ) );
		$this->assertNull( get_option( 'splecheh_term_ignore_list', null ) );
	}

	public function test_migrate_terms_without_an_old_list_changes_nothing(): void {
		update_option( 'splecheh_ignore_list', [ 'lv' => [ 'gimp' ] ] );

		\Splecheh_IgnoreList::migrate_terms();

		$this->assertSame( [ 'lv' => [ 'gimp' ] ], \Splecheh_IgnoreList::get_all() );
	}
}
