<?php
/**
 * Database tables and install / upgrade.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema.
 */
class Goo_DB {

	/**
	 * Full table name.
	 *
	 * @param string $name forms | entries | entry_meta | log.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		$allowed = array( 'forms', 'entries', 'entry_meta', 'log' );
		if ( ! in_array( $name, $allowed, true ) ) {
			$name = 'forms';
		}
		return $wpdb->prefix . 'goo_' . $name;
	}

	/**
	 * Activation: tables, capabilities, cron.
	 */
	public static function activate(): void {
		self::install();
		Goo_Caps::grant();
		Goo_Privacy::schedule();
	}

	/**
	 * Run the installer when the stored schema version is older.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'goo_forms_db_version' ) !== GOO_FORMS_DB_VERSION ) {
			self::install();
			Goo_Caps::grant();
		}
	}

	/**
	 * Create or update the tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$f = self::table( 'forms' );
		$e = self::table( 'entries' );
		$m = self::table( 'entry_meta' );
		$l = self::table( 'log' );

		dbDelta(
			"CREATE TABLE $f (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(200) NOT NULL DEFAULT '',
			config longtext NOT NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			is_trash tinyint(1) NOT NULL DEFAULT 0,
			date_created datetime NOT NULL,
			date_updated datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY is_trash (is_trash)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE $e (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			created_by bigint(20) unsigned DEFAULT NULL,
			date_created datetime NOT NULL,
			date_updated datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			is_read tinyint(1) NOT NULL DEFAULT 0,
			is_starred tinyint(1) NOT NULL DEFAULT 0,
			ip varchar(45) NOT NULL DEFAULT '',
			source_url varchar(255) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY form_status (form_id,status),
			KEY date_created (date_created)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE $m (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NOT NULL,
			form_id bigint(20) unsigned NOT NULL,
			meta_key varchar(64) NOT NULL,
			meta_value longtext,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id),
			KEY form_key (form_id,meta_key)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE $l (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL,
			object_type varchar(20) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			details varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at)
			) $c;"
		);
		update_option( 'goo_forms_db_version', GOO_FORMS_DB_VERSION, false );
	}

	/**
	 * Remove everything the plugin stored (used by uninstall.php).
	 */
	public static function drop_all(): void {
		global $wpdb;
		foreach ( array( 'forms', 'entries', 'entry_meta', 'log' ) as $t ) {
			$name = self::table( $t );
			$wpdb->query( "DROP TABLE IF EXISTS `$name`" ); // phpcs:ignore WordPress.DB -- fixed, prefixed table name.
		}
		delete_option( 'goo_forms_db_version' );
		delete_option( 'goo_forms_settings' );
	}
}
