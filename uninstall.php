<?php
/**
 * Uninstall cleanup for Cokama Cokama Link Checker.
 *
 * @package Cokama\LinkChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Support/Installer.php';

\Cokama\LinkChecker\Support\Installer::uninstall();
