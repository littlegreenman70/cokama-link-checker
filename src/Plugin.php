<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker;

use Cokama\LinkChecker\Admin\Ajax;
use Cokama\LinkChecker\Admin\Screens;
use Cokama\LinkChecker\Support\Installer;
use Cokama\LinkChecker\Support\Scanner;
use Cokama\LinkChecker\Support\Scheduler;
use Cokama\LinkChecker\Vendor\Cokama\Core\Core;

/**
 * Singleton plugin entry.
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Shared tools core once booted.
	 *
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * Return the shared plugin instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Return the booted tools core, or null before boot.
	 *
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Load menus, AJAX, assets and run any pending schema upgrade.
	 *
	 * @return void
	 */
	public function boot() {
		if ( null !== $this->core ) {
			return;
		}

		Installer::maybe_upgrade();
		Scheduler::hooks();

		$this->core = Core::boot(
			array(
				'plugin_file'   => COKAMA_LC_FILE,
				'slug'          => 'cokama-link-checker',
				'prefix'        => 'cokama_lc',
				'name'          => __( 'Cokama Link Checker', 'cokama-link-checker' ),
				'version'       => COKAMA_LC_VERSION,
				'text_domain'   => 'cokama-link-checker',
				'capability'    => 'manage_options',
				'wporg_url'     => 'https://wordpress.org/plugins/cokama-link-checker/',
				'description'   => __( 'Checks links in small batches and lists broken, redirected and blocked ones. Never edits your content.', 'cokama-link-checker' ),
				'icon'          => 'dashicons-admin-links',
				'tagline'       => __( 'Gentle on shared hosting: five links at a time, with a pause in between.', 'cokama-link-checker' ),
				'site_page_url' => 'https://cokama.com/plugins/link-checker/',
				'service_line'  => __( 'Rather someone kept your links working for you? iWorks Ireland can look after your site on a yearly plan →', 'cokama-link-checker' ),
			)
		);

		$screens = new Screens( $this->core );
		$screens->hooks();
		$this->core->menu()->add_submenu(
			__( 'Link Checker', 'cokama-link-checker' ),
			__( 'Link Checker', 'cokama-link-checker' ),
			'cokama-link-checker',
			array( $screens, 'render' )
		);

		$ajax = new Ajax( $this->core );
		$ajax->hooks();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue the scan UI script and stylesheet on this plugin's screen.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( null === $this->core || false === strpos( (string) $hook, 'cokama-link-checker' ) ) {
			return;
		}
		wp_enqueue_script(
			'cokama-lc-admin',
			COKAMA_LC_URL . 'assets/js/admin.js',
			array( 'jquery', 'cokama_lc-iwt-core', 'wp-i18n' ),
			COKAMA_LC_VERSION,
			true
		);
		wp_set_script_translations( 'cokama-lc-admin', 'cokama-link-checker', COKAMA_LC_PATH . 'languages' );
		wp_localize_script(
			'cokama-lc-admin',
			'cokama_lcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cokama_lc_scan' ),
				'pauseMs' => 1000,
				'initial' => Scanner::status(),
				'strings' => array(
					'running'      => __( 'Checking links…', 'cokama-link-checker' ),
					'extracting'   => __( 'Collecting links from your pages…', 'cokama-link-checker' ),
					'checking'     => __( 'Checking a small batch of links…', 'cokama-link-checker' ),
					'done'         => __( 'Scan finished.', 'cokama-link-checker' ),
					'paused'       => __( 'Paused. Click Resume to continue from here.', 'cokama-link-checker' ),
					'busy'         => __( 'Another check is already running. Trying again shortly.', 'cokama-link-checker' ),
					'ajaxFailed'   => __( 'The scan stopped because the request failed. Check you are still logged in, then click Resume. If this keeps happening, try a smaller site or ask your host about the PHP time limit.', 'cokama-link-checker' ),
					'nonceFailed'  => __( 'Your login session expired. Refresh this page, then click Resume. The scan will continue from where it stopped.', 'cokama-link-checker' ),
					'timeout'      => __( 'The server took too long to answer. Click Resume to try the same batch again.', 'cokama-link-checker' ),
					'server'       => __( 'The server returned an error (HTTP 500). Click Resume. If it happens again, look in wp-content/debug.log.', 'cokama-link-checker' ),
					'ignoreFailed' => __( 'Could not update that ignore setting. Check you are still logged in, then try again.', 'cokama-link-checker' ),
				),
			)
		);
		wp_enqueue_style(
			'cokama-lc-admin',
			COKAMA_LC_URL . 'assets/css/admin.css',
			array( 'cokama_lc-iwt-core' ),
			COKAMA_LC_VERSION
		);
	}
}
