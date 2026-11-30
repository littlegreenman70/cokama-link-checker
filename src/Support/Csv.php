<?php
/**
 * CSV export of the current filtered view.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Streams a CSV of the filtered results.
 */
final class Csv {

	const BATCH = 500;

	/**
	 * Stream every matching row as CSV until the table is exhausted.
	 *
	 * @param array<string,string> $args Filter args.
	 * @return void
	 */
	public static function stream( array $args ) {
		$filename = 'iworksie-link-checker-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			return;
		}
		fputcsv( $out, array( 'url', 'status', 'code', 'anchor', 'post_id', 'last_checked', 'final_url' ) );
		$page = 1;
		do {
			$args['paged']    = $page;
			$args['per_page'] = self::BATCH;
			$rows             = Store::query( $args );
			foreach ( $rows as $row ) {
				fputcsv(
					$out,
					array(
						self::cell( isset( $row['url'] ) ? $row['url'] : '' ),
						self::cell( isset( $row['status_group'] ) ? $row['status_group'] : '' ),
						self::cell( isset( $row['status_code'] ) ? $row['status_code'] : '' ),
						self::cell( isset( $row['anchor_text'] ) ? $row['anchor_text'] : '' ),
						self::cell( isset( $row['post_id'] ) ? $row['post_id'] : '' ),
						self::cell( isset( $row['last_checked'] ) ? $row['last_checked'] : '' ),
						self::cell( isset( $row['final_url'] ) ? $row['final_url'] : '' ),
					)
				);
			}
			$count = count( $rows );
			++$page;
		} while ( $count >= self::BATCH );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
		exit;
	}

	/**
	 * Prefix formula-like cells so spreadsheets treat them as text.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function cell( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}
		$first = substr( $value, 0, 1 );
		if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
