<?php
/**
 * Plugin Name:       iWorks.ie Gentle Link Checker
 * Plugin URI:        https://iworks.ie/wp-tools/link-checker/
 * Description:       Checks links on your pages in small batches and lists broken, redirected and blocked ones. It never edits your content.
 * Version:           1.2.19
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks.ie
 * Author URI:        https://iworks.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       iworksie-link-checker
 * Domain Path:       /languages
 *
 * @package IWorksIE\LinkChecker
 */

defined( 'ABSPATH' ) || exit;

define( 'IWIELC_VERSION', '1.2.19' );
define( 'IWIELC_FILE', __FILE__ );
define( 'IWIELC_PATH', plugin_dir_path( __FILE__ ) );
define( 'IWIELC_URL', plugin_dir_url( __FILE__ ) );
define( 'IWIELC_MIN_PHP', '7.4' );
define( 'IWIELC_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function iwielc_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, IWIELC_MIN_PHP, '<' ) ) {
	iwielc_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'iWorks.ie Gentle Link Checker requires PHP %1$s or higher. This site is running PHP %2$s.', 'iworksie-link-checker' ),
			IWIELC_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, IWIELC_MIN_WP, '<' ) ) {
	iwielc_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'iWorks.ie Gentle Link Checker requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'iworksie-link-checker' ),
			IWIELC_MIN_WP,
			$wp_version
		)
	);
	return;
}

$iwielc_prefixed = IWIELC_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $iwielc_prefixed ) ) {
	iwielc_requirements_notice(
		__( 'iWorks.ie Gentle Link Checker is missing its vendor-prefixed library. Run composer install, or install the release zip from iworks.ie.', 'iworksie-link-checker' )
	);
	return;
}
require_once $iwielc_prefixed;

$iwielc_autoload = IWIELC_PATH . 'vendor/autoload.php';
if ( is_readable( $iwielc_autoload ) ) {
	require_once $iwielc_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'IWorksIE\\LinkChecker\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = IWIELC_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\IWorksIE\LinkChecker\Vendor\IWorksIE\Core\Core' ) ) {
			iwielc_requirements_notice(
				__( 'iWorks.ie Gentle Link Checker could not load its shared tools library.', 'iworksie-link-checker' )
			);
			return;
		}
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_ajax() ) {
			return;
		}
		add_action(
			'init',
			static function () {
				\IWorksIE\LinkChecker\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		require_once IWIELC_PATH . 'vendor-prefixed/autoload.php';
		$iwielc_autoload = IWIELC_PATH . 'vendor/autoload.php';
		if ( is_readable( $iwielc_autoload ) ) {
			require_once $iwielc_autoload;
		}
		\IWorksIE\LinkChecker\Support\Installer::activate( (bool) $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( class_exists( '\IWorksIE\LinkChecker\Support\Scheduler' ) ) {
			\IWorksIE\LinkChecker\Support\Scheduler::clear_all();
		} else {
			wp_clear_scheduled_hook( 'iwielc_weekly_scan' );
			wp_clear_scheduled_hook( 'iwielc_cron_batch' );
		}
	}
);

add_action(
	'wp_initialize_site',
	static function ( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( IWIELC_FILE ) ) ) {
			\IWorksIE\LinkChecker\Support\Installer::activate_new_site( $site );
		}
	}
);
