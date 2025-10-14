<?php
/**
 * Importer Class
 * Responsible for processing API data and saving coupons to CPT
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class Importer {
    
    private $logger;
    private $settings;
    
    public function __construct() {
        $this->logger = new Logger();
        $this->settings = get_option('coupon_importer_settings', array());
    }
    
    public function process_coupons($coupons, $provider_key) {
        $imported = 0;
        $skipped = 0;
        $errors = 0;
        $messages = array();
        
        foreach ($coupons as $coupon_data) {
            $result = $this->process_single_coupon($coupon_data, $provider_key);
            
            switch ($result['status']) {
                case 'imported':
                    $imported++;
                    break;
                case 'skipped':
                    $skipped++;
                    $messages[] = $result['message'];
                    break;
                case 'error':
                    $errors++;
                    $messages[] = $result['message'];
                    break;
            }
        }
        
        // Log import summary
        $this->logger->log($provider_key, 'import_summary', sprintf(
            'Importação concluída: %d importados, %d ignorados, %d erros',
            $imported, $skipped, $errors
        ), array(
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'total' => count($coupons)
        ));
        
        return array(
            'success' => true,
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'messages' => $messages,
            'total' => count($coupons)
        );
    }
    
    private function process_single_coupon($coupon_data, $provider_key) {
        // Validate required fields
        $validation = $this->validate_coupon_data($coupon_data);
        if (!$validation['valid']) {
            $this->logger->log($provider_key, 'validation_error', $validation['message'], $coupon_data);
            return array(
                'status' => 'error',
                'message' => $validation['message']
            );
        }
        
        // Check for duplicates
        if ($this->is_duplicate_coupon($coupon_data, $provider_key)) {
            $this->logger->log($provider_key, 'duplicate_skipped', 'Cupom duplicado ignorado', $coupon_data);
            return array(
                'status' => 'skipped',
                'message' => 'Cupom duplicado'
            );
        }
        
        // Check if expired
        if ($this->is_expired_coupon($coupon_data)) {
            $this->logger->log($provider_key, 'expired_skipped', 'Cupom expirado ignorado', $coupon_data);
            return array(
                'status' => 'skipped',
                'message' => 'Cupom expirado'
            );
        }
        
        // Create coupon post
        $post_id = $this->create_coupon_post($coupon_data, $provider_key);
        
        if (is_wp_error($post_id)) {
            $this->logger->log($provider_key, 'create_error', $post_id->get_error_message(), $coupon_data);
            return array(
                'status' => 'error',
                'message' => $post_id->get_error_message()
            );
        }
        
        $this->logger->log($provider_key, 'coupon_imported', 'Cupom importado com sucesso', array(
            'post_id' => $post_id,
            'title' => $coupon_data['title']
        ));
        
        return array(
            'status' => 'imported',
            'post_id' => $post_id
        );
    }
    
    private function validate_coupon_data($data) {
        $required_fields = array('title', 'description', 'link');
        
        foreach ($required_fields as $field) {
            if (empty($data[$field])) {
                return array(
                    'valid' => false,
                    'message' => sprintf('Campo obrigatório ausente: %s', $field)
                );
            }
        }
        
        // Validate title length
        if (strlen($data['title']) < 5) {
            return array(
                'valid' => false,
                'message' => 'Título muito curto (mínimo 5 caracteres)'
            );
        }
        
        // Validate description length
        if (strlen($data['description']) < 10) {
            return array(
                'valid' => false,
                'message' => 'Descrição muito curta (mínimo 10 caracteres)'
            );
        }
        
        // Validate URL
        if (!filter_var($data['link'], FILTER_VALIDATE_URL)) {
            return array(
                'valid' => false,
                'message' => 'URL inválida'
            );
        }
        
        return array('valid' => true);
    }
    
    private function is_duplicate_coupon($data, $provider_key) {
        // Check existing final coupons (Couponis)
        $existing = get_posts(array(
            'post_type' => 'coupon',
            'post_status' => 'any',
            'title' => $data['title'],
            'meta_query' => array(
                array(
                    'key' => 'coupon_provider',
                    'value' => $provider_key,
                    'compare' => '='
                )
            ),
            'numberposts' => 1
        ));
        if (!empty($existing)) {
            return true;
        }
        $existing_by_link = get_posts(array(
            'post_type' => 'coupon',
            'post_status' => 'any',
            'meta_query' => array(
                array(
                    'key' => 'coupon_link',
                    'value' => $data['link'],
                    'compare' => '='
                )
            ),
            'numberposts' => 1
        ));
        if (!empty($existing_by_link)) {
            return true;
        }
        // Also check imported queue to avoid duplicates there
        $existing_imported = get_posts(array(
            'post_type' => 'imported_coupon',
            'post_status' => 'any',
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => 'imported_coupon_external_id',
                    'value' => isset($data['external_id']) ? $data['external_id'] : '',
                    'compare' => '=',
                ),
                array(
                    'key' => 'imported_coupon_link',
                    'value' => $data['link'],
                    'compare' => '=',
                )
            ),
            'numberposts' => 1
        ));
        return !empty($existing_imported);
    }
    
    private function is_expired_coupon($data) {
        if (empty($data['expiration'])) {
            return false;
        }
        
        $expiration_date = strtotime($data['expiration']);
        $current_date = current_time('timestamp');
        
        return $expiration_date < $current_date;
    }
    
    private function create_coupon_post($data, $provider_key) {
        // Create imported coupon as draft for curation
        $post_data = array(
            'post_title' => sanitize_text_field($data['title']),
            'post_content' => wp_kses_post($data['description']),
            'post_excerpt' => wp_trim_words($data['description'], 20),
            'post_status' => 'draft',
            'post_type' => 'imported_coupon',
            'post_author' => 1,
        );

        $post_id = wp_insert_post($post_data);
        if (is_wp_error($post_id)) {
            return $post_id;
        }

        // Save required metas for imported_coupon
        if (!empty($data['link'])) {
            update_post_meta($post_id, 'imported_coupon_link', esc_url_raw($data['link']));
        }
        if (!empty($data['code'])) {
            update_post_meta($post_id, 'imported_coupon_code', sanitize_text_field($data['code']));
        }
        if (!empty($data['discount'])) {
            update_post_meta($post_id, 'imported_coupon_discount', sanitize_text_field($data['discount']));
        }
        if (!empty($data['expiration'])) {
            update_post_meta($post_id, 'imported_coupon_expiration', sanitize_text_field($data['expiration']));
        }
        if (!empty($data['start_date'])) {
            update_post_meta($post_id, 'imported_coupon_start_date', sanitize_text_field($data['start_date']));
        }
        if (!empty($data['advertiser'])) {
            update_post_meta($post_id, 'imported_coupon_advertiser', sanitize_text_field($data['advertiser']));
        }
        if (!empty($data['external_id'])) {
            update_post_meta($post_id, 'imported_coupon_external_id', sanitize_text_field($data['external_id']));
        }
        update_post_meta($post_id, 'imported_coupon_provider', sanitize_text_field($provider_key));

        // Novos campos para mapeamento Couponis
        if (isset($data['coupon_type'])) {
            update_post_meta($post_id, 'coupon_type', intval($data['coupon_type']));
        }
        if (isset($data['is_exclusive'])) {
            update_post_meta($post_id, 'is_exclusive', intval($data['is_exclusive']));
        }
        if (!empty($data['deeplink'])) {
            update_post_meta($post_id, 'deeplink', esc_url_raw($data['deeplink']));
        }
        if (!empty($data['promotion_type'])) {
            update_post_meta($post_id, 'promotion_type', sanitize_text_field($data['promotion_type']));
        }
        if (!empty($data['advertiser_id'])) {
            update_post_meta($post_id, 'advertiser_id', sanitize_text_field($data['advertiser_id']));
        }
        if (!empty($data['network'])) {
            update_post_meta($post_id, 'network', sanitize_text_field($data['network']));
        }

        // Map to taxonomies for filtering
        wp_set_object_terms($post_id, $provider_key, 'imported_coupon_provider');
        
        // Categorias
        if (!empty($data['category']) && is_array($data['category'])) {
            wp_set_object_terms($post_id, $data['category'], 'imported_coupon_category');
        } elseif (!empty($data['advertiser'])) {
            wp_set_object_terms($post_id, $data['advertiser'], 'imported_coupon_category');
        }
        
        // Tags
        if (!empty($data['tags'])) {
            $tags = is_array($data['tags']) ? $data['tags'] : explode(',', $data['tags']);
            wp_set_object_terms($post_id, $tags, 'imported_coupon_tags');
        }

        return $post_id;
    }
    
    private function set_featured_image_from_url($post_id, $image_url) {
        if (!function_exists('media_sideload_image')) {
            require_once(ABSPATH . 'wp-admin/includes/media.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/image.php');
        }
        
        try {
            $image_id = media_sideload_image($image_url, $post_id, null, 'id');
            
            if (!is_wp_error($image_id)) {
                set_post_thumbnail($post_id, $image_id);
            }
        } catch (Exception $e) {
            // Log error but don't fail the import
            $this->logger->log('system', 'image_error', 'Erro ao baixar imagem: ' . $e->getMessage(), array(
                'post_id' => $post_id,
                'image_url' => $image_url
            ));
        }
    }
    
    public function run_scheduled_import() {
        $provider_manager = new ProviderManager();
        $active_providers = $provider_manager->get_active_providers();
        
        foreach ($active_providers as $key => $provider) {
            $settings = $provider_manager->get_provider_settings($key);
            
            // Check if scheduled import is enabled for this provider
            if (empty($settings['enable_cron']) || !$settings['enable_cron']) {
                continue;
            }
            
            // Get import limit for this provider
            $limit = isset($settings['import_limit']) ? intval($settings['import_limit']) : 50;
            
            $this->logger->log($key, 'cron_start', 'Iniciando importação agendada');
            
            $result = $provider_manager->import_from_provider($key, $limit);
            
            if ($result['success']) {
                $this->logger->log($key, 'cron_success', sprintf(
                    'Importação agendada concluída: %d importados, %d ignorados, %d erros',
                    $result['imported'], $result['skipped'], $result['errors']
                ), $result);
            } else {
                $this->logger->log($key, 'cron_error', 'Erro na importação agendada: ' . $result['message']);
                
                // Send email notification if enabled
                $this->send_error_notification($key, $result['message']);
            }
        }
    }
    
    private function send_error_notification($provider, $error_message) {
        $settings = get_option('coupon_importer_settings', array());
        
        if (empty($settings['email_notifications']) || !$settings['email_notifications']) {
            return;
        }
        
        $to = isset($settings['notification_email']) ? $settings['notification_email'] : get_option('admin_email');
        $subject = sprintf('[%s] Erro na importação de cupons - %s', get_bloginfo('name'), $provider);
        $message = sprintf(
            "Ocorreu um erro durante a importação automática de cupons do provedor %s:\n\n%s\n\nVerifique as configurações do plugin.",
            $provider,
            $error_message
        );
        
        wp_mail($to, $subject, $message);
    }
    
    public function import_from_provider($provider_key) {
        $provider_manager = new ProviderManager();
        return $provider_manager->import_from_provider($provider_key);
    }
    
    private function save_coupon($coupon_data, $provider_name) {
        // Check if coupon already exists by external_id
        if (isset($coupon_data['external_id'])) {
            $existing = get_posts(array(
                'post_type' => 'imported_coupon',
                'meta_key' => 'imported_coupon_external_id',
                'meta_value' => $coupon_data['external_id'],
                'post_status' => 'any',
                'numberposts' => 1
            ));
            
            if (!empty($existing)) {
                $this->logger->log_info($provider_name, 'Cupom duplicado ignorado: ' . $coupon_data['title']);
                return false;
            }
        }
        
        // Check if coupon is expired
        if (isset($coupon_data['expiration']) && !empty($coupon_data['expiration'])) {
            $expiration_date = strtotime($coupon_data['expiration']);
            if ($expiration_date && $expiration_date < time()) {
                $this->logger->log_info($provider_name, 'Cupom expirado ignorado: ' . $coupon_data['title']);
                return false;
            }
        }
        
        // Create post
        $post_data = array(
            'post_title' => $coupon_data['title'],
            'post_content' => isset($coupon_data['description']) ? $coupon_data['description'] : '',
            'post_status' => 'draft',
            'post_type' => 'imported_coupon',
            'post_author' => 1,
        );
        
        $post_id = wp_insert_post($post_data);
        
        if (is_wp_error($post_id)) {
            $this->logger->log_error($provider_name, 'Erro ao criar post: ' . $post_id->get_error_message());
            return false;
        }
        
        // Save meta fields
        if (isset($coupon_data['link'])) {
            update_post_meta($post_id, 'imported_coupon_link', $coupon_data['link']);
        }
        
        if (isset($coupon_data['code'])) {
            update_post_meta($post_id, 'imported_coupon_code', $coupon_data['code']);
        }
        
        if (isset($coupon_data['discount'])) {
            update_post_meta($post_id, 'imported_coupon_discount', $coupon_data['discount']);
        }
        
        if (isset($coupon_data['expiration'])) {
            update_post_meta($post_id, 'imported_coupon_expiration', $coupon_data['expiration']);
        }
        
        if (isset($coupon_data['start_date'])) {
            update_post_meta($post_id, 'imported_coupon_start_date', $coupon_data['start_date']);
        }
        
        if (isset($coupon_data['advertiser'])) {
            update_post_meta($post_id, 'imported_coupon_advertiser', $coupon_data['advertiser']);
        }
        
        if (isset($coupon_data['external_id'])) {
            update_post_meta($post_id, 'imported_coupon_external_id', $coupon_data['external_id']);
        }
        
        // Save provider
        update_post_meta($post_id, 'imported_coupon_provider', $provider_name);
        
        // Set provider taxonomy
        wp_set_object_terms($post_id, $provider_name, 'imported_coupon_provider');
        
        // Set categories/tags if provided
        if (isset($coupon_data['tags']) && is_array($coupon_data['tags'])) {
            wp_set_object_terms($post_id, $coupon_data['tags'], 'imported_coupon_tags');
        }
        
        // Set advertiser as category if provided
        if (isset($coupon_data['advertiser']) && !empty($coupon_data['advertiser'])) {
            wp_set_object_terms($post_id, $coupon_data['advertiser'], 'imported_coupon_category');
        }
        
        $this->logger->log_info($provider_name, 'Cupom importado: ' . $coupon_data['title']);
        return $post_id;
    }
}