<?php
/**
 * Plugin bootstrap.
 *
 * @package IWorksIE\LinkChecker
 */

namespace IWorksIE\LinkChecker;

use IWorksIE\LinkChecker\Admin\Ajax;
use IWorksIE\LinkChecker\Admin\Screens;
use IWorksIE\LinkChecker\Support\Installer;
use IWorksIE\LinkChecker\Support\Scanner;
use IWorksIE\LinkChecker\Support\Scheduler;
use IWorksIE\LinkChecker\Vendor\IWorksIE\Core\Core;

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
				'plugin_file'   => IWIELC_FILE,
				'slug'          => 'iworksie-link-checker',
				'prefix'        => 'iwielc',
				'name'          => __( 'Gentle Link Checker', 'iworksie-link-checker' ),
				'version'       => IWIELC_VERSION,
				'text_domain'   => 'iworksie-link-checker',
				'capability'    => 'manage_options',
				'wporg_url'     => 'https://wordpress.org/plugins/iworksie-link-checker/',
				'description'   => __( 'Checks links in small batches and lists broken, redirected and blocked ones. Never edits your content.', 'iworksie-link-checker' ),
				'icon'          => 'dashicons-admin-links',
				'tagline'       => __( 'Gentle on shared hosting: five links at a time, with a pause in between.', 'iworksie-link-checker' ),
				'site_page_url' => 'https://iworks.ie/wp-tools/link-checker/',
				'service_line'  => __( 'Rather someone kept your links working for you? iWorks can look after your site on a yearly plan →', 'iworksie-link-checker' ),
			)
		);

		$screens = new Screens( $this->core );
		$screens->hooks();
		$this->core->menu()->add_submenu(
			__( 'Link Checker', 'iworksie-link-checker' ),
			__( 'Link Checker', 'iworksie-link-checker' ),
			'iworksie-link-checker',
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
		if ( null === $this->core || false === strpos( (string) $hook, 'iworksie-link-checker' ) ) {
			return;
		}
		wp_enqueue_script(
			'iwielc-admin',
			IWIELC_URL . 'assets/js/admin.js',
			array( 'jquery', 'iwielc-iwt-core' ),
			IWIELC_VERSION,
			true
		);
		wp_localize_script(
			'iwielc-admin',
			'iwielcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'iwielc_scan' ),
				'pauseMs' => 1000,
				'initial' => Scanner::status(),
				'strings' => array(
					'running'      => __( 'Checking links…', 'iworksie-link-checker' ),
					'extracting'   => __( 'Collecting links from your pages…', 'iworksie-link-checker' ),
					'checking'     => __( 'Checking a small batch of links…', 'iworksie-link-checker' ),
					'done'         => __( 'Scan finished.', 'iworksie-link-checker' ),
					'paused'       => __( 'Paused. Click Resume to continue from here.', 'iworksie-link-checker' ),
					'busy'         => __( 'Another check is already running. Trying again shortly.', 'iworksie-link-checker' ),
					'ajaxFailed'   => __( 'The scan stopped because the request failed. Check you are still logged in, then click Resume. If this keeps happening, try a smaller site or ask your host about the PHP time limit.', 'iworksie-link-checker' ),
					'nonceFailed'  => __( 'Your login session expired. Refresh this page, then click Resume. The scan will continue from where it stopped.', 'iworksie-link-checker' ),
					'timeout'      => __( 'The server took too long to answer. Click Resume to try the same batch again.', 'iworksie-link-checker' ),
					'server'       => __( 'The server returned an error (HTTP 500). Click Resume. If it happens again, look in wp-content/debug.log.', 'iworksie-link-checker' ),
					'ignoreFailed' => __( 'Could not update that ignore setting. Check you are still logged in, then try again.', 'iworksie-link-checker' ),
				),
			)
		);
		wp_enqueue_style(
			'iwielc-admin',
			IWIELC_URL . 'assets/css/admin.css',
			array( 'iwielc-iwt-core' ),
			IWIELC_VERSION
		);
	}
}
