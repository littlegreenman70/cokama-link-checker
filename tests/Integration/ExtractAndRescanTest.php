<?php
/**
 * Extraction batches and rescan history (LC1, LC2).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Tests\Integration;

use IWorksIE\LinkChecker\Support\Installer;
use IWorksIE\LinkChecker\Support\Scanner;
use IWorksIE\LinkChecker\Support\Status;
use IWorksIE\LinkChecker\Support\Store;
use WP_UnitTestCase;

/**
 * Scan persistence.
 */
final class ExtractAndRescanTest extends WP_UnitTestCase {

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		Installer::install();
		update_option(
			'iwielc_settings',
			array(
				'post_types'    => array( 'post' ),
				'post_statuses' => array( 'publish' ),
				'custom_fields' => false,
				'scan_menus'    => false,
				'schedule'      => false,
			)
		);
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
		$post_id = $this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<p><a href="https://example.org/keep">Keep</a> <a href="https://example.org/gone">Gone</a></p>',
			)
		);
		Store::start_scan();
		Scanner::tick();
		while ( in_array( Store::state()['phase'], array( 'extract_posts', 'extract_menus', 'prune' ), true ) ) {
			Scanner::tick();
		}
		$rows = Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 50 ) );
		$keep_id = 0;
		foreach ( $rows as $row ) {
			if ( false !== strpos( (string) $row['url'], 'keep' ) ) {
				$keep_id = (int) $row['id'];
				Store::apply_result(
					$keep_id,
					array(
						'group'     => Status::GROUP_OK,
						'code'      => '200',
						'final_url' => '',
					)
				);
			}
		}
		$this->assertNotSame( 0, $keep_id );
		$before = Store::get( $keep_id );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p><a href="https://example.org/keep">Keep</a></p>',
			)
		);

		Store::start_scan();
		Scanner::tick();
		while ( in_array( Store::state()['phase'], array( 'extract_posts', 'extract_menus', 'prune' ), true ) ) {
			Scanner::tick();
		}

		$after = Store::get( $keep_id );
		$this->assertNotNull( $after );
		$this->assertSame( Status::GROUP_OK, $after['status_group'] );
		$this->assertSame( $before['last_checked'], $after['last_checked'] );

		$urls = array();
		foreach ( Store::query( array( 'status_group' => 'all', 'paged' => 1, 'per_page' => 50 ) ) as $row ) {
			$urls[] = $row['url'];
		}
		$joined = implode( ' ', $urls );
		$this->assertStringContainsString( 'keep', $joined );
		$this->assertStringNotContainsString( 'gone', $joined );
	}
}
