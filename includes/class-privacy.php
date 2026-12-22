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
		$ids  = self::report_ids( (string) $email );
		$from = ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE;
		$data = array();
		foreach ( array_slice( $ids, $from, self::PER_PAGE ) as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post ) {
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
			'done' => $from + self::PER_PAGE >= count( $ids ),
		);
	}

	/**
	 * Deletes the reports whole. What a reporter wrote, the page they were on
	 * and the picture of it are all about them, so there is no part to keep.
	 *
	 * The page number is not used: every batch deletes what it found, so the
	 * next one starts from the front of what is left.
	 *
	 * @param string $email Address the request is about.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email ): array {
		$removed  = 0;
		$retained = 0;
		$done     = true;
		foreach ( self::report_ids( (string) $email ) as $id ) {
			if ( $removed >= self::PER_PAGE ) {
				$done = false;
				break;
			}
			if ( Storage::delete( $id ) ) {
				++$removed;
			} else {
				++$retained;
			}
		}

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
	 * The reports that belong to an address, oldest first.
	 *
	 * @param string $email Address the request is about.
	 * @return int[]
	 */
	private static function report_ids( string $email ): array {
		$email = trim( $email );
		if ( ! is_email( $email ) ) {
			return array();
		}

		$ids  = array();
		$user = get_user_by( 'email', $email );
		if ( $user instanceof \WP_User ) {
			$ids = self::query(
				array(
					'key'   => Storage::META_REPORTER,
					'value' => (string) $user->ID,
				)
			);
		}

		// The contact line is free text, so the address may have words around it.
		// The database finds the lines that contain it; the pattern leaves out
		// those where it is the tail or the start of a longer address.
		$pattern   = '/(?<![\p{L}\p{N}.!#$%&\'*+\/=?^_`{|}~-])' . preg_quote( $email, '/' ) . '(?![\p{L}\p{N}_-]|\.[\p{L}\p{N}])/iu';
		$mentioned = self::query(
			array(
				'key'     => Storage::META_CONTACT,
				'value'   => $email,
				'compare' => 'LIKE',
			)
		);
		foreach ( $mentioned as $id ) {
			if ( 1 === preg_match( $pattern, (string) get_post_meta( $id, Storage::META_CONTACT, true ) ) ) {
				$ids[] = $id;
			}
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * The reports that match one meta query clause.
	 *
	 * @param array<string, string> $meta One meta query clause.
	 * @return int[]
	 */
	private static function query( array $meta ): array {
		return get_posts(
			array(
				'post_type'   => Storage::POST_TYPE,
				'post_status' => array_values( get_post_stati() ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( $meta ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
	}

	/**
	 * Everything stored about one report, as the rows of the export. The export
	 * is an HTML page and WordPress strips tags from the values, so they are
	 * escaped here: a report about a `<button>` should still say so.
	 *
	 * @param \WP_Post $post The stored report.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function fields( \WP_Post $post ): array {
		$report  = Storage::to_report( $post );
		$contact = Validator::contact( $report['contact'] );
		$rows    = array(
			__( 'Type', 'bugbottle' )     => Admin::type_label( $report['type'] ),
			__( 'Date', 'bugbottle' )     => (string) get_the_time( 'c', $post ),
			__( 'Reporter', 'bugbottle' ) => Email::reporter_name( $report['reporter'] ),
			__( 'Contact', 'bugbottle' )  => (string) $contact,
			__( 'Report', 'bugbottle' )   => Markdown::render( $report, array( 'heading_level' => 0 ) ),
		);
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
