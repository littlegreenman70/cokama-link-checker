<?php
/**
 * Expired-session detection in the admin AJAX helper.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
final class AdminJsTest extends TestCase {

	/**
	 * A body that merely contains -1 is not an expired session. Exactly -1 or 403 is.
	 *
	 * @return void
	 */
	public function test_expired_session_is_exact_minus_one() {
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/admin.js' );
		$this->assertIsString( $js );
		$this->assertStringNotContainsString( "indexOf('-1')", $js );
		$this->assertStringContainsString( 'function isExpiredSession', $js );
		$this->assertSame( 1, preg_match( '/function isExpiredSession\(jqXHR\) \{.*?\n\t\}/s', $js, $m ) );
		$fn     = $m[0];
		$runner = $fn . <<<'JS'

var results = {
	json500: isExpiredSession({status: 500, responseText: '{"success":false,"data":{"message":"Row -12 failed"}}'}),
	exact: isExpiredSession({status: 200, responseText: '-1'}),
	newline: isExpiredSession({status: 200, responseText: '-1\n'}),
	forbidden: isExpiredSession({status: 403, responseText: 'nope'}),
	empty: isExpiredSession({status: 200, responseText: ''})
};
process.stdout.write(JSON.stringify(results));
JS;
		$out    = array();
		$code   = 1;
		exec( 'node -e ' . escapeshellarg( $runner ), $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
		$data = json_decode( isset( $out[0] ) ? $out[0] : '', true );
		$this->assertIsArray( $data );
		$this->assertFalse( $data['json500'] );
		$this->assertTrue( $data['exact'] );
		$this->assertTrue( $data['newline'] );
		$this->assertTrue( $data['forbidden'] );
		$this->assertFalse( $data['empty'] );
	}
}
