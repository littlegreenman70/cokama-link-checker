<?php
/**
 * Uninstall cleanup for iWorks.ie Gentle Link Checker.
 *
 * @package IWorksIE\LinkChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'iwielc_weekly_scan' );
wp_clear_scheduled_hook( 'iwielc_cron_batch' );

$iwielc_prefix = 'iwielc_';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$iwielc_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( $iwielc_prefix ) . '%'
	)
);

if ( is_array( $iwielc_options ) ) {
	foreach ( $iwielc_options as $iwielc_option ) {
		delete_option( $iwielc_option );
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$iwielc_transients = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_' . $iwielc_prefix ) . '%',
		$wpdb->esc_like( '_transient_timeout_' . $iwielc_prefix ) . '%'
	)
);

if ( is_array( $iwielc_transients ) ) {
	foreach ( $iwielc_transients as $iwielc_transient_option ) {
		if ( 0 === strpos( $iwielc_transient_option, '_transient_timeout_' ) ) {
			$iwielc_key = substr( $iwielc_transient_option, strlen( '_transient_timeout_' ) );
			delete_transient( $iwielc_key );
			continue;
		}
		if ( 0 === strpos( $iwielc_transient_option, '_transient_' ) ) {
			$iwielc_key = substr( $iwielc_transient_option, strlen( '_transient_' ) );
			delete_transient( $iwielc_key );
		}
	}
}

$iwielc_table = $wpdb->prefix . 'iwielc_links';
$iwielc_table = str_replace( '`', '', $iwielc_table );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall drops only this plugin's table.
$wpdb->query( "DROP TABLE IF EXISTS `{$iwielc_table}`" );

if ( is_multisite() ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$iwielc_site_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( $iwielc_prefix ) . '%'
		)
	);
	if ( is_array( $iwielc_site_options ) ) {
		foreach ( $iwielc_site_options as $iwielc_site_option ) {
			delete_site_option( $iwielc_site_option );
		}
	}
}
