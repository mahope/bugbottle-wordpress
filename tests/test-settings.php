<?php
/**
 * The settings sanitiser, which is the only place settings are written.
 *
 * The one under most pressure is `Language`. Its value is handed to the panel
 * as `locale` and reaches `resolveLocale()` in the browser, and bugbottle
 * 0.13.0 fixed a crash there: a tag of `__proto__` or `constructor` used to
 * find an inherited property of the messages object rather than a language, so
 * the panel threw at mount. The library no longer looks at prototype names, and
 * this plugin never could send one — the setting is an allow-list — but a
 * `<select>` is only a suggestion to whoever is posting the form, so the rule
 * is a test rather than a property somebody has to notice.
 *
 * A handful of WordPress functions are stubbed rather than loaded: the
 * sanitiser touches a few of them, most of them string work, and stubbing them
 * keeps this runnable with plain `php` the way the parity test is. The option
 * is an array here, and nothing reads or writes a database.
 *
 * Usage: php tests/test-settings.php
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/**
 * @param string $color A colour from the form.
 */
function sanitize_hex_color( string $color ): ?string {
	return 1 === preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ? $color : null;
}

/**
 * @param string $str A string from the form.
 */
function sanitize_text_field( string $str ): string {
	return trim( (string) preg_replace( '/[\r\n\t\0\x0B]+/', '', wp_strip_all_tags( $str ) ) );
}

/**
 * @param string $str A string from the form.
 */
function wp_strip_all_tags( string $str ): string {
	return (string) preg_replace( '/<[^>]*>/', '', $str );
}

/**
 * @param string $url A URL from the form.
 */
function esc_url_raw( string $url ): string {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	return 1 === preg_match( '#^https?://#i', $url ) ? $url : '';
}

/**
 * @param string $email An address from the form.
 */
function is_email( string $email ): bool {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}

/**
 * @param string $email An address from the form.
 */
function sanitize_email( string $email ): string {
	return trim( $email );
}

/** The stored option. A test that needs one sets it. */
$stored = array();

/** The error codes and messages of the last save. */
$errors = array();

/**
 * @param mixed $default_value Not used: something is always stored.
 * @return mixed
 */
function get_option( string $name, $default_value = false ) {
	global $stored;
	return $stored;
}

function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void {
	global $errors;
	$errors[ $code ] = array( $type, $message );
}

function __( string $text, string $domain ): string {
	return $text;
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES );
}

function esc_html__( string $text, string $domain ): string {
	return esc_html( $text );
}

require_once __DIR__ . '/../includes/class-settings.php';

use Bugbottle\Settings;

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
 * The saved `locale` for a posted one.
 *
 * @param mixed $value Whatever was posted as the Language field.
 */
function saved_locale( $value ): string {
	return (string) Settings::sanitize( array( 'locale' => $value ) )['locale'];
}

// The eight languages the library speaks in the script tag, plus `auto`.
foreach ( Settings::LOCALES as $code ) {
	check( "the language \"$code\" is saved as itself", $code, saved_locale( $code ) );
}

// The prototype names. `in_array( $value, self::LOCALES, true )` is what stops
// them, so this is a check that the allow-list is an allow-list and stays one.
check( 'a language of __proto__ falls back to auto', 'auto', saved_locale( '__proto__' ) );
check( 'a language of constructor falls back to auto', 'auto', saved_locale( 'constructor' ) );
check( 'a language of prototype falls back to auto', 'auto', saved_locale( 'prototype' ) );
check( 'a language of toString falls back to auto', 'auto', saved_locale( 'toString' ) );
check( 'a language of hasOwnProperty falls back to auto', 'auto', saved_locale( 'hasOwnProperty' ) );

// And everything else that is not one of the nine.
check( 'an unknown language falls back to auto', 'auto', saved_locale( 'kl' ) );
check( 'an empty language falls back to auto', 'auto', saved_locale( '' ) );
check( 'a missing language falls back to auto', 'auto', (string) Settings::sanitize( array() )['locale'] );
check( 'a language that is not a string falls back to auto', 'auto', saved_locale( 7 ) );
check( 'a language of the right shape but wrong case falls back to auto', 'auto', saved_locale( 'DA' ) );
check( 'whitespace around a language is not trimmed into a match', 'auto', saved_locale( ' da ' ) );

// The three other allow-lists on the screen, for the same reason.
check(
	'a position that is not one of the four falls back',
	'bottom-right',
	(string) Settings::sanitize( array( 'position' => '__proto__' ) )['position']
);
check(
	'a contact mode that is not one of the three falls back to off',
	Settings::CONTACT_OFF,
	(string) Settings::sanitize( array( 'contact' => 'constructor' ) )['contact']
);
check(
	'a colour that is not a hex colour falls back to the default',
	'#2563eb',
	(string) Settings::sanitize( array( 'primary_color' => 'javascript:alert(1)' ) )['primary_color']
);

// The shortcut is not an allow-list but a shape, and the shape is the defence:
// anything with a character outside `[a-z0-9+]` is a typo, and a typo restores
// the default rather than saving a combination nobody can press.
check(
	'a shortcut of __proto__ is not a shortcut',
	Settings::DEFAULT_SHORTCUT,
	(string) Settings::sanitize( array( 'shortcut' => '__proto__' ) )['shortcut']
);
check(
	'an empty shortcut means no shortcut',
	'',
	(string) Settings::sanitize( array( 'shortcut' => '' ) )['shortcut']
);
check(
	'a real shortcut survives',
	'mod+shift+b',
	(string) Settings::sanitize( array( 'shortcut' => ' MOD+Shift+B ' ) )['shortcut']
);

// No role chosen means every logged-in user, which is what the plugin did before
// the setting existed. So a list must never become empty by accident: a role the
// site does not have right now is kept.
check( 'no roles chosen by default', array(), Settings::defaults()['roles'] );
check( 'a missing role list means no roles chosen', array(), Settings::sanitize( array() )['roles'] );
check( 'a role list that is not a list means no roles chosen', array(), Settings::sanitize( array( 'roles' => 'administrator' ) )['roles'] );
check(
	'roles survive, unknown ones too, without blanks, duplicates or nested values',
	array( 'administrator', 'shop_manager' ),
	Settings::sanitize( array( 'roles' => array( 'administrator', '', ' shop_manager ', 'administrator', array( 'editor' ), 7 ) ) )['roles']
);

// A value that cannot be used leaves the setting as it was, and says so. Before,
// a mistyped colour became the default and a mistyped address became nothing,
// both without a word.
$stored = array(
	'locale'          => 'da',
	'primary_color'   => '#ff0000',
	'position'        => 'top-left',
	'logo_url'        => 'https://example.test/logo.png',
	'shortcut'        => 'mod+k',
	'contact'         => 'optional',
	'signing_keys'    => 'a-key',
	'email_recipient' => 'old@example.test',
);
$bad    = array(
	'locale'          => 'kl',
	'contact'         => 'maybe',
	'position'        => 'middle',
	'primary_color'   => 'blaa',
	'logo_url'        => 'logo.png',
	'shortcut'        => 'mod+!',
	'signing_keys'    => str_repeat( 'k', 201 ),
	'email_recipient' => 'not-an-address',
);
foreach ( $bad as $key => $value ) {
	$errors = array();
	$saved  = Settings::sanitize( array_merge( $stored, array( $key => $value ) ) );
	check( "a bad $key keeps the one that was there", $stored, array_intersect_key( $saved, $stored ) );
	check( "and gives $key an error of its own", array( "bugbottle_$key", 'bugbottle_rest_saved' ), array_keys( $errors ) );
	check( "which names what was typed in $key, unless it is a key", 'signing_keys' !== $key, str_contains( $errors[ "bugbottle_$key" ][1] ?? '', $value ) );
}

$errors = array();
Settings::sanitize( $bad );
check( 'eight bad fields give eight errors and one line about the rest', 9, count( $errors ) );

$errors = array();
Settings::sanitize( array( 'primary_color' => '<b>red</b>' ) );
check( 'what was typed is escaped in the message', true, str_contains( $errors['bugbottle_primary_color'][1], '&lt;b&gt;red' ) );

$errors = array();
Settings::sanitize( array( 'primary_color' => str_repeat( 'æ', 101 ) ) );
check( 'a long value is cut to 100 characters in the message', true, str_contains( $errors['bugbottle_primary_color'][1], '&quot;' . str_repeat( 'æ', 99 ) . '…&quot;' ) );

foreach ( array( 'https://', 'https:///logo.png', 'https://not a url', 'https://?x' ) as $value ) {
	$errors = array();
	$saved  = Settings::sanitize( array( 'logo_url' => $value ) );
	check( "a logo address without a host is refused: $value", array( $stored['logo_url'], true ), array( $saved['logo_url'], isset( $errors['bugbottle_logo_url'] ) ) );
}
foreach ( array( 'https://example.test', 'HTTP://example.test:8080/my logo.png?v=2' ) as $value ) {
	check( "a logo address with one is saved: $value", $value, Settings::sanitize( array( 'logo_url' => $value ) )['logo_url'] );
}

$errors = array();
$saved  = Settings::sanitize( $stored );
check( 'good values are saved', $stored, array_intersect_key( $saved, $stored ) );
check( 'without an error', array(), $errors );

$saved = Settings::sanitize( array_merge( $stored, array( 'primary_color' => '', 'logo_url' => '', 'shortcut' => '', 'signing_keys' => '', 'email_recipient' => '' ) ) );
check( 'an emptied field is emptied', array( '', '', '', '' ), array( $saved['logo_url'], $saved['shortcut'], $saved['signing_keys'], $saved['email_recipient'] ) );
check( 'an emptied colour is the default', '#2563eb', $saved['primary_color'] );
check( 'and none of that is an error', array(), $errors );

echo "\n$total checks, $failures failed\n";
exit( $failures > 0 ? 1 : 0 );
