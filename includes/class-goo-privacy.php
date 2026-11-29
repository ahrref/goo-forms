<?php
/**
 * Privacy: WordPress personal-data export / erase tools, and the retention policy of each form.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy.
 */
class Goo_Privacy {

	const CRON = 'goo_forms_daily';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedule the daily job.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Remove the daily job.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Apply each form's retention policy and prune the log. Works in small batches.
	 */
	public static function daily(): void {
		foreach ( Goo_Forms::all() as $row ) {
			$form = Goo_Forms::get( $row['id'] );
			$s    = $form['settings'] ?? null;
			if ( ! $s || 'retain' === $s['retentionPolicy'] ) {
				continue;
			}
			$before = gmdate( 'Y-m-d H:i:s', time() - $s['retentionDays'] * DAY_IN_SECONDS );
			if ( 'trash' === $s['retentionPolicy'] ) {
				foreach ( Goo_Entries::ids_before( $row['id'], $before, 'active' ) as $id ) {
					Goo_Entries::update_flags( $id, array( 'status' => 'trash' ) );
				}
			} else {
				foreach ( Goo_Entries::ids_before( $row['id'], $before ) as $id ) {
					Goo_Entries::delete( $id );
				}
			}
		}
		Goo_Log::prune();
	}

	/**
	 * Ids of the entries that belong to an email address: submitted in a field, or sent by that user.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return int[]
	 */
	public static function entry_ids( string $email, int $page ): array {
		global $wpdb;
		$e    = Goo_DB::table( 'entries' );
		$m    = Goo_DB::table( 'entry_meta' );
		$user = get_user_by( 'email', $email );
		return array_map(
			'intval',
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT DISTINCT e.id FROM `$e` e LEFT JOIN `$m` m ON m.entry_id = e.id WHERE m.meta_value = %s OR e.created_by = %d ORDER BY e.id ASC LIMIT 50 OFFSET %d", // phpcs:ignore WordPress.DB
					$email,
					$user ? $user->ID : -1,
					( max( 1, $page ) - 1 ) * 50
				)
			)
		);
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string,mixed> $exporters Exporters.
	 * @return array<string,mixed>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['goo-forms'] = array(
			'exporter_friendly_name' => __( 'Goo Forms entries', 'goo-forms' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string,mixed> $erasers Erasers.
	 * @return array<string,mixed>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['goo-forms'] = array(
			'eraser_friendly_name' => __( 'Goo Forms entries', 'goo-forms' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export the entries of a person.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array<string,mixed>
	 */
	public static function export( string $email, int $page = 1 ): array {
		$ids  = self::entry_ids( $email, $page );
		$data = array();
		foreach ( $ids as $id ) {
			$entry = Goo_Entries::get( $id );
			$form  = $entry ? Goo_Forms::get( $entry['form_id'] ) : null;
			if ( ! $form ) {
				continue;
			}
			$rows = array(
				array(
					'name'  => __( 'Date', 'goo-forms' ),
					'value' => get_date_from_gmt( $entry['date_created'], 'Y-m-d H:i' ),
				),
			);
			foreach ( Goo_Forms::input_fields( $form ) as $f ) {
				$v = Goo_Fields::get( $f['type'] )->to_text( $entry['values'][ (string) $f['id'] ] ?? '', $f );
				if ( '' !== $v ) {
					$rows[] = array(
						'name'  => $f['label'],
						'value' => $v,
					);
				}
			}
			$data[] = array(
				'group_id'    => 'goo-forms',
				'group_label' => __( 'Form entries', 'goo-forms' ),
				'item_id'     => 'goo-entry-' . $id,
				'data'        => $rows,
			);
		}
		return array(
			'data' => $data,
			'done' => count( $ids ) < 50,
		);
	}

	/**
	 * Erase the entries of a person.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array<string,mixed>
	 */
	public static function erase( string $email, int $page = 1 ): array {
		unset( $page ); // Always the first page: erased rows drop out of the result.
		$ids     = self::entry_ids( $email, 1 );
		$removed = 0;
		foreach ( $ids as $id ) {
			$removed += Goo_Entries::delete( $id ) ? 1 : 0;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => array(),
			'done'           => count( $ids ) < 50,
		);
	}
}
