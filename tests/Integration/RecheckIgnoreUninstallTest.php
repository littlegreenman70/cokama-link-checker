<?php
/**
 * Recheck, Ignore, weekly skip and uninstall.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Tests\Integration;

use Cokama\LinkChecker\Support\Installer;
use Cokama\LinkChecker\Support\Scheduler;
use Cokama\LinkChecker\Support\Status;
use Cokama\LinkChecker\Support\Store;
use WP_UnitTestCase;

/**
 * Row actions and cleanup.
 */
final class RecheckIgnoreUninstallTest extends WP_UnitTestCase {

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		Installer::install();
		add_filter( 'pre_http_request', array( $this, 'fake_404' ), 10, 3 );
	}

	/**
	 * @return void
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_404' ), 10 );
		parent::tearDown();
	}

	/**
	 * @param mixed                $pre  Preempt.
	 * @param array<string,mixed>  $args Args.
	 * @param string               $url  URL.
	 * @return array<string,mixed>
	 */
	public function fake_404( $pre, $args, $url ) {
		unset( $pre, $args, $url );
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * @return void
	 */
	public function test_recheck_and_ignore() {
		Store::start_scan();
		$scan = (string) Store::state()['scan_id'];
		Store::upsert_extracted(
			array(
				'post_id'     => 1,
				'object_type' => 'post',
				'url'         => 'https://example.org/missing',
				'anchor'      => 'Missing',
			),
			$scan
		);
		$rows = Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 10 ) );
		$this->assertNotEmpty( $rows );
		$id = (int) $rows[0]['id'];

		$result = \Cokama\LinkChecker\Support\Checker::check( 'https://example.org/missing' );
		Store::apply_result( $id, $result );
		$row = Store::get( $id );
		$this->assertSame( Status::GROUP_BROKEN, $row['status_group'] );
		$this->assertSame( '404', $row['status_code'] );

		Store::set_ignored( $id, true );
		$row = Store::get( $id );
		$this->assertSame( '1', (string) $row['ignored'] );
		$this->assertSame( Status::GROUP_IGNORED, $row['status_group'] );

		Store::set_ignored( $id, false );
		$row = Store::get( $id );
		$this->assertSame( '0', (string) $row['ignored'] );
	}

	/**
	 * @return void
	 */
	public function test_weekly_scan_skips_when_a_scan_is_in_progress() {
		update_option(
			'cokama_lc_settings',
			array(
				'post_types'    => array( 'post' ),
				'post_statuses' => array( 'publish' ),
				'custom_fields' => false,
				'scan_menus'    => false,
				'schedule'      => true,
			)
		);
		Store::start_scan();
		$first = (string) Store::state()['scan_id'];
		Scheduler::start_weekly();
		$this->assertSame( $first, (string) Store::state()['scan_id'] );
		$this->assertNotFalse( get_option( 'cokama_lc_last_weekly_skip', false ) );
	}

	/**
	 * @return void
	 */
	public function test_uninstall_drops_table_and_options() {
		update_option( 'cokama_lc_settings', array( 'schedule' => false ) );
		update_option( 'cokama_lc_scan_state', array( 'phase' => 'done' ) );
		Installer::install();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'cokama-link-checker/cokama-link-checker.php' );
		}
		global $wpdb;
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		$last = (string) $wpdb->last_query;

		$this->assertFalse( get_option( 'cokama_lc_settings', false ) );
		$this->assertFalse( get_option( 'cokama_lc_scan_state', false ) );
		$this->assertFalse( get_option( 'cokama_lc_db_version', false ) );
		$this->assertStringContainsString( 'cokama_lc_links', $last );
		$this->assertMatchesRegularExpression( '/DROP (TEMPORARY )?TABLE/i', $last );
	}
}
