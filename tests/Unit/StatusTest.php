<?php
/**
 * Status grouping for HTTP codes and transport errors.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use IWorksIE\LinkChecker\Support\Status;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\LinkChecker\Support\Status
 */
final class StatusTest extends TestCase {

	/**
	 * @return array<string,array{int,string,string}>
	 */
	public function code_provider() {
		return array(
			'200'     => array( 200, '', Status::GROUP_OK ),
			'204'     => array( 204, '', Status::GROUP_OK ),
			'301'     => array( 301, '', Status::GROUP_REDIRECTED ),
			'302'     => array( 302, '', Status::GROUP_REDIRECTED ),
			'307'     => array( 307, '', Status::GROUP_REDIRECTED ),
			'308'     => array( 308, '', Status::GROUP_REDIRECTED ),
			'401'     => array( 401, '', Status::GROUP_UNVERIFIED ),
			'403'     => array( 403, '', Status::GROUP_UNVERIFIED ),
			'404'     => array( 404, '', Status::GROUP_BROKEN ),
			'410'     => array( 410, '', Status::GROUP_BROKEN ),
			'429'     => array( 429, '', Status::GROUP_UNVERIFIED ),
			'500'     => array( 500, '', Status::GROUP_SERVER ),
			'503'     => array( 503, '', Status::GROUP_SERVER ),
			'999'     => array( 999, '', Status::GROUP_UNVERIFIED ),
			'dns'     => array( 0, 'dns', Status::GROUP_BROKEN ),
			'refused' => array( 0, 'refused', Status::GROUP_BROKEN ),
			'timeout' => array( 0, 'timeout', Status::GROUP_UNVERIFIED ),
			'blocked' => array( 0, 'blocked', Status::GROUP_UNVERIFIED ),
			'other'   => array( 0, 'other', Status::GROUP_UNVERIFIED ),
		);
	}

	/**
	 * @dataProvider code_provider
	 * @param int    $code  Code.
	 * @param string $error Error kind.
	 * @param string $want  Group.
	 * @return void
	 */
	public function test_group( $code, $error, $want ) {
		$this->assertSame( $want, Status::group( $code, $error ) );
	}

	/**
	 * @return void
	 */
	public function test_error_kind_timeout() {
		$this->assertSame( 'timeout', Status::error_kind( 'http_request_failed', 'cURL error 28: timed out' ) );
	}

	/**
	 * @return void
	 */
	public function test_error_kind_dns() {
		$this->assertSame( 'dns', Status::error_kind( 'http_request_failed', 'cURL error 6: Could not resolve host' ) );
	}

	/**
	 * @return void
	 */
	public function test_error_kind_refused() {
		$this->assertSame( 'refused', Status::error_kind( 'http_request_failed', 'cURL error 7: Failed to connect: Connection refused' ) );
	}

	/**
	 * @return void
	 */
	public function test_error_kind_blocked_loopback() {
		$this->assertSame( 'blocked', Status::error_kind( 'http_request_not_executed', 'User has been restricted from making this request because it is a local address.' ) );
	}
}
