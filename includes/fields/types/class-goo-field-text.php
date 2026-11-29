<?php
/**
 * Field type: text.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single line text.
 */
class Goo_Field_Text extends Goo_Field {
	public function type(): string {
		return 'text';
	}
	public function label(): string {
		return __( 'Single line text', 'goo-forms' );
	}
	public function supports(): array {
		return array_merge( parent::supports(), array( 'maxLength' ) );
	}
	public function sanitize_extra( array $raw ): array {
		return array( 'maxLength' => max( 0, min( 2000, (int) ( $raw['maxLength'] ?? 0 ) ) ) );
	}
	public function validate( $value, array $field ): string {
		$max = (int) ( $field['maxLength'] ?? 0 );
		if ( $max && mb_strlen( (string) $value ) > $max ) {
			/* translators: %d: maximum number of characters. */
			return sprintf( __( 'Please enter no more than %d characters.', 'goo-forms' ), $max );
		}
		return '';
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$max = (int) ( $field['maxLength'] ?? 0 );
		return '<input type="text"' . $this->attrs( $field, $id, $name ) . ( $max ? ' maxlength="' . $max . '"' : '' ) . ' value="' . esc_attr( (string) $value ) . '">';
	}
}
