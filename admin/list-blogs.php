<?php
/**
 * List Blogs Page Template
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$admin_interface = HubspotX_Admin_Interface::get_instance();
$api = HubspotX_API::get_instance();

// Check if API key is configured
$api_key = $api->get_api_key();
if (empty($api_key)) {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <div class="notice notice-warning">
            <p>
                <?php _e('Please configure your HubSpot API key first.', 'hubspotx'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=hubspotx-settings')); ?>" class="button button-primary">
                    <?php _e('Go to Settings', 'hubspotx'); ?>
                </a>
            </p>
        </div>
    </div>
    <?php
    return;
}

// Get current page
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$per_page = 20;

// Check if editing a blog
$editing_blog = isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['post_id']);

if ($editing_blog) {
    include HUBSPOTX_PLUGIN_DIR . 'admin/edit-blog.php';
    return;
}

// Fetch blogs from HubSpot
$result = $admin_interface->get_paginated_blogs($current_page, $per_page);
// Fetch topic map
$topic_map = $admin_interface->get_topic_map();

if (is_wp_error($result)) {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <div class="notice notice-error">
            <p><?php echo esc_html($result->get_error_message()); ?></p>
        </div>
    </div>
    <?php
    return;
}

$blogs = isset($result['results']) ? $result['results'] : array();
$total = isset($result['total']) ? $result['total'] : 0;
$total_pages = ceil($total / $per_page);

$hubspot_ids = array();
foreach ($blogs as $blog) {
    if (isset($blog['id'])) {
        $hubspot_ids[] = (string) $blog['id'];
    }
}
$imported_posts_map = $admin_interface->get_imported_posts_map($hubspot_ids);

// Bulk-fetch import dates for all imported posts on this page.
$import_dates_map = array();
foreach ($imported_posts_map as $hs_id => $wp_id) {
    $import_dates_map[$hs_id] = get_post_meta($wp_id, 'hubspot_import_date', true);
}

// Count all imported hubspot_post entries in WordPress.
$hs_counts          = wp_count_posts('hubspot_post');
$total_wp_imported  = 0;
foreach ((array) $hs_counts as $status => $count) {
    if (in_array($status, array('publish', 'draft', 'pending', 'private', 'future'), true)) {
        $total_wp_imported += (int) $count;
    }
}
?>

<div class="wrap hubspotx-list">
    <h1 class="wp-heading-inline"><?php echo esc_html(get_admin_page_title()); ?></h1>

    <span id="hubspotx-imported-count-badge" style="display:inline-flex;align-items:center;gap:6px;margin-left:12px;vertical-align:middle;background:#f0f6fc;border:1px solid #c3d9ed;border-radius:4px;padding:3px 10px;font-size:13px;color:#135e96;">
        <span style="font-weight:600;"><?php echo esc_html($total_wp_imported); ?></span>
        <?php _e('imported in WordPress', 'hubspotx'); ?>
    </span>

    <?php
    $remaining = max(0, $total - $total_wp_imported);
    if ($remaining > 0): ?>
        <span style="display:inline-flex;align-items:center;gap:6px;margin-left:6px;vertical-align:middle;background:#fff3cd;border:1px solid #f0d58c;border-radius:4px;padding:3px 10px;font-size:13px;color:#856404;">
            <span style="font-weight:600;"><?php echo esc_html($remaining); ?></span>
            <?php _e('remaining to import', 'hubspotx'); ?>
        </span>
    <?php endif; ?>

    <hr class="wp-header-end">

    <?php if (empty($blogs)): ?>
        <div class="notice notice-info">
            <p><?php _e('No blog posts found in your HubSpot account.', 'hubspotx'); ?></p>
        </div>
    <?php else: ?>
        <div class="hubspotx-list-actions">
            <button type="button" class="button button-primary" id="hubspotx-import-all-btn">
                <?php _e('Import All Blogs', 'hubspotx'); ?>
            </button>
            <button type="button" class="button button-secondary" id="hubspotx-fix-titles-btn" style="margin-left:8px;">
                <?php _e('Fix All Titles', 'hubspotx'); ?>
            </button>
            <button type="button" class="button" id="hubspotx-remove-all-btn" style="margin-left:8px; color:#b32d2e; border-color:#b32d2e;">
                <?php _e('Remove All Imported Blogs', 'hubspotx'); ?>
            </button>
            <p class="description">
                <?php _e('Imports all HubSpot blogs in batches. Already imported posts are skipped automatically.', 'hubspotx'); ?>
                <?php _e(' Use "Fix All Titles" to strip site-name suffixes from previously imported post titles.', 'hubspotx'); ?>
            </p>
        </div>

        <div id="hubspotx-fix-titles-progress" class="hubspotx-import-progress" style="display:none;">
            <div class="hubspotx-progress-bar">
                <div id="hubspotx-fix-titles-fill" class="hubspotx-progress-fill"></div>
            </div>
            <div id="hubspotx-fix-titles-text" class="hubspotx-progress-text">
                <?php _e('Fixing titles...', 'hubspotx'); ?>
            </div>
        </div>

        <div id="hubspotx-remove-all-progress" class="hubspotx-import-progress" style="display:none;">
            <div class="hubspotx-progress-bar">
                <div id="hubspotx-remove-all-fill" class="hubspotx-progress-fill" style="background:#b32d2e;"></div>
            </div>
            <div id="hubspotx-remove-all-text" class="hubspotx-progress-text">
                <?php _e('Removing...', 'hubspotx'); ?>
            </div>
        </div>

        <div id="hubspotx-import-progress" class="hubspotx-import-progress" style="display:none;">
            <div class="hubspotx-progress-bar">
                <div id="hubspotx-progress-fill" class="hubspotx-progress-fill"></div>
            </div>
            <div id="hubspotx-progress-text" class="hubspotx-progress-text">
                <?php _e('Preparing import...', 'hubspotx'); ?>
            </div>
        </div>

        <div class="tablenav top" style="margin-bottom:8px;">
            <div class="alignleft" style="display:flex;align-items:center;gap:8px;">
                <input type="search" id="hubspotx-search-input"
                    placeholder="<?php esc_attr_e('Search by title, author, category or tag…', 'hubspotx'); ?>"
                    style="width:320px;" />
                <span id="hubspotx-search-count" style="color:#646970;font-size:13px;"></span>
            </div>
        </div>

        <table class="wp-list-table widefat fixed striped hubspotx-table">
            <thead>
                <tr>
                    <th scope="col" style="width:42px;"><?php _e('Sl.No', 'hubspotx'); ?></th>
                    <th scope="col" class="column-title column-primary"><?php _e('Title', 'hubspotx'); ?></th>
                    <th scope="col" class="column-author"><?php _e('Author', 'hubspotx'); ?></th>
                    <th scope="col" class="column-categories"><?php _e('Categories', 'hubspotx'); ?></th>
                    <th scope="col" class="column-tags"><?php _e('Tags', 'hubspotx'); ?></th>
                    <th scope="col" class="column-status"><?php _e('Status', 'hubspotx'); ?></th>
                    <th scope="col" class="column-date"><?php _e('Published Date', 'hubspotx'); ?></th>
                    <th scope="col" class="column-date"><?php _e('Import Date', 'hubspotx'); ?></th>
                    <th scope="col" class="column-faq" style="width:80px;"><?php _e('FAQ', 'hubspotx'); ?></th>
                    <th scope="col" class="column-actions"><?php _e('Actions', 'hubspotx'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $loop_index = 0; $row_start = ($current_page - 1) * $per_page; ?>
                <?php foreach ($blogs as $blog): $loop_index++;
                    // Build searchable text for this row.
                    $search_parts = array(strtolower($blog['name']), strtolower(isset($blog['authorName']) ? $blog['authorName'] : ''));
                    if (!empty($blog['topics']) && is_array($blog['topics'])) {
                        foreach ($blog['topics'] as $val) {
                            $tid = is_array($val) ? (isset($val['id']) ? $val['id'] : null) : $val;
                            if ($tid && isset($topic_map[$tid])) { $search_parts[] = strtolower($topic_map[$tid]); }
                        }
                    }
                    if (!empty($blog['tagIds']) && is_array($blog['tagIds'])) {
                        foreach ($blog['tagIds'] as $tid) {
                            if (isset($topic_map[$tid])) { $search_parts[] = strtolower($topic_map[$tid]); }
                        }
                    }
                ?>
                    <tr data-post-id="<?php echo esc_attr($blog['id']); ?>"
                        data-search="<?php echo esc_attr(implode(' ', $search_parts)); ?>">
                        <td style="color:#646970;font-size:13px;text-align:center;"><?php echo esc_html($row_start + $loop_index); ?></td>
                        <td class="column-title column-primary" data-colname="<?php _e('Title', 'hubspotx'); ?>">
                            <strong>
                                <a
                                    href="<?php echo esc_url(add_query_arg(array('action' => 'edit', 'post_id' => $blog['id']))); ?>">
                                    <?php echo esc_html($blog['name']); ?>
                                </a>
                            </strong>
                            <button type="button" class="toggle-row"><span
                                    class="screen-reader-text"><?php _e('Show more details', 'hubspotx'); ?></span></button>
                        </td>
                        <td class="column-author" data-colname="<?php _e('Author', 'hubspotx'); ?>">
                            <?php echo esc_html(isset($blog['authorName']) ? $blog['authorName'] : __('Unknown', 'hubspotx')); ?>
                        </td>
                        <td class="column-categories" data-colname="<?php _e('Categories', 'hubspotx'); ?>">
                            <?php
                            $cat_names = array();
                            if (!empty($blog['topics']) && is_array($blog['topics'])) {
                                foreach ($blog['topics'] as $val) {
                                    $tid = is_array($val) ? (isset($val['id']) ? $val['id'] : null) : $val;
                                    if ($tid && isset($topic_map[$tid])) {
                                        $cat_names[] = $topic_map[$tid];
                                    }
                                }
                            }
                            echo !empty($cat_names) ? esc_html(implode(', ', $cat_names)) : '—';
                            ?>
                        </td>
                        <td class="column-tags" data-colname="<?php _e('Tags', 'hubspotx'); ?>">
                            <?php
                            $tag_names = array();
                            if (!empty($blog['tagIds']) && is_array($blog['tagIds'])) {
                                foreach ($blog['tagIds'] as $tid) {
                                    if (isset($topic_map[$tid])) {
                                        $tag_names[] = $topic_map[$tid];
                                    }
                                }
                            }
                            echo !empty($tag_names) ? esc_html(implode(', ', $tag_names)) : '—';
                            ?>
                        </td>
                        <td class="column-status" data-colname="<?php _e('Status', 'hubspotx'); ?>">
                            <span
                                class="hubspotx-status-badge hubspotx-status-<?php echo esc_attr(strtolower($blog['state'])); ?>">
                                <?php echo esc_html(ucfirst($blog['state'])); ?>
                            </span>
                        </td>
                        <td class="column-date" data-colname="<?php _e('Published Date', 'hubspotx'); ?>">
                            <?php
                            if (!empty($blog['publishDate'])) {
                                $publish_timestamp = is_numeric($blog['publishDate']) ? ((int) $blog['publishDate'] / 1000) : strtotime($blog['publishDate']);
                                echo $publish_timestamp ? esc_html(date_i18n(get_option('date_format'), $publish_timestamp)) : '—';
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                        <td class="column-date" data-colname="<?php _e('Import Date', 'hubspotx'); ?>">
                            <?php
                            $import_date_val = isset($import_dates_map[(string) $blog['id']]) ? $import_dates_map[(string) $blog['id']] : '';
                            if (!empty($import_date_val)) {
                                echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($import_date_val)));
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                        <td class="column-faq" data-colname="<?php _e('FAQ', 'hubspotx'); ?>">
                            <?php
                            $faq_wp_id = isset($imported_posts_map[(string) $blog['id']]) ? (int) $imported_posts_map[(string) $blog['id']] : 0;
                            $faqs = $faq_wp_id ? get_post_meta($faq_wp_id, '_hubspotx_faqs', true) : '';
                            $faq_count = is_array($faqs) ? count($faqs) : 0;
                            ?>
                            <?php if ($faq_wp_id): ?>
                                <button type="button" class="button button-small hubspotx-faq-btn"
                                    data-wp-id="<?php echo esc_attr($faq_wp_id); ?>"
                                    data-post-title="<?php echo esc_attr($blog['name']); ?>">
                                    <?php if ($faq_count > 0): ?>
                                        <?php printf(__('FAQ (%d)', 'hubspotx'), $faq_count); ?>
                                    <?php else: ?>
                                        <?php _e('Add FAQ', 'hubspotx'); ?>
                                    <?php endif; ?>
                                </button>
                            <?php else: ?>
                                <span style="color:#999;font-size:12px;"><?php _e('Import first', 'hubspotx'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="column-actions" data-colname="<?php _e('Actions', 'hubspotx'); ?>">
                            <?php
                            $wp_post_id = isset($imported_posts_map[(string) $blog['id']]) ? (int) $imported_posts_map[(string) $blog['id']] : 0;
                            $is_imported = $wp_post_id > 0;
                            ?>
                            <div class="hubspotx-import-actions" style="display:inline-block;">
                                <?php if ($is_imported): ?>
                                    <span class="button button-disabled"><?php _e('Imported', 'hubspotx'); ?></span>
                                    <?php if ($wp_post_id): ?>
                                        <a href="<?php echo esc_url(get_permalink($wp_post_id)); ?>" class="button button-small"
                                            target="_blank" rel="noopener"><?php _e('View', 'hubspotx'); ?></a>
                                    <?php endif; ?>
                                    <button type="button" class="button button-small hubspotx-remove-import-btn"
                                        data-post-id="<?php echo esc_attr($blog['id']); ?>">
                                        <?php _e('Delete from WordPress', 'hubspotx'); ?>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="button button-secondary hubspotx-import-btn"
                                        data-post-id="<?php echo esc_attr($blog['id']); ?>">
                                        <?php _e('Import to WordPress', 'hubspotx'); ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <?php // End import actions ?>

                            <a href="<?php echo esc_url(add_query_arg(array('action' => 'edit', 'post_id' => $blog['id']))); ?>"
                                class="button button-small">
                                <?php _e('Edit', 'hubspotx'); ?>
                            </a>
                            <button type="button" class="button button-small hubspotx-delete-btn"
                                data-post-id="<?php echo esc_attr($blog['id']); ?>">
                                <?php _e('Delete', 'hubspotx'); ?>
                            </button>
                            <?php if (!empty($blog['url'])): ?>
                                <a href="<?php echo esc_url($blog['url']); ?>" class="button button-small hubspotx-hubspot-link"
                                    target="_blank" rel="noopener" title="<?php esc_attr_e('View on HubSpot', 'hubspotx'); ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 512 512" style="vertical-align:middle;fill:#ff7a59;"><path d="M267.4 211.6c-25.1 23.7-40.8 57.3-40.8 94.6 0 29.3 9.7 56.3 26 78L203.1 434c-4.4-1.6-9.1-2.5-14-2.5-23.5 0-42.6 19.1-42.6 42.6 0 23.5 19.1 42.6 42.6 42.6 23.5 0 42.6-19.1 42.6-42.6 0-4.2-.6-8.2-1.7-12l49.8-49.8c21.4 16.1 47.9 25.6 76.5 25.6 70.9 0 128.4-57.5 128.4-128.4 0-70.9-57.5-128.4-128.4-128.4-26.2 0-50.6 7.9-70.9 21.4zM357 182.3V120l36.5-21.1c7.4-4.3 10-13.8 5.7-21.2l-26.4-45.7c-4.3-7.4-13.8-10-21.2-5.7L315.2 47.4c-8.7-3.2-18-5.5-27.5-6.6V0h-52.8v40.8c-9.5 1.1-18.8 3.4-27.5 6.6L170.9 26.3c-7.4-4.3-16.9-1.7-21.2 5.7L123.3 77.7c-4.3 7.4-1.7 16.9 5.7 21.2L165.5 120v62.3c-46 24-77.2 72.3-77.2 128 0 10.8 1.2 21.3 3.5 31.4L48.4 385.1C38 381 26.5 378.5 14.4 378.5c0 0 0 0 0 0C6.4 378.5 0 384.9 0 392.9v52.8c0 8 6.4 14.4 14.4 14.4h0c12.1 0 23.6-2.5 34-6.6l43.4-43.4c25.6 25.6 59.8 42 97.6 45.5v-53c-25-3.5-47.4-15.3-64.1-32.7l50.8-50.8c19.1 15.3 43.3 24.4 69.6 24.4 62.2 0 112.7-50.5 112.7-112.7 0-62.2-50.5-112.7-112.7-112.7-14.4 0-28.2 2.7-40.8 7.6zm-1.3 198.9c-36.5 0-66.1-29.6-66.1-66.1 0-36.5 29.6-66.1 66.1-66.1 36.5 0 66.1 29.6 66.1 66.1 0 36.5-29.6 66.1-66.1 66.1z"/></svg>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <?php
                    echo paginate_links(array(
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => __('&laquo; Previous', 'hubspotx'),
                        'next_text' => __('Next &raquo;', 'hubspotx'),
                        'total' => $total_pages,
                        'current' => $current_page,
                    ));
                    ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- FAQ Modal -->
<div id="hubspotx-faq-modal" class="hubspotx-modal" style="display:none;">
    <div class="hubspotx-modal-overlay"></div>
    <div class="hubspotx-modal-content">
        <div class="hubspotx-modal-header">
            <h2><?php _e('Manage FAQs', 'hubspotx'); ?> — <span id="hubspotx-faq-post-title"></span></h2>
            <button type="button" class="hubspotx-modal-close">&times;</button>
        </div>
        <div class="hubspotx-modal-body">
            <div id="hubspotx-faq-list"></div>
            <button type="button" class="button button-primary" id="hubspotx-faq-add-btn">
                <span class="dashicons dashicons-plus-alt2" style="vertical-align:middle;margin-right:4px;"></span>
                <?php _e('Add FAQ', 'hubspotx'); ?>
            </button>
        </div>
        <div class="hubspotx-modal-footer">
            <span id="hubspotx-faq-status" style="margin-right:12px;font-size:13px;"></span>
            <button type="button" class="button button-primary" id="hubspotx-faq-save-btn"><?php _e('Save FAQs', 'hubspotx'); ?></button>
            <button type="button" class="button hubspotx-modal-close"><?php _e('Cancel', 'hubspotx'); ?></button>
        </div>
        <input type="hidden" id="hubspotx-faq-wp-id" value="" />
    </div>
</div>
