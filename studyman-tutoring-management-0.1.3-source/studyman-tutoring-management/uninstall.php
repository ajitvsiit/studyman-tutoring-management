<?php
/**
 * Uninstall. Business records are KEPT by default.
 * Data is removed only when the administrator has ticked "Delete all data on uninstall"
 * AND typed the exact confirmation phrase in Tutoring > Settings > Data.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$smtm_settings = get_option( 'smtm_settings', array() );
$smtm_confirmed = is_array( $smtm_settings )
	&& ! empty( $smtm_settings['delete_on_uninstall'] )
	&& isset( $smtm_settings['uninstall_confirm'] )
	&& 'DELETE ALL STUDYMAN TUTORING DATA' === $smtm_settings['uninstall_confirm'];

if ( ! $smtm_confirmed ) {
	return;
}

global $wpdb;

$smtm_tables = array(
	'catalog_items', 'catalog_links', 'tutor_scopes', 'tutor_pricing', 'plans', 'tutor_plan_discounts',
	'bookings', 'booking_orders', 'booking_log', 'alt_offers', 'sessions', 'validity_extensions',
	'feedback', 'payouts', 'refunds', 'tutor_requests', 'audit_log',
);
foreach ( $smtm_tables as $smtm_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'smtm_' . $smtm_table ); // phpcs:ignore WordPress.DB.PreparedSQL
}

$smtm_posts = get_posts(
	array(
		'post_type'      => 'smtm_tutor',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $smtm_posts as $smtm_post_id ) {
	wp_delete_post( (int) $smtm_post_id, true );
}

foreach ( array( 'smtm_settings', 'smtm_db_version', 'smtm_seed_version', 'smtm_seed_links_done', 'smtm_hmac_key', 'smtm_upgrade_lock' ) as $smtm_option ) {
	delete_option( $smtm_option );
}
delete_transient( 'smtm_upgrade_lock' );
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL
		$wpdb->esc_like( '_transient_smtm_notices_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_smtm_notices_' ) . '%'
	)
);

remove_role( 'smtm_coordinator' );
$smtm_admin = get_role( 'administrator' );
if ( $smtm_admin ) {
	foreach ( array( 'smtm_manage_tutors', 'smtm_manage_bookings', 'smtm_manage_payouts', 'smtm_view_private_data' ) as $smtm_cap ) {
		$smtm_admin->remove_cap( $smtm_cap );
	}
}
