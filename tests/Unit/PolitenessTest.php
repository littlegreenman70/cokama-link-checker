<?php
/**
 * Per-host limiting (LC4).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use IWorksIE\LinkChecker\Support\Politeness;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Politeness
 */
final class PolitenessTest extends TestCase {

	/**
	 * @return void
	 */
	public function test_max_two_per_host_in_a_batch_of_five() {
		$rows = array(
			array( 'url' => 'https://a.example/1' ),
			array( 'url' => 'https://a.example/2' ),
			array( 'url' => 'https://a.example/3' ),
			array( 'url' => 'https://b.example/1' ),
			array( 'url' => 'https://b.example/2' ),
			array( 'url' => 'https://c.example/1' ),
		);
		$got = Politeness::pick( $rows, 5, 2 );
		$this->assertCount( 5, $got );
		$hosts = array();
		foreach ( $got as $row ) {
			$host = Politeness::host_of( $row['url'] );
			if ( ! isset( $hosts[ $host ] ) ) {
				$hosts[ $host ] = 0;
			}
			$hosts[ $host ]++;
		}
		foreach ( $hosts as $count ) {
			$this->assertLessThanOrEqual( 2, $count );
		}
		$this->assertSame( 2, $hosts['a.example'] );
	}
}
