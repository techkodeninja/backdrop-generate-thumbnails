# Changelog

## 0.1.0 - December 11, 2026
The first release.

Added
* `Backdrop\GenerateThumbnails\Regenerator`, which finds image attachments, works out which registered sizes are missing or wrong (absent from metadata, file gone, or cropped dimensions changed — never expecting sizes larger than the original), finds orphaned sizes from old themes, and regenerates with `wp_generate_attachment_metadata()`.
* Tools → Generate Thumbnails admin page, regenerating in AJAX batches with progress, only-missing and delete-orphans options.
* "Regenerate Thumbnails" media-library row action (single image) and bulk action (selected images, only-missing).
* `wp backdrop thumbnails regenerate` WP-CLI command with `--ids`, `--only-missing`, `--delete-orphans` and `--size` options.
* `Backdrop\GenerateThumbnails\Provider`, which binds the shared regenerator as `backdrop-generate-thumbnails` and registers the admin UI and CLI command.
* `Backdrop\GenerateThumbnails\regenerate_thumbnail()` helper.
* Dependency free tests (`php tests/run.php`) and a GitHub Action that lints and runs them on PHP 7.4 to 8.3.

Planned for 0.2.0
* Background queue (WP-Cron based) for unattended regeneration. Not in 0.1.0 — the admin page batches over AJAX.
