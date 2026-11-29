<?php
/**
 * REST API (namespace goo-forms/v1).
 *
 * Authentication is WordPress's own (cookie + nonce in the dashboard, Application Passwords for
 * other clients). Every route except the token route needs one of the plugin's capabilities.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes.
 */
class Goo_Rest {

	const NS = 'goo-forms/v1';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Permission callback for a capability.
	 *
	 * @param string ...$caps Any of these is enough.
	 */
	private static function can( string ...$caps ): callable {
		return static function () use ( $caps ) {
			foreach ( $caps as $cap ) {
				if ( current_user_can( $cap ) ) {
					return true;
				}
			}
			return new WP_Error( 'goo_forbidden', __( 'You are not allowed to do this.', 'goo-forms' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
		};
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		$id = array(
			'id' => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
		);

		// Public: a fresh form token for pages served from a cache. Gives no data and no authority.
		register_rest_route(
			self::NS,
			'/token/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => $id,
				'callback'            => static function ( WP_REST_Request $r ) {
					$form = Goo_Forms::get( (int) $r['id'] );
					if ( ! $form || ! $form['is_active'] || $form['is_trash'] ) {
						return new WP_Error( 'goo_not_found', __( 'Form not found.', 'goo-forms' ), array( 'status' => 404 ) );
					}
					$res = new WP_REST_Response( array( 'token' => Goo_Spam::token( (int) $r['id'] ) ) );
					$res->header( 'Cache-Control', 'no-store, max-age=0' );
					return $res;
				},
			)
		);

		register_rest_route(
			self::NS,
			'/field-types',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::can( 'goo_edit_forms' ),
				'callback'            => static fn() => Goo_Fields::describe(),
			)
		);

		register_rest_route(
			self::NS,
			'/forms',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::can( 'goo_edit_forms', 'goo_view_entries' ),
					'args'                => array(
						'trash' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'callback'            => static fn( WP_REST_Request $r ) => Goo_Forms::all( (bool) $r['trash'] ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::can( 'goo_edit_forms' ),
					'args'                => array(
						'title'  => array(
							'type'    => 'string',
							'default' => '',
						),
						'config' => array(
							'type'    => 'object',
							'default' => array(),
						),
					),
					'callback'            => static function ( WP_REST_Request $r ) {
						$new = Goo_Forms::create( (string) $r['title'], $r['config'] );
						return $new ? new WP_REST_Response( Goo_Forms::get( $new ), 201 ) : new WP_Error( 'goo_save', __( 'The form could not be saved.', 'goo-forms' ), array( 'status' => 500 ) );
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::can( 'goo_edit_forms' ),
					'args'                => $id,
					'callback'            => static fn( WP_REST_Request $r ) => Goo_Forms::get( (int) $r['id'] ) ?? self::not_found(),
				),
				array(
					'methods'             => 'PUT, PATCH',
					'permission_callback' => self::can( 'goo_edit_forms' ),
					'args'                => $id + array(
						'title'     => array( 'type' => 'string' ),
						'is_active' => array( 'type' => 'boolean' ),
						'is_trash'  => array( 'type' => 'boolean' ),
						'config'    => array( 'type' => 'object' ),
					),
					'callback'            => static function ( WP_REST_Request $r ) {
						// Only these keys are taken from the request (no mass assignment).
						$data = array();
						foreach ( array( 'title', 'is_active', 'is_trash', 'config' ) as $k ) {
							if ( $r->has_param( $k ) ) {
								$data[ $k ] = $r[ $k ];
							}
						}
						if ( ! Goo_Forms::get( (int) $r['id'] ) ) {
							return self::not_found();
						}
						return Goo_Forms::update( (int) $r['id'], $data ) ? Goo_Forms::get( (int) $r['id'] ) : new WP_Error( 'goo_save', __( 'The form could not be saved.', 'goo-forms' ), array( 'status' => 500 ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => self::can( 'goo_edit_forms' ),
					'args'                => $id + array(
						'force' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'callback'            => static function ( WP_REST_Request $r ) {
						$fid = (int) $r['id'];
						if ( ! Goo_Forms::get( $fid ) ) {
							return self::not_found();
						}
						// Deleting for good also deletes entries: that needs the entries capability too.
						if ( $r['force'] ) {
							if ( ! current_user_can( 'goo_edit_entries' ) ) {
								return new WP_Error( 'goo_forbidden', __( 'You are not allowed to do this.', 'goo-forms' ), array( 'status' => 403 ) );
							}
							Goo_Forms::delete( $fid );
						} else {
							Goo_Forms::update( $fid, array( 'is_trash' => true ) );
						}
						return array(
							'deleted' => (bool) $r['force'],
							'trashed' => ! $r['force'],
						);
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::can( 'goo_edit_forms' ),
				'args'                => $id,
				'callback'            => static function ( WP_REST_Request $r ) {
					$new = Goo_Forms::duplicate( (int) $r['id'] );
					return $new ? new WP_REST_Response( Goo_Forms::get( $new ), 201 ) : self::not_found();
				},
			)
		);

		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)/entries',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::can( 'goo_view_entries' ),
				'args'                => $id + array(
					'status'   => array(
						'type'    => 'string',
						'enum'    => Goo_Entries::STATUSES,
						'default' => 'active',
					),
					'search'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
				'callback'            => static function ( WP_REST_Request $r ) {
					if ( ! Goo_Forms::get( (int) $r['id'] ) ) {
						return self::not_found();
					}
					$res = Goo_Entries::query(
						(int) $r['id'],
						array(
							'status'   => $r['status'],
							'search'   => $r['search'],
							'page'     => $r['page'],
							'per_page' => $r['per_page'],
						)
					);
					$out = new WP_REST_Response( array_map( array( __CLASS__, 'entry' ), $res['entries'] ) );
					$out->header( 'X-WP-Total', (string) $res['total'] );
					return $out;
				},
			)
		);

		register_rest_route(
			self::NS,
			'/entries/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::can( 'goo_view_entries' ),
					'args'                => $id,
					'callback'            => static function ( WP_REST_Request $r ) {
						$e = Goo_Entries::get( (int) $r['id'] );
						return $e ? self::entry( $e ) : self::not_found();
					},
				),
				array(
					'methods'             => 'PUT, PATCH',
					'permission_callback' => self::can( 'goo_edit_entries' ),
					'args'                => $id + array(
						'status'     => array(
							'type' => 'string',
							'enum' => Goo_Entries::STATUSES,
						),
						'is_read'    => array( 'type' => 'boolean' ),
						'is_starred' => array( 'type' => 'boolean' ),
					),
					'callback'            => static function ( WP_REST_Request $r ) {
						if ( ! Goo_Entries::get( (int) $r['id'] ) ) {
							return self::not_found();
						}
						$data = array();
						foreach ( array( 'status', 'is_read', 'is_starred' ) as $k ) {
							if ( $r->has_param( $k ) ) {
								$data[ $k ] = $r[ $k ];
							}
						}
						Goo_Entries::update_flags( (int) $r['id'], $data );
						Goo_Log::add( 'entry_update', 'entry', (int) $r['id'], implode( ',', array_keys( $data ) ) );
						return self::entry( Goo_Entries::get( (int) $r['id'] ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => self::can( 'goo_edit_entries' ),
					'args'                => $id + array(
						'force' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'callback'            => static function ( WP_REST_Request $r ) {
						$eid = (int) $r['id'];
						if ( ! Goo_Entries::get( $eid ) ) {
							return self::not_found();
						}
						if ( $r['force'] ) {
							Goo_Entries::delete( $eid );
						} else {
							Goo_Entries::update_flags( $eid, array( 'status' => 'trash' ) );
						}
						Goo_Log::add( $r['force'] ? 'entry_delete' : 'entry_trash', 'entry', $eid );
						return array(
							'deleted' => (bool) $r['force'],
							'trashed' => ! $r['force'],
						);
					},
				),
			)
		);
	}

	/**
	 * 404.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'goo_not_found', __( 'Not found.', 'goo-forms' ), array( 'status' => 404 ) );
	}

	/**
	 * Entry as sent to a client: internal file locations are never included.
	 * Values were typed by visitors: clients must treat them as untrusted text.
	 *
	 * @param array<string,mixed> $e Entry.
	 * @return array<string,mixed>
	 */
	public static function entry( array $e ): array {
		foreach ( $e['values'] as $k => $v ) {
			if ( is_array( $v ) && isset( $v['file'] ) ) {
				$e['values'][ $k ] = array(
					'name' => (string) ( $v['name'] ?? '' ),
					'size' => (int) ( $v['size'] ?? 0 ),
					'type' => (string) ( $v['type'] ?? '' ),
				);
			}
		}
		$e['untrusted_content'] = true;
		return $e;
	}
}
