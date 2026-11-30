<?php
/**
 * Honest status groups for HTTP codes and transport errors.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Maps HTTP codes and transport errors to UI groups.
 */
final class Status {

	const GROUP_OK         = 'ok';
	const GROUP_BROKEN     = 'broken';
	const GROUP_SERVER     = 'server_error';
	const GROUP_UNVERIFIED = 'unverified';
	const GROUP_REDIRECTED = 'redirected';
	const GROUP_UNCHECKED  = 'unchecked';
	const GROUP_IGNORED    = 'ignored';

	/**
	 * Group a result.
	 *
	 * @param int    $code  HTTP status, or 0 when no response.
	 * @param string $error Transport error: dns, refused, timeout, or empty.
	 * @return string One of the GROUP_* constants.
	 */
	public static function group( $code, $error = '' ) {
		$code  = (int) $code;
		$error = (string) $error;
		if ( 'timeout' === $error || 'blocked' === $error || 'other' === $error ) {
			return self::GROUP_UNVERIFIED;
		}
		if ( 'dns' === $error || 'refused' === $error ) {
			return self::GROUP_BROKEN;
		}
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			return self::GROUP_BROKEN;
		}
		if ( $code >= 500 && $code <= 599 ) {
			return self::GROUP_SERVER;
		}
		if ( in_array( $code, array( 401, 403, 429, 999 ), true ) ) {
			return self::GROUP_UNVERIFIED;
		}
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
			return self::GROUP_REDIRECTED;
		}
		if ( $code >= 200 && $code <= 299 ) {
			return self::GROUP_OK;
		}
		if ( 0 === $code ) {
			return self::GROUP_BROKEN;
		}
		return self::GROUP_UNVERIFIED;
	}

	/**
	 * Classify a WP_Error code / message into dns, refused, timeout, or other.
	 *
	 * @param string $wp_code    WP_Error code.
	 * @param string $wp_message WP_Error message.
	 * @return string
	 */
	public static function error_kind( $wp_code, $wp_message ) {
		$hay = strtolower( $wp_code . ' ' . $wp_message );
		if ( false !== strpos( $hay, 'timed out' ) || false !== strpos( $hay, 'timeout' ) || ( 'http_request_failed' === $wp_code && false !== strpos( $hay, 'cURL error 28' ) ) ) {
			return 'timeout';
		}
		if ( false !== strpos( $hay, 'could not resolve' ) || false !== strpos( $hay, 'name or service not known' ) || false !== strpos( $hay, 'cURL error 6' ) ) {
			return 'dns';
		}
		if ( false !== strpos( $hay, 'connection refused' ) || false !== strpos( $hay, 'cURL error 7' ) ) {
			return 'refused';
		}
		if ( false !== strpos( $hay, 'http_request_not_executed' ) || false !== strpos( $hay, 'user has been restricted' ) || false !== strpos( $hay, 'local' ) || false !== strpos( $hay, 'private' ) ) {
			return 'blocked';
		}
		return 'other';
	}

	/**
	 * Plain-English label for a group.
	 *
	 * @param string $group Group.
	 * @return string
	 */
	public static function label( $group ) {
		switch ( $group ) {
			case self::GROUP_OK:
				return __( 'OK', 'iworksie-link-checker' );
			case self::GROUP_BROKEN:
				return __( 'Broken', 'iworksie-link-checker' );
			case self::GROUP_SERVER:
				return __( 'Server error', 'iworksie-link-checker' );
			case self::GROUP_UNVERIFIED:
				return __( "Couldn't verify", 'iworksie-link-checker' );
			case self::GROUP_REDIRECTED:
				return __( 'Redirected', 'iworksie-link-checker' );
			case self::GROUP_IGNORED:
				return __( 'Ignored', 'iworksie-link-checker' );
			default:
				return __( 'Not checked yet', 'iworksie-link-checker' );
		}
	}
}
