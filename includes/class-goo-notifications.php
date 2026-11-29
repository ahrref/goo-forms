<?php
/**
 * Email notifications.
 *
 * The sender address is always the site's own (so SPF/DKIM keep working); the visitor's address
 * can only become Reply-To. Every address is validated and header values are single-line.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notifications.
 */
class Goo_Notifications {

	/**
	 * Turn "a@b.c, {field:3}, {admin_email}" into valid addresses.
	 *
	 * @param string              $emails List.
	 * @param array<string,mixed> $form  Form.
	 * @param array<string,mixed> $entry Entry.
	 * @return string[]
	 */
	public static function addresses( string $emails, array $form, array $entry ): array {
		$out = array();
		foreach ( explode( ',', $emails ) as $item ) {
			$item = trim( Goo_Merge_Tags::replace( trim( $item ), $form, $entry, 'text' ) );
			if ( is_email( $item ) ) {
				$out[] = sanitize_email( $item );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Send the notifications of a new entry. Returns the number of emails handed to wp_mail().
	 *
	 * @param array<string,mixed> $form  Form.
	 * @param array<string,mixed> $entry Entry.
	 */
	public static function send( array $form, array $entry ): int {
		$sent = 0;
		foreach ( $form['notifications'] as $n ) {
			if ( empty( $n['isActive'] ) || ! Goo_Logic::passes( $n['conditionalLogic'], $entry['values'] ) ) {
				continue;
			}
			$to = array();
			if ( 'routing' === $n['toType'] ) {
				foreach ( $n['routing'] as $r ) {
					if ( Goo_Logic::rule_matches( $r, $entry['values'] ) ) {
						$to[] = $r['email'];
					}
				}
			} else {
				$to = self::addresses( '' === $n['to'] ? '{admin_email}' : $n['to'], $form, $entry );
			}
			$to = array_slice( array_values( array_unique( $to ) ), 0, 20 );
			if ( ! $to ) {
				continue;
			}
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			$name    = Goo_Merge_Tags::replace( $n['fromName'], $form, $entry, 'text' );
			if ( '' !== $name ) {
				$domain    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
				$headers[] = 'From: ' . str_replace( array( '<', '>', '"', ',', ';' ), '', $name ) . ' <wordpress@' . preg_replace( '/^www\./', '', $domain ) . '>';
			}
			$reply = self::addresses( $n['replyTo'], $form, $entry );
			if ( $reply ) {
				$headers[] = 'Reply-To: ' . $reply[0];
			}
			foreach ( self::addresses( $n['bcc'], $form, $entry ) as $bcc ) {
				$headers[] = 'Bcc: ' . $bcc;
			}
			$subject = Goo_Merge_Tags::replace( '' === $n['subject'] ? '{form_title}' : $n['subject'], $form, $entry, 'text' );
			$body    = Goo_Merge_Tags::replace( '' === trim( $n['message'] ) ? '{all_fields}' : $n['message'], $form, $entry, 'html' );
			$dir     = is_rtl() ? 'rtl' : 'ltr';
			$body    = '<div dir="' . $dir . '" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.7">' . wpautop( $body ) . '</div>';

			/**
			 * Last look at an email before it is sent. Return false to skip it.
			 */
			$mail = apply_filters( 'goo_forms_notification', compact( 'to', 'subject', 'body', 'headers' ), $n, $form, $entry );
			if ( is_array( $mail ) && wp_mail( $mail['to'], Goo_Util::cut( (string) $mail['subject'], 200 ), (string) $mail['body'], $mail['headers'] ) ) {
				++$sent;
			}
		}
		return $sent;
	}
}
