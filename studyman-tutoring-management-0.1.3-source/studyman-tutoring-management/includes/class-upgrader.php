<?php
/**
 * Versioned upgrades. dbDelta is additive, so upgrades never remove data.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Upgrader {

	const LOCK_OPTION = 'smtm_upgrade_lock';
	const LOCK_TTL    = 300;

	public static function maybe_upgrade() {
		$need_db   = ( get_option( 'smtm_db_version' ) !== SMTM_DB_VERSION );
		$need_seed = ( get_option( 'smtm_seed_version' ) !== SMTM_Seeder::SEED_VERSION );
		if ( ! $need_db && ! $need_seed ) {
			return;
		}

		$token = self::acquire_lock();
		if ( '' === $token ) {
			return;
		}

		try {
			wp_cache_delete( 'smtm_db_version', 'options' );
			wp_cache_delete( 'smtm_seed_version', 'options' );

			$need_db = ( get_option( 'smtm_db_version' ) !== SMTM_DB_VERSION );
			if ( $need_db ) {
				$from   = (string) get_option( 'smtm_db_version', 'none' );
				$db_res = SMTM_Database::install();
				if ( is_wp_error( $db_res ) ) {
					SMTM_Helpers::notice( 'error', $db_res->get_error_message() );
					return;
				}
				if ( ! self::refresh_lock( $token ) ) {
					return;
				}
				SMTM_Capabilities::install();
				SMTM_Helpers::hmac_key();
				SMTM_Logger::audit( 'db_upgraded', 'plugin', 0, array( 'from' => $from, 'to' => SMTM_DB_VERSION ) );
			}

			if ( ! self::refresh_lock( $token ) ) {
				return;
			}

			$need_seed = ( get_option( 'smtm_seed_version' ) !== SMTM_Seeder::SEED_VERSION );
			if ( $need_seed ) {
				$schema = SMTM_Database::verify_schema();
				if ( empty( $schema['ok'] ) ) {
					SMTM_Helpers::notice( 'error', 'StudyMan Tutoring Management could not verify the database schema before seeding.' );
					return;
				}
				if ( ! SMTM_Seeder::run() ) {
					SMTM_Helpers::notice( 'warning', 'Some default seed data could not be saved and will be retried automatically.' );
				}
			}
		} finally {
			self::release_lock( $token );
		}
	}

	/**
	 * Acquire a DB-backed upgrade lock with a unique owner token and CAS stale-lock takeover.
	 *
	 * @return string Non-empty owner token on success, or '' when locked by another process.
	 */
	private static function acquire_lock() {
		global $wpdb;
		if ( ! $wpdb ) {
			return '';
		}
		$token = self::generate_token();
		$value = $token . '|' . ( time() + self::LOCK_TTL );

		wp_cache_delete( self::LOCK_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( add_option( self::LOCK_OPTION, $value, '', false ) ) {
			return $token;
		}

		$wpdb->last_error = '';
		$current          = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::LOCK_OPTION
			)
		);
		if ( '' !== $wpdb->last_error ) {
			return '';
		}
		if ( null === $current ) {
			wp_cache_delete( self::LOCK_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return add_option( self::LOCK_OPTION, $value, '', false ) ? $token : '';
		}

		$cur_expires = self::parse_lock_expiry( (string) $current );
		if ( $cur_expires >= time() ) {
			return '';
		}

		// Atomic Compare-And-Swap takeover of an expired lock; at most one concurrent caller wins.
		$wpdb->last_error = '';
		$updated          = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$value,
				self::LOCK_OPTION,
				(string) $current
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		if ( false === $updated || '' !== $wpdb->last_error ) {
			return '';
		}
		return ( 1 === (int) $updated ) ? $token : '';
	}

	/**
	 * Extend the lock expiry only if this process still owns an unexpired lock token.
	 * Never returns success for an expired lock or after SQL failure.
	 *
	 * @param string $token Owner token.
	 * @return bool True if this process still owns a valid refreshed lock.
	 */
	private static function refresh_lock( $token ) {
		global $wpdb;
		if ( ! $wpdb || '' === $token ) {
			return false;
		}
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		$wpdb->last_error = '';
		$current          = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::LOCK_OPTION
			)
		);
		if ( '' !== $wpdb->last_error || ! is_string( $current ) ) {
			return false;
		}
		if ( 0 !== strpos( $current, $token . '|' ) ) {
			return false;
		}

		$now         = time();
		$cur_expires = self::parse_lock_expiry( $current );
		if ( $cur_expires < $now ) {
			return false;
		}

		$new_expires = max( $cur_expires, $now + self::LOCK_TTL );
		$new_value   = $token . '|' . $new_expires;
		if ( $new_value === $current ) {
			return true;
		}

		$wpdb->last_error = '';
		$updated          = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$new_value,
				self::LOCK_OPTION,
				$current
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		if ( false === $updated || '' !== $wpdb->last_error || 1 !== (int) $updated ) {
			return false;
		}

		$wpdb->last_error = '';
		$live             = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::LOCK_OPTION
			)
		);
		if ( '' !== $wpdb->last_error || ! is_string( $live ) || 0 !== strpos( $live, $token . '|' ) ) {
			return false;
		}
		return self::parse_lock_expiry( $live ) >= time();
	}

	/**
	 * Release the lock only if this process still owns the lock token.
	 *
	 * @param string $token Owner token.
	 */
	private static function release_lock( $token ) {
		global $wpdb;
		if ( ! $wpdb || '' === $token ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL
				self::LOCK_OPTION,
				$wpdb->esc_like( $token . '|' ) . '%'
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	private static function parse_lock_expiry( $raw ) {
		if ( false !== strpos( $raw, '|' ) ) {
			$parts = explode( '|', $raw, 2 );
			return (int) $parts[1];
		}
		return (int) $raw;
	}

	private static function generate_token() {
		try {
			return bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $e ) {
			return md5( uniqid( (string) wp_rand(), true ) );
		}
	}
}
