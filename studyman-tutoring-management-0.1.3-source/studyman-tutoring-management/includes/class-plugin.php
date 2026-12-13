<?php
/**
 * Plugin bootstrap: loads files, wires modules, handles activation.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array(
	'class-helpers', 'class-logger', 'class-database', 'class-capabilities', 'class-settings',
	'class-catalog', 'class-plans', 'class-tutors', 'class-requests', 'class-meeting-links',
	'class-privacy', 'class-seeder', 'class-upgrader',
) as $smtm_file ) {
	require_once SMTM_PATH . 'includes/' . $smtm_file . '.php';
}
unset( $smtm_file );

final class SMTM_Plugin {

	/** @var SMTM_Plugin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_init', array( 'SMTM_Upgrader', 'maybe_upgrade' ), 5 );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			add_action( 'init', array( 'SMTM_Upgrader', 'maybe_upgrade' ), 20 );
		}
		SMTM_Tutors::init();
		SMTM_Privacy::init();
		SMTM_Settings::init();
		if ( is_admin() ) {
			require_once SMTM_PATH . 'admin/class-admin.php';
			require_once SMTM_PATH . 'admin/class-admin-catalog.php';
			require_once SMTM_PATH . 'admin/class-admin-plans.php';
			require_once SMTM_PATH . 'admin/class-admin-tutor.php';
			require_once SMTM_PATH . 'admin/class-admin-requests.php';
			require_once SMTM_PATH . 'admin/class-admin-settings.php';
			SMTM_Admin::init();
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'studyman-tutoring-management', false, dirname( plugin_basename( SMTM_FILE ) ) . '/languages' );
	}

	/**
	 * Activation: requirement check, schema, roles, key, seed data. Never deletes data.
	 */
	public static function activate() {
		global $wp_version;
		if ( version_compare( PHP_VERSION, SMTM_MIN_PHP, '<' ) || version_compare( $wp_version, SMTM_MIN_WP, '<' ) ) {
			deactivate_plugins( plugin_basename( SMTM_FILE ) );
			wp_die(
				esc_html( sprintf( 'StudyMan Tutoring Management needs PHP %1$s or newer and WordPress %2$s or newer.', SMTM_MIN_PHP, SMTM_MIN_WP ) ),
				esc_html( 'Plugin requirements not met' ),
				array( 'back_link' => true )
			);
		}
		$db_res = SMTM_Database::install();
		$db_ok  = ( true === $db_res );
		SMTM_Capabilities::install();
		SMTM_Helpers::hmac_key();
		SMTM_Tutors::register_post_type();
		if ( $db_ok ) {
			$seed_ok = SMTM_Seeder::run();
			if ( ! $seed_ok ) {
				SMTM_Helpers::notice( 'warning', 'StudyMan Tutoring Management activated, but some default seed data could not be saved and will be retried automatically.' );
			}
		} else {
			$msg = is_wp_error( $db_res ) ? $db_res->get_error_message() : 'StudyMan Tutoring Management could not verify all database tables.';
			SMTM_Helpers::notice( 'error', $msg . ' Reload an admin page to retry installation.' );
		}
		SMTM_Logger::audit( 'plugin_activated', 'plugin', 0, array( 'version' => SMTM_VERSION, 'db_ok' => $db_ok ) );
	}

	/**
	 * Deactivation intentionally keeps every table, option, role and record.
	 */
	public static function deactivate() {
		SMTM_Logger::audit( 'plugin_deactivated', 'plugin', 0, array( 'version' => SMTM_VERSION ) );
	}
}
