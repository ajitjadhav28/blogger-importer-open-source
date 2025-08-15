<?php
/*
 * Blogger Importer - Open Source
 *
 * Copyright (C) 2025 Ajit Jadhav
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/*
Plugin Name: Blogger Importer - Open Source
Plugin URI: https://github.com/ajitjadhav28/blogger-importer-open-source
Description: Import posts and media from a Blogger export (feed.atom and media ZIP) into WordPress. Supports author selection, category import, and robust error handling. Open source for the community.
Version: 1.0.0
Author: Ajit Jadhav
Author URI: https://github.com/ajitjadhav28
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Text Domain: blogger-importer-open-source
Domain Path: /languages
------------------------------------------------------------------------
*/

if (!defined('ABSPATH')) exit;

class Blogger_Importer_OSS {
    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_styles']);
    }

    public function add_menu() {
        add_management_page(
            'Blogger Importer - Open Source',
            'Blogger Importer - Open Source',
            'manage_options',
            'blogger-importer-oss',
            [$this, 'importer_page']
        );
    }

    public function enqueue_admin_styles($hook) {
        if ($hook !== 'tools_page_blogger-importer-oss') return;
        wp_enqueue_style('blogger-importer-oss', plugin_dir_url(__FILE__) . 'style.css');
    }

    public function importer_page() {
        if (!current_user_can('manage_options')) return;

        if (isset($_POST['submit']) && check_admin_referer('blogger_importer_oss')) {
            $this->handle_import();
        } else {
            $this->import_form();
        }
    }

    private function import_form() {
        $users = get_users(['fields' => ['ID', 'display_name']]);
        ?>
        <div class="wrap blogger-importer-wrap">
            <h1>Blogger Importer - Open Source</h1>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('blogger_importer_oss'); ?>
                <p>
                    <label for="feed_file">Select Blogger feed.atom file:</label><br>
                    <input type="file" name="feed_file" id="feed_file" accept=".atom,.xml" required>
                </p>
                <p>
                    <label for="media_zip">Select Media ZIP (optional):</label><br>
                    <input type="file" name="media_zip" id="media_zip" accept=".zip">
                </p>
                <p>
                    <label for="author_id">Select Author for Imported Posts:</label><br>
                    <select name="author_id" id="author_id" required>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo esc_attr($user->ID); ?>"><?php echo esc_html($user->display_name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <input type="submit" name="submit" class="button button-primary" value="Import Posts">
                </p>
            </form>
        </div>
        <?php
    }

    private function handle_import() {
        $author_id = intval($_POST['author_id']);
        $imported = 0;
        $skipped = 0;
        $found_posts = 0;
        $found_comments = 0;
        $media_map = [];
        $media_dir = '';

        // Handle media ZIP upload
        if (isset($_FILES['media_zip']) && $_FILES['media_zip']['error'] === UPLOAD_ERR_OK) {
            $zip = new ZipArchive();
            $tmp_zip = $_FILES['media_zip']['tmp_name'];
            $media_dir = wp_upload_dir()['basedir'] . '/blogger_import_media_' . time();
            mkdir($media_dir, 0755, true);
            if ($zip->open($tmp_zip) === TRUE) {
                $zip->extractTo($media_dir);
                $zip->close();
                $media_map = $this->map_media_files($media_dir);
            }
        }

        // Handle feed.atom upload
        if (!isset($_FILES['feed_file']) || $_FILES['feed_file']['error'] !== UPLOAD_ERR_OK) {
            $error_code = isset($_FILES['feed_file']['error']) ? $_FILES['feed_file']['error'] : 'not set';
            $error_message = 'Unknown error.';
            switch ($error_code) {
                case UPLOAD_ERR_INI_SIZE:
                    $error_message = 'The uploaded file exceeds the upload_max_filesize directive in php.ini.';
                    break;
                case UPLOAD_ERR_FORM_SIZE:
                    $error_message = 'The uploaded file exceeds the MAX_FILE_SIZE directive specified in the HTML form.';
                    break;
                case UPLOAD_ERR_PARTIAL:
                    $error_message = 'The uploaded file was only partially uploaded.';
                    break;
                case UPLOAD_ERR_NO_FILE:
                    $error_message = 'No file was uploaded.';
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                    $error_message = 'Missing a temporary folder.';
                    break;
                case UPLOAD_ERR_CANT_WRITE:
                    $error_message = 'Failed to write file to disk.';
                    break;
                case UPLOAD_ERR_EXTENSION:
                    $error_message = 'A PHP extension stopped the file upload.';
                    break;
                case UPLOAD_ERR_OK:
                    $error_message = 'No error.';
                    break;
                default:
                    $error_message = 'Unknown upload error code: ' . $error_code;
            }
            error_log('[Blogger Importer] Feed file upload error: code=' . $error_code . ' message=' . $error_message);
            echo '<div class="notice notice-error"><p>Error uploading feed file. (Error code: ' . esc_html($error_code) . ')<br>' . esc_html($error_message) . '</p></div>';
            $this->import_form();
            return;
        }
        $xml = simplexml_load_file($_FILES['feed_file']['tmp_name']);
        if (!$xml) {
            echo '<div class="notice notice-error"><p>Invalid XML file.</p></div>';
            $this->import_form();
            return;
        }
        $entries = $xml->entry;
        foreach ($entries as $entry) {
            // Determine entry type (POST, COMMENT, etc.)
            $blogger_type = isset($entry->children('http://schemas.google.com/blogger/2018')->type)
                ? (string)$entry->children('http://schemas.google.com/blogger/2018')->type
                : '';
            // Fallback: check <category term> for post type
            $is_post = false;
            if (strtoupper($blogger_type) === 'POST') {
                $is_post = true;
            } elseif (isset($entry->category)) {
                foreach ($entry->category as $cat) {
                    if ((string)$cat['term'] === 'http://schemas.google.com/blogger/2008/kind#post') {
                        $is_post = true;
                        break;
                    }
                }
            }
            if ($is_post) {
                $found_posts++;
            } else {
                $found_comments++;
                continue;
            }
            $title = (string)$entry->title;
            $content = (string)$entry->content;
            $published = (string)$entry->published;
            // Replace image/media links in content
            if ($media_map) {
                $content = $this->replace_media_links($content, $media_map);
            }
            // Use WP_Query instead of deprecated get_page_by_title
            $existing_query = new WP_Query([
                'title' => $title,
                'post_type' => 'post',
                'post_status' => 'any',
                'posts_per_page' => 1,
                'fields' => 'ids',
            ]);
            if ($existing_query->have_posts()) {
                $skipped++;
                continue;
            }
            // Parse Blogger categories and assign to WP post
            $wp_categories = array();
            if (isset($entry->category)) {
                foreach ($entry->category as $cat) {
                    $cat_term = (string)$cat['term'];
                    if ($cat_term && strpos($cat_term, 'kind#post') === false) { // skip kind#post
                        // Check if category exists, create if not
                        $cat_obj = get_category_by_slug(sanitize_title($cat_term));
                        if (!$cat_obj) {
                            $cat_id = wp_create_category($cat_term);
                        } else {
                            $cat_id = $cat_obj->term_id;
                        }
                        $wp_categories[] = $cat_id;
                    }
                }
            }
            $post_data = [
                'post_title'    => $title,
                'post_content'  => $content,
                'post_status'   => 'publish',
                'post_author'   => $author_id,
                'post_date'     => date('Y-m-d H:i:s', strtotime($published)),
                'post_date_gmt' => gmdate('Y-m-d H:i:s', strtotime($published)),
                'post_category' => $wp_categories,
            ];
            $post_id = wp_insert_post($post_data);
            // Attach images to post
            if ($media_map && $post_id) {
                $this->attach_images_to_post($content, $post_id, $media_map);
            }
            $imported++;
        }
        echo '<div class="notice notice-success"><p>Found ' . $found_posts . ' posts and ' . $found_comments . ' comments/other entries.<br>Imported ' . $imported . ' new posts. Skipped ' . $skipped . ' duplicate posts.</p></div>';
        $this->import_form();
    }

    private function map_media_files($media_dir) {
        $map = [];
        $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($media_dir));
        foreach ($rii as $file) {
            if ($file->isDir()) continue;
            $basename = $file->getBasename();
            $map[$basename] = $file->getPathname();
        }
        return $map;
    }

    private function replace_media_links($content, $media_map) {
        // Replace Blogger image URLs with local URLs if file exists in map
        return preg_replace_callback('/src=["\']([^"\']+)["\']/', function($matches) use ($media_map) {
            $url = $matches[1];
            $filename = basename(parse_url($url, PHP_URL_PATH));
            if (isset($media_map[$filename])) {
                $upload_dir = wp_upload_dir();
                return 'src="' . $upload_dir['baseurl'] . '/blogger_imported/' . $filename . '"';
            }
            return $matches[0];
        }, $content);
    }

    private function attach_images_to_post($content, $post_id, $media_map) {
        $upload_dir = wp_upload_dir();
        if (!file_exists($upload_dir['basedir'] . '/blogger_imported')) {
            mkdir($upload_dir['basedir'] . '/blogger_imported', 0755, true);
        }
        preg_match_all('/src=["\']([^"\']+)["\']/', $content, $matches);
        foreach ($matches[1] as $url) {
            $filename = basename(parse_url($url, PHP_URL_PATH));
            if (isset($media_map[$filename])) {
                $dest = $upload_dir['basedir'] . '/blogger_imported/' . $filename;
                if (!file_exists($dest)) {
                    copy($media_map[$filename], $dest);
                }
                $filetype = wp_check_filetype($filename, null);
                $attachment = [
                    'post_mime_type' => $filetype['type'],
                    'post_title'     => sanitize_file_name($filename),
                    'post_content'   => '',
                    'post_status'    => 'inherit'
                ];
                $attach_id = wp_insert_attachment($attachment, $dest, $post_id);
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                // Suppress exif_read_data warnings
                $attach_data = @wp_generate_attachment_metadata($attach_id, $dest);
                wp_update_attachment_metadata($attach_id, $attach_data);
            }
        }
    }
}

new Blogger_Importer_OSS();
