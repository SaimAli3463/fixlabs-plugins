<?php
/**
 * Removes plugin data when the plugin is deleted.
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'kcchk_settings', 'kcchk_results', 'kcchk_stale', 'kcchk_ignored' ) as $kcchk_option ) {
	delete_option( $kcchk_option );
}
foreach ( array( '_kcchk_sig', '_kcchk_sig_key' ) as $kcchk_meta_key ) {
	delete_post_meta_by_key( $kcchk_meta_key );
}
