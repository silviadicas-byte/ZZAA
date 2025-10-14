<?php
/**
 * Example Provider Class
 * Template for adding new providers
 */

namespace CouponImporter\Providers;

if (!defined('ABSPATH')) {
    exit;
}

class Example {
    
    private $api_base_url = 'https://api.example.com/';
    private $logger;
    
    public function __construct() {
        $this->logger = new \CouponImporter\Logger();
    }
    
    /**
     * Get provider display name
     * @return string
     */
    public function get_name() {
        return __('Example Provider', '7k-coupons-importer');
    }
    
    /**
     * Get settings fields for admin configuration
     * @return array
     */
    public function get_settings_fields() {
        return array(
            'api_key' => array(
                'label' => __('API Key', '7k-coupons-importer'),
                'type' => 'text',
                'required' => true,
                'description' => __('Your API key from Example Provider', '7k-coupons-importer')
            ),
            'secret_key' => array(
                'label' => __('Secret Key', '7k-coupons-importer'),
                'type' => 'password',
                'required' => true,
                'description' => __('Your secret key from Example Provider', '7k-coupons-importer')
            ),
            'publisher_id' => array(
                'label' => __('Publisher ID', '7k-coupons-importer'),
                'type' => 'text',
                'required' => true,
                'description' => __('Your publisher ID', '7k-coupons-importer')
            ),
            'categories' => array(
                'label' => __('Categories', '7k-coupons-importer'),
                'type' => 'select',
                'multiple' => true,
                'options' => array(
                    'fashion' => 'Fashion',
                    'electronics' => 'Electronics',
                    'home' => 'Home & Garden',
                    'travel' => 'Travel',
                ),
                'description' => __('Select categories to import', '7k-coupons-importer')
            ),
            'enable_cron' => array(
                'label' => __('Auto Import', '7k-coupons-importer'),
                'type' => 'checkbox',
                'description' => __('Enable automatic import via cron', '7k-coupons-importer')
            ),
            'import_limit' => array(
                'label' => __('Import Limit', '7k-coupons-importer'),
                'type' => 'number',
                'default' => 50,
                'min' => 1,
                'max' => 500,
                'description' => __('Maximum number of coupons per import', '7k-coupons-importer')
            )
        );
    }
    
    /**
     * Validate provider settings
     * @param array $settings
     * @return bool
     */
    public function validate_settings($settings) {
        // Check required fields
        $required_fields = array('api_key', 'secret_key', 'publisher_id');
        
        foreach ($required_fields as $field) {
            if (empty($settings[$field])) {
                return false;
            }
        }
        
        // Additional validation logic here
        // For example, check API key format
        if (strlen($settings['api_key']) < 10) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Test connection to provider API
     * @param array $settings
     * @return bool
     */
    public function test_connection($settings) {
        try {
            $response = $this->make_api_request('test', $settings);
            return !is_wp_error($response) && isset($response['status']) && $response['status'] === 'ok';
        } catch (Exception $e) {
            $this->logger->log('example', 'connection_test_failed', $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get coupons from provider API
     * @param array $settings
     * @param int|null $limit
     * @return array
     * @throws Exception
     */
    public function get_coupons($settings, $limit = null) {
        $limit = $limit ?: (isset($settings['import_limit']) ? intval($settings['import_limit']) : 50);
        
        $params = array(
            'limit' => $limit,
            'status' => 'active'
        );
        
        // Add category filter if specified
        if (!empty($settings['categories'])) {
            $params['categories'] = is_array($settings['categories']) 
                ? implode(',', $settings['categories']) 
                : $settings['categories'];
        }
        
        $response = $this->make_api_request('coupons', $settings, $params);
        
        if (is_wp_error($response)) {
            throw new \Exception($response->get_error_message());
        }
        
        if (!isset($response['data']) || !is_array($response['data'])) {
            return array();
        }
        
        return $this->parse_coupons($response['data']);
    }
    
    /**
     * Make API request to provider
     * @param string $endpoint
     * @param array $settings
     * @param array $params
     * @return array|\WP_Error
     */
    private function make_api_request($endpoint, $settings, $params = array()) {
        $start_time = microtime(true);
        
        $url = $this->api_base_url . $endpoint;
        
        // Add authentication parameters
        $auth_params = array(
            'api_key' => $settings['api_key'],
            'publisher_id' => $settings['publisher_id'],
            'timestamp' => time(),
        );
        
        // Generate signature (example implementation)
        $auth_params['signature'] = $this->generate_signature($auth_params, $settings['secret_key']);
        
        $params = array_merge($auth_params, $params);
        
        $args = array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress/CouponImporter',
                'Accept' => 'application/json',
                'Content-Type' => 'application/json'
            )
        );
        
        // Use POST for complex requests, GET for simple ones
        if (count($params) > 5) {
            $args['body'] = wp_json_encode($params);
            $response = wp_remote_post($url, $args);
        } else {
            $url = add_query_arg($params, $url);
            $response = wp_remote_get($url, $args);
        }
        
        $response_time = (microtime(true) - $start_time) * 1000;
        
        if (is_wp_error($response)) {
            $this->logger->log_api_request('example', $endpoint, 0, $response_time, $response->get_error_message());
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $this->logger->log_api_request('example', $endpoint, $response_code, $response_time);
        
        if ($response_code !== 200) {
            $body = wp_remote_retrieve_body($response);
            $error_message = sprintf('API returned status code: %d. Response: %s', $response_code, $body);
            return new \WP_Error('api_error', $error_message);
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new \WP_Error('json_error', 'Invalid JSON response');
        }
        
        return $data;
    }
    
    /**
     * Generate API signature (example implementation)
     * @param array $params
     * @param string $secret_key
     * @return string
     */
    private function generate_signature($params, $secret_key) {
        ksort($params);
        $query_string = http_build_query($params);
        return hash_hmac('sha256', $query_string, $secret_key);
    }
    
    /**
     * Parse coupons from API response
     * @param array $api_coupons
     * @return array
     */
    private function parse_coupons($api_coupons) {
        $parsed_coupons = array();
        
        foreach ($api_coupons as $api_coupon) {
            $parsed_coupon = $this->parse_single_coupon($api_coupon);
            if ($parsed_coupon) {
                $parsed_coupons[] = $parsed_coupon;
            }
        }
        
        return $parsed_coupons;
    }
    
    /**
     * Parse single coupon from API data
     * @param array $api_coupon
     * @return array|null
     */
    private function parse_single_coupon($api_coupon) {
        // Map API fields to our standard format
        $coupon = array();
        
        // Title (required)
        $coupon['title'] = isset($api_coupon['title']) ? $api_coupon['title'] : '';
        if (empty($coupon['title']) && isset($api_coupon['name'])) {
            $coupon['title'] = $api_coupon['name'];
        }
        
        // Description (required)
        $coupon['description'] = isset($api_coupon['description']) ? $api_coupon['description'] : '';
        if (empty($coupon['description']) && isset($api_coupon['details'])) {
            $coupon['description'] = $api_coupon['details'];
        }
        
        // Link (required)
        $coupon['link'] = isset($api_coupon['url']) ? $api_coupon['url'] : '';
        if (empty($coupon['link']) && isset($api_coupon['affiliate_link'])) {
            $coupon['link'] = $api_coupon['affiliate_link'];
        }
        
        // Discount (optional)
        $coupon['discount'] = '';
        if (isset($api_coupon['discount_amount'])) {
            $coupon['discount'] = $api_coupon['discount_amount'];
        } elseif (isset($api_coupon['discount_percent'])) {
            $coupon['discount'] = $api_coupon['discount_percent'] . '%';
        }
        
        // Expiration (optional)
        $coupon['expiration'] = '';
        if (isset($api_coupon['expires_at'])) {
            $coupon['expiration'] = coupon_importer_parse_date($api_coupon['expires_at']);
        }
        
        // Category (optional)
        $coupon['category'] = isset($api_coupon['category']) ? $api_coupon['category'] : '';
        
        // Image (optional)
        $coupon['image'] = isset($api_coupon['image_url']) ? $api_coupon['image_url'] : '';
        
        // Tags (optional)
        $coupon['tags'] = array();
        if (isset($api_coupon['tags'])) {
            $coupon['tags'] = is_array($api_coupon['tags']) ? $api_coupon['tags'] : explode(',', $api_coupon['tags']);
        }
        
        // Additional provider-specific fields
        if (isset($api_coupon['merchant_name'])) {
            $coupon['merchant'] = $api_coupon['merchant_name'];
        }
        
        if (isset($api_coupon['coupon_code'])) {
            $coupon['code'] = $api_coupon['coupon_code'];
        }
        
        // Clean and validate data
        $coupon = coupon_importer_sanitize_data($coupon);
        
        // Skip if essential fields are missing
        if (empty($coupon['title']) || empty($coupon['link'])) {
            return null;
        }
        
        return $coupon;
    }
    
    /**
     * Get available categories from provider
     * @param array $settings
     * @return array
     */
    public function get_categories($settings) {
        $response = $this->make_api_request('categories', $settings);
        
        if (is_wp_error($response)) {
            return array();
        }
        
        if (!isset($response['categories'])) {
            return array();
        }
        
        $categories = array();
        foreach ($response['categories'] as $category) {
            $categories[] = array(
                'id' => $category['id'],
                'name' => $category['name']
            );
        }
        
        return $categories;
    }
    
    /**
     * Get available merchants from provider
     * @param array $settings
     * @return array
     */
    public function get_merchants($settings) {
        $response = $this->make_api_request('merchants', $settings);
        
        if (is_wp_error($response)) {
            return array();
        }
        
        if (!isset($response['merchants'])) {
            return array();
        }
        
        $merchants = array();
        foreach ($response['merchants'] as $merchant) {
            $merchants[] = array(
                'id' => $merchant['id'],
                'name' => $merchant['name']
            );
        }
        
        return $merchants;
    }
}