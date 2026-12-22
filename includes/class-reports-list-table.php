<?php
/**
 * The list of reports, as a plain `WP_List_Table` rather than the post-type
 * list screen — the post type has `show_ui` off, so there is no list screen to
 * customise, and the columns here are report fields rather than post fields.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// `WP_List_Table` is an admin class core loads on demand, not on every
// request, so a plugin that extends it has to ask for the file itself.
if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Type, title, page, reporter, date and status.
 */
final class Reports_List_Table extends \WP_List_Table {

	private const PER_PAGE = 20;

	/** Names the table for the markup core prints around it. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'bugbottle_report',
				'plural'   => 'bugbottle_reports',
				'ajax'     => false,
			)
		);
	}

	/**
	 * The columns and their headings.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'       => '<input type="checkbox">',
			'title'    => __( 'Report', 'bugbottle' ),
			'type'     => __( 'Type', 'bugbottle' ),
			'page'     => __( 'Page', 'bugbottle' ),
			'reporter' => __( 'Reporter', 'bugbottle' ),
			'date'     => __( 'Date', 'bugbottle' ),
			'status'   => __( 'Status', 'bugbottle' ),
		);
	}

	/**
	 * The column that carries the row actions, and the one a phone shows. It has
	 * to come right after the checkboxes, or the ones before it overlap there.
	 */
	protected function get_default_primary_column_name(): string {
		return 'title';
	}

	/**
	 * What can be done with the ticked reports.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return array( 'delete' => __( 'Delete permanently', 'bugbottle' ) );
	}

	/** Queries the page of reports the request asked for. */
	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'title' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters, not a state change.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args = array(
			'post_type'      => Storage::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( Storage::STATUS_OPEN === $status || Storage::STATUS_DONE === $status ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => Storage::META_STATUS,
					'value' => $status,
				),
			);
		}

		$query       = new \WP_Query( $args );
		$this->items = $query->posts;

		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * The status links above the table.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$current = isset( $_GET['status'] ) ? sanitize_key( (string) $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base    = admin_url( 'admin.php?page=bugbottle' );
		$views   = array();
		foreach ( array(
			''                   => __( 'All', 'bugbottle' ),
			Storage::STATUS_OPEN => __( 'Open', 'bugbottle' ),
			Storage::STATUS_DONE => __( 'Done', 'bugbottle' ),
		) as $key => $label ) {
			$url           = '' === $key ? $base : add_query_arg( 'status', $key, $base );
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( $url ),
				$current === $key ? ' class="current"' : '',
				esc_html( $label )
			);
		}
		return $views;
	}

	/** Only seen under a status filter: a site with no reports gets no table. */
	public function no_items(): void {
		esc_html_e( 'No reports with this status.', 'bugbottle' );
	}

	/**
	 * The checkbox for the bulk action.
	 *
	 * @param \WP_Post $item The report.
	 */
	public function column_cb( $item ): string {
		return sprintf(
			'<input type="checkbox" id="cb-select-%1$d" name="reports[]" value="%1$d"><label for="cb-select-%1$d"><span class="screen-reader-text">%2$s</span></label>',
			$item->ID,
			/* translators: %s: the title of the report */
			esc_html( sprintf( __( 'Select %s', 'bugbottle' ), get_the_title( $item ) ) )
		);
	}

	/**
	 * The delete link under a report's title.
	 *
	 * @param \WP_Post $item        The report.
	 * @param string   $column_name Column being rendered.
	 * @param string   $primary     The primary column.
	 */
	protected function handle_row_actions( $item, $column_name, $primary ): string {
		if ( $primary !== $column_name ) {
			return '';
		}
		$url     = add_query_arg(
			array(
				'action' => 'bugbottle_delete',
				'report' => $item->ID,
			),
			admin_url( 'admin-post.php' )
		);
		$actions = array(
			'delete' => sprintf(
				'<a href="%1$s" class="submitdelete" aria-label="%2$s" onclick="return confirm(%3$s)">%4$s</a>',
				esc_url( wp_nonce_url( $url, 'bugbottle_delete_' . $item->ID ) ),
				/* translators: %s: the title of the report */
				esc_attr( sprintf( __( 'Delete %s permanently', 'bugbottle' ), get_the_title( $item ) ) ),
				esc_attr( (string) wp_json_encode( __( 'Delete this report and its screenshot? This cannot be undone.', 'bugbottle' ) ) ),
				esc_html__( 'Delete permanently', 'bugbottle' )
			),
		);
		// Comes with the button that unfolds the row on a phone.
		return $this->row_actions( $actions );
	}

	/**
	 * Every cell except the title.
	 *
	 * @param \WP_Post $item        The report.
	 * @param string   $column_name Column name.
	 */
	public function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'type':
				return esc_html( Admin::type_label( (string) get_post_meta( $item->ID, Storage::META_TYPE, true ) ) );

			case 'page':
				$context = json_decode( (string) get_post_meta( $item->ID, Storage::META_CONTEXT, true ), true );
				$url     = is_array( $context ) && isset( $context['url'] ) ? (string) $context['url'] : '';
				return '' === $url ? '—' : '<code>' . esc_html( $url ) . '</code>';

			case 'reporter':
				return esc_html( Email::reporter_name( (int) get_post_meta( $item->ID, Storage::META_REPORTER, true ) ) );

			case 'date':
				return esc_html( get_the_time( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item ) );

			case 'status':
				$status = Storage::status( $item->ID );
				return Storage::STATUS_DONE === $status
					? esc_html__( 'Done', 'bugbottle' )
					: '<strong>' . esc_html__( 'Open', 'bugbottle' ) . '</strong>';

			default:
				return '';
		}
	}

	/**
	 * The title cell, linking to the detail screen.
	 *
	 * @param \WP_Post $item The report.
	 */
	public function column_title( $item ): string {
		$url = add_query_arg(
			array(
				'page'   => 'bugbottle',
				'report' => $item->ID,
			),
			admin_url( 'admin.php' )
		);
		return sprintf(
			'<a href="%s"><strong>%s</strong></a>',
			esc_url( $url ),
			esc_html( get_the_title( $item ) )
		);
	}
}
