<?php
/**
 * Plugin Name: 7K Coupons Importer
 * Plugin URI: https://7k.com.br
 * Description: Plugin profissional para importar cupons e ofertas de múltiplos provedores de afiliados (Rakuten, Awin e outros).
 * Version: 1.0.0
 * Author: 7K Team
 * License: GPL v2 or later
 * Text Domain: 7k-coupons-importer
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('COUPON_IMPORTER_VERSION', '1.0.0');
define('COUPON_IMPORTER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('COUPON_IMPORTER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('COUPON_IMPORTER_PLUGIN_FILE', __FILE__);

// Autoload classes
spl_autoload_register(function ($class) {
    $prefix = 'CouponImporter\\';
    $base_dir = COUPON_IMPORTER_PLUGIN_DIR . 'includes/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . 'class-' . strtolower(str_replace('\\', '-', $relative_class)) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Load core classes
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-logger.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-importer.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-couponis-mapper.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-coupon-mapper-helper.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-provider-manager.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-cron.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-coupon-queue.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-aihelper.php';
require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/helpers.php';

// Initialize plugin
add_action('plugins_loaded', function() {
    require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-plugin.php';
    CouponImporter\Plugin::get_instance();
});

// Activation hook
register_activation_hook(__FILE__, function() {
    require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-plugin.php';
    CouponImporter\Plugin::activate();
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-plugin.php';
    CouponImporter\Plugin::deactivate();
});