<?php
/**
 * Audit log for administrative configuration changes independent of bookings
 * (approved permanent table: smtm_audit_log).
 *
 * Access & retention policy:
 * - Append-only via SMTM_Logger::audit(); no edit or delete endpoints exist.
 * - Admin log viewer requires `manage_options`.
 * - Sensitive keys and personal data are redacted automatically before storage.
 * - Preserved across normal upgrades, deactivation, and default uninstall; deleted only
 *   when explicit double-guarded uninstall deletion is confirmed.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Logger {

	const MAX_JSON_BYTES = 4096;

	/** Keys whose values must never be stored in the configuration audit log. */
	private static function sensitive_keys() {
		return array(
			'email', 'notify_email', 'admin_notify_email', 'requester_name', 'requester_contact',
			'contact', 'mobile', 'contact_mobile', 'phone', 'whatsapp', 'password', 'pass',
			'secret', 'token', 'request_token', 'hmac', 'hmac_key', 'key', 'admin_note', 'notes',
			'refund_policy_text', 'cancellation_policy_text', 'expiry_policy_text', 'privacy_statement_text',
		);
	}

	/**
	 * Recursively redact sensitive keys before serializing audit context.
	 *
	 * @param array $data Context array.
	 * @return array
	 */
	private static function scrub( $data ) {
		$blocked = array_flip( self::sensitive_keys() );
		$out     = array();
		foreach ( $data as $k => $v ) {
			$lk = strtolower( (string) $k );
			if ( isset( $blocked[ $lk ] ) ) {
				$out[ $k ] = '[redacted]';
			} elseif ( is_array( $v ) ) {
				$out[ $k ] = self::scrub( $v );
			} else {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Write one audit entry. Never throws; logging must not break the action being logged.
	 *
	 * @param string $action      Short action key, e.g. tutor_activated.
	 * @param string $object_type e.g. tutor, catalog_item, plan, settings, request.
	 * @param int    $object_id   Related ID or 0.
	 * @param array  $data        Small context array. Never put secrets or personal data here.
	 */
	public static function audit( $action, $object_type, $object_id = 0, $data = array() ) {
		global $wpdb;
		$table = SMTM_Database::table( 'audit_log' );
		if ( ! $wpdb ) {
			return;
		}
		$clean = is_array( $data ) ? self::scrub( $data ) : array();
		$json  = wp_json_encode( $clean );
		if ( ! is_string( $json ) || '' === $json ) {
			$json = '{}';
		} elseif ( strlen( $json ) > self::MAX_JSON_BYTES ) {
			$json = wp_json_encode( array( 'truncated' => true ) );
		}
		$wpdb->insert(
			$table,
			array(
				'actor_user_id' => (int) get_current_user_id(),
				'action'        => substr( sanitize_key( $action ), 0, 60 ),
				'object_type'   => substr( sanitize_key( $object_type ), 0, 40 ),
				'object_id'     => (int) $object_id,
				'data'          => $json ? $json : '{}',
				'created_at'    => SMTM_Helpers::now(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}
}
