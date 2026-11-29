<?php
/**
 * Field type: date.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date (stored as Y-m-d).
 */
class Goo_Field_Date extends Goo_Field {
	public function type(): string {
		return 'date';
	}
	public function label(): string {
		return __( 'Date', 'goo-forms' );
	}
	public function supports(): array {
		return array( 'label', 'description', 'required', 'defaultValue', 'cssClass', 'conditionalLogic', 'dateMin', 'dateMax' );
	}
	public static function ok( string $v ): bool {
		$d = DateTime::createFromFormat( '!Y-m-d', $v );
		return $d && $d->format( 'Y-m-d' ) === $v;
	}
	public function sanitize_extra( array $raw ): array {
		$out = array();
		foreach ( array( 'dateMin', 'dateMax' ) as $k ) {
			$v         = (string) ( $raw[ $k ] ?? '' );
			$out[ $k ] = self::ok( $v ) ? $v : '';
		}
		return $out;
	}
	public function sanitize_value( string $raw, array $field ): string {
		return Goo_Util::cut( sanitize_text_field( $raw ), 10 );
	}
	public function validate( $value, array $field ): string {
		$v = (string) $value;
		if ( ! self::ok( $v ) ) {
			return __( 'Please enter a valid date.', 'goo-forms' );
		}
		if ( ! empty( $field['dateMin'] ) && $v < $field['dateMin'] ) {
			/* translators: %s: earliest allowed date. */
			return sprintf( __( 'Please choose a date on or after %s.', 'goo-forms' ), $field['dateMin'] );
		}
		if ( ! empty( $field['dateMax'] ) && $v > $field['dateMax'] ) {
			/* translators: %s: latest allowed date. */
			return sprintf( __( 'Please choose a date on or before %s.', 'goo-forms' ), $field['dateMax'] );
		}
		return '';
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$x = '';
		if ( ! empty( $field['dateMin'] ) ) {
			$x .= ' min="' . esc_attr( (string) $field['dateMin'] ) . '"';
		}
		if ( ! empty( $field['dateMax'] ) ) {
			$x .= ' max="' . esc_attr( (string) $field['dateMax'] ) . '"';
		}
		return '<input type="date"' . $this->attrs( $field, $id, $name ) . $x . ' value="' . esc_attr( (string) $value ) . '">';
	}
}
