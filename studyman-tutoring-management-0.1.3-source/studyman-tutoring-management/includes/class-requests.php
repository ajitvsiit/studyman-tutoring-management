<?php
/**
 * Tutor requests: demand signals from students who found no matching tutor.
 * Phase 1 provides the model, lifecycle and admin handling. The public request form arrives in Phase 2.
 *
 * Lifecycle: new -> reviewing -> sourcing -> fulfilled, or closed (with a reason) at any point; closed can be reopened.
 * Contact details are stored only with explicit consent.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Requests {

	public static function statuses() {
		return array(
			'new'       => 'New',
			'reviewing' => 'Reviewing',
			'sourcing'  => 'Sourcing a tutor',
			'fulfilled' => 'Fulfilled',
			'closed'    => 'Closed',
		);
	}

	/** Allowed next statuses. */
	public static function transitions() {
		return array(
			'new'       => array( 'reviewing', 'closed' ),
			'reviewing' => array( 'sourcing', 'fulfilled', 'closed' ),
			'sourcing'  => array( 'fulfilled', 'closed' ),
			'fulfilled' => array( 'closed' ),
			'closed'    => array( 'reviewing' ),
		);
	}

	public static function get( $id ) {
		global $wpdb;
		$t   = SMTM_Database::table( 'tutor_requests' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? $row : null;
	}

	/**
	 * Create a request.
	 *
	 * @param array $d subject_id, class_id, board_id, board_other_text, mode, requester_name, requester_contact, consent, note.
	 * @return int|WP_Error
	 */
	public static function create( $d ) {
		global $wpdb;
		$subject = SMTM_Catalog::valid_ids( 'subject', array( isset( $d['subject_id'] ) ? $d['subject_id'] : 0 ) );
		$class   = SMTM_Catalog::valid_ids( 'class', array( isset( $d['class_id'] ) ? $d['class_id'] : 0 ) );
		$board   = SMTM_Catalog::valid_ids( 'board', array( isset( $d['board_id'] ) ? $d['board_id'] : 0 ) );
		$mode    = isset( $d['mode'] ) ? (string) $d['mode'] : '';
		if ( ! $subject || ! $class || ! $board || ! isset( SMTM_Helpers::modes()[ $mode ] ) ) {
			return new WP_Error( 'smtm_request', 'Please choose a subject, class, board or examination, and mode.' );
		}
		$board_row  = SMTM_Catalog::get( $board[0] );
		$other_text = null;
		if ( $board_row && SMTM_Catalog::meta( $board_row, 'needs_text' ) ) {
			$other_text = substr( sanitize_text_field( isset( $d['board_other_text'] ) ? $d['board_other_text'] : '' ), 0, 190 );
			if ( '' === $other_text ) {
				$other_text = null;
			}
		}
		$consent = ! empty( $d['consent'] );
		$name    = $consent ? substr( sanitize_text_field( isset( $d['requester_name'] ) ? $d['requester_name'] : '' ), 0, 190 ) : '';
		$contact = $consent ? substr( sanitize_text_field( isset( $d['requester_contact'] ) ? $d['requester_contact'] : '' ), 0, 190 ) : '';
		$now     = SMTM_Helpers::now();
		$ok      = $wpdb->insert(
			SMTM_Database::table( 'tutor_requests' ),
			array(
				'subject_id'         => $subject[0],
				'class_id'           => $class[0],
				'board_id'           => $board[0],
				'board_other_text'   => $other_text,
				'mode'               => $mode,
				'status'             => 'new',
				'requester_name'     => '' !== $name ? $name : null,
				'requester_contact'  => '' !== $contact ? $contact : null,
				'contact_consent_at' => ( $consent && ( '' !== $name || '' !== $contact ) ) ? $now : null,
				'admin_note'         => substr( sanitize_textarea_field( isset( $d['note'] ) ? $d['note'] : '' ), 0, 1000 ),
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'smtm_request_db', 'The request could not be saved.' );
		}
		$id = (int) $wpdb->insert_id;
		SMTM_Logger::audit( 'request_created', 'request', $id, array( 'subject' => $subject[0], 'class' => $class[0], 'board' => $board[0], 'mode' => $mode ) );
		return $id;
	}

	/**
	 * Move a request along its lifecycle.
	 *
	 * @param int    $id     Request ID.
	 * @param string $status New status.
	 * @param array  $args   note, follow_up_on (Y-m-d), closed_reason, fulfilled_tutor_post_id.
	 * @return true|WP_Error
	 */
	public static function update( $id, $status, $args = array() ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'smtm_missing', 'That request no longer exists.' );
		}
		$statuses = self::statuses();
		if ( ! isset( $statuses[ $status ] ) ) {
			return new WP_Error( 'smtm_status', 'Unknown status.' );
		}
		$change = $status !== $row['status'];
		if ( $change ) {
			$map = self::transitions();
			if ( ! isset( $map[ $row['status'] ] ) || ! in_array( $status, $map[ $row['status'] ], true ) ) {
				return new WP_Error( 'smtm_transition', 'That status change is not allowed from the current status.' );
			}
		}
		$data = array(
			'handled_by' => (int) get_current_user_id(),
			'updated_at' => SMTM_Helpers::now(),
		);
		if ( $change ) {
			$data['status'] = $status;
		}
		if ( isset( $args['note'] ) ) {
			$data['admin_note'] = substr( sanitize_textarea_field( $args['note'] ), 0, 1000 );
		}
		if ( isset( $args['follow_up_on'] ) ) {
			$date = trim( (string) $args['follow_up_on'] );
			if ( '' === $date ) {
				$data['follow_up_on'] = null;
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
				$data['follow_up_on'] = $date;
			} else {
				return new WP_Error( 'smtm_date', 'The follow-up date is not valid.' );
			}
		}
		if ( 'closed' === $status ) {
			$reason = isset( $args['closed_reason'] ) ? trim( sanitize_text_field( $args['closed_reason'] ) ) : '';
			if ( '' === $reason ) {
				return new WP_Error( 'smtm_reason', 'Please give a reason for closing the request.' );
			}
			$data['closed_reason'] = substr( $reason, 0, 255 );
		} elseif ( $change ) {
			$data['closed_reason'] = null;
		}
		if ( 'fulfilled' === $status && array_key_exists( 'fulfilled_tutor_post_id', $args ) ) {
			$tutor_id = (int) $args['fulfilled_tutor_post_id'];
			if ( 0 === $tutor_id ) {
				$data['fulfilled_tutor_post_id'] = null;
			} elseif ( self::POST_TYPE_CHECK === get_post_type( $tutor_id ) ) {
				$data['fulfilled_tutor_post_id'] = $tutor_id;
			}
		}
		$ok = $wpdb->update( SMTM_Database::table( 'tutor_requests' ), $data, array( 'id' => (int) $id ) );
		if ( false === $ok ) {
			return new WP_Error( 'smtm_request_db', 'The request could not be updated.' );
		}
		SMTM_Logger::audit( 'request_updated', 'request', $id, array( 'from' => $row['status'], 'to' => $status ) );
		return true;
	}

	/**
	 * Erase requester personal details (name, contact, consent timestamp) while keeping
	 * the anonymous request row intact for aggregate demand counts.
	 *
	 * @param int $id Request ID.
	 * @return int|WP_Error 1 if anonymised, 0 if already anonymous, WP_Error on missing/DB failure.
	 */
	public static function anonymise( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'smtm_missing', 'That request no longer exists.' );
		}
		if ( null === $row['requester_name'] && null === $row['requester_contact'] && null === $row['contact_consent_at'] ) {
			return 0;
		}
		$ok = $wpdb->update(
			SMTM_Database::table( 'tutor_requests' ),
			array(
				'requester_name'     => null,
				'requester_contact'  => null,
				'contact_consent_at' => null,
				'updated_at'         => SMTM_Helpers::now(),
			),
			array( 'id' => (int) $id )
		);
		if ( false === $ok ) {
			return new WP_Error( 'smtm_request_db', 'Could not erase personal data for that request.' );
		}
		SMTM_Logger::audit( 'request_anonymised', 'request', (int) $id );
		return 1;
	}

	const POST_TYPE_CHECK = 'smtm_tutor';

	public static function counts() {
		global $wpdb;
		$t    = SMTM_Database::table( 'tutor_requests' );
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM $t GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out  = array_fill_keys( array_keys( self::statuses() ), 0 );
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] = (int) $r['n'];
			}
		}
		return $out;
	}

	/** Demand summary: open requests grouped by subject, class, board and mode. */
	public static function demand() {
		global $wpdb;
		$t     = SMTM_Database::table( 'tutor_requests' );
		$items = SMTM_Database::table( 'catalog_items' );
		$sql   = "SELECT MAX(s.label) AS subject, MAX(c.label) AS class_label, MAX(b.label) AS board, r.mode AS mode, COUNT(*) AS n
			FROM $t r
			LEFT JOIN $items s ON s.id = r.subject_id
			LEFT JOIN $items c ON c.id = r.class_id
			LEFT JOIN $items b ON b.id = r.board_id
			WHERE r.status IN ('new','reviewing','sourcing')
			GROUP BY r.subject_id, r.class_id, r.board_id, r.mode
			ORDER BY n DESC LIMIT 25";
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * List requests with simple paging.
	 *
	 * @return array { rows:array[], total:int }
	 */
	public static function listing( $status = '', $page = 1, $per_page = 20 ) {
		global $wpdb;
		$t     = SMTM_Database::table( 'tutor_requests' );
		$where = '';
		if ( '' !== $status && isset( self::statuses()[ $status ] ) ) {
			$where = $wpdb->prepare( ' WHERE status = %s', $status );
		}
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t $where" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per_page );
		$rows   = $wpdb->get_results( "SELECT * FROM $t $where ORDER BY created_at DESC, id DESC LIMIT " . (int) $per_page . ' OFFSET ' . (int) $offset, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array( 'rows' => is_array( $rows ) ? $rows : array(), 'total' => $total );
	}
}
