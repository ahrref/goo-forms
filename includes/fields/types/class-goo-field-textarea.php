<?php
/**
 * Field type: textarea.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paragraph text.
 */
class Goo_Field_Textarea extends Goo_Field {
	public function type(): string {
		return 'textarea';
	}
	public function label(): string {
		return __( 'Paragraph text', 'goo-forms' );
	}
	public function supports(): array {
		return array_merge( parent::supports(), array( 'maxLength' ) );
	}
	public function sanitize_extra( array $raw ): array {
		return array( 'maxLength' => max( 0, min( 20000, (int) ( $raw['maxLength'] ?? 0 ) ) ) );
	}
	public function sanitize_value( string $raw, array $field ): string {
		return Goo_Util::cut( sanitize_textarea_field( $raw ), 20000 );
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
		return '<textarea rows="5"' . $this->attrs( $field, $id, $name ) . '>' . esc_textarea( (string) $value ) . '</textarea>';
	}
}
