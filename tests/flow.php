<?php
/**
 * Real HTTP submissions against a running site: php tests/flow.php <base-url> <page-id> <form-id> <wp-cli command>
 *
 * @package GooForms
 */

// phpcs:disable -- test script.
list( , $base, $page, $form, $wp ) = $argv;
$url  = "$base/?page_id=$page";
$fail = 0;
function t( string $name, bool $ok, string $why = '' ): void {
	global $fail;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . ( ! $ok && '' !== $why ? '   [' . $why . ']' : '' ) . "\n";
}
/** Short, tag-free view of a response for failure messages. */
function brief( int $code, string $body ): string {
	preg_match_all( '/class="goo-(?:notice|field-error)[^>]*>(.*?)</s', $body, $m );
	return 'HTTP ' . $code . ' ' . implode( ' | ', array_map( 'trim', $m[1] ) );
}
function http( string $url, ?array $post = null, array $files = array() ): array {
	$c = curl_init( $url );
	curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => array( 'Referer: ' . $url ) ) );
	if ( null !== $post ) {
		foreach ( $files as $k => $f ) {
			$post[ $k ] = new CURLFile( $f[0], $f[1], $f[2] );
		}
		curl_setopt( $c, CURLOPT_POST, true );
		curl_setopt( $c, CURLOPT_POSTFIELDS, $files ? $post : http_build_query( $post ) );
	}
	$raw  = (string) curl_exec( $c );
	$code = (int) curl_getinfo( $c, CURLINFO_HTTP_CODE );
	$size = (int) curl_getinfo( $c, CURLINFO_HEADER_SIZE );
	curl_close( $c );
	preg_match( '/^Location:\s*(\S+)/mi', substr( $raw, 0, $size ), $m );
	return array( $code, substr( $raw, $size ), $m[1] ?? '' );
}
function token( string $html ): string {
	return preg_match( '/name="goo_token" value="([^"]+)"/', $html, $m ) ? $m[1] : '';
}
function wp( string $code ): string {
	global $wp;
	return trim( (string) shell_exec( $wp . ' eval ' . escapeshellarg( $code ) . ' 2>/dev/null' ) );
}
$count = static fn( string $status ) => (int) wp( "echo Goo_Entries::counts( $form )['$status'];" );

list( $code, $html ) = http( $url );
t( 'page shows the form', 200 === $code && false !== strpos( $html, 'goo-form-' . $form ) && '' !== token( $html ) );
t( 'form output has no PHP notices', ! preg_match( '/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $html ) );

list( $code, $body ) = http( $url, array( 'goo_form_id' => $form, 'goo_f' => array( '1' => 'x' ) ) );
t( 'no token: refused, nothing saved', 400 === $code && 0 === $count( 'active' ) );
list( $code ) = http( $url, array( 'goo_form_id' => $form, 'goo_token' => time() . '.' . str_repeat( 'a', 16 ) . '.' . str_repeat( 'b', 64 ), 'goo_f' => array( '1' => 'x' ) ) );
t( 'forged token: refused', 400 === $code && 0 === $count( 'active' ) );

$tk = token( $html );
list( $code, $body ) = http( $url, array( 'goo_form_id' => $form, 'goo_token' => $tk, 'goo_f' => array( '1' => '', '2' => 'not-an-email', '3' => 'zzz' ) ) );
t( 'invalid values: 422 with field errors, nothing saved', 422 === $code && 3 === substr_count( $body, 'goo-field-error' ) && 0 === $count( 'active' ) );
t( 'typed value shown again, escaped', false !== strpos( $body, 'value="not-an-email"' ) );

$tk  = token( $body );
$xss = 'Sara <script>alert(1)</script><b>X</b>';
list( $code, $b2, $loc ) = http( $url, array( 'goo_form_id' => $form, 'goo_token' => $tk, 'goo_f' => array( '1' => $xss, '2' => 'v@example.com', '3' => 'a', '5' => 'smuggled' ) ) );
t( 'valid submission: saved once, then redirected (303)', 303 === $code && false !== strpos( $loc, 'goo_done=' ) && 1 === $count( 'active' ), brief( $code, $b2 ) . ' active=' . $count( 'active' ) );
list( $code, $done ) = http( html_entity_decode( $loc ) );
t( 'confirmation shown after the redirect', 200 === $code && false !== strpos( $done, 'goo-success' ), 'HTTP ' . $code . ' ' . $loc );
list( , $again ) = http( html_entity_decode( $loc ) );
t( 'confirmation ticket works once', false === strpos( $again, 'goo-success' ) );
list( $code, $b3 ) = http( $url, array( 'goo_form_id' => $form, 'goo_token' => $tk, 'goo_f' => array( '1' => 'again', '3' => 'a' ) ) );
t( 'same token again (double submit / replay): refused', 400 === $code && 1 === $count( 'active' ), brief( $code, $b3 ) );
t( 'field hidden by logic is not saved even when sent', 'none' === wp( "\$e = Goo_Entries::query( $form )['entries'][0]; echo \$e['values']['5'] ?? 'none';" ) );
$stored = wp( "\$e = Goo_Entries::query( $form )['entries'][0]; echo \$e['values']['1'];" );
t( 'markup is removed from a text answer before it is stored', false === strpos( $stored, '<' ) && 0 === strpos( $stored, 'Sara' ), $stored );

list( , $html ) = http( $url );
list( $code, $b4 ) = http( $url, array( 'goo_form_id' => $form, 'goo_token' => token( $html ), 'goo_hp_' . $form => 'bot', 'goo_f' => array( '1' => 'bot', '3' => 'a' ) ) );
t( 'honeypot filled: kept as spam, not as an entry', 303 === $code && 1 === $count( 'active' ) && 1 === $count( 'spam' ), brief( $code, $b4 ) . ' active=' . $count( 'active' ) . ' spam=' . $count( 'spam' ) );

/* Uploads */
$tmp = sys_get_temp_dir() . '/goo-up';
@mkdir( $tmp );
file_put_contents( "$tmp/shell.php", '<?php echo 1;' );
file_put_contents( "$tmp/fake.png", '<?php echo 1;' );
$img = imagecreatetruecolor( 8, 8 );
imagepng( $img, "$tmp/ok.png" );
$try = static function ( string $file, string $name, string $mime ) use ( $url, $form ) {
	list( , $h ) = http( $url );
	$r = http( $url, array( 'goo_form_id' => $form, 'goo_token' => token( $h ), 'goo_f[1]' => 'up', 'goo_f[3]' => 'a' ), array( 'goo_file_6' => array( $file, $mime, $name ) ) );
	$r[3] = brief( $r[0], $r[1] );
	return $r;
};
list( $code ) = $try( "$tmp/shell.php", 'shell.php', 'image/png' );
t( 'upload .php: refused', 422 === $code );
list( $code ) = $try( "$tmp/fake.png", 'fake.png', 'image/png' );
t( 'upload PHP code named .png: refused (content checked)', 422 === $code );
list( $code, , , $why ) = $try( "$tmp/ok.png", '../../evil.png', 'image/png' );
t( 'upload real image: accepted', 303 === $code && 2 === $count( 'active' ), $why . ' active=' . $count( 'active' ) );
$ref = wp( "\$e = Goo_Entries::query( $form )['entries'][0]; echo \$e['values']['6']['file'] ?? '';" );
t( 'stored under a random name inside the form folder', 1 === preg_match( '#^' . $form . '/[a-f0-9]{32}\.png$#', $ref ), $ref );
t( 'no PHP file anywhere in the upload folder except index.php', '' === wp( "\$d = Goo_Uploads::base_dir(); foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( \$d, FilesystemIterator::SKIP_DOTS ) ) as \$f ) { if ( 'php' === \$f->getExtension() && 'index.php' !== \$f->getFilename() ) { echo \$f; } }" ) );
list( , $body ) = http( "$base/wp-admin/admin-post.php?action=goo_forms_file&entry=1&field=6" );
t( 'file download without login: nothing served', false === strpos( $body, 'IHDR' ), 'bytes=' . strlen( $body ) );
list( , $body ) = http( "$base/wp-admin/admin-post.php?action=goo_forms_export&form=$form" );
t( 'export without login: nothing served', false === strpos( $body, 'v@example.com' ) );

/* Rate limit (set to 20 attempts per visitor and form by tests/run.sh) */
$codes = array();
for ( $i = 0; $i < 25; $i++ ) {
	$codes[] = http( $url, array( 'goo_form_id' => $form, 'goo_f' => array( '1' => 'x' ) ) )[0];
}
t( 'rate limit: attempts end in 429', 429 === end( $codes ) );

echo "\n" . ( $fail ? "$fail FAILED" : 'all passed' ) . "\n";
exit( $fail ? 1 : 0 );
