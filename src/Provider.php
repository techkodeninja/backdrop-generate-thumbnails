<?php
/**
 * Generate Thumbnails service provider.
 *
 * Binds the shared regenerator as `backdrop-generate-thumbnails` and
 * `Backdrop\GenerateThumbnails\Regenerator`, and boots the admin UI
 * and WP-CLI command.
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

use Backdrop\Core\ServiceProvider;

/**
 * Registers the thumbnail regeneration service.
 *
 * @since  0.1.0
 * @access public
 */
class Provider extends ServiceProvider {

	/**
	 * Binds the shared regenerator.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function register(): void {

		$this->app->singleton( Regenerator::class, function() {
			return new Regenerator();
		} );

		$this->app->alias( Regenerator::class, 'backdrop-generate-thumbnails' );
	}

	/**
	 * Registers the admin UI and CLI command.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function boot(): void {

		$regenerator = new Regenerator();

		if ( is_admin() ) {
			( new Admin( $regenerator ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'backdrop thumbnails', new Cli( $regenerator ) );
		}
	}
}
