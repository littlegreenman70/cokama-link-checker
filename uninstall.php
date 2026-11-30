<?php
/**
 * Uninstall cleanup for iWorks.ie Gentle Link Checker.
 *
 * @package IWorksIE\LinkChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Support/Installer.php';

\IWorksIE\LinkChecker\Support\Installer::uninstall();
