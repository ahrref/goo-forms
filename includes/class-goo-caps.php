<?php
/**
 * Capabilities.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own capabilities, so access can be given without making someone an administrator.
 */
class Goo_Caps {

	/**
	 * All capabilities of the plugin.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			'goo_edit_forms',
			'goo_view_entries',
			'goo_edit_entries',
			'goo_export_entries',
			'goo_manage_settings',
		);
	}

	/**
	 * Give every capability to administrators.
	 */
	public static function grant(): void {
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( self::all() as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove the capabilities from every role.
	 */
	public static function revoke(): void {
		foreach ( wp_roles()->roles as $name => $unused ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::all() as $cap ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}
}
