<?php
/**
 * Plugin Name: SiteSkiff — Component Export Lab
 * Description: Export selected plugin and theme files to a local ZIP. Experimental single-site tool. No site restore or database export.
 * Version: 0.1.0-alpha.1
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: siteskiff
 */
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/src/Catalog.php';
require_once __DIR__ . '/src/Archive.php';
require_once __DIR__ . '/src/Admin.php';
if ( is_admin() && ! is_multisite() ) {
	( new Admin( new Catalog(), new Archive() ) )->register();
}
