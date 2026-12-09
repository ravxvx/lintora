<?php
/**
 * AJAX endpoints used by the editor panel and the site report.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handlers.
 */
class Lintora_Ajax {

	const NONCE = 'lintora';

	/**
	 * Registers handlers.
	 */
	public function __construct() {
		add_action( 'wp_ajax_lintora_list', array( $this, 'list_pages' ) );
		add_action( 'wp_ajax_lintora_render', array( $this, 'render' ) );
		add_action( 'wp_ajax_lintora_fetch_page', array( $this, 'fetch_page' ) );
		add_action( 'wp_ajax_lintora_save', array( $this, 'save' ) );
		add_action( 'wp_ajax_lintora_reset', array( $this, 'reset' ) );
	}

	/**
	 * Verifies the nonce and a basic capability.
	 */
	private function verify() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'lintora' ) ), 403 );
		}
	}

	/**
	 * Reads and checks the post ID from the request.
	 *
	 * @return int
	 */
	private function post_id() {
		// Nonce is verified in verify(), which runs first in every handler.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit this page.', 'lintora' ) ), 403 );
		}
		return $post_id;
	}

	/**
	 * Row data for one page.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function row( $post_id ) {
		$post     = get_post( $post_id );
		$type_obj = get_post_type_object( $post->post_type );
		$doc_type = Lintora_Plugin::document_type( $post_id );
		$statuses = get_post_statuses();

		return array(
			'id'        => $post_id,
			'title'     => '' !== $post->post_title ? wp_strip_all_tags( $post->post_title ) : __( '(no title)', 'lintora' ),
			'type'      => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
			'docType'   => $doc_type,
			'part'      => Lintora_Plugin::is_template_part( $doc_type ),
			'template'  => (string) get_page_template_slug( $post_id ),
			'status'    => $post->post_status,
			'statusL'   => isset( $statuses[ $post->post_status ] ) ? $statuses[ $post->post_status ] : $post->post_status,
			'published' => 'publish' === $post->post_status && '' === $post->post_password && is_post_publicly_viewable( $post ),
			'editUrl'   => Lintora_Plugin::edit_url( $post_id ),
			'viewUrl'   => (string) get_permalink( $post_id ),
			'modified'  => (int) get_post_modified_time( 'U', true, $post ),
			'result'    => Lintora_Store::get( $post_id ),
		);
	}

	/**
	 * Lists Elementor pages with saved results.
	 */
	public function list_pages() {
		$this->verify();
		$rows = array();
		foreach ( Lintora_Plugin::elementor_post_ids() as $id ) {
			$rows[] = self::row( $id );
		}
		wp_send_json_success( array( 'rows' => $rows ) );
	}

	/**
	 * Returns the rendered Elementor content of a page.
	 */
	public function render() {
		$this->verify();
		$post_id = $this->post_id();
		$html    = Lintora_Plugin::render_content( $post_id );
		if ( is_wp_error( $html ) ) {
			wp_send_json_error( array( 'message' => $html->get_error_message() ) );
		}
		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Returns the published page HTML (loopback request).
	 */
	public function fetch_page() {
		$this->verify();
		$post_id = $this->post_id();
		$page    = Lintora_Plugin::fetch_published( $post_id );
		if ( is_wp_error( $page ) ) {
			wp_send_json_error( array( 'message' => $page->get_error_message() ) );
		}
		wp_send_json_success( $page );
	}

	/**
	 * Saves a result.
	 */
	public function save() {
		$this->verify();
		$post_id = $this->post_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every field is sanitized in Lintora_Store::save().
		$raw = isset( $_POST['result'] ) ? json_decode( wp_unslash( $_POST['result'] ), true ) : null;
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid result.', 'lintora' ) ), 400 );
		}
		$saved = Lintora_Store::save( $post_id, $raw );
		wp_send_json_success( array( 'result' => $saved ) );
	}

	/**
	 * Deletes all saved results the user can edit.
	 */
	public function reset() {
		$this->verify();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'lintora' ) ), 403 );
		}
		foreach ( Lintora_Plugin::elementor_post_ids() as $id ) {
			Lintora_Store::delete( $id );
		}
		wp_send_json_success();
	}
}
