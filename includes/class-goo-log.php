<?php
/**
 * Activity log. Never stores submitted values or secrets.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit trail of administrative actions.
 */
class Goo_Log {

	/**
	 * Add a line.
	 *
	 * @param string $action  Short action key.
	 * @param string $type    form | entry | settings.
	 * @param int    $id      Object id.
	 * @param string $details Short note (no personal data).
	 */
	public static function add( string $action, string $type = '', int $id = 0, string $details = '' ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Goo_DB::table( 'log' ),
			array(
				'created_at'  => Goo_Util::now(),
				'user_id'     => get_current_user_id(),
				'action'      => Goo_Util::cut( sanitize_key( $action ), 40 ),
				'object_type' => Goo_Util::cut( sanitize_key( $type ), 20 ),
				'object_id'   => $id,
				'details'     => Goo_Util::cut( sanitize_text_field( $details ), 255 ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Latest lines.
	 *
	 * @param int $limit Rows.
	 * @return array<int,object>
	 */
	public static function latest( int $limit = 100 ): array {
		global $wpdb;
		$t = Goo_DB::table( 'log' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$t` ORDER BY id DESC LIMIT %d", max( 1, min( 500, $limit ) ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete lines older than the retention period.
	 */
	public static function prune(): void {
		global $wpdb;
		$days = max( 1, (int) Goo_Util::settings()['log_days'] );
		$t    = Goo_DB::table( 'log' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$t` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}
}
