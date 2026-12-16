<?php
/**
 * Scan scope and weekly schedule settings.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Support;

/**
 * Option `cokama_lc_settings`.
 */
final class Settings {

	const OPTION = 'cokama_lc_settings';

	/**
	 * Default scan scope.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'post_types'    => array( 'post', 'page' ),
			'post_statuses' => array( 'publish' ),
			'custom_fields' => false,
			'scan_menus'    => true,
			'schedule'      => false,
		);
	}

	/**
	 * Stored settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return self::sanitize( $stored );
	}

	/**
	 * Sanitize posted or stored settings.
	 *
	 * @param array<string,mixed> $input Raw.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}
		$defaults = self::defaults();
		$types    = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $type ) {
				$key = sanitize_key( (string) $type );
				if ( '' !== $key ) {
					$types[] = $key;
				}
			}
		}
		$statuses = array();
		if ( isset( $input['post_statuses'] ) && is_array( $input['post_statuses'] ) ) {
			foreach ( $input['post_statuses'] as $status ) {
				$key = sanitize_key( (string) $status );
				if ( '' !== $key ) {
					$statuses[] = $key;
				}
			}
		}
		return array(
			'post_types'    => $types ? array_values( array_unique( $types ) ) : $defaults['post_types'],
			'post_statuses' => $statuses ? array_values( array_unique( $statuses ) ) : $defaults['post_statuses'],
			'custom_fields' => ! empty( $input['custom_fields'] ),
			'scan_menus'    => array_key_exists( 'scan_menus', $input ) ? ! empty( $input['scan_menus'] ) : true,
			'schedule'      => ! empty( $input['schedule'] ),
		);
	}
}
