<?php
/**
 * Admin screen: Learning Plans (demo, single, multi-session, weekly, monthly).
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin_Plans {

	public static function init() {
		add_action( 'admin_post_smtm_plan_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_smtm_plan_delete', array( __CLASS__, 'handle_delete' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'smtm_manage_tutors' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		$cats    = SMTM_Helpers::plan_categories();
		$plans   = SMTM_Plans::all( false );
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$edit    = $edit_id ? SMTM_Plans::get( $edit_id ) : null;

		echo '<div class="wrap smtm-wrap"><h1>Learning Plans</h1>';
		echo '<p class="smtm-lead">Packages students can choose from. Session counts, validity and default discounts are yours to change. Plans never renew automatically. A tutor can override the discount for a plan on the tutor profile; the tutor discount replaces the default and discounts never stack.</p>';
		echo '<table class="widefat striped smtm-table"><thead><tr><th>Plan</th><th>Type</th><th>Sessions</th><th>Validity</th><th>Default discount</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $plans as $p ) {
			printf(
				'<tr><td><strong>%1$s</strong></td><td>%2$s</td><td>%3$d</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>',
				esc_html( $p['label'] ),
				esc_html( $cats[ $p['category'] ] ),
				(int) $p['sessions_count'],
				null === $p['validity_days'] ? '<span class="smtm-muted">No automatic expiry</span>' : esc_html( (int) $p['validity_days'] . ' days from the first confirmed session' ),
				esc_html( SMTM_Plans::describe_discount( $p['default_discount_type'], $p['default_discount_value'] ) ),
				$p['is_active'] ? '<span class="smtm-badge smtm-on">Active</span>' : '<span class="smtm-badge smtm-off">Inactive</span>'
			);
			echo '<a class="button button-small" href="' . esc_url( add_query_arg( array( 'page' => 'smtm-plans', 'edit' => (int) $p['id'] ), admin_url( 'admin.php' ) ) ) . '">Edit</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-inline" data-confirm="Delete this plan? This cannot be undone.">';
			wp_nonce_field( 'smtm_plan_delete' );
			echo '<input type="hidden" name="action" value="smtm_plan_delete"><input type="hidden" name="id" value="' . (int) $p['id'] . '">';
			echo '<button type="submit" class="button button-small button-link-delete">Delete</button></form></td></tr>';
		}
		if ( ! $plans ) {
			echo '<tr><td colspan="7">No plans yet.</td></tr>';
		}
		echo '</tbody></table>';

		$v = $edit ? $edit : array( 'category' => 'multi', 'label' => '', 'sessions_count' => 2, 'validity_days' => null, 'default_discount_type' => 'none', 'default_discount_value' => 0, 'is_active' => 1, 'sort_order' => ( count( $plans ) + 1 ) * 10 );
		$disc_value = '';
		if ( 'percent' === $v['default_discount_type'] ) {
			$disc_value = SMTM_Helpers::percent_from_bp( $v['default_discount_value'] );
		} elseif ( 'fixed' === $v['default_discount_type'] ) {
			$disc_value = SMTM_Helpers::paise_to_input( $v['default_discount_value'] );
		}
		echo '<h2>' . ( $edit ? 'Edit plan' : 'Add a plan' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-form">';
		wp_nonce_field( 'smtm_plan_save' );
		echo '<input type="hidden" name="action" value="smtm_plan_save"><input type="hidden" name="id" value="' . ( $edit ? (int) $edit['id'] : 0 ) . '">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="smtm-cat">Type</label></th><td>';
		if ( $edit ) {
			echo esc_html( $cats[ $v['category'] ] ) . '<p class="description">The type cannot be changed after creation.</p>';
		} else {
			echo '<select id="smtm-cat" name="category">';
			foreach ( $cats as $k => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $v['category'], $k, false ), esc_html( $label ) );
			}
			echo '</select>';
		}
		echo '</td></tr>';
		echo '<tr><th><label for="smtm-plabel">Label</label></th><td><input type="text" id="smtm-plabel" name="label" class="regular-text" maxlength="190" value="' . esc_attr( $v['label'] ) . '"><p class="description">Leave empty to create it automatically.</p></td></tr>';
		echo '<tr><th><label for="smtm-count">Sessions</label></th><td><input type="number" id="smtm-count" name="sessions_count" class="small-text" min="1" max="200" value="' . (int) $v['sessions_count'] . '"><p class="description">Demo and Single are always 1 session.</p></td></tr>';
		echo '<tr><th><label for="smtm-validity">Validity (days)</label></th><td><input type="number" id="smtm-validity" name="validity_days" class="small-text" min="1" max="3650" value="' . ( null === $v['validity_days'] ? '' : (int) $v['validity_days'] ) . '"><p class="description">Counted from the first mutually confirmed session, with that day as day 1. Empty means no automatic expiry. Proposed: 7 for weekly and 30 for monthly.</p></td></tr>';
		echo '<tr><th><label for="smtm-dtype">Default discount</label></th><td><select id="smtm-dtype" name="discount_type">';
		foreach ( SMTM_Helpers::discount_types() as $k => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $v['default_discount_type'], $k, false ), esc_html( $label ) );
		}
		echo '</select> <input type="text" name="discount_value" class="small-text" value="' . esc_attr( $disc_value ) . '" aria-label="Discount value"><p class="description">Percentage (for example 10) or rupees (for example 50). Applies to every tutor that has no override of its own.</p></td></tr>';
		echo '<tr><th><label for="smtm-psort">Order</label></th><td><input type="number" id="smtm-psort" name="sort_order" class="small-text" value="' . (int) $v['sort_order'] . '"></td></tr>';
		echo '<tr><th>Active</th><td><label><input type="checkbox" name="is_active" value="1"' . checked( (int) $v['is_active'], 1, false ) . '> Offer this plan</label></td></tr>';
		echo '</tbody></table>';
		submit_button( $edit ? 'Save changes' : 'Add plan' );
		if ( $edit ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'page', 'smtm-plans', admin_url( 'admin.php' ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	public static function handle_save() {
		SMTM_Admin::guard( 'smtm_plan_save', 'smtm_manage_tutors' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$data = array(
			'category'       => isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : '',
			'label'          => isset( $_POST['label'] ) ? wp_unslash( $_POST['label'] ) : '',
			'sessions_count' => isset( $_POST['sessions_count'] ) ? (int) $_POST['sessions_count'] : 0,
			'validity_days'  => isset( $_POST['validity_days'] ) ? sanitize_text_field( wp_unslash( $_POST['validity_days'] ) ) : '',
			'discount_type'  => isset( $_POST['discount_type'] ) ? sanitize_key( wp_unslash( $_POST['discount_type'] ) ) : 'none',
			'discount_value' => isset( $_POST['discount_value'] ) ? sanitize_text_field( wp_unslash( $_POST['discount_value'] ) ) : '',
			'is_active'      => ! empty( $_POST['is_active'] ),
			'sort_order'     => isset( $_POST['sort_order'] ) ? (int) $_POST['sort_order'] : 0,
		);
		$result = SMTM_Plans::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
			SMTM_Admin::back( 'smtm-plans', $id ? array( 'edit' => $id ) : array() );
		}
		SMTM_Helpers::notice( 'success', 'Plan saved.' );
		SMTM_Admin::back( 'smtm-plans' );
	}

	public static function handle_delete() {
		SMTM_Admin::guard( 'smtm_plan_delete', 'smtm_manage_tutors' );
		$result = SMTM_Plans::delete( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
		} else {
			SMTM_Helpers::notice( 'success', 'Plan deleted.' );
		}
		SMTM_Admin::back( 'smtm-plans' );
	}
}
