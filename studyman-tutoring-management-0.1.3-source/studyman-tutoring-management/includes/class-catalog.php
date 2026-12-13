<?php
/**
 * Catalogue: subjects, classes and boards / examinations, plus the editable links between them.
 * Links only narrow what students see. They never make a tutor available:
 * eligibility depends solely on each tutor's explicit scope.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Catalog {

	const LINKS_SEED_OPTION = 'smtm_seed_links_done';

	public static function types() {
		return array(
			'subject' => 'Subjects',
			'class'   => 'Classes',
			'board'   => 'Boards / Examinations',
		);
	}

	public static function link_types() {
		return array(
			'subject_class' => array( 'subject', 'class', 'Classes offered for each subject' ),
			'class_board'   => array( 'class', 'board', 'Boards / examinations offered for each class' ),
			'subject_board' => array( 'subject', 'board', 'Boards / examinations offered for each subject' ),
		);
	}

	/** @return array[] Rows as arrays, ordered. */
	public static function items( $type, $active_only = false ) {
		global $wpdb;
		$t   = SMTM_Database::table( 'catalog_items' );
		$sql = $wpdb->prepare( "SELECT * FROM $t WHERE type = %s" . ( $active_only ? ' AND is_active = 1' : '' ) . ' ORDER BY sort_order ASC, label ASC', $type ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return is_array( $rows ) ? $rows : array();
	}

	public static function get( $id ) {
		global $wpdb;
		$t = SMTM_Database::table( 'catalog_items' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? $row : null;
	}

	public static function id_by_slug( $type, $slug ) {
		global $wpdb;
		$t = SMTM_Database::table( 'catalog_items' );
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE type = %s AND slug = %s", $type, $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $id ? (int) $id : 0;
	}

	/** Keep only IDs that exist and belong to the given type. */
	public static function valid_ids( $type, $ids, $active_only = true ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$valid = array();
		foreach ( self::items( $type, $active_only ) as $row ) {
			$valid[ (int) $row['id'] ] = true;
		}
		return array_values( array_filter( $ids, function ( $id ) use ( $valid ) {
			return isset( $valid[ $id ] );
		} ) );
	}

	public static function meta( $row, $key ) {
		$meta = SMTM_Helpers::json_array( isset( $row['meta'] ) ? $row['meta'] : '' );
		return isset( $meta[ $key ] ) ? $meta[ $key ] : null;
	}

	/**
	 * Create or update an item.
	 *
	 * @param array $data type, label, slug, sort_order, is_active, minor_default, needs_text.
	 * @param int   $id   0 to create.
	 * @return int|WP_Error Item ID.
	 */
	public static function save( $data, $id = 0 ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'catalog_items' );
		$types = self::types();
		$type  = isset( $data['type'] ) ? (string) $data['type'] : '';
		if ( ! isset( $types[ $type ] ) ) {
			return new WP_Error( 'smtm_type', 'Unknown catalogue type.' );
		}
		$label = trim( sanitize_text_field( isset( $data['label'] ) ? $data['label'] : '' ) );
		if ( '' === $label || strlen( $label ) > 190 ) {
			return new WP_Error( 'smtm_label', 'Please enter a name of up to 190 characters.' );
		}
		$slug = sanitize_title( ( isset( $data['slug'] ) && '' !== trim( $data['slug'] ) ) ? $data['slug'] : $label );
		if ( '' === $slug ) {
			return new WP_Error( 'smtm_slug', 'The short name (slug) is not valid.' );
		}
		$slug = substr( $slug, 0, 100 );
		$dupe = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE type = %s AND slug = %s AND id <> %d", $type, $slug, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $dupe ) {
			return new WP_Error( 'smtm_dupe', 'Another item already uses that short name.' );
		}
		$meta = array();
		if ( 'class' === $type ) {
			$meta['minor_default'] = empty( $data['minor_default'] ) ? 0 : 1;
		}
		if ( 'board' === $type ) {
			$meta['needs_text'] = empty( $data['needs_text'] ) ? 0 : 1;
		}
		$row = array(
			'type'       => $type,
			'slug'       => $slug,
			'label'      => $label,
			'sort_order' => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
			'is_active'  => empty( $data['is_active'] ) ? 0 : 1,
			'meta'       => wp_json_encode( $meta ),
			'updated_at' => SMTM_Helpers::now(),
		);
		if ( $id ) {
			$before = self::get( $id );
			if ( ! $before || $before['type'] !== $type ) {
				return new WP_Error( 'smtm_missing', 'That item no longer exists.' );
			}
			$ok = $wpdb->update( $t, $row, array( 'id' => (int) $id ) );
			if ( false === $ok ) {
				return new WP_Error( 'smtm_catalog_db', 'Could not update the catalogue item.' );
			}
			SMTM_Logger::audit( 'catalog_updated', 'catalog_item', $id, array( 'type' => $type, 'label' => $label, 'active' => $row['is_active'] ) );
			return (int) $id;
		}
		$row['created_at'] = $row['updated_at'];
		$ok                = $wpdb->insert( $t, $row );
		$new_id            = (int) $wpdb->insert_id;
		if ( false === $ok || ! $new_id ) {
			return new WP_Error( 'smtm_catalog_db', 'Could not create the catalogue item.' );
		}
		SMTM_Logger::audit( 'catalog_created', 'catalog_item', $new_id, array( 'type' => $type, 'label' => $label ) );
		return $new_id;
	}

	/** How many records refer to an item. */
	public static function usage( $id, $type ) {
		global $wpdb;
		if ( ! isset( self::types()[ $type ] ) ) {
			return 0;
		}
		$col = $type . '_id';
		$n   = 0;
		foreach ( array( 'tutor_scopes', 'bookings', 'tutor_requests' ) as $name ) {
			$tbl = SMTM_Database::table( $name );
			$n  += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $tbl WHERE $col = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return $n;
	}

	/** Delete only when nothing refers to the item. Otherwise it must be deactivated. */
	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'smtm_missing', 'That item no longer exists.' );
		}
		if ( self::usage( $id, $row['type'] ) > 0 ) {
			return new WP_Error( 'smtm_used', 'This item is used by tutor scopes, bookings or requests. Deactivate it instead.' );
		}
		$del_item  = $wpdb->delete( SMTM_Database::table( 'catalog_items' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( false === $del_item ) {
			return new WP_Error( 'smtm_catalog_db', 'Could not delete the catalogue item.' );
		}
		$del_links = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . SMTM_Database::table( 'catalog_links' ) . ' WHERE from_id = %d OR to_id = %d', (int) $id, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( false === $del_links ) {
			return new WP_Error( 'smtm_catalog_db', 'The item was deleted, but some stale links could not be removed.' );
		}
		SMTM_Logger::audit( 'catalog_deleted', 'catalog_item', $id, array( 'type' => $row['type'], 'label' => $row['label'] ) );
		return true;
	}

	/** @return array[] Pairs array( from_id, to_id ). */
	public static function links( $link_type ) {
		global $wpdb;
		$t = SMTM_Database::table( 'catalog_links' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT from_id, to_id FROM $t WHERE link_type = %s", $link_type ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( (int) $r['from_id'], (int) $r['to_id'] );
		}
		return $out;
	}

	/**
	 * Replace all links of one type. Pairs are validated against the catalogue.
	 *
	 * @return int|WP_Error Count of saved links, or WP_Error on database failure.
	 */
	public static function save_links( $link_type, $pairs ) {
		global $wpdb;
		$types = self::link_types();
		if ( ! isset( $types[ $link_type ] ) ) {
			return new WP_Error( 'smtm_link_type', 'Unknown link type.' );
		}
		$from_ok = array();
		$to_ok   = array();
		foreach ( self::items( $types[ $link_type ][0] ) as $r ) {
			$from_ok[ (int) $r['id'] ] = true;
		}
		foreach ( self::items( $types[ $link_type ][1] ) as $r ) {
			$to_ok[ (int) $r['id'] ] = true;
		}
		$t    = SMTM_Database::table( 'catalog_links' );
		$now  = SMTM_Helpers::now();
		$vals = array();
		$seen = array();
		foreach ( (array) $pairs as $pair ) {
			$from = isset( $pair[0] ) ? absint( $pair[0] ) : 0;
			$to   = isset( $pair[1] ) ? absint( $pair[1] ) : 0;
			if ( ! isset( $from_ok[ $from ], $to_ok[ $to ] ) || isset( $seen[ $from . ':' . $to ] ) ) {
				continue;
			}
			$seen[ $from . ':' . $to ] = true;
			$vals[]                    = $wpdb->prepare( '(%s,%d,%d,%s,%s)', $link_type, $from, $to, $now, $now );
		}

		$res = SMTM_Database::replace_scoped_rows(
			$t,
			array( 'link_type' => $link_type ),
			array( '%s' ),
			function () use ( $wpdb, $t, $vals ) {
				foreach ( array_chunk( $vals, 200 ) as $chunk ) {
					$wpdb->last_error = '';
					$q_res            = $wpdb->query( "INSERT IGNORE INTO $t (link_type,from_id,to_id,created_at,updated_at) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL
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
		SMTM_Logger::audit( 'catalog_links_saved', 'catalog_links', 0, array( 'link_type' => $link_type, 'count' => count( $vals ) ) );
		return count( $vals );
	}

	/**
	 * Does the current catalogue link set offer this combination to students?
	 * A link type with no rows at all does not narrow anything.
	 */
	public static function combination_offered( $subject_id, $class_id, $board_id ) {
		static $sets = null;
		if ( null === $sets ) {
			$sets = array();
			foreach ( array_keys( self::link_types() ) as $lt ) {
				$sets[ $lt ] = array();
				foreach ( self::links( $lt ) as $pair ) {
					$sets[ $lt ][ $pair[0] . ':' . $pair[1] ] = true;
				}
			}
		}
		$checks = array(
			'subject_class' => $subject_id . ':' . $class_id,
			'class_board'   => $class_id . ':' . $board_id,
			'subject_board' => $subject_id . ':' . $board_id,
		);
		foreach ( $checks as $lt => $key ) {
			if ( $sets[ $lt ] && ! isset( $sets[ $lt ][ $key ] ) ) {
				return false;
			}
		}
		return true;
	}

	/* ---------------- Approved default catalogue (editable) ---------------- */

	public static function default_items() {
		return array(
			'subject' => array(
				array( 'physics', 'Physics' ), array( 'biology', 'Biology' ), array( 'mathematics', 'Mathematics' ),
				array( 'science', 'Science' ), array( 'english', 'English' ),
			),
			'class'   => array(
				array( 'class-6', 'Class 6' ), array( 'class-7', 'Class 7' ), array( 'class-8', 'Class 8' ), array( 'class-9', 'Class 9' ),
				array( 'class-10', 'Class 10' ), array( 'class-11', 'Class 11' ), array( 'class-12', 'Class 12' ), array( 'after-12', 'After 12' ),
			),
			'board'   => array(
				array( 'cbse', 'CBSE' ), array( 'bseb', 'BSEB' ), array( 'icse', 'ICSE' ), array( 'other-boards', 'Other Boards' ),
				array( 'iit-jee', 'IIT-JEE' ), array( 'neet', 'NEET' ), array( 'other-specify', 'Other, Specify' ),
			),
		);
	}

	/** Default link map (approved Q4). Editable defaults, not a promise of tutor availability. */
	public static function default_links() {
		$school   = array( 'cbse', 'bseb', 'icse', 'other-boards' );
		$classes  = array( 'class-6', 'class-7', 'class-8', 'class-9', 'class-10', 'class-11', 'class-12' );
		$senior   = array( 'class-9', 'class-10', 'class-11', 'class-12', 'after-12' );
		$subjects = array( 'physics', 'biology', 'mathematics', 'science', 'english' );
		$links    = array( 'subject_class' => array(), 'class_board' => array(), 'subject_board' => array() );

		$links['subject_class']['physics']     = $senior;
		$links['subject_class']['biology']     = $senior;
		$links['subject_class']['mathematics'] = array_merge( $classes, array( 'after-12' ) );
		$links['subject_class']['science']     = array( 'class-6', 'class-7', 'class-8', 'class-9', 'class-10' );
		$links['subject_class']['english']     = $classes;

		foreach ( $classes as $c ) {
			$links['class_board'][ $c ] = array_merge( $school, array( 'other-specify' ) );
		}
		foreach ( array( 'class-11', 'class-12' ) as $c ) {
			$links['class_board'][ $c ] = array_merge( $links['class_board'][ $c ], array( 'iit-jee', 'neet' ) );
		}
		$links['class_board']['after-12'] = array( 'iit-jee', 'neet', 'other-specify' );

		foreach ( $subjects as $s ) {
			$links['subject_board'][ $s ] = array_merge( $school, array( 'other-specify' ) );
		}
		$links['subject_board']['physics']     = array_merge( $links['subject_board']['physics'], array( 'iit-jee', 'neet' ) );
		$links['subject_board']['mathematics'] = array_merge( $links['subject_board']['mathematics'], array( 'iit-jee' ) );
		$links['subject_board']['biology']     = array_merge( $links['subject_board']['biology'], array( 'neet' ) );
		return $links;
	}

	/**
	 * Seed the default items (skips any that already exist).
	 *
	 * @return bool True when all default items exist and are verified in the database.
	 */
	public static function seed_items() {
		$ok = true;
		foreach ( self::default_items() as $type => $list ) {
			$order = 10;
			foreach ( $list as $pair ) {
				if ( ! self::id_by_slug( $type, $pair[0] ) ) {
					$res = self::save(
						array(
							'type'          => $type,
							'slug'          => $pair[0],
							'label'         => $pair[1],
							'sort_order'    => $order,
							'is_active'     => 1,
							'minor_default' => ( 'class' === $type && 'after-12' !== $pair[0] ) ? 1 : 0,
							'needs_text'    => ( 'board' === $type && 'other-specify' === $pair[0] ) ? 1 : 0,
						)
					);
					if ( is_wp_error( $res ) ) {
						$ok = false;
					}
				}
				$order += 10;
			}
		}
		foreach ( self::default_items() as $type => $list ) {
			foreach ( $list as $pair ) {
				if ( ! self::id_by_slug( $type, $pair[0] ) ) {
					return false;
				}
			}
		}
		return $ok;
	}

	/**
	 * Insert only missing default links for one link_type inside an InnoDB transaction,
	 * preserving any existing administrator-added or pre-existing mappings.
	 *
	 * @param string  $link_type Link type key.
	 * @param array[] $pairs     Pairs array( from_id, to_id ).
	 * @return int|WP_Error Count of processed pairs or WP_Error on failure.
	 */
	private static function insert_missing_links( $link_type, $pairs ) {
		global $wpdb;
		$types = self::link_types();
		if ( ! isset( $types[ $link_type ] ) ) {
			return new WP_Error( 'smtm_link_type', 'Unknown link type.' );
		}
		$t = SMTM_Database::table( 'catalog_links' );
		if ( ! SMTM_Database::supports_transactions( $t ) ) {
			return new WP_Error( 'smtm_tx_unsupported', 'Database table does not support InnoDB transactions.' );
		}
		$now  = SMTM_Helpers::now();
		$vals = array();
		$seen = array();
		foreach ( (array) $pairs as $pair ) {
			$from = isset( $pair[0] ) ? absint( $pair[0] ) : 0;
			$to   = isset( $pair[1] ) ? absint( $pair[1] ) : 0;
			if ( ! $from || ! $to || isset( $seen[ $from . ':' . $to ] ) ) {
				continue;
			}
			$seen[ $from . ':' . $to ] = true;
			$vals[]                    = $wpdb->prepare( '(%s,%d,%d,%s,%s)', $link_type, $from, $to, $now, $now );
		}
		if ( empty( $vals ) ) {
			return 0;
		}
		$wpdb->last_error = '';
		if ( false === $wpdb->query( 'START TRANSACTION' ) || '' !== $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return new WP_Error( 'smtm_tx_start_failed', 'Could not start transaction for link seeding.' );
		}
		foreach ( array_chunk( $vals, 200 ) as $chunk ) {
			$wpdb->last_error = '';
			$q_res            = $wpdb->query( "INSERT IGNORE INTO $t (link_type,from_id,to_id,created_at,updated_at) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( false === $q_res || '' !== $wpdb->last_error ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.PreparedSQL
				return new WP_Error( 'smtm_links_db', 'Could not insert missing default links.' );
			}
		}
		$wpdb->last_error = '';
		if ( false === $wpdb->query( 'COMMIT' ) || '' !== $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.PreparedSQL
			return new WP_Error( 'smtm_tx_commit_uncertain', 'Could not commit default link seeding.' );
		}
		return count( $vals );
	}

	/**
	 * Write the default links with per-link-type completion tracking.
	 *
	 * When $only_if_empty is true:
	 * - Link types already marked complete in smtm_seed_links_done are skipped (preserving intentional admin edits, even if emptied).
	 * - Incomplete link types with 0 rows are seeded via save_links().
	 * - Incomplete link types that already contain partial/manual rows receive a non-destructive additive merge (INSERT IGNORE)
	 *   so existing administrator mappings are never overwritten.
	 *
	 * @param bool $only_if_empty True during initial/retry seeding; false during explicit admin reset.
	 * @return bool True when every link type is seeded and verified complete.
	 */
	public static function seed_links( $only_if_empty = false ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'catalog_links' );
		$map   = self::default_links();
		$types = self::link_types();
		$done  = get_option( self::LINKS_SEED_OPTION, array() );
		$done  = is_array( $done ) ? $done : array();
		$ok    = true;

		foreach ( $map as $link_type => $groups ) {
			if ( $only_if_empty && ! empty( $done[ $link_type ] ) ) {
				continue;
			}
			$pairs    = array();
			$slugs_ok = true;
			foreach ( $groups as $from_slug => $to_slugs ) {
				$from = self::id_by_slug( $types[ $link_type ][0], $from_slug );
				if ( ! $from ) {
					$slugs_ok = false;
					continue;
				}
				foreach ( $to_slugs as $to_slug ) {
					$to = self::id_by_slug( $types[ $link_type ][1], $to_slug );
					if ( ! $to ) {
						$slugs_ok = false;
						continue;
					}
					$pairs[] = array( $from, $to );
				}
			}
			if ( ! $slugs_ok ) {
				$ok = false;
				continue;
			}

			if ( $only_if_empty ) {
				$wpdb->last_error = '';
				$existing_count   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE link_type = %s", $link_type ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( '' !== $wpdb->last_error ) {
					$ok = false;
					continue;
				}
				$res = ( $existing_count > 0 ) ? self::insert_missing_links( $link_type, $pairs ) : self::save_links( $link_type, $pairs );
			} else {
				$res = self::save_links( $link_type, $pairs );
			}

			if ( is_wp_error( $res ) ) {
				$ok = false;
				continue;
			}
			$done[ $link_type ] = true;
			update_option( self::LINKS_SEED_OPTION, $done, false );
		}

		foreach ( array_keys( $map ) as $link_type ) {
			if ( empty( $done[ $link_type ] ) ) {
				return false;
			}
			if ( ! $only_if_empty ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE link_type = %s", $link_type ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( $count < 1 ) {
					return false;
				}
			}
		}
		return $ok;
	}
}
