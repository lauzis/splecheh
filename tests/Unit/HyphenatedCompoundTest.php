<?php

declare(strict_types=1);

namespace Splecheh\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/LatvianDebitiveTest.php';

final class HyphenatedCompoundTest extends TestCase {

	private function words( string $text, string $language, array $known ): array {
		$method = new ReflectionMethod( \Splecheh_SpellCheckReport::class, 'spellcheck' );
		$result = $method->invoke( null, $text, $language, new WordListSpellchecker( $known ) );
		return array_column( $result, 'word' );
	}

	public function test_compound_of_known_words_is_accepted(): void {
		$this->assertSame( [], $this->words( 'Что-то черно-белый по-разному.', 'ru', [ 'что', 'то', 'черно', 'белый', 'по', 'разному' ] ) );
	}

	public function test_capitalised_compound_is_accepted(): void {
		$this->assertSame( [], $this->words( 'Кто-нибудь', 'ru', [ 'кто', 'нибудь' ] ) );
	}

	public function test_typo_in_a_part_is_still_reported(): void {
		$this->assertSame( [ 'что-тто' ], $this->words( 'что-тто', 'ru', [ 'что', 'то' ] ) );
	}

	public function test_other_misspellings_are_kept(): void {
		$this->assertSame( [ 'ошибка' ], $this->words( 'ошибка что-то', 'ru', [ 'что', 'то' ] ) );
	}

	public function test_dangling_hyphen_is_still_reported(): void {
		$this->assertSame( [ 'что-' ], $this->words( 'что-', 'ru', [ 'что' ] ) );
	}
}
