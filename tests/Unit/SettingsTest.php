<?php
/**
 * Settings defaults and sanitising.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use IWorksIE\LinkChecker\Support\Settings;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Settings
 */
final class SettingsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return strtolower( preg_replace( '/[^a-z0-9_]/', '', (string) $key ) );
			}
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function test_defaults() {
		$out = Settings::sanitize( array() );
		$this->assertSame( array( 'post', 'page' ), $out['post_types'] );
		$this->assertSame( array( 'publish' ), $out['post_statuses'] );
		$this->assertFalse( $out['custom_fields'] );
		$this->assertTrue( $out['scan_menus'] );
		$this->assertFalse( $out['schedule'] );
	}
}
