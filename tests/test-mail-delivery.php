<?php
/**
 * Sending the notification through the real `wp_mail`: both parts of the mail,
 * the cron event, a failure and its notice, the test button, and a report with
 * quotes and backslashes on its way through storage.
 *
 * No mail leaves the machine. The mailer WordPress uses is replaced with one
 * that keeps the finished message instead of sending it.
 *
 * It writes the `bugbottle_settings` option and stores a report, so run it
 * against a scratch install, never a live site. Both are put back at the end.
 *
 * Usage, from a WordPress install with the plugin active:
 *
 *   wp eval-file /path/to/bugbottle-wordpress/tests/test-mail-delivery.php
 *
 * @package Bugbottle
 */

// No `declare( strict_types=1 )`, for the reason `test-rest-signature.php` gives.

use Bugbottle\Admin;
use Bugbottle\Email;
use Bugbottle\Settings;
use Bugbottle\Storage;

if ( ! class_exists( Email::class ) ) {
	echo "The Bugbottle plugin is not active in this install.\n";
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';

/** Keeps the last message, or fails with a reason, but never sends. */
final class BB_Mailer extends PHPMailer\PHPMailer\PHPMailer {

	public static string $sent = '';
	public static string $fail = '';

	public function postSend() {
		if ( '' !== self::$fail ) {
			throw new PHPMailer\PHPMailer\Exception( self::$fail );
		}
		self::$sent = $this->getSentMIMEMessage();
		return true;
	}
}

/** Thrown instead of redirecting, so the handler does not end the test. */
final class BB_Redirect extends Exception {}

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

/** Presses the test button and returns where it redirects to. */
function bb_press_test_button(): string {
	$_REQUEST['_wpnonce'] = wp_create_nonce( 'bugbottle_test_mail' );
	try {
		do_action( 'admin_post_bugbottle_test_mail' );
	} catch ( BB_Redirect $e ) {
		return $e->getMessage();
	}
	return 'no redirect';
}

/** The notice as printed on an admin screen. */
function bb_notice( string $screen ): string {
	set_current_screen( $screen );
	ob_start();
	Admin::render_mail_failure();
	return (string) ob_get_clean();
}

$previous = get_option( Settings::OPTION );
$settings = array_merge(
	Settings::defaults(),
	array(
		'allow_anonymous' => true,
		'email_recipient' => 'dev@example.test',
		'email_on_submit' => true,
	)
);
update_option( Settings::OPTION, $settings );
Email::forget_failure();

$GLOBALS['phpmailer'] = new BB_Mailer( true );
add_filter( 'wp_mail_from', static fn(): string => 'wordpress@example.test' );
add_filter( 'pre_http_request', static fn(): array => array( 'response' => array( 'code' => 200 ) ) );

// Another test file may just have used the allowance up.
add_filter( 'bugbottle_rate_limit', '__return_zero' );

// A report over the route: answered first, mailed by the event.
$request = new WP_REST_Request( 'POST', '/bugbottle/v1/report' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( (string) wp_json_encode( array( 'type' => 'bug', 'message' => 'Broken <script>alert(1)</script>' ) ) );
$response = rest_do_request( $request );
$report   = (int) ( $response->get_data()['id'] ?? 0 );

bb_check( 'the report is accepted', 201, $response->get_status() );
bb_check( 'nothing is mailed before the answer', '', BB_Mailer::$sent );
bb_check( 'a cron event is waiting', true, is_int( wp_next_scheduled( Email::EVENT, array( $report ) ) ) );

wp_unschedule_event( (int) wp_next_scheduled( Email::EVENT, array( $report ) ), Email::EVENT, array( $report ) );
do_action_ref_array( Email::EVENT, array( $report ) );
bb_check( 'the event sends both parts', 1, preg_match( '~multipart/alternative.*text/plain.*text/html~s', BB_Mailer::$sent ) );

// WordPress strips a level of backslashes from what it stores. Losing the ones
// in the JSON made it invalid, and every console line went with it.
$typed    = 'C:\new\"file" and \\\\server';
$original = array(
	'type'        => 'bug',
	'message'     => $typed,
	'contact'     => 'DOMAIN\tom',
	'context'     => array( 'url' => 'https://example.test/?q="a"', 'userAgent' => $typed ),
	'console'     => array( array( 'level' => 'error', 'ts' => '', 'message' => "Unexpected token \"<\" at æ\n" . $typed ) ),
	'elements'    => array( array( 'selector' => 'a[title="x"]', 'tag' => 'a', 'text' => $typed ) ),
	'breadcrumbs' => array( array( 'kind' => 'click', 'ts' => '', 'target' => 'a[title="x"]', 'text' => $typed ) ),
	'network'     => array( array( 'method' => 'GET', 'url' => $typed, 'status' => 500 ) ),
	'perf'        => array( 'note' => $typed ),
	'storage'     => array( 'cookies' => array( $typed ) ),
	'notes'       => array( $typed ),
	'extra'       => array( 'version' => $typed ),
);
$quoted   = (int) Storage::insert( $original );
$stored   = Storage::to_report( get_post( $quoted ) );
foreach ( $original as $field => $value ) {
	bb_check( "quotes and backslashes survive storage: $field", $value, $stored[ $field ] );
}
Email::send_report( $quoted );
bb_check( 'and the console is in the mail', true, str_contains( $GLOBALS['phpmailer']->Body, 'Unexpected token' ) );
wp_delete_post( $quoted, true );

// A failure is kept with its reason and shown where somebody will see it.
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
BB_Mailer::$fail = 'SMTP Error: Could not authenticate. <script>alert(1)</script>';
bb_check( 'a refused mail is reported as not sent', false, Email::send_report( $report ) );
$notice = bb_notice( 'dashboard' );
bb_check( 'the notice gives the reason', true, str_contains( $notice, 'SMTP Error: Could not authenticate.' ) );
bb_check( 'escaped', false, str_contains( $notice, '<script' ) );
bb_check( 'it is on the plugin\'s own screens too', true, str_contains( bb_notice( 'toplevel_page_bugbottle' ), 'SMTP Error' ) );
bb_check( 'and not on any other', '', bb_notice( 'edit-post' ) );

// The button.
$throw = static function ( string $location ): string {
	throw new BB_Redirect( $location );
};
add_filter( 'wp_redirect', $throw, 0 ); // Ahead of the warning wp-cli prints.
Email::forget_failure();
bb_check( 'a failed test mail claims nothing in the address', false, str_contains( bb_press_test_button(), 'message=' ) );
bb_check( 'and leaves the reason for the notice', BB_Mailer::$fail, Email::failure()['reason'] ?? null );
BB_Mailer::$fail = '';
BB_Mailer::$sent = '';
bb_check( 'a test mail that is sent says so', true, str_contains( bb_press_test_button(), 'message=test-mail-sent' ) );
bb_check( 'it went to the saved address', 1, preg_match( '~^To: dev@example\.test\r?$~m', BB_Mailer::$sent ) );
bb_check( 'and the failure is forgotten', null, Email::failure() );
remove_filter( 'wp_redirect', $throw, 0 );

// Turning the mail off is another way to deal with a failure.
update_option( Email::FAILURE_OPTION, array( 'time' => time(), 'reason' => 'x' ) );
update_option( Settings::OPTION, array_merge( $settings, array( 'email_on_submit' => false ) ) );
bb_check( 'changed settings clear the notice', null, Email::failure() );

// Nothing is left waiting for a plugin that is not there.
wp_schedule_single_event( time() + HOUR_IN_SECONDS, Email::EVENT, array( $report ) );
Bugbottle\deactivate();
bb_check( 'deactivating drops a waiting mail', false, wp_next_scheduled( Email::EVENT, array( $report ) ) );

wp_delete_post( $report, true );
if ( false === $previous ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $previous );
}

$tally = bb_check();
echo "\n{$tally['total']} checks, {$tally['failures']} failed\n";
exit( $tally['failures'] > 0 ? 1 : 0 );
