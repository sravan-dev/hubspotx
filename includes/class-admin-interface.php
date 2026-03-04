<?php
/**
 * Admin Interface Class
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HubspotX_Admin_Interface
{

    private static $instance = null;
    private $api;

    /**
     * Get singleton instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->api = HubspotX_API::get_instance();
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks()
    {
        // AJAX actions
        add_action('wp_ajax_hubspotx_delete_blog', array($this, 'ajax_delete_blog'));
        add_action('wp_ajax_hubspotx_save_blog', array($this, 'ajax_save_blog'));
        add_action('wp_ajax_hubspotx_import_blog', array($this, 'ajax_import_blog'));
        add_action('wp_ajax_hubspotx_import_all_blogs', array($this, 'ajax_import_all_blogs'));
        add_action('wp_ajax_hubspotx_remove_import', array($this, 'ajax_remove_import'));
        add_action('wp_ajax_hubspotx_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_hubspotx_fix_titles', array($this, 'ajax_fix_titles'));
        add_action('wp_ajax_hubspotx_remove_all_imports', array($this, 'ajax_remove_all_imports'));
        add_action('wp_ajax_hubspotx_get_faqs', array($this, 'ajax_get_faqs'));
        add_action('wp_ajax_hubspotx_save_faqs', array($this, 'ajax_save_faqs'));

        // Handle form submissions
        add_action('admin_init', array($this, 'handle_settings_save'));
    }

    /**
     * Handle settings save
     */
    public function handle_settings_save()
    {
        if (!isset($_POST['hubspotx_save_settings'])) {
            return;
        }

        if (!check_admin_referer('hubspotx_settings_nonce', 'hubspotx_settings_nonce_field')) {
            wp_die(__('Security check failed', 'hubspotx'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized access', 'hubspotx'));
        }

        $api_key = isset($_POST['hubspotx_api_key']) ? sanitize_text_field(wp_unslash($_POST['hubspotx_api_key'])) : '';
        $auto_import_enabled = isset($_POST['hubspotx_auto_import_enabled']) ? 1 : 0;
        $auto_import_interval = isset($_POST['hubspotx_auto_import_interval']) ? sanitize_text_field(wp_unslash($_POST['hubspotx_auto_import_interval'])) : 'hourly';
        $auto_import_limit = isset($_POST['hubspotx_auto_import_limit']) ? intval(wp_unslash($_POST['hubspotx_auto_import_limit'])) : 5;

        $allowed_intervals = array('hourly', 'twicedaily', 'daily');
        if (!in_array($auto_import_interval, $allowed_intervals, true)) {
            $auto_import_interval = 'hourly';
        }

        $auto_import_limit = max(1, min(20, $auto_import_limit));

        $this->api->update_api_key($api_key);
        update_option('hubspotx_auto_import_enabled', $auto_import_enabled);
        update_option('hubspotx_auto_import_interval', $auto_import_interval);
        update_option('hubspotx_auto_import_limit', $auto_import_limit);

        if (class_exists('HubspotX')) {
            HubspotX::get_instance()->sync_auto_import_schedule();
        }

        add_settings_error(
            'hubspotx_messages',
            'hubspotx_message',
            __('Settings saved successfully.', 'hubspotx'),
            'updated'
        );

        set_transient('hubspotx_settings_saved', true, 30);
    }

    /**
     * AJAX: Delete blog post
     */
    /**
     * AJAX: Delete blog post
     */
    public function ajax_delete_blog()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $post_id = isset($_POST['post_id']) ? sanitize_text_field(wp_unslash($_POST['post_id'])) : '';

        if (empty($post_id)) {
            wp_send_json_error(array('message' => __('Invalid post ID', 'hubspotx')));
        }

        // Check if there's a linked WordPress post.
        $wp_post_id = $this->get_wordpress_post_id_by_hubspot_id($post_id);

        // Delete from HubSpot first so we do not remove local data if API deletion fails.
        $result = $this->api->delete_blog_post($post_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        $response = array('message' => __('Blog post deleted successfully', 'hubspotx'));

        if ($wp_post_id) {
            $deleted = wp_delete_post($wp_post_id, true); // Force delete the WP post
            if (!$deleted) {
                $response['warning'] = __('Deleted on HubSpot, but failed to remove the linked WordPress post.', 'hubspotx');
            }
        }

        wp_send_json_success($response);
    }

    /**
     * AJAX: Save blog post
     */
    public function ajax_save_blog()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $post_id = isset($_POST['post_id']) ? sanitize_text_field(wp_unslash($_POST['post_id'])) : '';
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $slug = isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : ''; // Sanitize as title for slugs
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $meta_description = isset($_POST['meta_description']) ? sanitize_text_field(wp_unslash($_POST['meta_description'])) : '';
        $featured_image = isset($_POST['featured_image']) ? esc_url_raw(wp_unslash($_POST['featured_image'])) : '';

        $data = array(
            'name' => $title,
            'slug' => $slug,
            'postBody' => $content,
            'metaDescription' => $meta_description,
            'featuredImage' => $featured_image,
        );

        $result = $this->api->update_blog_post($post_id, $data);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => __('Blog post updated successfully', 'hubspotx')));
    }

    /**
     * AJAX: Test API connection
     */
    public function ajax_test_connection()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
        $is_connected = $this->api->test_connection_with_key($api_key);

        if ($is_connected) {
            wp_send_json_success(array('message' => __('Connection successful!', 'hubspotx')));
        } else {
            wp_send_json_error(array('message' => __('Connection failed. Please check your API key.', 'hubspotx')));
        }
    }

    /**
     * AJAX: Import blog post to WordPress
     */
    public function ajax_import_blog()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $post_id = isset($_POST['post_id']) ? sanitize_text_field(wp_unslash($_POST['post_id'])) : '';

        if (empty($post_id)) {
            wp_send_json_error(array('message' => __('Invalid post ID', 'hubspotx')));
        }

        $result = $this->import_blog_to_wordpress($post_id);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message' => __('Blog post imported successfully', 'hubspotx'),
            'wp_post_id' => $result['wp_post_id'],
            'post_type' => $result['post_type'],
            'permalink' => $result['permalink']
        ));
    }

    /**
     * AJAX: Import all blogs in batches.
     */
    public function ajax_import_all_blogs()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $offset = isset($_POST['offset']) ? max(0, intval(wp_unslash($_POST['offset']))) : 0;
        $batch_size = isset($_POST['batch_size']) ? intval(wp_unslash($_POST['batch_size'])) : 5;
        $batch_size = max(1, min(20, $batch_size));

        $response = $this->api->get_blog_posts($batch_size, $offset);

        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => $response->get_error_message()));
        }

        $blogs = isset($response['results']) && is_array($response['results']) ? $response['results'] : array();
        $total = isset($response['total']) ? (int) $response['total'] : ($offset + count($blogs));

        $fetched_count = count($blogs);
        $processed = $fetched_count;
        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $imported_ids = array();
        $skipped_ids = array();
        $failed_items = array();

        foreach ($blogs as $blog) {
            if (empty($blog['id'])) {
                $failed++;
                continue;
            }

            $hubspot_id = (string) $blog['id'];

            $import_result = $this->import_blog_to_wordpress($hubspot_id);

            if (is_wp_error($import_result)) {
                if ($import_result->get_error_code() === 'already_imported') {
                    $skipped++;
                    $skipped_ids[] = $hubspot_id;
                } else {
                    $failed++;
                    $failed_items[] = array(
                        'post_id' => $hubspot_id,
                        'message' => $import_result->get_error_message(),
                    );
                }
                continue;
            }

            $imported++;
            $imported_ids[] = $hubspot_id;
        }

        $next_offset = $offset + $fetched_count;
        $done = ($fetched_count === 0) || ($next_offset >= $total);

        wp_send_json_success(array(
            'offset' => $offset,
            'next_offset' => $next_offset,
            'batch_size' => $batch_size,
            'total' => $total,
            'processed' => $processed,
            'imported' => $imported,
            'skipped' => $skipped,
            'failed' => $failed,
            'imported_ids' => $imported_ids,
            'skipped_ids' => $skipped_ids,
            'failed_items' => $failed_items,
            'done' => $done,
        ));
    }

    /**
     * Import a HubSpot blog post into WordPress.
     */
    public function import_blog_to_wordpress($hubspot_id)
    {
        $hubspot_id = sanitize_text_field((string) $hubspot_id);

        if (empty($hubspot_id)) {
            return new WP_Error('invalid_post_id', __('Invalid post ID', 'hubspotx'));
        }

        if ($this->is_blog_imported($hubspot_id)) {
            return new WP_Error('already_imported', __('Blog post already imported', 'hubspotx'));
        }

        $blog = $this->api->get_blog_post($hubspot_id);
        if (is_wp_error($blog)) {
            return $blog;
        }

        return $this->create_wordpress_post_from_hubspot_blog($blog);
    }

    /**
     * Build and insert the WordPress post for a HubSpot blog payload.
     */
    private function create_wordpress_post_from_hubspot_blog($blog)
    {
        if (!is_array($blog) || empty($blog['id']) || empty($blog['name'])) {
            return new WP_Error('invalid_blog_data', __('Invalid blog data received from HubSpot.', 'hubspotx'));
        }

        // 1. Resolve Categories from Topics
        $topic_map = $this->get_topic_map();
        $hubspot_categories = array();

        if (!empty($blog['topics']) && is_array($blog['topics'])) {
            foreach ($blog['topics'] as $val) {
                $tid = is_array($val) ? (isset($val['id']) ? $val['id'] : null) : $val;
                if ($tid) {
                    $hubspot_categories[] = $tid;
                }
            }
        }
        $category_ids = $this->resolve_terms($hubspot_categories, 'category', $topic_map);

        // 2. Resolve Tags from tagIds
        $hubspot_tags = !empty($blog['tagIds']) && is_array($blog['tagIds']) ? $blog['tagIds'] : array();
        $tag_ids = $this->resolve_terms($hubspot_tags, 'post_tag', $topic_map);

        // 3. Prepare Metadata and Slug
        $clean_title = sanitize_text_field($this->clean_hubspot_title($blog['name']));

        $clean_meta_desc = !empty($blog['metaDescription'])
            ? sanitize_text_field($blog['metaDescription'])
            : '';

        $meta_input = array(
            'hubspot_id' => $blog['id'],
            'hubspot_url' => isset($blog['url']) ? esc_url_raw($blog['url']) : '',
            'hubspot_featured_image' => !empty($blog['featuredImage']) ? esc_url_raw($blog['featuredImage']) : '',
            'hubspot_featured_image_alt' => !empty($blog['featuredImageAltText']) ? sanitize_text_field($blog['featuredImageAltText']) : $clean_title,
            // Override SEO plugin title templates so only the post title appears (no site name appended).
            'rank_math_title'        => $clean_title,
            '_yoast_wpseo_title'     => $clean_title,
            // Store and apply the actual HubSpot meta description.
            'hubspot_meta_description'   => $clean_meta_desc,
            'rank_math_description'      => $clean_meta_desc,
            '_yoast_wpseo_metadesc'      => $clean_meta_desc,
            // Record when this post was imported into WordPress.
            'hubspot_import_date'  => current_time('mysql'),
        );

        if (!empty($category_ids)) {
            // Set primary category for SEO plugins immediately.
            $primary_cat_id = $category_ids[0];
            $meta_input['rank_math_primary_category'] = $primary_cat_id;
            $meta_input['_yoast_wpseo_primary_category'] = $primary_cat_id;
        }

        // Handle HubSpot slug (extract the last part of the path).
        $hubspot_slug = isset($blog['slug']) ? $blog['slug'] : '';
        if (!empty($hubspot_slug)) {
            $slug_parts = explode('/', trim($hubspot_slug, '/'));
            $hubspot_slug = end($slug_parts);
        }

        // 4. Prepare post data.
        $post_content = isset($blog['postBody']) ? wp_kses_post($blog['postBody']) : '';

        // Prepend featured image to content to ensure visibility.
        if (!empty($blog['featuredImage'])) {
            $image_html = '<div class="hubspot-featured-image" style="margin-bottom: 20px;">';
            $image_html .= '<img src="' . esc_url($blog['featuredImage']) . '" alt="' . esc_attr($blog['name']) . '" style="max-width: 100%; height: auto; border-radius: 8px;">';
            $image_html .= '</div>';
            $post_content = $image_html . $post_content;
        }

        $publish_date_raw = isset($blog['publishDate']) ? $blog['publishDate'] : '';
        $publish_timestamp = is_numeric($publish_date_raw) ? ((int) $publish_date_raw / 1000) : strtotime($publish_date_raw);
        if (!$publish_timestamp) {
            $publish_timestamp = current_time('timestamp');
        }

        $post_data = array(
            'post_title' => $clean_title,
            'post_content' => $post_content,
            'post_excerpt' => isset($blog['postSummary']) ? sanitize_text_field($blog['postSummary']) : '',
            'post_status' => isset($blog['state']) && strtolower($blog['state']) === 'published' ? 'publish' : 'draft',
            'post_date' => date('Y-m-d H:i:s', $publish_timestamp),
            'post_type' => 'hubspot_post',
            'post_name' => $hubspot_slug,
            'post_category' => $category_ids,
            'tags_input' => $tag_ids,
            'meta_input' => $meta_input,
        );

        $wp_post_id = wp_insert_post($post_data);
        if (is_wp_error($wp_post_id)) {
            return $wp_post_id;
        }

        // Remove "Uncategorized" when HubSpot categories were resolved.
        if (!empty($category_ids)) {
            $default_cat_id = get_option('default_category');
            if ($default_cat_id && !in_array($default_cat_id, $category_ids, true)) {
                wp_remove_object_terms($wp_post_id, (int) $default_cat_id, 'category');
            }
        }

        clean_post_cache($wp_post_id);
        wp_update_post(array('ID' => $wp_post_id));

        if (!empty($blog['featuredImage'])) {
            $this->sideload_featured_image($wp_post_id, $blog['featuredImage'], $blog['name']);
        }

        return array(
            'wp_post_id' => (int) $wp_post_id,
            'post_type' => get_post_type($wp_post_id),
            'permalink' => get_permalink($wp_post_id),
        );
    }

    /**
     * AJAX: Remove imported blog post
     */
    public function ajax_remove_import()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('delete_posts')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $hubspot_id = isset($_POST['post_id']) ? sanitize_text_field(wp_unslash($_POST['post_id'])) : '';

        if (empty($hubspot_id)) {
            wp_send_json_error(array('message' => __('Invalid post ID', 'hubspotx')));
        }

        $wp_post_id = $this->get_wordpress_post_id_by_hubspot_id($hubspot_id);

        if (!$wp_post_id) {
            wp_send_json_error(array('message' => __('Imported post not found', 'hubspotx')));
        }

        $deleted = wp_delete_post($wp_post_id, true); // Force delete

        if (!$deleted) {
            wp_send_json_error(array('message' => __('Failed to delete post', 'hubspotx')));
        }

        wp_send_json_success(array('message' => __('Import removed successfully', 'hubspotx')));
    }

    /**
     * Sideload featured image
     */
    private function sideload_featured_image($post_id, $image_url, $desc)
    {
        if (!function_exists('media_sideload_image')) {
            require_once(ABSPATH . 'wp-admin/includes/media.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/image.php');
        }

        $upload = media_sideload_image($image_url, $post_id, $desc, 'id');

        if (!is_wp_error($upload)) {
            set_post_thumbnail($post_id, $upload);
        }
    }

    /**
     * Check if blog is already imported
     */
    public function is_blog_imported($hubspot_id)
    {
        $query = new WP_Query(array(
            'post_type' => 'hubspot_post',
            'post_status' => 'any',
            'meta_key' => 'hubspot_id',
            'meta_value' => $hubspot_id,
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ));

        return $query->have_posts();
    }

    /**
     * Get WordPress post ID by HubSpot ID
     */
    public function get_wordpress_post_id_by_hubspot_id($hubspot_id)
    {
        $query = new WP_Query(array(
            'post_type' => 'hubspot_post',
            'post_status' => 'any',
            'meta_key' => 'hubspot_id',
            'meta_value' => $hubspot_id,
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ));

        if ($query->have_posts()) {
            return $query->posts[0];
        }
        return false;
    }

    /**
     * Get a map of HubSpot IDs to imported WordPress post IDs for a list of HubSpot posts.
     */
    public function get_imported_posts_map($hubspot_ids)
    {
        $map = array();

        if (empty($hubspot_ids) || !is_array($hubspot_ids)) {
            return $map;
        }

        $hubspot_ids = array_values(array_filter(array_map('sanitize_text_field', $hubspot_ids)));
        if (empty($hubspot_ids)) {
            return $map;
        }

        $query = new WP_Query(array(
            'post_type' => 'hubspot_post',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => array(
                array(
                    'key' => 'hubspot_id',
                    'value' => $hubspot_ids,
                    'compare' => 'IN',
                ),
            ),
        ));

        foreach ($query->posts as $wp_post_id) {
            $hubspot_id = get_post_meta($wp_post_id, 'hubspot_id', true);
            if ($hubspot_id !== '') {
                $map[(string) $hubspot_id] = (int) $wp_post_id;
            }
        }

        return $map;
    }

    /**
     * Get paginated blog posts
     */
    public function get_paginated_blogs($page = 1, $per_page = 20)
    {
        $offset = ($page - 1) * $per_page;
        return $this->api->get_blog_posts($per_page, $offset);
    }

    /**
     * Get single blog for editing
     */
    public function get_blog_for_edit($post_id)
    {
        return $this->api->get_blog_post($post_id);
    }

    /**
     * Get topic ID to Name map
     */
    public function get_topic_map()
    {
        $topics_response = $this->api->get_topics();
        $map = array();

        if (!is_wp_error($topics_response) && isset($topics_response['results'])) {
            foreach ($topics_response['results'] as $t) {
                $map[$t['id']] = $t['name'];
            }
        }
        return $map;
    }

    /**
     * AJAX: Delete all imported hubspot_post entries in batches.
     */
    public function ajax_remove_all_imports()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $batch_size = 20;

        $query = new WP_Query(array(
            'post_type'      => 'hubspot_post',
            'post_status'    => 'any',
            'posts_per_page' => $batch_size,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        ));

        $total   = (int) $query->found_posts;
        $deleted = 0;
        $failed  = 0;

        foreach ($query->posts as $wp_post_id) {
            $result = wp_delete_post((int) $wp_post_id, true);
            if ($result) {
                $deleted++;
            } else {
                $failed++;
            }
        }

        $remaining = $total - $deleted;
        $done      = ($remaining <= 0) || (count($query->posts) === 0);

        wp_send_json_success(array(
            'total'     => $total,
            'deleted'   => $deleted,
            'failed'    => $failed,
            'remaining' => max(0, $remaining),
            'done'      => $done,
        ));
    }

    /**
     * Strip site name suffix from a HubSpot page title.
     * e.g. "My Post | Site Name | Tagline" → "My Post"
     */
    private function clean_hubspot_title($title)
    {
        $pos = strpos($title, ' | ');
        if ($pos !== false) {
            $title = substr($title, 0, $pos);
        }
        return trim($title);
    }

    /**
     * AJAX: Fix titles of all already-imported hubspot_post entries.
     * Strips the " | Site Name" suffix that HubSpot appends to the name field.
     */
    public function ajax_fix_titles()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized access', 'hubspotx')));
        }

        $batch_size = 20;
        $offset     = isset($_POST['offset']) ? max(0, intval(wp_unslash($_POST['offset']))) : 0;

        $query = new WP_Query(array(
            'post_type'      => 'hubspot_post',
            'post_status'    => 'any',
            'posts_per_page' => $batch_size,
            'offset'         => $offset,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        ));

        $total   = (int) $query->found_posts;
        $fixed   = 0;
        $skipped = 0;

        foreach ($query->posts as $wp_post_id) {
            $post  = get_post($wp_post_id);
            $title = $post->post_title;
            $clean = strpos($title, ' | ') !== false
                ? sanitize_text_field($this->clean_hubspot_title($title))
                : $title;

            $needs_title_fix = ($clean !== $title);
            $seo_title       = get_post_meta($wp_post_id, 'rank_math_title', true);
            $needs_seo_fix   = ($seo_title !== $clean);

            // Fix meta description using stored HubSpot value.
            $stored_desc      = get_post_meta($wp_post_id, 'hubspot_meta_description', true);
            $rm_desc          = get_post_meta($wp_post_id, 'rank_math_description', true);
            $needs_desc_fix   = !empty($stored_desc) && ($rm_desc !== $stored_desc);

            if ($needs_title_fix) {
                wp_update_post(array(
                    'ID'         => $wp_post_id,
                    'post_title' => $clean,
                ));
            }

            if ($needs_seo_fix) {
                update_post_meta($wp_post_id, 'rank_math_title', $clean);
                update_post_meta($wp_post_id, '_yoast_wpseo_title', $clean);
            }

            if ($needs_desc_fix) {
                update_post_meta($wp_post_id, 'rank_math_description', $stored_desc);
                update_post_meta($wp_post_id, '_yoast_wpseo_metadesc', $stored_desc);
            }

            if ($needs_seo_fix || $needs_desc_fix) {
                $fixed++;
            } else {
                $skipped++;
            }
        }

        $next_offset = $offset + count($query->posts);
        $done        = ($next_offset >= $total) || (count($query->posts) === 0);

        wp_send_json_success(array(
            'total'       => $total,
            'offset'      => $offset,
            'next_offset' => $next_offset,
            'fixed'       => $fixed,
            'skipped'     => $skipped,
            'done'        => $done,
        ));
    }

    /**
     * Resolve HubSpot term IDs to WordPress term IDs for a given taxonomy
     */
    private function resolve_terms($hubspot_ids, $taxonomy, $topic_map)
    {
        $wp_term_ids = array();
        if (empty($hubspot_ids)) {
            return $wp_term_ids;
        }

        foreach ($hubspot_ids as $tid) {
            if (isset($topic_map[$tid])) {
                $term_name = $topic_map[$tid];
                if (empty($term_name)) {
                    continue;
                }

                // Check if term exists loosely
                $term_info = term_exists($term_name, $taxonomy);
                $term_id_to_use = false;

                if ($term_info) {
                    $pot_id = is_array($term_info) ? $term_info['term_id'] : $term_info;
                    $term_obj = get_term($pot_id, $taxonomy);

                    if ($term_obj && strcasecmp($term_obj->name, $term_name) === 0) {
                        $term_id_to_use = $pot_id;
                    }
                }

                // Create if not found
                if (!$term_id_to_use) {
                    $new_term = wp_insert_term($term_name, $taxonomy);
                    if (!is_wp_error($new_term)) {
                        $term_id_to_use = $new_term['term_id'];
                    } elseif ($new_term->get_error_code() === 'term_exists') {
                        $unique_slug = sanitize_title($term_name) . '-' . time();
                        $retry_term = wp_insert_term($term_name, $taxonomy, array('slug' => $unique_slug));
                        if (!is_wp_error($retry_term)) {
                            $term_id_to_use = $retry_term['term_id'];
                        } else {
                            $existing_data = $new_term->get_error_data();
                            if ($existing_data) {
                                $term_id_to_use = (int) $existing_data;
                            }
                        }
                    }
                }

                if ($term_id_to_use) {
                    $wp_term_ids[] = (int) $term_id_to_use;
                }
            }
        }
        return $wp_term_ids;
    }

    /**
     * AJAX: Get FAQs for a WordPress post
     */
    public function ajax_get_faqs()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $wp_id = isset($_POST['wp_id']) ? intval($_POST['wp_id']) : 0;
        if (!$wp_id) {
            wp_send_json_error(array('message' => 'Invalid post ID'));
        }

        $faqs = get_post_meta($wp_id, '_hubspotx_faqs', true);
        if (!is_array($faqs)) {
            $faqs = array();
        }

        wp_send_json_success(array('faqs' => $faqs));
    }

    /**
     * AJAX: Save FAQs for a WordPress post
     */
    public function ajax_save_faqs()
    {
        check_ajax_referer('hubspotx_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $wp_id = isset($_POST['wp_id']) ? intval($_POST['wp_id']) : 0;
        if (!$wp_id) {
            wp_send_json_error(array('message' => 'Invalid post ID'));
        }

        $raw_faqs = isset($_POST['faqs']) ? wp_unslash($_POST['faqs']) : '[]';
        $faqs_data = json_decode($raw_faqs, true);

        if (!is_array($faqs_data)) {
            $faqs_data = array();
        }

        $sanitized = array();
        foreach ($faqs_data as $item) {
            $q = isset($item['question']) ? sanitize_text_field($item['question']) : '';
            $a = isset($item['answer']) ? sanitize_textarea_field($item['answer']) : '';
            if ($q || $a) {
                $sanitized[] = array('question' => $q, 'answer' => $a);
            }
        }

        update_post_meta($wp_id, '_hubspotx_faqs', $sanitized);

        wp_send_json_success(array('message' => 'FAQs saved', 'count' => count($sanitized)));
    }
}
