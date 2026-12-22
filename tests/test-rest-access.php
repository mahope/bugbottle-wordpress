<?php
/**
 * Who sees the panel, what the page sends, and how many reports one reporter
 * may send, against a real WordPress.
 *
 * Three things here only go wrong in a real install. A page cache serves an
 * anonymous page long after a nonce in it has expired, and WordPress refuses an
 * expired nonce even from somebody who is not logged in. WordPress drops
 * `defer` from a script with an inline script after it. And WordPress calls a
 * permission callback again after the response is made, so a rate limit counted
 * there is counted twice.
 *
 * It writes the `bugbottle_settings` option, creates users and stores reports,
 * so run it against a scratch install, never a live site. The option is
 * restored, and the users it made and their reports are deleted, at the end;
 * the anonymous reports are left.
 *
 * Usage, from a WordPress install with the plugin active:
 *
 *   wp eval-file /path/to/bugbottle-wordpress/tests/test-rest-access.php
 *
 * @package Bugbottle
 */

// No `declare( strict_types=1 )`, for the reason `test-rest-signature.php` gives.

use Bugbottle\Assets;
use Bugbottle\Rest;
use Bugbottle\Settings;
use Bugbottle\Storage;

if ( ! class_exists( Assets::class ) ) {
	echo "The Bugbottle plugin is not active in this install.\n";
	exit( 1 );
}

/**
 * Counts one check and says how it went. Called with no arguments it returns
 * the tally instead.
 *
 * @param mixed $expected Expected value.
 * @param mixed $actual   Actual value.
 * @return array{total: int, failures: int}
 */
function bb_check( string $name = '', $expected = null, $actual = null ): array {
	static $total    = 0;
	static $failures = 0;

	if ( '' !== $name ) {
		++$total;
		if ( $expected === $actual ) {
			echo "pass  $name\n";
		} else {
			++$failures;
			echo "FAIL  $name\n";
			echo '        expected: ' . var_export( $expected, true ) . "\n";
			echo '        actual:   ' . var_export( $actual, true ) . "\n";
		}
	}

	return array(
		'total'    => $total,
		'failures' => $failures,
	);
}

/**
 * The defaults with a few settings changed.
 *
 * @param array<string, mixed> $changes Settings to change.
 */
function bb_configure( array $changes ): void {
	update_option( Settings::OPTION, array_merge( Settings::defaults(), $changes ) );
}

/** The script tags the front end would print for this user. */
function bb_page( int $user_id ): string {
	wp_set_current_user( $user_id );
	$GLOBALS['wp_scripts'] = new WP_Scripts();
	Assets::enqueue();
	ob_start();
	wp_scripts()->do_items( false, 1 );
	wp_scripts()->do_items();
	return (string) ob_get_clean();
}

/** The nonce in a printed page, or null when it carries none. */
function bb_page_nonce( string $page ): ?string {
	return 1 === preg_match( '/"nonce":"([^"]*)"/', $page, $match ) ? $match[1] : null;
}

/** The nonce a page rendered 48 hours ago got: four ticks of twelve hours back. */
function bb_old_nonce(): string {
	return substr( wp_hash( ( wp_nonce_tick( 'wp_rest' ) - 4 ) . '|wp_rest|0|', 'nonce' ), -12, 10 );
}

/**
 * Posts a report the way `WP_REST_Server::serve_request()` handles one:
 * authentication first, then the route, then the filters on the response.
 */
function bb_post( ?string $nonce = null, string $message = 'A report' ): WP_REST_Response {
	unset( $_SERVER['HTTP_X_WP_NONCE'] );
	if ( null !== $nonce ) {
		$_SERVER['HTTP_X_WP_NONCE'] = $nonce;
	}
	$server  = rest_get_server();
	$allowed = $server->check_authentication();
	unset( $_SERVER['HTTP_X_WP_NONCE'] );
	if ( is_wp_error( $allowed ) ) {
		return rest_convert_error_to_response( $allowed );
	}

	$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/report' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body(
		(string) wp_json_encode(
			array(
				'type'    => 'bug',
				'message' => $message,
			)
		)
	);
	return apply_filters( 'rest_post_dispatch', rest_ensure_response( $server->dispatch( $request ) ), $server, $request );
}

/**
 * Posts several reports and returns the status codes.
 *
 * @return int[]
 */
function bb_post_many( int $times, string $message = 'A report' ): array {
	$codes = array();
	for ( $i = 0; $i < $times; $i++ ) {
		$codes[] = bb_post( null, $message )->get_status();
	}
	return $codes;
}

/**
 * The ids of the reports one user has sent.
 *
 * @return int[]
 */
function bb_reports_by( int $user_id ): array {
	return get_posts(
		array(
			'post_type'   => Storage::POST_TYPE,
			'post_status' => 'any',
			'author'      => $user_id,
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
}

/** A new user with one role. */
function bb_user( string $role ): int {
	$name = 'bb_' . strtolower( wp_generate_password( 12, false ) );
	return (int) wp_insert_user(
		array(
			'user_login' => $name,
			'user_pass'  => wp_generate_password(),
			'user_email' => $name . '@example.test',
			'role'       => $role,
		)
	);
}

$bb_original = get_option( Settings::OPTION );
$bb_admin    = bb_user( 'administrator' );
$bb_reader   = bb_user( 'subscriber' );
$bb_other    = bb_user( 'subscriber' );

// An address of its own (TEST-NET-1), so the anonymous limit starts unused.
$_SERVER['REMOTE_ADDR'] = '192.0.2.' . wp_rand( 1, 254 );
$bb_ip_key              = 'bugbottle_rl_' . md5( $_SERVER['REMOTE_ADDR'] );
delete_transient( $bb_ip_key );

// --- the nonce ---------------------------------------------------------

bb_configure( array( 'allow_anonymous' => true ) );

$bb_page = bb_page( 0 );
bb_check( 'an anonymous page has the panel', true, str_contains( $bb_page, 'bugbottle.js' ) );
bb_check( 'an anonymous page carries no nonce', null, bb_page_nonce( $bb_page ) );
bb_check( 'a 48 hour old nonce would be refused', 403, bb_post( bb_old_nonce() )->get_status() );
bb_check( 'what a 48 hour old anonymous page sends is stored', 201, bb_post( null === bb_page_nonce( $bb_page ) ? null : bb_old_nonce() )->get_status() );

$bb_nonce = bb_page_nonce( bb_page( $bb_reader ) );
bb_check( 'a logged-in page carries a nonce that is valid for that user', 1, wp_verify_nonce( (string) $bb_nonce, 'wp_rest' ) );

// --- the scripts -------------------------------------------------------

bb_configure( array( 'screenshot' => true ) );
$bb_page = bb_page( $bb_reader );
preg_match_all( '#<script[^>]*/assets/([a-z-]+\.js)[^>]*>#', $bb_page, $bb_tags );
bb_check( 'the scripts are printed in the order they depend on each other', array( 'bugbottle.js', 'bugbottle-screenshot.js', 'mount.js' ), $bb_tags[1] );
bb_check( 'every one of them is deferred', 3, count( preg_grep( '/\sdefer(\s|=|>)/', $bb_tags[0] ) ) );

// --- the roles ---------------------------------------------------------

bb_configure( array( 'allow_anonymous' => true ) );
bb_check( 'with no role chosen a subscriber sees the panel', true, str_contains( bb_page( $bb_reader ), 'bugbottle' ) );

bb_configure(
	array(
		'allow_anonymous' => true,
		'roles'           => array( 'administrator' ),
	)
);
bb_check( 'with only administrators chosen an administrator sees it', true, str_contains( bb_page( $bb_admin ), 'bugbottle.js' ) );
bb_check( 'and a subscriber loads nothing at all', '', bb_page( $bb_reader ) );
bb_check( 'visitors who are not logged in are not affected by roles', true, str_contains( bb_page( 0 ), 'bugbottle.js' ) );

// --- the rate limit ----------------------------------------------------

bb_configure( array( 'allow_anonymous' => true ) );

wp_set_current_user( $bb_reader );
bb_check( 'ten reports from one user are accepted', array_fill( 0, 10, 201 ), bb_post_many( 10 ) );
$bb_refused = bb_post();
$bb_retry   = $bb_refused->get_headers()['Retry-After'] ?? '';
bb_check( 'the eleventh is refused with 429', 429, $bb_refused->get_status() );
bb_check( 'with the plugin error code', 'bugbottle_rate_limited', $bb_refused->get_data()['code'] ?? null );
bb_check( 'and a Retry-After inside the ten minutes', true, ctype_digit( $bb_retry ) && (int) $bb_retry > 0 && (int) $bb_retry <= 600 );
bb_check( 'nothing is stored for a refused report', 10, count( bb_reports_by( $bb_reader ) ) );

wp_set_current_user( $bb_other );
bb_check( 'another user has an allowance of their own', 201, bb_post()->get_status() );

// The window running out, without waiting for it.
wp_set_current_user( $bb_reader );
set_transient(
	'bugbottle_rl_user_' . $bb_reader,
	array(
		'count' => 10,
		'reset' => time() - 1,
	),
	60
);
bb_check( 'a user is let in again when the window is over', 201, bb_post()->get_status() );

wp_set_current_user( $bb_admin );
bb_check( 'reports the validator refuses are counted too', array_merge( array_fill( 0, 10, 400 ), array( 429 ) ), bb_post_many( 11, '' ) );

$bb_filter = static fn( int $limit, int $user_id ): int => $user_id > 0 ? 2 : $limit;
add_filter( 'bugbottle_rate_limit', $bb_filter, 10, 2 );
delete_transient( 'bugbottle_rl_user_' . $bb_other );
wp_set_current_user( $bb_other );
bb_check( 'the limit is filterable', array( 201, 201, 429 ), bb_post_many( 3 ) );
remove_filter( 'bugbottle_rate_limit', $bb_filter, 10 );

add_filter( 'bugbottle_rate_limit', '__return_zero' );
bb_check( 'and a limit of zero turns it off', array_fill( 0, 12, 201 ), bb_post_many( 12 ) );
remove_filter( 'bugbottle_rate_limit', '__return_zero' );

$bb_window = static fn(): int => 30;
add_filter( 'bugbottle_rate_window', $bb_window );
delete_transient( 'bugbottle_rl_user_' . $bb_other );
bb_post_many( 10 );
$bb_retry = (int) ( bb_post()->get_headers()['Retry-After'] ?? 0 );
bb_check( 'the window is filterable', true, $bb_retry > 0 && $bb_retry <= 30 );
remove_filter( 'bugbottle_rate_window', $bb_window );

// Simultaneous reports are counted one at a time. A second connection holds the
// lock here, the way a report that is being counted does.
global $wpdb;
$bb_lock     = 'bugbottle_' . md5( DB_NAME . '|' . $wpdb->prefix . '|bugbottle_rl_user_' . $bb_other );
$bb_other_db = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
delete_transient( 'bugbottle_rl_user_' . $bb_other );
bb_check( 'another connection can hold the lock', '1', $bb_other_db->get_var( $bb_other_db->prepare( 'SELECT GET_LOCK( %s, 0 )', $bb_lock ) ) );
$bb_blocked = bb_post();
bb_check( 'a report that cannot be counted is refused', 429, $bb_blocked->get_status() );
bb_check( 'and may be sent again after a second', '1', $bb_blocked->get_headers()['Retry-After'] ?? null );
$bb_other_db->query( $bb_other_db->prepare( 'SELECT RELEASE_LOCK( %s )', $bb_lock ) );
bb_check( 'a report is accepted once the lock is free', 201, bb_post()->get_status() );
bb_check( 'and lets go of the lock again', '1', $bb_other_db->get_var( $bb_other_db->prepare( 'SELECT IS_FREE_LOCK( %s )', $bb_lock ) ) );
$bb_other_db->close();

// The same for real: fifteen PHP processes, each a request of its own, let go at
// the same moment. Each waits a little after reading the count, so without the
// lock they would all have read it before the first had written it.
$bb_child   = <<<'PHP'
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
require $argv[1] . 'wp-load.php';
wp_set_current_user( (int) $argv[2] );
add_filter(
	'transient_bugbottle_rl_user_' . $argv[2],
	static function ( $value ) {
		usleep( 50000 );
		return $value;
	}
);
$request = new WP_REST_Request( 'POST', '/bugbottle/v1/report' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( '{"type":"bug","message":"At the same moment"}' );
rest_get_server();
echo "ready\n";
fgets( STDIN );
echo rest_do_request( $request )->get_status(), "\n";
PHP;
$bb_before  = count( bb_reports_by( $bb_other ) );
$bb_running = array();
delete_transient( 'bugbottle_rl_user_' . $bb_other );
for ( $bb_i = 0; $bb_i < 15; $bb_i++ ) {
	$bb_process = proc_open(
		array( PHP_BINARY, '-r', $bb_child, '--', ABSPATH, (string) $bb_other ),
		array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), STDERR ),
		$bb_pipes
	);
	if ( is_resource( $bb_process ) ) {
		$bb_running[] = array( $bb_process, $bb_pipes );
	}
}
$bb_ready = 0;
foreach ( $bb_running as list( , $bb_pipes ) ) {
	$bb_ready += "ready\n" === fgets( $bb_pipes[1] ) ? 1 : 0;
}
bb_check( 'fifteen processes are waiting to send a report', 15, $bb_ready );
foreach ( $bb_running as list( , $bb_pipes ) ) {
	fwrite( $bb_pipes[0], "go\n" );
}
$bb_codes = array();
foreach ( $bb_running as list( $bb_process, $bb_pipes ) ) {
	$bb_codes[] = (int) fgets( $bb_pipes[1] );
	fclose( $bb_pipes[0] );
	fclose( $bb_pipes[1] );
	proc_close( $bb_process );
}
sort( $bb_codes );
bb_check( 'of fifteen simultaneous reports ten are accepted', array_merge( array_fill( 0, 10, 201 ), array_fill( 0, 5, 429 ) ), $bb_codes );
wp_cache_flush();
bb_check( 'and ten are stored', 10, count( bb_reports_by( $bb_other ) ) - $bb_before );

// Version 1.0.0 counted in the permission callback, which made this five.
delete_transient( $bb_ip_key );
wp_set_current_user( 0 );
bb_check( 'an anonymous address gets ten reports, not five', array_merge( array_fill( 0, 10, 201 ), array( 429 ) ), bb_post_many( 11 ) );
$bb_retry = (int) ( bb_post()->get_headers()['Retry-After'] ?? 0 );
bb_check( 'and is told to come back within the hour', true, $bb_retry > 600 && $bb_retry <= 3600 );

// -----------------------------------------------------------------------

delete_transient( $bb_ip_key );
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( array( $bb_admin, $bb_reader, $bb_other ) as $bb_id ) {
	delete_transient( 'bugbottle_rl_user_' . $bb_id );
	foreach ( bb_reports_by( $bb_id ) as $bb_report ) {
		wp_delete_post( $bb_report, true );
	}
	wp_delete_user( $bb_id );
}
if ( false === $bb_original ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $bb_original );
}

$bb_tally = bb_check();
echo "\n{$bb_tally['total']} checks, {$bb_tally['failures']} failed\n";
if ( $bb_tally['failures'] > 0 ) {
	exit( 1 );
}
