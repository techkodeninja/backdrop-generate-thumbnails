<?php
/**
 * Helper functions.
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

if ( ! function_exists( __NAMESPACE__ . '\\regenerator' ) ) {
	/**
	 * The shared regenerator instance.
	 *
	 * @since  0.1.0
	 * @return Regenerator
	 */
	function regenerator(): Regenerator {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new Regenerator();
		}
		return $instance;
	}
}

if ( ! function_exists( __NAMESPACE__ . '\\regenerate_thumbnail' ) ) {
	/**
	 * Regenerate one attachment's thumbnail sizes.
	 *
	 * @since  0.1.0
	 * @param  int   $attachment_id
	 * @param  array $options See `Regenerator::regenerate()`.
	 * @return array{id:int,status:string,missing:string[],orphans:string[],message:string}
	 */
	function regenerate_thumbnail( int $attachment_id, array $options = [] ): array {
		return regenerator()->regenerate( $attachment_id, $options );
	}
}
