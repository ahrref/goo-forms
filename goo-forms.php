<?php
/**
 * Plugin Name:       Goo Forms
 * Description:       Form builder for WordPress: drag-and-drop forms, conditional logic, entries, notifications and export. No external services.
 * Version:           1.0.2
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            mero Tec solution
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       goo-forms
 * Domain Path:       /languages
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GOO_FORMS_VERSION', '1.0.2' );
define( 'GOO_FORMS_DB_VERSION', '1' );
define( 'GOO_FORMS_FILE', __FILE__ );
define( 'GOO_FORMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'GOO_FORMS_URL', plugin_dir_url( __FILE__ ) );

$goo_forms_files = array(
	'class-goo-util',
	'class-goo-db',
	'class-goo-caps',
	'class-goo-log',
	'class-goo-logic',
	'fields/class-goo-field',
	'fields/class-goo-fields',
	'class-goo-forms',
	'class-goo-entries',
	'class-goo-merge-tags',
	'class-goo-uploads',
	'class-goo-spam',
	'class-goo-notifications',
	'class-goo-confirmations',
	'class-goo-submission',
	'class-goo-render',
	'class-goo-export',
	'class-goo-privacy',
	'class-goo-rest',
);
foreach ( $goo_forms_files as $goo_forms_file ) {
	require_once GOO_FORMS_DIR . 'includes/' . $goo_forms_file . '.php';
}
unset( $goo_forms_files, $goo_forms_file );

register_activation_hook( __FILE__, array( 'Goo_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Goo_Privacy', 'unschedule' ) );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'goo-forms', false, dirname( plugin_basename( GOO_FORMS_FILE ) ) . '/languages' );
	},
	1
);

add_action(
	'plugins_loaded',
	static function () {
		Goo_DB::maybe_upgrade();
		Goo_Fields::register_core();
		Goo_Submission::init();
		Goo_Render::init();
		Goo_Rest::init();
		Goo_Privacy::init();
		Goo_Export::init();
		Goo_Uploads::init();
		if ( is_admin() ) {
			require_once GOO_FORMS_DIR . 'admin/class-goo-admin.php';
			Goo_Admin::init();
		}
	}
);
