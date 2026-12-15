<?php
/**
 * Backdrop Generate Thumbnails.
 *
 * Regenerates image thumbnail sizes for ClassicPress and WordPress:
 * all images, a single image, or selected images, skipping sizes that
 * are already correct when asked.
 *
 * Built on Backdrop 2.0.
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

// Load the Composer autoloader, which also loads the framework and the
// helper functions in `src/functions-helpers.php`.
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

// Register the service provider with the Backdrop application, after the
// theme has had its chance to boot one. Booting our own application on
// `plugins_loaded` would hijack the theme's: the theme would reuse an
// application missing its own providers (verified live against Nocturne,
// framework 1.x — the front end fatals on a missing view engine). If a
// theme has already booted Backdrop, reuse that application — `provider()`
// boots a provider added after boot right away. Otherwise create and
// boot one.
add_action( 'after_setup_theme', function() {

	if ( \Backdrop\booted() ) {
		\Backdrop\app()->provider( Provider::class );
		return;
	}

	$app = new \Backdrop\Core\Application();
	$app->provider( Provider::class );

	do_action( 'backdrop-generate-thumbnails/bootstrap', $app );

	$app->boot();
} );
