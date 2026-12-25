<?php
/**
 * Removes plugin data when the plugin is deleted.
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cfchk_settings' );

foreach ( array( '_cfchk_fresh', '_cfchk_old_years', '_cfchk_scan', '_cfchk_reviewed', '_cfchk_year_hits', '_cfchk_ageing_at', '_cfchk_stale_at' ) as $cfchk_meta_key ) {
	delete_post_meta_by_key( $cfchk_meta_key );
}
