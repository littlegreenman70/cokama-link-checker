<?php
/**
 * Same-site host matching, URL resolution and hashing.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * URL / host helpers that do not call WordPress.
 */
final class Host {

	/**
	 * Bare host and www twin for a hostname.
	 *
	 * @param string $host Hostname.
	 * @return array{0:string,1:string} Bare, www.
	 */
	public static function twins( $host ) {
		$host = strtolower( (string) $host );
		$host = preg_replace( '/:\d+$/', '', $host );
		$bare = (string) preg_replace( '/^www\./', '', (string) $host );
		return array( $bare, 'www.' . $bare );
	}

	/**
	 * Whether $url is on the same site as $home_url, accepting the www twin.
	 *
	 * Other subdomains are treated as external.
	 *
	 * @param string $url      Candidate URL (may be relative).
	 * @param string $home_url Site home URL.
	 * @return bool
	 */
	public static function is_same_site( $url, $home_url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		if ( 0 === strpos( $url, '#' ) ) {
			return false;
		}
		$parts = self::parse( $url );
		if ( empty( $parts ) ) {
			return false;
		}
		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host ) {
			return true;
		}
		$home_parts = self::parse( $home_url );
		$home_host  = is_array( $home_parts ) && isset( $home_parts['host'] ) ? strtolower( (string) $home_parts['host'] ) : '';
		if ( '' === $home_host ) {
			return false;
		}
		$twins = self::twins( $home_host );
		return in_array( $host, $twins, true );
	}

	/**
	 * Resolve a possibly relative URL against a base, keep only http(s), strip fragments.
	 *
	 * Same-site www twins are rewritten to the real home host.
	 *
	 * @param string $url      Link href.
	 * @param string $base_url Page URL used to resolve relative links.
	 * @param string $home_url Site home URL (authoritative host).
	 * @return string Absolute URL, or empty if the href should be skipped.
	 */
	public static function resolve( $url, $base_url, $home_url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( '#' === $url[0] ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$home_parts = self::parse( $home_url );
			$scheme     = isset( $home_parts['scheme'] ) ? $home_parts['scheme'] : 'https';
			$url        = $scheme . ':' . $url;
		} elseif ( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $url, $matches ) ) {
			$scheme = strtolower( (string) $matches[1] );
			if ( 'http' !== $scheme && 'https' !== $scheme ) {
				return '';
			}
		} else {
			$url = self::join_relative( $base_url, $url );
		}

		$parts = self::parse( $url );
		if ( empty( $parts['host'] ) ) {
			return self::strip_fragment( $url );
		}
		if ( ! self::is_same_site( $url, $home_url ) ) {
			return self::strip_fragment( self::build_url( $parts ) );
		}
		$home_parts = self::parse( $home_url );
		if ( is_array( $home_parts ) && ! empty( $home_parts['host'] ) ) {
			$parts['host']   = $home_parts['host'];
			$parts['scheme'] = isset( $home_parts['scheme'] ) ? $home_parts['scheme'] : ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' );
			if ( isset( $home_parts['port'] ) ) {
				$parts['port'] = $home_parts['port'];
			} else {
				unset( $parts['port'] );
			}
		}
		return self::strip_fragment( self::build_url( $parts ) );
	}

	/**
	 * SHA-256 of a URL with its fragment removed.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function hash( $url ) {
		return hash( 'sha256', self::strip_fragment( (string) $url ) );
	}

	/**
	 * Remove a #fragment from a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function strip_fragment( $url ) {
		$url      = (string) $url;
		$hash_pos = strpos( $url, '#' );
		if ( false === $hash_pos ) {
			return $url;
		}
		return substr( $url, 0, $hash_pos );
	}

	/**
	 * Join a relative path onto a base URL, including ../, ./ and query-only links.
	 *
	 * @param string $base     Base URL.
	 * @param string $relative Relative path.
	 * @return string
	 */
	public static function join_relative( $base, $relative ) {
		$base_parts = self::parse( $base );
		if ( empty( $base_parts['scheme'] ) || empty( $base_parts['host'] ) ) {
			return $relative;
		}
		$split     = self::split_relative( $relative );
		$path      = $split['path'];
		$query     = $split['query'];
		$had_query = $split['had_query'];
		unset( $base_parts['fragment'] );

		if ( '' === $path && $had_query ) {
			$base_parts['query'] = $query;
			return self::build_url( $base_parts );
		}

		if ( 0 === strpos( $path, '/' ) ) {
			$base_parts['path'] = self::normalize_path( $path );
			if ( $had_query ) {
				$base_parts['query'] = $query;
			} else {
				unset( $base_parts['query'] );
			}
			return self::build_url( $base_parts );
		}

		$dir = isset( $base_parts['path'] ) ? $base_parts['path'] : '/';
		if ( substr( $dir, -1 ) !== '/' ) {
			$dir = (string) preg_replace( '#/[^/]*$#', '/', $dir );
		}
		$base_parts['path'] = self::normalize_path( $dir . $path );
		if ( $had_query ) {
			$base_parts['query'] = $query;
		} else {
			unset( $base_parts['query'] );
		}
		return self::build_url( $base_parts );
	}

	/**
	 * Parse a URL. Uses wp_parse_url when WordPress is loaded.
	 *
	 * @param string $url URL.
	 * @return array<string,mixed>
	 */
	public static function parse( $url ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			$parts = wp_parse_url( $url );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit tests run without WordPress.
			$parts = parse_url( $url );
		}
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Split a relative href into path and query, dropping the fragment.
	 *
	 * @param string $relative Relative href.
	 * @return array{path:string,query:string,had_query:bool}
	 */
	private static function split_relative( $relative ) {
		$relative = self::strip_fragment( (string) $relative );
		$had      = false;
		$query    = '';
		$qpos     = strpos( $relative, '?' );
		if ( false !== $qpos ) {
			$had      = true;
			$query    = substr( $relative, $qpos + 1 );
			$relative = substr( $relative, 0, $qpos );
		}
		return array(
			'path'      => $relative,
			'query'     => $query,
			'had_query' => $had,
		);
	}

	/**
	 * Resolve . and .. segments in a path.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function normalize_path( $path ) {
		$trailing = ( '' !== $path && '/' === substr( $path, -1 ) );
		$parts    = explode( '/', $path );
		$stack    = array();
		foreach ( $parts as $seg ) {
			if ( '.' === $seg || '' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				if ( ! empty( $stack ) ) {
					array_pop( $stack );
				}
				continue;
			}
			$stack[] = $seg;
		}
		$out = '/' . implode( '/', $stack );
		if ( $trailing && '/' !== $out ) {
			$out .= '/';
		}
		return $out;
	}

	/**
	 * Rebuild a URL from parse_url parts.
	 *
	 * @param array<string,mixed> $parts Parts.
	 * @return string
	 */
	private static function build_url( array $parts ) {
		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '';
		$user   = isset( $parts['user'] ) ? $parts['user'] : '';
		$pass   = isset( $parts['pass'] ) ? ':' . $parts['pass'] : '';
		$auth   = ( '' !== $user ) ? $user . $pass . '@' : '';
		$host   = isset( $parts['host'] ) ? $parts['host'] : '';
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? $parts['path'] : '';
		$query  = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		$frag   = isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '';
		return $scheme . $auth . $host . $port . $path . $query . $frag;
	}
}
