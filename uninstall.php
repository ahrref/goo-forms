<?php
/**
 * Removal of the plugin: tables, options, capabilities, cron, transients and uploaded files.
 *
 * @package GooForms
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-goo-util.php';
require_once __DIR__ . '/includes/class-goo-db.php';
require_once __DIR__ . '/includes/class-goo-caps.php';

wp_clear_scheduled_hook( 'goo_forms_daily' );
Goo_Caps::revoke();

if ( ! empty( Goo_Util::settings()['delete_on_remove'] ) ) {
	global $wpdb;
	$goo_dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'goo-forms';
	if ( is_dir( $goo_dir ) ) {
		$goo_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $goo_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $goo_it as $goo_file ) {
			if ( $goo_file->isDir() ) {
				rmdir( $goo_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			} else {
				wp_delete_file( $goo_file->getPathname() );
			}
		}
		rmdir( $goo_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_goo\_%' OR option_name LIKE '\_transient\_timeout\_goo\_%'" ); // phpcs:ignore WordPress.DB
	Goo_DB::drop_all();
}
