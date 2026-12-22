<?php
/**
 * A report as an HTML mail. A PHP port of `src/sinks/email.ts` in the bugbottle
 * library, so a report looks the same whichever of the two sent it.
 *
 * A mail client is not a browser: classic Outlook lays out with Word, Gmail
 * drops what it does not like, and several of them recolour a message for dark
 * mode without asking. So this is tables with inline styles, and the one
 * `<style>` block holds only what a client may ignore without the mail falling
 * apart. Every table is `table-layout: fixed` and every value may break
 * anywhere, because a selector or a console line with no space in it would
 * otherwise push the whole mail wider than a phone.
 *
 * Nothing is loaded from anywhere, so the name is set as text rather than as a
 * logo that would report back each time somebody opened the mail.
 *
 * Everything in a report was written by a stranger. All of it goes through
 * `Validator` and then `escape()`, and none of it becomes a link.
 *
 * The section headings and the labels are not translated, for the reason
 * `class-markdown.php` gives. What the caller passes in is.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The layout of the mails the plugin sends.
 */
final class Email_Template {

	/**
	 * How many entries each list shows, newest kept. A mail that is still over
	 * `MAX_BYTES` is rendered again with fewer; the text part has them all.
	 */
	private const MAX_LINES = 10;

	/** Gmail cuts a message off at about 102 kB. */
	private const MAX_BYTES = 100000;

	/**
	 * One element or one line of key names can be thousands of characters, so
	 * they are clipped at this many for each list entry allowed.
	 */
	private const CHARS_PER_LINE = 100;

	/** What an inbox shows after the subject, before it runs out of room. */
	private const MAX_PREHEADER = 140;

	private const SANS  = "'Source Sans 3','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
	private const SERIF = "Newsreader,Georgia,'Times New Roman',serif";
	private const MONO  = "Menlo,Consolas,'Courier New',monospace";

	/** Lets a token with no space in it break; Outlook only knows the first. */
	private const WRAP = 'word-break:break-word;overflow-wrap:anywhere';

	private const TABLE = 'role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"';

	/** The colours are the ones bugbottle.dev uses, light and dark. */
	private const HEAD_STYLE = ':root{color-scheme:light dark;supported-color-schemes:light dark}
code{font-family:' . self::MONO . ';font-size:13px}
@media (max-width:620px){.bb-pad{padding-left:20px!important;padding-right:20px!important}}
@media (prefers-color-scheme:dark){
.bb-page{background-color:#071a16!important}
.bb-card{background-color:#0c2620!important;border-color:#c22a44 #1e3b34 #1e3b34!important}
.bb-ink{color:#e3ece8!important}
.bb-muted{color:#a2bab2!important}
.bb-link{color:#ff8898!important}
.bb-rule{border-color:#1e3b34!important}
.bb-button{background-color:#c22a44!important}
.bb-slab{background-color:#041310!important}
}
[data-ogsb] .bb-page{background-color:#071a16!important}
[data-ogsb] .bb-card{background-color:#0c2620!important}
[data-ogsb] .bb-button{background-color:#c22a44!important}
[data-ogsb] .bb-slab{background-color:#041310!important}
[data-ogsc] .bb-ink{color:#e3ece8!important}
[data-ogsc] .bb-muted{color:#a2bab2!important}
[data-ogsc] .bb-link{color:#ff8898!important}';

	/**
	 * Renders the mail.
	 *
	 * @param array<string, mixed>                                                                                           $report The report, raw or stored.
	 * @param array{subject: string, intro: string, lang: string, button: string, url: string, facts: array<string, string>} $parts  What the caller says around it, as plain text.
	 */
	public static function render( array $report, array $parts ): string {
		$max_lines = self::MAX_LINES;
		$html      = self::document( $report, $parts, $max_lines );
		// The message and the facts are never cut, so this ends at one line of
		// each list rather than at a promise.
		$bytes = strlen( $html );
		while ( $max_lines > 1 && $bytes > self::MAX_BYTES ) {
			$max_lines = intdiv( $max_lines, 2 );
			$html      = self::document( $report, $parts, $max_lines );
			$bytes     = strlen( $html );
		}
		return $html;
	}

	/**
	 * Not `esc_html()`, which leaves an entity somebody typed as it is and so
	 * shows a report about `&lt;` as one about `<`.
	 *
	 * @param string $text Plain text.
	 */
	private static function escape( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * One line from the Markdown renderer: escaped, with its code spans kept.
	 * Escaping comes first, so the only tags in the result are the ones added
	 * here.
	 *
	 * @param string $line A line of Markdown.
	 */
	private static function inline( string $line ): string {
		return (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', self::escape( $line ) );
	}

	/**
	 * Cuts a text that is too long, with an ellipsis.
	 *
	 * @param string $text The text.
	 * @param int    $max  Longest it may be, in characters.
	 */
	private static function clip( string $text, int $max ): string {
		return mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…' : $text;
	}

	/**
	 * A section: its heading and whatever goes under it, as one table row.
	 *
	 * @param string $heading The heading, as text.
	 * @param string $body    What goes under it, as finished HTML.
	 */
	private static function section( string $heading, string $body ): string {
		return '<tr><td class="bb-pad" style="padding:0 32px 28px">' . "\n"
			. '<h2 class="bb-ink" style="margin:0 0 10px;font-family:' . self::SANS . ';font-size:16px;line-height:22px;font-weight:bold;color:#0d2a24">' . self::escape( $heading ) . "</h2>\n"
			. $body . "\n</td></tr>\n";
	}

	/**
	 * Label and value rows.
	 *
	 * @param array<int, array{0: string, 1: string}> $entries Labels as text, values as finished HTML.
	 */
	private static function rows( array $entries ): string {
		$cell = 'padding:8px 0;border-top:1px solid #d3dcd6;font-family:' . self::SANS . ';font-size:14px;line-height:20px;vertical-align:top;' . self::WRAP;
		$body = '';
		foreach ( $entries as list( $label, $value ) ) {
			$body .= '<tr><td class="bb-muted bb-rule" width="34%" style="' . $cell . ';padding-right:12px;color:#4a635d">' . self::escape( $label ) . '</td>'
				. '<td class="bb-ink bb-rule" style="' . $cell . ';color:#0d2a24">' . $value . "</td></tr>\n";
		}
		return '<table ' . self::TABLE . ' style="table-layout:fixed">' . "\n" . $body . '</table>';
	}

	/**
	 * One paragraph per line, for the evidence that is a list.
	 *
	 * @param string[] $items Finished HTML.
	 */
	private static function lines( array $items ): string {
		$open = '<p class="bb-ink" style="margin:0 0 8px;font-family:' . self::SANS . ';font-size:14px;line-height:20px;color:#0d2a24;' . self::WRAP . '">';
		return $open . implode( "</p>\n" . $open, $items ) . '</p>';
	}

	/**
	 * A section with the newest entries of a list, and a heading that says when
	 * that is not all of them. Nothing at all for an empty list.
	 *
	 * @param string            $heading The heading, as text.
	 * @param array<int, mixed> $all     Every entry.
	 * @param int               $max     How many entries to keep.
	 * @param callable          $body    Renders the entries kept.
	 * @phpstan-param callable(array<int, mixed>): string $body
	 */
	private static function newest( string $heading, array $all, int $max, callable $body ): string {
		if ( array() === $all ) {
			return '';
		}
		if ( count( $all ) > $max ) {
			$heading .= sprintf( ' (last %d of %d)', $max, count( $all ) );
		}
		return self::section( $heading, $body( array_slice( $all, -$max ) ) );
	}

	/**
	 * The console on a dark ground, a paragraph for each entry.
	 *
	 * @param array<int, array<string, mixed>> $entries Validated console entries.
	 */
	private static function console_block( array $entries ): string {
		$body = '';
		foreach ( $entries as $entry ) {
			$colour = 'error' === $entry['level'] ? '#ff8898' : '#8fd0bc';
			$body  .= '<p style="margin:0 0 12px;font-family:' . self::MONO . ';font-size:12px;line-height:18px;color:#d7e5df;white-space:pre-wrap;' . self::WRAP . '">'
				. '<span style="color:' . $colour . '">' . self::escape( rtrim( $entry['level'] . ' ' . $entry['ts'] ) ) . '</span><br>'
				. self::escape( $entry['message'] );
			$frames = is_array( $entry['stack'] ?? null ) ? $entry['stack'] : array();
			foreach ( array_slice( $frames, 0, Markdown::MAX_RENDERED_STACK_FRAMES ) as $frame ) {
				$body .= '<br>at ' . self::escape( ( isset( $frame['fn'] ) ? $frame['fn'] . ' ' : '' ) . $frame['file'] . ':' . $frame['line'] . ':' . $frame['col'] );
			}
			$body .= "</p>\n";
		}
		return '<table ' . self::TABLE . ' style="table-layout:fixed"><tr><td class="bb-slab" bgcolor="#0d2a24" style="padding:16px 16px 4px;background-color:#0d2a24;border-radius:4px">' . "\n"
			. $body . '</td></tr></table>';
	}

	/**
	 * Outlook draws the VML shape and everything else draws the padded link.
	 *
	 * @param string $label The label, as text.
	 * @param string $url   Where it goes.
	 */
	private static function button( string $label, string $url ): string {
		$href = self::escape( $url );
		$text = self::escape( $label );
		return '<!--[if mso]><v:roundrect xmlns:w="urn:schemas-microsoft-com:office:word" href="' . $href . '" style="height:44px;v-text-anchor:middle;width:220px" arcsize="10%" stroke="f" fillcolor="#a8102b"><w:anchorlock/><center style="color:#ffffff;font-family:Arial,sans-serif;font-size:16px;font-weight:bold">' . $text . "</center></v:roundrect><![endif]-->\n"
			. '<!--[if !mso]><!--><table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr><td class="bb-button" bgcolor="#a8102b" style="background-color:#a8102b;border-radius:4px"><a href="' . $href . '" style="display:block;padding:12px 22px;font-family:' . self::SANS . ';font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none">' . $text . '</a></td></tr></table><!--<![endif]-->';
	}

	/**
	 * The evidence, in the order the library's mail has it.
	 *
	 * @param array<string, mixed>  $report The report.
	 * @param array<string, string> $facts  The caller's own facts.
	 * @param int                   $max    How many entries each list shows.
	 */
	private static function sections( array $report, array $facts, int $max ): string {
		$max_chars = $max * self::CHARS_PER_LINE;
		// The Markdown lines are list items; a paragraph each needs no bullet.
		$plain = static fn( string $line ): string => self::inline( (string) preg_replace( '/^- /', '', $line ) );

		$rows = array();
		foreach ( Markdown::facts( $report ) as list( $label, $value ) ) {
			$rows[] = array( $label, self::inline( $value ) );
		}
		foreach ( $facts as $label => $value ) {
			$rows[] = array( $label, self::escape( $value ) );
		}
		$out = self::section( 'Environment', self::rows( $rows ) );

		$notes = Validator::notes( $report['notes'] ?? null );
		if ( array() !== $notes ) {
			$out .= self::section( 'Notes', self::lines( array_map( array( self::class, 'escape' ), $notes ) ) );
		}

		$elements = Validator::elements( $report['elements'] ?? null );
		$out     .= self::newest(
			'Element' . ( count( $elements ) > 1 ? 's' : '' ) . ' pointed at',
			$elements,
			$max,
			static fn( array $kept ): string => self::lines(
				array_map( static fn( array $element ): string => $plain( self::clip( Markdown::element_line( $element ), $max_chars ) ), $kept )
			)
		);
		$out     .= self::newest(
			'Console',
			Validator::console( $report['console'] ?? null ),
			$max,
			static fn( array $kept ): string => self::console_block( $kept )
		);
		$out     .= self::newest(
			'What happened before',
			Validator::breadcrumbs( $report['breadcrumbs'] ?? null ),
			$max,
			static fn( array $kept ): string => self::lines(
				array_map( static fn( array $crumb ): string => $plain( Markdown::breadcrumb_line( $crumb ) ), $kept )
			)
		);
		$out     .= self::newest(
			'Requests',
			Validator::network( $report['network'] ?? null ),
			$max,
			static fn( array $kept ): string => self::rows(
				array_map(
					static function ( array $entry ): array {
						$failed = empty( $entry['error'] ) ? '' : 'failed';
						$status = $entry['status'] > 0 ? (string) $entry['status'] : $failed;
						return array( trim( $entry['method'] . ' ' . $status ), '<code>' . self::escape( $entry['url'] ) . '</code> ' . (int) $entry['ms'] . ' ms' );
					},
					$kept
				)
			)
		);

		$perf = Validator::perf( $report['perf'] ?? null );
		$rows = array();
		foreach ( null === $perf ? array() : Markdown::perf_rows( $perf ) as list( $label, $value ) ) {
			$rows[] = array( $label, self::escape( $value ) );
		}
		if ( array() !== $rows ) {
			$out .= self::section( 'Performance', self::rows( $rows ) );
		}

		$storage = Validator::storage( $report['storage'] ?? null );
		$lines   = array();
		foreach ( null === $storage ? array() : Markdown::storage_lines( $storage ) as $line ) {
			$lines[] = self::inline( self::clip( $line, $max_chars ) );
		}
		if ( array() !== $lines ) {
			$out .= self::section( 'Storage', self::lines( $lines ) );
		}
		return $out;
	}

	/**
	 * The whole mail, with at most so many entries in each list.
	 *
	 * @param array<string, mixed>                                                                                           $report    The report.
	 * @param array{subject: string, intro: string, lang: string, button: string, url: string, facts: array<string, string>} $parts     See `render()`.
	 * @param int                                                                                                            $max_lines How many entries each list shows.
	 */
	private static function document( array $report, array $parts, int $max_lines ): string {
		$message = Validator::message( $report['message'] ?? null ) ?? '';
		$title   = Markdown::title_for( (string) ( $report['type'] ?? '' ), $message, array( 'type_in_title' => false ) );

		// The heading is the message's first line, so it is not said twice. A
		// line too long for a heading was clipped there and is printed whole.
		$parted = preg_split( '/\r\n|\r|\n/', $message, 2 );
		$first  = trim( $parted[0] ?? '' );
		$text   = $first === $title ? trim( $parted[1] ?? '' ) : $message;
		$body   = '' === $text ? '' : '<p class="bb-ink" style="margin:0 0 20px;font-family:' . self::SANS . ';font-size:16px;line-height:25px;color:#0d2a24;' . self::WRAP . '">'
			. preg_replace( '/\r\n|\r|\n/', '<br>', self::escape( $text ) ) . "</p>\n";

		$preheader = '' === $message ? $parts['intro'] : $message;
		$preheader = self::clip( trim( (string) preg_replace( '/\s+/', ' ', $preheader ) ), self::MAX_PREHEADER );

		return '<!DOCTYPE html>
<html lang="' . self::escape( $parts['lang'] ) . '" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no,date=no,address=no,email=no,url=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>' . self::escape( $parts['subject'] ) . '</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->
<style>' . self::HEAD_STYLE . '</style>
</head>
<body class="bb-page" bgcolor="#edf0ec" style="margin:0;padding:0;background-color:#edf0ec">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">' . self::escape( $preheader ) . str_repeat( '&#847;&zwnj;&nbsp;', 40 ) . '</div>
<table ' . self::TABLE . ' class="bb-page" bgcolor="#edf0ec" style="table-layout:fixed;background-color:#edf0ec"><tr><td align="center" style="padding:24px 12px">
<!--[if mso]><table role="presentation" width="600" border="0" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<div style="max-width:600px;margin:0 auto;text-align:left">
<table ' . self::TABLE . ' class="bb-card" bgcolor="#ffffff" style="table-layout:fixed;background-color:#ffffff;border:1px solid #d3dcd6;border-top:4px solid #a8102b;border-radius:4px">
<tr><td class="bb-pad" style="padding:24px 32px 20px">
<p class="bb-link" style="margin:0 0 6px;font-family:' . self::SERIF . ';font-size:20px;line-height:26px;font-weight:bold;color:#a8102b">bugbottle</p>
<p class="bb-muted" style="margin:0;font-family:' . self::SANS . ';font-size:14px;line-height:20px;color:#4a635d">' . self::escape( $parts['intro'] ) . '</p>
</td></tr>
<tr><td class="bb-pad" style="padding:0 32px 28px">
<h1 class="bb-ink" style="margin:0 0 ' . ( '' === $body ? 20 : 12 ) . 'px;font-family:' . self::SERIF . ';font-size:26px;line-height:32px;font-weight:bold;color:#0d2a24;' . self::WRAP . '">' . self::escape( $title ) . '</h1>
' . $body . self::button( $parts['button'], $parts['url'] ) . '
</td></tr>
' . self::sections( $report, $parts['facts'], $max_lines ) . '</table>
</div>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
';
	}
}
