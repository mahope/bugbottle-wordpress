<?php
/**
 * Tools → Export Personal Data and Tools → Erase Personal Data.
 *
 * A report belongs to an email address when the user with that address sent it,
 * or when the address is in the contact line. An address that is only mentioned
 * in the message does not count: that is somebody the report is about, or the
 * recipient of a mail that failed, and not the reporter.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The personal data exporter and eraser.
 */
final class Privacy {

	private const ID = 'bugbottle';

	/** Reports per request. WordPress asks again until it is told it is done. */
	private const PER_PAGE = 50;

	/** The fields of a report that are stored as JSON, apart from the extra ones. */
	private const RECORDED = array( 'context', 'console', 'elements', 'breadcrumbs', 'network', 'perf', 'storage', 'notes' );

	/**
	 * Adds the exporter to the ones WordPress runs.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Bug reports', 'bugbottle' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser to the ones WordPress runs.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Bug reports', 'bugbottle' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One batch of the reports that belong to an address.
	 *
	 * @param string $email Address the request is about.
	 * @param int    $page  Which batch, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		// One more than a batch, which says whether there is another.
		$email   = trim( (string) $email );
		$user_id = self::user_id( $email );
		$ids     = self::candidates( $email, $user_id, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE + 1 );
		$data    = array();
		foreach ( array_slice( $ids, 0, self::PER_PAGE ) as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post && self::belongs_to( $id, $email, $user_id ) ) {
				$data[] = array(
					'group_id'          => 'bugbottle-reports',
					'group_label'       => __( 'Bug reports', 'bugbottle' ),
					'group_description' => __( 'Reports sent with the report panel on this site.', 'bugbottle' ),
					'item_id'           => 'bugbottle-report-' . $id,
					'data'              => self::fields( $post ),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $ids ) <= self::PER_PAGE,
		);
	}

	/**
	 * Deletes the reports whole. What a reporter wrote, the page they were on
	 * and the picture of it are all about them, so there is no part to keep.
	 *
	 * The page number is not used: every request deletes what it found, so the
	 * next one starts from the front of what is left.
	 *
	 * @param string $email Address the request is about.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email ): array {
		$email    = trim( (string) $email );
		$user_id  = self::user_id( $email );
		$removed  = 0;
		$retained = 0;
		// Those that stay, for whatever reason, are what the next batch skips.
		$passed = 0;
		$done   = true;
		do {
			$ids   = self::candidates( $email, $user_id, $passed, self::PER_PAGE );
			$found = count( $ids );
			foreach ( $ids as $id ) {
				if ( ! self::belongs_to( $id, $email, $user_id ) ) {
					++$passed;
					continue;
				}
				if ( $removed >= self::PER_PAGE ) {
					$done = false;
					break 2;
				}
				if ( Storage::delete( $id ) ) {
					++$removed;
				} else {
					++$retained;
					++$passed;
				}
			}
		} while ( self::PER_PAGE === $found );

		$messages = array();
		if ( $done && $retained > 0 ) {
			$messages[] = sprintf(
				/* translators: %s: number of reports */
				_n(
					'%s bug report could not be deleted. Check that the server may delete files in the uploads folder.',
					'%s bug reports could not be deleted. Check that the server may delete files in the uploads folder.',
					$retained,
					'bugbottle'
				),
				number_format_i18n( $retained )
			);
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $retained > 0,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * The user with an address, or 0.
	 *
	 * @param string $email Address the request is about.
	 */
	private static function user_id( string $email ): int {
		$user = is_email( $email ) ? get_user_by( 'email', $email ) : false;
		return $user instanceof \WP_User ? $user->ID : 0;
	}

	/**
	 * A batch of the reports that may belong to an address, oldest first: those
	 * its user sent, and those with the address anywhere in the contact line.
	 * `belongs_to()` has the last word on each.
	 *
	 * @param string $email   Address the request is about.
	 * @param int    $user_id The user with that address, or 0.
	 * @param int    $offset  How many to skip.
	 * @param int    $number  How many to return at most.
	 * @return int[]
	 */
	private static function candidates( string $email, int $user_id, int $offset, int $number ): array {
		if ( ! is_email( $email ) ) {
			return array();
		}
		$meta = array(
			'relation' => 'OR',
			array(
				'key'     => Storage::META_CONTACT,
				'value'   => $email,
				'compare' => 'LIKE',
			),
		);
		if ( $user_id > 0 ) {
			$meta[] = array(
				'key'   => Storage::META_REPORTER,
				'value' => (string) $user_id,
			);
		}
		return get_posts(
			array(
				'post_type'   => Storage::POST_TYPE,
				'post_status' => array_values( get_post_stati() ),
				'numberposts' => $number,
				'offset'      => $offset,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
				'meta_query'  => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
	}

	/**
	 * Whether a report belongs to an address. The contact line is free text, so
	 * the address may have words around it. A line where it is the tail or the
	 * start of a longer address is about somebody else.
	 *
	 * @param int    $id      The stored report.
	 * @param string $email   Address the request is about.
	 * @param int    $user_id The user with that address, or 0.
	 */
	private static function belongs_to( int $id, string $email, int $user_id ): bool {
		if ( $user_id > 0 && (int) get_post_meta( $id, Storage::META_REPORTER, true ) === $user_id ) {
			return true;
		}
		$pattern = '/(?<![\p{L}\p{N}.!#$%&\'*+\/=?^_`{|}~-])' . preg_quote( $email, '/' ) . '(?![\p{L}\p{N}_-]|\.[\p{L}\p{N}])/iu';
		return 1 === preg_match( $pattern, (string) get_post_meta( $id, Storage::META_CONTACT, true ) );
	}

	/**
	 * Everything stored about one report, as the rows of the export. The export
	 * is an HTML page and WordPress strips tags from the values, so they are
	 * escaped here: a report about a `<button>` should still say so.
	 *
	 * The Markdown is for reading and leaves some of it out, such as all but the
	 * first frames of a stack, so what the browser recorded follows as JSON.
	 *
	 * @param \WP_Post $post The stored report.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function fields( \WP_Post $post ): array {
		$report   = Storage::to_report( $post );
		$contact  = Validator::contact( $report['contact'] );
		$recorded = array_filter( array_intersect_key( $report, array_flip( self::RECORDED ) ) );
		$rows     = array(
			__( 'Type', 'bugbottle' )     => Admin::type_label( $report['type'] ),
			__( 'Date', 'bugbottle' )     => (string) get_the_time( 'c', $post ),
			__( 'Status', 'bugbottle' )   => Storage::STATUS_DONE === $report['status'] ? __( 'Done', 'bugbottle' ) : __( 'Open', 'bugbottle' ),
			__( 'Reporter', 'bugbottle' ) => Email::reporter_name( $report['reporter'] ),
			__( 'Contact', 'bugbottle' )  => (string) $contact,
			__( 'Report', 'bugbottle' )   => Markdown::render( $report, array( 'heading_level' => 0 ) ),
		);
		if ( array() !== $recorded ) {
			$rows[ __( 'Recorded by the browser, in full', 'bugbottle' ) ] = (string) wp_json_encode( $recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		if ( '' !== $report['screenshot'] ) {
			$rows[ __( 'Screenshot', 'bugbottle' ) ] = __( 'A picture of the page is stored with this report. It is not part of this export; ask the site for a copy.', 'bugbottle' );
		}

		$fields = array();
		// One after the other, not merged: an app may call a field "Type" too.
		foreach ( array( $rows, $report['extra'] ) as $group ) {
			foreach ( $group as $name => $value ) {
				if ( '' !== (string) $value ) {
					$fields[] = array(
						'name'  => (string) $name,
						'value' => nl2br( esc_html( (string) $value ) ),
					);
				}
			}
		}
		return $fields;
	}
}
