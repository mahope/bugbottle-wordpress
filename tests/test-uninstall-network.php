<?php
/**
 * Deleting the plugin from a network where one site runs another copy of it.
 *
 * WordPress runs `uninstall.php` on the main site, so the plugins of the other
 * sites are not loaded and a constant says nothing about them. A site with a
 * copy of its own has to keep its settings, reports and pictures, and every
 * other site has to lose them.
 *
 * It creates sites and runs `uninstall.php`, which removes the settings and
 * EVERY report in the network, so run it against a scratch install, never a
 * live one.
 *
 * Usage, from a multisite install with the plugin active on the main site:
 *
 *   wp eval-file /path/to/bugbottle-wordpress/tests/test-uninstall-network.php
 *
 * @package Bugbottle
 */

// No `declare( strict_types=1 )`, for the reason `test-rest-signature.php` gives.

use Bugbottle\Settings;
use Bugbottle\Storage;

if ( ! class_exists( Storage::class ) || ! is_multisite() ) {
	echo "This needs a multisite install with the Bugbottle plugin active.\n";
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
 * A new site with settings, a report and a picture.
 *
 * @param string[] $plugins The plugins active on it.
 */
function bb_site( array $plugins ): int {
	$id = (int) wp_insert_site(
		array(
			'domain'  => 'localhost',
			'path'    => '/bb' . strtolower( wp_generate_password( 8, false ) ) . '/',
			'user_id' => 1,
		)
	);
	switch_to_blog( $id );
	update_option( 'active_plugins', $plugins );
	update_option( Settings::OPTION, Settings::defaults() );
	Storage::insert(
		array(
			'type'        => 'bug',
			'message'     => 'A report',
			'context'     => array(),
			'console'     => array(),
			'elements'    => array(),
			'breadcrumbs' => array(),
			'screenshot'  => Storage::store_screenshot( "\x89PNG\r\n\x1a\n" ),
		)
	);
	restore_current_blog();
	return $id;
}

/**
 * Whether a site has its settings, its report and its picture.
 *
 * @return bool[]
 */
function bb_has( int $site ): array {
	switch_to_blog( $site );
	$has = array(
		false !== get_option( Settings::OPTION ),
		Storage::has_reports(),
		array() !== (array) glob( wp_upload_dir( null, false )['basedir'] . '/bugbottle/*.png' ),
	);
	restore_current_blog();
	return $has;
}

$bb_this = plugin_basename( BUGBOTTLE_FILE );

// Another copy, found by its header rather than by the name of its file.
$bb_copy = 'bugbottle-copy-' . strtolower( wp_generate_password( 6, false ) );
mkdir( WP_PLUGIN_DIR . '/' . $bb_copy );
copy( BUGBOTTLE_FILE, WP_PLUGIN_DIR . "/$bb_copy/renamed.php" );

$bb_none   = bb_site( array() );
$bb_same   = bb_site( array( $bb_this ) );
$bb_other  = bb_site( array( "$bb_copy/renamed.php" ) );
$bb_absent = bb_site( array( 'bugbottle-deleted/bugbottle.php', 'hello.php' ) );
$bb_sites  = array( $bb_none, $bb_same, $bb_other, $bb_absent );
bb_check( 'every site has something to uninstall', array_fill( 0, 4, array( true, true, true ) ), array_map( 'bb_has', $bb_sites ) );

define( 'WP_UNINSTALL_PLUGIN', $bb_this );
require dirname( BUGBOTTLE_FILE ) . '/uninstall.php';
clearstatcache();

$bb_gone = array( false, false, false );
bb_check( 'a site without the plugin loses what it stored', $bb_gone, bb_has( $bb_none ) );
bb_check( 'so does one that had this copy', $bb_gone, bb_has( $bb_same ) );
bb_check( 'and one whose other copy is no longer on disk', $bb_gone, bb_has( $bb_absent ) );
bb_check( 'a site that runs another copy keeps its settings, reports and pictures', array( true, true, true ), bb_has( $bb_other ) );

// The other copy can also be active for the whole network and in no site's list.
switch_to_blog( $bb_other );
update_option( 'active_plugins', array() );
restore_current_blog();
update_site_option( 'active_sitewide_plugins', array( "$bb_copy/renamed.php" => time() ) );
foreach ( get_sites( array( 'fields' => 'ids' ) ) as $bb_site ) {
	switch_to_blog( (int) $bb_site );
	if ( ! Bugbottle\used_by_another_copy() ) {
		Bugbottle\uninstall_site();
	}
	restore_current_blog();
}
bb_check( 'and it keeps them while another copy is active for the whole network', array( true, true, true ), bb_has( $bb_other ) );
delete_site_option( 'active_sitewide_plugins' );

// ---------------------------------------------------------------------------------

unlink( WP_PLUGIN_DIR . "/$bb_copy/renamed.php" );
rmdir( WP_PLUGIN_DIR . '/' . $bb_copy );
foreach ( $bb_sites as $bb_site ) {
	wp_delete_site( $bb_site );
}

$bb_tally = bb_check();
echo "\n{$bb_tally['total']} checks, {$bb_tally['failures']} failed\n";
if ( $bb_tally['failures'] > 0 ) {
	exit( 1 );
}
