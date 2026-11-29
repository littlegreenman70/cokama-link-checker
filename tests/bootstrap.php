<?php
/**
 * PHPUnit bootstrap.
 *
 * @package IWorksIE\LinkChecker
 */

$iwielc_root = dirname( __DIR__ );

require_once $iwielc_root . '/vendor/autoload.php';

$iwielc_prefixed = $iwielc_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $iwielc_prefixed ) ) {
	require_once $iwielc_prefixed;
}

$iwielc_suite = getenv( 'IWIELC_TESTSUITE' );
if ( ! $iwielc_suite ) {
	$iwielc_suite = 'unit';
}

if ( 'integration' === $iwielc_suite ) {
	$iwielc_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $iwielc_wp_tests ) {
		$iwielc_wp_tests = $iwielc_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $iwielc_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$iwielc_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $iwielc_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $iwielc_root ) {
			$plugin = $iwielc_root . '/iworksie-link-checker.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
				add_action(
					'init',
					static function () {
						\IWorksIE\LinkChecker\Plugin::instance()->boot();
					},
					5
				);
			}
		}
	);

	require_once $iwielc_wp_tests . '/includes/bootstrap.php';
}
