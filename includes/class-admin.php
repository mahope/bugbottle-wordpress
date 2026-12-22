<?php
/**
 * The admin screens: a list of reports, a detail view, and settings.
 *
 * These are rendered by hand rather than by the post editor. A report is a
 * record somebody reads once and marks done — the editor would offer to
 * rewrite it, and would put the screenshot in the media library, where it
 * would get a public URL.
 *
 * @package Bugbottle
 */

declare( strict_types=1 );

namespace Bugbottle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu, list screen, detail screen.
 */
final class Admin {

	public const PAGE = 'bugbottle';

	/** Adds the menu page and its settings submenu. */
	public static function register_menu(): void {
		$hook = add_menu_page(
			__( 'Bug reports', 'bugbottle' ),
			__( 'Bug reports', 'bugbottle' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render_page' ),
			'dashicons-warning',
			26
		);
		// Before any output, so the bulk action can end in a redirect.
		add_action( 'load-' . $hook, array( self::class, 'handle_bulk_delete' ) );

		add_submenu_page(
			self::PAGE,
			__( 'Bug reports', 'bugbottle' ),
			__( 'All reports', 'bugbottle' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render_page' )
		);

		add_submenu_page(
			self::PAGE,
			__( 'Bugbottle settings', 'bugbottle' ),
			__( 'Settings', 'bugbottle' ),
			'manage_options',
			self::PAGE . '-settings',
			array( Settings::class, 'render_page' )
		);
	}

	/**
	 * The list, or one report when `?report=` names one.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to read bug reports.', 'bugbottle' ) );
		}

		$report_id = isset( $_GET['report'] ) ? absint( $_GET['report'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $report_id > 0 ) {
			self::render_detail( $report_id );
			return;
		}
		self::render_list();
	}

	/** The list screen. */
	private static function render_list(): void {
		$has_reports = Storage::has_reports();
		$status      = isset( $_GET['status'] ) ? sanitize_key( (string) $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$confirm     = wp_json_encode( __( 'Delete the selected reports and their screenshots? This cannot be undone.', 'bugbottle' ) );

		$table = new Reports_List_Table();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bug reports', 'bugbottle' ); ?></h1>
			<?php self::render_delete_notices(); ?>
			<?php if ( '' === Settings::string( 'email_recipient' ) ) : ?>
				<div class="notice notice-info"><p>
					<?php
					printf(
						/* translators: %s: link to the settings screen */
						esc_html__( 'No email recipient is set, so reports are only stored here. %s', 'bugbottle' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=bugbottle-settings' ) ) . '">'
							. esc_html__( 'Settings', 'bugbottle' ) . '</a>'
					);
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( $has_reports ) : ?>
				<form method="get" onsubmit="<?php echo esc_attr( "return !this.elements.action || 'delete' !== this.elements.action.value || !this.querySelector('tbody input:checked') || confirm($confirm)" ); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<?php if ( '' !== $status ) : ?>
						<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
					<?php endif; ?>
					<?php $table->views(); ?>
					<?php $table->display(); ?>
				</form>
			<?php else : ?>
				<?php self::render_empty_state(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What a site with no reports sees instead of an empty table: where the
	 * panel is, and a way to see what a report looks like.
	 */
	private static function render_empty_state(): void {
		$selector = Settings::string( 'trigger_selector' );
		?>
		<div class="card">
			<h2><?php esc_html_e( 'No reports yet', 'bugbottle' ); ?></h2>
			<p>
				<?php
				if ( ! Settings::bool( 'enabled' ) ) {
					esc_html_e( 'The report panel is turned off, so nobody sees it. Turn it on in the settings.', 'bugbottle' );
				} elseif ( '' !== $selector ) {
					printf(
						/* translators: %s: a CSS selector, wrapped in <code> */
						esc_html__( 'The report panel opens from your own button, %s, on the pages of your site. It is not shown here in wp-admin.', 'bugbottle' ),
						'<code>' . esc_html( $selector ) . '</code>'
					);
				} else {
					printf(
						/* translators: %s: a position, such as "Bottom right" */
						esc_html__( 'The report panel opens from a floating button on the pages of your site. It is not shown here in wp-admin. Position: %s.', 'bugbottle' ),
						esc_html( Settings::position_label( Settings::string( 'position' ) ) )
					);
				}
				?>
			</p>
			<?php if ( Settings::bool( 'enabled' ) ) : ?>
				<p>
					<?php
					if ( Settings::bool( 'allow_anonymous' ) && ! Settings::bool( 'logged_in_only' ) ) {
						esc_html_e( 'Visitors can use it without logging in.', 'bugbottle' );
					} else {
						esc_html_e( 'Only people who are logged in see it.', 'bugbottle' );
					}
					if ( array() !== Settings::roles() ) {
						echo ' ';
						esc_html_e( 'Logged-in users need one of the roles chosen in the settings.', 'bugbottle' );
					}
					?>
				</p>
			<?php endif; ?>
			<p>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Open your site', 'bugbottle' ); ?></a>
				|
				<a href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Change the settings', 'bugbottle' ); ?></a>
			</p>
			<form method="post" class="bugbottle-sample" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bugbottle_send_sample">
				<?php wp_nonce_field( 'bugbottle_send_sample' ); ?>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send a test report', 'bugbottle' ); ?></button>
				</p>
				<p class="description">
					<?php esc_html_e( 'Creates a sample report, so you can see what one looks like. If reports are emailed as they arrive, this one is too.', 'bugbottle' ); ?>
				</p>
			</form>
		</div>
		<?php
	}

	/** What the last deletion did, from the numbers the redirect carries. */
	private static function render_delete_notices(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Two numbers to show, not a state change.
		$deleted = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : 0;
		$failed  = isset( $_GET['error'] ) ? absint( $_GET['error'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $deleted > 0 ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				/* translators: %s: number of reports */
				esc_html( sprintf( _n( '%s report deleted.', '%s reports deleted.', $deleted, 'bugbottle' ), number_format_i18n( $deleted ) ) )
			);
		}
		if ( $failed > 0 ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: number of reports */
						_n(
							'%s report could not be deleted. Check that the server may delete files in the uploads folder.',
							'%s reports could not be deleted. Check that the server may delete files in the uploads folder.',
							$failed,
							'bugbottle'
						),
						number_format_i18n( $failed )
					)
				)
			);
		}
	}

	/**
	 * The detail screen for one report.
	 *
	 * @param int $report_id The report to show.
	 */
	private static function render_detail( int $report_id ): void {
		$post = get_post( $report_id );
		if ( ! $post instanceof \WP_Post || Storage::POST_TYPE !== $post->post_type ) {
			wp_die( esc_html__( 'No such report.', 'bugbottle' ) );
		}

		$report      = Storage::to_report( $post );
		$contact     = Validator::contact( $report['contact'] ?? null );
		$has_shot    = '' !== $report['screenshot'];
		$status      = Storage::status( $report_id );
		$next_status = Storage::STATUS_DONE === $status ? Storage::STATUS_OPEN : Storage::STATUS_DONE;
		$summary     = Markdown::render(
			$report,
			array(
				'facts'            => array(
					'Reporter' => Email::reporter_name( (int) $report['reporter'] ),
					'Received' => get_the_time( 'c', $post ),
				),
				'screenshot_url'   => $has_shot ? Rest::screenshot_url( $report_id ) : null,
				'collapse_console' => false,
			)
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_the_title( $post ) ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=bugbottle' ) ); ?>">
					&larr; <?php esc_html_e( 'All reports', 'bugbottle' ); ?>
				</a>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em">
				<input type="hidden" name="action" value="bugbottle_set_status">
				<input type="hidden" name="report" value="<?php echo esc_attr( (string) $report_id ); ?>">
				<input type="hidden" name="status" value="<?php echo esc_attr( $next_status ); ?>">
				<?php wp_nonce_field( 'bugbottle_set_status_' . $report_id ); ?>
				<button type="submit" class="button">
					<?php
					echo Storage::STATUS_DONE === $status
						? esc_html__( 'Reopen', 'bugbottle' )
						: esc_html__( 'Mark as done', 'bugbottle' );
					?>
				</button>
			</form>

			<?php if ( null !== $contact ) : ?>
				<h2><?php esc_html_e( 'Contact', 'bugbottle' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'How the reporter said they can be reached. They typed it themselves and nothing checked it, so it may be a phone number, a name in a chat, or a typo.', 'bugbottle' ); ?>
				</p>
				<p>
					<?php if ( Validator::looks_like_email( $contact ) ) : ?>
						<a href="<?php echo esc_url( 'mailto:' . $contact ); ?>"><?php echo esc_html( $contact ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $contact ); ?>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php
			// Above the evidence, for the reason the Markdown puts them there: a
			// note is about what is missing, and a reader who sees no picture
			// should be told why before they go looking for one.
			self::render_notes( Validator::notes( $report['notes'] ?? null ) );
			?>

			<?php if ( $has_shot ) : ?>
				<?php
				/* translators: %s: the title of the report, which is its first line. */
				$shot_alt = sprintf( __( 'The page as the reporter saw it when they sent %s.', 'bugbottle' ), get_the_title( $post ) );
				?>
				<h2><?php esc_html_e( 'Screenshot', 'bugbottle' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Served only to administrators, through the plugin route. It is not in the media library and has no public URL.', 'bugbottle' ); ?>
				</p>
				<p>
					<img src="<?php echo esc_url( Rest::screenshot_src( $report_id ) ); ?>"
						alt="<?php echo esc_attr( $shot_alt ); ?>"
						style="max-width:100%;height:auto;border:1px solid #c3c4c7">
				</p>
			<?php endif; ?>

			<?php
			self::render_breadcrumbs( Validator::breadcrumbs( $report['breadcrumbs'] ?? null ) );
			self::render_network( Validator::network( $report['network'] ?? null ) );
			self::render_perf( Validator::perf( $report['perf'] ?? null ) );
			self::render_storage( Validator::storage( $report['storage'] ?? null ) );
			?>

			<h2><?php esc_html_e( 'Summary', 'bugbottle' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Markdown, ready to paste into an issue.', 'bugbottle' ); ?>
			</p>
			<textarea readonly rows="24" style="width:100%;font-family:Menlo,Consolas,monospace;font-size:12px"
				onclick="this.select()"><?php echo esc_textarea( $summary ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * What the library had to do to this report on the way out, in its own
	 * words. A note is written by the library and not by the reporter — the
	 * offline queue dropping a picture it could not store is the only one
	 * today — so it is not translated: it arrives in English from the browser
	 * and is shown as it arrived.
	 *
	 * @param array<int, string> $notes Validated notes.
	 */
	private static function render_notes( array $notes ): void {
		if ( 0 === count( $notes ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Notes', 'bugbottle' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Written by the reporting library about the report itself, not by the reporter. A report that could not be kept in full while the browser was offline says so here.', 'bugbottle' ); ?>
		</p>
		<ul class="ul-disc">
			<?php foreach ( $notes as $note ) : ?>
				<li><?php echo esc_html( $note ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * What the reporter did before they reported, oldest first. The Markdown
	 * summary carries the same timeline, but this is the one a reader scans:
	 * the textarea below is for pasting, not for reading.
	 *
	 * @param array<int, array<string, string>> $breadcrumbs Validated breadcrumbs.
	 */
	private static function render_breadcrumbs( array $breadcrumbs ): void {
		if ( 0 === count( $breadcrumbs ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'What happened before', 'bugbottle' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Time', 'bugbottle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What', 'bugbottle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Where', 'bugbottle' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $breadcrumbs as $crumb ) : ?>
					<tr>
						<td><?php echo esc_html( $crumb['ts'] ); ?></td>
						<td><?php echo esc_html( self::breadcrumb_label( $crumb['kind'] ) ); ?></td>
						<td>
							<code><?php echo esc_html( self::breadcrumb_where( $crumb ) ); ?></code>
							<?php if ( isset( $crumb['text'] ) && '' !== $crumb['text'] ) : ?>
								<?php echo esc_html( ' — "' . $crumb['text'] . '"' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The translated verb for a breadcrumb kind.
	 *
	 * @param string $kind A breadcrumb kind.
	 */
	private static function breadcrumb_label( string $kind ): string {
		switch ( $kind ) {
			case 'click':
				return __( 'Clicked', 'bugbottle' );
			case 'submit':
				return __( 'Submitted', 'bugbottle' );
			case 'navigation':
				return __( 'Navigated', 'bugbottle' );
			default:
				return __( 'Page visibility', 'bugbottle' );
		}
	}

	/**
	 * The selector a click or a submit names, or the two ends of a navigation.
	 *
	 * @param array<string, string> $crumb A validated breadcrumb.
	 */
	private static function breadcrumb_where( array $crumb ): string {
		if ( 'navigation' === $crumb['kind'] ) {
			$from = $crumb['from'] ?? '';
			return '' !== $from ? $from . ' → ' . ( $crumb['to'] ?? '' ) : ( $crumb['to'] ?? '' );
		}
		return $crumb['target'] ?? ( $crumb['to'] ?? '' );
	}

	/**
	 * The requests that failed or were slow before the report. A request that
	 * never got a status shows the failure rather than a bare zero, which
	 * reads as a status nobody recognises.
	 *
	 * @param array<int, array<string, mixed>> $network Validated network entries.
	 */
	private static function render_network( array $network ): void {
		if ( 0 === count( $network ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Requests', 'bugbottle' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Requests that failed or were slow. Bodies and headers are never recorded, in either direction.', 'bugbottle' ); ?>
		</p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Method', 'bugbottle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'URL', 'bugbottle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'bugbottle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'ms', 'bugbottle' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $network as $entry ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $entry['method'] ); ?></td>
						<td><code><?php echo esc_html( (string) $entry['url'] ); ?></code></td>
						<td>
							<?php
							$status = (int) $entry['status'];
							if ( $status > 0 ) {
								echo esc_html( (string) $status );
							} elseif ( ! empty( $entry['error'] ) ) {
								esc_html_e( 'Failed', 'bugbottle' );
							}
							?>
						</td>
						<td><?php echo esc_html( (string) (int) $entry['ms'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * What the page cost the reporter. The Markdown summary carries the same
	 * figures in the library's English; this table is the translated one a
	 * reader scans. A figure the browser never measured is absent rather than
	 * zero, which would read as "instant" instead of "unknown".
	 *
	 * @param array<string, mixed>|null $perf A validated performance snapshot.
	 */
	private static function render_perf( ?array $perf ): void {
		if ( null === $perf ) {
			return;
		}
		$rows = array();
		if ( isset( $perf['lcp'] ) ) {
			$rows[] = array( __( 'Largest contentful paint', 'bugbottle' ), $perf['lcp'] . ' ms' );
		}
		if ( isset( $perf['cls'] ) ) {
			$rows[] = array( __( 'Cumulative layout shift', 'bugbottle' ), (string) $perf['cls'] );
		}
		if ( isset( $perf['inp'] ) ) {
			$rows[] = array( __( 'Interaction to next paint', 'bugbottle' ), $perf['inp'] . ' ms' );
		}
		if ( isset( $perf['ttfb'] ) ) {
			$rows[] = array( __( 'Time to first byte', 'bugbottle' ), $perf['ttfb'] . ' ms' );
		}
		if ( isset( $perf['domContentLoaded'] ) ) {
			$rows[] = array( __( 'DOM content loaded', 'bugbottle' ), $perf['domContentLoaded'] . ' ms' );
		}
		if ( isset( $perf['load'] ) ) {
			$rows[] = array( __( 'Load', 'bugbottle' ), $perf['load'] . ' ms' );
		}
		if ( isset( $perf['longTasks'] ) && is_array( $perf['longTasks'] ) ) {
			$rows[] = array(
				__( 'Long tasks', 'bugbottle' ),
				sprintf(
					/* translators: 1: number of long tasks, 2: their total duration in milliseconds */
					__( '%1$d (%2$d ms total)', 'bugbottle' ),
					(int) $perf['longTasks']['count'],
					(int) $perf['longTasks']['totalMs']
				),
			);
		}
		if ( isset( $perf['memory'] ) && is_array( $perf['memory'] ) ) {
			$rows[] = array(
				__( 'JS heap', 'bugbottle' ),
				sprintf(
					/* translators: 1: megabytes of JS heap used, 2: the heap limit in megabytes */
					__( '%1$d MB of %2$d MB', 'bugbottle' ),
					(int) $perf['memory']['usedMB'],
					(int) $perf['memory']['limitMB']
				),
			);
		}
		if ( 0 === count( $rows ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Performance', 'bugbottle' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'What the page cost on the visit the report came from. Two of these are simplifications: the layout shift is the sum of the shifts, and the interaction figure is the worst one rather than a percentile.', 'bugbottle' ); ?>
		</p>
		<table class="widefat striped">
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row" style="width:16em"><?php echo esc_html( $row[0] ); ?></th>
						<td><?php echo esc_html( (string) $row[1] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * What the browser had stored. Key names and how long their values were,
	 * and cookie names — never a value, unless the site allow-listed that key,
	 * in which case it is here because somebody asked for it.
	 *
	 * @param array<string, mixed>|null $storage A validated storage snapshot.
	 */
	private static function render_storage( ?array $storage ): void {
		if ( null === $storage ) {
			return;
		}
		$rows = array();
		foreach ( array(
			'local'   => 'localStorage',
			'session' => 'sessionStorage',
		) as $key => $label ) {
			if ( ! isset( $storage[ $key ] ) || ! is_array( $storage[ $key ] ) ) {
				continue;
			}
			$parts = array();
			foreach ( $storage[ $key ] as $entry ) {
				$parts[] = $entry['key'] . ' (' . (int) $entry['length'] . ')';
			}
			if ( count( $parts ) > 0 ) {
				$rows[] = array( $label, implode( ', ', $parts ) );
			}
		}
		if ( isset( $storage['cookies'] ) && is_array( $storage['cookies'] ) && count( $storage['cookies'] ) > 0 ) {
			$rows[] = array( __( 'Cookies', 'bugbottle' ), implode( ', ', $storage['cookies'] ) );
		}
		if ( isset( $storage['values'] ) && is_array( $storage['values'] ) ) {
			foreach ( $storage['values'] as $key => $value ) {
				$rows[] = array( (string) $key, (string) $value );
			}
		}
		if ( 0 === count( $rows ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Storage', 'bugbottle' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Key names and how long their values were, and the names of the cookies. Never a value, and never a cookie value at all — unless the site allow-listed a key, in which case its value is below because somebody asked for it.', 'bugbottle' ); ?>
		</p>
		<table class="widefat striped">
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row" style="width:16em"><?php echo esc_html( $row[0] ); ?></th>
						<td><code><?php echo esc_html( $row[1] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Toggles a report between open and done.
	 */
	public static function handle_status_change(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change a report.', 'bugbottle' ) );
		}
		$report_id = isset( $_POST['report'] ) ? absint( $_POST['report'] ) : 0;
		check_admin_referer( 'bugbottle_set_status_' . $report_id );

		$status = isset( $_POST['status'] ) ? sanitize_key( (string) $_POST['status'] ) : Storage::STATUS_OPEN;
		$post   = get_post( $report_id );
		if ( $post instanceof \WP_Post && Storage::POST_TYPE === $post->post_type ) {
			update_post_meta(
				$report_id,
				Storage::META_STATUS,
				Storage::STATUS_DONE === $status ? Storage::STATUS_DONE : Storage::STATUS_OPEN
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=bugbottle&report=' . $report_id ) );
		exit;
	}

	/** The row action: deletes one report. */
	public static function handle_delete(): void {
		self::require_delete_permission();
		$report_id = isset( $_GET['report'] ) ? absint( $_GET['report'] ) : 0;
		check_admin_referer( 'bugbottle_delete_' . $report_id );
		self::delete_and_redirect( array( $report_id ) );
	}

	/** The bulk action, which the list form sends back to the list itself. */
	public static function handle_bulk_delete(): void {
		if ( ! isset( $_GET['action'] ) || 'delete' !== $_GET['action'] ) {
			return;
		}
		self::require_delete_permission();
		check_admin_referer( 'bulk-bugbottle_reports' );
		$ids = isset( $_GET['reports'] ) && is_array( $_GET['reports'] ) ? array_map( 'absint', $_GET['reports'] ) : array();
		self::delete_and_redirect( array_unique( $ids ) );
	}

	/** Stops the request of anybody who may not delete reports. */
	private static function require_delete_permission(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to delete a report.', 'bugbottle' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Deletes reports and returns to the list, under the same status filter.
	 * `deleted` and `error` are names WordPress takes out of the address bar.
	 *
	 * @param int[] $ids Report ids.
	 * @return never
	 */
	private static function delete_and_redirect( array $ids ): void {
		$deleted = count( array_filter( $ids, array( Storage::class, 'delete' ) ) );

		// The row action has no filter in its own address, only in the referer's.
		$status = $_GET['status'] ?? null; // phpcs:ignore WordPress.Security
		if ( null === $status ) {
			wp_parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $query );
			$status = $query['status'] ?? '';
		}
		$args = array_filter(
			array(
				'page'    => self::PAGE,
				'status'  => is_string( $status ) ? sanitize_key( $status ) : '',
				'deleted' => $deleted,
				'error'   => count( $ids ) - $deleted,
			)
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Creates the sample report and opens it. */
	public static function handle_send_sample(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to send a test report.', 'bugbottle' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bugbottle_send_sample' );

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		// Every field a real report has, for whoever listens to the action.
		$report  = array(
			'type'        => 'other',
			'message'     => __( 'This is a test report', 'bugbottle' ) . "\n\n" . __( 'It was sent from wp-admin. A real one also carries what the browser recorded: errors, failed requests and what the reporter did just before. Delete this one when you have seen it.', 'bugbottle' ),
			'contact'     => null,
			'context'     => Validator::context(
				array(
					'url'       => home_url( '/' ),
					'userAgent' => $agent,
				)
			),
			'console'     => array(),
			'elements'    => array(),
			'breadcrumbs' => array(),
			'network'     => array(),
			'perf'        => null,
			'storage'     => null,
			'notes'       => array(),
			'extra'       => array(),
			'reporter'    => get_current_user_id(),
			'screenshot'  => null,
		);
		$post_id = Rest::store( $report );
		if ( is_wp_error( $post_id ) ) {
			wp_die( esc_html( $post_id->get_error_message() ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=bugbottle&report=' . $post_id ) );
		exit;
	}

	/** Sends the test mail and returns to the settings, which say how it went. */
	public static function handle_test_mail(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to send a test mail.', 'bugbottle' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bugbottle_test_mail' );

		$recipient = Settings::string( 'email_recipient' );
		if ( ! is_email( $recipient ) ) {
			wp_die( esc_html__( 'Save an email recipient first.', 'bugbottle' ), '', array( 'back_link' => true ) );
		}
		// A failure needs no message of its own: `render_mail_failure()` has it.
		// `message` is a name WordPress takes out of the address bar.
		$sent = Email::send_test( $recipient );
		wp_safe_redirect( $sent ? add_query_arg( 'message', 'test-mail-sent', self::settings_url() ) : self::settings_url() );
		exit;
	}

	/**
	 * Says that the last mail failed, and why, on the dashboard and on the
	 * plugin's own screens, until a mail is sent or the settings change.
	 */
	public static function render_mail_failure(): void {
		$screen = get_current_screen();
		if ( null === $screen || ( 'dashboard' !== $screen->id && ! str_contains( $screen->id, self::PAGE ) ) ) {
			return;
		}
		$failure = current_user_can( 'manage_options' ) ? Email::failure() : null;
		if ( null === $failure ) {
			return;
		}
		$reason = '' === $failure['reason'] ? __( 'WordPress gave no reason.', 'bugbottle' ) : $failure['reason'];
		?>
		<div class="notice notice-error">
			<p>
				<strong>
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Bugbottle could not send its last mail, %s.', 'bugbottle' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $failure['time'] ) ) );
					?>
				</strong>
				<?php
				/* translators: %s: the error message from the mail server */
				echo esc_html( sprintf( __( 'Reason: %s', 'bugbottle' ), $reason ) );
				?>
			</p>
			<p>
				<?php esc_html_e( 'Reports are still stored in wp-admin. This message goes away when a mail is sent.', 'bugbottle' ); ?>
				<a href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Send a test mail from the settings', 'bugbottle' ); ?></a>
			</p>
		</div>
		<?php
	}

	/** The address of the settings screen. */
	private static function settings_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE . '-settings' );
	}

	/**
	 * A way to the settings from the Plugins screen.
	 *
	 * @param array<int|string, string> $links The links WordPress shows.
	 * @return array<int|string, string>
	 */
	public static function action_links( array $links ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$link  = '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'bugbottle' ) . '</a>';
			$links = array_merge( array( 'settings' => $link ), $links );
		}
		return $links;
	}

	/**
	 * The translated label for a report type. The Markdown rendering keeps the
	 * library's English labels on purpose; these are for the screens.
	 *
	 * @param string $type A report type.
	 */
	public static function type_label( string $type ): string {
		switch ( $type ) {
			case 'bug':
				return __( 'Bug', 'bugbottle' );
			case 'idea':
				return __( 'Idea', 'bugbottle' );
			default:
				return __( 'Feedback', 'bugbottle' );
		}
	}
}
