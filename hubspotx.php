<?php
/**
 * Plugin Name: HubspotX
 * Plugin URI: https://example.com/hubspotx
 * Description: Manage HubSpot blogs directly from WordPress. List, edit, and delete HubSpot blog posts with ease.
 * Version: 1.0.0
 * Author: Tiju Anthony
 * Author URI: https://example.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hubspotx
 */

// Exit if accessed directly
if (!defined("ABSPATH")) {
    exit();
}

// Define plugin constants
define("HUBSPOTX_VERSION", "1.0.0");
define("HUBSPOTX_PLUGIN_DIR", plugin_dir_path(__FILE__));
define("HUBSPOTX_PLUGIN_URL", plugin_dir_url(__FILE__));

// Include required files
require_once HUBSPOTX_PLUGIN_DIR . "includes/class-hubspot-api.php";
require_once HUBSPOTX_PLUGIN_DIR . "includes/class-admin-interface.php";
require_once HUBSPOTX_PLUGIN_DIR . "includes/class-shortcodes.php";

/**
 * Main HubspotX Plugin Class
 */
class HubspotX
{
    private static $instance = null;
    const AUTO_IMPORT_EVENT = "hubspotx_auto_import_event";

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
        $this->init_hooks();
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks()
    {
        // Register Custom Post Type - priority 0 for early execution
        add_action("init", [$this, "register_post_type"], 0);
        add_action("init", [$this, "sync_auto_import_schedule"], 5);
        add_action(self::AUTO_IMPORT_EVENT, [$this, "run_auto_import_cron"]);

        // Admin hooks
        add_action("admin_menu", [$this, "add_admin_menu"]);
        add_action("admin_enqueue_scripts", [$this, "enqueue_admin_assets"]);

        // Public hooks
        add_action("wp_enqueue_scripts", [$this, "enqueue_public_assets"]);

        // Add WhatsApp CTA to single blog posts
        add_filter("the_content", [$this, "add_whatsapp_cta"]);

        // Initialize shortcodes
        HubspotX_Shortcodes::get_instance();

        // Initialize admin interface
        if (is_admin()) {
            HubspotX_Admin_Interface::get_instance();
        }
    }

    /**
     * Plugin activation
     */
    public function activate()
    {
        // Set default options
        if (null === get_option("hubspotx_api_key", null)) {
            add_option("hubspotx_api_key", "");
        }
        if (null === get_option("hubspotx_auto_import_enabled", null)) {
            add_option("hubspotx_auto_import_enabled", 0);
        }
        if (null === get_option("hubspotx_auto_import_interval", null)) {
            add_option("hubspotx_auto_import_interval", "hourly");
        }
        if (null === get_option("hubspotx_auto_import_limit", null)) {
            add_option("hubspotx_auto_import_limit", 5);
        }

        // Ensure CPT is registered before flushing rewrite rules.
        $this->register_post_type();
        $this->sync_auto_import_schedule();

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation
     */
    public function deactivate()
    {
        wp_clear_scheduled_hook(self::AUTO_IMPORT_EVENT);
        flush_rewrite_rules();
    }

    /**
     * Sync cron schedule for auto import based on saved settings.
     */
    public function sync_auto_import_schedule()
    {
        $enabled = (bool) get_option("hubspotx_auto_import_enabled", false);
        $next_scheduled = wp_next_scheduled(self::AUTO_IMPORT_EVENT);

        if (!$enabled) {
            if ($next_scheduled) {
                wp_clear_scheduled_hook(self::AUTO_IMPORT_EVENT);
            }
            return;
        }

        $interval = $this->get_auto_import_interval();
        $current_schedule = wp_get_schedule(self::AUTO_IMPORT_EVENT);

        if (!$next_scheduled || $current_schedule !== $interval) {
            wp_clear_scheduled_hook(self::AUTO_IMPORT_EVENT);
            wp_schedule_event(
                time() + MINUTE_IN_SECONDS,
                $interval,
                self::AUTO_IMPORT_EVENT,
            );
        }
    }

    /**
     * Run scheduled import from HubSpot to WordPress.
     */
    public function run_auto_import_cron()
    {
        if (!(bool) get_option("hubspotx_auto_import_enabled", false)) {
            return;
        }

        $lock_key = "hubspotx_auto_import_lock";
        if (get_transient($lock_key)) {
            return;
        }
        set_transient($lock_key, 1, 10 * MINUTE_IN_SECONDS);

        $api = HubspotX_API::get_instance();
        $api_key = $api->get_api_key();
        if (empty($api_key)) {
            delete_transient($lock_key);
            return;
        }

        $admin_interface = HubspotX_Admin_Interface::get_instance();
        $max_imports = $this->get_auto_import_limit();
        $per_page = 20;
        $offset = 0;
        $scanned_count = 0;
        $imported_count = 0;
        $max_scanned = 200;

        while (
            $imported_count < $max_imports &&
            $scanned_count < $max_scanned
        ) {
            $response = $api->get_blog_posts($per_page, $offset);

            if (
                is_wp_error($response) ||
                empty($response["results"]) ||
                !is_array($response["results"])
            ) {
                break;
            }

            foreach ($response["results"] as $blog) {
                if (empty($blog["id"])) {
                    continue;
                }

                $hubspot_id = (string) $blog["id"];
                $scanned_count++;

                if ($admin_interface->is_blog_imported($hubspot_id)) {
                    if ($scanned_count >= $max_scanned) {
                        break;
                    }
                    continue;
                }

                $import_result = $admin_interface->import_blog_to_wordpress(
                    $hubspot_id,
                );

                if (is_wp_error($import_result)) {
                    if (defined("WP_DEBUG") && WP_DEBUG) {
                        error_log(
                            sprintf(
                                "[HubspotX] Auto import skipped HubSpot post %s: %s",
                                $hubspot_id,
                                $import_result->get_error_message(),
                            ),
                        );
                    }

                    if ($scanned_count >= $max_scanned) {
                        break;
                    }
                    continue;
                }

                $imported_count++;

                if (
                    $imported_count >= $max_imports ||
                    $scanned_count >= $max_scanned
                ) {
                    break;
                }
            }

            if (
                count($response["results"]) < $per_page ||
                $scanned_count >= $max_scanned
            ) {
                break;
            }

            $offset += $per_page;
        }

        delete_transient($lock_key);
    }

    /**
     * Get auto import cron interval from saved settings.
     */
    private function get_auto_import_interval()
    {
        $interval = get_option("hubspotx_auto_import_interval", "hourly");
        $allowed_intervals = ["hourly", "twicedaily", "daily"];

        if (!in_array($interval, $allowed_intervals, true)) {
            return "hourly";
        }

        return $interval;
    }

    /**
     * Get number of posts to import in a single cron run.
     */
    private function get_auto_import_limit()
    {
        $limit = (int) get_option("hubspotx_auto_import_limit", 5);
        return max(1, min(20, $limit));
    }

    /**
     * Add admin menu items
     */
    public function add_admin_menu()
    {
        // Main menu
        add_menu_page(
            __("HubspotX", "hubspotx"),
            __("HubspotX", "hubspotx"),
            "manage_options",
            "hubspotx",
            [$this, "render_list_page"],
            "dashicons-admin-post",
            30,
        );

        // List blogs submenu
        add_submenu_page(
            "hubspotx",
            __("All Blogs", "hubspotx"),
            __("All Blogs", "hubspotx"),
            "manage_options",
            "hubspotx",
            [$this, "render_list_page"],
        );

        // Settings submenu
        add_submenu_page(
            "hubspotx",
            __("Settings", "hubspotx"),
            __("Settings", "hubspotx"),
            "manage_options",
            "hubspotx-settings",
            [$this, "render_settings_page"],
        );
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook)
    {
        // Only load on our plugin pages
        if (strpos($hook, "hubspotx") === false) {
            return;
        }

        $admin_css_path = HUBSPOTX_PLUGIN_DIR . "assets/css/admin-styles.css";
        $admin_js_path = HUBSPOTX_PLUGIN_DIR . "assets/js/admin-scripts.js";
        $admin_css_ver = file_exists($admin_css_path)
            ? (string) filemtime($admin_css_path)
            : HUBSPOTX_VERSION;
        $admin_js_ver = file_exists($admin_js_path)
            ? (string) filemtime($admin_js_path)
            : HUBSPOTX_VERSION;

        // Enqueue media loader
        wp_enqueue_media();

        // Enqueue styles
        wp_enqueue_style(
            "hubspotx-admin-styles",
            HUBSPOTX_PLUGIN_URL . "assets/css/admin-styles.css",
            [],
            $admin_css_ver,
        );

        // Enqueue scripts
        wp_enqueue_script(
            "hubspotx-admin-scripts",
            HUBSPOTX_PLUGIN_URL . "assets/js/admin-scripts.js",
            ["jquery"],
            $admin_js_ver,
            true,
        );

        // Localize script for AJAX
        wp_localize_script("hubspotx-admin-scripts", "hubspotxAjax", [
            "ajaxurl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("hubspotx_nonce"),
            "confirmDelete" => __(
                "Are you sure you want to delete this blog post? This action cannot be undone.",
                "hubspotx",
            ),
        ]);
    }

    /**
     * Enqueue public assets
     */
    public function enqueue_public_assets()
    {
        wp_enqueue_style(
            "hubspotx-public-styles",
            HUBSPOTX_PLUGIN_URL . "assets/css/public-styles.css",
            [],
            HUBSPOTX_VERSION,
        );
    }

    /**
     * Register Custom Post Type for HubSpot Blogs
     */
    public function register_post_type()
    {
        $labels = [
            "name" => _x("HubSpot Blogs", "Post Type General Name", "hubspotx"),
            "singular_name" => _x(
                "HubSpot Blog",
                "Post Type Singular Name",
                "hubspotx",
            ),
            "menu_name" => __("HubSpot Blogs", "hubspotx"),
            "name_admin_bar" => __("HubSpot Blog", "hubspotx"),
            "archives" => __("Blog Archives", "hubspotx"),
            "attributes" => __("Blog Attributes", "hubspotx"),
            "parent_item_colon" => __("Parent Blog:", "hubspotx"),
            "all_items" => __("All HubSpot Blogs", "hubspotx"),
            "add_new_item" => __("Add New HubSpot Blog", "hubspotx"),
            "add_new" => __("Add New", "hubspotx"),
            "new_item" => __("New HubSpot Blog", "hubspotx"),
            "edit_item" => __("Edit HubSpot Blog", "hubspotx"),
            "update_item" => __("Update HubSpot Blog", "hubspotx"),
            "view_item" => __("View HubSpot Blog", "hubspotx"),
            "view_items" => __("View HubSpot Blogs", "hubspotx"),
            "search_items" => __("Search HubSpot Blog", "hubspotx"),
            "not_found" => __("Not found", "hubspotx"),
            "not_found_in_trash" => __("Not found in Trash", "hubspotx"),
            "featured_image" => __("Featured Image", "hubspotx"),
            "set_featured_image" => __("Set featured image", "hubspotx"),
            "remove_featured_image" => __("Remove featured image", "hubspotx"),
            "use_featured_image" => __("Use as featured image", "hubspotx"),
            "insert_into_item" => __("Insert into HubSpot Blog", "hubspotx"),
            "uploaded_to_this_item" => __(
                "Uploaded to this HubSpot Blog",
                "hubspotx",
            ),
            "items_list" => __("HubSpot Blogs list", "hubspotx"),
            "items_list_navigation" => __(
                "HubSpot Blogs list navigation",
                "hubspotx",
            ),
            "filter_items_list" => __("Filter HubSpot Blogs list", "hubspotx"),
        ];
        $args = [
            "label" => __("HubSpot Blog", "hubspotx"),
            "description" => __("HubSpot Blog Posts", "hubspotx"),
            "labels" => $labels,
            "supports" => [
                "title",
                "editor",
                "thumbnail",
                "excerpt",
                "author",
                "revisions",
                "custom-fields",
            ],
            "taxonomies" => ["category"], // Use standard categories
            "hierarchical" => false,
            "public" => true,
            "show_ui" => true,
            "show_in_menu" => true, // Show in menu for debugging
            "menu_position" => 31,
            "show_in_admin_bar" => true,
            "show_in_nav_menus" => true,
            "can_export" => true,
            "has_archive" => true,
            "exclude_from_search" => false,
            "publicly_queryable" => true,
            "rewrite" => [
                "slug" => "blog",
                "with_front" => false,
                "feeds" => true,
                "pages" => true,
            ],
            "query_var" => true,
            "capability_type" => "post",
            "show_in_rest" => true, // Enable Block Editor
        ];
        register_post_type("hubspot_post", $args);
    }

    /**
     * Append FAQs and WhatsApp CTA to single blog post content
     */
    public function add_whatsapp_cta($content)
    {
        if (!is_singular("hubspot_post") || !is_main_query()) {
            return $content;
        }

        // Render FAQs if any
        $post_id = get_the_ID();
        $faqs = get_post_meta($post_id, '_hubspotx_faqs', true);
        $faq_html = '';

        if (is_array($faqs) && !empty($faqs)) {
            $faq_html .= '<div class="hubspotx-faq-section" style="margin:40px 0 10px;">';
            $faq_html .= '<h2 style="font-size:24px;margin-bottom:20px;">Frequently Asked Questions</h2>';

            foreach ($faqs as $faq) {
                $q = esc_html($faq['question']);
                $a = nl2br(esc_html($faq['answer']));
                $faq_html .= '<details style="margin-bottom:12px;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;">';
                $faq_html .= '<summary style="padding:14px 18px;font-weight:600;font-size:16px;cursor:pointer;background:#f9f9f9;list-style:none;display:flex;align-items:center;justify-content:space-between;">';
                $faq_html .= $q . '<span style="font-size:20px;transition:transform .2s;">+</span></summary>';
                $faq_html .= '<div style="padding:14px 18px;font-size:15px;line-height:1.6;color:#444;">' . $a . '</div>';
                $faq_html .= '</details>';
            }

            // FAQ Schema (JSON-LD)
            $schema = array(
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array()
            );
            foreach ($faqs as $faq) {
                $schema['mainEntity'][] = array(
                    '@type' => 'Question',
                    'name' => $faq['question'],
                    'acceptedAnswer' => array(
                        '@type' => 'Answer',
                        'text' => $faq['answer']
                    )
                );
            }
            $faq_html .= '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE) . '</script>';
            $faq_html .= '</div>';
        }

        $cta =
            "<style>@keyframes hubspotx-glow{0%,100%{box-shadow:0 0 8px rgba(37,211,102,.4)}50%{box-shadow:0 0 20px rgba(37,211,102,.7)}}details[open] summary span:last-child{transform:rotate(45deg)}</style>";
        $cta .= '<div style="text-align:center;margin:40px 0 20px;">';
        $cta .=
            '<a href="https://wa.me/+919539259910" target="_blank" rel="noopener noreferrer" ';
        $cta .=
            'style="display:inline-block;background-color:#25D366;color:#fff;padding:14px 32px;';
        $cta .=
            "border-radius:50px;font-size:16px;font-weight:600;text-decoration:none;";
        $cta .= 'animation:hubspotx-glow 2s ease-in-out infinite;">';
        $cta .=
            '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="#fff" style="vertical-align:middle;margin-right:8px;">';
        $cta .=
            '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>';
        $cta .=
            '<path d="M12 0C5.373 0 0 5.373 0 12c0 2.116.549 4.104 1.513 5.834L0 24l6.335-1.652A11.943 11.943 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.82a9.796 9.796 0 01-5.29-1.546l-.38-.225-3.934 1.026 1.05-3.822-.248-.394A9.794 9.794 0 012.18 12c0-5.422 4.398-9.82 9.82-9.82 5.422 0 9.82 4.398 9.82 9.82 0 5.422-4.398 9.82-9.82 9.82z"/></svg>';
        $cta .= "Click Here to Chat on WhatsApp</a></div>";

        $form = '<div id="hubspotx-hs-form" style="max-width:600px;margin:30px auto 20px;"></div>';
        $form .= '<script>';
        $form .= '(function(){';
        $form .= 'var s=document.createElement("script");';
        $form .= 's.src="//js-na2.hsforms.net/forms/embed/v2.js";';
        $form .= 's.charset="utf-8";';
        $form .= 's.onload=function(){';
        $form .= 'hbspt.forms.create({portalId:"243576227",formId:"2e6b46c6-f296-4616-8d2b-9b60c78ea29d",region:"na2",target:"#hubspotx-hs-form"});';
        $form .= '};';
        $form .= 'document.head.appendChild(s);';
        $form .= '})();';
        $form .= '</script>';

        return $content . $faq_html . $cta . $form;
    }

    /**
     * Render list page
     */
    public function render_list_page()
    {
        include HUBSPOTX_PLUGIN_DIR . "admin/list-blogs.php";
    }

    /**
     * Render settings page
     */
    public function render_settings_page()
    {
        include HUBSPOTX_PLUGIN_DIR . "admin/settings-page.php";
    }
}

/**
 * Plugin activation callback.
 */
function hubspotx_activate()
{
    HubspotX::get_instance()->activate();
}

/**
 * Plugin deactivation callback.
 */
function hubspotx_deactivate()
{
    HubspotX::get_instance()->deactivate();
}

register_activation_hook(__FILE__, "hubspotx_activate");
register_deactivation_hook(__FILE__, "hubspotx_deactivate");

// Initialize the plugin
function hubspotx_init()
{
    return HubspotX::get_instance();
}

// Start the plugin
add_action("plugins_loaded", "hubspotx_init");
