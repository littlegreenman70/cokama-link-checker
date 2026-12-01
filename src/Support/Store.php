<?php
/**
 * Link rows: upsert on rescan, prune vanished links, record check results.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Support;

/**
 * Persistence for `{$wpdb->prefix}cokama_lc_links`.
 */
final class Store {

	const SCAN_OPTION = 'cokama_lc_scan_state';

	/**
	 * Prefixed table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		return Installer::table();
	}

	/**
	 * Start a scan without truncating existing rows.
	 *
	 * @return array<string,mixed>
	 */
	public static function start_scan() {
		$state = array(
			'phase'       => 'extract_posts',
			'scan_id'     => self::new_scan_id(),
			'post_offset' => 0,
			'post_total'  => 0,
			'check_done'  => 0,
			'paused'      => false,
			'error'       => '',
			'started'     => time(),
		);
		update_option( self::SCAN_OPTION, $state, false );
		return $state;
	}

	/**
	 * Current scan state option.
	 *
	 * @return array<string,mixed>
	 */
	public static function state() {
		$state = get_option( self::SCAN_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Persist scan state.
	 *
	 * @param array<string,mixed> $state State.
	 * @return void
	 */
	public static function save_state( array $state ) {
		update_option( self::SCAN_OPTION, $state, false );
	}

	/**
	 * Insert or update one extracted link. Keeps status, previous status and last checked.
	 *
	 * @param array<string,mixed> $row     Row.
	 * @param string              $scan_id Scan id.
	 * @return void
	 */
	public static function upsert_extracted( array $row, $scan_id ) {
		global $wpdb;
		$post_id = isset( $row['post_id'] ) ? absint( $row['post_id'] ) : 0;
		$url     = isset( $row['url'] ) ? (string) $row['url'] : '';
		$hash    = Host::hash( $url );
		$anchor  = isset( $row['anchor'] ) ? substr( (string) $row['anchor'], 0, 255 ) : '';
		$otype   = isset( $row['object_type'] ) ? sanitize_key( (string) $row['object_type'] ) : 'post';
		$scan_id = (string) $scan_id;
		$empty   = '';
		$zero    = 0;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cokama_lc_links (post_id, object_type, url_hash, url, anchor_text, scan_id, status_group, status_code, final_url, last_checked, previous_status, ignored, checked_scan_id) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, NULL, %s, %d, NULL) ON DUPLICATE KEY UPDATE object_type = %s, url = %s, anchor_text = %s, scan_id = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from prefix.
				$post_id,
				$otype,
				$hash,
				$url,
				$anchor,
				$scan_id,
				Status::GROUP_UNCHECKED,
				$empty,
				$empty,
				$empty,
				$zero,
				$otype,
				$url,
				$anchor,
				$scan_id
			)
		);
	}

	/**
	 * Remove rows whose links were not seen in this scan.
	 *
	 * @param string $scan_id Scan id.
	 * @return int Rows deleted.
	 */
	public static function prune_vanished( $scan_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}cokama_lc_links WHERE scan_id <> %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from prefix.
				$scan_id
			)
		);
	}

	/**
	 * Apply a check result. Copies current status into previous_status.
	 *
	 * @param int                 $id      Row id.
	 * @param array<string,mixed> $result  Result.
	 * @param string              $scan_id Scan that produced this result.
	 * @return void
	 */
	public static function apply_result( $id, array $result, $scan_id = '' ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT status_group FROM {$wpdb->prefix}cokama_lc_links WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);
		$prev  = is_array( $row ) ? (string) $row['status_group'] : '';
		if ( '' === $scan_id ) {
			$state   = self::state();
			$scan_id = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		}
		$data    = array(
			'previous_status' => $prev,
			'status_group'    => isset( $result['group'] ) ? (string) $result['group'] : Status::GROUP_UNVERIFIED,
			'status_code'     => isset( $result['code'] ) ? (string) $result['code'] : '',
			'final_url'       => isset( $result['final_url'] ) ? (string) $result['final_url'] : '',
			'last_checked'    => current_time( 'mysql' ),
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s' );
		if ( '' !== $scan_id ) {
			$data['checked_scan_id'] = $scan_id;
			$formats[]               = '%s';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			$data,
			array( 'id' => (int) $id ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Copy a result onto every not-yet-checked row with that URL hash.
	 *
	 * @param string              $hash    URL hash.
	 * @param array<string,mixed> $result  Result.
	 * @param string              $scan_id Current scan id.
	 * @return void
	 */
	public static function apply_cached_hash( $hash, array $result, $scan_id = '' ) {
		global $wpdb;
		if ( '' === $scan_id ) {
			$state   = self::state();
			$scan_id = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		}
		if ( '' === $scan_id ) {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}cokama_lc_links WHERE url_hash = %s AND ignored = 0 AND checked_scan_id IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$hash
				)
			);
		} else {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}cokama_lc_links WHERE url_hash = %s AND ignored = 0 AND (checked_scan_id IS NULL OR checked_scan_id <> %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$hash,
					$scan_id
				)
			);
		}
		if ( ! is_array( $ids ) ) {
			return;
		}
		foreach ( $ids as $id ) {
			self::apply_result( (int) $id, $result, $scan_id );
		}
	}

	/**
	 * Not-ignored rows that have not been checked in this scan.
	 *
	 * @param int    $limit   Limit.
	 * @param string $scan_id Current scan id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function unchecked( $limit = 50, $scan_id = '' ) {
		global $wpdb;
		if ( '' === $scan_id ) {
			$state   = self::state();
			$scan_id = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		}
		if ( '' === $scan_id ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT id, url, url_hash FROM {$wpdb->prefix}cokama_lc_links WHERE ignored = 0 AND checked_scan_id IS NULL ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					(int) $limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT id, url, url_hash FROM {$wpdb->prefix}cokama_lc_links WHERE ignored = 0 AND (checked_scan_id IS NULL OR checked_scan_id <> %s) ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$scan_id,
					(int) $limit
				),
				ARRAY_A
			);
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many not-ignored rows still need a check in this scan.
	 *
	 * @param string $scan_id Current scan id.
	 * @return int
	 */
	public static function unchecked_count( $scan_id = '' ) {
		global $wpdb;
		if ( '' === $scan_id ) {
			$state   = self::state();
			$scan_id = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		}
		if ( '' === $scan_id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}cokama_lc_links WHERE ignored = 0 AND checked_scan_id IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}cokama_lc_links WHERE ignored = 0 AND (checked_scan_id IS NULL OR checked_scan_id <> %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$scan_id
			)
		);
	}

	/**
	 * Mark a row ignored, or put it back on the unchecked list.
	 *
	 * @param int  $id     Row id.
	 * @param bool $ignore Ignore.
	 * @return void
	 */
	public static function set_ignored( $id, $ignore ) {
		global $wpdb;
		$table = self::table();
		$data  = array(
			'ignored'      => $ignore ? 1 : 0,
			'status_group' => $ignore ? Status::GROUP_IGNORED : Status::GROUP_UNCHECKED,
		);
		$fmt   = array( '%d', '%s' );
		if ( ! $ignore ) {
			$data['checked_scan_id'] = null;
			$fmt[]                   = '%s';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			$data,
			array( 'id' => (int) $id ),
			$fmt,
			array( '%d' )
		);
	}

	/**
	 * Filtered list of rows for the results table or CSV export.
	 *
	 * @param array<string,string> $args Query args (status_group, s, paged, per_page).
	 * @return array<int,array<string,mixed>>
	 */
	public static function query( array $args ) {
		global $wpdb;
		$group         = isset( $args['status_group'] ) ? sanitize_key( (string) $args['status_group'] ) : 'all';
		$search        = isset( $args['s'] ) ? (string) $args['s'] : '';
		$like          = '%' . $wpdb->esc_like( $search ) . '%';
		$per           = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 5000;
		$page          = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		$offset        = ( $page - 1 ) * $per;
		$ignored_group = Status::GROUP_IGNORED;
		$rows          = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}cokama_lc_links WHERE ( (%s = 'all' AND ignored = 0) OR (%s = %s AND ignored = 1) OR (%s <> 'all' AND %s <> %s AND ignored = 0 AND status_group = %s) ) AND (%s = '' OR url LIKE %s OR anchor_text LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d",
				$group,
				$group,
				$ignored_group,
				$group,
				$group,
				$ignored_group,
				$group,
				$search,
				$like,
				$like,
				$per,
				$offset
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count of rows matching the results-table filters.
	 *
	 * @param array<string,string> $args Query args.
	 * @return int
	 */
	public static function count( array $args ) {
		global $wpdb;
		$group         = isset( $args['status_group'] ) ? sanitize_key( (string) $args['status_group'] ) : 'all';
		$search        = isset( $args['s'] ) ? (string) $args['s'] : '';
		$like          = '%' . $wpdb->esc_like( $search ) . '%';
		$ignored_group = Status::GROUP_IGNORED;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}cokama_lc_links WHERE ( (%s = 'all' AND ignored = 0) OR (%s = %s AND ignored = 1) OR (%s <> 'all' AND %s <> %s AND ignored = 0 AND status_group = %s) ) AND (%s = '' OR url LIKE %s OR anchor_text LIKE %s)",
				$group,
				$group,
				$ignored_group,
				$group,
				$group,
				$ignored_group,
				$group,
				$search,
				$like,
				$like
			)
		);
	}

	/**
	 * Counts per group for the results tabs.
	 *
	 * @return array<string,int>
	 */
	public static function group_counts() {
		global $wpdb;
		$counts = array(
			'all'                    => 0,
			Status::GROUP_BROKEN     => 0,
			Status::GROUP_SERVER     => 0,
			Status::GROUP_UNVERIFIED => 0,
			Status::GROUP_REDIRECTED => 0,
			Status::GROUP_OK         => 0,
			Status::GROUP_UNCHECKED  => 0,
			Status::GROUP_IGNORED    => 0,
		);
		$rows   = $wpdb->get_results( "SELECT status_group, ignored, COUNT(*) AS c FROM {$wpdb->prefix}cokama_lc_links GROUP BY status_group, ignored", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $rows ) ) {
			return $counts;
		}
		foreach ( $rows as $row ) {
			$n = (int) $row['c'];
			if ( ! empty( $row['ignored'] ) ) {
				$counts[ Status::GROUP_IGNORED ] += $n;
				continue;
			}
			$counts['all'] += $n;
			$g              = (string) $row['status_group'];
			if ( isset( $counts[ $g ] ) ) {
				$counts[ $g ] += $n;
			}
		}
		return $counts;
	}

	/**
	 * One row by id, or null.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}cokama_lc_links WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * New 24-character scan id.
	 *
	 * @return string
	 */
	private static function new_scan_id() {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 24 );
		}
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 24 );
	}
}
