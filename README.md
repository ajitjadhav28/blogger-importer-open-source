# Blogger Importer - Open Source

A WordPress plugin to import posts and media from a Blogger export (feed.atom and media ZIP) into WordPress. Supports author selection, category import, and robust error handling. Open source for the community.

## Features
- Import posts from Blogger's feed.atom file
- Import and attach media from Blogger media ZIP
- Assign imported posts to any WordPress user
- Automatically create and assign categories from Blogger
- Robust error handling and logging
- Clean admin UI

## Installation
1. Download the plugin ZIP or clone this repo.
2. Copy the plugin folder to your WordPress `wp-content/plugins` directory.
3. Activate the plugin from the WordPress admin Plugins page.

## Usage
1. Go to Tools > Blogger Importer - Open Source in your WordPress admin.
2. Upload your Blogger `feed.atom` file (required).
3. Upload your Blogger media ZIP (optional, for images/media).
4. Select the WordPress user to assign imported posts to.
5. Click 'Import Posts'.
6. Review the summary for imported/skipped posts and any errors.

## Requirements
- WordPress 5.0 or later
- PHP 7.2 or later
- Sufficient PHP upload_max_filesize and max_execution_time for large imports

## Troubleshooting
- If you see upload errors, increase `upload_max_filesize` and `post_max_size` in your PHP config.
- For timeouts, increase `max_execution_time`.
- Check `wp-content/debug.log` for detailed error logs if WP_DEBUG is enabled.

## License
GPLv3 or later. Contributions welcome!