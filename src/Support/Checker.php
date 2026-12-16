<?php
/**
 * Safe HEAD/GET client that grades redirects by their final status.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Support;

/**
 * Checks one URL through WordPress's safe HTTP API.
 */
final class Checker {

	const TIMEOUT    = 8;
	const REDIRECTS  = 3;
	const GET_BYTES  = 32768;
	const USER_AGENT = 'Cokama Link Checker/1.2.22 (+https://cokama.com/plugins/link-checker/)';

	/**
	 * Check one absolute URL and return group, code chain and final URL.
	 *
	 * @param string $url Absolute URL.
	 * @return array{group:string,code:string,final_url:string,error:string}
	 */
	public static function check( $url ) {
		$url = Host::strip_fragment( (string) $url );
		$got = self::request( $url );
		if ( '' !== $got['error'] ) {
			$kind = $got['error'];
			return array(
				'group'     => Status::group( 0, $kind ),
				'code'      => $kind,
				'final_url' => '',
				'error'     => $got['message'],
			);
		}

		$code     = (int) $got['code'];
		$location = (string) $got['location'];
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) && '' !== $location ) {
			$next     = Host::resolve( $location, $url, home_url( '/' ) );
			$followed = self::follow_redirects( $next, 1, array( $code ) );
			return self::grade_redirect( $followed );
		}

		return array(
			'group'     => Status::group( $code ),
			'code'      => (string) $code,
			'final_url' => '',
			'error'     => '',
		);
	}

	/**
	 * HEAD, then a capped GET when HEAD is a 4xx or is not a useful status.
	 *
	 * @param string $url URL.
	 * @return array{code:int,location:string,error:string,message:string}
	 */
	private static function request( $url ) {
		$args     = array(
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
			$kind = Status::error_kind( $response->get_error_code(), $response->get_error_message() );
			return array(
				'code'     => 0,
				'location' => '',
				'error'    => $kind,
				'message'  => $response->get_error_message(),
			);
		}
		return array(
			'code'     => (int) wp_remote_retrieve_response_code( $response ),
			'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
			'error'    => '',
			'message'  => '',
		);
	}

	/**
	 * Whether HEAD failed in a recoverable way or returned any 4xx / 501 / 0.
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
		if ( $code >= 400 && $code <= 499 ) {
			return true;
		}
		if ( in_array( $code, array( 501, 0 ), true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Follow Location up to REDIRECTS hops. Each hop is a fresh safe request.
	 *
	 * @param string                $url   Next URL.
	 * @param int                   $hop   Hop count.
	 * @param array<int,int|string> $chain Status codes already seen.
	 * @return array{too_many:bool,url:string,code:int,chain:array<int,int|string>,error:string,message:string}
	 */
	private static function follow_redirects( $url, $hop, array $chain ) {
		if ( $hop >= self::REDIRECTS || '' === $url ) {
			return array(
				'too_many' => $hop >= self::REDIRECTS,
				'url'      => $url,
				'code'     => 0,
				'chain'    => $chain,
				'error'    => '',
				'message'  => '',
			);
		}
		$got  = self::request( $url );
		$code = (int) $got['code'];
		if ( '' !== $got['error'] ) {
			$chain[] = $got['error'];
			return array(
				'too_many' => false,
				'url'      => $url,
				'code'     => 0,
				'chain'    => $chain,
				'error'    => $got['error'],
				'message'  => $got['message'],
			);
		}
		$chain[]  = $code;
		$location = (string) $got['location'];
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) && '' !== $location ) {
			$next = Host::resolve( $location, $url, home_url( '/' ) );
			return self::follow_redirects( $next, $hop + 1, $chain );
		}
		return array(
			'too_many' => false,
			'url'      => $url,
			'code'     => $code,
			'chain'    => $chain,
			'error'    => '',
			'message'  => '',
		);
	}

	/**
	 * Map a followed redirect chain to a UI group using the final status.
	 *
	 * @param array<string,mixed> $followed Follow result.
	 * @return array{group:string,code:string,final_url:string,error:string}
	 */
	private static function grade_redirect( array $followed ) {
		$final_url = isset( $followed['url'] ) ? (string) $followed['url'] : '';
		$chain     = isset( $followed['chain'] ) && is_array( $followed['chain'] ) ? $followed['chain'] : array();
		$code_str  = implode( ' -> ', array_map( 'strval', $chain ) );
		if ( ! empty( $followed['too_many'] ) ) {
			return array(
				'group'     => Status::GROUP_UNVERIFIED,
				'code'      => __( 'Too many redirects', 'cokama-link-checker' ),
				'final_url' => $final_url,
				'error'     => '',
			);
		}
		$error = isset( $followed['error'] ) ? (string) $followed['error'] : '';
		$code  = isset( $followed['code'] ) ? (int) $followed['code'] : 0;
		$group = Status::group( $code, $error );
		if ( $code >= 200 && $code <= 299 ) {
			$group = Status::GROUP_REDIRECTED;
		}
		return array(
			'group'     => $group,
			'code'      => '' !== $code_str ? $code_str : (string) $code,
			'final_url' => $final_url,
			'error'     => isset( $followed['message'] ) ? (string) $followed['message'] : '',
		);
	}
}
