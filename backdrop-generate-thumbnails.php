<?php
/**
 * Backdrop Generate Thumbnails.
 *
 * Regenerates image thumbnail sizes for ClassicPress and WordPress:
 * all images, a single image, or selected images, skipping sizes that
 * are already correct when asked.
 *
 * @package   Backdrop Generate Thumbnails
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026 Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 * @link      https://github.com/techkodeninja/backdrop-generate-thumbnails
 *
 * Plugin Name:       Backdrop Generate Thumbnails
 * Plugin URI:        https://github.com/techkodeninja/backdrop-generate-thumbnails
 * Description:       Regenerates image thumbnail sizes — all, single or selected images, with only-missing checks and orphan cleanup.
 * Version:           0.1.0
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            Benjamin Lu
 * Author URI:        https://benjlu.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       backdrop-generate-thumbnails
 */

namespace Backdrop\GenerateThumbnails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Standalone plugin: no framework, no service provider, and no
// dependence on a theme application. A small internal autoloader
// means the plugin also works from an uploaded ZIP with no
// Composer vendor directory.
spl_autoload_register( function( $class ) {
	$prefix = __NAMESPACE__ . '\\';
	if ( 0 === strpos( $class, $prefix ) ) {
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
} );

require_once __DIR__ . '/src/functions-helpers.php';

add_action( 'plugins_loaded', function() {
	$regenerator = regenerator();

	if ( is_admin() ) {
		( new Admin( $regenerator ) )->register();
	}

	if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
		\WP_CLI::add_command( 'backdrop thumbnails', new Cli( $regenerator ) );
	}
} );
