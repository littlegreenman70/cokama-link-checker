<?php
/**
 * Admin screen: Scan, Results, Settings.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Admin;

use IWorksIE\LinkChecker\Support\Csv;
use IWorksIE\LinkChecker\Support\Scheduler;
use IWorksIE\LinkChecker\Support\Settings;
use IWorksIE\LinkChecker\Support\Store;
use IWorksIE\LinkChecker\Vendor\IWorksIE\Core\Core;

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
		add_action( 'admin_post_iwielc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_iwielc_export_csv', array( $this, 'export_csv' ) );
	}

	/**
	 * Render the plugin admin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'iworksie-link-checker' ) );
		}
		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => array(
					'scan'     => __( 'Scan', 'iworksie-link-checker' ),
					'results'  => __( 'Results', 'iworksie-link-checker' ),
					'settings' => __( 'Settings', 'iworksie-link-checker' ),
				),
			),
			function ( $active ) {
				if ( isset( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['updated'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our redirect.
					echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'iworksie-link-checker' ) . '</p></div>';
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
		echo '<div class="notice notice-error" id="iwielc-error" hidden></div>';
		echo '<p>' . esc_html__( 'Checks links in small batches of five, with a one-second pause between batches, so shared hosting stays happy. It never edits your posts.', 'iworksie-link-checker' ) . '</p>';
		echo '<p class="iwielc-progress-wrap"><span class="iwielc-progress-label" id="iwielc-progress-label">' . esc_html__( 'Not running.', 'iworksie-link-checker' ) . '</span></p>';
		echo '<div class="iwielc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="iwielc-bar"><span></span></div>';
		$in_progress = ! empty( $state['phase'] ) && 'done' !== $state['phase'];
		echo '<p class="iwielc-actions">';
		echo '<button type="button" class="button button-primary" id="iwielc-start">' . esc_html__( 'Start scan', 'iworksie-link-checker' ) . '</button> ';
		echo '<button type="button" class="button" id="iwielc-pause" disabled>' . esc_html__( 'Pause', 'iworksie-link-checker' ) . '</button> ';
		echo '<button type="button" class="button" id="iwielc-resume"' . ( $in_progress ? '' : ' disabled' ) . '>' . esc_html__( 'Resume', 'iworksie-link-checker' ) . '</button>';
		echo '</p>';
		if ( $in_progress ) {
			echo '<p class="description">' . esc_html__( 'A scan is already in progress. Resume to continue from where it stopped.', 'iworksie-link-checker' ) . '</p>';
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
		$group  = isset( $_GET['status_group'] ) ? sanitize_key( wp_unslash( (string) $_GET['status_group'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$export = admin_url( 'admin-post.php' );
		echo '<div class="notice notice-error" id="iwielc-error" hidden></div>';
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="iworksie-link-checker" />';
		echo '<input type="hidden" name="tab" value="results" />';
		echo '<input type="hidden" name="status_group" value="' . esc_attr( $group ) . '" />';
		$table->views();
		$table->search_box( __( 'Search URLs or anchors', 'iworksie-link-checker' ), 'iwielc' );
		$table->display();
		echo '</form>';
		echo '<form method="post" action="' . esc_url( $export ) . '">';
		echo '<input type="hidden" name="action" value="iwielc_export_csv" />';
		echo '<input type="hidden" name="status_group" value="' . esc_attr( $group ) . '" />';
		echo '<input type="hidden" name="s" value="' . esc_attr( $search ) . '" />';
		wp_nonce_field( 'iwielc_export_csv' );
		submit_button( __( 'Export this view as CSV', 'iworksie-link-checker' ), 'secondary', 'submit', false );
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
		echo '<input type="hidden" name="action" value="iwielc_save_settings" />';
		wp_nonce_field( 'iwielc_save_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__( 'Post types to scan', 'iworksie-link-checker' ) . '</th><td>';
		foreach ( $types as $type ) {
			if ( ! $type instanceof \WP_Post_Type ) {
				continue;
			}
			$checked = in_array( $type->name, $s['post_types'], true ) ? ' checked' : '';
			echo '<label><input type="checkbox" name="post_types[]" value="' . esc_attr( $type->name ) . '"' . $checked . ' /> ' . esc_html( $type->label ) . '</label><br />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $checked is a fixed attribute.
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Post statuses', 'iworksie-link-checker' ) . '</th><td>';
		foreach ( array(
			'publish' => __( 'Published', 'iworksie-link-checker' ),
			'draft'   => __( 'Draft', 'iworksie-link-checker' ),
			'private' => __( 'Private', 'iworksie-link-checker' ),
		) as $st => $label ) {
			$checked = in_array( $st, $s['post_statuses'], true ) ? ' checked' : '';
			echo '<label><input type="checkbox" name="post_statuses[]" value="' . esc_attr( $st ) . '"' . $checked . ' /> ' . esc_html( $label ) . '</label><br />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</td></tr>';
		$cf = ! empty( $s['custom_fields'] ) ? ' checked' : '';
		$mn = ! empty( $s['scan_menus'] ) ? ' checked' : '';
		$sc = ! empty( $s['schedule'] ) ? ' checked' : '';
		echo '<tr><th>' . esc_html__( 'Custom fields', 'iworksie-link-checker' ) . '</th><td><label><input type="checkbox" name="custom_fields" value="1"' . $cf . ' /> ' . esc_html__( 'Also scan custom field values (off by default).', 'iworksie-link-checker' ) . '</label></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Menus', 'iworksie-link-checker' ) . '</th><td><label><input type="checkbox" name="scan_menus" value="1"' . $mn . ' /> ' . esc_html__( 'Scan custom links in menus (on by default).', 'iworksie-link-checker' ) . '</label></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Weekly background scan', 'iworksie-link-checker' ) . '</th><td>';
		echo '<label><input type="checkbox" name="schedule" value="1"' . $sc . ' /> ' . esc_html__( 'Once a week, check five links every five minutes until finished (off by default).', 'iworksie-link-checker' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="description">' . esc_html( Scheduler::next_run_label() ) . '</p>';
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Save settings', 'iworksie-link-checker' ) );
		echo '</form>';
	}

	/**
	 * Save settings and redirect with updated=1.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'iworksie-link-checker' ) );
		}
		check_admin_referer( 'iwielc_save_settings' );
		$clean = Settings::sanitize(
			array(
				'post_types'    => isset( $_POST['post_types'] ) ? (array) wp_unslash( $_POST['post_types'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::sanitize.
				'post_statuses' => isset( $_POST['post_statuses'] ) ? (array) wp_unslash( $_POST['post_statuses'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				'custom_fields' => ! empty( $_POST['custom_fields'] ),
				'scan_menus'    => ! empty( $_POST['scan_menus'] ),
				'schedule'      => ! empty( $_POST['schedule'] ),
			)
		);
		update_option( Settings::OPTION, $clean );
		Scheduler::sync( (bool) $clean['schedule'] );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'iworksie-link-checker',
					'tab'     => 'settings',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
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
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'iworksie-link-checker' ) );
		}
		check_admin_referer( 'iwielc_export_csv' );
		Csv::stream(
			array(
				'status_group' => isset( $_POST['status_group'] ) ? sanitize_key( wp_unslash( (string) $_POST['status_group'] ) ) : 'all',
				's'            => isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['s'] ) ) : '',
			)
		);
	}
}
