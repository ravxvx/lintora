<?php
/**
 * Bootstrap and Elementor helpers.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Lintora_Plugin {

	/**
	 * Instance.
	 *
	 * @var Lintora_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Lintora_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		if ( is_admin() ) {
			new Lintora_Admin();
			new Lintora_Ajax();
		}
		new Lintora_Editor();
	}

	/**
	 * Whether Elementor is loaded.
	 *
	 * @return bool
	 */
	public static function elementor_ready() {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Post types that can contain Elementor pages.
	 *
	 * @return array
	 */
	public static function post_types() {
		$types = array();
		if ( self::elementor_ready() ) {
			$cpt = get_option( 'elementor_cpt_support', array( 'page', 'post' ) );
			if ( is_array( $cpt ) ) {
				$types = $cpt;
			}
			if ( post_type_exists( 'elementor_library' ) ) {
				$types[] = 'elementor_library';
			}
		}
		if ( empty( $types ) ) {
			$types = array( 'page', 'post' );
		}

		/**
		 * Filters the post types included in the site report.
		 *
		 * @param array $types Post type names.
		 */
		$types = (array) apply_filters( 'lintora_post_types', array_values( array_unique( $types ) ) );
		return array_values( array_filter( $types, 'post_type_exists' ) );
	}

	/**
	 * IDs of posts edited with Elementor that the current user can edit.
	 *
	 * @param int $limit Maximum number of posts.
	 * @return int[]
	 */
	public static function elementor_post_ids( $limit = 1000 ) {
		$query = new WP_Query(
			array(
				'post_type'              => self::post_types(),
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => max( 1, (int) $limit ),
				'fields'                 => 'ids',
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Elementor marks its pages only with this meta key.
				'meta_query'             => array(
					array(
						'key'   => '_elementor_edit_mode',
						'value' => 'builder',
					),
				),
			)
		);

		$ids = array();
		foreach ( $query->posts as $id ) {
			if ( 'kit' === self::document_type( $id ) ) {
				continue; // Elementor's global "Site Settings" kit is not a page.
			}
			if ( current_user_can( 'edit_post', $id ) ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * Whether a post is built with Elementor.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_built_with_elementor( $post_id ) {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Elementor editor URL for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function edit_url( $post_id ) {
		$url = '';
		if ( self::elementor_ready() ) {
			try {
				$document = \Elementor\Plugin::$instance->documents->get( $post_id );
				if ( $document && method_exists( $document, 'get_edit_url' ) ) {
					$url = $document->get_edit_url();
				}
			} catch ( \Throwable $e ) {
				$url = '';
			}
		}
		if ( ! $url ) {
			$url = add_query_arg(
				array(
					'post'   => $post_id,
					'action' => 'elementor',
				),
				admin_url( 'post.php' )
			);
		}
		return $url;
	}

	/**
	 * Elementor document type (wp-page, wp-post, header, footer, popup…).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function document_type( $post_id ) {
		$type = get_post_meta( $post_id, '_elementor_template_type', true );
		return $type ? sanitize_key( $type ) : sanitize_key( 'wp-' . get_post_type( $post_id ) );
	}

	/**
	 * Whether a document type is a part of other pages (header, footer, popup, section…).
	 *
	 * @param string $doc_type Document type.
	 * @return bool
	 */
	public static function is_template_part( $doc_type ) {
		return 0 !== strpos( $doc_type, 'wp-' ) && 'landing-page' !== $doc_type;
	}

	/**
	 * Renders the Elementor content of a post (content only, without the theme).
	 *
	 * @param int $post_id Post ID.
	 * @return string|WP_Error HTML.
	 */
	public static function render_content( $post_id ) {
		if ( ! self::elementor_ready() ) {
			return new WP_Error( 'lintora_no_elementor', __( 'Elementor is not active.', 'lintora' ) );
		}
		if ( ! self::is_built_with_elementor( $post_id ) ) {
			return new WP_Error( 'lintora_not_elementor', __( 'This post is not built with Elementor.', 'lintora' ) );
		}

		ob_start();
		try {
			$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id, false );
		} catch ( \Throwable $e ) {
			ob_end_clean();
			/* translators: %s: error message from Elementor. */
			return new WP_Error( 'lintora_render_failed', sprintf( __( 'Elementor could not render this page: %s', 'lintora' ), $e->getMessage() ) );
		}
		ob_end_clean();

		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return new WP_Error( 'lintora_empty', __( 'Elementor returned no content for this page (it may be empty or password protected).', 'lintora' ) );
		}
		return $html;
	}

	/**
	 * Fetches the published page as a logged-out visitor (loopback request).
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error Array with html, url and status.
	 */
	public static function fetch_published( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'lintora_not_published', __( 'Only published pages can be checked as visitors see them.', 'lintora' ) );
		}
		if ( post_password_required( $post ) || '' !== $post->post_password ) {
			return new WP_Error( 'lintora_password', __( 'The page is password protected.', 'lintora' ) );
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public || ! is_post_publicly_viewable( $post ) ) {
			return new WP_Error( 'lintora_not_public', __( 'This post type has no public page.', 'lintora' ) );
		}

		$url      = get_permalink( $post );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'limit_response_size' => 3 * MB_IN_BYTES,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'          => 'Lintora/' . LINTORA_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return new WP_Error( 'lintora_loopback', sprintf( __( 'Your server could not load the page (loopback request failed): %s', 'lintora' ), $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'lintora_http', sprintf( __( 'The page returned HTTP status %d.', 'lintora' ), $status ) );
		}
		$html = wp_remote_retrieve_body( $response );
		if ( '' === trim( $html ) ) {
			return new WP_Error( 'lintora_empty_page', __( 'The page returned an empty response.', 'lintora' ) );
		}

		return array(
			'html'   => $html,
			'url'    => $url,
			'status' => $status,
		);
	}
}
