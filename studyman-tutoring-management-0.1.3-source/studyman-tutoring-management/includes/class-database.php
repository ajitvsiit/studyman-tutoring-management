<?php
/**
 * Database schema (Phase 0 v0.3, section 5) and installer.
 * Amounts are stored as integer paise. Times are stored in UTC unless a column is a plain date.
 * Discount values: percent = basis points (1000 = 10.00%), fixed = paise.
 * Created with dbDelta, so upgrades are additive and never destroy data.
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Database {

	/** Table name without prefix => full name helper. */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'smtm_' . $name;
	}

	/** All table keys, in creation order. */
	public static function names() {
		return array(
			'catalog_items', 'catalog_links', 'tutor_scopes', 'tutor_pricing', 'plans', 'tutor_plan_discounts',
			'bookings', 'booking_orders', 'booking_log', 'alt_offers', 'sessions', 'validity_extensions',
			'feedback', 'payouts', 'refunds', 'tutor_requests', 'audit_log',
		);
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$p = $wpdb->prefix . 'smtm_';
		$c = $wpdb->get_charset_collate();
		$sql = array();

		$sql[] = "CREATE TABLE {$p}catalog_items (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(20) NOT NULL,
  slug varchar(100) NOT NULL,
  label varchar(190) NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  meta longtext,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY type_slug (type,slug),
  KEY type_active (type,is_active,sort_order)
) $c;";

		$sql[] = "CREATE TABLE {$p}catalog_links (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  link_type varchar(20) NOT NULL,
  from_id bigint(20) unsigned NOT NULL,
  to_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY link_unique (link_type,from_id,to_id),
  KEY link_to (link_type,to_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}tutor_scopes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tutor_post_id bigint(20) unsigned NOT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  class_id bigint(20) unsigned NOT NULL,
  board_id bigint(20) unsigned NOT NULL,
  mode varchar(10) NOT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY scope_unique (tutor_post_id,subject_id,class_id,board_id,mode),
  KEY scope_match (subject_id,class_id,board_id,mode),
  KEY scope_tutor (tutor_post_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}tutor_pricing (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tutor_post_id bigint(20) unsigned NOT NULL,
  base_rate_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  demo_mode varchar(10) NOT NULL DEFAULT 'free',
  demo_fee_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  demo_minutes int(11) DEFAULT NULL,
  demo_limit int(11) DEFAULT NULL,
  session_minutes int(11) DEFAULT NULL,
  payout_share_bp int(11) DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY tutor_unique (tutor_post_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}plans (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  category varchar(20) NOT NULL,
  label varchar(190) NOT NULL,
  sessions_count int(11) NOT NULL,
  validity_days int(11) DEFAULT NULL,
  default_discount_type varchar(10) NOT NULL DEFAULT 'none',
  default_discount_value bigint(20) unsigned NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY plan_unique (category,sessions_count),
  KEY plan_active (is_active,sort_order)
) $c;";

		$sql[] = "CREATE TABLE {$p}tutor_plan_discounts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tutor_post_id bigint(20) unsigned NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  discount_type varchar(10) NOT NULL DEFAULT 'none',
  discount_value bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY tutor_plan (tutor_post_id,plan_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}bookings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  public_ref varchar(32) NOT NULL,
  request_token varchar(64) NOT NULL,
  status varchar(40) NOT NULL DEFAULT 'draft',
  status_before_hold varchar(40) DEFAULT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  class_id bigint(20) unsigned NOT NULL,
  board_id bigint(20) unsigned NOT NULL,
  board_other_text varchar(190) DEFAULT NULL,
  mode varchar(10) NOT NULL,
  tutor_selection varchar(10) NOT NULL DEFAULT 'specific',
  tutor_post_id bigint(20) unsigned DEFAULT NULL,
  pref_tutor_1 bigint(20) unsigned DEFAULT NULL,
  pref_tutor_2 bigint(20) unsigned DEFAULT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  plan_category varchar(20) NOT NULL,
  sessions_count int(11) NOT NULL,
  session_minutes int(11) NOT NULL,
  validity_days int(11) DEFAULT NULL,
  rate_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  gross_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  discount_type varchar(10) NOT NULL DEFAULT 'none',
  discount_value bigint(20) unsigned NOT NULL DEFAULT 0,
  discount_source varchar(10) NOT NULL DEFAULT 'none',
  discount_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  total_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  deposit_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  balance_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  snapshot_hash char(64) DEFAULT NULL,
  student_name varchar(190) NOT NULL,
  is_minor tinyint(1) NOT NULL DEFAULT 0,
  guardian_name varchar(190) DEFAULT NULL,
  contact_mobile varchar(20) NOT NULL,
  contact_role varchar(10) NOT NULL DEFAULT 'student',
  contact_email varchar(190) DEFAULT NULL,
  student_key char(64) DEFAULT NULL,
  demo_override_by bigint(20) unsigned DEFAULT NULL,
  demo_override_reason varchar(255) DEFAULT NULL,
  pref_days longtext,
  pref_dates longtext,
  pref_slots longtext,
  consent_at datetime DEFAULT NULL,
  consent_version varchar(40) DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  payment_expires_at datetime DEFAULT NULL,
  valid_from date DEFAULT NULL,
  valid_until datetime DEFAULT NULL,
  validity_extended_days int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY public_ref (public_ref),
  UNIQUE KEY request_token (request_token),
  KEY booking_status (status),
  KEY tutor_status (tutor_post_id,status),
  KEY student_subject (student_key,subject_id),
  KEY valid_until (valid_until),
  KEY created_at (created_at)
) $c;";

		$sql[] = "CREATE TABLE {$p}booking_orders (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  wc_order_id bigint(20) unsigned NOT NULL,
  purpose varchar(10) NOT NULL,
  attempt_no int(11) NOT NULL DEFAULT 1,
  amount_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  superseded_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY wc_order (wc_order_id),
  KEY booking_purpose (booking_id,purpose)
) $c;";

		$sql[] = "CREATE TABLE {$p}booking_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  event varchar(60) NOT NULL,
  from_status varchar(40) DEFAULT NULL,
  to_status varchar(40) DEFAULT NULL,
  actor_type varchar(10) NOT NULL DEFAULT 'system',
  actor_user_id bigint(20) unsigned DEFAULT NULL,
  message varchar(255) DEFAULT NULL,
  data longtext,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY booking_time (booking_id,created_at)
) $c;";

		$sql[] = "CREATE TABLE {$p}alt_offers (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  offered_tutor_post_id bigint(20) unsigned DEFAULT NULL,
  schedule_note varchar(255) DEFAULT NULL,
  offered_by bigint(20) unsigned DEFAULT NULL,
  response varchar(10) NOT NULL DEFAULT 'pending',
  responded_at datetime DEFAULT NULL,
  response_channel varchar(40) DEFAULT NULL,
  recorded_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY offer_booking (booking_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}sessions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  tutor_post_id bigint(20) unsigned NOT NULL,
  session_no int(11) NOT NULL,
  status varchar(30) NOT NULL DEFAULT 'unscheduled',
  cancel_reason varchar(10) DEFAULT NULL,
  scheduled_date date DEFAULT NULL,
  start_time time DEFAULT NULL,
  duration_min int(11) DEFAULT NULL,
  mode varchar(10) DEFAULT NULL,
  meeting_link varchar(500) DEFAULT NULL,
  location_text varchar(255) DEFAULT NULL,
  student_confirmed_at datetime DEFAULT NULL,
  tutor_confirmed_at datetime DEFAULT NULL,
  attendance varchar(20) DEFAULT NULL,
  tutor_notes text,
  admin_notes text,
  completed_by bigint(20) unsigned DEFAULT NULL,
  completed_at datetime DEFAULT NULL,
  revenue_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  share_bp int(11) DEFAULT NULL,
  tutor_share_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  studyman_share_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  payout_state varchar(10) NOT NULL DEFAULT 'none',
  payout_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY booking_session (booking_id,session_no),
  KEY tutor_status (tutor_post_id,status),
  KEY payout_state (payout_state),
  KEY payout_id (payout_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}validity_extensions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  days int(11) NOT NULL,
  cause varchar(20) NOT NULL,
  reason varchar(255) NOT NULL,
  granted_by bigint(20) unsigned DEFAULT NULL,
  previous_valid_until datetime DEFAULT NULL,
  new_valid_until datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY extension_booking (booking_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}feedback (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  booking_id bigint(20) unsigned NOT NULL,
  respondent varchar(10) NOT NULL DEFAULT 'student',
  class_rating varchar(10) DEFAULT NULL,
  punctual varchar(5) DEFAULT NULL,
  clear varchar(5) DEFAULT NULL,
  satisfied varchar(5) DEFAULT NULL,
  issues text,
  continue_choice varchar(20) DEFAULT NULL,
  follow_up_status varchar(10) NOT NULL DEFAULT 'none',
  follow_up_note text,
  recorded_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY feedback_session (session_id),
  KEY feedback_followup (follow_up_status)
) $c;";

		$sql[] = "CREATE TABLE {$p}payouts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tutor_post_id bigint(20) unsigned NOT NULL,
  period_start date NOT NULL,
  period_end date NOT NULL,
  total_paise bigint(20) NOT NULL DEFAULT 0,
  adjustment_paise bigint(20) NOT NULL DEFAULT 0,
  adjustment_note varchar(255) DEFAULT NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  paid_on date DEFAULT NULL,
  txn_ref varchar(120) DEFAULT NULL,
  admin_note text,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY payout_tutor_status (tutor_post_id,status)
) $c;";

		$sql[] = "CREATE TABLE {$p}refunds (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  wc_order_id bigint(20) unsigned DEFAULT NULL,
  wc_refund_id bigint(20) unsigned DEFAULT NULL,
  refund_type varchar(20) NOT NULL DEFAULT 'other',
  amount_paise bigint(20) unsigned NOT NULL DEFAULT 0,
  calc_json longtext,
  reason varchar(255) DEFAULT NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  approved_by bigint(20) unsigned DEFAULT NULL,
  recorded_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY refund_booking (booking_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}tutor_requests (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subject_id bigint(20) unsigned NOT NULL,
  class_id bigint(20) unsigned NOT NULL,
  board_id bigint(20) unsigned NOT NULL,
  board_other_text varchar(190) DEFAULT NULL,
  mode varchar(10) NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'new',
  requester_name varchar(190) DEFAULT NULL,
  requester_contact varchar(190) DEFAULT NULL,
  contact_consent_at datetime DEFAULT NULL,
  admin_note text,
  handled_by bigint(20) unsigned DEFAULT NULL,
  follow_up_on date DEFAULT NULL,
  fulfilled_tutor_post_id bigint(20) unsigned DEFAULT NULL,
  closed_reason varchar(255) DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY request_status (status,created_at),
  KEY request_demand (subject_id,class_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}audit_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(60) NOT NULL,
  object_type varchar(40) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  data longtext,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY audit_object (object_type,object_id),
  KEY audit_time (created_at)
) $c;";

		$db_errors = array();
		foreach ( $sql as $statement ) {
			$wpdb->last_error = '';
			dbDelta( $statement );
			if ( '' !== $wpdb->last_error ) {
				$db_errors[] = $wpdb->last_error;
			}
		}

		$verification = self::verify_schema();
		if ( ! $verification['ok'] ) {
			$details = array_merge( $db_errors, $verification['errors'] );
			return new WP_Error(
				'smtm_schema_incomplete',
				'Database schema verification failed: ' . implode( '; ', array_slice( array_unique( $details ), 0, 5 ) )
			);
		}

		update_option( 'smtm_db_version', SMTM_DB_VERSION, false );
		return true;
	}

	/**
	 * Expected columns and indexes for all 17 plugin tables (including permanent audit_log).
	 * Column tuple: array( normalized_type, nullable, default, auto_increment ).
	 *
	 * @return array
	 */
	public static function expected_schema() {
		return array(
			'catalog_items'        => array(
				'columns' => array(
					'id'         => array( 'bigint unsigned', false, null, true ),
					'type'       => array( 'varchar(20)', false, null, false ),
					'slug'       => array( 'varchar(100)', false, null, false ),
					'label'      => array( 'varchar(190)', false, null, false ),
					'sort_order' => array( 'int', false, '0', false ),
					'is_active'  => array( 'tinyint', false, '1', false ),
					'meta'       => array( 'longtext', true, null, false ),
					'created_at' => array( 'datetime', false, null, false ),
					'updated_at' => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'     => array( 'cols' => array( 'id' ), 'unique' => true ),
					'type_slug'   => array( 'cols' => array( 'type', 'slug' ), 'unique' => true ),
					'type_active' => array( 'cols' => array( 'type', 'is_active', 'sort_order' ), 'unique' => false ),
				),
			),
			'catalog_links'        => array(
				'columns' => array(
					'id'         => array( 'bigint unsigned', false, null, true ),
					'link_type'  => array( 'varchar(20)', false, null, false ),
					'from_id'    => array( 'bigint unsigned', false, null, false ),
					'to_id'      => array( 'bigint unsigned', false, null, false ),
					'created_at' => array( 'datetime', false, null, false ),
					'updated_at' => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'     => array( 'cols' => array( 'id' ), 'unique' => true ),
					'link_unique' => array( 'cols' => array( 'link_type', 'from_id', 'to_id' ), 'unique' => true ),
					'link_to'     => array( 'cols' => array( 'link_type', 'to_id' ), 'unique' => false ),
				),
			),
			'tutor_scopes'         => array(
				'columns' => array(
					'id'            => array( 'bigint unsigned', false, null, true ),
					'tutor_post_id' => array( 'bigint unsigned', false, null, false ),
					'subject_id'    => array( 'bigint unsigned', false, null, false ),
					'class_id'      => array( 'bigint unsigned', false, null, false ),
					'board_id'      => array( 'bigint unsigned', false, null, false ),
					'mode'          => array( 'varchar(10)', false, null, false ),
					'is_active'     => array( 'tinyint', false, '1', false ),
					'created_at'    => array( 'datetime', false, null, false ),
					'updated_at'    => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'      => array( 'cols' => array( 'id' ), 'unique' => true ),
					'scope_unique' => array( 'cols' => array( 'tutor_post_id', 'subject_id', 'class_id', 'board_id', 'mode' ), 'unique' => true ),
					'scope_match'  => array( 'cols' => array( 'subject_id', 'class_id', 'board_id', 'mode' ), 'unique' => false ),
					'scope_tutor'  => array( 'cols' => array( 'tutor_post_id' ), 'unique' => false ),
				),
			),
			'tutor_pricing'        => array(
				'columns' => array(
					'id'              => array( 'bigint unsigned', false, null, true ),
					'tutor_post_id'   => array( 'bigint unsigned', false, null, false ),
					'base_rate_paise' => array( 'bigint unsigned', false, '0', false ),
					'demo_mode'       => array( 'varchar(10)', false, 'free', false ),
					'demo_fee_paise'  => array( 'bigint unsigned', false, '0', false ),
					'demo_minutes'    => array( 'int', true, null, false ),
					'demo_limit'      => array( 'int', true, null, false ),
					'session_minutes' => array( 'int', true, null, false ),
					'payout_share_bp' => array( 'int', true, null, false ),
					'created_at'      => array( 'datetime', false, null, false ),
					'updated_at'      => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'      => array( 'cols' => array( 'id' ), 'unique' => true ),
					'tutor_unique' => array( 'cols' => array( 'tutor_post_id' ), 'unique' => true ),
				),
			),
			'plans'                => array(
				'columns' => array(
					'id'                     => array( 'bigint unsigned', false, null, true ),
					'category'               => array( 'varchar(20)', false, null, false ),
					'label'                  => array( 'varchar(190)', false, null, false ),
					'sessions_count'         => array( 'int', false, null, false ),
					'validity_days'          => array( 'int', true, null, false ),
					'default_discount_type'  => array( 'varchar(10)', false, 'none', false ),
					'default_discount_value' => array( 'bigint unsigned', false, '0', false ),
					'is_active'              => array( 'tinyint', false, '1', false ),
					'sort_order'             => array( 'int', false, '0', false ),
					'created_at'             => array( 'datetime', false, null, false ),
					'updated_at'             => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'     => array( 'cols' => array( 'id' ), 'unique' => true ),
					'plan_unique' => array( 'cols' => array( 'category', 'sessions_count' ), 'unique' => true ),
					'plan_active' => array( 'cols' => array( 'is_active', 'sort_order' ), 'unique' => false ),
				),
			),
			'tutor_plan_discounts' => array(
				'columns' => array(
					'id'             => array( 'bigint unsigned', false, null, true ),
					'tutor_post_id'  => array( 'bigint unsigned', false, null, false ),
					'plan_id'        => array( 'bigint unsigned', false, null, false ),
					'discount_type'  => array( 'varchar(10)', false, 'none', false ),
					'discount_value' => array( 'bigint unsigned', false, '0', false ),
					'created_at'     => array( 'datetime', false, null, false ),
					'updated_at'     => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'    => array( 'cols' => array( 'id' ), 'unique' => true ),
					'tutor_plan' => array( 'cols' => array( 'tutor_post_id', 'plan_id' ), 'unique' => true ),
				),
			),
			'bookings'             => array(
				'columns' => array(
					'id'                     => array( 'bigint unsigned', false, null, true ),
					'public_ref'             => array( 'varchar(32)', false, null, false ),
					'request_token'          => array( 'varchar(64)', false, null, false ),
					'status'                 => array( 'varchar(40)', false, 'draft', false ),
					'status_before_hold'     => array( 'varchar(40)', true, null, false ),
					'subject_id'             => array( 'bigint unsigned', false, null, false ),
					'class_id'               => array( 'bigint unsigned', false, null, false ),
					'board_id'               => array( 'bigint unsigned', false, null, false ),
					'board_other_text'       => array( 'varchar(190)', true, null, false ),
					'mode'                   => array( 'varchar(10)', false, null, false ),
					'tutor_selection'        => array( 'varchar(10)', false, 'specific', false ),
					'tutor_post_id'          => array( 'bigint unsigned', true, null, false ),
					'pref_tutor_1'           => array( 'bigint unsigned', true, null, false ),
					'pref_tutor_2'           => array( 'bigint unsigned', true, null, false ),
					'plan_id'                => array( 'bigint unsigned', false, null, false ),
					'plan_category'          => array( 'varchar(20)', false, null, false ),
					'sessions_count'         => array( 'int', false, null, false ),
					'session_minutes'        => array( 'int', false, null, false ),
					'validity_days'          => array( 'int', true, null, false ),
					'rate_paise'             => array( 'bigint unsigned', false, '0', false ),
					'gross_paise'            => array( 'bigint unsigned', false, '0', false ),
					'discount_type'          => array( 'varchar(10)', false, 'none', false ),
					'discount_value'         => array( 'bigint unsigned', false, '0', false ),
					'discount_source'        => array( 'varchar(10)', false, 'none', false ),
					'discount_paise'         => array( 'bigint unsigned', false, '0', false ),
					'total_paise'            => array( 'bigint unsigned', false, '0', false ),
					'deposit_paise'          => array( 'bigint unsigned', false, '0', false ),
					'balance_paise'          => array( 'bigint unsigned', false, '0', false ),
					'snapshot_hash'          => array( 'char(64)', true, null, false ),
					'student_name'           => array( 'varchar(190)', false, null, false ),
					'is_minor'               => array( 'tinyint', false, '0', false ),
					'guardian_name'          => array( 'varchar(190)', true, null, false ),
					'contact_mobile'         => array( 'varchar(20)', false, null, false ),
					'contact_role'           => array( 'varchar(10)', false, 'student', false ),
					'contact_email'          => array( 'varchar(190)', true, null, false ),
					'student_key'            => array( 'char(64)', true, null, false ),
					'demo_override_by'       => array( 'bigint unsigned', true, null, false ),
					'demo_override_reason'   => array( 'varchar(255)', true, null, false ),
					'pref_days'              => array( 'longtext', true, null, false ),
					'pref_dates'             => array( 'longtext', true, null, false ),
					'pref_slots'             => array( 'longtext', true, null, false ),
					'consent_at'             => array( 'datetime', true, null, false ),
					'consent_version'        => array( 'varchar(40)', true, null, false ),
					'user_id'                => array( 'bigint unsigned', true, null, false ),
					'payment_expires_at'     => array( 'datetime', true, null, false ),
					'valid_from'             => array( 'date', true, null, false ),
					'valid_until'            => array( 'datetime', true, null, false ),
					'validity_extended_days' => array( 'int', false, '0', false ),
					'created_at'             => array( 'datetime', false, null, false ),
					'updated_at'             => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'         => array( 'cols' => array( 'id' ), 'unique' => true ),
					'public_ref'      => array( 'cols' => array( 'public_ref' ), 'unique' => true ),
					'request_token'   => array( 'cols' => array( 'request_token' ), 'unique' => true ),
					'booking_status'  => array( 'cols' => array( 'status' ), 'unique' => false ),
					'tutor_status'    => array( 'cols' => array( 'tutor_post_id', 'status' ), 'unique' => false ),
					'student_subject' => array( 'cols' => array( 'student_key', 'subject_id' ), 'unique' => false ),
					'valid_until'     => array( 'cols' => array( 'valid_until' ), 'unique' => false ),
					'created_at'      => array( 'cols' => array( 'created_at' ), 'unique' => false ),
				),
			),
			'booking_orders'       => array(
				'columns' => array(
					'id'            => array( 'bigint unsigned', false, null, true ),
					'booking_id'    => array( 'bigint unsigned', false, null, false ),
					'wc_order_id'   => array( 'bigint unsigned', false, null, false ),
					'purpose'       => array( 'varchar(10)', false, null, false ),
					'attempt_no'    => array( 'int', false, '1', false ),
					'amount_paise'  => array( 'bigint unsigned', false, '0', false ),
					'superseded_at' => array( 'datetime', true, null, false ),
					'created_at'    => array( 'datetime', false, null, false ),
					'updated_at'    => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'         => array( 'cols' => array( 'id' ), 'unique' => true ),
					'wc_order'        => array( 'cols' => array( 'wc_order_id' ), 'unique' => true ),
					'booking_purpose' => array( 'cols' => array( 'booking_id', 'purpose' ), 'unique' => false ),
				),
			),
			'booking_log'          => array(
				'columns' => array(
					'id'            => array( 'bigint unsigned', false, null, true ),
					'booking_id'    => array( 'bigint unsigned', false, null, false ),
					'event'         => array( 'varchar(60)', false, null, false ),
					'from_status'   => array( 'varchar(40)', true, null, false ),
					'to_status'     => array( 'varchar(40)', true, null, false ),
					'actor_type'    => array( 'varchar(10)', false, 'system', false ),
					'actor_user_id' => array( 'bigint unsigned', true, null, false ),
					'message'       => array( 'varchar(255)', true, null, false ),
					'data'          => array( 'longtext', true, null, false ),
					'created_at'    => array( 'datetime', false, null, false ),
					'updated_at'    => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'      => array( 'cols' => array( 'id' ), 'unique' => true ),
					'booking_time' => array( 'cols' => array( 'booking_id', 'created_at' ), 'unique' => false ),
				),
			),
			'alt_offers'           => array(
				'columns' => array(
					'id'                    => array( 'bigint unsigned', false, null, true ),
					'booking_id'            => array( 'bigint unsigned', false, null, false ),
					'offered_tutor_post_id' => array( 'bigint unsigned', true, null, false ),
					'schedule_note'         => array( 'varchar(255)', true, null, false ),
					'offered_by'            => array( 'bigint unsigned', true, null, false ),
					'response'              => array( 'varchar(10)', false, 'pending', false ),
					'responded_at'          => array( 'datetime', true, null, false ),
					'response_channel'      => array( 'varchar(40)', true, null, false ),
					'recorded_by'           => array( 'bigint unsigned', true, null, false ),
					'created_at'            => array( 'datetime', false, null, false ),
					'updated_at'            => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'       => array( 'cols' => array( 'id' ), 'unique' => true ),
					'offer_booking' => array( 'cols' => array( 'booking_id' ), 'unique' => false ),
				),
			),
			'sessions'             => array(
				'columns' => array(
					'id'                   => array( 'bigint unsigned', false, null, true ),
					'booking_id'           => array( 'bigint unsigned', false, null, false ),
					'tutor_post_id'        => array( 'bigint unsigned', false, null, false ),
					'session_no'           => array( 'int', false, null, false ),
					'status'               => array( 'varchar(30)', false, 'unscheduled', false ),
					'cancel_reason'        => array( 'varchar(10)', true, null, false ),
					'scheduled_date'       => array( 'date', true, null, false ),
					'start_time'           => array( 'time', true, null, false ),
					'duration_min'         => array( 'int', true, null, false ),
					'mode'                 => array( 'varchar(10)', true, null, false ),
					'meeting_link'         => array( 'varchar(500)', true, null, false ),
					'location_text'        => array( 'varchar(255)', true, null, false ),
					'student_confirmed_at' => array( 'datetime', true, null, false ),
					'tutor_confirmed_at'   => array( 'datetime', true, null, false ),
					'attendance'           => array( 'varchar(20)', true, null, false ),
					'tutor_notes'          => array( 'text', true, null, false ),
					'admin_notes'          => array( 'text', true, null, false ),
					'completed_by'         => array( 'bigint unsigned', true, null, false ),
					'completed_at'         => array( 'datetime', true, null, false ),
					'revenue_paise'        => array( 'bigint unsigned', false, '0', false ),
					'share_bp'             => array( 'int', true, null, false ),
					'tutor_share_paise'    => array( 'bigint unsigned', false, '0', false ),
					'studyman_share_paise' => array( 'bigint unsigned', false, '0', false ),
					'payout_state'         => array( 'varchar(10)', false, 'none', false ),
					'payout_id'            => array( 'bigint unsigned', true, null, false ),
					'created_at'           => array( 'datetime', false, null, false ),
					'updated_at'           => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'         => array( 'cols' => array( 'id' ), 'unique' => true ),
					'booking_session' => array( 'cols' => array( 'booking_id', 'session_no' ), 'unique' => true ),
					'tutor_status'    => array( 'cols' => array( 'tutor_post_id', 'status' ), 'unique' => false ),
					'payout_state'    => array( 'cols' => array( 'payout_state' ), 'unique' => false ),
					'payout_id'       => array( 'cols' => array( 'payout_id' ), 'unique' => false ),
				),
			),
			'validity_extensions'  => array(
				'columns' => array(
					'id'                   => array( 'bigint unsigned', false, null, true ),
					'booking_id'           => array( 'bigint unsigned', false, null, false ),
					'days'                 => array( 'int', false, null, false ),
					'cause'                => array( 'varchar(20)', false, null, false ),
					'reason'               => array( 'varchar(255)', false, null, false ),
					'granted_by'           => array( 'bigint unsigned', true, null, false ),
					'previous_valid_until' => array( 'datetime', true, null, false ),
					'new_valid_until'      => array( 'datetime', true, null, false ),
					'created_at'           => array( 'datetime', false, null, false ),
					'updated_at'           => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'           => array( 'cols' => array( 'id' ), 'unique' => true ),
					'extension_booking' => array( 'cols' => array( 'booking_id' ), 'unique' => false ),
				),
			),
			'feedback'             => array(
				'columns' => array(
					'id'               => array( 'bigint unsigned', false, null, true ),
					'session_id'       => array( 'bigint unsigned', false, null, false ),
					'booking_id'       => array( 'bigint unsigned', false, null, false ),
					'respondent'       => array( 'varchar(10)', false, 'student', false ),
					'class_rating'     => array( 'varchar(10)', true, null, false ),
					'punctual'         => array( 'varchar(5)', true, null, false ),
					'clear'            => array( 'varchar(5)', true, null, false ),
					'satisfied'        => array( 'varchar(5)', true, null, false ),
					'issues'           => array( 'text', true, null, false ),
					'continue_choice'  => array( 'varchar(20)', true, null, false ),
					'follow_up_status' => array( 'varchar(10)', false, 'none', false ),
					'follow_up_note'   => array( 'text', true, null, false ),
					'recorded_by'      => array( 'bigint unsigned', true, null, false ),
					'created_at'       => array( 'datetime', false, null, false ),
					'updated_at'       => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'           => array( 'cols' => array( 'id' ), 'unique' => true ),
					'feedback_session'  => array( 'cols' => array( 'session_id' ), 'unique' => false ),
					'feedback_followup' => array( 'cols' => array( 'follow_up_status' ), 'unique' => false ),
				),
			),
			'payouts'              => array(
				'columns' => array(
					'id'               => array( 'bigint unsigned', false, null, true ),
					'tutor_post_id'    => array( 'bigint unsigned', false, null, false ),
					'period_start'     => array( 'date', false, null, false ),
					'period_end'       => array( 'date', false, null, false ),
					'total_paise'      => array( 'bigint', false, '0', false ),
					'adjustment_paise' => array( 'bigint', false, '0', false ),
					'adjustment_note'  => array( 'varchar(255)', true, null, false ),
					'status'           => array( 'varchar(10)', false, 'pending', false ),
					'paid_on'          => array( 'date', true, null, false ),
					'txn_ref'          => array( 'varchar(120)', true, null, false ),
					'admin_note'       => array( 'text', true, null, false ),
					'created_at'       => array( 'datetime', false, null, false ),
					'updated_at'       => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'             => array( 'cols' => array( 'id' ), 'unique' => true ),
					'payout_tutor_status' => array( 'cols' => array( 'tutor_post_id', 'status' ), 'unique' => false ),
				),
			),
			'refunds'              => array(
				'columns' => array(
					'id'           => array( 'bigint unsigned', false, null, true ),
					'booking_id'   => array( 'bigint unsigned', false, null, false ),
					'wc_order_id'  => array( 'bigint unsigned', true, null, false ),
					'wc_refund_id' => array( 'bigint unsigned', true, null, false ),
					'refund_type'  => array( 'varchar(20)', false, 'other', false ),
					'amount_paise' => array( 'bigint unsigned', false, '0', false ),
					'calc_json'    => array( 'longtext', true, null, false ),
					'reason'       => array( 'varchar(255)', true, null, false ),
					'status'       => array( 'varchar(10)', false, 'pending', false ),
					'approved_by'  => array( 'bigint unsigned', true, null, false ),
					'recorded_by'  => array( 'bigint unsigned', true, null, false ),
					'created_at'   => array( 'datetime', false, null, false ),
					'updated_at'   => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'        => array( 'cols' => array( 'id' ), 'unique' => true ),
					'refund_booking' => array( 'cols' => array( 'booking_id' ), 'unique' => false ),
				),
			),
			'tutor_requests'       => array(
				'columns' => array(
					'id'                      => array( 'bigint unsigned', false, null, true ),
					'subject_id'              => array( 'bigint unsigned', false, null, false ),
					'class_id'                => array( 'bigint unsigned', false, null, false ),
					'board_id'                => array( 'bigint unsigned', false, null, false ),
					'board_other_text'        => array( 'varchar(190)', true, null, false ),
					'mode'                    => array( 'varchar(10)', false, null, false ),
					'status'                  => array( 'varchar(10)', false, 'new', false ),
					'requester_name'          => array( 'varchar(190)', true, null, false ),
					'requester_contact'       => array( 'varchar(190)', true, null, false ),
					'contact_consent_at'      => array( 'datetime', true, null, false ),
					'admin_note'              => array( 'text', true, null, false ),
					'handled_by'              => array( 'bigint unsigned', true, null, false ),
					'follow_up_on'            => array( 'date', true, null, false ),
					'fulfilled_tutor_post_id' => array( 'bigint unsigned', true, null, false ),
					'closed_reason'           => array( 'varchar(255)', true, null, false ),
					'created_at'              => array( 'datetime', false, null, false ),
					'updated_at'              => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'        => array( 'cols' => array( 'id' ), 'unique' => true ),
					'request_status' => array( 'cols' => array( 'status', 'created_at' ), 'unique' => false ),
					'request_demand' => array( 'cols' => array( 'subject_id', 'class_id' ), 'unique' => false ),
				),
			),
			'audit_log'            => array(
				'columns' => array(
					'id'            => array( 'bigint unsigned', false, null, true ),
					'actor_user_id' => array( 'bigint unsigned', false, '0', false ),
					'action'        => array( 'varchar(60)', false, null, false ),
					'object_type'   => array( 'varchar(40)', false, null, false ),
					'object_id'     => array( 'bigint unsigned', false, '0', false ),
					'data'          => array( 'longtext', true, null, false ),
					'created_at'    => array( 'datetime', false, null, false ),
				),
				'indexes' => array(
					'PRIMARY'      => array( 'cols' => array( 'id' ), 'unique' => true ),
					'audit_object' => array( 'cols' => array( 'object_type', 'object_id' ), 'unique' => false ),
					'audit_time'   => array( 'cols' => array( 'created_at' ), 'unique' => false ),
				),
			),
		);
	}

	/**
	 * Normalise a MySQL/MariaDB column type for cross-version comparison (strips integer display widths).
	 *
	 * @param string $type Raw column Type from SHOW COLUMNS.
	 * @return string
	 */
	private static function normalize_column_type( $type ) {
		$norm = strtolower( preg_replace( '/\s+/', ' ', trim( (string) $type ) ) );
		return preg_replace( '/\b(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $norm );
	}

	/**
	 * Normalise a MySQL/MariaDB column default value from SHOW COLUMNS.
	 *
	 * @param mixed $val Raw Default field from SHOW COLUMNS.
	 * @return string|null
	 */
	private static function normalize_column_default( $val ) {
		if ( null === $val ) {
			return null;
		}
		$str = (string) $val;
		if ( 'NULL' === strtoupper( $str ) ) {
			return null;
		}
		if ( strlen( $str ) >= 2 && "'" === $str[0] && "'" === substr( $str, -1 ) ) {
			$str = substr( $str, 1, -1 );
		}
		return $str;
	}

	/**
	 * Verify all 17 plugin tables, their columns (type, nullability, default, auto_increment),
	 * and their indexes (column order and bidirectional uniqueness).
	 *
	 * @return array { ok:bool, errors:string[] }
	 */
	public static function verify_schema() {
		global $wpdb;
		if ( ! $wpdb ) {
			return array( 'ok' => false, 'errors' => array( 'Database connection is unavailable.' ) );
		}
		$errors = array();
		foreach ( self::expected_schema() as $name => $spec ) {
			$table = self::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				$errors[] = "Missing table {$name}";
				continue;
			}

			$wpdb->last_error = '';
			$col_rows         = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( '' !== $wpdb->last_error || ! is_array( $col_rows ) ) {
				$errors[] = "Could not inspect columns for {$name}";
				continue;
			}
			$actual_cols = array();
			foreach ( $col_rows as $cr ) {
				if ( isset( $cr['Field'] ) ) {
					$actual_cols[ strtolower( (string) $cr['Field'] ) ] = $cr;
				}
			}
			foreach ( $spec['columns'] as $col => $col_spec ) {
				$ck = strtolower( $col );
				if ( ! isset( $actual_cols[ $ck ] ) ) {
					$errors[] = "Missing column {$name}.{$col}";
					continue;
				}
				$actual          = $actual_cols[ $ck ];
				$actual_type     = self::normalize_column_type( isset( $actual['Type'] ) ? $actual['Type'] : '' );
				$expected_type   = self::normalize_column_type( $col_spec[0] );
				$actual_null     = ( isset( $actual['Null'] ) && 'YES' === strtoupper( (string) $actual['Null'] ) );
				$expected_null   = (bool) $col_spec[1];
				$actual_def      = self::normalize_column_default( array_key_exists( 'Default', $actual ) ? $actual['Default'] : null );
				$expected_def    = $col_spec[2];
				$actual_ai       = ( isset( $actual['Extra'] ) && false !== stripos( (string) $actual['Extra'], 'auto_increment' ) );
				$expected_ai     = ! empty( $col_spec[3] );

				if ( $actual_type !== $expected_type ) {
					$errors[] = "Type mismatch on {$name}.{$col} ({$actual_type} != {$expected_type})";
				}
				if ( $actual_null !== $expected_null ) {
					$errors[] = "Nullability mismatch on {$name}.{$col}";
				}
				if ( $actual_def !== $expected_def ) {
					$errors[] = "Default mismatch on {$name}.{$col}";
				}
				if ( $actual_ai !== $expected_ai ) {
					$errors[] = "Auto-increment mismatch on {$name}.{$col}";
				}
			}

			$wpdb->last_error = '';
			$idx_rows         = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( '' !== $wpdb->last_error || ! is_array( $idx_rows ) ) {
				$errors[] = "Could not inspect indexes for {$name}";
				continue;
			}
			$actual_idx = array();
			foreach ( $idx_rows as $ir ) {
				if ( ! isset( $ir['Key_name'], $ir['Column_name'], $ir['Seq_in_index'] ) ) {
					continue;
				}
				$k = strtolower( (string) $ir['Key_name'] );
				if ( ! isset( $actual_idx[ $k ] ) ) {
					$actual_idx[ $k ] = array(
						'unique' => ( isset( $ir['Non_unique'] ) && 0 === (int) $ir['Non_unique'] ),
						'cols'   => array(),
					);
				}
				$actual_idx[ $k ]['cols'][ (int) $ir['Seq_in_index'] ] = strtolower( (string) $ir['Column_name'] );
			}
			foreach ( $spec['indexes'] as $idx_name => $idx_spec ) {
				$idx_key = strtolower( $idx_name );
				if ( ! isset( $actual_idx[ $idx_key ] ) ) {
					$errors[] = "Missing index {$name}.{$idx_name}";
					continue;
				}
				ksort( $actual_idx[ $idx_key ]['cols'], SORT_NUMERIC );
				$actual_cols_list = array_values( $actual_idx[ $idx_key ]['cols'] );
				$expected_cols    = array_map( 'strtolower', $idx_spec['cols'] );
				$actual_unique    = (bool) $actual_idx[ $idx_key ]['unique'];
				$expected_unique  = (bool) $idx_spec['unique'];
				if ( $actual_cols_list !== $expected_cols || $actual_unique !== $expected_unique ) {
					$errors[] = "Mismatched index {$name}.{$idx_name}";
				}
			}
		}
		return array(
			'ok'     => empty( $errors ),
			'errors' => $errors,
		);
	}

	/**
	 * Check whether a table's storage engine supports ACID transactions (InnoDB).
	 *
	 * @param string $table Full prefixed table name.
	 * @return bool
	 */
	public static function supports_transactions( $table ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return false;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		return is_array( $row )
			&& isset( $row['Name'], $row['Engine'] )
			&& $table === $row['Name']
			&& 'innodb' === strtolower( (string) $row['Engine'] );
	}

	/**
	 * Count rows matching a simple $where clause for rollback verification.
	 *
	 * @param string $table         Prefixed table name.
	 * @param array  $where         Column => value map.
	 * @param array  $where_formats Ordered %d / %s formats.
	 * @return int|null Count on success, null on error.
	 */
	private static function count_scoped_rows( $table, $where, $where_formats ) {
		global $wpdb;
		if ( ! $wpdb || empty( $where ) ) {
			return null;
		}
		$clauses = array();
		$values  = array();
		$i       = 0;
		foreach ( $where as $col => $val ) {
			$fmt       = isset( $where_formats[ $i ] ) ? $where_formats[ $i ] : '%s';
			$col_clean = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $col );
			$clauses[] = "`{$col_clean}` = {$fmt}";
			$values[]  = $val;
			$i++;
		}
		$sql = "SELECT COUNT(*) FROM `{$table}` WHERE " . implode( ' AND ', $clauses );
		$wpdb->last_error = '';
		$count = $wpdb->get_var( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( '' !== $wpdb->last_error || null === $count ) {
			return null;
		}
		return (int) $count;
	}

	/**
	 * Attempt a rollback after a pre-commit failure and verify whether row counts match pre-transaction state.
	 *
	 * @param string   $table         Prefixed table name.
	 * @param array    $where         Scope filter.
	 * @param array    $where_formats Scope formats.
	 * @param int|null $pre_count     Row count recorded before START TRANSACTION.
	 * @param string   $code          Error code to return on clean rollback.
	 * @param string   $reason        Failure reason description.
	 * @return WP_Error
	 */
	private static function rollback_with_verification( $table, $where, $where_formats, $pre_count, $code, $reason ) {
		global $wpdb;
		$wpdb->last_error = '';
		$rb               = $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( false === $rb || '' !== $wpdb->last_error ) {
			return new WP_Error( 'smtm_tx_rollback_failed', $reason . ' Transaction rollback failed; database state must be verified.' );
		}
		$post_count = self::count_scoped_rows( $table, $where, $where_formats );
		if ( null !== $pre_count && null !== $post_count && $post_count === $pre_count ) {
			return new WP_Error( $code, $reason . ' Transaction rolled back and existing records were verified unchanged.' );
		}
		return new WP_Error( 'smtm_tx_unverified', $reason . ' Transaction rollback executed, but preservation of existing records could not be verified.' );
	}

	/**
	 * Safely replace a scoped set of rows inside a verified InnoDB transaction.
	 * Refuses to modify existing records if the table is not InnoDB, row baseline cannot be read,
	 * or START TRANSACTION fails. Protects insert callbacks against PHP Throwable exceptions
	 * and treats failed COMMIT outcomes as uncertain.
	 *
	 * @param string   $table         Full prefixed table name.
	 * @param array    $where         Where clause for $wpdb->delete().
	 * @param array    $where_formats Formats for $wpdb->delete().
	 * @param callable $insert_fn     Callback performing inserts; must return true on success.
	 * @return true|WP_Error
	 */
	public static function replace_scoped_rows( $table, $where, $where_formats, $insert_fn ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return new WP_Error( 'smtm_db_unavailable', 'Database connection is unavailable. Existing records were not modified.' );
		}
		if ( ! self::supports_transactions( $table ) ) {
			return new WP_Error( 'smtm_tx_unsupported', 'Database table does not support InnoDB transactions. Existing records were not modified.' );
		}
		$pre_count = self::count_scoped_rows( $table, $where, $where_formats );
		if ( null === $pre_count ) {
			return new WP_Error( 'smtm_tx_preflight_failed', 'Could not read existing records before transaction. Existing records were not modified.' );
		}
		$wpdb->last_error = '';
		if ( false === $wpdb->query( 'START TRANSACTION' ) || '' !== $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return new WP_Error( 'smtm_tx_start_failed', 'Could not start a database transaction. Existing records were not modified.' );
		}

		$wpdb->last_error = '';
		if ( false === $wpdb->delete( $table, $where, $where_formats ) || '' !== $wpdb->last_error ) {
			return self::rollback_with_verification( $table, $where, $where_formats, $pre_count, 'smtm_tx_delete_failed', 'Could not delete existing records.' );
		}

		try {
			$insert_result = call_user_func( $insert_fn );
		} catch ( \Throwable $e ) {
			return self::rollback_with_verification(
				$table,
				$where,
				$where_formats,
				$pre_count,
				'smtm_tx_exception',
				'An exception occurred while inserting replacement records (' . $e->getMessage() . ').'
			);
		}

		if ( true !== $insert_result ) {
			$reason = is_wp_error( $insert_result ) ? $insert_result->get_error_message() : 'Could not insert replacement records.';
			return self::rollback_with_verification( $table, $where, $where_formats, $pre_count, 'smtm_tx_insert_failed', $reason );
		}

		$wpdb->last_error = '';
		if ( false === $wpdb->query( 'COMMIT' ) || '' !== $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->last_error = '';
			$rb               = $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( false === $rb || '' !== $wpdb->last_error ) {
				return new WP_Error(
					'smtm_tx_commit_rollback_failed',
					'Transaction commit failed and subsequent rollback also failed. Database state is uncertain and must be verified.'
				);
			}
			return new WP_Error(
				'smtm_tx_commit_uncertain',
				'Transaction commit failed; commit outcome is uncertain. Please verify saved records in the database.'
			);
		}
		return true;
	}

	/** True when every table exists. */
	public static function tables_exist() {
		global $wpdb;
		if ( ! $wpdb ) {
			return false;
		}
		foreach ( self::names() as $name ) {
			$table = self::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return false;
			}
		}
		return true;
	}
}
