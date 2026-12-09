<?php
/**
 * Audit panel inside the Elementor editor.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor editor integration.
 */
class Lintora_Editor {

	/**
	 * Registers hooks.
	 */
	public function __construct() {
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Registers the shared check engine script.
	 */
	public static function register_engine() {
		if ( wp_script_is( 'lintora-checks', 'registered' ) ) {
			return;
		}
		wp_register_script( 'lintora-checks', LINTORA_URL . 'assets/js/checks.js', array( 'wp-i18n' ), LINTORA_VERSION, true );
		wp_add_inline_script( 'lintora-checks', 'window.lintoraData = ' . wp_json_encode( Lintora_Checks::script_data() ) . ';', 'before' );
		wp_set_script_translations( 'lintora-checks', 'lintora' );
	}

	/**
	 * Enqueues the panel in the editor.
	 */
	public function enqueue() {
		$settings = Lintora_Settings::get();
		if ( empty( $settings['editor_button'] ) ) {
			return;
		}

		// Elementor passes the edited post in the URL; this is read-only use.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		self::register_engine();
		wp_enqueue_style( 'lintora-editor', LINTORA_URL . 'assets/css/editor.css', array(), LINTORA_VERSION );
		wp_enqueue_script( 'lintora-editor', LINTORA_URL . 'assets/js/editor.js', array( 'lintora-checks', 'wp-i18n' ), LINTORA_VERSION, true );
		wp_set_script_translations( 'lintora-editor', 'lintora' );

		$row = Lintora_Ajax::row( $post_id );
		unset( $row['result'] );

		wp_localize_script(
			'lintora-editor',
			'lintoraEditor',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Lintora_Ajax::NONCE ),
				'post'      => $row,
				'pageCheck' => (int) $settings['page_check'],
				'reportUrl' => current_user_can( 'edit_posts' ) ? Lintora_Admin::page_url() : '',
			)
		);
	}
}
