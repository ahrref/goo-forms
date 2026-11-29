<?php
/**
 * Field type: phone.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phone number.
 */
class Goo_Field_Phone extends Goo_Field {
	public function type(): string {
		return 'phone';
	}
	public function label(): string {
		return __( 'Phone', 'goo-forms' );
	}
	public function sanitize_value( string $raw, array $field ): string {
		// Arabic-Indic digits are accepted and stored as Latin digits.
		$raw = strtr(
			$raw,
			array(
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
			)
		);
		return Goo_Util::cut( sanitize_text_field( $raw ), 30 );
	}
	public function validate( $value, array $field ): string {
		return preg_match( '/^\+?[0-9][0-9 ().\-]{5,24}$/', (string) $value ) ? '' : __( 'Please enter a valid phone number.', 'goo-forms' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		return '<input type="tel" autocomplete="tel" dir="ltr"' . $this->attrs( $field, $id, $name ) . ' value="' . esc_attr( (string) $value ) . '">';
	}
}
