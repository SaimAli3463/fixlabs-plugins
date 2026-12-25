<?php
/**
 * Plugin Name:       FixLabs Content Freshness
 * Description:       Find outdated posts, old years and stale content, then update them before they lose rankings and reader trust.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            FixLabs
 * Author URI:        https://profiles.wordpress.org/fixlabs/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fixlabs-content-freshness
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'ABSPATH' ) || exit;

define( 'CFCHK_VERSION', '1.1.0' );
define( 'CFCHK_FILE', __FILE__ );
define( 'CFCHK_DIR', plugin_dir_path( __FILE__ ) );
define( 'CFCHK_URL', plugin_dir_url( __FILE__ ) );

require_once CFCHK_DIR . 'includes/class-cfchk-settings.php';
require_once CFCHK_DIR . 'includes/class-cfchk-scanner.php';
require_once CFCHK_DIR . 'includes/class-cfchk-admin.php';

register_activation_hook( __FILE__, array( 'CFCHK_Settings', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		CFCHK_Scanner::init();
		if ( is_admin() ) {
			CFCHK_Admin::init();
		}
	}
);
