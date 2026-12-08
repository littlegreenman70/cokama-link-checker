<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package Cokama\LinkChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'COKAMA_LC_VERSION' ) ) {
	define( 'COKAMA_LC_VERSION', '1.2.21' );
}
if ( ! defined( 'COKAMA_LC_FILE' ) ) {
	define( 'COKAMA_LC_FILE', '/tmp/cokama-link-checker/cokama-link-checker.php' );
}
if ( ! defined( 'COKAMA_LC_PATH' ) ) {
	define( 'COKAMA_LC_PATH', '/tmp/cokama-link-checker/' );
}
if ( ! defined( 'COKAMA_LC_URL' ) ) {
	define( 'COKAMA_LC_URL', 'https://example.com/wp-content/plugins/cokama-link-checker/' );
}
if ( ! defined( 'COKAMA_LC_MIN_PHP' ) ) {
	define( 'COKAMA_LC_MIN_PHP', '7.4' );
}
if ( ! defined( 'COKAMA_LC_MIN_WP' ) ) {
	define( 'COKAMA_LC_MIN_WP', '6.5' );
}

if ( ! class_exists( '\Cokama\LinkChecker\Vendor\Cokama\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
