<?php
/**
 * Link rows: upsert on rescan, prune vanished links (LC2).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Persistence for `{$wpdb->prefix}iwielc_links`.
 */
final class Store {

	const SCAN_OPTION  = 'iwielc_scan_state';
	const CACHE_OPTION = 'iwielc_url_cache';

	/**
	 * @return string
	 */
	public static function table() {
		return Installer::table();
	}

	/**
	 * Start a scan without truncating (LC2).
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
		delete_option( self::CACHE_OPTION );
		return $state;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function state() {
		$state = get_option( self::SCAN_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array<string,mixed> $state State.
	 * @return void
	 */
	public static function save_state( array $state ) {
		update_option( self::SCAN_OPTION, $state, false );
	}

	/**
	 * Upsert one extracted link. Keeps last_checked and previous status.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param string              $scan_id Scan id.
	 * @return void
	 */
	public static function upsert_extracted( array $row, $scan_id ) {
		global $wpdb;
		$table    = self::table();
		$post_id  = isset( $row['post_id'] ) ? absint( $row['post_id'] ) : 0;
		$url      = isset( $row['url'] ) ? (string) $row['url'] : '';
		$hash     = Host::hash( $url );
		$anchor   = isset( $row['anchor'] ) ? substr( (string) $row['anchor'], 0, 255 ) : '';
		$otype    = isset( $row['object_type'] ) ? sanitize_key( (string) $row['object_type'] ) : 'post';
		$existing = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table.
			$wpdb->prepare(
				"SELECT id, last_checked, status_group, status_code, previous_status, ignored FROM {$table} WHERE post_id = %d AND url_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from prefix.
				$post_id,
				$hash
			),
			ARRAY_A
		);
		$data     = array(
			'object_type' => $otype,
			'url_hash'    => $hash,
			'url'         => $url,
			'anchor_text' => $anchor,
			'scan_id'     => $scan_id,
			'post_id'     => $post_id,
		);
		if ( is_array( $existing ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$table,
				$data,
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);
			return;
		}
		$data['status_group']    = Status::GROUP_UNCHECKED;
		$data['status_code']     = '';
		$data['final_url']       = '';
		$data['last_checked']    = null;
		$data['previous_status'] = '';
		$data['ignored']         = 0;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table,
			$data,
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
	}

	/**
	 * Remove rows whose links were not seen in this scan (LC2).
	 *
	 * @param string $scan_id Scan id.
	 * @return int Rows deleted.
	 */
	public static function prune_vanished( $scan_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE scan_id <> %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from prefix.
				$scan_id
			)
		);
	}

	/**
	 * Apply a check result. Copies current status into previous_status.
	 *
	 * @param int                 $id     Row id.
	 * @param array<string,mixed> $result Result.
	 * @return void
	 */
	public static function apply_result( $id, array $result ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT status_group FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);
		$prev  = is_array( $row ) ? (string) $row['status_group'] : '';
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			array(
				'previous_status' => $prev,
				'status_group'    => isset( $result['group'] ) ? (string) $result['group'] : Status::GROUP_UNVERIFIED,
				'status_code'     => isset( $result['code'] ) ? (string) $result['code'] : '',
				'final_url'       => isset( $result['final_url'] ) ? (string) $result['final_url'] : '',
				'last_checked'    => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Apply a cached result to every unchecked row with that URL hash in this scan.
	 *
	 * @param string              $hash    URL hash.
	 * @param array<string,mixed> $result  Result.
	 * @return void
	 */
	public static function apply_cached_hash( $hash, array $result ) {
		global $wpdb;
		$table = self::table();
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE url_hash = %s AND ignored = 0 AND status_group = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$hash,
				Status::GROUP_UNCHECKED
			)
		);
		if ( ! is_array( $ids ) ) {
			return;
		}
		foreach ( $ids as $id ) {
			self::apply_result( (int) $id, $result );
		}
	}

	/**
	 * Unchecked, not-ignored rows for the checker.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public static function unchecked( $limit = 50 ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, url, url_hash FROM {$table} WHERE ignored = 0 AND status_group = %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				Status::GROUP_UNCHECKED,
				(int) $limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return int
	 */
	public static function unchecked_count() {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE ignored = 0 AND status_group = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				Status::GROUP_UNCHECKED
			)
		);
	}

	/**
	 * @param int  $id     Row id.
	 * @param bool $ignore Ignore.
	 * @return void
	 */
	public static function set_ignored( $id, $ignore ) {
		global $wpdb;
		$table = self::table();
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			array(
				'ignored'      => $ignore ? 1 : 0,
				'status_group' => $ignore ? Status::GROUP_IGNORED : Status::GROUP_UNCHECKED,
			),
			array( 'id' => (int) $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * @param array<string,string> $args Query args (status_group, s).
	 * @return array<int,array<string,mixed>>
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table  = self::table();
		$where  = array( '1=1' );
		$params = array();
		$group  = isset( $args['status_group'] ) ? sanitize_key( (string) $args['status_group'] ) : '';
		if ( '' !== $group && 'all' !== $group ) {
			if ( Status::GROUP_IGNORED === $group ) {
				$where[] = 'ignored = 1';
			} else {
				$where[]  = 'ignored = 0 AND status_group = %s';
				$params[] = $group;
			}
		} elseif ( Status::GROUP_IGNORED !== $group ) {
			$where[] = 'ignored = 0';
		}
		$search = isset( $args['s'] ) ? (string) $args['s'] : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(url LIKE %s OR anchor_text LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		if ( isset( $args['paged'] ) && isset( $args['per_page'] ) ) {
			$per      = max( 1, (int) $args['per_page'] );
			$page     = max( 1, (int) $args['paged'] );
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = $per;
			$params[] = ( $page - 1 ) * $per;
		}
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from whitelist.
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param array<string,string> $args Query args.
	 * @return int
	 */
	public static function count( array $args ) {
		global $wpdb;
		$table  = self::table();
		$where  = array( '1=1' );
		$params = array();
		$group  = isset( $args['status_group'] ) ? sanitize_key( (string) $args['status_group'] ) : '';
		if ( '' !== $group && 'all' !== $group ) {
			if ( Status::GROUP_IGNORED === $group ) {
				$where[] = 'ignored = 1';
			} else {
				$where[]  = 'ignored = 0 AND status_group = %s';
				$params[] = $group;
			}
		} elseif ( Status::GROUP_IGNORED !== $group ) {
			$where[] = 'ignored = 0';
		}
		$search = isset( $args['s'] ) ? (string) $args['s'] : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(url LIKE %s OR anchor_text LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$sql = 'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . implode( ' AND ', $where );
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Counts per group for tabs.
	 *
	 * @return array<string,int>
	 */
	public static function group_counts() {
		global $wpdb;
		$table  = self::table();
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
		$rows   = $wpdb->get_results( "SELECT status_group, ignored, COUNT(*) AS c FROM {$table} GROUP BY status_group, ignored", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param string $hash URL hash.
	 * @return array<string,mixed>|null
	 */
	public static function cache_get( $hash ) {
		$cache = get_option( self::CACHE_OPTION, array() );
		if ( ! is_array( $cache ) || ! isset( $cache[ $hash ] ) || ! is_array( $cache[ $hash ] ) ) {
			return null;
		}
		return $cache[ $hash ];
	}

	/**
	 * @param string              $hash   URL hash.
	 * @param array<string,mixed> $result Result.
	 * @return void
	 */
	public static function cache_set( $hash, array $result ) {
		$cache = get_option( self::CACHE_OPTION, array() );
		if ( ! is_array( $cache ) ) {
			$cache = array();
		}
		$cache[ $hash ] = $result;
		update_option( self::CACHE_OPTION, $cache, false );
	}

	/**
	 * @return string
	 */
	private static function new_scan_id() {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 24 );
		}
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 24 );
	}
}
