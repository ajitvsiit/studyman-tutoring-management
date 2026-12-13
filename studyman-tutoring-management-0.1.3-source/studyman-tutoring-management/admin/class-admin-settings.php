<?php
/**
 * Admin screen: Settings (WordPress Settings API, single option array).
 *
 * @package StudyMan_Tutoring_Management
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMTM_Admin_Settings {

	const GROUP = 'smtm_settings_group';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_setting(
			self::GROUP,
			SMTM_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SMTM_Settings', 'sanitize' ),
				'default'           => SMTM_Settings::defaults(),
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You do not have permission to view this page.' ) );
		}
		$values = SMTM_Settings::all();
		echo '<div class="wrap smtm-wrap"><h1>Tutoring Settings</h1>';
		settings_errors( SMTM_Settings::OPTION );
		echo '<div class="notice notice-info inline"><p><strong>Tax:</strong> there is no tax setting here. Orders follow the WooCommerce tax settings, and the owner and accountant must confirm that setup before launch. Public policy texts and retention periods also need legal review.</p></div>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		foreach ( SMTM_Settings::sections() as $section ) {
			echo '<h2>' . esc_html( $section['title'] ) . '</h2><table class="form-table"><tbody>';
			foreach ( $section['fields'] as $key => $def ) {
				$name  = SMTM_Settings::OPTION . '[' . $key . ']';
				$id    = 'smtm-set-' . $key;
				$value = $values[ $key ];
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label></th><td>';
				switch ( $def[1] ) {
					case 'bool':
						echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (int) $value, 1, false ) . '>';
						break;
					case 'int':
						$shown = ( 'retention_months' === $key && 0 === (int) $value ) ? '' : (int) $value;
						echo '<input type="number" class="small-text" min="0" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $shown ) . '">';
						break;
					case 'money':
						echo '<input type="text" class="small-text" inputmode="decimal" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( SMTM_Helpers::paise_to_input( $value ) ) . '">';
						break;
					case 'percent':
						echo '<input type="text" class="small-text" inputmode="decimal" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( SMTM_Helpers::percent_from_bp( $value ) ) . '">';
						break;
					case 'select':
						echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
						foreach ( $def[3] as $k => $label ) {
							printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $value, $k, false ), esc_html( $label ) );
						}
						echo '</select>';
						break;
					case 'multicheck':
						foreach ( $def[3] as $k => $label ) {
							printf(
								'<label class="smtm-check"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label> ',
								esc_attr( $name ),
								esc_attr( $k ),
								checked( in_array( $k, (array) $value, true ), true, false ),
								esc_html( $label )
							);
						}
						break;
					case 'html':
					case 'textarea':
						echo '<textarea class="large-text" rows="' . ( 'html' === $def[1] ? '6' : '3' ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
						break;
					default:
						echo '<input type="' . ( 'email' === $def[1] ? 'email' : 'text' ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
				}
				if ( '' !== $def[2] ) {
					echo '<p class="description">' . esc_html( $def[2] ) . '</p>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		submit_button();
		echo '</form></div>';
	}
}
