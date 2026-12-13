<?php
/**
 * Privacy: suggested policy text, and WordPress personal data export / erasure for tutor requests.
 * Booking data joins these tools in Phase 2 and 3. Financial and order records are retained or
 * anonymised, never simply deleted, according to accounting and legal requirements.
 * Note: `smtm_audit_log` stores configuration metadata and actor user IDs only (personal/sensitive
 * keys are redacted on write) and is preserved independently for administrative accountability.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Privacy {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<h3>' . esc_html( 'Tutor requests' ) . '</h3><p>' . esc_html( 'If you ask us to find a tutor and give your name or contact details (email, phone or WhatsApp), we keep them only with your consent, to contact you about that request. You can ask us to correct or delete them at any time; email contacts can be exported or erased automatically, and phone or WhatsApp contacts can be erased on request by an administrator or coordinator while keeping the anonymous demand count.' ) . '</p>';
		wp_add_privacy_policy_content( 'StudyMan Tutoring Management', wp_kses_post( wpautop( $text, false ) ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['smtm-tutor-requests'] = array(
			'exporter_friendly_name' => 'StudyMan tutor requests',
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['smtm-tutor-requests'] = array(
			'eraser_friendly_name' => 'StudyMan tutor requests',
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'tutor_requests' );
		$match = strtolower( trim( (string) $email ) );
		if ( '' === $match ) {
			return array( 'data' => array(), 'done' => true );
		}
		$per    = 100;
		$offset = max( 0, ( (int) $page - 1 ) * $per );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $t WHERE LOWER(TRIM(requester_contact)) = %s ORDER BY id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$match,
				$per,
				$offset
			),
			ARRAY_A
		);
		$data = array();
		foreach ( (array) $rows as $r ) {
			$data[] = array(
				'group_id'    => 'smtm-tutor-requests',
				'group_label' => 'Tutor requests',
				'item_id'     => 'smtm-request-' . (int) $r['id'],
				'data'        => array(
					array( 'name' => 'Name', 'value' => (string) $r['requester_name'] ),
					array( 'name' => 'Contact', 'value' => (string) $r['requester_contact'] ),
					array( 'name' => 'Consent given', 'value' => (string) $r['contact_consent_at'] ),
					array( 'name' => 'Requested on', 'value' => (string) $r['created_at'] ),
				),
			);
		}
		return array( 'data' => $data, 'done' => count( (array) $rows ) < $per );
	}

	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'tutor_requests' );
		$match = strtolower( trim( (string) $email ) );
		if ( '' === $match ) {
			return array( 'items_removed' => 0, 'items_retained' => 0, 'messages' => array(), 'done' => true );
		}
		$per      = 100;
		$ids      = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM $t WHERE LOWER(TRIM(requester_contact)) = %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$match,
				$per
			)
		);
		$removed  = 0;
		$retained = 0;
		$messages = array();
		foreach ( (array) $ids as $id ) {
			$res = SMTM_Requests::anonymise( (int) $id );
			if ( is_wp_error( $res ) ) {
				$retained++;
				$messages[] = $res->get_error_message();
			} else {
				$removed += (int) $res;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => count( (array) $ids ) < $per,
		);
	}
}
