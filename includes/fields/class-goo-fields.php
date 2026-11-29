<?php
/**
 * Registry of field types.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field types by key.
 */
class Goo_Fields {

	/**
	 * Registered types.
	 *
	 * @var array<string,Goo_Field>
	 */
	private static array $types = array();

	/**
	 * Register one type.
	 *
	 * @param Goo_Field $field Type.
	 */
	public static function register( Goo_Field $field ): void {
		$key = $field->type();
		if ( preg_match( '/^[a-z][a-z0-9_]{0,29}$/', $key ) ) {
			self::$types[ $key ] = $field;
		}
	}

	/**
	 * Core types, then third-party ones.
	 */
	public static function register_core(): void {
		if ( self::$types ) {
			return;
		}
		$core = array( 'text', 'textarea', 'email', 'phone', 'number', 'select', 'radio', 'checkbox', 'date', 'file', 'hidden', 'html', 'page' );
		foreach ( $core as $t ) {
			require_once GOO_FORMS_DIR . 'includes/fields/types/class-goo-field-' . $t . '.php';
			$class = 'Goo_Field_' . ucfirst( $t );
			self::register( new $class() );
		}
		/**
		 * Register more field types: Goo_Fields::register( new My_Field() ).
		 */
		do_action( 'goo_forms_register_fields' );
	}

	/**
	 * One type, or null.
	 *
	 * @param string $type Key.
	 */
	public static function get( string $type ): ?Goo_Field {
		return self::$types[ $type ] ?? null;
	}

	/**
	 * All types.
	 *
	 * @return array<string,Goo_Field>
	 */
	public static function all(): array {
		return self::$types;
	}

	/**
	 * Description of the types for the builder.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function describe(): array {
		$out = array();
		foreach ( self::$types as $key => $t ) {
			$out[] = array(
				'type'       => $key,
				'label'      => $t->label(),
				'hasInput'   => $t->has_input(),
				'hasChoices' => $t->has_choices(),
				'supports'   => $t->supports(),
			);
		}
		return $out;
	}
}
