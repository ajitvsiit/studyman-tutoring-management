<?php
/**
 * Custom capabilities and the optional StudyMan Coordinator role.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Capabilities {

	public static function all() {
		return array(
			'smtm_manage_tutors',
			'smtm_manage_bookings',
			'smtm_manage_payouts',
			'smtm_view_private_data',
		);
	}

	public static function install() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
		$coordinator = get_role( 'smtm_coordinator' );
		$coord_caps  = array(
			'read'                   => true,
			'smtm_manage_bookings'   => true,
			'smtm_view_private_data' => true,
		);
		if ( ! $coordinator ) {
			add_role( 'smtm_coordinator', 'StudyMan Coordinator', $coord_caps );
		} else {
			foreach ( array_keys( $coord_caps ) as $cap ) {
				$coordinator->add_cap( $cap );
			}
		}
	}
}
