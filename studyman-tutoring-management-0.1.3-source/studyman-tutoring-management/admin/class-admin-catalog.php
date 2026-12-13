<?php
/**
 * Admin screens: Subjects, Classes, Boards / Examinations and Catalogue Links.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin_Catalog {

	public static function init() {
		add_action( 'admin_post_smtm_catalog_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_smtm_catalog_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_smtm_links_save', array( __CLASS__, 'handle_links_save' ) );
		add_action( 'admin_post_smtm_links_reset', array( __CLASS__, 'handle_links_reset' ) );
	}

	private static function page_for( $type ) {
		$map = array( 'subject' => 'smtm-subjects', 'class' => 'smtm-classes', 'board' => 'smtm-boards' );
		return $map[ $type ];
	}

	private static function type_from_post() {
		$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$types = SMTM_Catalog::types();
		return isset( $types[ $type ] ) ? $type : '';
	}

	public static function render_subjects() {
		self::render( 'subject' );
	}

	public static function render_classes() {
		self::render( 'class' );
	}

	public static function render_boards() {
		self::render( 'board' );
	}

	private static function render( $type ) {
		if ( ! current_user_can( 'smtm_manage_tutors' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		$types   = SMTM_Catalog::types();
		$page    = self::page_for( $type );
		$items   = SMTM_Catalog::items( $type, false );
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$edit    = $edit_id ? SMTM_Catalog::get( $edit_id ) : null;
		if ( $edit && $edit['type'] !== $type ) {
			$edit = null;
		}
		$singular = array( 'subject' => 'subject', 'class' => 'class', 'board' => 'board or examination' );

		echo '<div class="wrap smtm-wrap"><h1>' . esc_html( $types[ $type ] ) . '</h1>';
		echo '<p class="smtm-lead">Options students can choose from. Deactivate an item to hide it. An item that is already used can only be deactivated, not deleted.</p>';

		echo '<table class="widefat striped smtm-table"><thead><tr><th>Name</th><th>Short name</th><th>Order</th><th>Status</th><th>Used by</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $items as $row ) {
			$flags = array();
			if ( 'class' === $type && SMTM_Catalog::meta( $row, 'minor_default' ) ) {
				$flags[] = 'Minor by default';
			}
			if ( 'board' === $type && SMTM_Catalog::meta( $row, 'needs_text' ) ) {
				$flags[] = 'Asks the student to type the name';
			}
			printf(
				'<tr><td><strong>%1$s</strong>%2$s</td><td><code>%3$s</code></td><td>%4$d</td><td>%5$s</td><td>%6$d</td><td>',
				esc_html( $row['label'] ),
				$flags ? '<br><span class="smtm-muted">' . esc_html( implode( ', ', $flags ) ) . '</span>' : '',
				esc_html( $row['slug'] ),
				(int) $row['sort_order'],
				$row['is_active'] ? '<span class="smtm-badge smtm-on">Active</span>' : '<span class="smtm-badge smtm-off">Inactive</span>',
				(int) SMTM_Catalog::usage( $row['id'], $type )
			);
			echo '<a class="button button-small" href="' . esc_url( add_query_arg( array( 'page' => $page, 'edit' => (int) $row['id'] ), admin_url( 'admin.php' ) ) ) . '">Edit</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-inline" data-confirm="Delete this item? This cannot be undone.">';
			wp_nonce_field( 'smtm_catalog_delete' );
			echo '<input type="hidden" name="action" value="smtm_catalog_delete"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="id" value="' . (int) $row['id'] . '">';
			echo '<button type="submit" class="button button-small button-link-delete">Delete</button></form>';
			echo '</td></tr>';
		}
		if ( ! $items ) {
			echo '<tr><td colspan="6">Nothing here yet.</td></tr>';
		}
		echo '</tbody></table>';

		$v = $edit ? $edit : array( 'label' => '', 'slug' => '', 'sort_order' => ( count( $items ) + 1 ) * 10, 'is_active' => 1, 'meta' => '' );
		echo '<h2>' . ( $edit ? 'Edit ' : 'Add a ' ) . esc_html( $singular[ $type ] ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smtm-form">';
		wp_nonce_field( 'smtm_catalog_save' );
		echo '<input type="hidden" name="action" value="smtm_catalog_save"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="id" value="' . ( $edit ? (int) $edit['id'] : 0 ) . '">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="smtm-label">Name</label></th><td><input type="text" id="smtm-label" name="label" class="regular-text" maxlength="190" required value="' . esc_attr( $v['label'] ) . '"></td></tr>';
		echo '<tr><th><label for="smtm-slug">Short name</label></th><td><input type="text" id="smtm-slug" name="slug" class="regular-text" maxlength="100" value="' . esc_attr( $v['slug'] ) . '"><p class="description">Letters, numbers and hyphens. Leave empty to create it from the name.</p></td></tr>';
		echo '<tr><th><label for="smtm-order">Order</label></th><td><input type="number" id="smtm-order" name="sort_order" class="small-text" value="' . (int) $v['sort_order'] . '"></td></tr>';
		if ( 'class' === $type ) {
			echo '<tr><th>Minor by default</th><td><label><input type="checkbox" name="minor_default" value="1"' . checked( (bool) SMTM_Catalog::meta( $v, 'minor_default' ), true, false ) . '> Students in this class need a guardian name</label></td></tr>';
		}
		if ( 'board' === $type ) {
			echo '<tr><th>Typed name</th><td><label><input type="checkbox" name="needs_text" value="1"' . checked( (bool) SMTM_Catalog::meta( $v, 'needs_text' ), true, false ) . '> Ask the student to type the name (for an option such as Other, Specify)</label></td></tr>';
		}
		echo '<tr><th>Active</th><td><label><input type="checkbox" name="is_active" value="1"' . checked( (int) $v['is_active'], 1, false ) . '> Show to students</label></td></tr>';
		echo '</tbody></table>';
		submit_button( $edit ? 'Save changes' : 'Add' );
		if ( $edit ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'page', $page, admin_url( 'admin.php' ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	public static function handle_save() {
		SMTM_Admin::guard( 'smtm_catalog_save', 'smtm_manage_tutors' );
		$type = self::type_from_post();
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( '' === $type ) {
			wp_die( esc_html( 'Unknown catalogue type.' ) );
		}
		$data = array(
			'type'          => $type,
			'label'         => isset( $_POST['label'] ) ? wp_unslash( $_POST['label'] ) : '',
			'slug'          => isset( $_POST['slug'] ) ? wp_unslash( $_POST['slug'] ) : '',
			'sort_order'    => isset( $_POST['sort_order'] ) ? (int) $_POST['sort_order'] : 0,
			'is_active'     => ! empty( $_POST['is_active'] ),
			'minor_default' => ! empty( $_POST['minor_default'] ),
			'needs_text'    => ! empty( $_POST['needs_text'] ),
		);
		$result = SMTM_Catalog::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
			SMTM_Admin::back( self::page_for( $type ), $id ? array( 'edit' => $id ) : array() );
		}
		SMTM_Helpers::notice( 'success', 'Saved.' );
		SMTM_Admin::back( self::page_for( $type ) );
	}

	public static function handle_delete() {
		SMTM_Admin::guard( 'smtm_catalog_delete', 'smtm_manage_tutors' );
		$type   = self::type_from_post();
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$result = SMTM_Catalog::delete( $id );
		if ( is_wp_error( $result ) ) {
			SMTM_Helpers::notice( 'error', $result->get_error_message() );
		} else {
			SMTM_Helpers::notice( 'success', 'Deleted.' );
		}
		SMTM_Admin::back( '' !== $type ? self::page_for( $type ) : 'smtm' );
	}

	/* ------------------------------ Links ------------------------------ */

	public static function render_links() {
		if ( ! current_user_can( 'smtm_manage_tutors' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		echo '<div class="wrap smtm-wrap"><h1>Catalogue Links</h1>';
		echo '<p class="smtm-lead">These links decide which options students see at each step. They are editable defaults only. They never make a tutor available: a tutor appears only if the tutor\'s own scope names the choice. If you tick nothing at all in one table, that step is not narrowed.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smtm_links_save' );
		echo '<input type="hidden" name="action" value="smtm_links_save">';
		foreach ( SMTM_Catalog::link_types() as $link_type => $def ) {
			$from_items = SMTM_Catalog::items( $def[0], true );
			$to_items   = SMTM_Catalog::items( $def[1], true );
			$set        = array();
			foreach ( SMTM_Catalog::links( $link_type ) as $pair ) {
				$set[ $pair[0] . ':' . $pair[1] ] = true;
			}
			echo '<h2>' . esc_html( $def[2] ) . '</h2><div class="smtm-scroll"><table class="widefat striped smtm-matrix"><thead><tr><th></th>';
			foreach ( $to_items as $to ) {
				echo '<th>' . esc_html( $to['label'] ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $from_items as $from ) {
				echo '<tr><th>' . esc_html( $from['label'] ) . '</th>';
				foreach ( $to_items as $to ) {
					$key = (int) $from['id'] . ':' . (int) $to['id'];
					printf(
						'<td><input type="checkbox" name="lnk[%1$s][]" value="%2$s" aria-label="%3$s"%4$s></td>',
						esc_attr( $link_type ),
						esc_attr( $key ),
						esc_attr( $from['label'] . ' and ' . $to['label'] ),
						checked( isset( $set[ $key ] ), true, false )
					);
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
		submit_button( 'Save links' );
		echo '</form>';
		echo '<hr><h2>Restore the approved defaults</h2><p>Replaces all three tables with the approved starting map. Your own changes to links will be lost. Catalogue items, tutors and scopes are not touched.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="Replace all links with the approved defaults?">';
		wp_nonce_field( 'smtm_links_reset' );
		echo '<input type="hidden" name="action" value="smtm_links_reset"><button type="submit" class="button">Restore default links</button></form></div>';
	}

	public static function handle_links_save() {
		SMTM_Admin::guard( 'smtm_links_save', 'smtm_manage_tutors' );
		$posted = isset( $_POST['lnk'] ) && is_array( $_POST['lnk'] ) ? wp_unslash( $_POST['lnk'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$failed = false;
		foreach ( array_keys( SMTM_Catalog::link_types() ) as $link_type ) {
			$pairs = array();
			$list  = isset( $posted[ $link_type ] ) && is_array( $posted[ $link_type ] ) ? $posted[ $link_type ] : array();
			foreach ( $list as $entry ) {
				$bits = explode( ':', (string) $entry );
				if ( 2 === count( $bits ) ) {
					$pairs[] = array( absint( $bits[0] ), absint( $bits[1] ) );
				}
			}
			$res = SMTM_Catalog::save_links( $link_type, $pairs );
			if ( is_wp_error( $res ) ) {
				SMTM_Helpers::notice( 'error', $res->get_error_message() );
				$failed = true;
			}
		}
		if ( ! $failed ) {
			SMTM_Helpers::notice( 'success', 'Links saved.' );
		}
		SMTM_Admin::back( 'smtm-links' );
	}

	public static function handle_links_reset() {
		SMTM_Admin::guard( 'smtm_links_reset', 'smtm_manage_tutors' );
		$ok = SMTM_Catalog::seed_links( false );
		if ( ! $ok ) {
			SMTM_Helpers::notice( 'error', 'Some default links could not be restored.' );
		} else {
			SMTM_Logger::audit( 'catalog_links_reset', 'catalog_links' );
			SMTM_Helpers::notice( 'success', 'Default links restored.' );
		}
		SMTM_Admin::back( 'smtm-links' );
	}
}
