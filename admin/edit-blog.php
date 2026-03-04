<?php
/**
 * Edit Blog Page Template
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$admin_interface = HubspotX_Admin_Interface::get_instance();
$post_id = isset($_GET['post_id']) ? sanitize_text_field($_GET['post_id']) : '';

if (empty($post_id)) {
    wp_die(__('Invalid post ID', 'hubspotx'));
}

// Fetch blog post data
$blog = $admin_interface->get_blog_for_edit($post_id);

if (is_wp_error($blog)) {
    ?>
    <div class="wrap">
        <h1>
            <?php _e('Edit Blog Post', 'hubspotx'); ?>
        </h1>
        <div class="notice notice-error">
            <p>
                <?php echo esc_html($blog->get_error_message()); ?>
            </p>
        </div>
        <a href="<?php echo esc_url(admin_url('admin.php?page=hubspotx')); ?>" class="button">
            <?php _e('Back to List', 'hubspotx'); ?>
        </a>
    </div>
    <?php
    return;
}
?>

<div class="wrap hubspotx-edit">
    <h1 class="wp-heading-inline">
        <?php _e('Edit Blog Post', 'hubspotx'); ?>
    </h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=hubspotx')); ?>" class="page-title-action">
        <?php _e('Back to List', 'hubspotx'); ?>
    </a>

    <hr class="wp-header-end">

    <div id="hubspotx-edit-message" class="hubspotx-message"></div>

    <form id="hubspotx-edit-form" class="hubspotx-edit-form">
        <input type="hidden" name="post_id" value="<?php echo esc_attr($post_id); ?>">

        <div class="hubspotx-form-section">
            <div class="hubspotx-form-group">
                <label for="blog_title">
                    <?php _e('Title', 'hubspotx'); ?>
                </label>
                <input type="text" id="blog_title" name="title" class="hubspotx-input-large"
                    value="<?php echo esc_attr($blog['name']); ?>" required />
            </div>

            <div class="hubspotx-form-group">
                <label for="blog_slug">
                    <?php _e('Slug', 'hubspotx'); ?>
                </label>
                <input type="text" id="blog_slug" name="slug" class="hubspotx-input-regular"
                    value="<?php echo esc_attr(isset($blog['slug']) ? $blog['slug'] : ''); ?>" />
                <p class="description">
                    <?php _e('The URL-friendly version of the name. It is usually all lowercase and contains only letters, numbers, and hyphens.', 'hubspotx'); ?>
                </p>
            </div>

            <div class="hubspotx-form-group">
                <label for="blog_content">
                    <?php _e('Content', 'hubspotx'); ?>
                </label>
                <?php
                $content = isset($blog['postBody']) ? $blog['postBody'] : '';
                wp_editor($content, 'blog_content', array(
                    'textarea_name' => 'content',
                    'textarea_rows' => 20,
                    'media_buttons' => true,
                    'teeny' => false,
                    'tinymce' => array(
                        'toolbar1' => 'formatselect,bold,italic,underline,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,wp_adv',
                        'toolbar2' => 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help'
                    ),
                ));
                ?>
            </div>

            <div class="hubspotx-form-group">
                <label for="blog_meta_description">
                    <?php _e('Meta Description', 'hubspotx'); ?>
                </label>
                <textarea id="blog_meta_description" name="meta_description" class="hubspotx-textarea" rows="3"
                    placeholder="<?php _e('Enter a brief description for SEO purposes', 'hubspotx'); ?>"><?php echo esc_textarea(isset($blog['metaDescription']) ? $blog['metaDescription'] : ''); ?></textarea>
                <p class="description">
                    <?php _e('Recommended length: 150-160 characters', 'hubspotx'); ?>
                </p>
            </div>
        </div>

        <div class="hubspotx-form-section hubspotx-sidebar">
            <div class="hubspotx-card">
                <h3><?php _e('Featured Image', 'hubspotx'); ?></h3>
                <div class="hubspotx-featured-image">
                    <input type="hidden" id="hubspotx_featured_image" name="featured_image"
                        value="<?php echo esc_attr(isset($blog['featuredImage']) ? $blog['featuredImage'] : ''); ?>">

                    <div id="hubspotx-image-preview">
                        <?php if (!empty($blog['featuredImage'])): ?>
                            <img src="<?php echo esc_url($blog['featuredImage']); ?>"
                                alt="<?php echo esc_attr(!empty($blog['featuredImageAltText']) ? $blog['featuredImageAltText'] : $blog['name']); ?>"
                                class="hubspotx-featured-img">
                        <?php else: ?>
                            <div class="hubspotx-no-image">
                                <span class="dashicons dashicons-format-image"></span>
                                <p><?php _e('No featured image', 'hubspotx'); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="hubspotx-image-actions" style="margin-top: 10px; display: flex; gap: 10px;">
                        <button type="button" class="button" id="hubspotx-upload-btn">
                            <?php echo !empty($blog['featuredImage']) ? __('Replace Image', 'hubspotx') : __('Set Featured Image', 'hubspotx'); ?>
                        </button>
                        <button type="button" class="button hubspotx-remove-btn" id="hubspotx-remove-img-btn" <?php echo empty($blog['featuredImage']) ? 'style="display:none;"' : ''; ?>>
                            <?php _e('Remove Image', 'hubspotx'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="hubspotx-card">
                <h3>
                    <?php _e('Post Information', 'hubspotx'); ?>
                </h3>
                <div class="hubspotx-info-item">
                    <strong>
                        <?php _e('Status:', 'hubspotx'); ?>
                    </strong>
                    <span
                        class="hubspotx-status-badge hubspotx-status-<?php echo esc_attr(strtolower($blog['state'])); ?>">
                        <?php echo esc_html(ucfirst($blog['state'])); ?>
                    </span>
                </div>
                <div class="hubspotx-info-item">
                    <strong>
                        <?php _e('Author:', 'hubspotx'); ?>
                    </strong>
                    <?php echo esc_html(isset($blog['authorName']) ? $blog['authorName'] : __('Unknown', 'hubspotx')); ?>
                </div>
                <div class="hubspotx-info-item">
                    <strong><?php _e('Categories:', 'hubspotx'); ?></strong>
                    <?php
                    $cat_names = array();
                    $topic_map = $admin_interface->get_topic_map();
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
                </div>
                <div class="hubspotx-info-item">
                    <strong><?php _e('Tags:', 'hubspotx'); ?></strong>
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
                </div>
                <div class="hubspotx-info-item">
                    <strong>
                        <?php _e('Published:', 'hubspotx'); ?>
                    </strong>
                    <?php
                    if (isset($blog['publishDate'])) {
                        $publish_timestamp = is_numeric($blog['publishDate']) ? ((int) $blog['publishDate'] / 1000) : strtotime($blog['publishDate']);
                        echo $publish_timestamp ? esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $publish_timestamp)) : '—';
                    } else {
                        echo '—';
                    }
                    ?>
                </div>
                <?php if (isset($blog['url'])): ?>
                    <div class="hubspotx-info-item">
                        <strong>
                            <?php _e('URL:', 'hubspotx'); ?>
                        </strong>
                        <a href="<?php echo esc_url($blog['url']); ?>" target="_blank" rel="noopener">
                            <?php _e('View on HubSpot', 'hubspotx'); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="hubspotx-form-actions">
            <button type="submit" class="button button-primary button-large" id="hubspotx-save-btn">
                <?php _e('Update Blog Post', 'hubspotx'); ?>
            </button>
            <span class="spinner"></span>
        </div>
    </form>
</div>
