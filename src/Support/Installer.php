<?php
/**
 * Table install, upgrade (dbDelta) and network activation.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Support;

/**
 * Creates and upgrades `{$wpdb->prefix}cokama_lc_links`.
 */
final class Installer {

	const DB_VERSION        = '1.0.1';
	const DB_VERSION_OPTION = 'cokama_lc_db_version';
	const CACHE_OPTION      = 'cokama_lc_url_cache';

	/**
	 * Run install on every site when network-activated.
	 *
	 * @param bool $network_wide Network activation.
	 * @return void
	 */
	public static function activate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Install the table on a newly created network site.
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public static function activate_new_site( $site ) {
		if ( ! $site instanceof \WP_Site ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Upgrade the table when the stored schema version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$current = get_option( self::DB_VERSION_OPTION, '' );
		if ( self::DB_VERSION === $current ) {
			return;
		}
		self::install();
	}

	/**
	 * Create or upgrade the links table and drop the old URL cache option.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		delete_option( self::CACHE_OPTION );
		self::prepare_unique_post_url();
		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(20) NOT NULL DEFAULT 'post',
			url_hash char(64) NOT NULL,
			url text NOT NULL,
			anchor_text varchar(255) NOT NULL DEFAULT '',
			status_group varchar(20) NOT NULL DEFAULT 'unchecked',
			status_code varchar(64) NOT NULL DEFAULT '',
			final_url text,
			last_checked datetime DEFAULT NULL,
			previous_status varchar(20) NOT NULL DEFAULT '',
			ignored tinyint(1) NOT NULL DEFAULT 0,
			scan_id varchar(24) NOT NULL DEFAULT '',
			checked_scan_id varchar(24) DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_url (post_id,url_hash),
			KEY status_group (status_group),
			KEY scan_id (scan_id),
			KEY checked_scan_id (checked_scan_id)
		) {$charset_collate};";
		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Drop this plugin's table, options and cron on every site, then network options.
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
			self::delete_network_options();
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Prefixed table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cokama_lc_links';
	}

	/**
	 * Delete duplicate (post_id, url_hash) rows and drop the old non-unique index.
	 *
	 * @return void
	 */
	private static function prepare_unique_post_url() {
		global $wpdb;
		$table = self::table();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $found !== $table ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table; keep the lowest id.
		$wpdb->query( "DELETE t1 FROM {$wpdb->prefix}cokama_lc_links t1 INNER JOIN {$wpdb->prefix}cokama_lc_links t2 ON t1.post_id = t2.post_id AND t1.url_hash = t2.url_hash AND t1.id > t2.id" );
		$indexes = $wpdb->get_results( "SHOW INDEX FROM {$wpdb->prefix}cokama_lc_links WHERE Key_name = 'post_url'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $indexes ) || empty( $indexes ) ) {
			return;
		}
		$non_unique = isset( $indexes[0]['Non_unique'] ) ? (int) $indexes[0]['Non_unique'] : 1;
		if ( 1 === $non_unique ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- replace KEY with UNIQUE KEY via dbDelta.
			$wpdb->query( "ALTER TABLE {$wpdb->prefix}cokama_lc_links DROP INDEX post_url" );
		}
	}

	/**
	 * Drop the table, options and cron for the current site.
	 *
	 * @return void
	 */
	private static function uninstall_site() {
		global $wpdb;
		wp_clear_scheduled_hook( 'cokama_lc_weekly_scan' );
		wp_clear_scheduled_hook( 'cokama_lc_cron_batch' );
		delete_option( self::CACHE_OPTION );
		$prefix  = 'cokama_lc_';
		$options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
		if ( is_array( $options ) ) {
			foreach ( $options as $option ) {
				delete_option( $option );
			}
		}
		$transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
		if ( is_array( $transients ) ) {
			foreach ( $transients as $transient_option ) {
				if ( 0 === strpos( $transient_option, '_transient_timeout_' ) ) {
					delete_transient( substr( $transient_option, strlen( '_transient_timeout_' ) ) );
					continue;
				}
				if ( 0 === strpos( $transient_option, '_transient_' ) ) {
					delete_transient( substr( $transient_option, strlen( '_transient_' ) ) );
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall drops only this plugin's table.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cokama_lc_links" );
	}

	/**
	 * Delete network-wide sitemeta for this plugin.
	 *
	 * @return void
	 */
	private static function delete_network_options() {
		global $wpdb;
		$prefix       = 'cokama_lc_';
		$site_options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
		if ( ! is_array( $site_options ) ) {
			return;
		}
		foreach ( $site_options as $site_option ) {
			delete_site_option( $site_option );
		}
	}
}
