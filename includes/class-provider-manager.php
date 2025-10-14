<?php
/**
 * Provider Manager Class
 * Manages providers and tokens, allows adding new providers easily
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class ProviderManager {
    
    private $providers = array();
    private $settings;
    
    public function __construct() {
        $this->settings = get_option('coupon_importer_provider_settings', array());
        $this->load_providers();
    }
    
    private function load_providers() {
        // Load Rakuten provider
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'providers/class-rakuten.php';
        $this->register_provider('rakuten', new \CouponImporter\Providers\Rakuten());
        
        // Load Awin provider
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'providers/class-awin.php';
        $this->register_provider('awin', new \CouponImporter\Providers\Awin());
        
        // Hook for third-party providers
        do_action('coupon_importer_load_providers', $this);
    }
    
    public function register_provider($key, $provider_instance) {
        if (!$this->is_valid_provider($provider_instance)) {
            return false;
        }
        
        $this->providers[$key] = $provider_instance;
        return true;
    }
    
    private function is_valid_provider($provider) {
        $required_methods = array('get_name', 'get_coupons', 'validate_settings');
        
        foreach ($required_methods as $method) {
            if (!method_exists($provider, $method)) {
                return false;
            }
        }
        
        return true;
    }
    
    public function get_providers() {
        return $this->providers;
    }
    
    public function get_provider($key) {
        return isset($this->providers[$key]) ? $this->providers[$key] : null;
    }
    
    public function get_active_providers() {
        $active = array();
        
        foreach ($this->providers as $key => $provider) {
            if ($this->is_provider_active($key)) {
                $active[$key] = $provider;
            }
        }
        
        return $active;
    }
    
    public function is_provider_active($key) {
        return isset($this->settings[$key]['active']) && $this->settings[$key]['active'] === true;
    }
    
    public function get_provider_settings($key) {
        return isset($this->settings[$key]) ? $this->settings[$key] : array();
    }
    
    public function update_provider_settings($key, $settings) {
        if (!isset($this->providers[$key])) {
            return false;
        }
        
        // Validate settings with provider
        $provider = $this->providers[$key];
        if (!$provider->validate_settings($settings)) {
            return false;
        }
        
        $this->settings[$key] = $settings;
        return update_option('coupon_importer_provider_settings', $this->settings);
    }
    
    public function activate_provider($key) {
        if (!isset($this->providers[$key])) {
            return false;
        }
        
        if (!isset($this->settings[$key])) {
            $this->settings[$key] = array();
        }
        
        $this->settings[$key]['active'] = true;
        return update_option('coupon_importer_provider_settings', $this->settings);
    }
    
    public function deactivate_provider($key) {
        if (!isset($this->providers[$key])) {
            return false;
        }
        
        if (!isset($this->settings[$key])) {
            $this->settings[$key] = array();
        }
        
        $this->settings[$key]['active'] = false;
        return update_option('coupon_importer_provider_settings', $this->settings);
    }
    
    public function get_provider_status($key) {
        if (!isset($this->providers[$key])) {
            return 'not_found';
        }
        
        $settings = $this->get_provider_settings($key);
        
        if (empty($settings)) {
            return 'not_configured';
        }
        
        if (!$this->is_provider_active($key)) {
            return 'inactive';
        }
        
        // Test connection
        $provider = $this->providers[$key];
        if (method_exists($provider, 'test_connection')) {
            return $provider->test_connection($settings) ? 'active' : 'error';
        }
        
        return 'active';
    }
    
    public function get_all_provider_status() {
        $status = array();
        
        foreach ($this->providers as $key => $provider) {
            $status[$key] = array(
                'name' => $provider->get_name(),
                'status' => $this->get_provider_status($key),
                'settings' => $this->get_provider_settings($key),
            );
        }
        
        return $status;
    }
    
    public function import_from_provider($key, $limit = null) {
        if (!$this->is_provider_active($key)) {
            return array(
                'success' => false,
                'message' => sprintf(__('Provider %s não está ativo.', '7k-coupons-importer'), $key)
            );
        }
        
        $provider = $this->get_provider($key);
        if (!$provider) {
            return array(
                'success' => false,
                'message' => sprintf(__('Provider %s não encontrado.', '7k-coupons-importer'), $key)
            );
        }
        
        $settings = $this->get_provider_settings($key);
        if (empty($settings)) {
            return array(
                'success' => false,
                'message' => sprintf(__('Provider %s não está configurado.', '7k-coupons-importer'), $key)
            );
        }
        
        try {
            $coupons = $provider->get_coupons($settings, $limit);
            
            if (empty($coupons)) {
                return array(
                    'success' => true,
                    'message' => __('Nenhum cupom encontrado.', '7k-coupons-importer'),
                    'imported' => 0,
                    'skipped' => 0,
                    'errors' => 0
                );
            }
            
            // Process coupons through importer
            $importer = new Importer();
            return $importer->process_coupons($coupons, $key);
            
        } catch (Exception $e) {
            return array(
                'success' => false,
                'message' => sprintf(__('Erro ao importar do provider %s: %s', '7k-coupons-importer'), $key, $e->getMessage())
            );
        }
    }
    
    public function get_provider_fields($key) {
        $provider = $this->get_provider($key);
        if (!$provider || !method_exists($provider, 'get_settings_fields')) {
            return array();
        }
        
        return $provider->get_settings_fields();
    }
    
    public function validate_provider_credentials($key, $settings) {
        $provider = $this->get_provider($key);
        if (!$provider) {
            return false;
        }
        
        if (method_exists($provider, 'test_connection')) {
            return $provider->test_connection($settings);
        }
        
        return $provider->validate_settings($settings);
    }
}