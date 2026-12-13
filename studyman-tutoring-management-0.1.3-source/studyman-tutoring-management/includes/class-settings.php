<?php
/**
 * Plugin settings (single option array "smtm_settings").
 * Tax is NOT a setting: orders follow the WooCommerce tax configuration.
 * Retention is blank by default: nothing is purged until the owner sets a period.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Settings {

	const OPTION = 'smtm_settings';

	/** @var array|null */
	private static $cache = null;

	public static function init() {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'on_updated' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	/** Defaults. Money in paise, percentages in basis points. */
	public static function defaults() {
		return array(
			'admin_notify_email'      => '',
			'offline_enabled'         => 1,
			'offline_location_text'   => 'Physics Planet, Mithanpura, Muzaffarpur, Bihar',
			'payment_window_hours'    => 48,
			'payment_reminder_hours'  => 24,
			'deposit_mode'            => 'fixed',
			'deposit_fixed_paise'     => 9900,
			'deposit_percent_bp'      => 0,
			'deposit_min_paise'       => 9900,
			'deposit_categories'      => array( 'single', 'multi', 'weekly', 'monthly' ),
			'demo_default_limit'      => 1,
			'demo_default_minutes'    => 30,
			'session_default_minutes' => 60,
			'payout_share_bp'         => 7000,
			'policy_version'          => '',
			'refund_policy_text'      => '',
			'cancellation_policy_text' => '',
			'expiry_policy_text'      => '',
			'privacy_statement_text'  => '',
			'no_tutor_message'        => 'Sorry, no tutor is currently available for your selected subject and academic requirements. Please contact StudyMan for assistance.',
			'schedule_notice'         => 'Selected dates and time slots are preferences only. Final class schedule will be confirmed by StudyMan after checking tutor availability.',
			'retention_months'        => 0,
			'delete_on_uninstall'     => 0,
			'uninstall_confirm'       => '',
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Field definitions for the admin screen: section => array( title, fields ).
	 * Types: text, email, int, bool, money, percent, select, multicheck, textarea, html.
	 */
	public static function sections() {
		$cats = SMTM_Helpers::plan_categories();
		unset( $cats['demo'] );
		return array(
			'general'  => array(
				'title'  => 'General and notifications',
				'fields' => array(
					'admin_notify_email'     => array( 'Admin notification email', 'email', 'Receives tutoring notices. Leave empty to use the WordPress administration email. Tutor addresses are set on each tutor profile.' ),
					'offline_enabled'        => array( 'Offer offline tutoring', 'bool', 'When off, only online tutors can be selected.' ),
					'offline_location_text'  => array( 'Offline location shown to students', 'text', 'Public place name only. Never a tutor address.' ),
					'payment_window_hours'   => array( 'Payment window (hours)', 'int', 'An unpaid booking is cancelled after this time. Default 48.' ),
					'payment_reminder_hours' => array( 'Payment reminder after (hours)', 'int', 'Must be shorter than the payment window. 0 disables the reminder. Default 24.' ),
				),
			),
			'pricing'  => array(
				'title'  => 'Deposits and demo defaults',
				'fields' => array(
					'deposit_mode'            => array( 'Booking deposit type', 'select', 'Fixed amount or percentage of the package price.', array( 'fixed' => 'Fixed amount', 'percent' => 'Percentage' ) ),
					'deposit_fixed_paise'     => array( 'Fixed deposit (rupees)', 'money', 'Default 99. Used when the type is Fixed.' ),
					'deposit_percent_bp'      => array( 'Deposit percentage', 'percent', 'Used when the type is Percentage, for example 10.' ),
					'deposit_min_paise'       => array( 'Minimum deposit (rupees)', 'money', 'Lower limit when the type is Percentage.' ),
					'deposit_categories'      => array( 'Plans that need a deposit', 'multicheck', 'A deposit is never more than the package total. A paid demo is always paid in full instead.', $cats ),
					'demo_default_limit'      => array( 'Free demos per student per subject', 'int', 'Default 1. A tutor can override it.' ),
					'demo_default_minutes'    => array( 'Default demo length (minutes)', 'int', 'A tutor can override it.' ),
					'session_default_minutes' => array( 'Default session length (minutes)', 'int', 'Default 60. A tutor can override it.' ),
				),
			),
			'payouts'  => array(
				'title'  => 'Tutor payout split',
				'fields' => array(
					'payout_share_bp' => array( 'Tutor share (%)', 'percent', 'Proposed 70. StudyMan keeps the rest. A tutor can have their own value on the tutor profile.' ),
				),
			),
			'policies' => array(
				'title'  => 'Policies and messages',
				'fields' => array(
					'policy_version'           => array( 'Policy version label', 'text', 'For example 2026-01. Stored with every consent. Change it whenever the texts change.' ),
					'refund_policy_text'       => array( 'Refund policy', 'html', 'Public text. Requires legal review before launch.' ),
					'cancellation_policy_text' => array( 'Cancellation policy', 'html', 'Public text. Requires legal review before launch.' ),
					'expiry_policy_text'       => array( 'Package expiry policy', 'html', 'Public text. Requires legal review before launch.' ),
					'privacy_statement_text'   => array( 'Booking privacy statement', 'html', 'Shown with the consent tick at booking. Requires legal review before launch.' ),
					'no_tutor_message'         => array( 'No tutor available message', 'textarea', '' ),
					'schedule_notice'          => array( 'Schedule preference notice', 'textarea', '' ),
				),
			),
			'data'     => array(
				'title'  => 'Data retention and removal',
				'fields' => array(
					'retention_months'    => array( 'Student data retention (months)', 'int', 'Blank or 0 means not set, and nothing is removed automatically. The final period needs legal review.' ),
					'delete_on_uninstall' => array( 'Delete all plugin data on uninstall', 'bool', 'Off by default. Business records are kept when the plugin is deleted unless this is ticked AND the phrase below is typed.' ),
					'uninstall_confirm'   => array( 'Uninstall confirmation phrase', 'text', 'Type exactly: DELETE ALL STUDYMAN TUTORING DATA' ),
				),
			),
		);
	}

	/** Sanitise the posted settings (register_setting callback). */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? wp_unslash( $input ) : array();
		$current = self::all();
		$out     = $current;
		foreach ( self::sections() as $section ) {
			foreach ( $section['fields'] as $key => $def ) {
				$type = $def[1];
				$raw  = isset( $input[ $key ] ) ? $input[ $key ] : null;
				switch ( $type ) {
					case 'bool':
						$out[ $key ] = empty( $raw ) ? 0 : 1;
						break;
					case 'email':
						$email_raw = trim( (string) $raw );
						$email     = sanitize_email( $email_raw );
						if ( '' !== $email_raw && ! is_email( $email ) ) {
							add_settings_error( self::OPTION, 'smtm_email', 'The admin notification email is not valid and was not saved.' );
							$email = (string) $current[ $key ];
						}
						$out[ $key ] = $email;
						break;
					case 'int':
						$int_raw = trim( (string) $raw );
						if ( '' === $int_raw ) {
							$out[ $key ] = 0;
						} elseif ( ! preg_match( '/^\d+$/', $int_raw ) ) {
							add_settings_error( self::OPTION, 'smtm_int_' . $key, '"' . $def[0] . '" must be a whole number. The previous value was kept.' );
							$out[ $key ] = (int) $current[ $key ];
						} else {
							$out[ $key ] = max( 0, min( 100000, (int) $int_raw ) );
						}
						break;
					case 'money':
						$paise = SMTM_Helpers::paise_from_input( (string) $raw );
						if ( null === $paise ) {
							add_settings_error( self::OPTION, 'smtm_money_' . $key, '"' . $def[0] . '" must be an amount such as 99 or 99.50. The previous value was kept.' );
							$paise = (int) $current[ $key ];
						}
						$out[ $key ] = $paise;
						break;
					case 'percent':
						$bp = SMTM_Helpers::bp_from_percent( (string) $raw );
						if ( null === $bp ) {
							add_settings_error( self::OPTION, 'smtm_pct_' . $key, '"' . $def[0] . '" must be a percentage from 0 to 100. The previous value was kept.' );
							$bp = (int) $current[ $key ];
						}
						$out[ $key ] = $bp;
						break;
					case 'select':
						$out[ $key ] = ( is_string( $raw ) && isset( $def[3][ $raw ] ) ) ? (string) $raw : (string) $current[ $key ];
						break;
					case 'multicheck':
						$vals        = is_array( $raw ) ? $raw : array();
						$out[ $key ] = array_values( array_intersect( array_keys( $def[3] ), array_map( 'sanitize_key', $vals ) ) );
						break;
					case 'html':
						$out[ $key ] = wp_kses_post( (string) $raw );
						break;
					case 'textarea':
						$out[ $key ] = sanitize_textarea_field( (string) $raw );
						break;
					default:
						$out[ $key ] = sanitize_text_field( (string) $raw );
				}
			}
		}
		/* Cross-field rules. */
		$out['payment_window_hours'] = max( 1, min( 720, (int) $out['payment_window_hours'] ) );
		if ( (int) $out['payment_reminder_hours'] >= (int) $out['payment_window_hours'] ) {
			$out['payment_reminder_hours'] = 0;
			add_settings_error( self::OPTION, 'smtm_reminder', 'The payment reminder must be shorter than the payment window, so it was switched off.' );
		}
		if ( 'percent' === $out['deposit_mode'] && (int) $out['deposit_percent_bp'] <= 0 ) {
			$out['deposit_mode'] = 'fixed';
			add_settings_error( self::OPTION, 'smtm_deposit', 'A percentage deposit needs a percentage above 0, so the type was set back to Fixed.' );
		}
		$out['demo_default_minutes']    = max( 10, min( 240, (int) $out['demo_default_minutes'] ) );
		$out['session_default_minutes'] = max( 15, min( 240, (int) $out['session_default_minutes'] ) );
		$out['demo_default_limit']      = max( 0, min( 20, (int) $out['demo_default_limit'] ) );
		$out['retention_months']        = max( 0, min( 240, (int) $out['retention_months'] ) );
		if ( empty( $out['delete_on_uninstall'] ) ) {
			$out['uninstall_confirm'] = '';
		}
		return $out;
	}

	/** Audit which keys changed. Values of long policy texts are never copied into the log. */
	public static function on_updated( $old, $new ) {
		$old     = is_array( $old ) ? $old : array();
		$new     = is_array( $new ) ? $new : array();
		$changed = array();
		foreach ( $new as $key => $value ) {
			if ( ! array_key_exists( $key, $old ) || $old[ $key ] !== $value ) {
				$changed[] = $key;
			}
		}
		if ( $changed ) {
			SMTM_Logger::audit( 'settings_updated', 'settings', 0, array( 'changed' => $changed ) );
		}
	}
}
