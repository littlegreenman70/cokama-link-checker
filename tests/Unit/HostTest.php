<?php
/**
 * www-twin and relative resolution.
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

	/**
	 * @return void
	 */
	public function test_skips_non_http_schemes() {
		$home = 'https://example.com/';
		$base = 'https://example.com/page/';
		$this->assertSame( '', Host::resolve( 'data:text/plain,hi', $base, $home ) );
		$this->assertSame( '', Host::resolve( 'ftp://files.example.com/a', $base, $home ) );
		$this->assertSame( '', Host::resolve( 'sms:+3531', $base, $home ) );
		$this->assertSame( '', Host::resolve( 'skype:echo123', $base, $home ) );
	}

	/**
	 * @return void
	 */
	public function test_strips_fragment_before_hash_and_resolve() {
		$home = 'https://example.com/';
		$got  = Host::resolve( 'https://example.org/page#section', 'https://example.com/page/', $home );
		$this->assertSame( 'https://example.org/page', $got );
		$this->assertSame( Host::hash( 'https://example.org/page' ), Host::hash( 'https://example.org/page#section' ) );
	}

	/**
	 * @return void
	 */
	public function test_join_relative_dot_segments_and_query() {
		$base = 'https://example.com/a/b/c.html';
		$this->assertSame( 'https://example.com/a/d', Host::join_relative( $base, '../d' ) );
		$this->assertSame( 'https://example.com/a/b/e', Host::join_relative( $base, './e' ) );
		$this->assertSame( 'https://example.com/a/b/c.html?page=2', Host::join_relative( $base, '?page=2' ) );
		$home = 'https://example.com/';
		$this->assertSame( 'https://example.com/a/d', Host::resolve( '../d', $base, $home ) );
		$this->assertSame( 'https://example.com/a/b/e', Host::resolve( './e', $base, $home ) );
		$this->assertSame( 'https://example.com/a/b/c.html?page=2', Host::resolve( '?page=2', $base, $home ) );
	}
}
