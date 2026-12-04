<?php

declare(strict_types=1);

namespace Splecheh\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReplaceAllOccurrencesTest extends TestCase {

	public function test_replaces_every_occurrence(): void {
		$content = 'bērneim un vēl bērneim un bērneim.';

		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'bērneim', 'bērniem' );

		$this->assertSame( 'bērniem un vēl bērniem un bērniem.', $result );
	}

	public function test_matches_whole_words_only(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'unbolldable bolld', 'bolld', 'bold' );

		$this->assertSame( 'unbolldable bold', $result );
	}

	public function test_matches_case_insensitively_and_keeps_the_capitals(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'Bolld and bolld and BOLLD', 'bolld', 'bold' );

		$this->assertSame( 'Bold and bold and BOLD', $result );
	}

	public function test_capital_first_letter_is_kept_for_non_ascii_letters(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'Lidz rītam, lidz vakaram.', 'lidz', 'līdz' );

		$this->assertSame( 'Līdz rītam, līdz vakaram.', $result );
	}

	public function test_replacement_with_its_own_capitals_is_written_as_is(): void {
		$this->assertSame( 'LEGO un LEGO', \Splecheh_SpellCheckReport::replace_all_occurrences( 'lego un Lego', 'lego', 'LEGO' ) );
		$this->assertSame( 'iPhone', \Splecheh_SpellCheckReport::replace_all_occurrences( 'Iphone', 'iphone', 'iPhone' ) );
	}

	public function test_lowercase_replacement_containing_the_word_is_not_applied_again_in_any_case(): void {
		$content = 'Mt pro and mt pro';

		$this->assertSame( $content, \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'mt', 'mt pro' ) );
	}

	public function test_match_case(): void {
		$this->assertSame( 'Lego', \Splecheh_SpellCheckReport::match_case( 'Leog', 'lego' ) );
		$this->assertSame( 'LEGO', \Splecheh_SpellCheckReport::match_case( 'LEOG', 'lego' ) );
		$this->assertSame( 'lego', \Splecheh_SpellCheckReport::match_case( 'leog', 'lego' ) );
		$this->assertSame( 'Ā', \Splecheh_SpellCheckReport::match_case( 'A', 'ā' ), 'one capital letter is a capitalised word' );
		$this->assertSame( 'Ēst', \Splecheh_SpellCheckReport::match_case( 'Est', 'ēst' ) );
		$this->assertSame( 'PDF', \Splecheh_SpellCheckReport::match_case( 'pdf', 'PDF' ) );
	}

	public function test_empty_word_leaves_content_unchanged(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'unchanged', '', 'x' );

		$this->assertSame( 'unchanged', $result );
	}

	public function test_replacement_containing_the_word_is_not_applied_again(): void {
		$once = \Splecheh_SpellCheckReport::replace_all_occurrences( 'Spēle Minetest ir laba.', 'minetest', 'Luanti (Minetest)' );
		$this->assertSame( 'Spēle Luanti (Minetest) ir laba.', $once );

		// The next spell check flags "Minetest" again: it must stay as it is.
		$twice = \Splecheh_SpellCheckReport::replace_all_occurrences( $once, 'Minetest', 'Luanti (Minetest)' );
		$this->assertSame( $once, $twice );
	}

	public function test_bare_word_beside_an_applied_replacement_is_still_fixed(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'Luanti (Minetest) un Minetest', 'minetest', 'Luanti (Minetest)' );

		$this->assertSame( 'Luanti (Minetest) un Luanti (Minetest)', $result );
	}

	public function test_case_only_pair_still_fixes_the_word(): void {
		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( 'pdf un PDF un Pdf', 'pdf', 'PDF' );

		$this->assertSame( 'PDF un PDF un PDF', $result );
	}

	public function test_links_and_attributes_are_not_changed(): void {
		$content = '<a href="https://www.humblebundle.com/store/lego-batman?partner=x" title="lego">Lego Batman</a> <img src="/img/lego.jpg" alt="lego">';

		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'lego', 'LEGO' );

		$this->assertSame( '<a href="https://www.humblebundle.com/store/lego-batman?partner=x" title="lego">LEGO Batman</a> <img src="/img/lego.jpg" alt="lego">', $result );
	}

	public function test_block_data_and_comments_are_not_changed(): void {
		$content = '<!-- wp:carbon-fields/affiliate-links {"data":{"url":"https://www.minetest.net/downloads/","title":"Lejupielādē Minetest"}} /--><p>Minetest</p>';

		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'minetest', 'Luanti (Minetest)' );

		$this->assertSame( '<!-- wp:carbon-fields/affiliate-links {"data":{"url":"https://www.minetest.net/downloads/","title":"Lejupielādē Minetest"}} /--><p>Luanti (Minetest)</p>', $result );
	}

	public function test_addresses_and_file_names_in_text_are_not_changed(): void {
		$content = '<p>Lejupielādē no www.minetest.net vai minetest.net/downloads, fails minetest.pdf. Minetest ir laba.</p>';

		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'minetest', 'Luanti (Minetest)' );

		$this->assertSame( '<p>Lejupielādē no www.minetest.net vai minetest.net/downloads, fails minetest.pdf. Luanti (Minetest) ir laba.</p>', $result );
	}

	public function test_shortcodes_and_code_are_not_changed(): void {
		$content = '[gallery ids="1" lego="1"] <code>lego</code> lego';

		$result = \Splecheh_SpellCheckReport::replace_all_occurrences( $content, 'lego', 'LEGO' );

		$this->assertSame( '[gallery ids="1" lego="1"] <code>lego</code> LEGO', $result );
	}
}
