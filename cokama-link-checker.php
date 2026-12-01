<?php
/**
 * Plugin Name:       Cokama Link Checker
 * Plugin URI:        https://iworks.ie/wp-tools/link-checker/
 * Description:       Checks links on your pages in small batches and lists broken, redirected and blocked ones. It never edits your content.
 * Version:           1.2.20
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://iworks.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-link-checker
 * Domain Path:       /languages
 *
 * @package Cokama\LinkChecker
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_LC_VERSION', '1.2.20' );
define( 'COKAMA_LC_FILE', __FILE__ );
define( 'COKAMA_LC_PATH', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_LC_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_LC_MIN_PHP', '7.4' );
define( 'COKAMA_LC_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function cokama_lc_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, COKAMA_LC_MIN_PHP, '<' ) ) {
	cokama_lc_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'Cokama Cokama Link Checker requires PHP %1$s or higher. This site is running PHP %2$s.', 'cokama-link-checker' ),
			COKAMA_LC_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, COKAMA_LC_MIN_WP, '<' ) ) {
	cokama_lc_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'Cokama Cokama Link Checker requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'cokama-link-checker' ),
			COKAMA_LC_MIN_WP,
			$wp_version
		)
	);
	return;
}

$cokama_lc_prefixed = COKAMA_LC_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $cokama_lc_prefixed ) ) {
	cokama_lc_requirements_notice(
		__( 'Cokama Cokama Link Checker is missing its vendor-prefixed library. Run composer install, or install the release zip from iworks.ie.', 'cokama-link-checker' )
	);
	return;
}
require_once $cokama_lc_prefixed;

$cokama_lc_autoload = COKAMA_LC_PATH . 'vendor/autoload.php';
if ( is_readable( $cokama_lc_autoload ) ) {
	require_once $cokama_lc_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'Cokama\\LinkChecker\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = COKAMA_LC_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\Cokama\LinkChecker\Vendor\Cokama\Core\Core' ) ) {
			cokama_lc_requirements_notice(
				__( 'Cokama Cokama Link Checker could not load its shared tools library.', 'cokama-link-checker' )
			);
			return;
		}
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_ajax() ) {
			return;
		}
		add_action(
			'init',
			static function () {
				\Cokama\LinkChecker\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		require_once COKAMA_LC_PATH . 'vendor-prefixed/autoload.php';
		$cokama_lc_autoload = COKAMA_LC_PATH . 'vendor/autoload.php';
		if ( is_readable( $cokama_lc_autoload ) ) {
			require_once $cokama_lc_autoload;
		}
		\Cokama\LinkChecker\Support\Installer::activate( (bool) $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( class_exists( '\Cokama\LinkChecker\Support\Scheduler' ) ) {
			\Cokama\LinkChecker\Support\Scheduler::clear_all();
		} else {
			wp_clear_scheduled_hook( 'cokama_lc_weekly_scan' );
			wp_clear_scheduled_hook( 'cokama_lc_cron_batch' );
		}
	}
);

add_action(
	'wp_initialize_site',
	static function ( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( COKAMA_LC_FILE ) ) ) {
			\Cokama\LinkChecker\Support\Installer::activate_new_site( $site );
		}
	}
);
