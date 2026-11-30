<?php
/**
 * Extract and check orchestration for one AJAX or cron tick.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * One AJAX / cron tick of a scan.
 */
final class Scanner {

	const EXTRACT_BATCH = 50;
	const LOCK_OPTION   = 'iwielc_tick_lock';
	const LOCK_TTL      = 60;

	/**
	 * Advance the scan one step. Returns a payload for the admin UI.
	 *
	 * @return array<string,mixed>
	 */
	public static function tick() {
		if ( ! self::acquire_lock() ) {
			$out            = self::status();
			$out['busy']    = true;
			$out['message'] = __( 'Another check is already running. Trying again shortly.', 'iworksie-link-checker' );
			return $out;
		}
		try {
			return self::tick_unlocked();
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Current scan progress without taking a lock or advancing the scan.
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$state = Store::state();
		$msg   = '';
		if ( ! empty( $state['paused'] ) ) {
			$msg = __( 'Paused.', 'iworksie-link-checker' );
		}
		return self::payload( $state, $msg );
	}

	/**
	 * Collect links from up to 50 posts in this request.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function extract_posts( array $state ) {
		$settings            = Settings::get();
		$offset              = isset( $state['post_offset'] ) ? (int) $state['post_offset'] : 0;
		$query               = new \WP_Query(
			array(
				'post_type'              => $settings['post_types'],
				'post_status'            => $settings['post_statuses'],
				'posts_per_page'         => self::EXTRACT_BATCH,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => false,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => (bool) $settings['custom_fields'],
				'update_post_term_cache' => false,
			)
		);
		$state['post_total'] = (int) $query->found_posts;
		$home                = home_url( '/' );
		$scan_id             = (string) $state['scan_id'];

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				$post = get_post( $post );
			}
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$html = $post->post_content;
			if ( function_exists( 'do_blocks' ) && has_blocks( $html ) ) {
				$html = do_blocks( $html );
			}
			$base = get_permalink( $post );
			if ( ! is_string( $base ) || '' === $base ) {
				$base = $home;
			}
			$links = Extractor::from_html( $html, $base, $home );
			if ( $settings['custom_fields'] ) {
				$links = array_merge( $links, self::from_custom_fields( $post, $base, $home ) );
			}
			foreach ( $links as $link ) {
				$link['post_id']     = (int) $post->ID;
				$link['object_type'] = 'post';
				Store::upsert_extracted( $link, $scan_id );
			}
		}

		$state['post_offset'] = $offset + self::EXTRACT_BATCH;
		if ( $state['post_offset'] >= $state['post_total'] ) {
			$state['phase'] = ! empty( $settings['scan_menus'] ) ? 'extract_menus' : 'prune';
		}
		return $state;
	}

	/**
	 * Collect custom menu item URLs.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function extract_menus( array $state ) {
		$home    = home_url( '/' );
		$scan_id = (string) $state['scan_id'];
		$menus   = wp_get_nav_menus();
		if ( ! is_array( $menus ) ) {
			$menus = array();
		}
		foreach ( $menus as $menu ) {
			$menu_items = wp_get_nav_menu_items( $menu->term_id );
			if ( ! is_array( $menu_items ) ) {
				continue;
			}
			foreach ( $menu_items as $item ) {
				if ( ! $item instanceof \WP_Post ) {
					continue;
				}
				$type = (string) get_post_meta( $item->ID, '_menu_item_type', true );
				if ( 'custom' !== $type ) {
					continue;
				}
				$url = Host::resolve( (string) get_post_meta( $item->ID, '_menu_item_url', true ), $home, $home );
				if ( '' === $url ) {
					continue;
				}
				Store::upsert_extracted(
					array(
						'post_id'     => (int) $item->ID,
						'object_type' => 'menu',
						'url'         => $url,
						'anchor'      => get_the_title( $item ),
					),
					$scan_id
				);
			}
		}
		$state['phase'] = 'prune';
		return $state;
	}

	/**
	 * Pull http(s) URLs from public custom field values.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $base Permalink.
	 * @param string   $home Home URL.
	 * @return array<int,array{url:string,anchor:string}>
	 */
	private static function from_custom_fields( $post, $base, $home ) {
		$out  = array();
		$meta = get_post_meta( $post->ID );
		if ( ! is_array( $meta ) ) {
			return $out;
		}
		foreach ( $meta as $key => $values ) {
			if ( 0 === strpos( (string) $key, '_' ) ) {
				continue;
			}
			if ( ! is_array( $values ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				if ( ! is_string( $value ) || ( false === strpos( $value, 'http' ) && false === strpos( $value, '/' ) ) ) {
					continue;
				}
				if ( false !== strpos( $value, '<' ) ) {
					$out = array_merge( $out, Extractor::from_html( $value, $base, $home ) );
					continue;
				}
				$url = Host::resolve( $value, $base, $home );
				if ( '' !== $url ) {
					$out[] = array(
						'url'    => $url,
						'anchor' => '',
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Check up to five URLs, at most two per host, reusing results for the same hash.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function check_batch( array $state ) {
		$scan_id    = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		$candidates = Store::unchecked( 40, $scan_id );
		if ( empty( $candidates ) ) {
			$state['phase'] = 'done';
			return $state;
		}
		$picked = Politeness::pick( $candidates, Politeness::BATCH_SIZE, Politeness::PER_HOST );
		foreach ( $picked as $row ) {
			$fresh = Store::get( (int) $row['id'] );
			if ( is_array( $fresh ) && isset( $fresh['checked_scan_id'] ) && (string) $fresh['checked_scan_id'] === $scan_id ) {
				continue;
			}
			$hash   = (string) $row['url_hash'];
			$result = Checker::check( (string) $row['url'] );
			Store::apply_result( (int) $row['id'], $result, $scan_id );
			Store::apply_cached_hash( $hash, $result, $scan_id );
		}
		$state['check_done'] = isset( $state['check_done'] ) ? (int) $state['check_done'] + count( $picked ) : count( $picked );
		if ( 0 === Store::unchecked_count( $scan_id ) ) {
			$state['phase'] = 'done';
		}
		return $state;
	}

	/**
	 * JSON payload for the admin progress UI.
	 *
	 * @param array<string,mixed> $state   State.
	 * @param string              $message Message.
	 * @return array<string,mixed>
	 */
	private static function payload( array $state, $message ) {
		$scan_id   = isset( $state['scan_id'] ) ? (string) $state['scan_id'] : '';
		$unchecked = Store::unchecked_count( $scan_id );
		$counts    = Store::group_counts();
		$total     = isset( $state['post_total'] ) ? (int) $state['post_total'] : 0;
		$offset    = isset( $state['post_offset'] ) ? (int) $state['post_offset'] : 0;
		$phase     = isset( $state['phase'] ) ? (string) $state['phase'] : '';
		$percent   = 0;
		if ( 'extract_posts' === $phase || 'extract_menus' === $phase || 'prune' === $phase ) {
			$percent = $total > 0 ? (int) min( 50, round( ( $offset / max( 1, $total ) ) * 50 ) ) : 5;
		} elseif ( 'check' === $phase ) {
			$done    = isset( $state['check_done'] ) ? (int) $state['check_done'] : 0;
			$remain  = $unchecked;
			$all     = $done + $remain;
			$percent = 50 + ( $all > 0 ? (int) round( ( $done / $all ) * 50 ) : 0 );
		} elseif ( 'done' === $phase ) {
			$percent = 100;
		}
		return array(
			'phase'       => $phase,
			'percent'     => $percent,
			'message'     => $message,
			'paused'      => ! empty( $state['paused'] ),
			'busy'        => false,
			'error'       => isset( $state['error'] ) ? (string) $state['error'] : '',
			'counts'      => $counts,
			'unchecked'   => $unchecked,
			'post_offset' => $offset,
			'post_total'  => $total,
			'done'        => 'done' === $phase,
		);
	}

	/**
	 * Advance one step with the tick lock already held.
	 *
	 * @return array<string,mixed>
	 */
	private static function tick_unlocked() {
		$state = Store::state();
		if ( empty( $state['phase'] ) ) {
			$state = Store::start_scan();
		}
		if ( ! empty( $state['paused'] ) ) {
			return self::payload( $state, __( 'Paused.', 'iworksie-link-checker' ) );
		}

		$phase = (string) $state['phase'];
		if ( 'extract_posts' === $phase ) {
			$state = self::extract_posts( $state );
		} elseif ( 'extract_menus' === $phase ) {
			$state = self::extract_menus( $state );
		} elseif ( 'prune' === $phase ) {
			Store::prune_vanished( (string) $state['scan_id'] );
			$state['phase']      = 'check';
			$state['check_done'] = 0;
			Store::save_state( $state );
		} elseif ( 'check' === $phase ) {
			$state = self::check_batch( $state );
		}

		Store::save_state( $state );
		return self::payload( $state, '' );
	}

	/**
	 * Take the short tick lock, or take over a lock older than 60 seconds.
	 *
	 * @return bool
	 */
	private static function acquire_lock() {
		$now = time();
		// WordPress still accepts the autoload string 'no'; that is the atomic lock from the review.
		if ( add_option( self::LOCK_OPTION, $now, '', 'no' ) ) { // @phpstan-ignore argument.type
			return true;
		}
		$existing = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $existing > 0 && ( $now - $existing ) < self::LOCK_TTL ) {
			return false;
		}
		update_option( self::LOCK_OPTION, $now, false );
		return true;
	}

	/**
	 * Drop the tick lock.
	 *
	 * @return void
	 */
	private static function release_lock() {
		delete_option( self::LOCK_OPTION );
	}
}
