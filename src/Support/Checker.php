<?php
/**
 * Safe HEAD/GET client (LC3) with per-run URL cache (LC4).
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Checks one URL.
 */
final class Checker {

	const TIMEOUT    = 8;
	const REDIRECTS  = 3;
	const GET_BYTES  = 32768;
	const USER_AGENT = 'iWorks.ie Link Checker/1.0 (+https://iworks.ie/wp-tools/link-checker/)';

	/**
	 * @param string $url Absolute URL.
	 * @return array{group:string,code:string,final_url:string,error:string}
	 */
	public static function check( $url ) {
		$url  = (string) $url;
		$args = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'cookies'     => array(),
			'user-agent'  => self::USER_AGENT,
			'sslverify'   => true,
		);

		$response = wp_safe_remote_head( $url, $args );
		if ( self::should_get( $response ) ) {
			$get_args                        = $args;
			$get_args['limit_response_size'] = self::GET_BYTES;
			$response                        = wp_safe_remote_get( $url, $get_args );
		}

		if ( is_wp_error( $response ) ) {
			$kind  = Status::error_kind( $response->get_error_code(), $response->get_error_message() );
			$group = Status::group( 0, $kind );
			return array(
				'group'     => $group,
				'code'      => $kind,
				'final_url' => '',
				'error'     => $response->get_error_message(),
			);
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = (string) wp_remote_retrieve_header( $response, 'location' );
		$final    = '';
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) && '' !== $location ) {
			$final = Host::resolve( $location, $url, home_url( '/' ) );
			$final = self::follow_redirects( $final, 1 );
		}

		return array(
			'group'     => Status::group( $code ),
			'code'      => (string) $code,
			'final_url' => $final,
			'error'     => '',
		);
	}

	/**
	 * HEAD failed or is not a useful status: fall back to GET.
	 *
	 * @param mixed $response Response or WP_Error.
	 * @return bool
	 */
	private static function should_get( $response ) {
		if ( is_wp_error( $response ) ) {
			$kind = Status::error_kind( $response->get_error_code(), $response->get_error_message() );
			return 'timeout' !== $kind && 'dns' !== $kind && 'refused' !== $kind;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 405, 501, 0 ), true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Follow Location up to REDIRECTS hops; return the last URL seen.
	 *
	 * @param string $url  Next URL.
	 * @param int    $hop  Hop count.
	 * @return string
	 */
	private static function follow_redirects( $url, $hop ) {
		if ( $hop >= self::REDIRECTS || '' === $url ) {
			return $url;
		}
		$response = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'cookies'     => array(),
				'user-agent'  => self::USER_AGENT,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $url;
		}
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = (string) wp_remote_retrieve_header( $response, 'location' );
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) && '' !== $location ) {
			$next = Host::resolve( $location, $url, home_url( '/' ) );
			return self::follow_redirects( $next, $hop + 1 );
		}
		return $url;
	}
}
