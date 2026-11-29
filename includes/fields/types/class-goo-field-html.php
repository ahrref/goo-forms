<?php
/**
 * Field type: html.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block of text / HTML written by the form editor (no input).
 */
class Goo_Field_Html extends Goo_Field {
	public function type(): string {
		return 'html';
	}
	public function label(): string {
		return __( 'Text block', 'goo-forms' );
	}
	public function has_input(): bool {
		return false;
	}
	public function supports(): array {
		return array( 'label', 'content', 'cssClass', 'conditionalLogic' );
	}
	public function sanitize_extra( array $raw ): array {
		return array( 'content' => wp_kses_post( (string) ( $raw['content'] ?? '' ) ) );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		return '<div class="goo-html">' . wp_kses_post( (string) ( $field['content'] ?? '' ) ) . '</div>';
	}
}
