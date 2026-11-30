<?php
/**
 * CSV formula injection prefix.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use IWorksIE\LinkChecker\Support\Csv;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Csv
 */
final class CsvTest extends TestCase {

	/**
	 * @return array<string,array{string,string}>
	 */
	public function formula_provider() {
		return array(
			'equals' => array( '=HYPERLINK("https://evil.test")', "'=HYPERLINK(\"https://evil.test\")" ),
			'plus'   => array( '+1+1', "'+1+1" ),
			'minus'  => array( '-1+1', "'-1+1" ),
			'at'     => array( '@SUM(A1)', "'@SUM(A1)" ),
			'tab'    => array( "\tcmd", "'\tcmd" ),
			'cr'     => array( "\rcmd", "'\rcmd" ),
			'safe'   => array( 'https://example.org/', 'https://example.org/' ),
			'empty'  => array( '', '' ),
		);
	}

	/**
	 * @dataProvider formula_provider
	 * @param string $in  Input.
	 * @param string $out Expected.
	 * @return void
	 */
	public function test_cell_prefixes_formula_starters( $in, $out ) {
		$this->assertSame( $out, Csv::cell( $in ) );
	}
}
