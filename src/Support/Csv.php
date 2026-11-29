<?php
/**
 * CSV export of the current filtered view (LC11).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Streams a CSV.
 */
final class Csv {

	/**
	 * @param array<string,string> $args Filter args.
	 * @return void
	 */
	public static function stream( array $args ) {
		$args['paged']    = 1;
		$args['per_page'] = 5000;
		$rows             = Store::query( $args );
		$filename         = 'iworksie-link-checker-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			return;
		}
		fputcsv( $out, array( 'url', 'status', 'code', 'anchor', 'post_id', 'last_checked', 'final_url' ) );
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					isset( $row['url'] ) ? $row['url'] : '',
					isset( $row['status_group'] ) ? $row['status_group'] : '',
					isset( $row['status_code'] ) ? $row['status_code'] : '',
					isset( $row['anchor_text'] ) ? $row['anchor_text'] : '',
					isset( $row['post_id'] ) ? $row['post_id'] : '',
					isset( $row['last_checked'] ) ? $row['last_checked'] : '',
					isset( $row['final_url'] ) ? $row['final_url'] : '',
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
		exit;
	}
}
