<?php
/**
 * Per-host request limits for a check batch.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Picks at most $batch_size URLs, with at most $per_host from the same host.
 */
final class Politeness {

	const BATCH_SIZE = 5;
	const PER_HOST   = 2;

	/**
	 * Pick at most $batch_size URLs, with at most $per_host from the same host.
	 *
	 * @param array<int,array<string,mixed>> $rows       Rows with a `url` key.
	 * @param int                            $batch_size Max links this batch.
	 * @param int                            $per_host   Max per host.
	 * @return array<int,array<string,mixed>>
	 */
	public static function pick( array $rows, $batch_size = self::BATCH_SIZE, $per_host = self::PER_HOST ) {
		$batch_size = max( 1, (int) $batch_size );
		$per_host   = max( 1, (int) $per_host );
		$counts     = array();
		$out        = array();
		foreach ( $rows as $row ) {
			if ( count( $out ) >= $batch_size ) {
				break;
			}
			$url  = isset( $row['url'] ) ? (string) $row['url'] : '';
			$host = self::host_of( $url );
			if ( ! isset( $counts[ $host ] ) ) {
				$counts[ $host ] = 0;
			}
			if ( $counts[ $host ] >= $per_host ) {
				continue;
			}
			++$counts[ $host ];
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Lowercase host of a URL, or empty.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host_of( $url ) {
		$parts = Host::parse( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		return strtolower( (string) $parts['host'] );
	}
}
