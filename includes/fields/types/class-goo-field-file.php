<?php
/**
 * Field type: file upload.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File upload. The file itself is checked and stored by Goo_Uploads.
 */
class Goo_Field_File extends Goo_Field {
	public function type(): string {
		return 'file';
	}
	public function label(): string {
		return __( 'File upload', 'goo-forms' );
	}
	public function supports(): array {
		return array( 'label', 'description', 'required', 'cssClass', 'conditionalLogic', 'allowedExtensions', 'maxFileSize' );
	}
	public function sanitize_extra( array $raw ): array {
		$ext = $raw['allowedExtensions'] ?? array();
		$ext = is_array( $ext ) ? $ext : explode( ',', (string) $ext );
		$ext = array_values( array_intersect( array_map( 'sanitize_key', array_map( 'trim', $ext ) ), Goo_Uploads::safe_extensions() ) );
		return array(
			'allowedExtensions' => $ext ? $ext : array( 'jpg', 'jpeg', 'png', 'pdf' ),
			'maxFileSize'       => max( 0, min( 100, (int) ( $raw['maxFileSize'] ?? 0 ) ) ),
		);
	}
	public function read( array $field, array $post ) {
		return ''; // Set by the submission handler after the upload is checked.
	}
	public function render_input( array $field, $value, string $id, string $name ): string {
		$accept = '.' . implode( ',.', (array) ( $field['allowedExtensions'] ?? array() ) );
		return '<input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( 'goo_file_' . (int) $field['id'] ) . '" accept="' . esc_attr( $accept ) . '"' . ( ! empty( $field['required'] ) ? ' required aria-required="true"' : '' ) . '>';
	}
	public function to_text( $value, array $field ): string {
		return is_array( $value ) ? (string) ( $value['name'] ?? '' ) : '';
	}
}
