<?php
/**
 * Extraction batches, rescan history and full check-phase re-check.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Tests\Integration;

use Cokama\LinkChecker\Support\Installer;
use Cokama\LinkChecker\Support\Scanner;
use Cokama\LinkChecker\Support\Status;
use Cokama\LinkChecker\Support\Store;
use WP_UnitTestCase;

/**
 * Scan persistence.
 */
final class ExtractAndRescanTest extends WP_UnitTestCase {

	/**
	 * URL => HTTP status used by the fake HTTP filter.
	 *
	 * @var array<string,int>
	 */
	private $http_map = array();

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		Installer::install();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'TRUNCATE TABLE ' . Store::table() );
		delete_option( Store::SCAN_OPTION );
		delete_option( 'cokama_lc_tick_lock' );
		update_option(
			'cokama_lc_settings',
			array(
				'post_types'    => array( 'post' ),
				'post_statuses' => array( 'publish' ),
				'custom_fields' => false,
				'scan_menus'    => false,
				'schedule'      => false,
			)
		);
		$this->http_map = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	/**
	 * @return void
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		parent::tearDown();
	}

	/**
	 * @param mixed               $pre  Preempt.
	 * @param array<string,mixed> $args Args.
	 * @param string              $url  URL.
	 * @return array<string,mixed>
	 */
	public function fake_http( $pre, $args, $url ) {
		unset( $pre, $args );
		$code = 200;
		if ( isset( $this->http_map[ $url ] ) ) {
			$code = (int) $this->http_map[ $url ];
		} else {
			foreach ( $this->http_map as $needle => $mapped ) {
				if ( '' !== $needle && false !== strpos( (string) $url, (string) $needle ) ) {
					$code = (int) $mapped;
					break;
				}
			}
		}
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Tick until the scan finishes or a safety limit is hit.
	 *
	 * @return void
	 */
	private function run_scan() {
		Store::start_scan();
		$guard = 0;
		do {
			$payload = Scanner::tick();
			++$guard;
		} while ( empty( $payload['done'] ) && $guard < 50 );
		$this->assertTrue( ! empty( $payload['done'] ), 'scan should finish' );
	}

	/**
	 * @return void
	 */
	public function test_extract_batch_inserts_links() {
		$this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<p><a href="https://example.org/one">One</a> <a href="/contact/">Contact</a></p>',
			)
		);
		Store::start_scan();
		Scanner::tick();
		$state = Store::state();
		if ( 'extract_posts' === $state['phase'] ) {
			Scanner::tick();
		}
		if ( 'prune' === Store::state()['phase'] ) {
			Scanner::tick();
		}
		$this->assertGreaterThanOrEqual( 2, Store::count( array( 'status_group' => 'all' ) ) );
	}

	/**
	 * @return void
	 */
	public function test_rescan_keeps_history_and_drops_vanished() {
		$this->http_map['https://example.org/keep'] = 200;
		$this->http_map['https://example.org/gone'] = 200;
		$post_id = $this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<p><a href="https://example.org/keep">Keep</a> <a href="https://example.org/gone">Gone</a></p>',
			)
		);
		$this->run_scan();
		$rows    = Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 50 ) );
		$keep_id = 0;
		foreach ( $rows as $row ) {
			if ( false !== strpos( (string) $row['url'], 'keep' ) ) {
				$keep_id = (int) $row['id'];
			}
		}
		$this->assertNotSame( 0, $keep_id );
		$before = Store::get( $keep_id );
		$this->assertSame( Status::GROUP_OK, $before['status_group'] );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p><a href="https://example.org/keep">Keep</a></p>',
			)
		);

		$this->run_scan();

		$after = Store::get( $keep_id );
		$this->assertNotNull( $after );
		$this->assertSame( Status::GROUP_OK, $after['status_group'] );

		$urls = array();
		foreach ( Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 50 ) ) as $row ) {
			$urls[] = $row['url'];
		}
		$joined = implode( ' ', $urls );
		$this->assertStringContainsString( 'keep', $joined );
		$this->assertStringNotContainsString( 'gone', $joined );
	}

	/**
	 * @return void
	 */
	public function test_rescan_rechecks_ok_link_that_now_returns_404() {
		$this->http_map['https://example.org/keep'] = 200;
		$post_id = $this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<p><a href="https://example.org/keep">Keep</a></p>',
			)
		);
		unset( $post_id );
		$this->run_scan();
		$rows = Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 50 ) );
		$this->assertNotEmpty( $rows );
		$id  = (int) $rows[0]['id'];
		$row = Store::get( $id );
		$this->assertSame( Status::GROUP_OK, $row['status_group'] );

		$this->http_map['https://example.org/keep'] = 404;
		$this->http_map[ (string) $row['url'] ]     = 404;
		$this->run_scan();
		$after = Store::get( $id );
		$this->assertNotNull( $after );
		$this->assertSame( Status::GROUP_BROKEN, $after['status_group'], wp_json_encode( $after ) );
		$this->assertSame( Status::GROUP_OK, $after['previous_status'] );
		$this->assertSame( '404', $after['status_code'] );
	}

	/**
	 * @return void
	 */
	public function test_tick_returns_busy_when_lock_is_held() {
		update_option( 'cokama_lc_tick_lock', time(), false );
		$payload = Scanner::tick();
		$this->assertTrue( ! empty( $payload['busy'] ) );
		delete_option( 'cokama_lc_tick_lock' );
	}

	/**
	 * @return void
	 */
	public function test_upsert_does_not_create_duplicate_rows() {
		Store::start_scan();
		$scan = (string) Store::state()['scan_id'];
		$row  = array(
			'post_id'     => 9,
			'object_type' => 'post',
			'url'         => 'https://example.org/once',
			'anchor'      => 'Once',
		);
		Store::upsert_extracted( $row, $scan );
		Store::upsert_extracted( $row, $scan );
		$this->assertSame( 1, Store::count( array( 'status_group' => 'all' ) ) );
	}
}
