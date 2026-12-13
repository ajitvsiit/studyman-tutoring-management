<?php
/**
 * Admin shell: menu, assets, notices, dashboard and audit log screen.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		SMTM_Admin_Catalog::init();
		SMTM_Admin_Plans::init();
		SMTM_Admin_Tutor::init();
		SMTM_Admin_Requests::init();
		SMTM_Admin_Settings::init();
	}

	public static function menu() {
		add_menu_page( 'StudyMan Tutoring', 'Tutoring', 'smtm_manage_bookings', 'smtm', array( __CLASS__, 'dashboard' ), 'dashicons-welcome-learn-more', 58 );
		add_submenu_page( 'smtm', 'Dashboard', 'Dashboard', 'smtm_manage_bookings', 'smtm', array( __CLASS__, 'dashboard' ) );
		add_submenu_page( 'smtm', 'Subjects', 'Subjects', 'smtm_manage_tutors', 'smtm-subjects', array( 'SMTM_Admin_Catalog', 'render_subjects' ) );
		add_submenu_page( 'smtm', 'Classes', 'Classes', 'smtm_manage_tutors', 'smtm-classes', array( 'SMTM_Admin_Catalog', 'render_classes' ) );
		add_submenu_page( 'smtm', 'Boards / Examinations', 'Boards / Exams', 'smtm_manage_tutors', 'smtm-boards', array( 'SMTM_Admin_Catalog', 'render_boards' ) );
		add_submenu_page( 'smtm', 'Catalogue Links', 'Catalogue Links', 'smtm_manage_tutors', 'smtm-links', array( 'SMTM_Admin_Catalog', 'render_links' ) );
		add_submenu_page( 'smtm', 'Learning Plans', 'Learning Plans', 'smtm_manage_tutors', 'smtm-plans', array( 'SMTM_Admin_Plans', 'render' ) );
		add_submenu_page( 'smtm', 'Tutor Requests', 'Tutor Requests', 'smtm_manage_bookings', 'smtm-requests', array( 'SMTM_Admin_Requests', 'render' ) );
		add_submenu_page( 'smtm', 'Settings', 'Settings', 'manage_options', 'smtm-settings', array( 'SMTM_Admin_Settings', 'render' ) );
		add_submenu_page( 'smtm', 'Audit Log', 'Audit Log', 'manage_options', 'smtm-audit', array( __CLASS__, 'audit_log' ) );
	}

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$ours = ( SMTM_Tutors::POST_TYPE === $screen->post_type ) || ( false !== strpos( (string) $screen->id, 'smtm' ) );
		if ( ! $ours ) {
			return;
		}
		wp_enqueue_style( 'smtm-admin', SMTM_URL . 'admin/css/admin.css', array(), SMTM_VERSION );
		wp_enqueue_script( 'smtm-admin', SMTM_URL . 'admin/js/admin.js', array(), SMTM_VERSION, true );
	}

	public static function notices() {
		foreach ( SMTM_Helpers::take_notices() as $n ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $n['type'] ), esc_html( $n['msg'] ) );
		}
	}

	/** Redirect back to an admin page after a form action. */
	public static function back( $page, $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Verify nonce and capability for an admin-post handler. */
	public static function guard( $action, $cap ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html( 'You do not have permission to do that.' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/* ------------------------------ Dashboard ------------------------------ */

	public static function dashboard() {
		if ( ! current_user_can( 'smtm_manage_bookings' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		$can_tutors   = current_user_can( 'smtm_manage_tutors' );
		$can_settings = current_user_can( 'manage_options' );
		$tc           = SMTM_Tutors::counts();
		$rc           = SMTM_Requests::counts();
		$plans        = SMTM_Plans::all( true );
		$settings     = SMTM_Settings::all();
		echo '<div class="wrap smtm-wrap"><h1>StudyMan Tutoring</h1>';
		echo '<p class="smtm-lead">Phase 1 foundation build. Booking, payments, sessions, feedback and tutor payouts arrive in later phases.</p>';

		echo '<div class="smtm-cards">';
		self::card( 'Tutors', (string) $tc['total'], $can_tutors ? admin_url( 'edit.php?post_type=smtm_tutor' ) : '' );
		self::card( 'Active tutors', (string) $tc['active'], $can_tutors ? admin_url( 'edit.php?post_type=smtm_tutor' ) : '' );
		self::card( 'New tutor requests', (string) $rc['new'], admin_url( 'admin.php?page=smtm-requests&status=new' ) );
		self::card( 'Active plans', (string) count( $plans ), $can_tutors ? admin_url( 'admin.php?page=smtm-plans' ) : '' );
		echo '</div>';

		echo '<h2>Tutor readiness</h2>';
		$ids = SMTM_Tutors::all_ids();
		if ( ! $ids ) {
			echo '<p>No tutors yet.</p>';
		} else {
			echo '<table class="widefat striped smtm-table"><thead><tr><th>Tutor</th><th>Status</th><th>Scope rows</th>';
			if ( $can_tutors ) {
				echo '<th>Base rate</th><th>Notification email</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $ids as $id ) {
				$status_html = SMTM_Tutors::is_active( $id ) ? '<span class="smtm-badge smtm-on">Active</span>' : '<span class="smtm-badge smtm-off">Inactive</span>';
				$edit_url    = $can_tutors ? get_edit_post_link( $id ) : '';
				$name_html   = ( is_string( $edit_url ) && '' !== $edit_url )
					? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $edit_url ), esc_html( get_the_title( $id ) ) )
					: esc_html( get_the_title( $id ) );
				if ( $can_tutors ) {
					$pr    = SMTM_Tutors::pricing( $id );
					$email = (string) get_post_meta( $id, '_smtm_notify_email', true );
					printf(
						'<tr><td>%1$s</td><td>%2$s</td><td>%3$d</td><td>%4$s</td><td>%5$s</td></tr>',
						$name_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						$status_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						(int) SMTM_Tutors::scope_count( $id ),
						(int) $pr['base_rate_paise'] > 0 ? esc_html( SMTM_Helpers::money( $pr['base_rate_paise'] ) ) : '<span class="smtm-muted">not set</span>',
						'' !== $email ? esc_html( $email ) : '<span class="smtm-muted">not set</span>'
					);
				} else {
					printf(
						'<tr><td>%1$s</td><td>%2$s</td><td>%3$d</td></tr>',
						$name_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						$status_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						(int) SMTM_Tutors::scope_count( $id )
					);
				}
			}
			echo '</tbody></table>';
		}

		if ( $can_tutors || $can_settings ) {
			echo '<h2>Setup checklist</h2><table class="widefat striped smtm-table"><tbody>';
			$checks = array(
				array( 'Catalogue has active subjects, classes and boards', count( SMTM_Catalog::items( 'subject', true ) ) && count( SMTM_Catalog::items( 'class', true ) ) && count( SMTM_Catalog::items( 'board', true ) ), 'Review Subjects, Classes and Boards / Exams.' ),
				array( 'Catalogue links reviewed (editable defaults)', (bool) SMTM_Catalog::links( 'subject_class' ), 'Open Catalogue Links and review the defaults.' ),
				array( 'At least one tutor active', $tc['active'] > 0, 'Tutors stay inactive until you activate them.' ),
				array( 'Deposit and demo defaults set', (int) $settings['deposit_fixed_paise'] > 0 || 'percent' === $settings['deposit_mode'], 'Review Settings > Deposits and demo defaults.' ),
				array( 'Public policy texts entered (refund, cancellation, expiry, privacy)', '' !== trim( $settings['refund_policy_text'] . $settings['cancellation_policy_text'] . $settings['expiry_policy_text'] . $settings['privacy_statement_text'] ), 'These texts need legal review before launch.' ),
				array( 'Student data retention period set', (int) $settings['retention_months'] > 0, 'Left blank on purpose. Set it only after legal review.' ),
			);
			foreach ( $checks as $c ) {
				printf( '<tr><td>%1$s</td><td>%2$s</td><td class="smtm-muted">%3$s</td></tr>', esc_html( $c[0] ), $c[1] ? '<span class="smtm-badge smtm-on">Done</span>' : '<span class="smtm-badge smtm-off">To do</span>', esc_html( $c[2] ) );
			}
			echo '</tbody></table>';
		}

		if ( $can_settings ) {
			echo '<h2>Environment (read-only)</h2><table class="widefat striped smtm-table"><tbody>';
			global $wp_version;
			$env   = array();
			$schema = SMTM_Database::verify_schema();
			$env[]  = array( 'Plugin version / database version', SMTM_VERSION . ' / ' . (string) get_option( 'smtm_db_version', 'none' ) );
			$env[]  = array( 'Plugin tables present', $schema['ok'] ? 'Yes' : 'No (' . count( $schema['errors'] ) . ' schema issue(s): reload or reactivate)' );
			$env[] = array( 'PHP / WordPress', PHP_VERSION . ' / ' . $wp_version );
			$env[] = array( 'WooCommerce', defined( 'WC_VERSION' ) ? 'Active, version ' . WC_VERSION : 'Not active (needed from Phase 3)' );
			$env[] = array( 'Razorpay gateway', self::razorpay_status() );
			$env[] = array( 'WooCommerce tax calculation', function_exists( 'wc_tax_enabled' ) ? ( wc_tax_enabled() ? 'Enabled in WooCommerce. Owner and accountant must confirm the setup before launch.' : 'Disabled in WooCommerce. Confirm with your accountant.' ) : 'Unknown (WooCommerce not active)' );
			$env[] = array( 'Tutor LMS', defined( 'TUTOR_VERSION' ) ? 'Active, version ' . TUTOR_VERSION : 'Not detected' );
			$env[] = array( 'WP Mail SMTP', defined( 'WPMS_PLUGIN_VER' ) ? 'Active, version ' . WPMS_PLUGIN_VER : 'Not detected' );
			foreach ( $env as $e ) {
				printf( '<tr><td>%1$s</td><td>%2$s</td></tr>', esc_html( $e[0] ), esc_html( $e[1] ) );
			}
			echo '</tbody></table>';
			echo '<p class="smtm-muted">Detection is informational. The plugin never reads gateway keys or credentials.</p>';
		}
		echo '</div>';
	}

	private static function card( $label, $value, $url = '' ) {
		if ( is_string( $url ) && '' !== $url ) {
			printf( '<a class="smtm-card" href="%1$s"><span class="smtm-card-n">%2$s</span><span class="smtm-card-l">%3$s</span></a>', esc_url( $url ), esc_html( $value ), esc_html( $label ) );
		} else {
			printf( '<div class="smtm-card"><span class="smtm-card-n">%1$s</span><span class="smtm-card-l">%2$s</span></div>', esc_html( $value ), esc_html( $label ) );
		}
	}

	/** Detect a Razorpay gateway by ID only. Nothing is read from its settings. */
	private static function razorpay_status() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! method_exists( WC(), 'payment_gateways' ) ) {
			return 'Unknown (WooCommerce not active)';
		}
		$gateways = WC()->payment_gateways();
		if ( ! is_object( $gateways ) || ! method_exists( $gateways, 'payment_gateways' ) ) {
			return 'Unknown';
		}
		foreach ( array_keys( (array) $gateways->payment_gateways() ) as $id ) {
			if ( false !== stripos( (string) $id, 'razorpay' ) ) {
				return 'Gateway detected: ' . $id;
			}
		}
		return 'No Razorpay gateway detected';
	}

	/* ------------------------------ Audit log ------------------------------ */

	public static function audit_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		global $wpdb;
		$t       = SMTM_Database::table( 'audit_log' );
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$per     = 50;
		$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows    = $wpdb->get_results( 'SELECT * FROM ' . $t . ' ORDER BY id DESC LIMIT ' . (int) $per . ' OFFSET ' . (int) ( ( $page - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		echo '<div class="wrap smtm-wrap"><h1>Audit Log</h1><p class="smtm-lead">Configuration changes made in this plugin. Times are in the site time zone.</p>';
		echo '<table class="widefat striped smtm-table"><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Object</th><th>Details</th></tr></thead><tbody>';
		foreach ( (array) $rows as $r ) {
			$user    = (int) $r['actor_user_id'] ? get_userdata( (int) $r['actor_user_id'] ) : false;
			$snippet = function_exists( 'mb_substr' ) ? mb_substr( (string) $r['data'], 0, 200, 'UTF-8' ) : substr( (string) $r['data'], 0, 200 );
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s #%5$d</td><td><code>%6$s</code></td></tr>',
				esc_html( get_date_from_gmt( $r['created_at'], 'Y-m-d H:i' ) ),
				esc_html( $user ? $user->display_name : 'system' ),
				esc_html( $r['action'] ),
				esc_html( $r['object_type'] ),
				(int) $r['object_id'],
				esc_html( $snippet )
			);
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">No entries yet.</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per );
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
		echo '</div>';
	}
}
