<?php
/**
 * Small helpers shared by the plugin.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers.
 */
class Goo_Util {

	/**
	 * Plugin settings with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$saved = get_option( 'goo_forms_settings', array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'rate_limit'         => 10,   // Submissions per window, per visitor and form.
				'rate_window'        => 600,  // Seconds.
				'max_upload_mb'      => 5,
				'log_days'           => 90,
				'delete_on_remove'   => 1,
				'trust_proxy_header' => '',  // E.g. HTTP_CF_CONNECTING_IP when behind a trusted proxy.
			)
		);
	}

	/**
	 * Visitor IP. A proxy header is used only when the administrator names it.
	 */
	public static function ip(): string {
		$header = (string) self::settings()['trust_proxy_header'];
		$ip     = '';
		if ( '' !== $header && isset( $_SERVER[ $header ] ) ) {
			$ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) )[0] );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Keyed hash, used for tokens and for visitor keys that must not reveal the IP.
	 *
	 * @param string $data Data to sign.
	 */
	public static function hmac( string $data ): string {
		return hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . '|goo-forms' );
	}

	/**
	 * Short random id for notifications and confirmations.
	 */
	public static function uid(): string {
		return substr( bin2hex( random_bytes( 8 ) ), 0, 13 );
	}

	/**
	 * Trim a string to a number of characters, multibyte safe.
	 *
	 * @param string $s   Text.
	 * @param int    $max Maximum characters.
	 */
	public static function cut( string $s, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}

	/**
	 * Current time as a UTC MySQL datetime.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
