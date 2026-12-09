<?php
/**
 * Plugin settings.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings stored in the lintora_settings option.
 */
class Lintora_Settings {

	const OPTION = 'lintora_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'editor_button' => 1,
			'page_check'    => 1,
			'thin_words'    => 300,
			'vague_words'   => array(),
			'list_column'   => 1,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return self::sanitize( array_merge( self::defaults(), $saved ), false );
	}

	/**
	 * Sanitizes settings.
	 *
	 * @param mixed $input     Raw input.
	 * @param bool  $from_form Whether the input comes from the settings form (unchecked boxes are absent).
	 * @return array
	 */
	public static function sanitize( $input, $from_form = true ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		foreach ( array( 'editor_button', 'page_check', 'list_column' ) as $key ) {
			if ( $from_form ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			} elseif ( isset( $input[ $key ] ) ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}

		if ( isset( $input['thin_words'] ) ) {
			$out['thin_words'] = max( 0, min( 5000, absint( $input['thin_words'] ) ) );
		}

		$words = array();
		if ( isset( $input['vague_words'] ) ) {
			$raw = $input['vague_words'];
			if ( is_string( $raw ) ) {
				$raw = preg_split( '/[\r\n,]+/', $raw );
			}
			foreach ( (array) $raw as $word ) {
				$word = trim( mb_strtolower( sanitize_text_field( (string) $word ) ) );
				if ( '' !== $word && mb_strlen( $word ) <= 60 ) {
					$words[] = $word;
				}
			}
		}
		$out['vague_words'] = array_slice( array_values( array_unique( $words ) ), 0, 100 );

		return $out;
	}
}
