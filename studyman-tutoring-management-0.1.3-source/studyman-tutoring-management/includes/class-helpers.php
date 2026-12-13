<?php
/**
 * Small shared helpers: money, percentages, option lists, notices, keys.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Helpers {

	/** Current UTC time in MySQL format. All created_at / updated_at columns are UTC. */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Learning modes. */
	public static function modes() {
		return array(
			'online'  => 'Online (Zoom / Meet)',
			'offline' => 'Offline (Muzaffarpur)',
		);
	}

	/** Plan categories. */
	public static function plan_categories() {
		return array(
			'demo'    => 'Demo class',
			'single'  => 'Single session',
			'multi'   => 'Multi-session package',
			'weekly'  => 'Weekly package',
			'monthly' => 'Monthly package',
		);
	}

	/** Discount types. Percent is stored in basis points (1000 = 10.00%), fixed in paise. */
	public static function discount_types() {
		return array(
			'none'    => 'No discount',
			'percent' => 'Percentage',
			'fixed'   => 'Fixed amount',
		);
	}

	/**
	 * Convert a rupee string such as "1,299.50" or "1,00,000.50" to integer paise.
	 * Rejects internal whitespace, invalid comma placement, negative values, >2 decimals,
	 * and values that would overflow PHP integers on 32-bit platforms.
	 *
	 * @param string $value Input from a form.
	 * @return int|null Paise, or null when empty or invalid.
	 */
	public static function paise_from_input( $value ) {
		$value = trim( (string) $value );
		if ( 0 === strpos( $value, "\u{20B9}" ) ) {
			$value = ltrim( substr( $value, strlen( "\u{20B9}" ) ) );
		}
		if ( '' === $value || preg_match( '/\s/', $value ) ) {
			return null;
		}
		$valid_plain   = preg_match( '/^\d{1,9}(\.\d{1,2})?$/', $value );
		$valid_grouped = preg_match( '/^(?:\d{1,3}(?:,\d{3})+|\d{1,2}(?:,\d{2})*,\d{3})(\.\d{1,2})?$/', $value );
		if ( ! $valid_plain && ! $valid_grouped ) {
			return null;
		}
		$clean  = str_replace( ',', '', $value );
		$parts  = explode( '.', $clean );
		if ( strlen( $parts[0] ) > 9 ) {
			return null;
		}
		$rupees = (int) $parts[0];
		if ( $rupees > intdiv( PHP_INT_MAX - 99, 100 ) ) {
			return null;
		}
		$paise = isset( $parts[1] ) ? (int) str_pad( $parts[1], 2, '0' ) : 0;
		return ( $rupees * 100 ) + $paise;
	}

	/** Paise to a plain decimal string, e.g. 129950 => "1299.50". */
	public static function paise_to_input( $paise ) {
		$paise = max( 0, (int) $paise );
		return sprintf( '%d.%02d', intdiv( $paise, 100 ), $paise % 100 );
	}

	/** Paise to a display string with the rupee sign. */
	public static function money( $paise ) {
		$paise = max( 0, (int) $paise );
		return "\u{20B9}" . number_format( intdiv( $paise, 100 ) ) . '.' . sprintf( '%02d', $paise % 100 );
	}

	/** Percent string "12.5" to basis points 1250. Null when invalid or outside 0 to 100. */
	public static function bp_from_percent( $value ) {
		$value = trim( (string) $value );
		if ( strlen( $value ) > 0 && '%' === substr( $value, -1 ) ) {
			$value = rtrim( substr( $value, 0, -1 ) );
		}
		if ( '' === $value || preg_match( '/\s/', $value ) || ! preg_match( '/^\d{1,3}(\.\d{1,2})?$/', $value ) ) {
			return null;
		}
		$bp = (int) round( (float) $value * 100 );
		return ( $bp >= 0 && $bp <= 10000 ) ? $bp : null;
	}

	/** Basis points 1250 to "12.5". */
	public static function percent_from_bp( $bp ) {
		$bp = max( 0, (int) $bp );
		$s  = sprintf( '%d.%02d', intdiv( $bp, 100 ), $bp % 100 );
		return rtrim( rtrim( $s, '0' ), '.' );
	}

	/** Decode a JSON string to an array. */
	public static function json_array( $json ) {
		if ( ! is_string( $json ) || '' === $json ) {
			return array();
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : array();
	}

	/** Keyed hash secret, generated once at activation and persisted reliably outside the tables. */
	public static function hmac_key() {
		$key = get_option( 'smtm_hmac_key', false );
		if ( is_string( $key ) && strlen( $key ) >= 32 ) {
			return $key;
		}
		try {
			$new_key = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $e ) {
			$new_key = hash( 'sha256', wp_generate_password( 64, true, true ) . wp_salt( 'auth' ) );
		}
		if ( false === $key ) {
			if ( add_option( 'smtm_hmac_key', $new_key, '', false ) ) {
				return $new_key;
			}
			// Another concurrent request may have just inserted it; re-read before overwriting.
			$existing = get_option( 'smtm_hmac_key', false );
			if ( is_string( $existing ) && strlen( $existing ) >= 32 ) {
				return $existing;
			}
		}
		update_option( 'smtm_hmac_key', $new_key, false );
		$persisted = get_option( 'smtm_hmac_key', false );
		return ( is_string( $persisted ) && strlen( $persisted ) >= 32 ) ? $persisted : $new_key;
	}

	/** Queue an admin notice for the current user (shown on the next admin page load). */
	public static function notice( $type, $message ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return;
		}
		$key   = 'smtm_notices_' . $uid;
		$items = get_transient( $key );
		$items = is_array( $items ) ? $items : array();
		$items[] = array(
			'type' => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'msg'  => (string) $message,
		);
		set_transient( $key, $items, 300 );
	}

	/** Fetch and clear the queued notices of the current user. */
	public static function take_notices() {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return array();
		}
		$key   = 'smtm_notices_' . $uid;
		$items = get_transient( $key );
		delete_transient( $key );
		return is_array( $items ) ? $items : array();
	}
}
