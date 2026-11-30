<?php
/**
 * Redirect grading and HEAD-to-GET fallback.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use IWorksIE\LinkChecker\Support\Checker;
use IWorksIE\LinkChecker\Support\Status;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once dirname( __DIR__ ) . '/stubs/class-wp-error.php';

/**
 * @covers \IWorksIE\LinkChecker\Support\Checker
 */
final class CheckerTest extends TestCase {

	/**
	 * Map of URL => array{head: mixed, get?: mixed}.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private $script = array();

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->script = array();
		$self         = $this;
		Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
		Functions\when( 'is_wp_error' )->alias(
			static function ( $value ) {
				return $value instanceof WP_Error;
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				if ( ! is_array( $response ) || ! isset( $response['response']['code'] ) ) {
					return 0;
				}
				return (int) $response['response']['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_header' )->alias(
			static function ( $response, $header ) {
				if ( ! is_array( $response ) || empty( $response['headers'] ) || ! is_array( $response['headers'] ) ) {
					return '';
				}
				$want = strtolower( (string) $header );
				foreach ( $response['headers'] as $key => $value ) {
					if ( strtolower( (string) $key ) === $want ) {
						return $value;
					}
				}
				return '';
			}
		);
		Functions\when( 'wp_safe_remote_head' )->alias(
			static function ( $url ) use ( $self ) {
				return $self->respond( (string) $url, 'head' );
			}
		);
		Functions\when( 'wp_safe_remote_get' )->alias(
			static function ( $url ) use ( $self ) {
				return $self->respond( (string) $url, 'get' );
			}
		);
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_2xx_is_redirected() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/to' ),
		);
		$this->script['https://example.org/to']   = array(
			'head' => $this->http( 200 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_REDIRECTED, $got['group'] );
		$this->assertSame( '301 -> 200', $got['code'] );
		$this->assertSame( 'https://example.org/to', $got['final_url'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_404_is_broken() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/missing' ),
		);
		$this->script['https://example.org/missing'] = array(
			'head' => $this->http( 404 ),
			'get'  => $this->http( 404 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_BROKEN, $got['group'] );
		$this->assertSame( '301 -> 404', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_410_is_broken() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 302, 'https://example.org/gone' ),
		);
		$this->script['https://example.org/gone'] = array(
			'head' => $this->http( 410 ),
			'get'  => $this->http( 410 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_BROKEN, $got['group'] );
		$this->assertSame( '302 -> 410', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_dns_is_broken() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://no-such.example.org/x' ),
		);
		$this->script['https://no-such.example.org/x'] = array(
			'head' => new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_BROKEN, $got['group'] );
		$this->assertSame( '301 -> dns', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_refused_is_broken() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/down' ),
		);
		$this->script['https://example.org/down'] = array(
			'head' => new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect: Connection refused' ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_BROKEN, $got['group'] );
		$this->assertSame( '301 -> refused', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_5xx_is_server_error() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/boom' ),
		);
		$this->script['https://example.org/boom'] = array(
			'head' => $this->http( 503 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_SERVER, $got['group'] );
		$this->assertSame( '301 -> 503', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_401_is_unverified() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/private' ),
		);
		$this->script['https://example.org/private'] = array(
			'head' => $this->http( 401 ),
			'get'  => $this->http( 401 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( '301 -> 401', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_403_is_unverified() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/forbid' ),
		);
		$this->script['https://example.org/forbid'] = array(
			'head' => $this->http( 403 ),
			'get'  => $this->http( 403 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( '301 -> 403', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_429_is_unverified() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/limited' ),
		);
		$this->script['https://example.org/limited'] = array(
			'head' => $this->http( 429 ),
			'get'  => $this->http( 429 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( '301 -> 429', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_999_is_unverified() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/blocked' ),
		);
		$this->script['https://example.org/blocked'] = array(
			'head' => $this->http( 999 ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( '301 -> 999', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_redirect_ending_in_timeout_is_unverified() {
		$this->script['https://example.org/from'] = array(
			'head' => $this->http( 301, 'https://example.org/slow' ),
		);
		$this->script['https://example.org/slow'] = array(
			'head' => new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ),
		);
		$got = Checker::check( 'https://example.org/from' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( '301 -> timeout', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_too_many_redirects_is_unverified() {
		$this->script['https://example.org/a'] = array(
			'head' => $this->http( 301, 'https://example.org/b' ),
		);
		$this->script['https://example.org/b'] = array(
			'head' => $this->http( 301, 'https://example.org/c' ),
		);
		$this->script['https://example.org/c'] = array(
			'head' => $this->http( 301, 'https://example.org/d' ),
		);
		$got = Checker::check( 'https://example.org/a' );
		$this->assertSame( Status::GROUP_UNVERIFIED, $got['group'] );
		$this->assertSame( 'Too many redirects', $got['code'] );
	}

	/**
	 * @return void
	 */
	public function test_head_404_get_200_is_ok() {
		$this->script['https://example.org/page'] = array(
			'head' => $this->http( 404 ),
			'get'  => $this->http( 200 ),
		);
		$got = Checker::check( 'https://example.org/page' );
		$this->assertSame( Status::GROUP_OK, $got['group'] );
		$this->assertSame( '200', $got['code'] );
	}

	/**
	 * @param string $url  URL.
	 * @param string $verb head or get.
	 * @return mixed
	 */
	public function respond( $url, $verb ) {
		if ( ! isset( $this->script[ $url ][ $verb ] ) ) {
			if ( 'get' === $verb && isset( $this->script[ $url ]['head'] ) ) {
				return $this->script[ $url ]['head'];
			}
			return $this->http( 200 );
		}
		return $this->script[ $url ][ $verb ];
	}

	/**
	 * @param int    $code     HTTP code.
	 * @param string $location Location header.
	 * @return array<string,mixed>
	 */
	private function http( $code, $location = '' ) {
		$headers = array();
		if ( '' !== $location ) {
			$headers['location'] = $location;
		}
		return array(
			'headers'  => $headers,
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
