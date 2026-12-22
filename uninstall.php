<?php
/**
 * Runs when the plugin is deleted from the Plugins screen, and removes what it
 * stored: the settings, every report and the folder with the screenshots.
 * Deactivating or updating the plugin does not run this file.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Another copy of the plugin, in a directory of its own, is active and uses the
// same reports. Deleting this copy must not take them.
if ( defined( 'BUGBOTTLE_FILE' ) && dirname( BUGBOTTLE_FILE ) !== __DIR__ ) {
	return;
}

require_once __DIR__ . '/includes/class-storage.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-email.php';

/** Removes everything the plugin stored on the current site. */
function uninstall_site(): void {
	global $wpdb;

	// In batches, moving past each id rather than asking for the first ones
	// again, so a report that cannot be deleted does not repeat forever.
	$last = 0;
	do {
		$ids = array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID LIMIT 200",
					Storage::POST_TYPE,
					$last
				)
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
			$last = $id;
		}
	} while ( array() !== $ids );

	Storage::delete_upload_dir();
	delete_option( Settings::OPTION );
	delete_option( Email::FAILURE_OPTION );
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		uninstall_site();
		restore_current_blog();
	}
} else {
	uninstall_site();
}
