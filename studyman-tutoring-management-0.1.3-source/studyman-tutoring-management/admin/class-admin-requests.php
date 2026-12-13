<?php
/**
 * Admin screen: Tutor Requests (demand for subjects and classes with no matching tutor).
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin_Requests {

	public static function init() {
		add_action( 'admin_post_smtm_request_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_smtm_request_update', array( __CLASS__, 'handle_update' ) );
		add_action( 'admin_post_smtm_request_anonymise', array( __CLASS__, 'handle_anonymise' ) );
	}

	private static function label_map( $type ) {
		$map = array();
		foreach ( SMTM_Catalog::items( $type, false ) as $row ) {
			$map[ (int) $row['id'] ] = $row['label'];
		}
		return $map;
	}

	public static function render() {
		if ( ! current_user_can( 'smtm_manage_bookings' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		$can_see  = current_user_can( 'smtm_view_private_data' );
		$statuses = SMTM_Requests::statuses();
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$status   = isset( $statuses[ $status ] ) ? $status : '';
		$page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$list     = SMTM_Requests::listing( $status, $page, 20 );
		$subjects = self::label_map( 'subject' );
		$classes  = self::label_map( 'class' );
		$boards   = self::label_map( 'board' );
		$modes    = SMTM_Helpers::modes();
		$counts   = SMTM_Requests::counts();

		echo '<div class="wrap smtm-wrap"><h1>Tutor Requests</h1>';
		echo '<p class="smtm-lead">Students who found no matching tutor. Use this list to see which subjects and classes are in demand. Contact details exist only when the student gave them with consent.</p>';

		echo '<ul class="subsubsub"><li><a href="' . esc_url( add_query_arg( 'page', 'smtm-requests', admin_url( 'admin.php' ) ) ) . '"' . ( '' === $status ? ' class="current"' : '' ) . '>All</a> | </li>';
		$i = 0;
		foreach ( $statuses as $k => $label ) {
			$i++;
			printf(
				'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>%5$s</li>',
				esc_url( add_query_arg( array( 'page' => 'smtm-requests', 'status' => $k ), admin_url( 'admin.php' ) ) ),
				$status === $k ? ' class="current"' : '',
				esc_html( $label ),
				(int) $counts[ $k ],
				$i < count( $statuses ) ? ' | ' : ''
			);
		}
		echo '</ul><div class="clear"></div>';

		$demand = SMTM_Requests::demand();
		if ( $demand ) {
			echo '<h2>Demand (open requests)</h2><table class="widefat striped smtm-table"><thead><tr><th>Subject</th><th>Class</th><th>Board / exam</th><th>Mode</th><th>Requests</th></tr></thead><tbody>';
			foreach ( $demand as $d ) {
				printf( '<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$d</td></tr>', esc_html( (string) $d['subject'] ), esc_html( (string) $d['class_label'] ), esc_html( (string) $d['board'] ), esc_html( isset( $modes[ $d['mode'] ] ) ? $modes[ $d['mode'] ] : $d['mode'] ), (int) $d['n'] );
			}
			echo '</tbody></table>';
		}

		echo '<h2>Requests</h2><table class="widefat striped smtm-table"><thead><tr><th>Received</th><th>Request</th><th>Status</th><th>Follow-up</th>' . ( $can_see ? '<th>Contact</th>' : '' ) . '<th>Update</th></tr></thead><tbody>';
		$tutors = SMTM_Tutors::all_ids();
		foreach ( $list['rows'] as $r ) {
			$what = ( isset( $subjects[ (int) $r['subject_id'] ] ) ? $subjects[ (int) $r['subject_id'] ] : '?' ) . ', ' . ( isset( $classes[ (int) $r['class_id'] ] ) ? $classes[ (int) $r['class_id'] ] : '?' ) . ', ' . ( isset( $boards[ (int) $r['board_id'] ] ) ? $boards[ (int) $r['board_id'] ] : '?' );
			if ( ! empty( $r['board_other_text'] ) ) {
				$what .= ' (' . $r['board_other_text'] . ')';
			}
			$what .= ', ' . ( isset( $modes[ $r['mode'] ] ) ? $modes[ $r['mode'] ] : $r['mode'] );
			printf(
				'<tr><td>%1$s</td><td>%2$s%3$s</td><td>%4$s%5$s</td><td>%6$s</td>',
				esc_html( get_date_from_gmt( $r['created_at'], 'Y-m-d H:i' ) ),
				esc_html( $what ),
				'' !== (string) $r['admin_note'] ? '<br><span class="smtm-muted">' . esc_html( $r['admin_note'] ) . '</span>' : '',
				'<span class="smtm-badge smtm-status-' . esc_attr( $r['status'] ) . '">' . esc_html( $statuses[ $r['status'] ] ) . '</span>',
				'closed' === $r['status'] && ! empty( $r['closed_reason'] ) ? '<br><span class="smtm-muted">' . esc_html( $r['closed_reason'] ) . '</span>' : '',
				! empty( $r['follow_up_on'] ) ? esc_html( $r['follow_up_on'] ) : '<span class="smtm-muted">none</span>'
			);
			if ( $can_see ) {
				$has_pii = ! empty( $r['requester_name'] ) || ! empty( $r['requester_contact'] ) || ! empty( $r['contact_consent_at'] );
				echo '<td>';
				if ( ! empty( $r['requester_name'] ) || ! empty( $r['requester_contact'] ) ) {
					echo esc_html( trim( (string) $r['requester_name'] . ' ' . (string) $r['requester_contact'] ) );
				} else {
					echo '<span class="smtm-muted">not given</span>';
				}
				if ( $has_pii ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-inline" data-confirm="Erase the requester name and contact details from this request? The anonymous demand record will be kept.">';
					wp_nonce_field( 'smtm_request_anonymise_' . (int) $r['id'] );
					echo '<input type="hidden" name="action" value="smtm_request_anonymise"><input type="hidden" name="id" value="' . (int) $r['id'] . '"> ';
					echo '<button type="submit" class="button button-small button-link-delete">Erase contact</button></form>';
				}
				echo '</td>';
			}
			echo '<td>';
			$allowed = SMTM_Requests::transitions();
			echo '<details><summary>Update</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-form smtm-mini">';
			wp_nonce_field( 'smtm_request_update' );
			echo '<input type="hidden" name="action" value="smtm_request_update"><input type="hidden" name="id" value="' . (int) $r['id'] . '">';
			echo '<label>Status <select name="status"><option value="' . esc_attr( $r['status'] ) . '">' . esc_html( $statuses[ $r['status'] ] ) . ' (current)</option>';
			foreach ( isset( $allowed[ $r['status'] ] ) ? $allowed[ $r['status'] ] : array() as $next ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $next ), esc_html( $statuses[ $next ] ) );
			}
			echo '</select></label>';
			echo '<label>Note <textarea name="note" rows="2" maxlength="1000">' . esc_textarea( (string) $r['admin_note'] ) . '</textarea></label>';
			echo '<label>Follow-up date <input type="date" name="follow_up_on" value="' . esc_attr( (string) $r['follow_up_on'] ) . '"></label>';
			echo '<label>Reason if closing <input type="text" name="closed_reason" maxlength="255" value="' . esc_attr( (string) $r['closed_reason'] ) . '"></label>';
			echo '<label>Tutor now covering it (if fulfilled) <select name="fulfilled_tutor_post_id"><option value="0">None</option>';
			foreach ( $tutors as $tid ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $tid, selected( (int) $r['fulfilled_tutor_post_id'], (int) $tid, false ), esc_html( get_the_title( $tid ) ) );
			}
			echo '</select></label>';
			echo '<button type="submit" class="button button-primary button-small">Save</button></form></details></td></tr>';
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="' . ( $can_see ? 6 : 5 ) . '">No requests yet.</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $list['total'] / 20 );
		if ( $pages > 1 ) {
			echo '<p>' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</p>';
		}

		echo '<h2>Record a request manually</h2><p class="description">For requests received by phone or WhatsApp. Contact details are saved only if you tick consent.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-form">';
		wp_nonce_field( 'smtm_request_add' );
		echo '<input type="hidden" name="action" value="smtm_request_add"><table class="form-table"><tbody>';
		self::select_row( 'Subject', 'subject_id', SMTM_Catalog::items( 'subject', true ) );
		self::select_row( 'Class', 'class_id', SMTM_Catalog::items( 'class', true ) );
		self::select_row( 'Board / examination', 'board_id', SMTM_Catalog::items( 'board', true ) );
		echo '<tr><th><label for="smtm-rb-other">Typed board name</label></th><td><input type="text" id="smtm-rb-other" name="board_other_text" class="regular-text" maxlength="190"><p class="description">Only used when the board asks for a typed name.</p></td></tr>';
		echo '<tr><th><label for="smtm-rb-mode">Mode</label></th><td><select id="smtm-rb-mode" name="mode">';
		foreach ( $modes as $k => $label ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $k ), esc_html( $label ) );
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="smtm-rb-name">Name (optional)</label></th><td><input type="text" id="smtm-rb-name" name="requester_name" class="regular-text" maxlength="190"></td></tr>';
		echo '<tr><th><label for="smtm-rb-contact">Contact (optional)</label></th><td><input type="text" id="smtm-rb-contact" name="requester_contact" class="regular-text" maxlength="190"></td></tr>';
		echo '<tr><th>Consent</th><td><label><input type="checkbox" name="consent" value="1"> The person agreed that we may keep their name and contact to follow up on this request</label></td></tr>';
		echo '<tr><th><label for="smtm-rb-note">Note</label></th><td><textarea id="smtm-rb-note" name="note" rows="3" class="large-text" maxlength="1000"></textarea></td></tr>';
		echo '</tbody></table>';
		submit_button( 'Record request' );
		echo '</form></div>';
	}

	private static function select_row( $label, $name, $items ) {
		echo '<tr><th><label for="smtm-rb-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><select id="smtm-rb-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" required><option value="">Select...</option>';
		foreach ( $items as $row ) {
			printf( '<option value="%1$d">%2$s</option>', (int) $row['id'], esc_html( $row['label'] ) );
		}
		echo '</select></td></tr>';
	}

	public static function handle_add() {
		SMTM_Admin::guard( 'smtm_request_add', 'smtm_manage_bookings' );
		$result = SMTM_Requests::create(
			array(
				'subject_id'        => isset( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : 0,
				'class_id'          => isset( $_POST['class_id'] ) ? absint( $_POST['class_id'] ) : 0,
				'board_id'          => isset( $_POST['board_id'] ) ? absint( $_POST['board_id'] ) : 0,
				'board_other_text'  => isset( $_POST['board_other_text'] ) ? wp_unslash( $_POST['board_other_text'] ) : '',
				'mode'              => isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '',
				'requester_name'    => isset( $_POST['requester_name'] ) ? wp_unslash( $_POST['requester_name'] ) : '',
				'requester_contact' => isset( $_POST['requester_contact'] ) ? wp_unslash( $_POST['requester_contact'] ) : '',
				'consent'           => ! empty( $_POST['consent'] ),
				'note'              => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '',
			)
		);
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
		} else {
			SMTM_Helpers::notice( 'success', 'Request recorded.' );
		}
		SMTM_Admin::back( 'smtm-requests' );
	}

	public static function handle_update() {
		SMTM_Admin::guard( 'smtm_request_update', 'smtm_manage_bookings' );
		$result = SMTM_Requests::update(
			isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
			isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '',
			array(
				'note'                    => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '',
				'follow_up_on'            => isset( $_POST['follow_up_on'] ) ? sanitize_text_field( wp_unslash( $_POST['follow_up_on'] ) ) : '',
				'closed_reason'           => isset( $_POST['closed_reason'] ) ? wp_unslash( $_POST['closed_reason'] ) : '',
				'fulfilled_tutor_post_id' => isset( $_POST['fulfilled_tutor_post_id'] ) ? absint( $_POST['fulfilled_tutor_post_id'] ) : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
		} else {
			SMTM_Helpers::notice( 'success', 'Request updated.' );
		}
		SMTM_Admin::back( 'smtm-requests' );
	}

	public static function handle_anonymise() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! current_user_can( 'smtm_manage_bookings' ) ) {
			wp_die( esc_html( 'You do not have permission to do that.' ), '', array( 'response' => 403 ) );
		}
		SMTM_Admin::guard( 'smtm_request_anonymise_' . $id, 'smtm_view_private_data' );
		$result = SMTM_Requests::anonymise( $id );
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
		} elseif ( $result > 0 ) {
			SMTM_Helpers::notice( 'success', 'Personal contact details erased. The anonymous demand record was kept.' );
		} else {
			SMTM_Helpers::notice( 'info', 'No personal contact details were stored on this request.' );
		}
		SMTM_Admin::back( 'smtm-requests' );
	}
}
