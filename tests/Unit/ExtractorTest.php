<?php
/**
 * HTML extraction (blocks and classic).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use IWorksIE\LinkChecker\Support\Extractor;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Extractor
 */
final class ExtractorTest extends TestCase {

	/**
	 * @return void
	 */
	public function test_classic_html_skips_non_http() {
		$html = '<p><a href="/contact/">Contact</a> <a href="mailto:a@b.c">Mail</a> <a href="#top">Top</a> <a href="tel:1">Call</a> <a href="javascript:x">X</a></p>';
		$got  = Extractor::from_html( $html, 'https://example.com/page/', 'https://example.com/' );
		$this->assertCount( 1, $got );
		$this->assertSame( 'https://example.com/contact/', $got[0]['url'] );
		$this->assertSame( 'Contact', $got[0]['anchor'] );
	}

	/**
	 * @return void
	 */
	public function test_block_markup() {
		$html = '<!-- wp:paragraph --><p><a href="https://example.org/out">Out</a></p><!-- /wp:paragraph -->';
		$got  = Extractor::from_html( $html, 'https://example.com/page/', 'https://example.com/' );
		$this->assertCount( 1, $got );
		$this->assertSame( 'https://example.org/out', $got[0]['url'] );
	}

	/**
	 * @return void
	 */
	public function test_strips_fragment_from_href() {
		$html = '<p><a href="https://example.org/out#section">Out</a></p>';
		$got  = Extractor::from_html( $html, 'https://example.com/page/', 'https://example.com/' );
		$this->assertCount( 1, $got );
		$this->assertSame( 'https://example.org/out', $got[0]['url'] );
	}
}
