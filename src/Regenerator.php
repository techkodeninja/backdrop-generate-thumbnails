<?php
/**
 * Thumbnail regenerator.
 *
 * Finds image attachments, works out which registered sizes are missing
 * or wrong, and regenerates them with the core image editor
 * (`wp_generate_attachment_metadata()`).
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

/**
 * Regenerates attachment thumbnail sizes.
 *
 * @since  0.1.0
 * @access public
 */
class Regenerator {

	/**
	 * Registered image sizes, normalised.
	 *
	 * @since  0.1.0
	 * @return array<string,array{width:int,height:int,crop:bool|array}>
	 */
	public function registeredSizes(): array {

		if ( function_exists( 'wp_get_registered_image_subsizes' ) ) {
			$sizes = wp_get_registered_image_subsizes();
		} else {
			$sizes = [];
			foreach ( (array) get_intermediate_image_sizes() as $name ) {
				$sizes[ $name ] = [
					'width'  => (int) get_option( "{$name}_size_w" ),
					'height' => (int) get_option( "{$name}_size_h" ),
					'crop'   => (bool) get_option( "{$name}_crop" ),
				];
			}
			if ( function_exists( 'wp_get_additional_image_sizes' ) ) {
				$sizes = array_merge( $sizes, (array) wp_get_additional_image_sizes() );
			}
		}

		$normalised = [];
		foreach ( (array) $sizes as $name => $size ) {
			$normalised[ (string) $name ] = [
				'width'  => isset( $size['width'] ) ? (int) $size['width'] : 0,
				'height' => isset( $size['height'] ) ? (int) $size['height'] : 0,
				'crop'   => $size['crop'] ?? false,
			];
		}

		return $normalised;
	}

	/**
	 * Whether core would generate a size for an original of this size.
	 *
	 * Core never upscales: a size at least as large as the original in
	 * both dimensions is not generated, so it is not "missing".
	 *
	 * @since  0.1.0
	 * @param  array{width:int,height:int,crop:bool|array} $size
	 * @param  int   $original_width
	 * @param  int   $original_height
	 * @return bool
	 */
	public static function sizeIsExpected( array $size, int $original_width, int $original_height ): bool {

		if ( $original_width <= 0 || $original_height <= 0 ) {
			return true;
		}

		$width  = (int) ( $size['width'] ?? 0 );
		$height = (int) ( $size['height'] ?? 0 );

		if ( $width <= 0 && $height <= 0 ) {
			return false;
		}

		// Cropped sizes need the original to cover the crop box.
		if ( ! empty( $size['crop'] ) ) {
			return $original_width >= $width && $original_height >= $height
				&& ( $original_width > $width || $original_height > $height );
		}

		return ( $width > 0 && $original_width > $width )
			|| ( $height > 0 && $original_height > $height );
	}

	/**
	 * Registered sizes that are missing or wrong for one attachment.
	 *
	 * A size counts as missing when it is expected (see
	 * `sizeIsExpected()`), absent from the attachment metadata, its file
	 * is gone from disk, or — for cropped sizes — its stored dimensions
	 * no longer match the registered size.
	 *
	 * @since  0.1.0
	 * @param  array         $metadata        Attachment metadata.
	 * @param  array         $sizes           Registered sizes.
	 * @param  callable|null $file_exists     fn(string $file): bool, for tests.
	 * @return string[] Missing size names.
	 */
	public static function missingSizes( array $metadata, array $sizes, callable $file_exists = null ): array {

		$original_width  = isset( $metadata['width'] ) ? (int) $metadata['width'] : 0;
		$original_height = isset( $metadata['height'] ) ? (int) $metadata['height'] : 0;
		$stored          = isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : [];
		$missing         = [];

		foreach ( $sizes as $name => $size ) {
			if ( ! self::sizeIsExpected( $size, $original_width, $original_height ) ) {
				continue;
			}

			if ( ! isset( $stored[ $name ] ) || ! is_array( $stored[ $name ] ) ) {
				$missing[] = (string) $name;
				continue;
			}

			$entry = $stored[ $name ];

			if ( null !== $file_exists && ! empty( $entry['file'] ) && ! $file_exists( (string) $entry['file'] ) ) {
				$missing[] = (string) $name;
				continue;
			}

			if ( ! empty( $size['crop'] )
				&& ( (int) ( $entry['width'] ?? 0 ) !== (int) $size['width']
					|| (int) ( $entry['height'] ?? 0 ) !== (int) $size['height'] ) ) {
				$missing[] = (string) $name;
			}
		}

		return $missing;
	}

	/**
	 * Stored sizes that are no longer registered (orphans, e.g. left
	 * behind by a previous theme).
	 *
	 * @since  0.1.0
	 * @param  array $metadata Attachment metadata.
	 * @param  array $sizes    Registered sizes.
	 * @return string[] Orphan size names.
	 */
	public static function orphanSizes( array $metadata, array $sizes ): array {

		$stored  = isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : [];
		$orphans = [];

		foreach ( array_keys( $stored ) as $name ) {
			if ( ! isset( $sizes[ $name ] ) ) {
				$orphans[] = (string) $name;
			}
		}

		return $orphans;
	}

	/**
	 * Image attachment IDs, oldest first.
	 *
	 * @since  0.1.0
	 * @param  int $limit  Maximum IDs, -1 for all.
	 * @param  int $offset Offset for batching.
	 * @return int[]
	 */
	public function attachmentIds( int $limit = -1, int $offset = 0 ): array {

		$ids = get_posts( [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'fields'         => 'ids',
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		] );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * How many image attachments there are.
	 *
	 * @since  0.1.0
	 * @return int
	 */
	public function countAttachments(): int {
		return count( $this->attachmentIds( -1 ) );
	}

	/**
	 * Regenerate one attachment's sizes.
	 *
	 * Options: `only_missing` (bool, skip when every expected size is
	 * present and correct), `delete_orphans` (bool, delete files for
	 * stored sizes that are no longer registered), `sizes` (string[],
	 * restrict the only-missing check to these sizes — core still
	 * regenerates every size, there is no per-size core API).
	 *
	 * @since  0.1.0
	 * @param  int   $attachment_id
	 * @param  array $options
	 * @return array{id:int,status:string,missing:string[],orphans:string[],message:string}
	 */
	public function regenerate( int $attachment_id, array $options = [] ): array {

		$result = [
			'id'      => $attachment_id,
			'status'  => 'failed',
			'missing' => [],
			'orphans' => [],
			'message' => '',
		];

		if ( 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			$result['message'] = 'Not an image attachment.';
			return $result;
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			$result['message'] = 'Original file not found.';
			return $result;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		$metadata = is_array( $metadata ) ? $metadata : [];
		$sizes    = $this->registeredSizes();

		if ( ! empty( $options['sizes'] ) && is_array( $options['sizes'] ) ) {
			$sizes = array_intersect_key( $sizes, array_flip( array_map( 'strval', $options['sizes'] ) ) );
		}

		$directory = dirname( $file );
		$exists    = function( string $name ) use ( $directory ): bool {
			return file_exists( $directory . '/' . basename( $name ) );
		};

		$result['missing'] = self::missingSizes( $metadata, $sizes, $exists );
		$result['orphans'] = self::orphanSizes( $metadata, $this->registeredSizes() );

		$delete_orphans = ! empty( $options['delete_orphans'] );

		if ( ! empty( $options['only_missing'] ) && [] === $result['missing']
			&& ( ! $delete_orphans || [] === $result['orphans'] ) ) {
			$result['status']  = 'skipped';
			$result['message'] = 'All expected sizes are present.';
			return $result;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		// Remember orphan files before regeneration overwrites metadata.
		$orphan_files = [];
		if ( $delete_orphans ) {
			foreach ( $result['orphans'] as $name ) {
				if ( ! empty( $metadata['sizes'][ $name ]['file'] ) ) {
					$orphan_files[] = basename( (string) $metadata['sizes'][ $name ]['file'] );
				}
			}
		}

		$new_metadata = wp_generate_attachment_metadata( $attachment_id, $file );

		if ( ! is_array( $new_metadata ) || [] === $new_metadata ) {
			$result['message'] = 'Metadata generation failed.';
			return $result;
		}

		wp_update_attachment_metadata( $attachment_id, $new_metadata );

		if ( $delete_orphans ) {
			$keep = [ basename( $file ) => true ];
			foreach ( (array) ( $new_metadata['sizes'] ?? [] ) as $entry ) {
				if ( ! empty( $entry['file'] ) ) {
					$keep[ basename( (string) $entry['file'] ) ] = true;
				}
			}
			foreach ( $orphan_files as $name ) {
				if ( isset( $keep[ $name ] ) ) {
					continue;
				}
				$path = $directory . '/' . $name;
				if ( function_exists( 'wp_delete_file' ) ) {
					wp_delete_file( $path );
				} elseif ( file_exists( $path ) ) {
					unlink( $path ); // phpcs:ignore -- fallback when core helper is unavailable.
				}
			}
		}

		$result['status']  = 'regenerated';
		$result['message'] = 'Sizes regenerated.';
		return $result;
	}

	/**
	 * Regenerate a batch of attachments.
	 *
	 * @since  0.1.0
	 * @param  int[] $ids
	 * @param  array $options See `regenerate()`.
	 * @return array{regenerated:int,skipped:int,failed:int,results:array}
	 */
	public function regenerateMany( array $ids, array $options = [] ): array {

		$summary = [ 'regenerated' => 0, 'skipped' => 0, 'failed' => 0, 'results' => [] ];

		foreach ( $ids as $id ) {
			$result = $this->regenerate( (int) $id, $options );
			$summary['results'][] = $result;
			if ( isset( $summary[ $result['status'] ] ) ) {
				$summary[ $result['status'] ]++;
			}
		}

		return $summary;
	}
}
