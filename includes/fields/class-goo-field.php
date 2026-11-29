<?php
/**
 * Base class of a field type. A new field type is one class that extends this one and is
 * registered on the action `goo_forms_register_fields`.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field type.
 */
abstract class Goo_Field {

	/**
	 * Type key, lower-case letters only.
	 */
	abstract public function type(): string;

	/**
	 * Name shown in the builder.
	 */
	abstract public function label(): string;

	/**
	 * Does the field collect a value?
	 */
	public function has_input(): bool {
		return true;
	}

	/**
	 * Does the field have a list of choices?
	 */
	public function has_choices(): bool {
		return false;
	}

	/**
	 * Settings the builder shows for this type.
	 *
	 * @return string[]
	 */
	public function supports(): array {
		return array( 'label', 'description', 'required', 'placeholder', 'defaultValue', 'cssClass', 'conditionalLogic' );
	}

	/**
	 * Type-specific settings, cleaned.
	 *
	 * @param array<string,mixed> $raw Raw field config.
	 * @return array<string,mixed>
	 */
	public function sanitize_extra( array $raw ): array {
		return array();
	}

	/**
	 * Read the submitted value.
	 *
	 * @param array<string,mixed> $field Field config.
	 * @param array<string,mixed> $post  Submitted values keyed by field id (already unslashed).
	 * @return mixed
	 */
	public function read( array $field, array $post ) {
		$raw = $post[ (string) $field['id'] ] ?? '';
		return $this->sanitize_value( is_scalar( $raw ) ? (string) $raw : '', $field );
	}

	/**
	 * Clean one value.
	 *
	 * @param string              $raw   Raw value.
	 * @param array<string,mixed> $field Field config.
	 */
	public function sanitize_value( string $raw, array $field ): string {
		return Goo_Util::cut( sanitize_text_field( $raw ), 2000 );
	}

	/**
	 * Is the value empty?
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return is_array( $value ) ? ! $value : '' === trim( (string) $value );
	}

	/**
	 * Validate a non-empty value. Empty string means valid.
	 *
	 * @param mixed               $value Value.
	 * @param array<string,mixed> $field Field config.
	 */
	public function validate( $value, array $field ): string {
		return '';
	}

	/**
	 * HTML of the input.
	 *
	 * @param array<string,mixed> $field Field config.
	 * @param mixed               $value Current value.
	 * @param string              $id    HTML id.
	 * @param string              $name  HTML name.
	 */
	abstract public function render_input( array $field, $value, string $id, string $name ): string;

	/**
	 * Value as plain text (emails, export, entries list).
	 *
	 * @param mixed               $value Stored value.
	 * @param array<string,mixed> $field Field config.
	 */
	public function to_text( $value, array $field ): string {
		return is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
	}

	/**
	 * Common attributes of an input.
	 *
	 * @param array<string,mixed> $field Field config.
	 * @param string              $id    HTML id.
	 * @param string              $name  HTML name.
	 */
	protected function attrs( array $field, string $id, string $name ): string {
		$out = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
		if ( ! empty( $field['placeholder'] ) ) {
			$out .= ' placeholder="' . esc_attr( (string) $field['placeholder'] ) . '"';
		}
		if ( ! empty( $field['required'] ) ) {
			$out .= ' required aria-required="true"';
		}
		if ( ! empty( $field['description'] ) ) {
			$out .= ' aria-describedby="' . esc_attr( $id ) . '-desc"';
		}
		return $out;
	}

	/**
	 * Text of a choice for a stored value.
	 *
	 * @param string              $value Stored value.
	 * @param array<string,mixed> $field Field config.
	 */
	protected function choice_text( string $value, array $field ): string {
		foreach ( (array) ( $field['choices'] ?? array() ) as $c ) {
			if ( (string) $c['value'] === $value ) {
				return (string) $c['text'];
			}
		}
		return $value;
	}

	/**
	 * Is the value one of the field's choices?
	 *
	 * @param string              $value Value.
	 * @param array<string,mixed> $field Field config.
	 */
	protected function is_choice( string $value, array $field ): bool {
		foreach ( (array) ( $field['choices'] ?? array() ) as $c ) {
			if ( (string) $c['value'] === $value ) {
				return true;
			}
		}
		return false;
	}
}
