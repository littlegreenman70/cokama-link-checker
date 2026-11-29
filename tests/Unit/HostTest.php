<?php
/**
 * www-twin and relative resolution (L6, LC6).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use IWorksIE\LinkChecker\Support\Host;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Host
 */
final class HostTest extends TestCase {

	/**
	 * @return void
	 */
	public function test_www_twin_of_bare_home_is_internal() {
		$home = 'https://example.com/';
		$this->assertTrue( Host::is_same_site( 'https://www.example.com/contact/', $home ) );
		$this->assertTrue( Host::is_same_site( 'https://example.com/contact/', $home ) );
		$this->assertTrue( Host::is_same_site( '/contact/', $home ) );
		$this->assertFalse( Host::is_same_site( 'https://shop.example.com/', $home ) );
		$this->assertFalse( Host::is_same_site( 'https://other.test/', $home ) );
	}

	/**
	 * @return void
	 */
	public function test_bare_twin_of_www_home_is_internal() {
		$home = 'https://www.example.com/';
		$this->assertTrue( Host::is_same_site( 'https://example.com/about/', $home ) );
		$this->assertTrue( Host::is_same_site( 'https://www.example.com/about/', $home ) );
	}

	/**
	 * @return void
	 */
	public function test_resolve_rewrites_www_twin_to_home_host() {
		$home = 'https://example.com/';
		$got  = Host::resolve( 'https://www.example.com/contact/', 'https://example.com/page/', $home );
		$this->assertSame( 'https://example.com/contact/', $got );
	}

	/**
	 * @return void
	 */
	public function test_resolve_relative() {
		$home = 'https://example.com/';
		$this->assertSame( 'https://example.com/contact/', Host::resolve( '/contact/', 'https://example.com/blog/post/', $home ) );
	}

	/**
	 * @return void
	 */
	public function test_skips_mailto_tel_javascript_and_fragment() {
		$home = 'https://example.com/';
		$base = 'https://example.com/page/';
		$this->assertSame( '', Host::resolve( 'mailto:a@b.c', $base, $home ) );
		$this->assertSame( '', Host::resolve( 'tel:+3531', $base, $home ) );
		$this->assertSame( '', Host::resolve( 'javascript:void(0)', $base, $home ) );
		$this->assertSame( '', Host::resolve( '#top', $base, $home ) );
	}
}
