<?php
/**
 * Plugin Name:       FixLabs Keyword Cannibalization
 * Description:       Find posts that compete with each other in Google for the same topic or focus keyword, then merge or fix them.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            FixLabs
 * Author URI:        https://profiles.wordpress.org/fixlabs/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fixlabs-keyword-cannibalization
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'ABSPATH' ) || exit;

define( 'KCCHK_VERSION', '1.0.0' );
define( 'KCCHK_FILE', __FILE__ );
define( 'KCCHK_DIR', plugin_dir_path( __FILE__ ) );
define( 'KCCHK_URL', plugin_dir_url( __FILE__ ) );

require_once KCCHK_DIR . 'includes/class-kcchk-settings.php';
require_once KCCHK_DIR . 'includes/class-kcchk-analyzer.php';
require_once KCCHK_DIR . 'includes/class-kcchk-scanner.php';
require_once KCCHK_DIR . 'includes/class-kcchk-admin.php';

register_activation_hook( __FILE__, array( 'KCCHK_Settings', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		KCCHK_Scanner::init();
		if ( is_admin() ) {
			KCCHK_Admin::init();
		}
	}
);
