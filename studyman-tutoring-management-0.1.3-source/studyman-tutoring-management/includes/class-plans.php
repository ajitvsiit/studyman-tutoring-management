<?php
/**
 * Learning plans: demo, single, multi-session, weekly and monthly.
 * All quantities, validity and default discounts are admin-editable.
 * A plan never renews automatically (no recurring subscriptions in version 1).
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Plans {

	/** @return array[] */
	public static function all( $active_only = false ) {
		global $wpdb;
		$t    = SMTM_Database::table( 'plans' );
		$sql  = "SELECT * FROM $t" . ( $active_only ? ' WHERE is_active = 1' : '' ) . ' ORDER BY sort_order ASC, id ASC';
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return is_array( $rows ) ? $rows : array();
	}

	public static function get( $id ) {
		global $wpdb;
		$t   = SMTM_Database::table( 'plans' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? $row : null;
	}

	/** Human text for a discount, e.g. "10% off" or "₹50.00 off". */
	public static function describe_discount( $type, $value ) {
		if ( 'percent' === $type && (int) $value > 0 ) {
			return SMTM_Helpers::percent_from_bp( $value ) . '% off';
		}
		if ( 'fixed' === $type && (int) $value > 0 ) {
			return SMTM_Helpers::money( $value ) . ' off';
		}
		return 'None';
	}

	/**
	 * Convert a form discount (type + human value) into stored type and value.
	 *
	 * @return array|WP_Error array( type, value )
	 */
	public static function parse_discount( $type, $human_value ) {
		$type = isset( SMTM_Helpers::discount_types()[ $type ] ) ? $type : 'none';
		if ( 'none' === $type || '' === trim( (string) $human_value ) ) {
			return array( 'none', 0 );
		}
		if ( 'percent' === $type ) {
			$bp = SMTM_Helpers::bp_from_percent( $human_value );
			if ( null === $bp ) {
				return new WP_Error( 'smtm_discount', 'A percentage discount must be between 0 and 100.' );
			}
			return array( $bp > 0 ? 'percent' : 'none', $bp );
		}
		$paise = SMTM_Helpers::paise_from_input( $human_value );
		if ( null === $paise ) {
			return new WP_Error( 'smtm_discount', 'A fixed discount must be an amount such as 50 or 50.50.' );
		}
		return array( $paise > 0 ? 'fixed' : 'none', $paise );
	}

	/**
	 * Create or update a plan.
	 *
	 * @param array $data category, label, sessions_count, validity_days, discount_type, discount_value (human), is_active, sort_order.
	 * @param int   $id   0 to create.
	 * @return int|WP_Error
	 */
	public static function save( $data, $id = 0 ) {
		global $wpdb;
		$t        = SMTM_Database::table( 'plans' );
		$cats     = SMTM_Helpers::plan_categories();
		$existing = $id ? self::get( $id ) : null;
		if ( $id && ! $existing ) {
			return new WP_Error( 'smtm_missing', 'That plan no longer exists.' );
		}
		$category = $existing ? $existing['category'] : ( isset( $data['category'] ) ? (string) $data['category'] : '' );
		if ( ! isset( $cats[ $category ] ) ) {
			return new WP_Error( 'smtm_category', 'Please choose a plan type.' );
		}
		$count = isset( $data['sessions_count'] ) ? (int) $data['sessions_count'] : 0;
		if ( in_array( $category, array( 'demo', 'single' ), true ) ) {
			$count = 1;
		}
		if ( $count < 1 || $count > 200 ) {
			return new WP_Error( 'smtm_count', 'The number of sessions must be between 1 and 200.' );
		}
		$label = trim( sanitize_text_field( isset( $data['label'] ) ? $data['label'] : '' ) );
		if ( '' === $label ) {
			$label = $cats[ $category ] . ': ' . $count . ( 1 === $count ? ' session' : ' sessions' );
		}
		$validity = null;
		if ( isset( $data['validity_days'] ) && '' !== trim( (string) $data['validity_days'] ) ) {
			$validity_raw = trim( (string) $data['validity_days'] );
			if ( ! ctype_digit( $validity_raw ) ) {
				return new WP_Error( 'smtm_validity', 'Validity must be a whole number of days between 1 and 3650, or empty for no automatic expiry.' );
			}
			$validity = (int) $validity_raw;
			if ( $validity < 1 || $validity > 3650 ) {
				return new WP_Error( 'smtm_validity', 'Validity must be between 1 and 3650 days, or empty for no automatic expiry.' );
			}
		}
		$disc = self::parse_discount( isset( $data['discount_type'] ) ? $data['discount_type'] : 'none', isset( $data['discount_value'] ) ? $data['discount_value'] : '' );
		if ( is_wp_error( $disc ) ) {
			return $disc;
		}
		$dupe = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE category = %s AND sessions_count = %d AND id <> %d", $category, $count, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $dupe ) {
			return new WP_Error( 'smtm_dupe', 'A plan of this type with this number of sessions already exists.' );
		}
		$row = array(
			'category'               => $category,
			'label'                  => substr( $label, 0, 190 ),
			'sessions_count'         => $count,
			'validity_days'          => $validity,
			'default_discount_type'  => $disc[0],
			'default_discount_value' => $disc[1],
			'is_active'              => empty( $data['is_active'] ) ? 0 : 1,
			'sort_order'             => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
			'updated_at'             => SMTM_Helpers::now(),
		);
		if ( $id ) {
			$ok = $wpdb->update( $t, $row, array( 'id' => (int) $id ) );
			if ( false === $ok ) {
				return new WP_Error( 'smtm_plan_db', 'Could not update the learning plan.' );
			}
			SMTM_Logger::audit( 'plan_updated', 'plan', $id, array( 'category' => $category, 'sessions' => $count, 'active' => $row['is_active'] ) );
			return (int) $id;
		}
		$row['created_at'] = $row['updated_at'];
		$ok                = $wpdb->insert( $t, $row );
		$new_id            = (int) $wpdb->insert_id;
		if ( false === $ok || ! $new_id ) {
			return new WP_Error( 'smtm_plan_db', 'Could not create the learning plan.' );
		}
		SMTM_Logger::audit( 'plan_created', 'plan', $new_id, array( 'category' => $category, 'sessions' => $count ) );
		return $new_id;
	}

	/** Delete a plan only when no booking uses it. Otherwise deactivate it. */
	public static function delete( $id ) {
		global $wpdb;
		$bookings = SMTM_Database::table( 'bookings' );
		$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $bookings WHERE plan_id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $used > 0 ) {
			return new WP_Error( 'smtm_used', 'Bookings use this plan. Deactivate it instead.' );
		}
		$del_plan = $wpdb->delete( SMTM_Database::table( 'plans' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( false === $del_plan ) {
			return new WP_Error( 'smtm_plan_db', 'Could not delete the learning plan.' );
		}
		$del_disc = $wpdb->delete( SMTM_Database::table( 'tutor_plan_discounts' ), array( 'plan_id' => (int) $id ), array( '%d' ) );
		if ( false === $del_disc ) {
			return new WP_Error( 'smtm_plan_db', 'The plan was deleted, but tutor discount overrides could not be cleaned up.' );
		}
		SMTM_Logger::audit( 'plan_deleted', 'plan', $id );
		return true;
	}

	/**
	 * Seed the approved default plans idempotently (skips any plan whose category + sessions_count already exists).
	 *
	 * @return bool True when every default plan exists and is verified in the database.
	 */
	public static function seed() {
		global $wpdb;
		$t        = SMTM_Database::table( 'plans' );
		$existing = array();
		$rows     = $wpdb->get_results( "SELECT category, sessions_count FROM $t", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $rows as $r ) {
			if ( isset( $r['category'], $r['sessions_count'] ) ) {
				$existing[ $r['category'] . ':' . (int) $r['sessions_count'] ] = true;
			}
		}

		$defaults = array(
			array( 'demo', 1, null ),
			array( 'single', 1, null ),
			array( 'multi', 2, null ), array( 'multi', 4, null ), array( 'multi', 8, null ),
			array( 'weekly', 3, 7 ), array( 'weekly', 4, 7 ), array( 'weekly', 5, 7 ), array( 'weekly', 6, 7 ),
			array( 'monthly', 12, 30 ), array( 'monthly', 16, 30 ), array( 'monthly', 20, 30 ), array( 'monthly', 24, 30 ),
		);
		$cats  = SMTM_Helpers::plan_categories();
		$order = 10;
		$ok    = true;
		foreach ( $defaults as $d ) {
			$key = $d[0] . ':' . (int) $d[1];
			if ( isset( $existing[ $key ] ) ) {
				$order += 10;
				continue;
			}
			$label = $cats[ $d[0] ] . ': ' . $d[1] . ( 1 === $d[1] ? ' session' : ' sessions' );
			if ( 'weekly' === $d[0] ) {
				$label = $d[1] . ' sessions per week';
			}
			if ( 'monthly' === $d[0] ) {
				$label = $d[1] . ' sessions per month';
			}
			if ( 'demo' === $d[0] ) {
				$label = 'Demo class';
			}
			if ( 'single' === $d[0] ) {
				$label = 'Single session';
			}
			if ( 'multi' === $d[0] ) {
				$label = $d[1] . ' sessions';
			}
			$res = self::save(
				array(
					'category'       => $d[0],
					'label'          => $label,
					'sessions_count' => $d[1],
					'validity_days'  => null === $d[2] ? '' : $d[2],
					'discount_type'  => 'none',
					'is_active'      => 1,
					'sort_order'     => $order,
				)
			);
			if ( is_wp_error( $res ) ) {
				$ok = false;
			}
			$order += 10;
		}

		$verified = array();
		$after    = $wpdb->get_results( "SELECT category, sessions_count FROM $t", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $after as $r ) {
			if ( isset( $r['category'], $r['sessions_count'] ) ) {
				$verified[ $r['category'] . ':' . (int) $r['sessions_count'] ] = true;
			}
		}
		foreach ( $defaults as $d ) {
			if ( ! isset( $verified[ $d[0] . ':' . (int) $d[1] ] ) ) {
				return false;
			}
		}
		return $ok;
	}
}
