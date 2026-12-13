<?php
/**
 * Tutor profile editor: status, short introduction, eligibility scope builder,
 * pricing and demo settings, per-plan discount overrides and internal notes.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin_Tutor {

	public static function init() {
		add_action( 'add_meta_boxes_' . SMTM_Tutors::POST_TYPE, array( __CLASS__, 'add_boxes' ) );
		add_action( 'save_post_' . SMTM_Tutors::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_' . SMTM_Tutors::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . SMTM_Tutors::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	public static function title_placeholder( $text, $post ) {
		return ( $post && SMTM_Tutors::POST_TYPE === $post->post_type ) ? 'Tutor name' : $text;
	}

	public static function add_boxes() {
		add_meta_box( 'smtm_status', 'Bookable status', array( __CLASS__, 'box_status' ), SMTM_Tutors::POST_TYPE, 'side', 'high' );
		add_meta_box( 'smtm_intro', 'Short introduction (shown on tutor cards)', array( __CLASS__, 'box_intro' ), SMTM_Tutors::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'smtm_scope', 'Eligibility scope: subject, class, board or examination, mode', array( __CLASS__, 'box_scope' ), SMTM_Tutors::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'smtm_pricing', 'Pricing and demo', array( __CLASS__, 'box_pricing' ), SMTM_Tutors::POST_TYPE, 'normal', 'default' );
		add_meta_box( 'smtm_discounts', 'Package discounts for this tutor', array( __CLASS__, 'box_discounts' ), SMTM_Tutors::POST_TYPE, 'normal', 'default' );
		add_meta_box( 'smtm_notes', 'Internal admin notes', array( __CLASS__, 'box_notes' ), SMTM_Tutors::POST_TYPE, 'normal', 'low' );
	}

	/* ------------------------------ Boxes ------------------------------ */

	public static function box_status( $post ) {
		wp_nonce_field( 'smtm_tutor_save', 'smtm_tutor_nonce' );
		$active = '1' === (string) get_post_meta( $post->ID, '_smtm_active', true );
		$email  = (string) get_post_meta( $post->ID, '_smtm_notify_email', true );
		echo '<p><label><input type="checkbox" name="smtm_active" value="1"' . checked( $active, true, false ) . '> <strong>Active (can be booked)</strong></label></p>';
		echo '<p class="description">A tutor is never bookable until you activate the profile. Activation needs a saved eligibility scope and a base rate. The profile must also be Published.</p>';
		if ( 'auto-draft' !== $post->post_status ) {
			$problems = SMTM_Tutors::readiness_problems( $post->ID );
			if ( $problems ) {
				echo '<p class="smtm-warn">Not ready yet: ' . esc_html( implode( '; ', $problems ) ) . '.</p>';
			} else {
				echo '<p class="smtm-ok">Ready to activate.</p>';
			}
		}
		echo '<p><label for="smtm-notify">Notification email for this tutor</label><input type="email" id="smtm-notify" name="smtm_notify_email" class="widefat" maxlength="190" value="' . esc_attr( $email ) . '"></p>';
		echo '<p class="description">Version 1 sends tutor notices by email only. Never shown to students.</p>';
		if ( 'auto-draft' !== $post->post_status ) {
			echo '<p class="description">Public key: <code>' . esc_html( SMTM_Tutors::public_key( $post->ID ) ) . '</code></p>';
		}
	}

	public static function box_intro( $post ) {
		echo '<textarea name="smtm_short_intro" rows="3" class="widefat" maxlength="400">' . esc_textarea( (string) get_post_meta( $post->ID, '_smtm_short_intro', true ) ) . '</textarea>';
		echo '<p class="description">Up to 400 characters. Write only facts you can support. The detailed profile goes in the main editor above and the photograph in the Tutor photograph box.</p>';
	}

	public static function box_notes( $post ) {
		echo '<textarea name="smtm_admin_notes" rows="4" class="widefat" maxlength="2000">' . esc_textarea( (string) get_post_meta( $post->ID, '_smtm_admin_notes', true ) ) . '</textarea>';
		echo '<p class="description">Visible to administrators only.</p>';
	}

	public static function box_scope( $post ) {
		$subjects = SMTM_Catalog::items( 'subject', true );
		$classes  = SMTM_Catalog::items( 'class', true );
		$boards   = SMTM_Catalog::items( 'board', true );
		$groups   = SMTM_Tutors::scope_groups( $post->ID );
		$prefill  = false;
		if ( ! $groups ) {
			$groups = SMTM_Tutors::intended_groups( $post->ID );
			$prefill = (bool) $groups;
		}
		if ( ! $groups ) {
			$groups = array( array( 'subjects' => array(), 'classes' => array(), 'boards' => array(), 'modes' => array() ) );
		}
		echo '<input type="hidden" name="smtm_scope_present" value="1">';
		echo '<p class="description">A tutor appears to students only when one group below names the student\'s subject, class, board or examination and mode. There is no wildcard: choose every board or examination the tutor really teaches. Add another group when the combinations differ, for example Physics for IIT-JEE and NEET in one group and school boards in another.</p>';
		if ( $prefill ) {
			echo '<p class="smtm-warn">The subjects and classes below come from the intended scope noted for this profile. Nothing is saved until you choose boards or examinations and modes and click Update.</p>';
		}
		$count = SMTM_Tutors::scope_count( $post->ID );
		echo '<p><strong>Saved scope rows:</strong> ' . (int) $count . '</p>';
		echo '<div id="smtm-scope-groups" data-next="' . (int) count( $groups ) . '">';
		foreach ( array_values( $groups ) as $i => $g ) {
			self::group_html( (string) $i, $g, $subjects, $classes, $boards );
		}
		echo '</div><p><button type="button" class="button" id="smtm-add-group">Add another group</button></p>';
		echo '<template id="smtm-group-template">';
		self::group_html( '__INDEX__', array( 'subjects' => array(), 'classes' => array(), 'boards' => array(), 'modes' => array() ), $subjects, $classes, $boards );
		echo '</template>';
	}

	private static function group_html( $index, $g, $subjects, $classes, $boards ) {
		$g = array_merge( array( 'subjects' => array(), 'classes' => array(), 'boards' => array(), 'modes' => array() ), $g );
		echo '<fieldset class="smtm-group"><legend>Scope group</legend><div class="smtm-group-cols">';
		self::checklist( $index, 'subjects', 'Subjects', $subjects, $g['subjects'] );
		self::checklist( $index, 'classes', 'Classes', $classes, $g['classes'] );
		self::checklist( $index, 'boards', 'Boards / examinations', $boards, $g['boards'] );
		echo '<div class="smtm-col"><p><strong>Modes</strong></p>';
		foreach ( SMTM_Helpers::modes() as $k => $label ) {
			printf(
				'<label class="smtm-check"><input type="checkbox" name="smtm_scope[%1$s][modes][]" value="%2$s"%3$s> %4$s</label>',
				esc_attr( $index ),
				esc_attr( $k ),
				checked( in_array( $k, (array) $g['modes'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</div></div><p><button type="button" class="button-link smtm-remove-group">Remove this group</button></p></fieldset>';
	}

	private static function checklist( $index, $field, $title, $items, $selected ) {
		$selected = array_map( 'intval', (array) $selected );
		echo '<div class="smtm-col"><p><strong>' . esc_html( $title ) . '</strong> <a href="#" class="smtm-all" data-state="1">all</a> / <a href="#" class="smtm-all" data-state="0">none</a></p>';
		foreach ( $items as $row ) {
			printf(
				'<label class="smtm-check"><input type="checkbox" name="smtm_scope[%1$s][%2$s][]" value="%3$d"%4$s> %5$s</label>',
				esc_attr( $index ),
				esc_attr( $field ),
				(int) $row['id'],
				checked( in_array( (int) $row['id'], $selected, true ), true, false ),
				esc_html( $row['label'] )
			);
		}
		echo '</div>';
	}

	public static function box_pricing( $post ) {
		$pr = SMTM_Tutors::pricing( $post->ID );
		$s  = SMTM_Settings::all();
		echo '<input type="hidden" name="smtm_price_present" value="1"><table class="form-table"><tbody>';
		echo '<tr><th><label for="smtm-rate">Base rate per session (rupees)</label></th><td><input type="text" id="smtm-rate" name="smtm_price[base_rate]" class="small-text" inputmode="decimal" value="' . esc_attr( (int) $pr['base_rate_paise'] > 0 ? SMTM_Helpers::paise_to_input( $pr['base_rate_paise'] ) : '' ) . '"><p class="description">Required to activate. Package prices are calculated from this rate. Nothing is pre-filled.</p></td></tr>';
		echo '<tr><th><label for="smtm-smin">Session length (minutes)</label></th><td><input type="number" id="smtm-smin" name="smtm_price[session_minutes]" class="small-text" min="15" max="240" value="' . esc_attr( null === $pr['session_minutes'] ? '' : (string) (int) $pr['session_minutes'] ) . '" placeholder="' . esc_attr( (string) (int) $s['session_default_minutes'] ) . '"><p class="description">Empty uses the default in Settings.</p></td></tr>';
		echo '<tr><th>Demo class</th><td><label><input type="radio" name="smtm_price[demo_mode]" value="free"' . checked( 'free', $pr['demo_mode'], false ) . '> Free demo (no payment, no deposit)</label><br><label><input type="radio" name="smtm_price[demo_mode]" value="paid"' . checked( 'paid', $pr['demo_mode'], false ) . '> Paid demo (the full fee is paid at booking)</label></td></tr>';
		echo '<tr><th><label for="smtm-dfee">Demo fee (rupees)</label></th><td><input type="text" id="smtm-dfee" name="smtm_price[demo_fee]" class="small-text" inputmode="decimal" value="' . esc_attr( (int) $pr['demo_fee_paise'] > 0 ? SMTM_Helpers::paise_to_input( $pr['demo_fee_paise'] ) : '' ) . '"><p class="description">Only used for a paid demo.</p></td></tr>';
		echo '<tr><th><label for="smtm-dmin">Demo length (minutes)</label></th><td><input type="number" id="smtm-dmin" name="smtm_price[demo_minutes]" class="small-text" min="10" max="240" value="' . esc_attr( null === $pr['demo_minutes'] ? '' : (string) (int) $pr['demo_minutes'] ) . '" placeholder="' . esc_attr( (string) (int) $s['demo_default_minutes'] ) . '"></td></tr>';
		echo '<tr><th><label for="smtm-dlim">Demo limit per student per subject</label></th><td><input type="number" id="smtm-dlim" name="smtm_price[demo_limit]" class="small-text" min="0" max="20" value="' . esc_attr( null === $pr['demo_limit'] ? '' : (string) (int) $pr['demo_limit'] ) . '" placeholder="' . esc_attr( (string) (int) $s['demo_default_limit'] ) . '"><p class="description">Empty uses the default in Settings.</p></td></tr>';
		echo '<tr><th><label for="smtm-share">Tutor payout share (%)</label></th><td><input type="text" id="smtm-share" name="smtm_price[payout_share]" class="small-text" inputmode="decimal" value="' . esc_attr( null === $pr['payout_share_bp'] ? '' : SMTM_Helpers::percent_from_bp( $pr['payout_share_bp'] ) ) . '" placeholder="' . esc_attr( SMTM_Helpers::percent_from_bp( $s['payout_share_bp'] ) ) . '"><p class="description">Empty uses the global split in Settings.</p></td></tr>';
		echo '</tbody></table>';
	}

	public static function box_discounts( $post ) {
		$plans = SMTM_Plans::all( false );
		$have  = SMTM_Tutors::discounts( $post->ID );
		echo '<input type="hidden" name="smtm_disc_present" value="1">';
		echo '<p class="description">A discount set here replaces the plan\'s default discount for this tutor. Discounts never stack. Leave "Use plan default" to follow the default.</p>';
		echo '<table class="widefat striped smtm-table"><thead><tr><th>Plan</th><th>Plan default</th><th>Override for this tutor</th></tr></thead><tbody>';
		foreach ( $plans as $p ) {
			$cur_type  = 'none';
			$cur_value = '';
			if ( isset( $have[ (int) $p['id'] ] ) ) {
				$cur_type  = $have[ (int) $p['id'] ][0];
				$cur_value = 'percent' === $cur_type ? SMTM_Helpers::percent_from_bp( $have[ (int) $p['id'] ][1] ) : SMTM_Helpers::paise_to_input( $have[ (int) $p['id'] ][1] );
			}
			printf( '<tr><td>%1$s%2$s</td><td>%3$s</td><td><select name="smtm_disc[%4$d][type]">', esc_html( $p['label'] ), $p['is_active'] ? '' : ' <span class="smtm-muted">(inactive)</span>', esc_html( SMTM_Plans::describe_discount( $p['default_discount_type'], $p['default_discount_value'] ) ), (int) $p['id'] );
			printf( '<option value="none"%1$s>Use plan default</option><option value="percent"%2$s>Percentage</option><option value="fixed"%3$s>Fixed amount</option>', selected( 'none', $cur_type, false ), selected( 'percent', $cur_type, false ), selected( 'fixed', $cur_type, false ) );
			echo '</select> <input type="text" class="small-text" name="smtm_disc[' . (int) $p['id'] . '][value]" value="' . esc_attr( $cur_value ) . '" aria-label="Override value"></td></tr>';
		}
		if ( ! $plans ) {
			echo '<tr><td colspan="3">No plans yet.</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------ Saving ------------------------------ */

	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( SMTM_Tutors::POST_TYPE !== $post->post_type ) {
			return;
		}
		$nonce = isset( $_POST['smtm_tutor_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['smtm_tutor_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'smtm_tutor_save' ) || ! current_user_can( 'smtm_manage_tutors' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		/* Plain fields. */
		update_post_meta( $post_id, '_smtm_short_intro', substr( sanitize_textarea_field( isset( $_POST['smtm_short_intro'] ) ? wp_unslash( $_POST['smtm_short_intro'] ) : '' ), 0, 400 ) );
		update_post_meta( $post_id, '_smtm_admin_notes', substr( sanitize_textarea_field( isset( $_POST['smtm_admin_notes'] ) ? wp_unslash( $_POST['smtm_admin_notes'] ) : '' ), 0, 2000 ) );
		SMTM_Tutors::public_key( $post_id );

		$email_raw = isset( $_POST['smtm_notify_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['smtm_notify_email'] ) ) ) : '';
		$email     = sanitize_email( $email_raw );
		if ( '' !== $email_raw && ! is_email( $email ) ) {
			SMTM_Helpers::notice( 'error', 'The tutor notification email is not valid, so the previous value was kept.' );
		} else {
			update_post_meta( $post_id, '_smtm_notify_email', $email );
		}

		/* Scope builder (only when the box was on the screen). */
		if ( ! empty( $_POST['smtm_scope_present'] ) ) {
			$posted = isset( $_POST['smtm_scope'] ) && is_array( $_POST['smtm_scope'] ) ? wp_unslash( $_POST['smtm_scope'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$res    = SMTM_Tutors::save_scope_groups( $post_id, $posted );
			if ( is_wp_error( $res ) ) {
				SMTM_Helpers::notice( 'error', $res->get_error_message() );
			} else {
				if ( $res['ignored'] > 0 ) {
					SMTM_Helpers::notice( 'warning', $res['ignored'] . ' scope group(s) were ignored because a group needs at least one subject, class, board or examination, and mode.' );
				}
				if ( $res['truncated'] ) {
					SMTM_Helpers::notice( 'warning', 'The scope is very large. Only the first ' . SMTM_Tutors::MAX_SCOPE_ROWS . ' combinations were saved. Split it into fewer subjects, classes or boards.' );
				}
				if ( $res['unreachable'] > 0 ) {
					SMTM_Helpers::notice( 'warning', $res['unreachable'] . ' saved combination(s) are not offered to students by the current Catalogue Links, so they will not appear. Review Catalogue Links if that is not intended.' );
				}
			}
		}

		/* Pricing and demo. */
		if ( ! empty( $_POST['smtm_price_present'] ) ) {
			self::save_pricing( $post_id );
		}

		/* Discount overrides. */
		if ( ! empty( $_POST['smtm_disc_present'] ) ) {
			$posted             = isset( $_POST['smtm_disc'] ) && is_array( $_POST['smtm_disc'] ) ? wp_unslash( $_POST['smtm_disc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$existing_discounts = SMTM_Tutors::discounts( $post_id );
			$map                = array();
			foreach ( $posted as $plan_id => $d ) {
				$pid   = (int) $plan_id;
				$type  = isset( $d['type'] ) ? sanitize_key( $d['type'] ) : 'none';
				$value = isset( $d['value'] ) ? sanitize_text_field( $d['value'] ) : '';
				$pair  = SMTM_Plans::parse_discount( $type, $value );
				if ( is_wp_error( $pair ) ) {
					SMTM_Helpers::notice( 'error', 'Discount override skipped: ' . $pair->get_error_message() . ( isset( $existing_discounts[ $pid ] ) ? ' The previous override was kept.' : '' ) );
					if ( isset( $existing_discounts[ $pid ] ) ) {
						$map[ $pid ] = $existing_discounts[ $pid ];
					}
					continue;
				}
				$map[ $pid ] = $pair;
			}
			$saved_disc = SMTM_Tutors::save_discounts( $post_id, $map );
			if ( is_wp_error( $saved_disc ) ) {
				SMTM_Helpers::notice( 'error', $saved_disc->get_error_message() );
			} else {
				SMTM_Logger::audit(
					'tutor_discounts_saved',
					'tutor',
					$post_id,
					array(
						'overrides' => count(
							array_filter(
								$map,
								function ( $p ) {
									return 'none' !== $p[0];
								}
							)
						),
					)
				);
			}
		}

		/* Activation last, so the rules see what was just saved. */
		$want = ! empty( $_POST['smtm_active'] );
		$was  = '1' === (string) get_post_meta( $post_id, '_smtm_active', true );
		if ( $want ) {
			$problems = SMTM_Tutors::readiness_problems( $post_id );
			if ( 'publish' !== $post->post_status ) {
				$problems[] = 'the profile is not Published';
			}
			if ( $problems ) {
				update_post_meta( $post_id, '_smtm_active', '0' );
				SMTM_Helpers::notice( 'error', 'This tutor was NOT activated: ' . implode( '; ', $problems ) . '.' );
				if ( $was ) {
					SMTM_Logger::audit( 'tutor_deactivated', 'tutor', $post_id, array( 'reason' => 'readiness' ) );
				}
			} else {
				update_post_meta( $post_id, '_smtm_active', '1' );
				if ( ! $was ) {
					SMTM_Logger::audit( 'tutor_activated', 'tutor', $post_id );
					SMTM_Helpers::notice( 'success', 'Tutor activated. They can now appear in booking results where their scope matches.' );
				}
				if ( '' === (string) get_post_meta( $post_id, '_smtm_notify_email', true ) ) {
					SMTM_Helpers::notice( 'warning', 'No notification email is set for this tutor. Add one before bookings start.' );
				}
			}
		} else {
			update_post_meta( $post_id, '_smtm_active', '0' );
			if ( $was ) {
				SMTM_Logger::audit( 'tutor_deactivated', 'tutor', $post_id, array( 'reason' => 'admin' ) );
			}
		}
	}

	private static function save_pricing( $post_id ) {
		$in  = isset( $_POST['smtm_price'] ) && is_array( $_POST['smtm_price'] ) ? wp_unslash( $_POST['smtm_price'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$old = SMTM_Tutors::pricing( $post_id );
		$new = $old;

		$rate_raw = isset( $in['base_rate'] ) ? trim( sanitize_text_field( $in['base_rate'] ) ) : '';
		if ( '' === $rate_raw ) {
			$new['base_rate_paise'] = 0;
		} else {
			$paise = SMTM_Helpers::paise_from_input( $rate_raw );
			if ( null === $paise ) {
				SMTM_Helpers::notice( 'error', 'The base rate must be an amount such as 999 or 999.50. The previous rate was kept.' );
			} else {
				$new['base_rate_paise'] = $paise;
			}
		}

		$new['session_minutes'] = self::int_or_null( isset( $in['session_minutes'] ) ? $in['session_minutes'] : '', 15, 240, $old['session_minutes'], 'Session length' );
		$new['demo_minutes']    = self::int_or_null( isset( $in['demo_minutes'] ) ? $in['demo_minutes'] : '', 10, 240, $old['demo_minutes'], 'Demo length' );
		$new['demo_limit']      = self::int_or_null( isset( $in['demo_limit'] ) ? $in['demo_limit'] : '', 0, 20, $old['demo_limit'], 'Demo limit' );
		$new['demo_mode']       = ( isset( $in['demo_mode'] ) && 'paid' === $in['demo_mode'] ) ? 'paid' : 'free';

		$fee_raw = isset( $in['demo_fee'] ) ? trim( sanitize_text_field( $in['demo_fee'] ) ) : '';
		if ( '' === $fee_raw ) {
			$new['demo_fee_paise'] = 0;
		} else {
			$fee = SMTM_Helpers::paise_from_input( $fee_raw );
			if ( null === $fee ) {
				SMTM_Helpers::notice( 'error', 'The demo fee must be an amount such as 99 or 99.50. The previous fee was kept.' );
			} else {
				$new['demo_fee_paise'] = $fee;
			}
		}

		$share_raw = isset( $in['payout_share'] ) ? trim( sanitize_text_field( $in['payout_share'] ) ) : '';
		if ( '' === $share_raw ) {
			$new['payout_share_bp'] = null;
		} else {
			$bp = SMTM_Helpers::bp_from_percent( $share_raw );
			if ( null === $bp ) {
				SMTM_Helpers::notice( 'error', 'The payout share must be a percentage from 0 to 100. The previous value was kept.' );
			} else {
				$new['payout_share_bp'] = $bp;
			}
		}

		$res = SMTM_Tutors::save_pricing(
			$post_id,
			array(
				'base_rate_paise' => (int) $new['base_rate_paise'],
				'demo_mode'       => $new['demo_mode'],
				'demo_fee_paise'  => (int) $new['demo_fee_paise'],
				'demo_minutes'    => $new['demo_minutes'],
				'demo_limit'      => $new['demo_limit'],
				'session_minutes' => $new['session_minutes'],
				'payout_share_bp' => $new['payout_share_bp'],
			)
		);
		if ( is_wp_error( $res ) ) {
			SMTM_Helpers::notice( 'error', $res->get_error_message() );
			return;
		}
		SMTM_Logger::audit(
			'tutor_pricing_saved',
			'tutor',
			$post_id,
			array(
				'rate_before' => (int) $old['base_rate_paise'],
				'rate_after'  => (int) $new['base_rate_paise'],
				'demo_mode'   => $new['demo_mode'],
			)
		);
	}

	private static function int_or_null( $value, $min, $max, $previous = null, $label = 'Field' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		if ( ! ctype_digit( $value ) ) {
			SMTM_Helpers::notice( 'error', $label . ' must be a whole number. The previous value was kept.' );
			return null === $previous ? null : (int) $previous;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/* ------------------------------ List columns ------------------------------ */

	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $label ) {
			$new[ $k ] = $label;
			if ( 'title' === $k ) {
				$new['smtm_status'] = 'Status';
				$new['smtm_scope']  = 'Scope rows';
				$new['smtm_rate']   = 'Base rate';
				$new['smtm_email']  = 'Notification email';
			}
		}
		unset( $new['date'] );
		return $new;
	}

	public static function column_value( $column, $post_id ) {
		switch ( $column ) {
			case 'smtm_status':
				echo SMTM_Tutors::is_active( $post_id ) ? '<span class="smtm-badge smtm-on">Active</span>' : '<span class="smtm-badge smtm-off">Inactive</span>';
				break;
			case 'smtm_scope':
				echo (int) SMTM_Tutors::scope_count( $post_id );
				break;
			case 'smtm_rate':
				$pr = SMTM_Tutors::pricing( $post_id );
				echo (int) $pr['base_rate_paise'] > 0 ? esc_html( SMTM_Helpers::money( $pr['base_rate_paise'] ) ) : '&mdash;';
				break;
			case 'smtm_email':
				$e = (string) get_post_meta( $post_id, '_smtm_notify_email', true );
				echo '' !== $e ? esc_html( $e ) : '&mdash;';
				break;
		}
	}
}
