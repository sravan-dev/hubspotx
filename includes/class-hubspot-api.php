<?php
/**
 * HubSpot API Integration Class
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HubspotX_API
{

    private static $instance = null;
    private $api_key;
    private $api_base_url = 'https://api.hubapi.com';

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
        $this->api_key = get_option('hubspotx_api_key', '');
    }

    /**
     * Make API request
     */
    private function make_request($endpoint, $method = 'GET', $data = null, $api_key_override = '')
    {
        $auth_key = !empty($api_key_override) ? $api_key_override : $this->api_key;

        if (empty($auth_key)) {
            return new WP_Error('no_api_key', __('HubSpot API key is not configured.', 'hubspotx'));
        }

        $url = $this->api_base_url . $endpoint;

        $args = array(
            'method' => $method,
            'headers' => array(
                'Authorization' => 'Bearer ' . $auth_key,
                'Content-Type' => 'application/json',
            ),
            'timeout' => 30,
        );

        if ($data && in_array($method, array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = json_encode($data);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);

        if ($status_code >= 400) {
            $error_message = isset($decoded['message']) ? $decoded['message'] : __('API request failed', 'hubspotx');
            return new WP_Error('api_error', $error_message, array('status' => $status_code));
        }

        return $decoded;
    }

    /**
     * Test API connection
     */
    public function test_connection()
    {
        $result = $this->make_request('/cms/v3/blogs/posts?limit=1');
        return !is_wp_error($result);
    }

    /**
     * Test API connection with a temporary key without saving it.
     */
    public function test_connection_with_key($api_key)
    {
        $api_key = trim((string) $api_key);
        $result = $this->make_request('/cms/v3/blogs/posts?limit=1', 'GET', null, $api_key);
        return !is_wp_error($result);
    }

    /**
     * Get all blog posts
     */
    public function get_blog_posts($limit = 20, $offset = 0)
    {
        // Sort by publish date descending (latest first) and include featured image, slug, and topics
        $endpoint = '/cms/v3/blogs/posts?limit=' . $limit . '&offset=' . $offset . '&sort=-publishDate&properties=name,authorName,state,publishDate,url,featuredImage,featuredImageAltText,slug,topics,tagIds';
        return $this->make_request($endpoint);
    }

    /**
     * Get single blog post
     */
    public function get_blog_post($post_id)
    {
        $endpoint = '/cms/v3/blogs/posts/' . $post_id . '?properties=name,authorName,state,publishDate,url,featuredImage,featuredImageAltText,slug,topics,postBody,tagIds,metaDescription';
        return $this->make_request($endpoint);
    }

    /**
     * Get blog topics (categories)
     */
    public function get_topics()
    {
        $endpoint = '/cms/v3/blogs/tags?limit=100'; // Fetch up to 100 topics
        return $this->make_request($endpoint);
    }

    /**
     * Update blog post
     */
    public function update_blog_post($post_id, $data)
    {
        $endpoint = '/cms/v3/blogs/posts/' . $post_id;
        return $this->make_request($endpoint, 'PATCH', $data);
    }

    /**
     * Delete blog post
     */
    public function delete_blog_post($post_id)
    {
        $endpoint = '/cms/v3/blogs/posts/' . $post_id;
        return $this->make_request($endpoint, 'DELETE');
    }

    /**
     * Search blog posts
     */
    public function search_blog_posts($query, $limit = 20)
    {
        $endpoint = '/cms/v3/blogs/posts?limit=' . $limit . '&name__icontains=' . urlencode($query);
        return $this->make_request($endpoint);
    }

    /**
     * Get blog post by slug
     */
    public function get_blog_post_by_slug($slug)
    {
        $endpoint = '/cms/v3/blogs/posts?slug=' . urlencode($slug);
        return $this->make_request($endpoint);
    }

    /**
     * Update API key
     */
    public function update_api_key($new_key)
    {
        $this->api_key = $new_key;
        update_option('hubspotx_api_key', $new_key);
    }

    /**
     * Get API key
     */
    public function get_api_key()
    {
        return $this->api_key;
    }
}
