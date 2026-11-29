<?php
/**
 * Field type: checkbox.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkboxes (several values).
 */
class Goo_Field_Checkbox extends Goo_Field {
	public function type(): string {
		return 'checkbox';
	}
	public function label(): string {
		return __( 'Checkboxes', 'goo-forms' );
	}
	public function has_choices(): bool {
		return true;
	}
	public function supports(): array {
		return array( 'label', 'description', 'required', 'cssClass', 'conditionalLogic' );
	}
	public function read( array $field, array $post ) {
		$raw = $post[ (string) $field['id'] ] ?? array();
		$out = array();
		foreach ( (array) $raw as $v ) {
			if ( is_scalar( $v ) ) {
				$out[] = $this->sanitize_value( (string) $v, $field );
			}
		}
		return array_values( array_unique( array_filter( $out, static fn( string $v ): bool => '' !== $v ) ) );
	}
	public function validate( $value, array $field ): string {
		foreach ( (array) $value as $v ) {
			if ( ! $this->is_choice( (string) $v, $field ) ) {
				return __( 'Please choose from the options.', 'goo-forms' );
			}
		}
		return '';
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$value = (array) $value;
		$out   = '<div class="goo-choices" role="group" aria-labelledby="' . esc_attr( $id ) . '-label">';
		foreach ( array_values( (array) ( $field['choices'] ?? array() ) ) as $i => $c ) {
			$cid  = $id . '-' . $i;
			$out .= '<label for="' . esc_attr( $cid ) . '"><input type="checkbox" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( (string) $c['value'] ) . '"' . checked( in_array( (string) $c['value'], array_map( 'strval', $value ), true ), true, false ) . '> <span>' . esc_html( (string) $c['text'] ) . '</span></label>';
		}
		return $out . '</div>';
	}
	public function to_text( $value, array $field ): string {
		$out = array();
		foreach ( (array) $value as $v ) {
			$out[] = $this->choice_text( (string) $v, $field );
		}
		return implode( ', ', $out );
	}
}
