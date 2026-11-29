<?php
/**
 * Forms: storage and strict cleaning of the form definition.
 *
 * The definition is stored as JSON (never PHP-serialised), and every key is rebuilt from an
 * allow-list, so nothing the builder sends reaches the database unchecked.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forms.
 */
class Goo_Forms {

	const MAX_FIELDS = 200;

	/**
	 * Per-request cache.
	 *
	 * @var array<int,array<string,mixed>|null>
	 */
	private static array $cache = array();

	/**
	 * Clean text that may hold merge tags: tags are stripped, braces kept.
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Maximum length.
	 */
	private static function text( $v, int $max = 300 ): string {
		return Goo_Util::cut( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ), $max );
	}

	/**
	 * A value as a string; anything that is not a single value becomes ''.
	 *
	 * @param mixed $v Value.
	 */
	private static function scalar( $v ): string {
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * Clean a list of choices.
	 *
	 * @param mixed $raw Raw choices.
	 * @return array<int,array{text:string,value:string}>
	 */
	private static function choices( $raw ): array {
		$out  = array();
		$seen = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 300 ) as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$text  = self::text( $c['text'] ?? '', 200 );
			$value = self::text( $c['value'] ?? '', 200 );
			$value = '' === $value ? $text : $value;
			if ( '' === $text || isset( $seen[ $value ] ) ) {
				continue;
			}
			$seen[ $value ] = true;
			$out[]          = array(
				'text'  => $text,
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Clean the fields.
	 *
	 * @param mixed $raw Raw fields.
	 * @return array<int,array<string,mixed>>
	 */
	private static function fields( $raw ): array {
		$out  = array();
		$used = array();
		$next = 1;
		foreach ( is_array( $raw ) ? $raw : array() as $f ) {
			if ( is_array( $f ) ) {
				$next = max( $next, (int) ( $f['id'] ?? 0 ) + 1 );
			}
		}
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MAX_FIELDS ) as $f ) {
			$type = is_array( $f ) ? Goo_Fields::get( (string) ( $f['type'] ?? '' ) ) : null;
			if ( ! $type ) {
				continue; // Unknown type: dropped.
			}
			$id = (int) ( $f['id'] ?? 0 );
			if ( $id < 1 || $id > 99999 || isset( $used[ $id ] ) ) {
				$id = $next++;
			}
			$used[ $id ] = true;
			$field       = array(
				'id'               => $id,
				'type'             => $type->type(),
				'label'            => self::text( $f['label'] ?? '', 300 ),
				'description'      => self::text( $f['description'] ?? '', 1000 ),
				'required'         => ! empty( $f['required'] ) && $type->has_input(),
				'placeholder'      => self::text( $f['placeholder'] ?? '', 200 ),
				'defaultValue'     => self::text( $f['defaultValue'] ?? '', 500 ),
				'cssClass'         => implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', self::text( $f['cssClass'] ?? '', 200 ) ) ) ) ),
				'conditionalLogic' => Goo_Logic::sanitize( $f['conditionalLogic'] ?? null ),
			);
			if ( $type->has_choices() ) {
				$field['choices'] = self::choices( $f['choices'] ?? array() );
			}
			$out[] = array_merge( $field, $type->sanitize_extra( $f ) );
		}
		// A rule may only point at an input field of this form, never at the field itself.
		$inputs = array();
		foreach ( $out as $f ) {
			if ( Goo_Fields::get( $f['type'] )->has_input() && 'file' !== $f['type'] ) {
				$inputs[ $f['id'] ] = true;
			}
		}
		foreach ( $out as &$f ) {
			$f['conditionalLogic'] = self::logic_for( $f['conditionalLogic'], $inputs, $f['id'] );
		}
		unset( $f );
		return $out;
	}

	/**
	 * Drop rules that point at fields which do not exist.
	 *
	 * @param array<string,mixed>|null $logic  Logic.
	 * @param array<int,bool>          $inputs Valid field ids.
	 * @param int                      $own    Id of the owner field (0 = none).
	 * @return array<string,mixed>|null
	 */
	private static function logic_for( ?array $logic, array $inputs, int $own = 0 ): ?array {
		if ( ! $logic ) {
			return null;
		}
		$logic['rules'] = array_values(
			array_filter(
				$logic['rules'],
				static fn( $r ) => isset( $inputs[ $r['fieldId'] ] ) && $r['fieldId'] !== $own
			)
		);
		return $logic['rules'] ? $logic : null;
	}

	/**
	 * Clean a list of email addresses (commas), keeping {field:N} tags.
	 *
	 * @param mixed $raw Raw value.
	 */
	private static function emails( $raw ): string {
		$out = array();
		foreach ( explode( ',', is_scalar( $raw ) ? (string) $raw : '' ) as $e ) {
			$e = trim( $e );
			if ( preg_match( '/^\{(admin_email|field:\d{1,5})\}$/', $e ) || is_email( $e ) ) {
				$out[] = $e;
			}
		}
		return implode( ', ', array_slice( array_unique( $out ), 0, 20 ) );
	}

	/**
	 * Clean the whole definition.
	 *
	 * @param mixed $raw Raw config.
	 * @return array<string,mixed>
	 */
	public static function sanitize_config( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$fields = self::fields( $raw['fields'] ?? array() );
		$inputs = array();
		foreach ( $fields as $f ) {
			if ( Goo_Fields::get( $f['type'] )->has_input() && 'file' !== $f['type'] ) {
				$inputs[ $f['id'] ] = true;
			}
		}

		$notifications = array();
		foreach ( array_slice( is_array( $raw['notifications'] ?? null ) ? $raw['notifications'] : array(), 0, 20 ) as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			$routing = array();
			foreach ( array_slice( is_array( $n['routing'] ?? null ) ? $n['routing'] : array(), 0, 30 ) as $r ) {
				$email = is_array( $r ) ? sanitize_email( (string) ( $r['email'] ?? '' ) ) : '';
				$fid   = is_array( $r ) ? (int) ( $r['fieldId'] ?? 0 ) : 0;
				if ( is_email( $email ) && isset( $inputs[ $fid ] ) ) {
					$routing[] = array(
						'email'    => $email,
						'fieldId'  => $fid,
						'operator' => in_array( $r['operator'] ?? '', Goo_Logic::OPERATORS, true ) ? $r['operator'] : 'is',
						'value'    => self::text( $r['value'] ?? '', 500 ),
					);
				}
			}
			$notifications[] = array(
				'id'               => preg_match( '/^[a-f0-9]{13}$/', (string) ( $n['id'] ?? '' ) ) ? $n['id'] : Goo_Util::uid(),
				'name'             => self::text( $n['name'] ?? '', 100 ),
				'isActive'         => ! isset( $n['isActive'] ) || ! empty( $n['isActive'] ),
				'toType'           => 'routing' === ( $n['toType'] ?? '' ) ? 'routing' : 'email',
				'to'               => self::emails( $n['to'] ?? '' ),
				'routing'          => $routing,
				'fromName'         => self::text( $n['fromName'] ?? '', 100 ),
				'replyTo'          => self::emails( $n['replyTo'] ?? '' ),
				'bcc'              => self::emails( $n['bcc'] ?? '' ),
				'subject'          => self::text( $n['subject'] ?? '', 200 ),
				'message'          => wp_kses_post( self::scalar( $n['message'] ?? '' ) ),
				'conditionalLogic' => self::logic_for( Goo_Logic::sanitize( $n['conditionalLogic'] ?? null ), $inputs ),
			);
		}

		$confirmations = array();
		foreach ( array_slice( is_array( $raw['confirmations'] ?? null ) ? $raw['confirmations'] : array(), 0, 20 ) as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$type = in_array( $c['type'] ?? '', array( 'message', 'page', 'redirect' ), true ) ? $c['type'] : 'message';
			$url  = esc_url_raw( self::scalar( $c['url'] ?? '' ), array( 'http', 'https' ) );
			if ( 'redirect' === $type && '' === $url ) {
				$type = 'message';
			}
			$confirmations[] = array(
				'id'               => preg_match( '/^[a-f0-9]{13}$/', (string) ( $c['id'] ?? '' ) ) ? $c['id'] : Goo_Util::uid(),
				'name'             => self::text( $c['name'] ?? '', 100 ),
				'isDefault'        => false,
				'type'             => $type,
				'message'          => wp_kses_post( self::scalar( $c['message'] ?? '' ) ),
				'pageId'           => absint( $c['pageId'] ?? 0 ),
				'url'              => $url,
				'queryString'      => self::text( $c['queryString'] ?? '', 500 ),
				'conditionalLogic' => self::logic_for( Goo_Logic::sanitize( $c['conditionalLogic'] ?? null ), $inputs ),
			);
		}
		if ( ! $confirmations ) {
			$confirmations[] = array(
				'id'               => Goo_Util::uid(),
				'name'             => __( 'Default confirmation', 'goo-forms' ),
				'isDefault'        => true,
				'type'             => 'message',
				'message'          => esc_html__( 'Thank you. Your submission was received.', 'goo-forms' ),
				'pageId'           => 0,
				'url'              => '',
				'queryString'      => '',
				'conditionalLogic' => null,
			);
		}
		$confirmations[0]['isDefault']        = true; // The first one is the fallback and has no condition.
		$confirmations[0]['conditionalLogic'] = null;

		$s      = is_array( $raw['settings'] ?? null ) ? $raw['settings'] : array();
		$date   = static function ( $v ): string {
			$v = is_scalar( $v ) ? (string) $v : '';
			$d = DateTime::createFromFormat( 'Y-m-d\TH:i', $v );
			return ( $d && $d->format( 'Y-m-d\TH:i' ) === $v ) ? $v : '';
		};
		$button = is_array( $raw['button'] ?? null ) ? $raw['button'] : array();

		return array(
			'fields'        => $fields,
			'button'        => array(
				'text'             => self::text( $button['text'] ?? '', 100 ),
				'conditionalLogic' => self::logic_for( Goo_Logic::sanitize( $button['conditionalLogic'] ?? null ), $inputs ),
			),
			'notifications' => $notifications,
			'confirmations' => $confirmations,
			'settings'      => array(
				'description'         => self::text( $s['description'] ?? '', 1000 ),
				'labelPlacement'      => in_array( $s['labelPlacement'] ?? '', array( 'top', 'side' ), true ) ? $s['labelPlacement'] : 'top',
				'showTitle'           => ! empty( $s['showTitle'] ),
				'progress'            => in_array( $s['progress'] ?? '', array( 'bar', 'steps', 'none' ), true ) ? $s['progress'] : 'bar',
				'limitEntries'        => ! empty( $s['limitEntries'] ),
				'limitCount'          => max( 0, min( 10000000, (int) ( $s['limitCount'] ?? 0 ) ) ),
				'limitPeriod'         => in_array( $s['limitPeriod'] ?? '', array( 'day', 'week', 'month', 'year' ), true ) ? (string) $s['limitPeriod'] : '',
				'limitMessage'        => self::text( $s['limitMessage'] ?? '', 500 ),
				'schedule'            => ! empty( $s['schedule'] ),
				'scheduleStart'       => $date( $s['scheduleStart'] ?? '' ),
				'scheduleEnd'         => $date( $s['scheduleEnd'] ?? '' ),
				'scheduleMessage'     => self::text( $s['scheduleMessage'] ?? '', 500 ),
				'requireLogin'        => ! empty( $s['requireLogin'] ),
				'requireLoginMessage' => self::text( $s['requireLoginMessage'] ?? '', 500 ),
				'honeypot'            => ! isset( $s['honeypot'] ) || ! empty( $s['honeypot'] ),
				'speedCheck'          => ! isset( $s['speedCheck'] ) || ! empty( $s['speedCheck'] ),
				'speedSeconds'        => max( 1, min( 60, (int) ( $s['speedSeconds'] ?? 3 ) ) ),
				'preventIP'           => ! empty( $s['preventIP'] ),
				'retentionPolicy'     => in_array( $s['retentionPolicy'] ?? '', array( 'retain', 'trash', 'delete' ), true ) ? $s['retentionPolicy'] : 'retain',
				'retentionDays'       => max( 1, min( 3650, (int) ( $s['retentionDays'] ?? 365 ) ) ),
			),
		);
	}

	/**
	 * Turn a row into a form array.
	 *
	 * @param object $row Database row.
	 * @return array<string,mixed>
	 */
	private static function hydrate( object $row ): array {
		$config = json_decode( (string) $row->config, true );
		$config = self::sanitize_config( is_array( $config ) ? $config : array() );
		return array_merge(
			array(
				'id'           => (int) $row->id,
				'title'        => (string) $row->title,
				'is_active'    => (bool) $row->is_active,
				'is_trash'     => (bool) $row->is_trash,
				'date_created' => (string) $row->date_created,
				'date_updated' => (string) $row->date_updated,
			),
			$config
		);
	}

	/**
	 * One form, or null.
	 *
	 * @param int $id Form id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		if ( $id < 1 ) {
			return null;
		}
		if ( ! array_key_exists( $id, self::$cache ) ) {
			$t                  = Goo_DB::table( 'forms' );
			$row                = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
			self::$cache[ $id ] = $row ? self::hydrate( $row ) : null;
		}
		return self::$cache[ $id ];
	}

	/**
	 * List of forms (without their definition).
	 *
	 * @param bool $trash Trashed ones instead of the live ones.
	 * @return array<int,array<string,mixed>>
	 */
	public static function all( bool $trash = false ): array {
		global $wpdb;
		$f    = Goo_DB::table( 'forms' );
		$e    = Goo_DB::table( 'entries' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT f.id, f.title, f.is_active, f.is_trash, f.date_created, f.date_updated, (SELECT COUNT(*) FROM `$e` e WHERE e.form_id = f.id AND e.status = 'active') AS entries FROM `$f` f WHERE f.is_trash = %d ORDER BY f.id DESC LIMIT 1000", $trash ? 1 : 0 ) ); // phpcs:ignore WordPress.DB
		return array_map(
			static fn( $r ) => array(
				'id'           => (int) $r->id,
				'title'        => (string) $r->title,
				'is_active'    => (bool) $r->is_active,
				'is_trash'     => (bool) $r->is_trash,
				'date_created' => (string) $r->date_created,
				'date_updated' => (string) $r->date_updated,
				'entries'      => (int) $r->entries,
			),
			$rows
		);
	}

	/**
	 * Create a form. Returns its id (0 on failure).
	 *
	 * @param string $title  Title.
	 * @param mixed  $config Raw definition.
	 */
	public static function create( string $title, $config = array() ): int {
		global $wpdb;
		$title = self::text( $title, 200 );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB
			Goo_DB::table( 'forms' ),
			array(
				'title'        => '' === $title ? __( 'Untitled form', 'goo-forms' ) : $title,
				'config'       => wp_json_encode( self::sanitize_config( $config ) ),
				'is_active'    => 1,
				'is_trash'     => 0,
				'date_created' => Goo_Util::now(),
				'date_updated' => Goo_Util::now(),
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		$id    = $ok ? (int) $wpdb->insert_id : 0;
		if ( $id ) {
			Goo_Log::add( 'form_create', 'form', $id );
		}
		return $id;
	}

	/**
	 * Update a form. Only the given keys change.
	 *
	 * @param int                 $id   Form id.
	 * @param array<string,mixed> $data title, is_active, is_trash, config.
	 */
	public static function update( int $id, array $data ): bool {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return false;
		}
		$set = array( 'date_updated' => Goo_Util::now() );
		$fmt = array( '%s' );
		if ( isset( $data['title'] ) ) {
			$title = self::text( $data['title'], 200 );
			if ( '' !== $title ) {
				$set['title'] = $title;
				$fmt[]        = '%s';
			}
		}
		foreach ( array( 'is_active', 'is_trash' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$set[ $k ] = $data[ $k ] ? 1 : 0;
				$fmt[]     = '%d';
			}
		}
		if ( isset( $data['config'] ) ) {
			$set['config'] = wp_json_encode( self::sanitize_config( $data['config'] ) );
			$fmt[]         = '%s';
		}
		$ok = false !== $wpdb->update( Goo_DB::table( 'forms' ), $set, array( 'id' => $id ), $fmt, array( '%d' ) ); // phpcs:ignore WordPress.DB
		unset( self::$cache[ $id ] );
		if ( $ok ) {
			Goo_Log::add( 'form_update', 'form', $id, implode( ',', array_keys( $data ) ) );
		}
		return $ok;
	}

	/**
	 * Copy a form.
	 *
	 * @param int $id Form id.
	 */
	public static function duplicate( int $id ): int {
		$form = self::get( $id );
		if ( ! $form ) {
			return 0;
		}
		/* translators: %s: form title. */
		return self::create( sprintf( __( '%s (copy)', 'goo-forms' ), $form['title'] ), $form );
	}

	/**
	 * Delete a form for good, with its entries and uploaded files.
	 *
	 * @param int $id Form id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return false;
		}
		Goo_Entries::delete_all_of_form( $id );
		$wpdb->delete( Goo_DB::table( 'forms' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		unset( self::$cache[ $id ] );
		Goo_Log::add( 'form_delete', 'form', $id );
		return true;
	}

	/**
	 * Fields that collect a value.
	 *
	 * @param array<string,mixed> $form Form.
	 * @return array<int,array<string,mixed>>
	 */
	public static function input_fields( array $form ): array {
		return array_values(
			array_filter(
				$form['fields'],
				static fn( $f ) => Goo_Fields::get( $f['type'] ) && Goo_Fields::get( $f['type'] )->has_input()
			)
		);
	}
}
