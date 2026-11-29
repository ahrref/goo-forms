<?php
/**
 * Field type: select.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop-down list.
 */
class Goo_Field_Select extends Goo_Field {
	public function type(): string {
		return 'select';
	}
	public function label(): string {
		return __( 'Drop-down', 'goo-forms' );
	}
	public function has_choices(): bool {
		return true;
	}
	public function validate( $value, array $field ): string {
		return $this->is_choice( (string) $value, $field ) ? '' : __( 'Please choose one of the options.', 'goo-forms' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$out  = '<select' . $this->attrs( array_diff_key( $field, array( 'placeholder' => 1 ) ), $id, $name ) . '>';
		$out .= '<option value="">' . esc_html( (string) ( $field['placeholder'] ?? '' ) ) . '</option>';
		foreach ( (array) ( $field['choices'] ?? array() ) as $c ) {
			$out .= '<option value="' . esc_attr( (string) $c['value'] ) . '"' . selected( (string) $value, (string) $c['value'], false ) . '>' . esc_html( (string) $c['text'] ) . '</option>';
		}
		return $out . '</select>';
	}
	public function to_text( $value, array $field ): string {
		return $this->choice_text( (string) $value, $field );
	}
}
