<?php
/**
 * Admin UI: Tools page with batched progress, a single-image action in
 * the media library, and a media-library bulk action.
 *
 * Batches run over AJAX (a few images per request) so a large library
 * does not time out in one request. A true background queue (WP-Cron /
 * Action Scheduler style) is planned for 0.2.0 — see the README.
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

/**
 * Registers the admin screens and actions.
 *
 * @since  0.1.0
 * @access public
 */
class Admin {

	/**
	 * Images processed per AJAX request.
	 */
	const BATCH_SIZE = 5;

	/**
	 * @var Regenerator
	 */
	private $regenerator;

	public function __construct( Regenerator $regenerator ) {
		$this->regenerator = $regenerator;
	}

	/**
	 * Hook everything up.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function register(): void {

		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'wp_ajax_backdrop_generate_thumbnails_batch', [ $this, 'ajaxBatch' ] );
		add_action( 'admin_post_backdrop_generate_thumbnails_one', [ $this, 'regenerateOne' ] );
		add_filter( 'media_row_actions', [ $this, 'rowAction' ], 10, 2 );
		add_filter( 'bulk_actions-upload', [ $this, 'bulkAction' ] );
		add_filter( 'handle_bulk_actions-upload', [ $this, 'handleBulkAction' ], 10, 3 );
		add_action( 'admin_notices', [ $this, 'bulkNotice' ] );
	}

	public function menu(): void {
		add_management_page(
			__( 'Generate Thumbnails', 'backdrop-generate-thumbnails' ),
			__( 'Generate Thumbnails', 'backdrop-generate-thumbnails' ),
			'manage_options',
			'backdrop-generate-thumbnails',
			[ $this, 'render' ]
		);
	}

	/**
	 * Tools → Generate Thumbnails page.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render(): void {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$total = $this->regenerator->countAttachments();
		$sizes = array_keys( $this->regenerator->registeredSizes() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Generate Thumbnails', 'backdrop-generate-thumbnails' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %d: number of image attachments. */
					esc_html__( '%d image attachments found. Registered sizes: %s.', 'backdrop-generate-thumbnails' ),
					(int) $total,
					esc_html( implode( ', ', $sizes ) )
				);
				?>
			</p>
			<p>
				<label>
					<input type="checkbox" id="bgt-only-missing" checked>
					<?php esc_html_e( 'Only regenerate images with missing or wrong sizes (skip correct ones)', 'backdrop-generate-thumbnails' ); ?>
				</label>
			</p>
			<p>
				<label>
					<input type="checkbox" id="bgt-delete-orphans">
					<?php esc_html_e( 'Delete orphaned sizes from old themes', 'backdrop-generate-thumbnails' ); ?>
				</label>
			</p>
			<p>
				<button type="button" class="button button-primary" id="bgt-start">
					<?php esc_html_e( 'Generate Thumbnails', 'backdrop-generate-thumbnails' ); ?>
				</button>
			</p>
			<div id="bgt-progress" style="display:none;max-width:600px;">
				<div style="background:#dcdcde;height:20px;">
					<div id="bgt-bar" style="background:#2271b1;height:20px;width:0;"></div>
				</div>
				<p id="bgt-status"></p>
			</div>
		</div>
		<script>
		(function () {
			var start = document.getElementById('bgt-start');
			var wrap = document.getElementById('bgt-progress');
			var bar = document.getElementById('bgt-bar');
			var status = document.getElementById('bgt-status');
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'backdrop_generate_thumbnails' ) ); ?>;
			var totals = { regenerated: 0, skipped: 0, failed: 0 };

			function batch(offset) {
				var body = new URLSearchParams({
					action: 'backdrop_generate_thumbnails_batch',
					nonce: nonce,
					offset: offset,
					only_missing: document.getElementById('bgt-only-missing').checked ? 1 : 0,
					delete_orphans: document.getElementById('bgt-delete-orphans').checked ? 1 : 0
				});
				fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (data) {
						if (!data.success) { status.textContent = 'Error.'; start.disabled = false; return; }
						var d = data.data;
						totals.regenerated += d.regenerated;
						totals.skipped += d.skipped;
						totals.failed += d.failed;
						var done = Math.min(d.next_offset, d.total);
						bar.style.width = (d.total ? Math.round(done / d.total * 100) : 100) + '%';
						status.textContent = done + ' / ' + d.total +
							' — regenerated: ' + totals.regenerated +
							', skipped: ' + totals.skipped +
							', failed: ' + totals.failed;
						if (d.done) { start.disabled = false; return; }
						batch(d.next_offset);
					})
					.catch(function () { status.textContent = 'Request failed.'; start.disabled = false; });
			}

			start.addEventListener('click', function () {
				start.disabled = true;
				wrap.style.display = 'block';
				totals = { regenerated: 0, skipped: 0, failed: 0 };
				batch(0);
			});
		})();
		</script>
		<?php
	}

	/**
	 * One AJAX batch. Capability + nonce checked; never trusts input.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function ajaxBatch(): void {

		check_ajax_referer( 'backdrop_generate_thumbnails', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Forbidden.' ], 403 );
		}

		$offset  = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$options = [
			'only_missing'   => ! empty( $_POST['only_missing'] ), // phpcs:ignore WordPress.Security.NonceVerification
			'delete_orphans' => ! empty( $_POST['delete_orphans'] ), // phpcs:ignore WordPress.Security.NonceVerification
		];

		$total   = $this->regenerator->countAttachments();
		$ids     = $this->regenerator->attachmentIds( self::BATCH_SIZE, $offset );
		$summary = $this->regenerator->regenerateMany( $ids, $options );
		$next    = $offset + count( $ids );

		wp_send_json_success( [
			'total'       => $total,
			'next_offset' => $next,
			'done'        => $next >= $total || [] === $ids,
			'regenerated' => $summary['regenerated'],
			'skipped'     => $summary['skipped'],
			'failed'      => $summary['failed'],
			'results'     => $summary['results'],
		] );
	}

	/**
	 * "Regenerate Thumbnails" row action in the media library.
	 *
	 * @since  0.1.0
	 * @param  array $actions
	 * @param  object $post
	 * @return array
	 */
	public function rowAction( array $actions, $post ): array {

		if ( isset( $post->ID ) && wp_attachment_is_image( $post->ID )
			&& current_user_can( 'edit_post', $post->ID ) ) {
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=backdrop_generate_thumbnails_one&id=' . (int) $post->ID ),
				'backdrop_generate_thumbnails_one_' . (int) $post->ID
			);
			$actions['backdrop_generate_thumbnails'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Regenerate Thumbnails', 'backdrop-generate-thumbnails' )
			);
		}

		return $actions;
	}

	/**
	 * Handle the single-image action, then redirect back.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function regenerateOne(): void {

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
		check_admin_referer( 'backdrop_generate_thumbnails_one_' . $id );

		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Forbidden.', 'backdrop-generate-thumbnails' ) );
		}

		$result = $this->regenerator->regenerate( $id );
		$back   = wp_get_referer() ? wp_get_referer() : admin_url( 'upload.php' );

		wp_safe_redirect( add_query_arg( 'bgt_result', $result['status'], $back ) );
		exit;
	}

	public function bulkAction( array $actions ): array {
		$actions['backdrop_generate_thumbnails'] = __( 'Regenerate Thumbnails', 'backdrop-generate-thumbnails' );
		return $actions;
	}

	/**
	 * @since  0.1.0
	 * @param  string $redirect
	 * @param  string $action
	 * @param  int[]  $ids
	 * @return string
	 */
	public function handleBulkAction( string $redirect, string $action, array $ids ): string {

		if ( 'backdrop_generate_thumbnails' !== $action ) {
			return $redirect;
		}

		$allowed = array_filter( array_map( 'intval', $ids ), function( int $id ): bool {
			return current_user_can( 'edit_post', $id );
		} );

		$summary = $this->regenerator->regenerateMany( $allowed, [ 'only_missing' => true ] );

		return add_query_arg( [
			'bgt_regenerated' => $summary['regenerated'],
			'bgt_skipped'     => $summary['skipped'],
			'bgt_failed'      => $summary['failed'],
		], $redirect );
	}

	public function bulkNotice(): void {

		if ( ! isset( $_GET['bgt_regenerated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only, values absint'd.
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: 1: regenerated count, 2: skipped count, 3: failed count. */
				esc_html__( 'Thumbnails: %1$d regenerated, %2$d skipped, %3$d failed.', 'backdrop-generate-thumbnails' ),
				absint( $_GET['bgt_regenerated'] ), // phpcs:ignore WordPress.Security.NonceVerification
				isset( $_GET['bgt_skipped'] ) ? absint( $_GET['bgt_skipped'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
				isset( $_GET['bgt_failed'] ) ? absint( $_GET['bgt_failed'] ) : 0 // phpcs:ignore WordPress.Security.NonceVerification
			)
		);
	}
}
