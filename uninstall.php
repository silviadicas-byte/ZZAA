<?php
/**
 * Uninstall script for 7K Coupons Importer
 * Cleans up all plugin data when plugin is deleted
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete all coupon posts
$coupons = get_posts(array(
    'post_type' => 'coupon',
    'numberposts' => -1,
    'post_status' => 'any'
));

foreach ($coupons as $coupon) {
    wp_delete_post($coupon->ID, true);
}

// Delete custom taxonomies
$taxonomies = array('provider', 'coupon_category', 'coupon_tags');
foreach ($taxonomies as $taxonomy) {
    $terms = get_terms(array(
        'taxonomy' => $taxonomy,
        'hide_empty' => false
    ));
    
    foreach ($terms as $term) {
        wp_delete_term($term->term_id, $taxonomy);
    }
}

// Delete plugin options
delete_option('coupon_importer_settings');
delete_option('coupon_importer_provider_settings');
delete_option('coupon_importer_version');

// Delete transients
delete_transient('coupon_importer_stats');

// Clear scheduled cron jobs
wp_clear_scheduled_hook('coupon_importer_cron_hook');

// Delete custom database tables if any were created
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}coupon_importer_logs");

// Delete uploaded files
$upload_dir = wp_upload_dir();
$plugin_upload_dir = $upload_dir['basedir'] . '/coupon-importer/';
if (is_dir($plugin_upload_dir)) {
    array_map('unlink', glob($plugin_upload_dir . '*'));
    rmdir($plugin_upload_dir);
}