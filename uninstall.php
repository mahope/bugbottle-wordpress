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

/**
 * Whether the current site runs another copy of the plugin, going by the list
 * of its active plugins. On a network this file runs on the main site, where
 * the plugins of the other sites are not loaded, so the check above does not
 * see them. A copy is known by its text domain, as its file can have any name.
 */
function used_by_another_copy(): bool {
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$network = (array) get_network_option( (int) get_site()->network_id, 'active_sitewide_plugins', array() );
		$active  = array_merge( $active, array_keys( $network ) );
	}
	foreach ( $active as $plugin ) {
		$file = WP_PLUGIN_DIR . '/' . $plugin;
		if ( WP_UNINSTALL_PLUGIN === $plugin || ! is_readable( $file ) ) {
			continue;
		}
		$header = get_file_data( $file, array( 'domain' => 'Text Domain' ) );
		if ( 'bugbottle' === $header['domain'] ) {
			return true;
		}
	}
	return false;
}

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

/** Does it on every site there is, except one that runs another copy. */
function uninstall(): void {
	if ( ! is_multisite() ) {
		if ( ! used_by_another_copy() ) {
			uninstall_site();
		}
		return;
	}
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		if ( ! used_by_another_copy() ) {
			uninstall_site();
		}
		restore_current_blog();
	}
}

uninstall();
