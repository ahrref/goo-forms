<?php
/**
 * Spam and abuse protection: signed one-time form token, speed check, honeypot, rate limit.
 * No external service is contacted.
 *
 * @package GooForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spam protection.
 */
class Goo_Spam {

	const TOKEN_LIFE = 6 * HOUR_IN_SECONDS;

	/**
	 * Issue a token: "time.random.signature". The time is signed, so the speed check cannot be faked.
	 *
	 * @param int      $form_id Form id.
	 * @param int|null $ts      Keep an earlier start time (form shown again after an error).
	 */
	public static function token( int $form_id, ?int $ts = null ): string {
		$ts   = $ts ?? time();
		$rand = bin2hex( random_bytes( 8 ) );
		return $ts . '.' . $rand . '.' . Goo_Util::hmac( $form_id . '|' . $ts . '|' . $rand );
	}

	/**
	 * Check a token. Returns its start time, or 0 when it is invalid, expired or already used.
	 *
	 * @param string $token   Token.
	 * @param int    $form_id Form id.
	 * @param bool   $consume Mark it used (a token works once).
	 */
	public static function check_token( string $token, int $form_id, bool $consume = true ): int {
		$p = explode( '.', $token );
		if ( 3 !== count( $p ) || ! ctype_digit( $p[0] ) || ! preg_match( '/^[a-f0-9]{16}$/', $p[1] ) ) {
			return 0;
		}
		$ts = (int) $p[0];
		if ( ! hash_equals( Goo_Util::hmac( $form_id . '|' . $ts . '|' . $p[1] ), $p[2] ) || $ts > time() + 60 || $ts < time() - self::TOKEN_LIFE ) {
			return 0;
		}
		$key = 'goo_tk_' . substr( hash( 'sha256', $p[1] . $p[2] ), 0, 40 );
		if ( get_transient( $key ) ) {
			return 0; // Replay or double submit.
		}
		if ( $consume ) {
			set_transient( $key, 1, self::TOKEN_LIFE );
		}
		return $ts;
	}

	/**
	 * Count this attempt and say whether the visitor is still under the limit.
	 * The key is a keyed hash of the IP, so no address is stored.
	 *
	 * @param int $form_id Form id.
	 */
	public static function rate_ok( int $form_id ): bool {
		$s     = Goo_Util::settings();
		$limit = (int) $s['rate_limit'];
		if ( $limit < 1 ) {
			return true;
		}
		$key   = 'goo_rl_' . substr( Goo_Util::hmac( Goo_Util::ip() . '|' . $form_id ), 0, 40 );
		$state = get_transient( $key );
		$state = is_array( $state ) && isset( $state['n'], $state['until'] ) && $state['until'] > time() ? $state : array(
			'n'     => 0,
			'until' => time() + max( 60, (int) $s['rate_window'] ),
		);
		++$state['n'];
		set_transient( $key, $state, max( 1, $state['until'] - time() ) );
		return $state['n'] <= $limit;
	}
}
