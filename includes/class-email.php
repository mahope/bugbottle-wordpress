<?php
/**
 * Sending a report on by email, through `wp_mail` so a site's existing SMTP
 * plugin handles delivery.
 *
 * The mail is HTML, see `class-email-template.php`, with the Markdown rendering
 * as its plain-text part: that reads perfectly well as text, and it pastes
 * straight into a GitHub issue, which is where most of these end up.
 *
 * A report's mail is sent after the reporter has been answered, so nobody
 * waits for a slow SMTP server. That also means nobody is there to see it fail,
 * so the last failure is kept for a notice in wp-admin.
 *
 * When the report carries a contact line that looks like an email address, the
 * mail is sent with it as `Reply-To`, so hitting reply answers the reporter
 * rather than the site. That is the same rule the library's Resend sink
 * follows, with the same permissive test.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report notifications.
 */
final class Email {

	/** The cron event that sends the mail of one report. */
	public const EVENT = 'bugbottle_send_report';

	/** Why the last mail failed. Gone as soon as one is sent. */
	public const FAILURE_OPTION = 'bugbottle_mail_failure';

	/**
	 * Reports to mail when this request has been answered.
	 *
	 * @var int[]
	 */
	private static array $pending = array();

	/**
	 * Mails a report once the request it arrived in has been answered.
	 *
	 * PHP-FPM and LiteSpeed can close the connection and carry on, so there it
	 * is sent on `shutdown`. Anywhere else `shutdown` still holds the
	 * connection open, and a cron event does it instead. The event is started
	 * at once rather than left for the next visitor.
	 *
	 * @param int $post_id The stored report.
	 */
	public static function queue_report( int $post_id ): void {
		if ( '' === self::recipient() ) {
			return;
		}
		if ( ! self::can_finish_request() && true === wp_schedule_single_event( time(), self::EVENT, array( $post_id ) ) ) {
			if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
				spawn_cron();
			}
			return;
		}
		if ( array() === self::$pending ) {
			// Last, because nothing printed after this reaches the browser.
			add_action( 'shutdown', array( self::class, 'send_pending' ), PHP_INT_MAX );
		}
		self::$pending[] = $post_id;
	}

	/** Answers the request, then sends what `queue_report()` kept. */
	public static function send_pending(): void {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		$pending       = self::$pending;
		self::$pending = array();
		foreach ( $pending as $post_id ) {
			self::send_report( $post_id );
		}
	}

	/** Where reports are mailed, or an empty string when they are not. */
	private static function recipient(): string {
		$recipient = Settings::string( 'email_recipient' );
		return is_email( $recipient ) ? $recipient : '';
	}

	/** Whether PHP can close the connection and carry on. */
	private static function can_finish_request(): bool {
		return function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
	}

	/**
	 * Emails one stored report to the configured recipient.
	 *
	 * @param int $post_id The stored report.
	 * @return bool False when there is no recipient, no such report, or
	 *              `wp_mail` refused it.
	 */
	public static function send_report( int $post_id ): bool {
		$recipient = self::recipient();
		if ( '' === $recipient ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || Storage::POST_TYPE !== $post->post_type ) {
			return false;
		}

		$report = Storage::to_report( $post );

		// The site's language, not that of whoever sent the report.
		$switched = switch_to_locale( get_locale() );

		$facts = array(
			'Site'     => self::site_name(),
			'Reporter' => self::reporter_name( (int) $report['reporter'] ),
		);

		// The email deliberately carries no link to the picture itself. The
		// screenshot route requires `manage_options` through a cookie session
		// plus a REST nonce, so a raw URL sitting in an inbox answers 401 for
		// every recipient, signed in or not. The picture is one click behind
		// the admin link below, under the same capability that guards it.
		if ( '' !== $report['screenshot'] ) {
			$facts['Screenshot'] = 'attached, in admin';
		}

		// A reply to the notification should reach the person who wrote the
		// report, not whoever the site sends mail as. Only when the line is
		// plausibly an address: a `Reply-To` of "ring me on 12345678" is a
		// malformed header, and the line is in the body either way.
		$headers = array();
		$contact = Validator::contact( $report['contact'] ?? null );
		if ( null !== $contact && Validator::looks_like_email( $contact ) ) {
			$headers[] = 'Reply-To: ' . trim( $contact );
		}

		$sent = self::deliver(
			$recipient,
			$report,
			Markdown::title_for( $report['type'], $report['message'] ),
			__( 'Open the report', 'bugbottle' ),
			admin_url( 'admin.php?page=bugbottle&report=' . $post_id ),
			$facts,
			$headers
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}

	/**
	 * Sends a mail in the same layout to show that mail works, without storing
	 * a report. Sent at once: whoever pressed the button is waiting to be told.
	 *
	 * @param string $recipient Where to send it.
	 */
	public static function send_test( string $recipient ): bool {
		$switched = switch_to_locale( get_locale() );
		$message  = __( 'This is a test mail', 'bugbottle' );
		$sent     = self::deliver(
			$recipient,
			array(
				'type'    => 'other',
				'message' => $message . "\n\n" . __( 'It was sent from the Bugbottle settings. Reports arrive in the same layout, along with what the browser recorded.', 'bugbottle' ),
				'context' => array( 'url' => home_url( '/' ) ),
			),
			$message,
			__( 'Open bug reports', 'bugbottle' ),
			admin_url( 'admin.php?page=bugbottle' ),
			array( 'Site' => self::site_name() ),
			array()
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}

	/**
	 * Hands one mail to `wp_mail` and remembers why, if it fails.
	 *
	 * @param string                $recipient Where to send it.
	 * @param array<string, mixed>  $report    The report.
	 * @param string                $title     The report's title, for the subject.
	 * @param string                $button    The label of the button.
	 * @param string                $url       Where the button goes.
	 * @param array<string, string> $facts     What the site knows about it.
	 * @param string[]              $headers   Extra mail headers.
	 */
	private static function deliver( string $recipient, array $report, string $title, string $button, string $url, array $facts, array $headers ): bool {
		$subject = sprintf(
			/* translators: 1: site name, 2: report title */
			__( '[%1$s] %2$s', 'bugbottle' ),
			self::site_name(),
			$title
		);
		$html = Email_Template::render(
			$report,
			array(
				'subject' => $subject,
				/* translators: %s: site name */
				'intro'   => sprintf( __( 'A report from %s', 'bugbottle' ), self::site_name() ),
				'lang'    => str_replace( '_', '-', get_locale() ),
				'button'  => $button,
				'url'     => $url,
				'facts'   => $facts,
			)
		);
		$text = Markdown::render(
			$report,
			array(
				'facts'            => $facts + array( 'In admin' => $url ),
				'collapse_console' => false,
				'heading_level'    => 0,
			)
		);

		$reason = '';
		// `wp_mail` takes one body. The other goes on the mailer itself.
		$add_text   = static function ( $mailer ) use ( $text ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		};
		$on_failure = static function ( $error ) use ( &$reason ): void {
			$reason = $error->get_error_message();
		};
		add_action( 'phpmailer_init', $add_text );
		add_action( 'wp_mail_failed', $on_failure );
		$sent = (bool) wp_mail( $recipient, $subject, $html, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers ) );
		remove_action( 'phpmailer_init', $add_text );
		remove_action( 'wp_mail_failed', $on_failure );

		if ( $sent ) {
			self::forget_failure();
		} else {
			update_option(
				self::FAILURE_OPTION,
				array(
					'time'   => time(),
					'reason' => mb_substr( $reason, 0, 300 ),
				),
				false
			);
		}
		return $sent;
	}

	/**
	 * Why the last mail failed, or null when it did not. The reason is empty
	 * when `wp_mail` gave none.
	 *
	 * @return array{time: int, reason: string}|null
	 */
	public static function failure(): ?array {
		$failure = get_option( self::FAILURE_OPTION );
		return is_array( $failure ) && isset( $failure['time'], $failure['reason'] )
			? array(
				'time'   => (int) $failure['time'],
				'reason' => (string) $failure['reason'],
			)
			: null;
	}

	/** Also runs when the settings change, which may be the fix. */
	public static function forget_failure(): void {
		delete_option( self::FAILURE_OPTION );
	}

	/** The site name as text. WordPress stores it with its entities encoded. */
	private static function site_name(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * A display name for the reporter, or "not logged in" when there was none.
	 *
	 * @param int $user_id The user id, 0 when nobody was logged in.
	 */
	public static function reporter_name( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return __( 'Not logged in', 'bugbottle' );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			/* translators: %d: user id */
			return sprintf( __( 'User %d', 'bugbottle' ), $user_id );
		}
		return $user->display_name . ' <' . $user->user_email . '>';
	}
}
