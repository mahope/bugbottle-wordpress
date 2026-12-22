<?php
/**
 * The notification email, without a WordPress install: the plain-text part, the
 * HTML part and when it is sent. What needs a real WordPress is in
 * `test-mail-delivery.php`.
 *
 * The first fact under test is the one that was wrong until issue #5: the email
 * must carry no link to the screenshot route. That route wants
 * `manage_options` through a cookie session plus a REST nonce, neither of
 * which an inbox has, so a raw URL in an email answered 401 for every
 * recipient. What is left is the "In admin" link, which has always worked, and
 * which must resolve to the report's own detail screen rather than to the list.
 *
 * Since 0.5.0 the same file also pins the `Reply-To`: a report whose contact
 * line looks like an email address is sent with it as the reply address, and
 * one whose contact line is a phone number is not, because Reply-To takes an
 * address or nothing.
 *
 * Usage: php tests/test-email.php
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/** The post row and its meta, rewritten per case by `send()` below. */
$GLOBALS['bb_meta'] = array();
/** What `wp_mail` was handed, or null when it was never called. */
$GLOBALS['bb_mail'] = null;
/** The message of the report. */
$GLOBALS['bb_message'] = 'The save button does nothing';

/** The site name as WordPress stores it, with its entities encoded. */
$GLOBALS['bb_site'] = 'Example Site';
/** Callbacks by hook name, so `phpmailer_init` can be fired from `wp_mail`. */
$GLOBALS['bb_hooks'] = array();
/** The configured recipient. */
$GLOBALS['bb_recipient'] = 'dev@example.test';
/** The cron events scheduled, and what scheduling one answers. */
$GLOBALS['bb_events']      = array();
$GLOBALS['bb_can_schedule'] = true;
/** What happened, in order: "finish" and "mail". */
$GLOBALS['bb_order'] = array();

/**
 * WordPress is not loaded, so `WP_Post` is only the three fields `Storage`
 * and `Email` read off it.
 */
class WP_Post {

	public int $ID           = 0;
	public string $post_type = 'bugbottle_report';
	public string $post_content = '';
}

/**
 * @param mixed $default_value Value returned for any option.
 * @return mixed
 */
function get_option( string $option, $default_value = false ) {
	return array( 'email_recipient' => $GLOBALS['bb_recipient'] );
}
function is_email( string $value ): bool {
	return false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
}
function get_post( int $post_id ): ?WP_Post {
	$post               = new WP_Post();
	$post->ID           = $post_id;
	$post->post_content = $GLOBALS['bb_message'];
	return $post;
}
/**
 * @return mixed
 */
function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
	return $GLOBALS['bb_meta'][ $key ] ?? '';
}
function get_bloginfo( string $show = '' ): string {
	return $GLOBALS['bb_site'];
}
function admin_url( string $path = '' ): string {
	return 'https://example.test/wp-admin/' . $path;
}
/**
 * @return false
 */
function get_userdata( int $user_id ) {
	return false;
}
function __( string $text, string $domain = 'default' ): string {
	return $text;
}
function wp_specialchars_decode( string $text, int $flags = ENT_NOQUOTES ): string {
	return htmlspecialchars_decode( $text, $flags );
}
function get_locale(): string {
	return 'en_US';
}
function switch_to_locale( string $locale ): bool {
	return false;
}
function add_action( string $hook, callable $callback, int $priority = 10 ): void {
	$GLOBALS['bb_hooks'][ $hook ][] = $callback;
}
function remove_action( string $hook, callable $callback ): void {
	$GLOBALS['bb_hooks'][ $hook ] = array_filter(
		$GLOBALS['bb_hooks'][ $hook ],
		static fn( $added ) => $added !== $callback
	);
}
function delete_option( string $option ): bool {
	return true;
}
function wp_schedule_single_event( int $time, string $hook, array $args ): bool {
	if ( $GLOBALS['bb_can_schedule'] ) {
		$GLOBALS['bb_events'][] = array( $hook, $args );
	}
	return $GLOBALS['bb_can_schedule'];
}
function spawn_cron(): void {
	$GLOBALS['bb_events'][] = 'spawned';
}
/**
 * @param string|string[] $to Recipient.
 */
function wp_mail( $to, string $subject, string $message, $headers = array() ): bool {
	$mailer = (object) array( 'AltBody' => '' );
	foreach ( $GLOBALS['bb_hooks']['phpmailer_init'] ?? array() as $callback ) {
		$callback( $mailer );
	}
	$GLOBALS['bb_order'][] = 'mail';
	$GLOBALS['bb_mail']    = array(
		'to'      => $to,
		'subject' => $subject,
		'html'    => $message,
		'body'    => $mailer->AltBody,
		'headers' => $headers,
	);
	return true;
}

require_once __DIR__ . '/../includes/class-validator.php';
require_once __DIR__ . '/../includes/class-markdown.php';
require_once __DIR__ . '/../includes/class-settings.php';
require_once __DIR__ . '/../includes/class-storage.php';
require_once __DIR__ . '/../includes/class-email.php';
require_once __DIR__ . '/../includes/class-email-template.php';

use Bugbottle\Email;
use Bugbottle\Storage;

$failures = 0;
$total    = 0;

/**
 * @param mixed $expected Expected value.
 * @param mixed $actual   Actual value.
 */
function check( string $name, $expected, $actual ): void {
	global $failures, $total;
	++$total;
	if ( $expected === $actual ) {
		echo "pass  $name\n";
		return;
	}
	++$failures;
	echo "FAIL  $name\n";
	echo '        expected: ' . var_export( $expected, true ) . "\n";
	echo '        actual:   ' . var_export( $actual, true ) . "\n";
}

/**
 * Sends report 42, with or without a stored screenshot and with whatever
 * contact line the case wants, and returns the plain-text part.
 */
function send( bool $with_screenshot, string $contact = '' ): string {
	$GLOBALS['bb_meta'] = array(
		Storage::META_TYPE       => 'bug',
		Storage::META_CONTEXT    => '{"url":"/checkout","viewport":"1280x720","userAgent":"Mozilla/5.0"}',
		Storage::META_REPORTER   => '0',
		Storage::META_CONTACT    => $contact,
		Storage::META_SCREENSHOT => $with_screenshot ? 'a3f9c1d2e4b5.png' : '',
	);
	$GLOBALS['bb_mail'] = null;
	Email::send_report( 42 );
	$mail = $GLOBALS['bb_mail'];
	return is_array( $mail ) ? (string) $mail['body'] : '';
}

/** The headers the last `send()` produced, without the one every mail has. */
function sent_headers(): array {
	$mail = $GLOBALS['bb_mail'];
	return is_array( $mail ) ? array_values( array_diff( $mail['headers'], array( 'Content-Type: text/html; charset=UTF-8' ) ) ) : array();
}

/** The HTML part of the last `send()`. */
function sent_html(): string {
	$mail = $GLOBALS['bb_mail'];
	return is_array( $mail ) ? (string) $mail['html'] : '';
}

$with = send( true );

// The link that always answered 401. The route is `/screenshot/<id>` under the
// plugin's REST namespace; neither half of it may appear anywhere in the body.
check( 'the body carries no screenshot route', false, str_contains( $with, '/screenshot/' ) );
check( 'the body carries no REST URL at all', false, str_contains( $with, 'wp-json' ) );
check( 'the body carries no nonce', false, str_contains( $with, '_wpnonce' ) );

// What replaced it: the picture is named, but only as something to open in
// wp-admin behind the capability that guards it.
check(
	'a stored screenshot is named without a link',
	true,
	str_contains( $with, '| Screenshot | attached, in admin |' )
);

// The link that has always worked, and the reason the raw one is not missed.
check(
	'the admin link resolves to this report\'s detail screen',
	true,
	str_contains( $with, '| In admin | https://example.test/wp-admin/admin.php?page=bugbottle&report=42 |' )
);

$without = send( false );

check( 'a report without a picture says nothing about one', false, str_contains( $without, 'Screenshot' ) );
check( 'and still links the detail screen', true, str_contains( $without, 'page=bugbottle&report=42' ) );
check( 'and still carries no REST URL', false, str_contains( $without, 'wp-json' ) );

// The rest of the plain-text part is unchanged: it is the Markdown rendering, and the
// message is the part that matters.
check( 'the message survives', true, str_contains( $without, 'The save button does nothing' ) );
check( 'the site is a fact', true, str_contains( $without, '| Site | Example Site |' ) );
check( 'an anonymous reporter is named as one', true, str_contains( $without, '| Reporter | Not logged in |' ) );

$mail = $GLOBALS['bb_mail'];
check(
	'the subject carries the site and the title',
	'[Example Site] Bug: The save button does nothing',
	is_array( $mail ) ? (string) $mail['subject'] : ''
);
check( 'and it went to the configured recipient', 'dev@example.test', is_array( $mail ) ? $mail['to'] : '' );

// The contact line, and the Reply-To that follows from it. A reply to the
// notification should reach the person who wrote the report — but only when
// what they typed is plausibly an address, because a malformed Reply-To is a
// broken header and the line is in the body either way.
$reachable = send( false, '  anna@example.test  ' );
check( 'the contact line is a fact in the body', true, str_contains( $reachable, '| Contact | anna@example.test |' ) );
check( 'and it is the row under the type', true, str_contains( $reachable, "| Type | Bug |\n| Contact | anna@example.test |" ) );
check( 'an address becomes the Reply-To', array( 'Reply-To: anna@example.test' ), sent_headers() );

$phone = send( false, 'ring me on 12345678' );
check( 'a phone number is still a fact in the body', true, str_contains( $phone, '| Contact | ring me on 12345678 |' ) );
check( 'but it is never a Reply-To', array(), sent_headers() );

// Header injection. `Validator::contact` strips null bytes but not newlines,
// because it is a byte-for-byte port of the library's `normaliseContact` and
// that is what the library does. What keeps a second header out of the mail is
// `looks_like_email`: every one of its character classes excludes whitespace,
// so a line carrying a CR or an LF cannot match and never becomes a Reply-To.
$injected = send( false, "anna@example.test" . chr( 13 ) . chr( 10 ) . 'Bcc: eve@example.test' );
check( 'a contact line carrying a newline sets no header', array(), sent_headers() );
// The line is still data, so the body carries it — as one table row. What must
// not happen is the newline surviving into the rendering, where it would break
// the table and read as something the mail said rather than something the
// reporter typed. `Markdown::cell` collapses it.
check(
	'and the newline does not survive into the body',
	true,
	str_contains( $injected, '| Contact | anna@example.test Bcc: eve@example.test |' )
);

// A contact line of exactly "0" — an extension, a room number — is a real
// answer and must not be treated as no answer. `empty( '0' )` is true in PHP,
// so this is a trap the whole feature has to step around, and `Storage::insert`
// once fell into it.
$zero = send( false, '0' );
check( 'a contact line of "0" is still a fact', true, str_contains( $zero, '| Contact | 0 |' ) );
check( 'and it is not an address, so no Reply-To', array(), sent_headers() );

$none = send( false );
check( 'no contact line, no Contact row', false, str_contains( $none, '| Contact |' ) );
check( 'no contact line, no Reply-To', array(), sent_headers() );

// The HTML part.
$html = sent_html();
check( 'the mail is sent as HTML', true, in_array( 'Content-Type: text/html; charset=UTF-8', $GLOBALS['bb_mail']['headers'], true ) );
check( 'the preheader is the message, before anything else in the body', 1, preg_match( '~<body[^>]*>\s*<div style="display:none[^"]*">The save button does nothing~', $html ) );
check( 'the button opens the report', 1, preg_match( '~<a href="https://example\.test/wp-admin/admin\.php\?page=bugbottle&amp;report=42"[^>]*>Open the report</a>~', $html ) );
check( 'and so does the one Outlook draws', 1, preg_match( '~<v:roundrect[^>]* href="https://example\.test/wp-admin/admin\.php\?page=bugbottle&amp;report=42"~', $html ) );
check( 'there is a dark mode', true, str_contains( $html, '@media (prefers-color-scheme:dark)' ) );
check( 'nothing is loaded from anywhere', 0, preg_match( '~<img|<link|url\(|@import|<script~i', $html ) );
check( 'the hooks are taken off again', array(), array_filter( $GLOBALS['bb_hooks'] ) );

// Every string a stranger can write, with markup in it.
$evil                  = '<script>alert(1)</script>"\'><img src=x onerror=alert(2)>';
$GLOBALS['bb_message'] = "$evil\n$evil &lt;b&gt;";
$GLOBALS['bb_site']    = 'Tom &amp; Co';
$GLOBALS['bb_meta']    = array(
	Storage::META_TYPE        => 'bug',
	Storage::META_REPORTER    => '0',
	Storage::META_CONTACT     => $evil,
	Storage::META_CONTEXT     => json_encode( array_fill_keys( array( 'url', 'viewport', 'userAgent', 'screen', 'language', 'timezone', 'connection' ), $evil ) ),
	Storage::META_CONSOLE     => json_encode( array( array( 'level' => 'error', 'ts' => '2026-12-22T20:00:00.000Z', 'message' => $evil, 'stack' => array( array( 'fn' => $evil, 'file' => $evil, 'line' => 1, 'col' => 2 ) ) ) ) ),
	Storage::META_ELEMENTS    => json_encode( array( array( 'selector' => $evil, 'tag' => 'a', 'text' => $evil, 'attributes' => array( 'title' => $evil ), 'rect' => array( 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4 ) ) ) ),
	Storage::META_BREADCRUMBS => json_encode( array( array( 'kind' => 'click', 'ts' => '2026-12-22T20:00:00.000Z', 'target' => $evil, 'text' => $evil ) ) ),
	Storage::META_NETWORK     => json_encode( array( array( 'ts' => '2026-12-22T20:00:00.000Z', 'method' => 'GET', 'url' => $evil, 'status' => 500, 'ms' => 1 ) ) ),
	Storage::META_STORAGE     => json_encode( array( 'local' => array( array( 'key' => $evil, 'length' => 1 ) ), 'session' => array(), 'cookies' => array( $evil ) ) ),
	Storage::META_NOTES       => json_encode( array( $evil ) ),
);
Email::send_report( 42 );
$html = sent_html();
check( 'no section is missing', array( 'Environment', 'Notes', 'Element pointed at', 'Console', 'What happened before', 'Requests', 'Storage' ), preg_match_all( '~<h2[^>]*>([^<]+)</h2>~', $html, $found ) ? $found[1] : array() );
check( 'a <script> stays text everywhere', 0, preg_match( '~<script|<img~i', $html ) );
check( 'and is there to be read', true, substr_count( $html, '&lt;script&gt;alert(1)&lt;/script&gt;' ) > 15 );
$dom = new DOMDocument();
@$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
$handlers = ( new DOMXPath( $dom ) )->query( '//@*[starts-with(name(), "on")]' );
check( 'no quote gets out of an attribute', 0, $handlers->length );
check( 'an entity somebody typed is shown as typed', true, str_contains( $html, '&amp;lt;b&amp;gt;' ) );
check( 'the site name is not encoded twice', true, str_contains( $html, 'A report from Tom &amp; Co<' ) );
check( 'nor at all in the subject', true, str_starts_with( $GLOBALS['bb_mail']['subject'], '[Tom & Co] ' ) );

// The largest report the validators let through stays under Gmail's limit.
$quotes                = str_repeat( '"', 5000 );
$GLOBALS['bb_message'] = $quotes;
$GLOBALS['bb_meta'][ Storage::META_CONSOLE ]     = json_encode( array_fill( 0, 100, array( 'level' => 'error', 'ts' => '', 'message' => $quotes ) ) );
$GLOBALS['bb_meta'][ Storage::META_BREADCRUMBS ] = json_encode( array_fill( 0, 100, array( 'kind' => 'click', 'ts' => '', 'target' => $quotes, 'text' => $quotes ) ) );
$GLOBALS['bb_meta'][ Storage::META_NETWORK ]     = json_encode( array_fill( 0, 100, array( 'ts' => '', 'method' => 'GET', 'url' => $quotes, 'status' => 0, 'error' => true, 'ms' => 1 ) ) );
Email::send_report( 42 );
check( 'the largest report is under 100,000 bytes', true, strlen( sent_html() ) <= 100000 );
check( 'and says how much of a list it shows', 1, preg_match( '~Console \(last \d+ of \d+\)~', sent_html() ) );

// With nobody to mail there is nothing to start cron for.
$GLOBALS['bb_recipient'] = '';
Email::queue_report( 42 );
check( 'without a recipient nothing is queued', array(), $GLOBALS['bb_events'] );
$GLOBALS['bb_recipient'] = 'dev@example.test';

// When it is sent. Without a way to close the connection it is a cron event.
$GLOBALS['bb_mail'] = null;
Email::queue_report( 42 );
check( 'the mail is left to a cron event, started at once', array( array( Email::EVENT, array( 42 ) ), 'spawned' ), $GLOBALS['bb_events'] );
check( 'and not sent while the reporter waits', null, $GLOBALS['bb_mail'] );

$GLOBALS['bb_can_schedule'] = false;
Email::queue_report( 42 );
check( 'an event that cannot be scheduled becomes a shutdown hook', 1, count( $GLOBALS['bb_hooks']['shutdown'] ?? array() ) );
$GLOBALS['bb_hooks']['shutdown'][0]();
check( 'which sends it', true, is_array( $GLOBALS['bb_mail'] ) );

// PHP-FPM has this function and the command line does not.
eval( 'function fastcgi_finish_request(): bool { $GLOBALS["bb_order"][] = "finish"; return true; }' );
$GLOBALS['bb_can_schedule'] = true;
$GLOBALS['bb_hooks']        = array();
$GLOBALS['bb_events']       = array();
$GLOBALS['bb_order']        = array();
Email::queue_report( 42 );
check( 'with PHP-FPM there is no cron event', array(), $GLOBALS['bb_events'] );
check( 'and nothing is sent yet', array(), $GLOBALS['bb_order'] );
$GLOBALS['bb_hooks']['shutdown'][0]();
check( 'the reporter is answered before the mail is sent', array( 'finish', 'mail' ), $GLOBALS['bb_order'] );

echo "\n$total checks, $failures failed\n";
exit( $failures > 0 ? 1 : 0 );
