<?php
/**
 * HubSpotX Shortcodes
 */

if (!defined('ABSPATH')) {
    exit;
}

class HubspotX_Shortcodes
{
    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        add_shortcode('hubspot_blogs', array($this, 'render_blog_grid'));
        add_shortcode('hubspotx_blogs', array($this, 'render_blog_grid'));
        add_shortcode('latest-blogs', array($this, 'render_latest_blogs'));
        add_shortcode('hubspot-subscribe', array($this, 'render_hubspot_subscribe_form'));
    }

    /**
     * Render blog grid shortcode
     */
    public function render_blog_grid($atts)
    {
        $atts = shortcode_atts(
            array(
                'count' => 5,
                'columns' => 3,
                'rows' => 3,
                'pagination' => 'true',
                'page_arg' => 'hubspotx_page',
                'status' => 'publish',
                'post_type' => 'hubspot_post',
                'empty_text' => '',
            ),
            $atts,
            'hubspot_blogs'
        );

        $count = (int) $atts['count'];
        if (0 === $count) {
            $count = 5;
        }
        if ($count < -1) {
            $count = -1;
        }

        $columns = (int) $atts['columns'];
        if ($columns < 1 || $columns > 4) {
            $columns = 3;
        }

        $rows = (int) $atts['rows'];
        if ($rows < 1) {
            $rows = 3;
        }

        $pagination_enabled = in_array(
            strtolower(trim((string) $atts['pagination'])),
            array('1', 'true', 'yes', 'on'),
            true
        );

        $page_arg = sanitize_key((string) $atts['page_arg']);
        if ('' === $page_arg) {
            $page_arg = 'hubspotx_page';
        }

        $current_page = 1;
        if ($pagination_enabled && isset($_GET[$page_arg])) {
            $current_page = max(1, absint(wp_unslash($_GET[$page_arg])));
        }

        $posts_per_page = $count;
        if ($pagination_enabled) {
            $posts_per_page = $columns * $rows;
            if ($count > 0) {
                $posts_per_page = min($posts_per_page, $count);
            }
            $posts_per_page = max(1, $posts_per_page);
        }

        $post_types = array_map('sanitize_key', array_filter(array_map('trim', explode(',', (string) $atts['post_type']))));
        if (empty($post_types)) {
            $post_types = array('hubspot_post');
        }

        $status = array_map('sanitize_key', array_filter(array_map('trim', explode(',', (string) $atts['status']))));
        if (empty($status)) {
            $status = array('publish');
        }
        $query_status = in_array('any', $status, true) ? 'any' : $status;

        $args = array(
            'post_type' => $post_types,
            'posts_per_page' => $posts_per_page,
            'post_status' => $query_status,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => !$pagination_enabled,
            'meta_query' => array(
                array(
                    'key' => 'hubspot_id',
                    'compare' => 'EXISTS',
                ),
            ),
        );
        if ($pagination_enabled) {
            $args['paged'] = $current_page;
        }

        $query = new WP_Query($args);

        // Backward-compatibility fallback: support sites where HubSpot posts were stored as regular posts.
        if (!$query->have_posts() && in_array('hubspot_post', $post_types, true) && count($post_types) === 1) {
            $legacy_args = $args;
            $legacy_args['post_type'] = 'post';
            $legacy_args['meta_query'] = array(
                array(
                    'key' => 'hubspot_id',
                    'compare' => 'EXISTS',
                ),
            );
            $query = new WP_Query($legacy_args);
        }

        if (!$query->have_posts()) {
            $empty_text = sanitize_text_field($atts['empty_text']);
            if ('' === $empty_text) {
                return '';
            }
            return '<p class="hubspotx-empty">' . esc_html($empty_text) . '</p>';
        }

        ob_start();
        ?>
        <div class="hubspotx-blog-grid hubspotx-columns-<?php echo esc_attr($columns); ?>">
            <?php while ($query->have_posts()):
                $query->the_post(); ?>
                <article id="post-<?php the_ID(); ?>" <?php post_class('hubspotx-blog-item'); ?>>
                    <div class="hubspotx-blog-content">
                        <?php
                        $thumbnail_html = '';
                        if (has_post_thumbnail()) {
                            $thumbnail_html = get_the_post_thumbnail(get_the_ID(), 'medium');
                        } else {
                            $fallback_thumbnail = $this->get_fallback_thumbnail_url(get_the_ID());
                            if (!empty($fallback_thumbnail)) {
                                $thumbnail_html = '<img src="' . esc_url($fallback_thumbnail) . '" alt="' . esc_attr(get_the_title()) . '" loading="lazy">';
                            }
                        }
                        ?>
                        <?php if (!empty($thumbnail_html)): ?>
                            <div class="hubspotx-blog-thumbnail">
                                <a href="<?php the_permalink(); ?>">
                                    <?php echo $thumbnail_html; ?>
                                </a>
                            </div>
                        <?php endif; ?>

                        <div class="hubspotx-blog-meta-top">
                            <?php
                            $categories = get_the_category();
                            if (!empty($categories)) {
                                echo '<span class="hubspotx-blog-category">' . esc_html($categories[0]->name) . '</span>';
                            }
                            ?>
                        </div>

                        <h3 class="hubspotx-blog-title">
                            <a href="<?php the_permalink(); ?>">
                                <?php the_title(); ?>
                            </a>
                        </h3>

                        <div class="hubspotx-blog-meta-bottom">
                            <span class="hubspotx-blog-date">
                                <?php echo get_the_date(); ?>
                            </span>
                            <span class="hubspotx-blog-sep"> - </span>
                            <span class="hubspotx-blog-comments">
                                <?php printf(_n('%s Comment', '%s Comments', get_comments_number(), 'hubspotx'), number_format_i18n(get_comments_number())); ?>
                            </span>
                        </div>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>
        <?php
        wp_reset_postdata();

        if ($pagination_enabled && $query->max_num_pages > 1) {
            $pagination_links = paginate_links(
                array(
                    'base' => esc_url_raw(add_query_arg($page_arg, '%#%', remove_query_arg($page_arg))),
                    'format' => '',
                    'current' => $current_page,
                    'total' => max(1, (int) $query->max_num_pages),
                    'type' => 'array',
                    'prev_text' => __('Previous', 'hubspotx'),
                    'next_text' => __('Next', 'hubspotx'),
                )
            );

            if (!empty($pagination_links)) {
                ?>
                <nav class="hubspotx-pagination" aria-label="<?php esc_attr_e('HubSpot Blogs Pagination', 'hubspotx'); ?>">
                    <?php foreach ($pagination_links as $pagination_link): ?>
                        <span class="hubspotx-page-item"><?php echo wp_kses_post($pagination_link); ?></span>
                    <?php endforeach; ?>
                </nav>
                <?php
            }
        }
        ?>
        <?php
        return ob_get_clean();
    }

    /**
     * Render latest 6 blogs in a 3x2 grid.
     */
    public function render_latest_blogs($atts = array())
    {
        $atts = shortcode_atts(
            array(
                'count' => 6,
                'columns' => 3,
                'rows' => 2,
                'pagination' => 'false',
                'status' => 'publish',
                'post_type' => 'hubspot_post',
                'empty_text' => '',
            ),
            (array) $atts,
            'latest-blogs'
        );

        return $this->render_blog_grid($atts);
    }

    /**
     * Render HubSpot subscribe form shortcode.
     */
    public function render_hubspot_subscribe_form($atts)
    {
        static $instance_count = 0;
        $instance_count++;
        $target_id = 'hubspotx-subscribe-form-' . $instance_count;

        $html  = '<div id="' . esc_attr($target_id) . '" style="max-width:600px;margin:30px auto 20px;"></div>';
        $html .= '<script>';
        $html .= '(function(){';
        $html .= 'function hbsxInit(){hbspt.forms.create({portalId:"243576227",formId:"1c7f167b-3f1c-4ba9-bd91-37e435b58fa8",region:"na2",target:"#' . esc_js($target_id) . '"});}';
        $html .= 'if(typeof hbspt!=="undefined"){hbsxInit();}else{';
        $html .= 'var s=document.createElement("script");';
        $html .= 's.src="//js-na2.hsforms.net/forms/embed/v2.js";';
        $html .= 's.charset="utf-8";';
        $html .= 's.onload=hbsxInit;';
        $html .= 'document.head.appendChild(s);}';
        $html .= '})();';
        $html .= '</script>';

        return $html;
    }

    /**
     * Resolve a thumbnail URL when featured image is not set in WordPress.
     */
    private function get_fallback_thumbnail_url($post_id)
    {
        $hubspot_image = get_post_meta($post_id, 'hubspot_featured_image', true);
        if (!empty($hubspot_image)) {
            return $hubspot_image;
        }

        $content = get_post_field('post_content', $post_id);
        if (is_string($content) && preg_match('/<img[^>]+src=[\'"]([^\'"]+)[\'"]/i', $content, $matches)) {
            return $matches[1];
        }

        return '';
    }
}
