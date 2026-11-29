<?php
/**
 * Table install / upgrade (dbDelta) and network activation.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Creates `{$wpdb->prefix}iwielc_links`.
 */
final class Installer {

	const DB_VERSION        = '1.0.0';
	const DB_VERSION_OPTION = 'iwielc_db_version';

	/**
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
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
			status_code varchar(20) NOT NULL DEFAULT '',
			final_url text,
			last_checked datetime DEFAULT NULL,
			previous_status varchar(20) NOT NULL DEFAULT '',
			ignored tinyint(1) NOT NULL DEFAULT 0,
			scan_id varchar(24) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY post_url (post_id,url_hash),
			KEY status_group (status_group),
			KEY scan_id (scan_id)
		) {$charset_collate};";
		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'iwielc_links';
	}
}
