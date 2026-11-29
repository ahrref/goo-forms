<?php
/**
 * Field type: page break.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page break of a multi-page form (no input).
 */
class Goo_Field_Page extends Goo_Field {
	public function type(): string {
		return 'page';
	}
	public function label(): string {
		return __( 'Page break', 'goo-forms' );
	}
	public function has_input(): bool {
		return false;
	}
	public function supports(): array {
		return array( 'label' );
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		return '';
	}
}
