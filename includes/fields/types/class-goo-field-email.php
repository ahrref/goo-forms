<?php
/**
 * Field type: email.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email address.
 */
class Goo_Field_Email extends Goo_Field {
	public function type(): string {
		return 'email';
	}
	public function label(): string {
		return __( 'Email', 'goo-forms' );
	}
	public function sanitize_value( string $raw, array $field ): string {
		return Goo_Util::cut( sanitize_text_field( $raw ), 254 );
	}
	public function validate( $value, array $field ): string {
		return is_email( (string) $value ) ? '' : __( 'Please enter a valid email address.', 'goo-forms' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		return '<input type="email" autocomplete="email" dir="ltr"' . $this->attrs( $field, $id, $name ) . ' value="' . esc_attr( (string) $value ) . '">';
	}
}
