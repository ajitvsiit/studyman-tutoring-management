<?php
/**
 * Plugin Name:       StudyMan Tutoring Management
 * Plugin URI:        https://studyman.in
 * Description:       One-to-one tutoring management for StudyMan: tutors, eligibility, pricing, plans and tutor requests. Phase 1 (foundation) build.
 * Version:           0.1.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            StudyMan
 * Author URI:        https://studyman.in
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       studyman-tutoring-management
 * Domain Path:       /languages
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMTM_VERSION', '0.1.3' );
define( 'SMTM_DB_VERSION', '1.0.3' );
define( 'SMTM_FILE', __FILE__ );
define( 'SMTM_PATH', plugin_dir_path( __FILE__ ) );
define( 'SMTM_URL', plugin_dir_url( __FILE__ ) );
define( 'SMTM_MIN_PHP', '7.4' );
define( 'SMTM_MIN_WP', '6.2' );

require_once SMTM_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'SMTM_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SMTM_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'SMTM_Plugin', 'instance' ) );

/* Declare compatibility with WooCommerce High-Performance Order Storage (HPOS). */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SMTM_FILE, true );
		}
	}
);
