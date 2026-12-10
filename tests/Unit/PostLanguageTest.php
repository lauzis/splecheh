<?php

use Lauzis\WpPackages\Testing\LanguageFixture as F;
use PHPUnit\Framework\TestCase;

/**
 * A post is checked in its own language, on a site with WPML, with Polylang or
 * with neither. Run per translation plugin: LANG_BACKEND=wpml|polylang|none.
 */
class PostLanguageTest extends TestCase {

	private bool $multilingual;

	protected function setUp(): void {
		$GLOBALS['__splecheh_test_filters'] = [];
		$GLOBALS['__splecheh_test_options'] = [];

		F::reset( [ 'lv' => 'lv', 'en' => 'en_US', 'ru' => 'ru_RU' ], 'lv' );
		F::post( 10, 'lv', 'post', 'worksheet' );
		F::post( 11, 'en', 'post', 'worksheet' );
		F::post( 12, 'ru', 'post', 'worksheet' );

		$this->multilingual = 'none' !== ( getenv( 'LANG_BACKEND' ) ?: 'none' );
	}

	public function test_a_post_is_checked_in_its_own_language(): void {
		$this->assertSame( $this->multilingual ? 'ru' : 'en', Splecheh_PostLanguage::code( 12 ) );
		$this->assertSame( $this->multilingual ? 'en' : 'en', Splecheh_PostLanguage::code( 11 ) );
		$this->assertSame( $this->multilingual ? 'lv' : 'en', Splecheh_PostLanguage::code( 10 ) );
	}

	public function test_not_in_the_language_being_viewed(): void {
		// A check started from an English admin screen or a REST call.
		F::$current = 'en';

		$this->assertSame( $this->multilingual ? 'ru' : 'en', Splecheh_PostLanguage::code( 12 ) );
	}

	public function test_a_post_the_plugin_does_not_know_uses_the_settings_language(): void {
		// get_language() falls back to the site locale, en_US in these tests.
		$this->assertSame( 'en', Splecheh_PostLanguage::code( 999 ) );
	}

	public function test_no_post_uses_the_settings_language(): void {
		F::$current = 'ru';

		$this->assertSame( 'en', Splecheh_PostLanguage::code( 0 ) );
	}

	public function test_the_admin_filter_language_is_preselected(): void {
		// The editor picked Russian in the admin's language filter.
		F::$current = 'ru';

		$this->assertSame( $this->multilingual ? 'ru' : '', Splecheh_PostLanguage::admin_filter() );
		$this->assertSame( $this->multilingual ? 'ru' : 'en', Splecheh_PostLanguage::for_admin_list() );
	}

	public function test_all_languages_shown_uses_the_settings_language(): void {
		F::$current = null;

		$this->assertSame( '', Splecheh_PostLanguage::admin_filter() );
		$this->assertSame( 'en', Splecheh_PostLanguage::for_admin_list() );
	}

	public function test_the_language_choices(): void {
		$choices = Splecheh_PostLanguage::choices();

		if ( $this->multilingual ) {
			$this->assertSame( [ 'lv', 'en', 'ru' ], array_keys( $choices ) );
		} else {
			$this->assertArrayHasKey( 'en', $choices );
		}
	}
}
