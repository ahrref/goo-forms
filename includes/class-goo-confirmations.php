<?php
/**
 * What the visitor sees after a successful submission.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Confirmations.
 */
class Goo_Confirmations {

	/**
	 * Resolve the confirmation of an entry.
	 *
	 * @param array<string,mixed> $form  Form.
	 * @param array<string,mixed> $entry Entry.
	 * @return array{type:string,html?:string,url?:string}
	 */
	public static function resolve( array $form, array $entry ): array {
		$chosen = $form['confirmations'][0];
		foreach ( array_slice( $form['confirmations'], 1 ) as $c ) {
			if ( $c['conditionalLogic'] && Goo_Logic::passes( $c['conditionalLogic'], $entry['values'] ) ) {
				$chosen = $c;
				break;
			}
		}
		$url = '';
		if ( 'redirect' === $chosen['type'] ) {
			$url = esc_url_raw( $chosen['url'], array( 'http', 'https' ) );
		} elseif ( 'page' === $chosen['type'] && $chosen['pageId'] && 'publish' === get_post_status( $chosen['pageId'] ) ) {
			$url = (string) get_permalink( $chosen['pageId'] );
		}
		if ( '' !== $url ) {
			$qs = Goo_Merge_Tags::replace( $chosen['queryString'], $form, $entry, 'url' );
			if ( '' !== $qs ) {
				$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . ltrim( $qs, '?&' );
			}
			return array(
				'type' => 'redirect',
				'url'  => $url,
			);
		}
		return array(
			'type' => 'message',
			'html' => wpautop( wp_kses_post( Goo_Merge_Tags::replace( $chosen['message'], $form, $entry, 'html' ) ) ),
		);
	}
}
