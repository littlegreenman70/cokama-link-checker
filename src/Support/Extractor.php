<?php
/**
 * Pull hrefs out of HTML (blocks and classic). Fragments are stripped by Host::resolve.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker\Support;

/**
 * Link extraction. Skips mailto, tel, javascript and fragment-only hrefs.
 */
final class Extractor {

	/**
	 * Collect unique http(s) links from HTML.
	 *
	 * @param string $html     HTML (block markup or classic).
	 * @param string $base_url Permalink used to resolve relative hrefs.
	 * @param string $home_url Site home URL.
	 * @return array<int,array{url:string,anchor:string}>
	 */
	public static function from_html( $html, $base_url, $home_url ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return array();
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$wrapped  = '<?xml encoding="utf-8" ?><div>' . $html . '</div>';
		$dom->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$out   = array();
		$seen  = array();
		$nodes = $dom->getElementsByTagName( 'a' );
		foreach ( $nodes as $node ) {
			if ( ! $node instanceof \DOMElement ) {
				continue;
			}
			$href = trim( (string) $node->getAttribute( 'href' ) );
			$url  = Host::resolve( $href, $base_url, $home_url );
			if ( '' === $url ) {
				continue;
			}
			$key = $url . "\n" . trim( (string) $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'url'    => $url,
				'anchor' => self::clip_anchor( (string) $node->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			);
		}
		return $out;
	}

	/**
	 * Trim and cap anchor text at 255 characters.
	 *
	 * @param string $text Anchor text.
	 * @return string
	 */
	private static function clip_anchor( $text ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( strlen( $text ) > 255 ) {
			return substr( $text, 0, 252 ) . '...';
		}
		return $text;
	}
}
