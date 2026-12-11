<?php
/**
 * Dependency free tests. Run with: php tests/run.php
 */

require __DIR__ . '/bootstrap.php';

use Backdrop\GenerateThumbnails\Regenerator;

$failed = 0;

function check( string $label, $actual, $expected ): void {
	global $failed;
	if ( $actual === $expected ) {
		echo "ok   - {$label}\n";
		return;
	}
	$failed++;
	echo "FAIL - {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

$sizes = [
	'thumbnail' => [ 'width' => 150, 'height' => 150, 'crop' => true ],
	'medium'    => [ 'width' => 300, 'height' => 300, 'crop' => false ],
	'large'     => [ 'width' => 1024, 'height' => 1024, 'crop' => false ],
];

// sizeIsExpected: core never upscales.
check( 'crop size expected for big original', Regenerator::sizeIsExpected( $sizes['thumbnail'], 1200, 630 ), true );
check( 'large not expected for 800px original', Regenerator::sizeIsExpected( $sizes['large'], 800, 600 ), false );
check( 'medium expected for 800px original', Regenerator::sizeIsExpected( $sizes['medium'], 800, 600 ), true );
check( 'crop size not expected when original too short', Regenerator::sizeIsExpected( $sizes['thumbnail'], 1200, 100 ), false );
check( 'zero size never expected', Regenerator::sizeIsExpected( [ 'width' => 0, 'height' => 0, 'crop' => false ], 1200, 630 ), false );

// missingSizes.
$complete = [
	'width' => 1200, 'height' => 630,
	'sizes' => [
		'thumbnail' => [ 'file' => 'image-150x150.jpg', 'width' => 150, 'height' => 150 ],
		'medium'    => [ 'file' => 'image-300x158.jpg', 'width' => 300, 'height' => 158 ],
		'large'     => [ 'file' => 'image-1024x538.jpg', 'width' => 1024, 'height' => 538 ],
	],
];
check( 'complete metadata has no missing sizes', Regenerator::missingSizes( $complete, $sizes ), [] );

$missing_medium = $complete;
unset( $missing_medium['sizes']['medium'] );
check( 'absent medium is missing', Regenerator::missingSizes( $missing_medium, $sizes ), [ 'medium' ] );

$wrong_crop = $complete;
$wrong_crop['sizes']['thumbnail'] = [ 'file' => 'image-100x100.jpg', 'width' => 100, 'height' => 100 ];
check( 'wrong crop dimensions are missing', Regenerator::missingSizes( $wrong_crop, $sizes ), [ 'thumbnail' ] );

check(
	'file gone from disk is missing',
	Regenerator::missingSizes( $complete, $sizes, function( string $file ): bool {
		return 'image-300x158.jpg' !== $file;
	} ),
	[ 'medium' ]
);

// orphanSizes.
$with_orphan = $complete;
$with_orphan['sizes']['old-theme-size'] = [ 'file' => 'image-600x315.jpg', 'width' => 600, 'height' => 315 ];
check( 'unregistered stored size is an orphan', Regenerator::orphanSizes( $with_orphan, $sizes ), [ 'old-theme-size' ] );
check( 'no orphans when all registered', Regenerator::orphanSizes( $complete, $sizes ), [] );

// regenerate(): skip, regenerate, fail, orphan cleanup.
$tmp = tempnam( sys_get_temp_dir(), 'bgt-' );
file_put_contents( $tmp, 'fake-image' );
// Size files must exist next to the original, or they count as missing.
foreach ( [ 'image-150x150.jpg', 'image-300x158.jpg', 'image-1024x538.jpg', 'image-600x315.jpg' ] as $name ) {
	file_put_contents( dirname( $tmp ) . '/' . $name, 'fake-size' );
}

$GLOBALS['sizes']    = $sizes;
$GLOBALS['posts']    = [ 1 => 'attachment', 2 => 'attachment', 3 => 'post' ];
$GLOBALS['images']   = [ 1 => true, 2 => true, 3 => false ];
$GLOBALS['files']    = [ 1 => $tmp, 2 => $tmp, 3 => $tmp ];
$GLOBALS['metadata'] = [ 1 => $complete, 2 => $with_orphan, 3 => [] ];

$regenerator = new Regenerator();

$GLOBALS['generated'] = 0;
$result = $regenerator->regenerate( 1, [ 'only_missing' => true ] );
check( 'only-missing skips a complete image', $result['status'], 'skipped' );
check( 'skip does not generate', $GLOBALS['generated'], 0 );

$result = $regenerator->regenerate( 1 );
check( 'force regenerates a complete image', $result['status'], 'regenerated' );
check( 'force generates once', $GLOBALS['generated'], 1 );
check( 'metadata written back', isset( $GLOBALS['updated'][1]['sizes']['thumbnail'] ), true );

$GLOBALS['deleted'] = [];
$result = $regenerator->regenerate( 2, [ 'only_missing' => true, 'delete_orphans' => true ] );
check( 'orphan cleanup still regenerates', $result['status'], 'regenerated' );
check( 'orphan reported', $result['orphans'], [ 'old-theme-size' ] );
check( 'orphan file deleted', $GLOBALS['deleted'], [ dirname( $tmp ) . '/image-600x315.jpg' ] );

$result = $regenerator->regenerate( 3 );
check( 'non-image fails', $result['status'], 'failed' );

$result = $regenerator->regenerate( 99 );
check( 'unknown attachment fails', $result['status'], 'failed' );

// Batch summary + attachment listing.
$GLOBALS['attachments'] = [ 1, 2 ];
check( 'attachmentIds honours limit/offset', $regenerator->attachmentIds( 1, 1 ), [ 2 ] );
check( 'countAttachments', $regenerator->countAttachments(), 2 );

$summary = $regenerator->regenerateMany( [ 1, 3 ], [ 'only_missing' => true ] );
check( 'batch skipped count', $summary['skipped'], 1 );
check( 'batch failed count', $summary['failed'], 1 );

// Helper.
check( 'helper skips complete image', \Backdrop\GenerateThumbnails\regenerate_thumbnail( 1, [ 'only_missing' => true ] )['status'], 'skipped' );

unlink( $tmp );
foreach ( [ 'image-150x150.jpg', 'image-300x158.jpg', 'image-1024x538.jpg', 'image-600x315.jpg' ] as $name ) {
	$path = dirname( $tmp ) . '/' . $name;
	if ( file_exists( $path ) ) {
		unlink( $path );
	}
}

echo $failed ? "\n{$failed} check(s) failed.\n" : "\nAll checks passed.\n";
exit( $failed ? 1 : 0 );
