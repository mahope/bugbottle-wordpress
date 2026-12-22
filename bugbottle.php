<?php
/**
 * Plugin Name:       Bugbottle
 * Plugin URI:        https://bugbottle.dev
 * Description:       In-app bug reports that arrive with the evidence attached. Adds the bugbottle panel to the front end and receives the reports as a private post type in wp-admin.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Mads Holst Jensen
 * Author URI:        https://mahoje.dk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bugbottle
 * Domain Path:       /languages
 *
 * Bugbottle is free software: you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free
 * Software Foundation, either version 2 of the License, or (at your option)
 * any later version.
 *
 * The bundled `assets/bugbottle.js` is the unmodified MIT-licensed build of
 * the bugbottle library, and `assets/bugbottle-screenshot.js` is that library's
 * screenshot renderer bundled with the MIT-licensed html-to-image by
 * `bin/build-screenshot-bundle.sh`; see `assets/LICENSE-bugbottle.txt`. MIT is
 * GPL-compatible, so the combined work is distributable under the GPL.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.0.0';

/**
 * The bugbottle release `assets/bugbottle.js` was copied from. Bump it in the
 * same commit that replaces the file, so the enqueued URL busts caches when
 * the bundle changes and not when the plugin does.
 */
const LIB_VERSION = '1.1.0';

define( 'BUGBOTTLE_FILE', __FILE__ );
define( 'BUGBOTTLE_DIR', plugin_dir_path( __FILE__ ) );
define( 'BUGBOTTLE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Maps `Bugbottle\Some_Thing` to `includes/class-some-thing.php`.
 *
 * There is no Composer autoloader on purpose: the plugin ships as a zip a site
 * owner drops into wp-content/plugins, and a vendor directory in that zip is a
 * liability nobody asked for.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( __NAMESPACE__ ) + 1 );
		$file     = BUGBOTTLE_DIR . 'includes/class-' . str_replace( '_', '-', strtolower( $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Wires the plugin up. Everything else is a class that registers its own hooks.
 */
function bootstrap(): void {
	add_action( 'init', array( Storage::class, 'register_post_type' ) );
	add_action( 'rest_api_init', array( Rest::class, 'register_routes' ) );
	add_action( 'wp_enqueue_scripts', array( Assets::class, 'enqueue' ) );
	add_action( 'admin_menu', array( Admin::class, 'register_menu' ) );
	add_action( 'admin_init', array( Settings::class, 'register' ) );
	add_action( 'admin_post_bugbottle_set_status', array( Admin::class, 'handle_status_change' ) );
	add_action( 'admin_post_bugbottle_delete', array( Admin::class, 'handle_delete' ) );
	add_action( 'admin_post_bugbottle_send_sample', array( Admin::class, 'handle_send_sample' ) );
	add_action( 'admin_post_bugbottle_test_mail', array( Admin::class, 'handle_test_mail' ) );
	add_action( 'admin_notices', array( Admin::class, 'render_mail_failure' ) );
	add_action( Email::EVENT, array( Email::class, 'send_report' ) );
	add_action( 'update_option_' . Settings::OPTION, array( Email::class, 'forget_failure' ), 10, 0 );
	add_action( 'before_delete_post', array( Storage::class, 'on_delete_post' ) );
	add_filter( 'plugin_action_links_' . plugin_basename( BUGBOTTLE_FILE ), array( Admin::class, 'action_links' ) );
	add_filter( 'wp_privacy_personal_data_exporters', array( Privacy::class, 'register_exporter' ) );
	add_filter( 'wp_privacy_personal_data_erasers', array( Privacy::class, 'register_eraser' ) );
}

/**
 * On activation: create the upload directory with its deny rules, and make
 * sure the post type exists before the first flush.
 */
function activate(): void {
	Storage::register_post_type();
	Storage::ensure_upload_dir();
	flush_rewrite_rules();
}

/** On deactivation: rebuild the rewrite rules. The reports stay. */
function deactivate(): void {
	// Nobody would be listening. The reports themselves are stored.
	wp_unschedule_hook( Email::EVENT );
	flush_rewrite_rules();
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

bootstrap();
