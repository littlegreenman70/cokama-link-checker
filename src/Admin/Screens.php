<?php
/**
 * Admin screen: Scan, Results, Settings.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Admin;

use Cokama\LinkChecker\Support\Csv;
use Cokama\LinkChecker\Support\Scheduler;
use Cokama\LinkChecker\Support\Settings;
use Cokama\LinkChecker\Support\Store;
use Cokama\LinkChecker\Vendor\Cokama\Core\Core;

/**
 * Renders the plugin page.
 */
final class Screens {

	/**
	 * Shared tools core.
	 *
	 * @var Core
	 */
	private $core;

	/**
	 * Store the core used for page chrome.
	 *
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * Register settings and CSV export post actions.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_cokama_lc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_cokama_lc_export_csv', array( $this, 'export_csv' ) );
	}

	/**
	 * Render the plugin admin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-link-checker' ) );
		}
		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => array(
					'scan'     => __( 'Scan', 'cokama-link-checker' ),
					'results'  => __( 'Results', 'cokama-link-checker' ),
					'settings' => __( 'Settings', 'cokama-link-checker' ),
				),
			),
			function ( $active ) {
				if ( isset( $_GET['updated'], $_GET['_wpnonce'] )
					&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_lc_updated' )
					&& '1' === sanitize_text_field( wp_unslash( (string) $_GET['updated'] ) ) ) {
					echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cokama-link-checker' ) . '</p></div>';
				}
				switch ( $active ) {
					case 'results':
						$this->render_results();
						break;
					case 'settings':
						$this->render_settings();
						break;
					default:
						$this->render_scan();
						break;
				}
			}
		);
	}

	/**
	 * Scan tab: start, pause, resume and progress.
	 *
	 * @return void
	 */
	private function render_scan() {
		$state = Store::state();
		echo '<div class="notice notice-error" id="cokama-lc-error" hidden></div>';
		echo '<p>' . esc_html__( 'Checks links in small batches of five, with a one-second pause between batches, so shared hosting stays happy. It never edits your posts.', 'cokama-link-checker' ) . '</p>';
		echo '<p class="cokama-lc-progress-wrap"><span class="cokama-lc-progress-label" id="cokama-lc-progress-label">' . esc_html__( 'Not running.', 'cokama-link-checker' ) . '</span></p>';
		echo '<div class="cokama-lc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="cokama-lc-bar"><span></span></div>';
		$in_progress = ! empty( $state['phase'] ) && 'done' !== $state['phase'];
		echo '<p class="cokama-lc-actions">';
		echo '<button type="button" class="button button-primary" id="cokama-lc-start">' . esc_html__( 'Start scan', 'cokama-link-checker' ) . '</button> ';
		echo '<button type="button" class="button" id="cokama-lc-pause" disabled>' . esc_html__( 'Pause', 'cokama-link-checker' ) . '</button> ';
		echo '<button type="button" class="button" id="cokama-lc-resume"' . ( $in_progress ? '' : ' disabled' ) . '>' . esc_html__( 'Resume', 'cokama-link-checker' ) . '</button>';
		echo '</p>';
		if ( $in_progress ) {
			echo '<p class="description">' . esc_html__( 'A scan is already in progress. Resume to continue from where it stopped.', 'cokama-link-checker' ) . '</p>';
		}
	}

	/**
	 * Results tab: filtered table and CSV export.
	 *
	 * @return void
	 */
	private function render_results() {
		if ( ! class_exists( '\WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		$table = new LinksTable();
		$table->prepare_items();
		$group  = 'all';
		$search = '';
		if ( isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_lc_results' ) ) {
			$group  = isset( $_GET['status_group'] ) ? sanitize_key( wp_unslash( (string) $_GET['status_group'] ) ) : 'all';
			$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '';
		}
		$export = admin_url( 'admin-post.php' );
		echo '<div class="notice notice-error" id="cokama-lc-error" hidden></div>';
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="cokama-link-checker" />';
		echo '<input type="hidden" name="tab" value="results" />';
		wp_nonce_field( 'cokama_lc_results', '_wpnonce', false );
		echo '<input type="hidden" name="status_group" value="' . esc_attr( $group ) . '" />';
		$table->views();
		$table->search_box( __( 'Search URLs or anchors', 'cokama-link-checker' ), 'cokama_lc' );
		$table->display();
		echo '</form>';
		echo '<form method="post" action="' . esc_url( $export ) . '">';
		echo '<input type="hidden" name="action" value="cokama_lc_export_csv" />';
		echo '<input type="hidden" name="status_group" value="' . esc_attr( $group ) . '" />';
		echo '<input type="hidden" name="s" value="' . esc_attr( $search ) . '" />';
		wp_nonce_field( 'cokama_lc_export_csv' );
		submit_button( __( 'Export this view as CSV', 'cokama-link-checker' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Settings tab: scan scope and weekly schedule.
	 *
	 * @return void
	 */
	private function render_settings() {
		$s     = Settings::get();
		$types = get_post_types( array( 'public' => true ), 'objects' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cokama_lc_save_settings" />';
		wp_nonce_field( 'cokama_lc_save_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__( 'Post types to scan', 'cokama-link-checker' ) . '</th><td>';
		foreach ( $types as $type ) {
			if ( ! $type instanceof \WP_Post_Type ) {
				continue;
			}
			echo '<label><input type="checkbox" name="post_types[]" value="' . esc_attr( $type->name ) . '"';
			if ( in_array( $type->name, $s['post_types'], true ) ) {
				echo ' checked="checked"';
			}
			echo ' /> ' . esc_html( $type->label ) . '</label><br />';
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Post statuses', 'cokama-link-checker' ) . '</th><td>';
		foreach ( array(
			'publish' => __( 'Published', 'cokama-link-checker' ),
			'draft'   => __( 'Draft', 'cokama-link-checker' ),
			'private' => __( 'Private', 'cokama-link-checker' ),
		) as $st => $label ) {
			echo '<label><input type="checkbox" name="post_statuses[]" value="' . esc_attr( $st ) . '"';
			if ( in_array( $st, $s['post_statuses'], true ) ) {
				echo ' checked="checked"';
			}
			echo ' /> ' . esc_html( $label ) . '</label><br />';
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Custom fields', 'cokama-link-checker' ) . '</th><td><label><input type="checkbox" name="custom_fields" value="1"';
		if ( ! empty( $s['custom_fields'] ) ) {
			echo ' checked="checked"';
		}
		echo ' /> ' . esc_html__( 'Also scan custom field values (off by default).', 'cokama-link-checker' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Menus', 'cokama-link-checker' ) . '</th><td><label><input type="checkbox" name="scan_menus" value="1"';
		if ( ! empty( $s['scan_menus'] ) ) {
			echo ' checked="checked"';
		}
		echo ' /> ' . esc_html__( 'Scan custom links in menus (on by default).', 'cokama-link-checker' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Weekly background scan', 'cokama-link-checker' ) . '</th><td>';
		echo '<label><input type="checkbox" name="schedule" value="1"';
		if ( ! empty( $s['schedule'] ) ) {
			echo ' checked="checked"';
		}
		echo ' /> ' . esc_html__( 'Once a week, check five links every five minutes until finished (off by default).', 'cokama-link-checker' ) . '</label>';
		echo '<p class="description">' . esc_html( Scheduler::next_run_label() ) . '</p>';
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Save settings', 'cokama-link-checker' ) );
		echo '</form>';
	}

	/**
	 * Save settings and redirect with updated=1.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-link-checker' ) );
		}
		check_admin_referer( 'cokama_lc_save_settings' );
		$clean = Settings::sanitize(
			array(
				'post_types'    => isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array(),
				'post_statuses' => isset( $_POST['post_statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_statuses'] ) ) : array(),
				'custom_fields' => ! empty( $_POST['custom_fields'] ),
				'scan_menus'    => ! empty( $_POST['scan_menus'] ),
				'schedule'      => ! empty( $_POST['schedule'] ),
			)
		);
		update_option( Settings::OPTION, $clean );
		Scheduler::sync( (bool) $clean['schedule'] );
		wp_safe_redirect(
			wp_nonce_url(
				add_query_arg(
					array(
						'page'    => 'cokama-link-checker',
						'tab'     => 'settings',
						'updated' => '1',
					),
					admin_url( 'admin.php' )
				),
				'cokama_lc_updated'
			)
		);
		exit;
	}

	/**
	 * Stream the current filtered view as CSV.
	 *
	 * @return void
	 */
	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-link-checker' ) );
		}
		check_admin_referer( 'cokama_lc_export_csv' );
		Csv::stream(
			array(
				'status_group' => isset( $_POST['status_group'] ) ? sanitize_key( wp_unslash( (string) $_POST['status_group'] ) ) : 'all',
				's'            => isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['s'] ) ) : '',
			)
		);
	}
}
