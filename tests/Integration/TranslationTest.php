<?php
/**
 * Main admin screen translates under de_DE.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Tests\Integration;

use Cokama\LinkChecker\Admin\Screens;
use Cokama\LinkChecker\Plugin;
use WP_UnitTestCase;

/**
 * Proof test for the bundled German translation catalog.
 */
final class TranslationTest extends WP_UnitTestCase {

	/**
	 * Render the main screen and assert a known German string appears while the English does not.
	 *
	 * @return void
	 */
	public function test_main_screen_is_translated_in_german() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$switched = switch_to_locale( 'de_DE' );
		$loaded   = load_textdomain( 'cokama-link-checker', COKAMA_LC_PATH . 'languages/cokama-link-checker-de_DE.mo' );
		try {
			$this->assertTrue( $switched );
			$this->assertTrue( $loaded );
			$plugin = Plugin::instance();
			$core   = $plugin->core();
			if ( null === $core ) {
				$plugin->boot();
				$core = $plugin->core();
			}
			$this->assertNotNull( $core );
		$screens = new Screens( $core );
			ob_start();
			$screens->render();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'Ergebnisse', $html );
			$this->assertStringNotContainsString( 'Results', $html );
		} finally {
			restore_previous_locale();
		}
	}
}
