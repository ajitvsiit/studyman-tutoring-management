<?php
/**
 * Tutor profiles (custom post type smtm_tutor) and their relational data:
 * eligibility scopes (subject, class, board / examination, mode), pricing and demo settings,
 * and per-plan discount overrides.
 *
 * A tutor is bookable only when ACTIVE and when the tutor's own scope rows name the
 * selected subject, class, board / examination and mode. There is no wildcard.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Tutors {

	const POST_TYPE = 'smtm_tutor';
	const MAX_SCOPE_ROWS = 1500;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	public static function register_post_type() {
		$cap = 'smtm_manage_tutors';
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => 'Tutors',
					'singular_name'      => 'Tutor',
					'add_new'            => 'Add Tutor',
					'add_new_item'       => 'Add New Tutor',
					'edit_item'          => 'Edit Tutor',
					'new_item'           => 'New Tutor',
					'view_item'          => 'View Tutor',
					'search_items'       => 'Search Tutors',
					'not_found'          => 'No tutors found.',
					'not_found_in_trash' => 'No tutors in the trash.',
					'all_items'          => 'Tutors',
					'featured_image'     => 'Tutor photograph',
					'set_featured_image' => 'Set tutor photograph',
					'remove_featured_image' => 'Remove tutor photograph',
					'use_featured_image' => 'Use as tutor photograph',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'smtm',
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'editor', 'thumbnail' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'create_posts'           => $cap,
				),
			)
		);
	}

	/* ------------------------- Status and identity ------------------------- */

	public static function is_active( $tutor_id ) {
		return 'publish' === get_post_status( $tutor_id ) && '1' === (string) get_post_meta( $tutor_id, '_smtm_active', true );
	}

	/** Random key used in public pages instead of the WordPress post ID. */
	public static function public_key( $tutor_id ) {
		$key = (string) get_post_meta( $tutor_id, '_smtm_public_key', true );
		if ( '' === $key ) {
			$key = bin2hex( random_bytes( 8 ) );
			update_post_meta( $tutor_id, '_smtm_public_key', $key );
		}
		return $key;
	}

	public static function counts() {
		$all    = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids' ) );
		$active = 0;
		foreach ( $all as $id ) {
			if ( self::is_active( $id ) ) {
				$active++;
			}
		}
		return array( 'total' => count( $all ), 'active' => $active );
	}

	/** @return int[] Tutor post IDs. */
	public static function all_ids() {
		return get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) );
	}

	/* ------------------------------ Scopes ------------------------------ */

	/** @return array[] Rows from smtm_tutor_scopes. */
	public static function scopes( $tutor_id ) {
		global $wpdb;
		$t    = SMTM_Database::table( 'tutor_scopes' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE tutor_post_id = %d", (int) $tutor_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return is_array( $rows ) ? $rows : array();
	}

	public static function scope_count( $tutor_id ) {
		global $wpdb;
		$t = SMTM_Database::table( 'tutor_scopes' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE tutor_post_id = %d AND is_active = 1", (int) $tutor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Saved builder groups (for re-rendering the editor). */
	public static function scope_groups( $tutor_id ) {
		$groups = SMTM_Helpers::json_array( (string) get_post_meta( $tutor_id, '_smtm_scope_groups', true ) );
		return array_values( array_filter( $groups, 'is_array' ) );
	}

	/** Intended scope noted from the owner's brief (seed profiles only). Never creates rows. */
	public static function intended_groups( $tutor_id ) {
		$data   = SMTM_Helpers::json_array( (string) get_post_meta( $tutor_id, '_smtm_intended_scope', true ) );
		$groups = array();
		foreach ( $data as $g ) {
			$groups[] = array(
				'subjects' => SMTM_Catalog::valid_ids( 'subject', self::ids_from_slugs( 'subject', isset( $g['subjects'] ) ? $g['subjects'] : array() ), false ),
				'classes'  => SMTM_Catalog::valid_ids( 'class', self::ids_from_slugs( 'class', isset( $g['classes'] ) ? $g['classes'] : array() ), false ),
				'boards'   => array(),
				'modes'    => array(),
			);
		}
		return $groups;
	}

	private static function ids_from_slugs( $type, $slugs ) {
		$ids = array();
		foreach ( (array) $slugs as $slug ) {
			$id = SMTM_Catalog::id_by_slug( $type, (string) $slug );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Replace a tutor's scope rows from posted builder groups.
	 * Each group expands to explicit rows: subject x class x board, with mode online, offline or both.
	 *
	 * @return array|WP_Error { rows:int, ignored:int, unreachable:int, truncated:bool, groups:array }
	 */
	public static function save_scope_groups( $tutor_id, $posted ) {
		global $wpdb;
		$t         = SMTM_Database::table( 'tutor_scopes' );
		$modes     = array_keys( SMTM_Helpers::modes() );
		$rows      = array();
		$groups    = array();
		$ignored   = 0;
		$truncated = false;

		foreach ( (array) $posted as $g ) {
			if ( ! is_array( $g ) ) {
				continue;
			}
			$subjects = SMTM_Catalog::valid_ids( 'subject', isset( $g['subjects'] ) ? $g['subjects'] : array() );
			$classes  = SMTM_Catalog::valid_ids( 'class', isset( $g['classes'] ) ? $g['classes'] : array() );
			$boards   = SMTM_Catalog::valid_ids( 'board', isset( $g['boards'] ) ? $g['boards'] : array() );
			$gmodes   = array_values( array_intersect( $modes, array_map( 'sanitize_key', isset( $g['modes'] ) ? (array) $g['modes'] : array() ) ) );
			if ( ! $subjects && ! $classes && ! $boards && ! $gmodes ) {
				continue;
			}
			if ( ! $subjects || ! $classes || ! $boards || ! $gmodes ) {
				$ignored++;
				continue;
			}
			$groups[]   = array( 'subjects' => $subjects, 'classes' => $classes, 'boards' => $boards, 'modes' => $gmodes );
			$mode_value = ( count( $gmodes ) > 1 ) ? 'both' : $gmodes[0];
			foreach ( $subjects as $s ) {
				foreach ( $classes as $c ) {
					foreach ( $boards as $b ) {
						if ( count( $rows ) >= self::MAX_SCOPE_ROWS ) {
							$truncated = true;
							break 3;
						}
						$rows[ $s . ':' . $c . ':' . $b . ':' . $mode_value ] = array( $s, $c, $b, $mode_value );
					}
				}
			}
		}

		$now         = SMTM_Helpers::now();
		$values      = array();
		$unreachable = 0;
		foreach ( $rows as $r ) {
			$values[] = $wpdb->prepare( '(%d,%d,%d,%d,%s,1,%s,%s)', (int) $tutor_id, $r[0], $r[1], $r[2], $r[3], $now, $now );
			if ( ! SMTM_Catalog::combination_offered( $r[0], $r[1], $r[2] ) ) {
				$unreachable++;
			}
		}

		$res = SMTM_Database::replace_scoped_rows(
			$t,
			array( 'tutor_post_id' => (int) $tutor_id ),
			array( '%d' ),
			function () use ( $wpdb, $t, $values ) {
				foreach ( array_chunk( $values, 200 ) as $chunk ) {
					$wpdb->last_error = '';
					$q_res            = $wpdb->query( "INSERT IGNORE INTO $t (tutor_post_id,subject_id,class_id,board_id,mode,is_active,created_at,updated_at) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL
					if ( false === $q_res || '' !== $wpdb->last_error ) {
						return false;
					}
				}
				return true;
			}
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		update_post_meta( $tutor_id, '_smtm_scope_groups', wp_json_encode( $groups ) );
		SMTM_Logger::audit( 'tutor_scope_saved', 'tutor', $tutor_id, array( 'rows' => count( $rows ), 'groups' => count( $groups ) ) );
		return array( 'rows' => count( $rows ), 'ignored' => $ignored, 'unreachable' => $unreachable, 'truncated' => $truncated, 'groups' => $groups );
	}

	/* ------------------------------ Pricing ------------------------------ */

	public static function pricing_defaults() {
		return array(
			'base_rate_paise' => 0,
			'demo_mode'       => 'free',
			'demo_fee_paise'  => 0,
			'demo_minutes'    => null,
			'demo_limit'      => null,
			'session_minutes' => null,
			'payout_share_bp' => null,
		);
	}

	public static function pricing( $tutor_id ) {
		global $wpdb;
		$t   = SMTM_Database::table( 'tutor_pricing' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE tutor_post_id = %d", (int) $tutor_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_merge( self::pricing_defaults(), is_array( $row ) ? $row : array() );
	}

	/**
	 * Upsert the pricing row. Values must already be validated.
	 *
	 * @return true|WP_Error
	 */
	public static function save_pricing( $tutor_id, $data ) {
		global $wpdb;
		$t        = SMTM_Database::table( 'tutor_pricing' );
		$defaults = self::pricing_defaults();
		$filtered = array_intersect_key( (array) $data, $defaults );
		$row      = array_merge( $defaults, $filtered );
		$exists   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE tutor_post_id = %d", (int) $tutor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$row['updated_at'] = SMTM_Helpers::now();
		if ( $exists ) {
			$ok = $wpdb->update( $t, $row, array( 'id' => $exists ) );
		} else {
			$row['tutor_post_id'] = (int) $tutor_id;
			$row['created_at']    = $row['updated_at'];
			$ok                   = $wpdb->insert( $t, $row );
		}
		if ( false === $ok ) {
			return new WP_Error( 'smtm_pricing_db', 'Could not save tutor pricing.' );
		}
		return true;
	}

	/** @return array plan_id => array( type, value ) */
	public static function discounts( $tutor_id ) {
		global $wpdb;
		$t    = SMTM_Database::table( 'tutor_plan_discounts' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT plan_id, discount_type, discount_value FROM $t WHERE tutor_post_id = %d", (int) $tutor_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['plan_id'] ] = array( $r['discount_type'], (int) $r['discount_value'] );
		}
		return $out;
	}

	/**
	 * Replace the tutor's discount overrides. Empty or "none" means: use the plan default.
	 *
	 * @return int|WP_Error Number of saved overrides.
	 */
	public static function save_discounts( $tutor_id, $map ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'tutor_plan_discounts' );
		$now   = SMTM_Helpers::now();
		$valid = array();
		foreach ( SMTM_Plans::all( false ) as $p ) {
			$valid[ (int) $p['id'] ] = true;
		}
		$to_insert = array();
		foreach ( (array) $map as $plan_id => $pair ) {
			$pid = (int) $plan_id;
			if ( ! isset( $valid[ $pid ] ) || ! is_array( $pair ) || ! isset( $pair[0], $pair[1] ) || 'none' === $pair[0] ) {
				continue;
			}
			$to_insert[] = array(
				'plan_id'        => $pid,
				'discount_type'  => (string) $pair[0],
				'discount_value' => (int) $pair[1],
			);
		}

		$res = SMTM_Database::replace_scoped_rows(
			$t,
			array( 'tutor_post_id' => (int) $tutor_id ),
			array( '%d' ),
			function () use ( $wpdb, $t, $tutor_id, $to_insert, $now ) {
				foreach ( $to_insert as $item ) {
					$wpdb->last_error = '';
					$i_res            = $wpdb->insert(
						$t,
						array(
							'tutor_post_id'  => (int) $tutor_id,
							'plan_id'        => $item['plan_id'],
							'discount_type'  => $item['discount_type'],
							'discount_value' => $item['discount_value'],
							'created_at'     => $now,
							'updated_at'     => $now,
						),
						array( '%d', '%d', '%s', '%d', '%s', '%s' )
					);
					if ( false === $i_res || '' !== $wpdb->last_error ) {
						return false;
					}
				}
				return true;
			}
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return count( $to_insert );
	}

	/* --------------------------- Activation rules --------------------------- */

	/** What stops this tutor from being activated? Empty array = ready. */
	public static function readiness_problems( $tutor_id ) {
		$problems = array();
		if ( self::scope_count( $tutor_id ) < 1 ) {
			$problems[] = 'no eligibility scope is saved yet (choose subjects, classes, boards or examinations and modes)';
		}
		$pr = self::pricing( $tutor_id );
		if ( (int) $pr['base_rate_paise'] <= 0 ) {
			$problems[] = 'the base per-session rate is not set';
		}
		if ( 'paid' === $pr['demo_mode'] && (int) $pr['demo_fee_paise'] <= 0 ) {
			$problems[] = 'the demo is set to paid but no demo fee is entered';
		}
		return $problems;
	}

	/* ------------------------------ Seeding ------------------------------ */

	/**
	 * The four approved tutor identities, created INACTIVE with no rates, no scope rows,
	 * and no invented qualifications. The intended scope is only a note that pre-fills the builder.
	 *
	 * @return bool True when all seed profiles exist or were created cleanly.
	 */
	public static function seed() {
		$seeds = array(
			'akg'    => array( 'AKG', 'Physics', array( array( 'subjects' => array( 'physics' ), 'classes' => array() ) ) ),
			'raju'   => array( 'Raju Sir', 'Biology', array( array( 'subjects' => array( 'biology' ), 'classes' => array() ) ) ),
			'raman'  => array( 'S.B. Raman Sir', 'English, Classes 9 to 12', array( array( 'subjects' => array( 'english' ), 'classes' => array( 'class-9', 'class-10', 'class-11', 'class-12' ) ) ) ),
			'mohit'  => array( 'Mohit Sir', 'Mathematics, Science and English, Classes 6 to 10', array( array( 'subjects' => array( 'mathematics', 'science', 'english' ), 'classes' => array( 'class-6', 'class-7', 'class-8', 'class-9', 'class-10' ) ) ) ),
		);
		$ok = true;
		foreach ( $seeds as $key => $seed ) {
			$existing = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'any', 'meta_key' => '_smtm_seed_key', 'meta_value' => $key, 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( $existing ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $seed[0],
					'post_content' => '',
				),
				true
			);
			if ( is_wp_error( $id ) || ! $id ) {
				$ok = false;
				continue;
			}
			update_post_meta( $id, '_smtm_seed_key', $key );
			update_post_meta( $id, '_smtm_active', '0' );
			update_post_meta( $id, '_smtm_intended_scope', wp_json_encode( $seed[2] ) );
			update_post_meta( $id, '_smtm_admin_notes', 'Seed profile from the owner brief. Intended subjects and classes: ' . $seed[1] . '. Boards or examinations, modes, rates and notification email are for the administrator to set. Inactive until activated.' );
			self::public_key( $id );
			SMTM_Logger::audit( 'tutor_seeded', 'tutor', $id, array( 'name' => $seed[0] ) );
		}
		foreach ( array_keys( $seeds ) as $key ) {
			$check = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'any', 'meta_key' => '_smtm_seed_key', 'meta_value' => $key, 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( ! $check ) {
				return false;
			}
		}
		return $ok;
	}
}
