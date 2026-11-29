<?php
/**
 * Tests inside a real WordPress: wp eval-file tests/wp.php
 * Database, capabilities, REST permissions, mail, export, privacy, deletion.
 *
 * @package GooForms
 */

// phpcs:disable -- test script.
$goo_fail = 0;
function goo_t( string $name, bool $ok ): void {
	global $goo_fail;
	$goo_fail += $ok ? 0 : 1;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . "\n";
}
function goo_rest( string $method, string $route, array $params = array() ) {
	$r = new WP_REST_Request( $method, '/goo-forms/v1' . $route );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	return rest_do_request( $r );
}
global $wpdb;

foreach ( array( 'forms', 'entries', 'entry_meta', 'log' ) as $t ) {
	$name = Goo_DB::table( $t );
	goo_t( "table $name exists", $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name );
}
goo_t( 'administrator has every capability', ! array_filter( Goo_Caps::all(), static fn( $c ) => ! get_role( 'administrator' )->has_cap( $c ) ) );
goo_t( 'subscriber has none', ! array_filter( Goo_Caps::all(), static fn( $c ) => get_role( 'subscriber' )->has_cap( $c ) ) );

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
$sub   = username_exists( 'goo_sub' ) ?: wp_create_user( 'goo_sub', wp_generate_password(), 'goo_sub@example.com' );

wp_set_current_user( $admin );
$fid = Goo_Forms::create(
	'Test <script>x</script>form',
	array(
		'fields' => array(
			array( 'id' => 1, 'type' => 'text', 'label' => 'Name', 'required' => true ),
			array( 'id' => 2, 'type' => 'email', 'label' => 'Email' ),
			array( 'id' => 3, 'type' => 'select', 'label' => 'Pick', 'choices' => array( array( 'text' => 'A', 'value' => 'a' ), array( 'text' => 'B', 'value' => 'b' ) ) ),
			array( 'id' => 4, 'type' => 'checkbox', 'label' => 'Multi', 'choices' => array( array( 'text' => 'X', 'value' => 'x' ), array( 'text' => 'Y', 'value' => 'y' ) ) ),
		),
	)
);
$form = Goo_Forms::get( $fid );
goo_t( 'form saved and read back', $fid > 0 && is_array( $form ) && 4 === count( $form['fields'] ) );
goo_t( 'form title has no markup', false === strpos( $form['title'], '<' ) );
goo_t( 'definition is stored as JSON, not serialised PHP', null !== json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT config FROM ' . Goo_DB::table( 'forms' ) . ' WHERE id = %d', $fid ) ) ) );

$tricky = "O'Brien \"x\" <b>bold</b> ; DROP TABLE wp_users; -- %_\\";
$eid    = Goo_Entries::create( $form, array( '1' => $tricky, '2' => 'v@example.com', '3' => 'a', '4' => array( 'x', 'y' ) ) );
$entry  = Goo_Entries::get( $eid );
goo_t( 'entry round trip keeps hostile text byte for byte (SQL-safe)', $entry && $entry['values']['1'] === $tricky && array( 'x', 'y' ) === $entry['values']['4'] );
goo_t( 'users table still there', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users}" ) > 0 );
goo_t( 'search finds text with a quote', 1 === Goo_Entries::query( $fid, array( 'search' => "O'Brien" ) )['total'] );
goo_t( 'search treats % as a plain character', 1 === Goo_Entries::query( $fid, array( 'search' => '%_' ) )['total'] && 0 === Goo_Entries::query( $fid, array( 'search' => '%zzz%' ) )['total'] );
Goo_Entries::update_flags( $eid, array( 'is_starred' => true, 'status' => 'spam' ) );
goo_t( 'flags and counts', 1 === Goo_Entries::counts( $fid )['spam'] && 0 === Goo_Entries::counts( $fid )['active'] );
goo_t( 'unknown status refused', false === Goo_Entries::update_flags( $eid, array( 'status' => 'hacked' ) ) && 'spam' === Goo_Entries::get( $eid )['status'] );
Goo_Entries::update_flags( $eid, array( 'status' => 'active' ) );

/* REST permissions */
wp_set_current_user( 0 );
goo_t( 'REST forms: anonymous 401', 401 === goo_rest( 'GET', '/forms' )->get_status() );
goo_t( 'REST entries: anonymous 401', 401 === goo_rest( 'GET', "/forms/$fid/entries" )->get_status() && 401 === goo_rest( 'GET', "/entries/$eid" )->get_status() );
goo_t( 'REST delete: anonymous 401', 401 === goo_rest( 'DELETE', "/forms/$fid", array( 'force' => true ) )->get_status() && null !== Goo_Forms::get( $fid ) );
goo_t( 'REST token: public, gives a token only', 200 === goo_rest( 'GET', "/token/$fid" )->get_status() && array( 'token' ) === array_keys( goo_rest( 'GET', "/token/$fid" )->get_data() ) );
wp_set_current_user( $sub );
goo_t( 'REST forms / entries / save: subscriber 403', 403 === goo_rest( 'GET', '/forms' )->get_status() && 403 === goo_rest( 'GET', "/entries/$eid" )->get_status() && 403 === goo_rest( 'PUT', "/forms/$fid", array( 'title' => 'x' ) )->get_status() );
wp_set_current_user( $admin );
goo_t( 'REST forms: administrator 200', 200 === goo_rest( 'GET', '/forms' )->get_status() );
$res = goo_rest( 'PUT', "/forms/$fid", array( 'title' => 'Renamed', 'config' => array( 'fields' => array( array( 'id' => 1, 'type' => 'text', 'label' => 'Name' ), array( 'id' => 2, 'type' => 'email', 'label' => 'Email' ), array( 'type' => 'nope' ) ) ) ) );
goo_t( 'REST save: cleaned definition returned, unknown type dropped', 200 === $res->get_status() && 'Renamed' === $res->get_data()['title'] && 2 === count( $res->get_data()['fields'] ) );
$e = goo_rest( 'GET', "/entries/$eid" )->get_data();
goo_t( 'REST entry: marked as untrusted content', ! empty( $e['untrusted_content'] ) );
goo_t( 'REST unknown form 404', 404 === goo_rest( 'GET', '/forms/999999' )->get_status() );

/* Mail */
$form  = Goo_Forms::get( $fid );
$mails = array();
add_filter( 'pre_wp_mail', static function ( $r, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );
$form['notifications'] = Goo_Forms::sanitize_config( array( 'fields' => $form['fields'], 'notifications' => array( array( 'to' => '{admin_email}, {field:2}', 'replyTo' => '{field:2}', 'subject' => 'New {field:1}', 'message' => '{all_fields}' ) ) ) )['notifications'];
$sent = Goo_Notifications::send( $form, Goo_Entries::get( $eid ) );
goo_t( 'mail: one email to admin and the visitor', 1 === $sent && 1 === count( $mails ) && 2 === count( (array) $mails[0]['to'] ) );
goo_t( 'mail: submitted markup escaped; subject single line', false === strpos( $mails[0]['message'], '<b>bold' ) && ! preg_match( '/[\r\n]/', $mails[0]['subject'] ) );
goo_t( 'mail: visitor only as Reply-To, never as sender', (bool) preg_grep( '/^Reply-To: v@example\.com$/', (array) $mails[0]['headers'] ) && ! preg_grep( '/^From:.*v@example\.com/', (array) $mails[0]['headers'] ) );

/* Export, privacy, deletion */
list( $head, $row ) = Goo_Export::columns( $form );
goo_t( 'export: header and row line up', count( $head ) === count( $row( Goo_Entries::get( $eid ) ) ) );
$x = Goo_Privacy::export( 'v@example.com' );
goo_t( 'privacy: export finds the entry by email', 1 === count( $x['data'] ) );
$x = Goo_Privacy::erase( 'v@example.com' );
goo_t( 'privacy: erase removes it', 1 === $x['items_removed'] && null === Goo_Entries::get( $eid ) );
$eid2 = Goo_Entries::create( $form, array( '1' => 'n' ) );
Goo_Forms::delete( $fid );
goo_t( 'deleting a form deletes its entries', null === Goo_Forms::get( $fid ) && null === Goo_Entries::get( $eid2 ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Goo_DB::table( 'entry_meta' ) . ' WHERE form_id = %d', $fid ) ) );
goo_t( 'activity log has lines and no submitted values', count( Goo_Log::latest( 50 ) ) > 0 && ! array_filter( Goo_Log::latest( 50 ), static fn( $l ) => false !== strpos( $l->details, 'Brien' ) ) );
$i18n = WP_Translation_Controller::get_instance();
$i18n->load_file( GOO_FORMS_DIR . 'languages/goo-forms-ar.l10n.php', 'goo-forms', 'ar' );
goo_t( 'Arabic translation file is valid and answers', 'هذا الحقل مطلوب.' === $i18n->translate( 'This field is required.', '', 'goo-forms', 'ar' ) );

wp_set_current_user( 0 );
echo "\n" . ( $goo_fail ? "$goo_fail FAILED" : 'all passed' ) . "\n";
exit( $goo_fail ? 1 : 0 );
