<?php
/**
 * One-time seed data: catalogue, default links, plans and the four inactive tutor profiles.
 * Seeding never overwrites anything an administrator has edited, and runs only once per seed version.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Seeder {

	const SEED_VERSION = '1.0.0';

	/**
	 * Run one-time seeding idempotently. Marks seed version complete only after
	 * every required seed step succeeds and is verified in the database.
	 *
	 * @return bool
	 */
	public static function run() {
		if ( get_option( 'smtm_seed_version' ) === self::SEED_VERSION ) {
			return true;
		}
		$schema = SMTM_Database::verify_schema();
		if ( empty( $schema['ok'] ) ) {
			return false;
		}

		$items_ok  = SMTM_Catalog::seed_items();
		$links_ok  = $items_ok ? SMTM_Catalog::seed_links( true ) : false;
		$plans_ok  = SMTM_Plans::seed();
		$tutors_ok = SMTM_Tutors::seed();

		if ( ! ( $items_ok && $links_ok && $plans_ok && $tutors_ok ) ) {
			return false;
		}
		update_option( 'smtm_seed_version', self::SEED_VERSION, false );
		SMTM_Logger::audit( 'seed_completed', 'plugin', 0, array( 'seed_version' => self::SEED_VERSION ) );
		return true;
	}
}
