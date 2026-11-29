<?php
/**
 * Field type: number.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Number.
 */
class Goo_Field_Number extends Goo_Field {
	public function type(): string {
		return 'number';
	}
	public function label(): string {
		return __( 'Number', 'goo-forms' );
	}
	public function supports(): array {
		return array_merge( parent::supports(), array( 'min', 'max' ) );
	}
	public function sanitize_extra( array $raw ): array {
		$out = array();
		foreach ( array( 'min', 'max' ) as $k ) {
			$out[ $k ] = ( isset( $raw[ $k ] ) && is_numeric( $raw[ $k ] ) ) ? (float) $raw[ $k ] : '';
		}
		return $out;
	}
	public function sanitize_value( string $raw, array $field ): string {
		$raw = strtr(
			trim( $raw ),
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
				'٫' => '.',
			)
		);
		return Goo_Util::cut( sanitize_text_field( $raw ), 40 );
	}
	public function validate( $value, array $field ): string {
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return __( 'Please enter a number.', 'goo-forms' );
		}
		$n = (float) $value;
		if ( '' !== ( $field['min'] ?? '' ) && $n < (float) $field['min'] ) {
			/* translators: %s: smallest allowed number. */
			return sprintf( __( 'Please enter a number of at least %s.', 'goo-forms' ), $field['min'] );
		}
		if ( '' !== ( $field['max'] ?? '' ) && $n > (float) $field['max'] ) {
			/* translators: %s: largest allowed number. */
			return sprintf( __( 'Please enter a number of at most %s.', 'goo-forms' ), $field['max'] );
		}
		return '';
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$x = '';
		foreach ( array( 'min', 'max' ) as $k ) {
			if ( '' !== ( $field[ $k ] ?? '' ) ) {
				$x .= ' ' . $k . '="' . esc_attr( (string) $field[ $k ] ) . '"';
			}
		}
		return '<input type="number" step="any" dir="ltr"' . $this->attrs( $field, $id, $name ) . $x . ' value="' . esc_attr( (string) $value ) . '">';
	}
}
