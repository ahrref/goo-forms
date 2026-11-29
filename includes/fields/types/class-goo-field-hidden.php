<?php
/**
 * Field type: hidden.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hidden value. The visitor can change it, so it is cleaned like any other text.
 */
class Goo_Field_Hidden extends Goo_Field {
	public function type(): string {
		return 'hidden';
	}
	public function label(): string {
		return __( 'Hidden', 'goo-forms' );
	}
	public function supports(): array {
		return array( 'label', 'defaultValue' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		return '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
}
