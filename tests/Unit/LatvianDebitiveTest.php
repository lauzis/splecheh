<?php

declare(strict_types=1);

namespace Splecheh\Tests\Unit;

use PhpSpellcheck\Misspelling;
use PhpSpellcheck\Spellchecker\SpellcheckerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A spellchecker that knows a fixed list of words and reports every other
 * word in the text.
 */
final class WordListSpellchecker implements SpellcheckerInterface {

	/** @param string[] $known */
	public function __construct( private array $known ) {}

	public function check( string $text, array $languages = [], array $context = [] ): iterable {
		$found = [];
		foreach ( preg_split( '/[\s.,]+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			if ( ! in_array( mb_strtolower( $word ), $this->known, true ) ) {
				$found[] = new Misspelling( $word );
			}
		}
		return $found;
	}

	public function getSupportedLanguages(): iterable {
		return [ 'lv', 'lv_LV', 'en', 'ru' ];
	}
}

final class LatvianDebitiveTest extends TestCase {

	private function words( string $text, string $language, array $known ): array {
		$method = new ReflectionMethod( \Splecheh_SpellCheckReport::class, 'spellcheck' );
		$result = $method->invoke( null, $text, $language, new WordListSpellchecker( $known ) );
		return array_column( $result, 'word' );
	}

	public function test_debitive_of_a_known_verb_is_accepted(): void {
		$this->assertSame( [], $this->words( 'Mums jāsadarbojas.', 'lv', [ 'mums', 'sadarbojas' ] ) );
	}

	public function test_capitalised_debitive_is_accepted(): void {
		$this->assertSame( [], $this->words( 'Jāsadarbojas visiem.', 'lv_LV', [ 'visiem', 'sadarbojas' ] ) );
	}

	public function test_debitive_of_an_unknown_word_is_still_reported(): void {
		$this->assertSame( [ 'jāsadrbojas' ], $this->words( 'Mums jāsadrbojas.', 'lv', [ 'mums', 'sadarbojas' ] ) );
	}

	public function test_other_misspellings_are_kept(): void {
		$this->assertSame( [ 'kļūdda' ], $this->words( 'kļūdda jāsadarbojas', 'lv', [ 'sadarbojas' ] ) );
	}

	public function test_only_latvian(): void {
		$this->assertSame( [ 'jāsadarbojas' ], $this->words( 'jāsadarbojas', 'en', [ 'sadarbojas' ] ) );
	}
}
