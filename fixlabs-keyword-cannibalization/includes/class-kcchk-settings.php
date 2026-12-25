<?php
/**
 * Settings.
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
class KCCHK_Settings {

	const OPTION = 'kcchk_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'threshold'   => 60,
			'post_types'  => array( 'post' ),
			'filler'      => '',
			'auto_common' => 1,
		);
	}

	/**
	 * Current settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Post types to check.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array_values( array_filter( (array) self::get()['post_types'], 'post_type_exists' ) );
		return $types ? $types : array( 'post' );
	}

	/**
	 * Selectable post types.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * The user's extra filler words.
	 *
	 * @return string[]
	 */
	public static function extra_filler() {
		$words = preg_split( '/[\s,]+/u', strtolower( (string) self::get()['filler'] ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( (array) $words ) );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Sanitize.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		$out['threshold'] = max( 40, min( 95, absint( isset( $input['threshold'] ) ? $input['threshold'] : 60 ) ) );

		$types             = ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$types             = array_values( array_intersect( $types, array_keys( self::available_post_types() ) ) );
		$out['post_types'] = $types ? $types : array( 'post' );

		$filler        = isset( $input['filler'] ) ? sanitize_textarea_field( wp_unslash( $input['filler'] ) ) : '';
		$words         = preg_split( '/[\s,]+/u', strtolower( $filler ), -1, PREG_SPLIT_NO_EMPTY );
		$out['filler'] = implode( ', ', array_slice( array_unique( (array) $words ), 0, 200 ) );

		$out['auto_common'] = empty( $input['auto_common'] ) ? 0 : 1;
		return $out;
	}
}
