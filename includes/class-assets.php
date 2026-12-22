<?php
/**
 * Putting the panel on the page.
 *
 * The bundle is enqueued with `defer` and followed by `assets/mount.js`, which
 * mounts it with the settings printed inline as `window.bugbottleConfig`. The
 * mount call is explicit rather than driven by `data-*` attributes: the
 * settings are a JSON object with nested theme and brand shapes, and squeezing
 * that through attributes only to parse it back out buys nothing.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end script and its configuration.
 */
final class Assets {

	public const HANDLE = 'bugbottle';

	/**
	 * The screenshot renderer, enqueued only when the Screenshots setting is
	 * on. It is a second file because the panel bundle deliberately carries no
	 * renderer: `html-to-image` is larger than the rest of the panel put
	 * together, and a site that does not ask for pictures should not download
	 * it. See `bin/build-screenshot-bundle.sh`.
	 */
	public const SCREENSHOT_HANDLE = 'bugbottle-screenshot';

	/** `assets/mount.js`, the plugin's own script that mounts the panel. */
	public const MOUNT_HANDLE = 'bugbottle-mount';

	/** Puts the panel, and the renderer when it is wanted, on the page. */
	public static function enqueue(): void {
		if ( ! self::should_show() ) {
			return;
		}

		$loading  = array(
			'strategy'  => 'defer',
			'in_footer' => true,
		);
		$mount_on = self::HANDLE;

		wp_enqueue_script(
			self::HANDLE,
			BUGBOTTLE_URL . 'assets/bugbottle.js',
			array(),
			LIB_VERSION,
			$loading
		);

		if ( Settings::bool( 'screenshot' ) ) {
			wp_enqueue_script(
				self::SCREENSHOT_HANDLE,
				BUGBOTTLE_URL . 'assets/bugbottle-screenshot.js',
				array( self::HANDLE ),
				LIB_VERSION,
				$loading
			);
			$mount_on = self::SCREENSHOT_HANDLE;
		}

		// A file rather than an inline script after the bundle: WordPress drops
		// `defer` from a script that has one. Deferred scripts run in order, so
		// this mounts, and starts recording errors, as soon as the bundle is
		// there and before anything waiting for DOMContentLoaded runs.
		wp_enqueue_script(
			self::MOUNT_HANDLE,
			BUGBOTTLE_URL . 'assets/mount.js',
			array( $mount_on ),
			VERSION,
			$loading
		);
		wp_add_inline_script( self::MOUNT_HANDLE, self::config_script(), 'before' );
	}

	/**
	 * The panel is off when the site says so, in wp-admin, for logged-in users
	 * without one of the chosen roles, and — when the site asks for it — for
	 * visitors who are not logged in. There is no point showing a panel to
	 * somebody whose report the REST route will refuse.
	 */
	private static function should_show(): bool {
		if ( ! Settings::bool( 'enabled' ) ) {
			return false;
		}
		if ( is_admin() ) {
			return false;
		}
		if ( ! is_user_logged_in() ) {
			if ( Settings::bool( 'logged_in_only' ) || ! Settings::bool( 'allow_anonymous' ) ) {
				return false;
			}
		} else {
			$roles = Settings::roles();
			if ( array() !== $roles && array() === array_intersect( $roles, wp_get_current_user()->roles ) ) {
				return false;
			}
		}

		/**
		 * Filters whether the panel is rendered on this request.
		 *
		 * @param bool $show Whether to show the panel.
		 */
		return (bool) apply_filters( 'bugbottle_show_panel', true );
	}

	/**
	 * The inline settings. Everything the panel needs is in one JSON object
	 * so nothing here has to be escaped by hand.
	 */
	private static function config_script(): string {
		$settings = Settings::all();

		$theme = array(
			'primary'  => $settings['primary_color'],
			'position' => $settings['position'],
		);

		$brand = array();
		if ( '' !== $settings['brand_name'] ) {
			$brand['name'] = $settings['brand_name'];
		}
		if ( '' !== $settings['logo_url'] ) {
			$brand['logo'] = $settings['logo_url'];
		}

		$config = array(
			'endpoint'    => rest_url( Rest::NAMESPACE . '/report' ),
			'locale'      => self::locale_tag(),
			'theme'       => $theme,
			'brand'       => $brand,
			'trigger'     => '' !== $settings['trigger_selector'] ? $settings['trigger_selector'] : null,
			// An empty shortcut is not "use the default": it is "no shortcut",
			// and `false` is how the library is told so.
			'shortcut'    => '' !== $settings['shortcut'] ? $settings['shortcut'] : false,
			'openOnError' => (bool) $settings['open_on_error'],
			// false, true or "required" — the three shapes the library's
			// `contact` option takes, which is why the setting is a tri-state
			// and not a checkbox.
			'contact'     => self::contact_option(),
			'scrub'       => (bool) $settings['scrub'],
			'queue'       => (bool) $settings['queue'],
			'network'     => (bool) $settings['network_log'],
			'breadcrumbs' => (bool) $settings['breadcrumbs'],
			'perf'        => (bool) $settings['perf'],
			'shake'       => (bool) $settings['shake'],
			'screenshot'  => (bool) $settings['screenshot'],
			'extra'       => new \stdClass(),
		);

		// Only for a logged-in user, whose report it identifies. For anybody else
		// it identifies nobody, and once a page cache has served the page for a
		// day WordPress refuses the report because the nonce has expired.
		if ( is_user_logged_in() ) {
			$config['nonce'] = wp_create_nonce( 'wp_rest' );
		}

		// Only the first key is handed to the browser. The rest of the list is
		// there so the server keeps accepting the key that older cached pages
		// were rendered with; a page rendered now signs with the current one.
		$keys = Signature::keys();
		if ( array() !== $keys ) {
			$config['signKey'] = $keys[0];
		}

		/**
		 * Filters the configuration handed to `window.bugbottle.mount`.
		 *
		 * @param array<string, mixed> $config The mount configuration.
		 */
		$config = apply_filters( 'bugbottle_panel_config', $config );

		return 'window.bugbottleConfig = ' . (string) wp_json_encode( $config ) . ';';
	}

	/**
	 * The `contact` value handed to `mount()`: `false` when the site does not
	 * ask, `true` for an optional field, `"required"` for one the panel will
	 * not send without.
	 *
	 * @return bool|string
	 */
	private static function contact_option() {
		switch ( Settings::contact_mode() ) {
			case Settings::CONTACT_REQUIRED:
				return 'required';
			case Settings::CONTACT_OPTIONAL:
				return true;
			default:
				return false;
		}
	}

	/**
	 * A BCP 47 tag `resolveLocale` understands. WordPress says `da_DK`; the
	 * library wants `da-DK`, and falls back to English on anything it does not
	 * recognise.
	 */
	public static function locale_tag(): string {
		$configured = Settings::string( 'locale' );
		if ( '' !== $configured && 'auto' !== $configured ) {
			return $configured;
		}
		return str_replace( '_', '-', get_locale() );
	}
}
