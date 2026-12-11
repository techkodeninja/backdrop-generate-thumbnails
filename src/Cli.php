<?php
/**
 * WP-CLI command: `wp backdrop thumbnails regenerate`.
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

/**
 * Regenerates image thumbnail sizes.
 *
 * @since  0.1.0
 * @access public
 */
class Cli {

	/**
	 * @var Regenerator
	 */
	private $regenerator;

	public function __construct( Regenerator $regenerator ) {
		$this->regenerator = $regenerator;
	}

	/**
	 * Regenerate thumbnail sizes.
	 *
	 * ## OPTIONS
	 *
	 * [--ids=<ids>]
	 * : Comma-separated attachment IDs. Defaults to every image.
	 *
	 * [--only-missing]
	 * : Skip images whose expected sizes are all present and correct.
	 *
	 * [--delete-orphans]
	 * : Delete files for stored sizes that are no longer registered.
	 *
	 * [--size=<size>]
	 * : Restrict the only-missing check to one registered size name.
	 *
	 * ## EXAMPLES
	 *
	 *     wp backdrop thumbnails regenerate --only-missing
	 *     wp backdrop thumbnails regenerate --ids=12,34 --delete-orphans
	 *
	 * @since  0.1.0
	 * @param  array $args
	 * @param  array $assoc_args
	 * @return void
	 */
	public function regenerate( array $args, array $assoc_args ): void {

		$options = [
			'only_missing'   => isset( $assoc_args['only-missing'] ),
			'delete_orphans' => isset( $assoc_args['delete-orphans'] ),
		];

		if ( ! empty( $assoc_args['size'] ) ) {
			$options['sizes'] = [ (string) $assoc_args['size'] ];
			$options['only_missing'] = true;
		}

		if ( ! empty( $assoc_args['ids'] ) ) {
			$ids = array_filter( array_map( 'intval', explode( ',', (string) $assoc_args['ids'] ) ) );
		} else {
			$ids = $this->regenerator->attachmentIds( -1 );
		}

		$summary = $this->regenerator->regenerateMany( $ids, $options );

		foreach ( $summary['results'] as $result ) {
			if ( 'failed' === $result['status'] ) {
				\WP_CLI::warning( sprintf( '#%d: %s', $result['id'], $result['message'] ) );
			}
		}

		\WP_CLI::success( sprintf(
			'%d regenerated, %d skipped, %d failed.',
			$summary['regenerated'],
			$summary['skipped'],
			$summary['failed']
		) );
	}
}
