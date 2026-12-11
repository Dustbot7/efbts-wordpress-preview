<?php
/**
 * One-time email codes, shared by the Vote (one ranking per verified email) and the Team office sign-in.
 *
 * Codes are 6 digits, stored only as a salted hash, valid for 15 minutes, 5 tries each, and rate limited
 * per email address and per network address.
 *
 * PREVIEW MODE — the code is ALSO shown on screen. It is on only when one of these is true:
 *   - wp-config.php has  define( 'EFBTS_SHOW_CODES', true );
 *   - wp_get_environment_type() is 'local' or 'development'
 *   - the site is running inside WordPress Playground (the throwaway browser preview)
 * On normal hosting (environment type "production", the WordPress default) it is OFF and codes are only emailed
 * with wp_mail(). Force it off anywhere with define( 'EFBTS_SHOW_CODES', false ).
 */
defined( 'ABSPATH' ) || exit;

function efbts_is_playground() {
	$sw = isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';
	if ( false !== stripos( $sw, 'PHP.wasm' ) || false !== stripos( $sw, 'playground' ) ) return true;
	if ( defined( 'PHP_OS_FAMILY' ) && false !== stripos( php_uname( 's' ), 'emscripten' ) ) return true;
	return (bool) get_option( 'efbts_is_playground' );
}

function efbts_preview_codes() {
	if ( defined( 'EFBTS_SHOW_CODES' ) ) return (bool) EFBTS_SHOW_CODES;
	if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) return true;
	return efbts_is_playground();
}

function efbts_code_key( $purpose, $email ) {
	return 'efbts_code_' . md5( $purpose . '|' . strtolower( trim( $email ) ) );
}

function efbts_rate_ok( $bucket, $limit, $window ) {
	$k = 'efbts_rl_' . md5( $bucket );
	$n = (int) get_transient( $k );
	if ( $n >= $limit ) return false;
	set_transient( $k, $n + 1, $window );
	return true;
}

/**
 * Create a code and email it. Returns array( 'ok' => bool, 'mailed' => bool, 'preview' => code|null, 'error' => string ).
 */
function efbts_send_code( $purpose, $email, $subject, $intro ) {
	$email = strtolower( trim( $email ) );
	if ( ! is_email( $email ) ) return array( 'ok' => false, 'error' => 'Enter a valid email address.' );
	if ( ! efbts_rate_ok( 'send|' . $purpose . '|' . $email, 5, HOUR_IN_SECONDS ) || ! efbts_rate_ok( 'sendip|' . efbts_client_ip(), 30, HOUR_IN_SECONDS ) ) {
		return array( 'ok' => false, 'error' => 'Too many codes were requested. Wait a few minutes and try again.' );
	}
	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	set_transient( efbts_code_key( $purpose, $email ), array( 'h' => wp_hash_password( $code ), 'tries' => 0, 'exp' => time() + 15 * MINUTE_IN_SECONDS ), 15 * MINUTE_IN_SECONDS );
	$body   = $intro . "\n\n" . 'Your code: ' . $code . "\n\n" . 'It works for 15 minutes. If you did not ask for it, you can ignore this email.' . "\n\n" . get_bloginfo( 'name' ) . "\n" . home_url( '/' );
	$mailed = (bool) wp_mail( $email, $subject, $body );
	$preview = efbts_preview_codes() ? $code : null;
	if ( ! $mailed && ! $preview ) {
		return array( 'ok' => false, 'error' => 'The code could not be emailed. Please try again later or contact info@efbts.ca.' );
	}
	return array( 'ok' => true, 'mailed' => $mailed, 'preview' => $preview );
}

/** Check a code. Single use. */
function efbts_check_code( $purpose, $email, $code ) {
	$key = efbts_code_key( $purpose, $email );
	$rec = get_transient( $key );
	$code = preg_replace( '/\D/', '', (string) $code );
	if ( ! is_array( $rec ) || $rec['exp'] < time() ) return 'That code has expired. Ask for a new one.';
	if ( $rec['tries'] >= 5 ) { delete_transient( $key ); return 'Too many wrong tries. Ask for a new code.'; }
	if ( 6 !== strlen( $code ) || ! wp_check_password( $code, $rec['h'] ) ) {
		$rec['tries']++;
		set_transient( $key, $rec, max( 60, $rec['exp'] - time() ) );
		return 'That code is not right. Check the email and try again.';
	}
	delete_transient( $key );
	return true;
}
