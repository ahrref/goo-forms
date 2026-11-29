<?php
/**
 * Uploaded files.
 *
 * - Only extensions from a fixed safe list, and only those the form field allows.
 * - The real content type is checked (not just the extension).
 * - Stored under a random name in a folder where nothing can be executed or listed.
 * - Never linked directly: downloads go through a permission-checked handler.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uploads.
 */
class Goo_Uploads {

	/**
	 * Extensions a form may accept. Nothing executable or scriptable (no php, html, svg, js…).
	 *
	 * @return string[]
	 */
	public static function safe_extensions(): array {
		return array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'mp3', 'mp4', 'mov' );
	}

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_goo_forms_file', array( __CLASS__, 'download' ) );
	}

	/**
	 * Base folder (created and protected on first use).
	 */
	public static function base_dir(): string {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'goo-forms';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) && ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Check and store one uploaded file.
	 *
	 * @param array<string,mixed> $file  One item of $_FILES.
	 * @param array<string,mixed> $field Field config.
	 * @param int                 $form_id Form id.
	 * @return array<string,mixed>|WP_Error Stored file info: name, file, size, type.
	 */
	public static function store( array $file, array $field, int $form_id ) {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		$tmp   = (string) ( $file['tmp_name'] ?? '' );
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'goo_upload', __( 'The file could not be uploaded. Please try again.', 'goo-forms' ) );
		}
		$limit_mb = (int) ( $field['maxFileSize'] ?? 0 );
		$limit_mb = $limit_mb > 0 ? $limit_mb : (int) Goo_Util::settings()['max_upload_mb'];
		$limit    = min( $limit_mb * MB_IN_BYTES, wp_max_upload_size() );
		$size     = (int) filesize( $tmp );
		if ( $size < 1 || $size > $limit ) {
			/* translators: %d: size in megabytes. */
			return new WP_Error( 'goo_upload_size', sprintf( __( 'The file is too large. Maximum size: %d MB.', 'goo-forms' ), (int) floor( $limit / MB_IN_BYTES ) ) );
		}

		$allowed = array_intersect( (array) ( $field['allowedExtensions'] ?? array() ), self::safe_extensions() );
		$name    = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$mimes   = array();
		foreach ( wp_get_mime_types() as $exts => $mime ) {
			foreach ( explode( '|', $exts ) as $ext ) {
				if ( in_array( $ext, $allowed, true ) ) {
					$mimes[ $exts ] = $mime;
				}
			}
		}
		// Extension and real content must agree, and both must be on the list.
		$check = wp_check_filetype_and_ext( $tmp, $name, $mimes );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || ! in_array( strtolower( (string) $check['ext'] ), $allowed, true ) ) {
			return new WP_Error( 'goo_upload_type', __( 'This type of file is not allowed.', 'goo-forms' ) );
		}

		$dir = self::base_dir() . '/' . $form_id;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'goo_upload', __( 'The file could not be saved.', 'goo-forms' ) );
		}
		$stored = bin2hex( random_bytes( 16 ) ) . '.' . strtolower( (string) $check['ext'] );
		if ( ! move_uploaded_file( $tmp, $dir . '/' . $stored ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions
			return new WP_Error( 'goo_upload', __( 'The file could not be saved.', 'goo-forms' ) );
		}
		chmod( $dir . '/' . $stored, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		return array(
			'name' => Goo_Util::cut( $name, 150 ),
			'file' => $form_id . '/' . $stored,
			'size' => $size,
			'type' => (string) $check['type'],
		);
	}

	/**
	 * Absolute path of a stored file, or '' when the reference is not one of ours.
	 *
	 * @param string $ref "formId/random.ext".
	 */
	public static function path( string $ref ): string {
		if ( ! preg_match( '#^\d+/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $ref ) ) {
			return ''; // Rejects ../, absolute paths and anything not written by store().
		}
		$path = self::base_dir() . '/' . $ref;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $ref File reference.
	 */
	public static function delete( string $ref ): void {
		$path = self::path( $ref );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Delete the folder of a form.
	 *
	 * @param int $form_id Form id.
	 */
	public static function delete_form_dir( int $form_id ): void {
		$dir = self::base_dir() . '/' . $form_id;
		if ( $form_id < 1 || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Link to download the file of an entry field (admin only).
	 *
	 * @param int $entry_id Entry id.
	 * @param int $field_id Field id.
	 */
	public static function url( int $entry_id, int $field_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=goo_forms_file&entry=' . $entry_id . '&field=' . $field_id ), 'goo_forms_file_' . $entry_id );
	}

	/**
	 * Send a file to a user who may view entries. The file is looked up from the entry,
	 * so a path can never be supplied in the request.
	 */
	public static function download(): void {
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$field_id = isset( $_GET['field'] ) ? absint( $_GET['field'] ) : 0;
		if ( ! current_user_can( 'goo_view_entries' ) || ! check_admin_referer( 'goo_forms_file_' . $entry_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'goo-forms' ), 403 );
		}
		$entry = Goo_Entries::get( $entry_id );
		$value = $entry['values'][ (string) $field_id ] ?? null;
		$path  = is_array( $value ) ? self::path( (string) ( $value['file'] ?? '' ) ) : '';
		if ( '' === $path ) {
			wp_die( esc_html__( 'File not found.', 'goo-forms' ), 404 );
		}
		Goo_Log::add( 'file_download', 'entry', $entry_id );
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: default-src \'none\'; sandbox' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', '\\', "\r", "\n" ), '', sanitize_file_name( (string) $value['name'] ) ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
