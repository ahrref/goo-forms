<?php
/**
 * Merge tags: {field:3}, {all_fields}, {form_title}, {entry_id}, {date}, {site_name}, {admin_email}.
 *
 * Submitted values are escaped for the place they go to (HTML, plain text, URL), so a visitor
 * cannot inject markup into an email, a header into a subject, or a parameter into a redirect.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Merge tags.
 */
class Goo_Merge_Tags {

	/**
	 * Escape one value for a context.
	 *
	 * @param string $v       Value.
	 * @param string $context html | text | url.
	 */
	private static function esc( string $v, string $context ): string {
		switch ( $context ) {
			case 'html':
				return nl2br( esc_html( $v ) );
			case 'url':
				return rawurlencode( $v );
			default:
				// One line, no control characters: safe for subjects and header values.
				return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags( $v ) ) );
		}
	}

	/**
	 * Replace the tags in a template.
	 *
	 * @param string              $template Template.
	 * @param array<string,mixed> $form     Form.
	 * @param array<string,mixed> $entry    Entry (id, values, date_created).
	 * @param string              $context  html | text | url.
	 */
	public static function replace( string $template, array $form, array $entry, string $context = 'html' ): string {
		if ( false === strpos( $template, '{' ) ) {
			return $template;
		}
		$fields = array();
		foreach ( Goo_Forms::input_fields( $form ) as $f ) {
			$fields[ (string) $f['id'] ] = $f;
		}
		$values = (array) ( $entry['values'] ?? array() );
		$text   = static function ( string $id ) use ( $fields, $values ): string {
			if ( ! isset( $fields[ $id ] ) ) {
				return '';
			}
			return Goo_Fields::get( $fields[ $id ]['type'] )->to_text( $values[ $id ] ?? '', $fields[ $id ] );
		};

		return (string) preg_replace_callback(
			'/\{(field:(\d{1,5})|all_fields|form_title|form_id|entry_id|date|site_name|admin_email)\}/',
			static function ( array $m ) use ( $form, $entry, $context, $fields, $text ): string {
				switch ( $m[1] ) {
					case 'all_fields':
						$rows = array();
						foreach ( $fields as $id => $f ) {
							$v = $text( $id );
							if ( '' === $v ) {
								continue;
							}
							$rows[] = 'html' === $context
								? '<tr><th style="text-align:start;vertical-align:top;padding:6px 10px;background:#f6f6f6">' . esc_html( $f['label'] ) . '</th><td style="padding:6px 10px">' . nl2br( esc_html( $v ) ) . '</td></tr>'
								: self::esc( $f['label'] . ': ' . $v, $context );
						}
						return 'html' === $context ? '<table style="border-collapse:collapse;width:100%">' . implode( '', $rows ) . '</table>' : implode( 'url' === $context ? '%0A' : "\n", $rows );
					case 'form_title':
						return self::esc( (string) $form['title'], $context );
					case 'form_id':
						return (string) (int) $form['id'];
					case 'entry_id':
						return (string) (int) ( $entry['id'] ?? 0 );
					case 'date':
						return self::esc( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( ( $entry['date_created'] ?? Goo_Util::now() ) . ' UTC' ) ), $context );
					case 'site_name':
						return self::esc( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), $context );
					case 'admin_email':
						return self::esc( (string) get_option( 'admin_email' ), $context );
					default:
						return self::esc( $text( $m[2] ), $context );
				}
			},
			$template
		);
	}
}
