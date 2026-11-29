<?php
/**
 * Stand-alone tests of the plugin's own logic: php tests/run.php
 *
 * WordPress is NOT loaded here. Its functions are replaced by small stand-ins, so these tests
 * prove the plugin's rules (logic, cleaning, validation, escaping, tokens, paths) and nothing
 * about the database, hooks, REST routing or the dashboard. Those need tests inside WordPress.
 *
 * @package GooForms
 */

// phpcs:disable -- test harness.
error_reporting( E_ALL );
define( 'ABSPATH', __DIR__ . '/' );
define( 'GOO_FORMS_DIR', dirname( __DIR__ ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MB_IN_BYTES', 1048576 );

$GLOBALS['goo_transients'] = array();
$GLOBALS['goo_options']    = array( 'admin_email' => 'admin@example.test', 'date_format' => 'Y-m-d', 'time_format' => 'H:i' );

function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) && ! preg_match( '/[\r\n]/', (string) $s ) ? $s : false; }
function sanitize_email( $s ) { return preg_replace( '/[^a-zA-Z0-9@._+\-]/', '', (string) $s ); }
function esc_url_raw( $u, $protocols = array( 'http', 'https' ) ) { $u = trim( (string) $u ); $scheme = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) ); return in_array( $scheme, $protocols, true ) ? $u : ''; }
function wp_kses_post( $s ) { return preg_replace( array( '@<script[^>]*?>.*?</script>@si', '/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i' ), '', (string) $s ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function get_option( $k, $d = false ) { return $GLOBALS['goo_options'][ $k ] ?? $d; }
function apply_filters( $tag, $v ) { return $v; }
function do_action() {}
function wp_salt() { return 'test-salt-not-a-secret'; }
function get_transient( $k ) { return $GLOBALS['goo_transients'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['goo_transients'][ $k ] = $v; return true; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_bloginfo() { return 'Test Site'; }
function wp_specialchars_decode( $s ) { return htmlspecialchars_decode( $s, ENT_QUOTES ); }
function wp_date( $f, $ts ) { return gmdate( $f, $ts ); }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
function checked( $a, $b = true, $echo = true ) { return $a == $b ? ' checked' : ''; }
function wp_upload_dir() { return array( 'basedir' => sys_get_temp_dir() . '/goo-forms-test-uploads' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_unslash( $v ) { return $v; }
function wp_max_upload_size() { return 8 * 1048576; }
function sanitize_file_name( $n ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $n ); }

foreach ( array( 'class-goo-util', 'class-goo-logic', 'fields/class-goo-field', 'fields/class-goo-fields', 'class-goo-forms', 'class-goo-merge-tags', 'class-goo-uploads', 'class-goo-spam', 'class-goo-notifications', 'class-goo-export' ) as $f ) {
	require GOO_FORMS_DIR . 'includes/' . $f . '.php';
}
Goo_Fields::register_core();

$pass = 0;
$fail = 0;
function check( string $name, bool $ok ): void {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . "\n";
}
function rule( $f, $op, $v ) { return array( 'fieldId' => $f, 'operator' => $op, 'value' => $v ); }

/* ---- Conditional logic ---- */
check( 'logic: is / isnot', Goo_Logic::rule_matches( rule( 1, 'is', 'a' ), array( '1' => 'a' ) ) && ! Goo_Logic::rule_matches( rule( 1, 'isnot', 'a' ), array( '1' => 'a' ) ) );
check( 'logic: numeric > and < ignore non-numbers', Goo_Logic::rule_matches( rule( 1, '>', '5' ), array( '1' => '10' ) ) && ! Goo_Logic::rule_matches( rule( 1, '>', '5' ), array( '1' => 'abc' ) ) && Goo_Logic::rule_matches( rule( 1, '<', '5' ), array( '1' => '4.5' ) ) );
check( 'logic: contains / starts / ends, Arabic text', Goo_Logic::rule_matches( rule( 1, 'contains', 'نوماس' ), array( '1' => 'مركز نوماس الثقافي' ) ) && Goo_Logic::rule_matches( rule( 1, 'starts_with', 'مركز' ), array( '1' => 'مركز نوماس' ) ) && Goo_Logic::rule_matches( rule( 1, 'ends_with', 'نوماس' ), array( '1' => 'مركز نوماس' ) ) );
check( 'logic: checkbox list value', Goo_Logic::rule_matches( rule( 1, 'is', 'b' ), array( '1' => array( 'a', 'b' ) ) ) && Goo_Logic::rule_matches( rule( 1, 'isnot', 'c' ), array( '1' => array( 'a', 'b' ) ) ) );
check( 'logic: all vs any, show vs hide', Goo_Logic::passes( array( 'actionType' => 'show', 'logicType' => 'any', 'rules' => array( rule( 1, 'is', 'x' ), rule( 2, 'is', 'y' ) ) ), array( '2' => 'y' ) ) && ! Goo_Logic::passes( array( 'actionType' => 'show', 'logicType' => 'all', 'rules' => array( rule( 1, 'is', 'x' ), rule( 2, 'is', 'y' ) ) ), array( '2' => 'y' ) ) && ! Goo_Logic::passes( array( 'actionType' => 'hide', 'logicType' => 'all', 'rules' => array( rule( 2, 'is', 'y' ) ) ), array( '2' => 'y' ) ) );
check( 'logic: sanitize drops unknown operator and bad field', null === Goo_Logic::sanitize( array( 'rules' => array( rule( 1, 'DROP', 'x' ), rule( -3, 'is', 'x' ) ) ) ) );
$chain = array(
	array( 'id' => 1, 'conditionalLogic' => null ),
	array( 'id' => 2, 'conditionalLogic' => array( 'actionType' => 'show', 'logicType' => 'all', 'rules' => array( rule( 1, 'is', 'yes' ) ) ) ),
	array( 'id' => 3, 'conditionalLogic' => array( 'actionType' => 'show', 'logicType' => 'all', 'rules' => array( rule( 2, 'is', 'go' ) ) ) ),
);
$vis = Goo_Logic::visible_fields( $chain, array( '1' => 'no', '2' => 'go', '3' => 'x' ) );
check( 'logic: a field depending on a hidden field is hidden too (server side)', $vis[1] && ! $vis[2] && ! $vis[3] );

/* ---- Form definition cleaning ---- */
$cfg = Goo_Forms::sanitize_config(
	array(
		'fields'        => array(
			array( 'id' => 1, 'type' => 'text', 'label' => '<script>alert(1)</script>Name', 'cssClass' => 'a"><b x' ),
			array( 'id' => 1, 'type' => 'email', 'label' => 'Email' ),
			array( 'id' => 9, 'type' => 'evil_type', 'label' => 'x' ),
			array( 'id' => 5, 'type' => 'select', 'label' => 'Pick', 'choices' => array( array( 'text' => 'A', 'value' => 'a' ), array( 'text' => 'A2', 'value' => 'a' ), 'junk' ), 'conditionalLogic' => array( 'rules' => array( rule( 5, 'is', 'a' ), rule( 777, 'is', 'a' ), rule( 1, 'is', 'z' ) ) ) ),
			array( 'id' => 6, 'type' => 'file', 'allowedExtensions' => array( 'php', 'phtml', 'svg', 'html', 'pdf' ) ),
			array( 'id' => 7, 'type' => 'html', 'content' => '<p onclick="x()">ok</p><script>bad()</script>' ),
		),
		'notifications' => array( array( 'to' => "a@example.test, not-an-email, {field:2}, x@example.test\r\nBcc: evil@example.test", 'subject' => "Hi\r\nBcc: evil@example.test" ) ),
		'confirmations' => array( array( 'type' => 'redirect', 'url' => 'javascript:alert(1)' ) ),
		'settings'      => array( 'retentionPolicy' => 'explode', 'scheduleStart' => 'yesterday', 'extra_key' => 'x' ),
		'unknown'       => 'x',
	)
);
check( 'form: tags stripped from labels', 'Name' === $cfg['fields'][0]['label'] );
check( 'form: css class cleaned', ! preg_match( '/["<>]/', $cfg['fields'][0]['cssClass'] ) );
check( 'form: duplicate field id gets a new unique id', $cfg['fields'][1]['id'] !== 1 && 5 === count( array_unique( array_column( $cfg['fields'], 'id' ) ) ) );
check( 'form: unknown field type dropped', ! in_array( 'evil_type', array_column( $cfg['fields'], 'type' ), true ) );
$sel = $cfg['fields'][2];
check( 'form: duplicate choice values and junk dropped', 1 === count( $sel['choices'] ) );
check( 'form: logic keeps only rules that point at other existing input fields', 1 === count( $sel['conditionalLogic']['rules'] ) && 1 === $sel['conditionalLogic']['rules'][0]['fieldId'] );
check( 'form: dangerous upload extensions refused (php, phtml, svg, html)', array( 'pdf' ) === $cfg['fields'][3]['allowedExtensions'] );
check( 'form: script and inline handler removed from text block', false === stripos( $cfg['fields'][4]['content'], 'script' ) && false === stripos( $cfg['fields'][4]['content'], 'onclick' ) );
check( 'form: recipient list keeps only valid addresses and tags', 'a@example.test, {field:2}' === $cfg['notifications'][0]['to'] );
check( 'form: subject is a single line', false === strpos( $cfg['notifications'][0]['subject'], "\n" ) && false === strpos( $cfg['notifications'][0]['subject'], "\r" ) );
check( 'form: javascript: redirect refused, falls back to a message', 'message' === $cfg['confirmations'][0]['type'] && '' === $cfg['confirmations'][0]['url'] );
check( 'form: unknown keys are not stored (allow-list)', ! isset( $cfg['unknown'] ) && ! isset( $cfg['settings']['extra_key'] ) );
check( 'form: invalid setting values fall back to defaults', 'retain' === $cfg['settings']['retentionPolicy'] && '' === $cfg['settings']['scheduleStart'] );
check( 'form: a default confirmation always exists', true === Goo_Forms::sanitize_config( array() )['confirmations'][0]['isDefault'] );
$many = array();
for ( $i = 1; $i <= 500; $i++ ) {
	$many[] = array( 'id' => $i, 'type' => 'text' );
}
check( 'form: number of fields is capped', Goo_Forms::MAX_FIELDS === count( Goo_Forms::sanitize_config( array( 'fields' => $many ) )['fields'] ) );

/* ---- Field validation ---- */
$F = static fn( string $t ) => Goo_Fields::get( $t );
check( 'field email: valid accepted, invalid refused', '' === $F( 'email' )->validate( 'a@example.test', array() ) && '' !== $F( 'email' )->validate( 'a@@b', array() ) );
check( 'field phone: Arabic digits normalised; letters refused', '+97455512345' === $F( 'phone' )->sanitize_value( '+٩٧٤٥٥٥١٢٣٤٥', array() ) && '' !== $F( 'phone' )->validate( 'call me', array() ) );
check( 'field number: min / max / not a number / infinity', '' !== $F( 'number' )->validate( '3', array( 'min' => 5, 'max' => '' ) ) && '' !== $F( 'number' )->validate( '9', array( 'min' => '', 'max' => 8 ) ) && '' !== $F( 'number' )->validate( 'x', array() ) && '' !== $F( 'number' )->validate( '1e999', array() ) && '' === $F( 'number' )->validate( '6', array( 'min' => 5, 'max' => 8 ) ) );
$choices = array( 'choices' => array( array( 'text' => 'A', 'value' => 'a' ) ) );
check( 'field select / radio: a value outside the choices is refused', '' !== $F( 'select' )->validate( 'zzz', $choices ) && '' !== $F( 'radio' )->validate( 'zzz', $choices ) && '' === $F( 'select' )->validate( 'a', $choices ) );
check( 'field checkbox: tampered value refused; non-scalar input ignored', '' !== $F( 'checkbox' )->validate( array( 'a', 'hack' ), $choices ) && array( 'a' ) === $F( 'checkbox' )->read( array( 'id' => 4 ), array( '4' => array( 'a', array( 'nested' ), 'a' ) ) ) );
check( 'field date: impossible date refused; range enforced', '' !== $F( 'date' )->validate( '2026-02-30', array() ) && '' !== $F( 'date' )->validate( '2026-01-01', array( 'dateMin' => '2026-06-01' ) ) && '' === $F( 'date' )->validate( '2026-06-02', array( 'dateMin' => '2026-06-01', 'dateMax' => '' ) ) );
check( 'field text: array instead of string is read as empty', '' === $F( 'text' )->read( array( 'id' => 1 ), array( '1' => array( 'x' ) ) ) );
check( 'field text: value is escaped when shown again', false === strpos( $F( 'text' )->render_input( array( 'id' => 1 ), '"><script>x</script>', 'i', 'n' ), '<script>' ) );
check( 'field textarea: max length enforced', '' !== $F( 'textarea' )->validate( str_repeat( 'a', 11 ), array( 'maxLength' => 10 ) ) );

/* ---- Merge tags ---- */
$form  = array( 'id' => 3, 'title' => 'Contact <b>us</b>', 'fields' => array( array( 'id' => 1, 'type' => 'text', 'label' => 'Name' ), array( 'id' => 2, 'type' => 'email', 'label' => 'Email' ) ) );
$entry = array( 'id' => 77, 'date_created' => '2026-01-02 03:04:05', 'values' => array( '1' => "<img src=x onerror=alert(1)>\r\nBcc: evil@example.test", '2' => 'v@example.test' ) );
$html  = Goo_Merge_Tags::replace( 'Hello {field:1} {all_fields}', $form, $entry, 'html' );
check( 'tags: submitted markup is escaped in the email body', false === strpos( $html, '<img' ) && false !== strpos( $html, '&lt;img' ) );
$subj = Goo_Merge_Tags::replace( 'New: {field:1}', $form, $entry, 'text' );
check( 'tags: subject stays on one line (no header injection)', ! preg_match( '/[\r\n]/', $subj ) );
check( 'tags: value is URL-encoded in a query string', 'n=%3Cimg' === substr( Goo_Merge_Tags::replace( 'n={field:1}', $form, $entry, 'url' ), 0, 8 ) );
check( 'tags: unknown tag and unknown field left harmless', '{evil} ' === Goo_Merge_Tags::replace( '{evil} {field:999}', $form, $entry, 'text' ) );
check( 'tags: entry id and form title', '77 Contact us' === Goo_Merge_Tags::replace( '{entry_id} {form_title}', $form, $entry, 'text' ) );

/* ---- Notification recipients ---- */
$to = Goo_Notifications::addresses( "{field:2}, {field:1}, {admin_email}, bad", $form, $entry );
check( 'mail: only valid addresses become recipients', array( 'v@example.test', 'admin@example.test' ) === $to );

/* ---- Export ---- */
check( 'export: formula-like cells are neutralised', "'=1+1" === Goo_Export::cell( '=1+1' ) && "'+x" === Goo_Export::cell( '+x' ) && "'-x" === Goo_Export::cell( '-x' ) && "'@x" === Goo_Export::cell( '@x' ) && 'safe' === Goo_Export::cell( 'safe' ) );

/* ---- Spam token ---- */
$tok = Goo_Spam::token( 5 );
check( 'token: valid for its own form', Goo_Spam::check_token( $tok, 5, false ) > 0 );
check( 'token: refused for another form', 0 === Goo_Spam::check_token( $tok, 6, false ) );
check( 'token: works once (replay refused)', Goo_Spam::check_token( $tok, 5 ) > 0 && 0 === Goo_Spam::check_token( $tok, 5 ) );
$p = explode( '.', Goo_Spam::token( 5 ) );
check( 'token: changed start time breaks the signature', 0 === Goo_Spam::check_token( ( $p[0] - 100 ) . '.' . $p[1] . '.' . $p[2], 5, false ) );
check( 'token: expired token refused', 0 === Goo_Spam::check_token( Goo_Spam::token( 5, time() - 7 * HOUR_IN_SECONDS ), 5, false ) );
check( 'token: garbage refused', 0 === Goo_Spam::check_token( 'abc', 5 ) && 0 === Goo_Spam::check_token( '', 5 ) );
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$GLOBALS['goo_options']['goo_forms_settings'] = array( 'rate_limit' => 3, 'rate_window' => 600 );
$r = array();
for ( $i = 0; $i < 5; $i++ ) {
	$r[] = Goo_Spam::rate_ok( 5 );
}
check( 'rate limit: 3 allowed, then refused', array( true, true, true, false, false ) === $r );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
check( 'ip: a proxy header is ignored unless the administrator trusts it', '203.0.113.9' === Goo_Util::ip() );

/* ---- Upload paths ---- */
check( 'uploads: path traversal and foreign paths refused', '' === Goo_Uploads::path( '../../wp-config.php' ) && '' === Goo_Uploads::path( '/etc/passwd' ) && '' === Goo_Uploads::path( '1/../../x.php' ) && '' === Goo_Uploads::path( '1/' . str_repeat( 'a', 32 ) . '.php/../x' ) );
check( 'uploads: executable types are not on the safe list', ! array_intersect( array( 'php', 'phtml', 'phar', 'html', 'htm', 'svg', 'js', 'exe', 'sh' ), Goo_Uploads::safe_extensions() ) );
check( 'uploads: folder is protected on creation', is_dir( Goo_Uploads::base_dir() ) && file_exists( Goo_Uploads::base_dir() . '/.htaccess' ) && file_exists( Goo_Uploads::base_dir() . '/index.php' ) );
$fake = array( 'name' => 'a.pdf', 'tmp_name' => __FILE__, 'error' => 0 );
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { public function __construct( public string $code = '', public string $message = '' ) {} }
check( 'uploads: a file that did not arrive through an upload is refused', is_wp_error( Goo_Uploads::store( $fake, array( 'allowedExtensions' => array( 'pdf' ) ), 1 ) ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
