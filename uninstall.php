<?php
/**
 * Removes Lintora data on uninstall.
 *
 * @package Lintora
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'lintora_settings' );
delete_post_meta_by_key( '_lintora_audit' );
