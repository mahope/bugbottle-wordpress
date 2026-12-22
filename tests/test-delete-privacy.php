<?php
/**
 * Deleting reports, the personal data tools, the test report and uninstall,
 * against a real WordPress and a real uploads directory.
 *
 * The part worth pinning is the file: a report that is gone from the list while
 * its picture is still on disk has not been deleted, whatever the screen says.
 *
 * It ends by running `uninstall.php`, which removes the settings and EVERY
 * report in the install, so run it against a scratch install, never a live site.
 *
 * Usage, from a WordPress install with the plugin active:
 *
 *   wp eval-file /path/to/bugbottle-wordpress/tests/test-delete-privacy.php
 *
 * @package Bugbottle
 */

// No `declare( strict_types=1 )`, for the reason `test-rest-signature.php` gives.

use Bugbottle\Admin;
use Bugbottle\Privacy;
use Bugbottle\Settings;
use Bugbottle\Storage;

if ( ! class_exists( Storage::class ) ) {
	echo "The Bugbottle plugin is not active in this install.\n";
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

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

/** Stores a report with a picture and returns its id. */
function bb_report( int $reporter = 0, ?string $contact = null, string $message = 'A report', array $extra = array( 'appVersion' => '7.1' ) ): int {
	return (int) Storage::insert(
		array(
			'type'        => 'bug',
			'message'     => $message,
			'contact'     => $contact,
			'context'     => array( 'url' => 'https://example.test/cart/' ),
			'console'     => array(),
			'elements'    => array(),
			'breadcrumbs' => array(),
			'reporter'    => $reporter,
			'extra'       => $extra,
			'screenshot'  => Storage::store_screenshot( "\x89PNG\r\n\x1a\n" ),
		)
	);
}

/** How many meta rows a post id has, straight from the table. */
function bb_meta_rows( int $id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d", $id ) );
}

/** Calls a handler that ends in a redirect or in `wp_die()`, and says which. */
function bb_outcome( callable $handler ): string {
	$redirect = static function ( $location ) {
		throw new RuntimeException( 'redirect ' . $location );
	};
	$die      = static fn() => static function ( $message ) {
		throw new RuntimeException( 'died' );
	};
	// Before wp-cli's own, which prints a backtrace.
	add_filter( 'wp_redirect', $redirect, 0 );
	add_filter( 'wp_die_handler', $die );
	try {
		$handler();
		return 'returned';
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	} finally {
		remove_filter( 'wp_redirect', $redirect, 0 );
		remove_filter( 'wp_die_handler', $die );
	}
}

/** What the reports screen prints. */
function bb_screen(): string {
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}

/** A new user with one role. */
function bb_user( string $role, string $email ): int {
	return (int) wp_insert_user(
		array(
			'user_login' => 'bb_' . strtolower( wp_generate_password( 12, false ) ),
			'user_pass'  => wp_generate_password(),
			'user_email' => $email,
			'role'       => $role,
		)
	);
}

$bb_tag      = strtolower( wp_generate_password( 8, false ) );
$bb_email    = "ann-$bb_tag@example.test";
$bb_admin    = bb_user( 'administrator', "admin-$bb_tag@example.test" );
$bb_reporter = bb_user( 'subscriber', $bb_email );
set_current_screen( 'toplevel_page_bugbottle' );
$_SERVER['HTTP_HOST'] ??= 'localhost';
wp_set_current_user( $bb_admin );

// --- deleting one report -------------------------------------------------

$bb_id   = bb_report();
$bb_path = (string) Storage::screenshot_path( $bb_id );
bb_check( 'the report has a picture on disk to begin with', true, is_file( $bb_path ) );
bb_check( 'and meta rows', true, bb_meta_rows( $bb_id ) > 0 );
bb_check( 'deleting it says so', true, Storage::delete( $bb_id ) );
clearstatcache();
bb_check( 'the picture is gone', false, file_exists( $bb_path ) );
bb_check( 'the post is gone', null, get_post( $bb_id ) );
bb_check( 'its meta is gone', 0, bb_meta_rows( $bb_id ) );

$bb_id   = bb_report();
$bb_path = (string) Storage::screenshot_path( $bb_id );
wp_delete_post( $bb_id, true );
clearstatcache();
bb_check( 'the picture goes when something else deletes the post', false, file_exists( $bb_path ) );

$bb_page = (int) wp_insert_post( array( 'post_title' => 'Not a report' ) );
bb_check( 'a post that is not a report is refused', false, Storage::delete( $bb_page ) );
bb_check( 'and still there', true, get_post( $bb_page ) instanceof WP_Post );

// A file that cannot be removed. `wp_delete_file` is the filter that names the
// file to delete, and an empty name deletes nothing.
$bb_id = bb_report();
add_filter( 'wp_delete_file', '__return_empty_string' );
bb_check( 'a report whose picture cannot be removed is not deleted', false, Storage::delete( $bb_id ) );
remove_filter( 'wp_delete_file', '__return_empty_string' );
bb_check( 'and is still in the list', true, get_post( $bb_id ) instanceof WP_Post );
Storage::delete( $bb_id );

// --- the row action and the bulk action ----------------------------------

$bb_id    = bb_report();
$bb_path  = (string) Storage::screenshot_path( $bb_id );
$bb_html  = bb_screen();
$bb_found = preg_match( '/href="([^"]*action=bugbottle_delete[^"]*report=' . $bb_id . '\b[^"]*)"/', $bb_html, $bb_match );
bb_check( 'the list has a delete link for the report', 1, $bb_found );
bb_check( 'and one button per report to unfold the row on a phone', substr_count( $bb_html, 'name="reports[]"' ), substr_count( $bb_html, 'class="toggle-row"' ) );
wp_parse_str( (string) wp_parse_url( html_entity_decode( $bb_match[1] ?? '' ), PHP_URL_QUERY ), $bb_query );

$_GET     = array_merge( $bb_query, array( '_wpnonce' => 'wrong' ) );
$_REQUEST = $_GET;
bb_check( 'the row action refuses a wrong nonce', 'died', bb_outcome( array( Admin::class, 'handle_delete' ) ) );

$_GET     = $bb_query;
$_REQUEST = $_GET;
wp_set_current_user( $bb_reporter );
bb_check( 'and somebody who is not an administrator', 'died', bb_outcome( array( Admin::class, 'handle_delete' ) ) );
bb_check( 'neither deleted anything', true, is_file( $bb_path ) && get_post( $bb_id ) instanceof WP_Post );
wp_set_current_user( $bb_admin );

$_SERVER['HTTP_REFERER'] = admin_url( 'admin.php?page=bugbottle&status=open' );
bb_check(
	'the row action returns to the list it came from',
	'redirect ' . admin_url( 'admin.php?page=bugbottle&status=open&deleted=1' ),
	bb_outcome( array( Admin::class, 'handle_delete' ) )
);
unset( $_SERVER['HTTP_REFERER'] );
$_GET     = array();
$_REQUEST = array();
clearstatcache();
bb_check( 'and the report and its picture are gone', true, ! file_exists( $bb_path ) && null === get_post( $bb_id ) );

$bb_ids   = array( bb_report(), bb_report(), bb_report() );
$bb_paths = array_map( array( Storage::class, 'screenshot_path' ), $bb_ids );
bb_check( 'the list has the bulk action', true, str_contains( bb_screen(), '<option value="delete">' ) );
$_GET     = array(
	'page'     => 'bugbottle',
	'action'   => 'delete',
	'reports'  => array( (string) $bb_ids[0], (string) $bb_ids[1], (string) $bb_page ),
	'_wpnonce' => 'wrong',
);
$_REQUEST = $_GET;
bb_check( 'the bulk action refuses a wrong nonce', 'died', bb_outcome( array( Admin::class, 'handle_bulk_delete' ) ) );
$_GET['_wpnonce'] = wp_create_nonce( 'bulk-bugbottle_reports' );
$_REQUEST         = $_GET;
bb_check(
	'the bulk action counts what it deleted and what it would not',
	'redirect ' . admin_url( 'admin.php?page=bugbottle&deleted=2&error=1' ),
	bb_outcome( array( Admin::class, 'handle_bulk_delete' ) )
);
clearstatcache();
bb_check( 'the chosen pictures are gone and the third is not', array( false, false, true ), array_map( 'file_exists', $bb_paths ) );
bb_check( 'the page that was not a report is still there', true, get_post( $bb_page ) instanceof WP_Post );
wp_delete_post( $bb_page, true );
$_GET     = array();
$_REQUEST = array();

// --- export and erase ------------------------------------------------------

$bb_exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
$bb_erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
bb_check( 'the exporter is registered', array( Privacy::class, 'export' ), $bb_exporters['bugbottle']['callback'] ?? null );
bb_check( 'the eraser is registered', array( Privacy::class, 'erase' ), $bb_erasers['bugbottle']['callback'] ?? null );

$bb_mine   = array(
	bb_report( $bb_reporter, null, 'The <button> is broken', array( 'appVersion' => '7.1', 'Type' => 'app-type' ) ),
	bb_report( 0, $bb_email ),
	bb_report( 0, 'Write to ' . strtoupper( $bb_email ) . '.' ),
);
$bb_theirs = array(
	bb_report( 0, 'x' . $bb_email ),
	bb_report( 0, $bb_email . '.uk' ),
	bb_report( 0, null, 'The mail to ' . $bb_email . ' never arrived' ),
	bb_report( $bb_admin ),
);
$bb_export = Privacy::export( $bb_email, 1 );
bb_check(
	'the export has the reports sent as the user and those with the address as contact, and no others',
	array_map( static fn( int $id ): string => 'bugbottle-report-' . $id, $bb_mine ),
	array_column( $bb_export['data'], 'item_id' )
);
bb_check( 'and is done', true, $bb_export['done'] );
$bb_values = implode( "\n", array_column( $bb_export['data'][0]['data'], 'value' ) );
bb_check( 'a tag in the message survives as text', true, str_contains( $bb_values, 'The &lt;button&gt; is broken' ) );
bb_check( 'the extra fields are in it', true, str_contains( $bb_values, '7.1' ) );
bb_check(
	'also one with the name of a field of ours, next to that field',
	array( 'Bug', 'app-type' ),
	array_column( array_filter( $bb_export['data'][0]['data'], static fn( array $field ): bool => 'Type' === $field['name'] ), 'value' )
);
bb_check( 'an address nobody used finds nothing', array(), Privacy::export( "nobody-$bb_tag@example.test" )['data'] );
bb_check( 'nor does something that is not an address', array(), Privacy::export( '%' )['data'] );

// The readable report prints three frames of a stack and no element ids; what is
// stored has more, and the person it is about gets all of it.
$bb_recorded = array(
	'context'     => array( 'url' => 'https://example.test/cart/' ),
	'console'     => array(
		array(
			'ts'      => '',
			'level'   => 'error',
			'message' => 'It broke',
			'stack'   => array_map(
				static fn( int $line ): array => array(
					'file' => 'app.js',
					'line' => $line,
					'col'  => 1,
				),
				range( 101, 110 )
			),
		),
	),
	'elements'    => array(
		array(
			'selector'   => 'form > button',
			'tag'        => 'button',
			'text'       => '',
			'rect'       => array(
				'x'      => 1,
				'y'      => 2,
				'width'  => 3,
				'height' => 4,
			),
			'attributes' => array( 'id' => 'pay-now' ),
		),
	),
	'breadcrumbs' => array(
		array(
			'ts'   => '2026-12-22T10:00:00Z',
			'kind' => 'navigation',
			'from' => '/shop',
			'to'   => '/cart',
		),
	),
	'network'     => array(
		array(
			'ts'     => '2026-12-22T10:00:01Z',
			'method' => 'GET',
			'url'    => '/api/cart',
			'status' => 200,
			'ms'     => 12,
			'error'  => true,
		),
	),
	'perf'        => array( 'lcp' => 900 ),
	'storage'     => array( 'cookies' => array( 'session' ) ),
	'notes'       => array( 'The picture would not fit' ),
);
$bb_full     = (int) Storage::insert(
	array_merge(
		array(
			'type'     => 'bug',
			'message'  => 'Everything',
			'reporter' => $bb_reporter,
		),
		$bb_recorded
	)
);
$bb_export   = Privacy::export( $bb_email );
$bb_rows     = array_column( end( $bb_export['data'] )['data'], 'value', 'name' );
$bb_json     = json_decode( html_entity_decode( str_replace( '<br />', '', $bb_rows['Recorded by the browser, in full'] ?? '' ), ENT_QUOTES ), true );
bb_check( 'all ten frames of a stack are exported', range( 101, 110 ), array_column( $bb_json['console'][0]['stack'] ?? array(), 'line' ) );
bb_check( 'and everything else the browser recorded', $bb_recorded, $bb_json );
bb_check( 'and whether the report is open', 'Open', $bb_rows['Status'] ?? null );
Storage::delete( $bb_full );

$bb_paths = array_map( array( Storage::class, 'screenshot_path' ), $bb_mine );
$bb_kept  = array_map( array( Storage::class, 'screenshot_path' ), $bb_theirs );
bb_check(
	'the eraser removes them',
	array(
		'items_removed'  => true,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	),
	Privacy::erase( $bb_email )
);
clearstatcache();
bb_check( 'with their pictures', array( false, false, false ), array_map( 'file_exists', $bb_paths ) );
bb_check( 'and leaves everybody else\'s', array( true, true, true, true ), array_map( 'file_exists', $bb_kept ) );

for ( $bb_i = 0; $bb_i < 51; $bb_i++ ) {
	bb_report( $bb_reporter );
}
$bb_selects = array();
$bb_watch   = static function ( $sql ) use ( &$bb_selects ) {
	if ( str_contains( $sql, "'" . Storage::POST_TYPE . "'" ) && 1 === preg_match( '/^\s*SELECT/i', $sql ) ) {
		$bb_selects[] = $sql;
	}
	return $sql;
};
add_filter( 'query', $bb_watch );
$bb_export = array( Privacy::export( $bb_email, 1 ), Privacy::export( $bb_email, 2 ) );
remove_filter( 'query', $bb_watch );
bb_check( 'the export looks reports up a batch at a time, never all of them', array( true, 0 ), array( count( $bb_selects ) > 0, count( preg_grep( '/LIMIT \d/', $bb_selects, PREG_GREP_INVERT ) ) ) );
// The reports of others that only look like a match take up room in a batch.
bb_check( '51 reports are exported in two batches, each of them once', array( 51, 51 ), array( count( $bb_export[0]['data'] ) + count( $bb_export[1]['data'] ), count( array_unique( array_column( array_merge( $bb_export[0]['data'], $bb_export[1]['data'] ), 'item_id' ) ) ) ) );
bb_check( 'and only the second says it is done', array( false, true ), array_column( $bb_export, 'done' ) );
bb_check( 'the eraser takes two batches as well', array( false, true ), array( Privacy::erase( $bb_email )['done'], Privacy::erase( $bb_email )['done'] ) );
bb_check( 'and leaves nothing', array(), Privacy::export( $bb_email )['data'] );

bb_report( $bb_reporter );
add_filter( 'wp_delete_file', '__return_empty_string' );
$bb_erased = Privacy::erase( $bb_email );
remove_filter( 'wp_delete_file', '__return_empty_string' );
bb_check( 'and is still there', 1, count( Privacy::export( $bb_email )['data'] ) );
Privacy::erase( $bb_email );

// More reports than a batch that only mention a longer address, and a report
// that is really theirs behind them.
for ( $bb_i = 0; $bb_i < 51; $bb_i++ ) {
	bb_report( 0, 'x' . $bb_email );
}
bb_report( 0, $bb_email );
$bb_export = array( Privacy::export( $bb_email, 1 ), Privacy::export( $bb_email, 2 ) );
bb_check( 'a batch without a match does not end the export', array( false, true, 0, 1 ), array( $bb_export[0]['done'], $bb_export[1]['done'], count( $bb_export[0]['data'] ), count( $bb_export[1]['data'] ) ) );
$bb_past = Privacy::erase( $bb_email );
bb_check( 'nor the erasing', array( true, true ), array( $bb_past['items_removed'], $bb_past['done'] ) );
bb_check( 'which leaves the longer address alone', 51 + 1, count( Privacy::export( 'x' . $bb_email, 1 )['data'] ) + count( Privacy::export( 'x' . $bb_email, 2 )['data'] ) );
bb_check( 'a report that cannot be deleted is reported as kept', array( false, true, 1, true ), array( $bb_erased['items_removed'], $bb_erased['items_retained'], count( $bb_erased['messages'] ), $bb_erased['done'] ) );

// --- the empty list and the test report ------------------------------------

foreach ( get_posts( array( 'post_type' => Storage::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $bb_id ) {
	Storage::delete( $bb_id );
}
update_option( Settings::OPTION, Settings::defaults() );
$bb_html = bb_screen();
bb_check( 'the empty list says where the panel is', true, str_contains( $bb_html, 'Bottom right' ) );
bb_check( 'links to the settings', true, str_contains( $bb_html, 'page=bugbottle-settings' ) );
bb_check( 'and offers a test report', true, str_contains( $bb_html, 'value="bugbottle_send_sample"' ) );

bb_check( 'the test report needs a nonce', 'died', bb_outcome( array( Admin::class, 'handle_send_sample' ) ) );
$_REQUEST['_wpnonce'] = wp_create_nonce( 'bugbottle_send_sample' );
$bb_stored            = did_action( 'bugbottle_report_stored' );
$bb_keys              = array();
add_action(
	'bugbottle_report_stored',
	static function ( int $id, array $report ) use ( &$bb_keys ) {
		$bb_keys[] = array_keys( $report );
	},
	10,
	2
);
$bb_sent              = bb_outcome( array( Admin::class, 'handle_send_sample' ) );
$_REQUEST             = array();
bb_check( 'sending it opens a report', 1, preg_match( '/^redirect .*page=bugbottle&report=(\d+)$/', $bb_sent, $bb_match ) );
bb_check( 'which exists', Storage::POST_TYPE, get_post_type( (int) ( $bb_match[1] ?? 0 ) ) );
bb_check( 'and went the way a real one goes', $bb_stored + 1, did_action( 'bugbottle_report_stored' ) );
bb_check( 'the list has a table again', true, str_contains( bb_screen(), 'wp-list-table' ) );

$bb_request = new WP_REST_Request( 'POST', '/bugbottle/v1/report' );
$bb_request->set_header( 'Content-Type', 'application/json' );
$bb_request->set_body( (string) wp_json_encode( array( 'type' => 'bug', 'message' => 'A real one' ) ) );
bb_check( 'a real report is accepted', 201, rest_do_request( $bb_request )->get_status() );
bb_check( 'and the action gets the same fields for both', $bb_keys[1] ?? null, $bb_keys[0] ?? null );

// --- the settings screen -----------------------------------------------------

add_settings_error( Settings::OPTION, 'bugbottle_test', 'A message about a field' );
ob_start();
Settings::render_page();
bb_check( 'the settings screen prints what the save had to say', true, str_contains( (string) ob_get_clean(), 'A message about a field' ) );

// --- the plugins screen ------------------------------------------------------

$bb_links = apply_filters( 'plugin_action_links_' . plugin_basename( BUGBOTTLE_FILE ), array( 'deactivate' => 'Deactivate' ) );
bb_check( 'the Plugins screen has a Settings link first', array( 'settings', 'deactivate' ), array_keys( $bb_links ) );

// --- uninstall -----------------------------------------------------------------

bb_report();
$bb_dir    = (string) Storage::ensure_upload_dir();
$bb_orphan = (string) Storage::store_screenshot( "\x89PNG\r\n\x1a\n" );
bb_check( 'there is something to uninstall', true, Storage::has_reports() && is_file( $bb_dir . '/' . $bb_orphan ) && false !== get_option( Settings::OPTION ) );

// A file of somebody else's in the folder: it stays, and so does the deny rule.
file_put_contents( $bb_dir . '/notes.txt', 'mine' );
Storage::delete_upload_dir();
clearstatcache();
bb_check( 'a file the plugin did not write is left, with the deny rule', array( '.htaccess', 'README.txt', 'index.php', 'notes.txt' ), array_values( array_diff( scandir( $bb_dir ), array( '.', '..' ) ) ) );
unlink( $bb_dir . '/notes.txt' );

// A picture the server will not delete keeps its deny rule and its index file.
$bb_stuck = (string) Storage::store_screenshot( "\x89PNG\r\n\x1a\n" );
$bb_gone  = (string) Storage::store_screenshot( "\x89PNG\r\n\x1a\n" );
$bb_hold  = static fn( string $file ): string => basename( $file ) === $bb_stuck ? '' : $file;
add_filter( 'wp_delete_file', $bb_hold );
Storage::delete_upload_dir();
remove_filter( 'wp_delete_file', $bb_hold );
clearstatcache();
bb_check( 'the other pictures are deleted all the same', false, file_exists( $bb_dir . '/' . $bb_gone ) );
$bb_left = array( '.htaccess', 'README.txt', $bb_stuck, 'index.php' );
sort( $bb_left );
bb_check( 'a picture that cannot be deleted stays behind the deny rule', $bb_left, array_values( array_diff( scandir( $bb_dir ), array( '.', '..' ) ) ) );
Storage::store_screenshot( "\x89PNG\r\n\x1a\n" );

define( 'WP_UNINSTALL_PLUGIN', plugin_basename( BUGBOTTLE_FILE ) );
require dirname( BUGBOTTLE_FILE ) . '/uninstall.php';
clearstatcache();
global $wpdb;
bb_check( 'uninstall removes the settings', false, get_option( Settings::OPTION ) );
bb_check( 'every report', 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", Storage::POST_TYPE ) ) );
bb_check( 'their meta', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_bugbottle\\_%'" ) );
bb_check( 'and the upload folder', false, file_exists( $bb_dir ) );

// ---------------------------------------------------------------------------------

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $bb_admin );
wp_delete_user( $bb_reporter );
Storage::ensure_upload_dir();

$bb_tally = bb_check();
echo "\n{$bb_tally['total']} checks, {$bb_tally['failures']} failed\n";
if ( $bb_tally['failures'] > 0 ) {
	exit( 1 );
}
