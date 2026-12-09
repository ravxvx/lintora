<?php
/**
 * Stores audit results in post meta.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit result storage.
 */
class Lintora_Store {

	const META = '_lintora_audit';

	const MAX_ISSUES = 300;

	/**
	 * Saved result for a post, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get( $post_id ) {
		$data = get_post_meta( $post_id, self::META, true );
		return is_array( $data ) && isset( $data['time'] ) ? $data : null;
	}

	/**
	 * Sanitizes a result sent by the browser and saves it.
	 *
	 * Counts are recalculated on the server from the check codes.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $raw     Decoded result.
	 * @return array Saved result.
	 */
	public static function save( $post_id, $raw ) {
		$result = array(
			'version' => LINTORA_VERSION,
			'time'    => time(),
			'issues'  => self::clean_issues( isset( $raw['issues'] ) ? $raw['issues'] : array() ),
			'page'    => null,
		);

		if ( isset( $raw['page'] ) && is_array( $raw['page'] ) ) {
			$page           = $raw['page'];
			$result['page'] = array(
				'checked' => ! empty( $page['checked'] ),
				'error'   => isset( $page['error'] ) ? sanitize_text_field( (string) $page['error'] ) : '',
				'url'     => isset( $page['url'] ) ? esc_url_raw( (string) $page['url'] ) : '',
				'issues'  => self::clean_issues( isset( $page['issues'] ) ? $page['issues'] : array() ),
			);
		}

		$result['counts'] = self::count( $result );

		update_post_meta( $post_id, self::META, $result );
		return $result;
	}

	/**
	 * Sanitizes a list of issues.
	 *
	 * @param mixed $issues Raw issues.
	 * @return array
	 */
	private static function clean_issues( $issues ) {
		$clean = array();
		if ( ! is_array( $issues ) ) {
			return $clean;
		}
		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) || empty( $issue['code'] ) ) {
				continue;
			}
			$code = sanitize_key( $issue['code'] );
			if ( ! Lintora_Checks::exists( $code ) ) {
				continue;
			}
			$clean[] = array(
				'code'    => $code,
				'element' => isset( $issue['element'] ) ? substr( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $issue['element'] ), 0, 40 ) : '',
				'widget'  => isset( $issue['widget'] ) ? substr( sanitize_text_field( (string) $issue['widget'] ), 0, 60 ) : '',
				'snippet' => isset( $issue['snippet'] ) ? self::clean_snippet( $issue['snippet'] ) : '',
				'detail'  => isset( $issue['detail'] ) ? mb_substr( sanitize_text_field( (string) $issue['detail'] ), 0, 200 ) : '',
			);
			if ( count( $clean ) >= self::MAX_ISSUES ) {
				break;
			}
		}
		return $clean;
	}

	/**
	 * Keeps an HTML snippet as plain text (it is only ever displayed as text, never as HTML).
	 *
	 * @param mixed $snippet Raw snippet.
	 * @return string
	 */
	private static function clean_snippet( $snippet ) {
		$snippet = wp_check_invalid_utf8( (string) $snippet );
		$snippet = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $snippet );
		return mb_substr( trim( $snippet ), 0, 200 );
	}

	/**
	 * Counts issues by severity (content and published page together).
	 *
	 * @param array $result Result.
	 * @return array
	 */
	public static function count( $result ) {
		$counts = array(
			'error'   => 0,
			'warning' => 0,
			'notice'  => 0,
		);
		$all    = $result['issues'];
		if ( ! empty( $result['page']['issues'] ) ) {
			$all = array_merge( $all, $result['page']['issues'] );
		}
		foreach ( $all as $issue ) {
			++$counts[ Lintora_Checks::severity( $issue['code'] ) ];
		}
		return $counts;
	}

	/**
	 * Deletes the saved result.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete( $post_id ) {
		delete_post_meta( $post_id, self::META );
	}
}
