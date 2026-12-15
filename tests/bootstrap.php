<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cokama\LinkChecker
 */

$cokama_lc_root = dirname( __DIR__ );

require_once $cokama_lc_root . '/vendor/autoload.php';

$cokama_lc_prefixed = $cokama_lc_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_lc_prefixed ) ) {
	require_once $cokama_lc_prefixed;
}

$cokama_lc_suite = getenv( 'COKAMA_LC_TESTSUITE' );
if ( ! $cokama_lc_suite ) {
	$cokama_lc_suite = 'unit';
}

if ( 'integration' !== $cokama_lc_suite && ! function_exists( '__' ) ) {
	/**
	 * Minimal gettext fallback for unit tests.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return $text;
	}
}

if ( 'integration' === $cokama_lc_suite ) {
	$cokama_lc_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_lc_wp_tests ) {
		$cokama_lc_wp_tests = $cokama_lc_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_lc_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_lc_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $cokama_lc_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $cokama_lc_root ) {
			$plugin = $cokama_lc_root . '/cokama-link-checker.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
				add_action(
					'init',
					static function () {
						\Cokama\LinkChecker\Plugin::instance()->boot();
					},
					5
				);
			}
		}
	);

	require_once $cokama_lc_wp_tests . '/includes/bootstrap.php';
}
