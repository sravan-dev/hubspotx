<?php
/**
 * Settings Page Template
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$api = HubspotX_API::get_instance();
$current_api_key = $api->get_api_key();
$auto_import_enabled = (bool) get_option('hubspotx_auto_import_enabled', false);
$auto_import_interval = get_option('hubspotx_auto_import_interval', 'hourly');
$auto_import_limit = (int) get_option('hubspotx_auto_import_limit', 5);
$next_auto_import = wp_next_scheduled('hubspotx_auto_import_event');
$settings_saved = get_transient('hubspotx_settings_saved');

$allowed_intervals = array('hourly', 'twicedaily', 'daily');
if (!in_array($auto_import_interval, $allowed_intervals, true)) {
    $auto_import_interval = 'hourly';
}
$auto_import_limit = max(1, min(20, $auto_import_limit));

if ($settings_saved) {
    delete_transient('hubspotx_settings_saved');
}
?>

<div class="wrap hubspotx-settings">
    <h1>
        <?php echo esc_html(get_admin_page_title()); ?>
    </h1>

    <?php if ($settings_saved): ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <?php _e('Settings saved successfully.', 'hubspotx'); ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="hubspotx-settings-container">
        <div class="hubspotx-card">
            <h2>
                <?php _e('HubSpot API Configuration', 'hubspotx'); ?>
            </h2>
            <p class="description">
                <?php _e('Enter your HubSpot API key to connect your WordPress site with HubSpot. You can find your API key in your HubSpot account settings.', 'hubspotx'); ?>
            </p>

            <form method="post" action="" id="hubspotx-settings-form">
                <?php wp_nonce_field('hubspotx_settings_nonce', 'hubspotx_settings_nonce_field'); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="hubspotx_api_key">
                                <?php _e('API Key', 'hubspotx'); ?>
                            </label>
                        </th>
                        <td>
                            <input type="text" id="hubspotx_api_key" name="hubspotx_api_key"
                                value="<?php echo esc_attr($current_api_key); ?>" class="regular-text"
                                placeholder="<?php _e('Enter your HubSpot API key', 'hubspotx'); ?>" />
                            <p class="description">
                                <?php _e('Your HubSpot Private App access token or API key.', 'hubspotx'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="hubspotx_auto_import_enabled">
                                <?php _e('Auto Import', 'hubspotx'); ?>
                            </label>
                        </th>
                        <td>
                            <label for="hubspotx_auto_import_enabled">
                                <input type="checkbox" id="hubspotx_auto_import_enabled"
                                    name="hubspotx_auto_import_enabled" value="1" <?php checked($auto_import_enabled); ?> />
                                <?php _e('Automatically import new HubSpot posts with WP-Cron', 'hubspotx'); ?>
                            </label>
                            <p class="description">
                                <?php _e('WP-Cron runs on page visits. For strict timing, configure a real server cron to trigger wp-cron.php.', 'hubspotx'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="hubspotx_auto_import_interval">
                                <?php _e('Import Interval', 'hubspotx'); ?>
                            </label>
                        </th>
                        <td>
                            <select id="hubspotx_auto_import_interval" name="hubspotx_auto_import_interval">
                                <option value="hourly" <?php selected($auto_import_interval, 'hourly'); ?>>
                                    <?php _e('Hourly', 'hubspotx'); ?>
                                </option>
                                <option value="twicedaily" <?php selected($auto_import_interval, 'twicedaily'); ?>>
                                    <?php _e('Twice Daily', 'hubspotx'); ?>
                                </option>
                                <option value="daily" <?php selected($auto_import_interval, 'daily'); ?>>
                                    <?php _e('Daily', 'hubspotx'); ?>
                                </option>
                            </select>
                            <p class="description">
                                <?php _e('How often the plugin checks HubSpot for posts that are not imported yet.', 'hubspotx'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="hubspotx_auto_import_limit">
                                <?php _e('Posts Per Run', 'hubspotx'); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" id="hubspotx_auto_import_limit" name="hubspotx_auto_import_limit"
                                min="1" max="20" value="<?php echo esc_attr($auto_import_limit); ?>" class="small-text" />
                            <p class="description">
                                <?php _e('Maximum number of new posts to import each scheduled run (1-20).', 'hubspotx'); ?>
                            </p>
                            <?php if ($auto_import_enabled && $next_auto_import): ?>
                                <p class="description">
                                    <?php
                                    printf(
                                        esc_html__('Next run: %s', 'hubspotx'),
                                        esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_auto_import))
                                    );
                                    ?>
                                </p>
                            <?php else: ?>
                                <p class="description">
                                    <?php _e('No scheduled auto import is active right now.', 'hubspotx'); ?>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <div class="hubspotx-actions">
                    <button type="submit" name="hubspotx_save_settings" class="button button-primary">
                        <?php _e('Save Settings', 'hubspotx'); ?>
                    </button>

                    <button type="button" id="hubspotx-test-connection" class="button button-secondary">
                        <?php _e('Test Connection', 'hubspotx'); ?>
                    </button>

                    <span id="hubspotx-connection-status" class="hubspotx-status"></span>
                </div>
            </form>
        </div>

        <div class="hubspotx-card hubspotx-info-card">
            <h3>
                <?php _e('How to Get Your API Key', 'hubspotx'); ?>
            </h3>
            <ol>
                <li>
                    <?php _e('Log in to your HubSpot account', 'hubspotx'); ?>
                </li>
                <li>
                    <?php _e('Click on Settings (gear icon) in the top navigation', 'hubspotx'); ?>
                </li>
                <li>
                    <?php _e('Navigate to Integrations > Private Apps', 'hubspotx'); ?>
                </li>
                <li>
                    <?php _e('Create a new private app or use an existing one', 'hubspotx'); ?>
                </li>
                <li>
                    <?php _e('Grant the following scopes: content (read & write)', 'hubspotx'); ?>
                </li>
                <li>
                    <?php _e('Copy the access token and paste it above', 'hubspotx'); ?>
                </li>
            </ol>
        </div>
    </div>
</div>
