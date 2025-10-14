<?php
/**
 * Helper functions for the Coupon Importer plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Parse date from various formats to Y-m-d
 */
function coupon_importer_parse_date($date_string) {
    if (empty($date_string)) {
        return '';
    }
    
    // Try different date formats
    $formats = array(
        'Y-m-d H:i:s',
        'Y-m-d',
        'd/m/Y',
        'm/d/Y',
        'Y/m/d',
        'Y-m-d\TH:i:s',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:s.u\Z',
    );
    
    foreach ($formats as $format) {
        $date = DateTime::createFromFormat($format, $date_string);
        if ($date !== false) {
            return $date->format('Y-m-d');
        }
    }
    
    // Try strtotime as fallback
    $timestamp = strtotime($date_string);
    if ($timestamp !== false) {
        return date('Y-m-d', $timestamp);
    }
    
    return '';
}

/**
 * Sanitize coupon data array
 */
function coupon_importer_sanitize_data($data) {
    if (!is_array($data)) {
        return array();
    }
    
    $sanitized = array();
    
    foreach ($data as $key => $value) {
        switch ($key) {
            case 'title':
            case 'advertiser':
            case 'code':
            case 'discount':
            case 'promotion_type':
            case 'network':
            case 'external_id':
                $sanitized[$key] = sanitize_text_field($value);
                break;
                
            case 'description':
                $sanitized[$key] = wp_kses_post($value);
                break;
                
            case 'link':
            case 'deeplink':
                $sanitized[$key] = esc_url_raw($value);
                break;
                
            case 'start_date':
            case 'expiration':
                $sanitized[$key] = coupon_importer_parse_date($value);
                break;
                
            case 'tags':
            case 'category':
                if (is_array($value)) {
                    $sanitized[$key] = array_map('sanitize_text_field', $value);
                } else {
                    $sanitized[$key] = array_map('sanitize_text_field', explode(',', $value));
                }
                break;
                
            case 'coupon_type':
            case 'is_exclusive':
                $sanitized[$key] = intval($value);
                break;
                
            default:
                $sanitized[$key] = sanitize_text_field($value);
                break;
        }
    }
    
    return $sanitized;
}

/**
 * Get coupon type label
 */
function coupon_importer_get_coupon_type_label($type) {
    switch (intval($type)) {
        case 1:
            return __('Cupom', '7k-coupons-importer');
        case 3:
            return __('Oferta', '7k-coupons-importer');
        default:
            return __('Desconhecido', '7k-coupons-importer');
    }
}

/**
 * Get exclusive status label
 */
function coupon_importer_get_exclusive_label($exclusive) {
    return intval($exclusive) ? __('Sim', '7k-coupons-importer') : __('Não', '7k-coupons-importer');
}

/**
 * Format discount for display
 */
function coupon_importer_format_discount($discount) {
    if (empty($discount)) {
        return __('N/A', '7k-coupons-importer');
    }
    
    return esc_html($discount);
}

/**
 * Check if coupon is expired
 */
function coupon_importer_is_expired($expiration_date) {
    if (empty($expiration_date)) {
        return false;
    }
    
    $expiration = strtotime($expiration_date);
    $current = current_time('timestamp');
    
    return $expiration < $current;
}

/**
 * Get days until expiration
 */
function coupon_importer_days_until_expiration($expiration_date) {
    if (empty($expiration_date)) {
        return null;
    }
    
    $expiration = strtotime($expiration_date);
    $current = current_time('timestamp');
    
    $diff = $expiration - $current;
    
    if ($diff < 0) {
        return 0; // Expired
    }
    
    return ceil($diff / DAY_IN_SECONDS);
}

/**
 * Get provider display name
 */
function coupon_importer_get_provider_name($provider_key) {
    $provider_manager = new CouponImporter\ProviderManager();
    $provider = $provider_manager->get_provider($provider_key);
    
    if ($provider && method_exists($provider, 'get_name')) {
        return $provider->get_name();
    }
    
    return ucfirst($provider_key);
}

/**
 * Log function for debugging
 */
function coupon_importer_log($message, $data = null) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        $log_message = '[Coupon Importer] ' . $message;
        
        if ($data !== null) {
            $log_message .= ' | Data: ' . print_r($data, true);
        }
        
        error_log($log_message);
    }
}

/**
 * Get conversion status of imported coupon
 */
function coupon_importer_get_conversion_status($imported_id) {
    $converted_id = get_post_meta($imported_id, 'converted_to_couponis', true);
    
    if (empty($converted_id)) {
        return array(
            'status' => 'not_converted',
            'label' => __('Não Convertido', '7k-coupons-importer'),
            'coupon_id' => null
        );
    }
    
    // Check if converted coupon still exists
    $converted_post = get_post($converted_id);
    
    if (!$converted_post) {
        return array(
            'status' => 'converted_deleted',
            'label' => __('Convertido (Deletado)', '7k-coupons-importer'),
            'coupon_id' => $converted_id
        );
    }
    
    return array(
        'status' => 'converted',
        'label' => __('Convertido', '7k-coupons-importer'),
        'coupon_id' => $converted_id,
        'coupon_title' => $converted_post->post_title,
        'coupon_status' => $converted_post->post_status
    );
}

/**
 * Get AI provider options
 */
function coupon_importer_get_ai_providers() {
    return array(
        'openai' => __('OpenAI (GPT)', '7k-coupons-importer'),
        'gemini' => __('Google Gemini', '7k-coupons-importer'),
    );
}

/**
 * Get AI model options based on provider
 */
function coupon_importer_get_ai_models($provider) {
    switch ($provider) {
        case 'openai':
            return array(
                'gpt-4o-mini' => 'GPT-4o Mini',
                'gpt-4o' => 'GPT-4o',
                'gpt-3.5-turbo' => 'GPT-3.5 Turbo',
            );
            
        case 'gemini':
            return array(
                'gemini-1.5-flash' => 'Gemini 1.5 Flash',
                'gemini-1.5-pro' => 'Gemini 1.5 Pro',
                'gemini-1.0-pro' => 'Gemini 1.0 Pro',
            );
            
        default:
            return array();
    }
}