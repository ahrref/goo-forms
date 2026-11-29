<?php
/**
 * Entries: storage and queries. All SQL is prepared; values are JSON or plain text, never serialised PHP.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entries.
 */
class Goo_Entries {

	const STATUSES = array( 'active', 'spam', 'trash' );

	/**
	 * Field types whose value is stored as JSON.
	 *
	 * @param string $type Field type.
	 */
	private static function is_json_type( string $type ): bool {
		return in_array( $type, (array) apply_filters( 'goo_forms_json_field_types', array( 'checkbox', 'file' ) ), true );
	}

	/**
	 * Save an entry. Returns its id (0 on failure).
	 *
	 * @param array<string,mixed> $form   Form.
	 * @param array<string,mixed> $values Clean values keyed by field id.
	 * @param string              $status active | spam.
	 */
	public static function create( array $form, array $values, string $status = 'active' ): int {
		global $wpdb;
		$url = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB
			Goo_DB::table( 'entries' ),
			array(
				'form_id'      => (int) $form['id'],
				'created_by'   => get_current_user_id() ? get_current_user_id() : null,
				'date_created' => Goo_Util::now(),
				'date_updated' => Goo_Util::now(),
				'status'       => in_array( $status, self::STATUSES, true ) ? $status : 'active',
				'ip'           => empty( $form['settings']['preventIP'] ) ? Goo_Util::ip() : '',
				'source_url'   => Goo_Util::cut( $url, 255 ),
				'user_agent'   => Goo_Util::cut( $ua, 255 ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		foreach ( Goo_Forms::input_fields( $form ) as $f ) {
			$key = (string) $f['id'];
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$v = $values[ $key ];
			if ( is_array( $v ) ) {
				if ( ! $v ) {
					continue;
				}
				$v = wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			} elseif ( '' === (string) $v ) {
				continue;
			}
			$wpdb->insert( // phpcs:ignore WordPress.DB
				Goo_DB::table( 'entry_meta' ),
				array(
					'entry_id'   => $id,
					'form_id'    => (int) $form['id'],
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => (string) $v, // phpcs:ignore WordPress.DB.SlowDBQuery
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
		return $id;
	}

	/**
	 * Values of some entries, decoded by field type.
	 *
	 * @param int[]                    $ids  Entry ids.
	 * @param array<string,mixed>|null $form Form (null: plain strings).
	 * @return array<int,array<string,mixed>>
	 */
	private static function values_of( array $ids, ?array $form ): array {
		global $wpdb;
		$out = array_fill_keys( $ids, array() );
		if ( ! $ids ) {
			return $out;
		}
		$types = array();
		foreach ( $form ? $form['fields'] : array() as $f ) {
			$types[ (string) $f['id'] ] = $f['type'];
		}
		$t    = Goo_DB::table( 'entry_meta' );
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, meta_key, meta_value FROM `$t` WHERE entry_id IN ($in) ORDER BY id ASC", $ids ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$v = (string) $r->meta_value;
			if ( isset( $types[ $r->meta_key ] ) && self::is_json_type( $types[ $r->meta_key ] ) ) {
				$d = json_decode( $v, true );
				$v = is_array( $d ) ? $d : array();
			}
			$out[ (int) $r->entry_id ][ (string) $r->meta_key ] = $v;
		}
		return $out;
	}

	/**
	 * Row to array.
	 *
	 * @param object $r Row.
	 * @return array<string,mixed>
	 */
	private static function row( object $r ): array {
		return array(
			'id'           => (int) $r->id,
			'form_id'      => (int) $r->form_id,
			'created_by'   => null === $r->created_by ? null : (int) $r->created_by,
			'date_created' => (string) $r->date_created,
			'date_updated' => (string) $r->date_updated,
			'status'       => (string) $r->status,
			'is_read'      => (bool) $r->is_read,
			'is_starred'   => (bool) $r->is_starred,
			'ip'           => (string) $r->ip,
			'source_url'   => (string) $r->source_url,
			'user_agent'   => (string) $r->user_agent,
			'values'       => array(),
		);
	}

	/**
	 * One entry with its values, or null.
	 *
	 * @param int $id Entry id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$t = Goo_DB::table( 'entries' );
		$r = $id > 0 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB
		if ( ! $r ) {
			return null;
		}
		$e           = self::row( $r );
		$e['values'] = self::values_of( array( $e['id'] ), Goo_Forms::get( $e['form_id'] ) )[ $e['id'] ];
		return $e;
	}

	/**
	 * Entries of a form.
	 *
	 * @param int                 $form_id Form id.
	 * @param array<string,mixed> $args    status, search, page, per_page, order (ASC|DESC), from, to (Y-m-d).
	 * @return array{total:int,entries:array<int,array<string,mixed>>}
	 */
	public static function query( int $form_id, array $args = array() ): array {
		global $wpdb;
		$e      = Goo_DB::table( 'entries' );
		$m      = Goo_DB::table( 'entry_meta' );
		$status = in_array( $args['status'] ?? '', self::STATUSES, true ) ? $args['status'] : 'active';
		$per    = max( 1, min( 5000, (int) ( $args['per_page'] ?? 20 ) ) );
		$page   = max( 1, (int) ( $args['page'] ?? 1 ) );
		$order  = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$where  = 'e.form_id = %d AND e.status = %s';
		$params = array( $form_id, $status );
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$where   .= " AND EXISTS (SELECT 1 FROM `$m` m WHERE m.entry_id = e.id AND m.meta_value LIKE %s)";
			$params[] = '%' . $wpdb->esc_like( Goo_Util::cut( $search, 100 ) ) . '%';
		}
		foreach ( array(
			'from' => '>=',
			'to'   => '<=',
		) as $k => $op ) {
			$d = (string) ( $args[ $k ] ?? '' );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				$where   .= " AND e.date_created $op %s";
				$params[] = $d . ( 'from' === $k ? ' 00:00:00' : ' 23:59:59' );
			}
		}
		$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$e` e WHERE $where", $params ) ); // phpcs:ignore WordPress.DB
		$params[] = $per;
		$params[] = ( $page - 1 ) * $per;
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.* FROM `$e` e WHERE $where ORDER BY e.id $order LIMIT %d OFFSET %d", $params ) ); // phpcs:ignore WordPress.DB
		$entries  = array_map( array( __CLASS__, 'row' ), $rows );
		$values   = self::values_of( array_column( $entries, 'id' ), Goo_Forms::get( $form_id ) );
		foreach ( $entries as &$en ) {
			$en['values'] = $values[ $en['id'] ] ?? array();
		}
		unset( $en );
		return array(
			'total'   => $total,
			'entries' => $entries,
		);
	}

	/**
	 * Number of entries per status.
	 *
	 * @param int $form_id Form id.
	 * @return array<string,int>
	 */
	public static function counts( int $form_id ): array {
		global $wpdb;
		$t   = Goo_DB::table( 'entries' );
		$out = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS c FROM `$t` WHERE form_id = %d GROUP BY status", $form_id ) ) as $r ) { // phpcs:ignore WordPress.DB
			if ( isset( $out[ $r->status ] ) ) {
				$out[ $r->status ] = (int) $r->c;
			}
		}
		return $out;
	}

	/**
	 * Active entries created since a UTC time (for the entry limit).
	 *
	 * @param int    $form_id Form id.
	 * @param string $since   UTC datetime, or '' for all.
	 */
	public static function count_since( int $form_id, string $since = '' ): int {
		global $wpdb;
		$t = Goo_DB::table( 'entries' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$t` WHERE form_id = %d AND status = 'active' AND date_created >= %s", $form_id, '' === $since ? '1970-01-01 00:00:00' : $since ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Change status / read / starred.
	 *
	 * @param int                 $id   Entry id.
	 * @param array<string,mixed> $data status, is_read, is_starred.
	 */
	public static function update_flags( int $id, array $data ): bool {
		global $wpdb;
		$set = array( 'date_updated' => Goo_Util::now() );
		$fmt = array( '%s' );
		if ( isset( $data['status'] ) && in_array( $data['status'], self::STATUSES, true ) ) {
			$set['status'] = $data['status'];
			$fmt[]         = '%s';
		}
		foreach ( array( 'is_read', 'is_starred' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$set[ $k ] = $data[ $k ] ? 1 : 0;
				$fmt[]     = '%d';
			}
		}
		if ( count( $set ) < 2 ) {
			return false;
		}
		return (bool) $wpdb->update( Goo_DB::table( 'entries' ), $set, array( 'id' => $id ), $fmt, array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete an entry for good, with its uploaded files.
	 *
	 * @param int $id Entry id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		$entry = self::get( $id );
		if ( ! $entry ) {
			return false;
		}
		foreach ( $entry['values'] as $v ) {
			if ( is_array( $v ) && isset( $v['file'] ) ) {
				Goo_Uploads::delete( (string) $v['file'] );
			}
		}
		$wpdb->delete( Goo_DB::table( 'entry_meta' ), array( 'entry_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( Goo_DB::table( 'entries' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		return true;
	}

	/**
	 * Delete every entry of a form.
	 *
	 * @param int $form_id Form id.
	 */
	public static function delete_all_of_form( int $form_id ): void {
		global $wpdb;
		$wpdb->delete( Goo_DB::table( 'entry_meta' ), array( 'form_id' => $form_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( Goo_DB::table( 'entries' ), array( 'form_id' => $form_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		Goo_Uploads::delete_form_dir( $form_id );
	}

	/**
	 * Ids of entries older than a UTC time, for the retention policy.
	 *
	 * @param int    $form_id Form id.
	 * @param string $before  UTC datetime.
	 * @param string $status  '' = any status.
	 * @return int[]
	 */
	public static function ids_before( int $form_id, string $before, string $status = '' ): array {
		global $wpdb;
		$t = Goo_DB::table( 'entries' );
		if ( '' !== $status ) {
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$t` WHERE form_id = %d AND date_created < %s AND status = %s LIMIT 500", $form_id, $before, $status ) ) ); // phpcs:ignore WordPress.DB
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$t` WHERE form_id = %d AND date_created < %s LIMIT 500", $form_id, $before ) ) ); // phpcs:ignore WordPress.DB
	}
}
