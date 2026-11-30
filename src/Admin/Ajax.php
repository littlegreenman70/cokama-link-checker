<?php
/**
 * Scan, recheck and ignore AJAX handlers.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Admin;

use IWorksIE\LinkChecker\Support\Checker;
use IWorksIE\LinkChecker\Support\Scanner;
use IWorksIE\LinkChecker\Support\Store;
use IWorksIE\LinkChecker\Vendor\IWorksIE\Core\Core;

/**
 * AJAX handlers. Every one checks manage_options and a nonce.
 */
final class Ajax {

	/**
	 * Shared tools core.
	 *
	 * @var Core
	 */
	private $core;

	/**
	 * Store the core used for capability checks.
	 *
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * Register AJAX actions.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'wp_ajax_iwielc_scan_start', array( $this, 'scan_start' ) );
		add_action( 'wp_ajax_iwielc_scan_tick', array( $this, 'scan_tick' ) );
		add_action( 'wp_ajax_iwielc_scan_pause', array( $this, 'scan_pause' ) );
		add_action( 'wp_ajax_iwielc_scan_resume', array( $this, 'scan_resume' ) );
		add_action( 'wp_ajax_iwielc_recheck', array( $this, 'recheck' ) );
		add_action( 'wp_ajax_iwielc_ignore', array( $this, 'ignore' ) );
	}

	/**
	 * Start a new scan and run the first tick.
	 *
	 * @return void
	 */
	public function scan_start() {
		$this->guard();
		Store::start_scan();
		wp_send_json_success( Scanner::tick() );
	}

	/**
	 * Advance one scan tick.
	 *
	 * @return void
	 */
	public function scan_tick() {
		$this->guard();
		wp_send_json_success( Scanner::tick() );
	}

	/**
	 * Pause the current scan.
	 *
	 * @return void
	 */
	public function scan_pause() {
		$this->guard();
		$state           = Store::state();
		$state['paused'] = true;
		Store::save_state( $state );
		wp_send_json_success( Scanner::status() );
	}

	/**
	 * Resume a paused scan and run one tick.
	 *
	 * @return void
	 */
	public function scan_resume() {
		$this->guard();
		$state           = Store::state();
		$state['paused'] = false;
		$state['error']  = '';
		Store::save_state( $state );
		wp_send_json_success( Scanner::tick() );
	}

	/**
	 * Recheck one stored URL.
	 *
	 * @return void
	 */
	public function recheck() {
		$this->guard();
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checks nonce.
		$row = Store::get( $id );
		if ( null === $row ) {
			wp_send_json_error(
				array(
					'message' => __( 'That link is no longer in the list. Run a scan again.', 'iworksie-link-checker' ),
				),
				404
			);
		}
		$result  = Checker::check( (string) $row['url'] );
		$state   = Store::state();
		$scan_id = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		Store::apply_result( $id, $result, $scan_id );
		wp_send_json_success( $result );
	}

	/**
	 * Ignore or stop ignoring one row.
	 *
	 * @return void
	 */
	public function ignore() {
		$this->guard();
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ignore = isset( $_POST['ignore'] ) ? (int) $_POST['ignore'] : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		Store::set_ignored( $id, 1 === $ignore );
		wp_send_json_success( array( 'ignored' => 1 === $ignore ) );
	}

	/**
	 * Require a valid nonce and manage_options.
	 *
	 * @return void
	 */
	private function guard() {
		check_ajax_referer( 'iwielc_scan', 'nonce' );
		$cap = (string) $this->core->config( 'capability' );
		if ( ! current_user_can( $cap ? $cap : 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to run the link checker.', 'iworksie-link-checker' ),
				),
				403
			);
		}
	}
}
