<?php
/**
 * Settings storage and sanitizing.
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
class CFCHK_Settings {

	const OPTION = 'cfchk_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'ageing_months' => 6,
			'stale_months'  => 12,
			'post_types'    => array( 'post' ),
			'check_content' => 1,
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
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Post types the plugin checks.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = (array) self::get()['post_types'];
		$types = array_values( array_filter( $types, 'post_type_exists' ) );
		return $types ? $types : array( 'post' );
	}

	/**
	 * Post types the user can choose from.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Sanitize settings from the form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$output   = array();

		$output['ageing_months'] = max( 1, min( 60, absint( isset( $input['ageing_months'] ) ? $input['ageing_months'] : $defaults['ageing_months'] ) ) );
		$output['stale_months']  = max( 2, min( 120, absint( isset( $input['stale_months'] ) ? $input['stale_months'] : $defaults['stale_months'] ) ) );
		if ( $output['stale_months'] <= $output['ageing_months'] ) {
			$output['stale_months'] = $output['ageing_months'] + 1;
		}

		$types   = ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$allowed = array_keys( self::available_post_types() );
		$types   = array_values( array_intersect( $types, $allowed ) );

		$output['post_types']    = $types ? $types : array( 'post' );
		$output['check_content'] = empty( $input['check_content'] ) ? 0 : 1;

		return $output;
	}
}
