<?php
/**
 * Field type: radio.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Radio buttons.
 */
class Goo_Field_Radio extends Goo_Field {
	public function type(): string {
		return 'radio';
	}
	public function label(): string {
		return __( 'Radio buttons', 'goo-forms' );
	}
	public function has_choices(): bool {
		return true;
	}
	public function supports(): array {
		return array( 'label', 'description', 'required', 'defaultValue', 'cssClass', 'conditionalLogic' );
	}
	public function validate( $value, array $field ): string {
		return $this->is_choice( (string) $value, $field ) ? '' : __( 'Please choose one of the options.', 'goo-forms' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$out = '<div class="goo-choices" role="radiogroup" aria-labelledby="' . esc_attr( $id ) . '-label">';
		foreach ( array_values( (array) ( $field['choices'] ?? array() ) ) as $i => $c ) {
			$cid  = $id . '-' . $i;
			$out .= '<label for="' . esc_attr( $cid ) . '"><input type="radio" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $c['value'] ) . '"' . checked( (string) $value, (string) $c['value'], false ) . ( ! empty( $field['required'] ) ? ' required' : '' ) . '> <span>' . esc_html( (string) $c['text'] ) . '</span></label>';
		}
		return $out . '</div>';
	}
	public function to_text( $value, array $field ): string {
		return $this->choice_text( (string) $value, $field );
	}
}
