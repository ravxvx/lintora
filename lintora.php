<?php
/**
 * Plugin Name:       Lintora – SEO & Accessibility Audit for Elementor
 * Description:       Finds SEO and accessibility problems in pages built with Elementor: heading structure, missing ALT text, links and buttons without a name, form labels, autoplay and more. Check a page live inside the Elementor editor and jump to the widget that needs fixing, or audit every Elementor page in one report.
 * Version:           1.0.0
 * Author:            SmartSite.ie
 * Author URI:        https://smartsite.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lintora
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LINTORA_VERSION', '1.0.0' );
define( 'LINTORA_FILE', __FILE__ );
define( 'LINTORA_DIR', plugin_dir_path( __FILE__ ) );
define( 'LINTORA_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Lintora_' ) ) {
			return;
		}
		$file = LINTORA_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

add_action( 'plugins_loaded', array( 'Lintora_Plugin', 'instance' ) );
