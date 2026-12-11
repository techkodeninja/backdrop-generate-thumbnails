# Backdrop Generate Thumbnails

Regenerates image thumbnail sizes for ClassicPress and WordPress, built on [Backdrop](https://github.com/backdrop-dev/framework) 2.0.

In the spirit of Alex Mills' Regenerate Thumbnails, with the checks a large library needs: skip images whose sizes are already correct, clean up orphaned sizes from old themes, and run it from WP-CLI.

## Features

- **Tools → Generate Thumbnails** — regenerate every image, in small AJAX batches with a progress bar, so a large library does not time out in one request.
- **Only missing** — skip images where every expected size is present, on disk, and (for cropped sizes) the right dimensions. Sizes larger than the original are never expected, matching core.
- **Delete orphans** — optionally delete files for stored sizes that are no longer registered, e.g. left behind by a previous theme. The original file and current sizes are never deleted.
- **Single image** — "Regenerate Thumbnails" row action in the media library.
- **Selected images** — "Regenerate Thumbnails" bulk action in the media library (only-missing).
- **WP-CLI** — `wp backdrop thumbnails regenerate [--ids=12,34] [--only-missing] [--delete-orphans] [--size=medium]`. `--size` restricts the only-missing check to one size; core has no per-size regeneration API, so a regeneration still rebuilds every size.

## Planned for 0.2.0

- A true background queue (WP-Cron based) so regeneration can run unattended instead of in browser batches. This is **not** in 0.1.0 — the admin page batches over AJAX and must stay open.

## Install

As a plugin, with Composer dependencies installed:

```bash
composer require techkodeninja/backdrop-generate-thumbnails
```

Then activate it, or register the provider with a Backdrop application that is already booted:

```php
$app->provider( \Backdrop\GenerateThumbnails\Provider::class );
```

## Helpers

```php
use function Backdrop\GenerateThumbnails\regenerate_thumbnail;

$result = regenerate_thumbnail( $attachment_id, [
	'only_missing'   => true,
	'delete_orphans' => false,
] );
// $result: ['id' => …, 'status' => 'regenerated|skipped|failed',
//           'missing' => […], 'orphans' => […], 'message' => …]
```

## Requirements

- PHP 7.4 or later
- ClassicPress 2.0 / WordPress 5.0 or later
- `backdrop-dev/framework` ^2.0

## License

GPL-2.0-or-later.
