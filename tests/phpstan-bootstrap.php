<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package IWorksIE\LinkChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'IWIELC_VERSION' ) ) {
	define( 'IWIELC_VERSION', '1.2.19' );
}
if ( ! defined( 'IWIELC_FILE' ) ) {
	define( 'IWIELC_FILE', '/tmp/iworksie-link-checker/iworksie-link-checker.php' );
}
if ( ! defined( 'IWIELC_PATH' ) ) {
	define( 'IWIELC_PATH', '/tmp/iworksie-link-checker/' );
}
if ( ! defined( 'IWIELC_URL' ) ) {
	define( 'IWIELC_URL', 'https://example.com/wp-content/plugins/iworksie-link-checker/' );
}
if ( ! defined( 'IWIELC_MIN_PHP' ) ) {
	define( 'IWIELC_MIN_PHP', '7.4' );
}
if ( ! defined( 'IWIELC_MIN_WP' ) ) {
	define( 'IWIELC_MIN_WP', '6.5' );
}

if ( ! class_exists( '\IWorksIE\LinkChecker\Vendor\IWorksIE\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
