<?php
/**
 * Minimal stand-ins for the WordPress/ClassicPress functions that the
 * package uses, so the tests run without an install.
 */

$GLOBALS['hooks']       = [];
$GLOBALS['posts']       = [];   // id => post type
$GLOBALS['images']      = [];   // id => bool
$GLOBALS['files']       = [];   // id => path
$GLOBALS['metadata']    = [];   // id => metadata array
$GLOBALS['sizes']       = [];   // registered sizes
$GLOBALS['generated']   = 0;    // wp_generate_attachment_metadata calls
$GLOBALS['updated']     = [];   // id => metadata written
$GLOBALS['deleted']     = [];   // paths passed to wp_delete_file
$GLOBALS['attachments'] = [];   // IDs returned by get_posts

function add_filter( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $cb; }
function add_action( $hook, $cb, $priority = 10, $args = 1 ) { add_filter( $hook, $cb ); }
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? [] as $cb ) { $value = $cb( $value, ...$args ); }
	return $value;
}

function wp_get_registered_image_subsizes() { return $GLOBALS['sizes']; }
function get_post_type( $id ) { return $GLOBALS['posts'][ $id ] ?? false; }
function wp_attachment_is_image( $id ) { return ! empty( $GLOBALS['images'][ $id ] ); }
function get_attached_file( $id ) { return $GLOBALS['files'][ $id ] ?? false; }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['metadata'][ $id ] ?? false; }
function wp_update_attachment_metadata( $id, $metadata ) { $GLOBALS['updated'][ $id ] = $metadata; return true; }
function wp_delete_file( $path ) { $GLOBALS['deleted'][] = $path; return true; }

function wp_generate_attachment_metadata( $id, $file ) {
	$GLOBALS['generated']++;
	$metadata = $GLOBALS['metadata'][ $id ] ?? [];
	$metadata['sizes'] = [];
	foreach ( $GLOBALS['sizes'] as $name => $size ) {
		$metadata['sizes'][ $name ] = [
			'file'   => 'image-' . $size['width'] . 'x' . $size['height'] . '.jpg',
			'width'  => $size['width'],
			'height' => $size['height'],
		];
	}
	return $metadata;
}

function get_posts( $args ) {
	$ids = $GLOBALS['attachments'];
	$offset = (int) ( $args['offset'] ?? 0 );
	$limit  = (int) ( $args['posts_per_page'] ?? -1 );
	if ( $limit < 0 ) {
		return array_slice( $ids, $offset );
	}
	return array_slice( $ids, $offset, $limit );
}

spl_autoload_register( function ( $class ) {
	$prefix = 'Backdrop\\GenerateThumbnails\\';
	if ( 0 === strpos( $class, $prefix ) ) {
		$file = __DIR__ . '/../src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
} );

require __DIR__ . '/../src/functions-helpers.php';
