<?php
/**
 * Admin Class
 * Main admin menu, registers pages
 */

namespace CouponImporter\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class Admin {
    
    private $plugin_name = '7K Coupons Importer';
    private $menu_slug = 'coupon-importer';
    private $mapper_admin;
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_notices', array($this, 'admin_notices'));
        add_filter('plugin_action_links_' . COUPON_IMPORTER_PLUGIN_FILE, array($this, 'add_action_links'));
        
        // Inicializar classe de mapeamento administrativo
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/class-mapper-admin-page.php';
        $this->mapper_admin = new MapperAdminPage();
        
        // Adicionar AJAX handlers para exportar/importar mapeamentos
        add_action('wp_ajax_export_coupon_mappings', array($this, 'ajax_export_mappings'));
        add_action('wp_ajax_import_coupon_mappings', array($this, 'ajax_import_mappings'));
    }
    
    public function add_admin_menu() {
        // Main menu
        add_menu_page(
            $this->plugin_name,
            __('Cupons Importer', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug,
            array($this, 'dashboard_page'),
            'dashicons-tickets-alt',
            30
        );
        
        // Dashboard submenu
        add_submenu_page(
            $this->menu_slug,
            __('Dashboard', '7k-coupons-importer'),
            __('Dashboard', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug,
            array($this, 'dashboard_page')
        );
        
        // Settings submenu
        add_submenu_page(
            $this->menu_slug,
            __('Configurações', '7k-coupons-importer'),
            __('Configurações', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug . '-settings',
            array($this, 'settings_page')
        );
        
        // Provider Settings submenu
        add_submenu_page(
            $this->menu_slug,
            __('Provedores', '7k-coupons-importer'),
            __('Provedores', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug . '-providers',
            array($this, 'provider_settings_page')
        );
        
        // Logs submenu
        add_submenu_page(
            $this->menu_slug,
            __('Logs', '7k-coupons-importer'),
            __('Logs', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug . '-logs',
            array($this, 'logs_page')
        );
    }
    
    public function register_settings() {
        register_setting('coupon_importer_settings', 'coupon_importer_settings', array($this, 'sanitize_settings'));
        register_setting('coupon_importer_provider_settings', 'coupon_importer_provider_settings', array($this, 'sanitize_provider_settings'));
    }
    
    public function sanitize_settings($input) {
        $sanitized = array();
        
        if (isset($input['import_limit'])) {
            $sanitized['import_limit'] = absint($input['import_limit']);
        }
        
        if (isset($input['email_notifications'])) {
            $sanitized['email_notifications'] = (bool) $input['email_notifications'];
        }
        
        if (isset($input['notification_email'])) {
            $sanitized['notification_email'] = sanitize_email($input['notification_email']);
        }
        
        if (isset($input['cron_schedule'])) {
            $sanitized['cron_schedule'] = sanitize_text_field($input['cron_schedule']);
        }
        
        if (isset($input['auto_cleanup_days'])) {
            $sanitized['auto_cleanup_days'] = absint($input['auto_cleanup_days']);
        }

        if (isset($input['ai_provider'])) {
            $sanitized['ai_provider'] = in_array($input['ai_provider'], array('openai','gemini'), true) ? $input['ai_provider'] : '';
        }
        if (isset($input['ai_model'])) {
            $sanitized['ai_model'] = sanitize_text_field($input['ai_model']);
        }
        if (isset($input['ai_api_key'])) {
            $sanitized['ai_api_key'] = sanitize_text_field($input['ai_api_key']);
        }

        return $sanitized;
    }
    
    public function sanitize_provider_settings($input) {
        $sanitized = array();
        
        foreach ($input as $provider_key => $provider_settings) {
            $sanitized[$provider_key] = array();
            
            foreach ($provider_settings as $key => $value) {
                switch ($key) {
                    case 'active':
                    case 'enable_cron':
                        $sanitized[$provider_key][$key] = (bool) $value;
                        break;
                    case 'import_limit':
                        $sanitized[$provider_key][$key] = absint($value);
                        break;
                    default:
                        $sanitized[$provider_key][$key] = sanitize_text_field($value);
                        break;
                }
            }
        }
        
        return $sanitized;
    }
    
    public function dashboard_page() {
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/pages/dashboard.php';
    }
    
    public function settings_page() {
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/pages/settings.php';
    }
    
    public function provider_settings_page() {
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/pages/provider-settings.php';
    }
    
    public function logs_page() {
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/pages/logs.php';
    }
    
    public function admin_notices() {
        // Check if plugin is properly configured
        $provider_manager = new \CouponImporter\ProviderManager();
        $active_providers = $provider_manager->get_active_providers();
        
        if (empty($active_providers)) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <?php _e('7K Coupons Importer: Nenhum provedor está ativo.', '7k-coupons-importer'); ?>
                    <a href="<?php echo admin_url('admin.php?page=' . $this->menu_slug . '-providers'); ?>">
                        <?php _e('Configure os provedores', '7k-coupons-importer'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
        
        // Check cron status
        $cron = new \CouponImporter\Cron();
        $cron_status = $cron->get_cron_status();
        
        if ($cron_status['status'] === 'overdue') {
            ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <?php echo esc_html($cron_status['message']); ?>
                    <a href="<?php echo admin_url('admin.php?page=' . $this->menu_slug . '-settings'); ?>">
                        <?php _e('Verificar configurações', '7k-coupons-importer'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }
    
    public function add_action_links($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=' . $this->menu_slug . '-settings') . '">' . __('Configurações', '7k-coupons-importer') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    public static function render_field($field, $name, $value = '', $provider_key = '') {
        $field_name = $provider_key ? "coupon_importer_provider_settings[{$provider_key}][{$name}]" : "provider_settings[{$name}]";
        $field_id = $provider_key ? "{$provider_key}_{$name}" : $name;
        
        echo '<tr>';
        echo '<th scope="row"><label for="' . esc_attr($field_id) . '">' . esc_html($field['label']) . '</label></th>';
        echo '<td>';
        
        switch ($field['type']) {
            case 'text':
            case 'email':
            case 'url':
                echo '<input type="' . esc_attr($field['type']) . '" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="regular-text" />';
                break;
                
            case 'password':
                echo '<input type="password" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="regular-text" />';
                break;
                
            case 'number':
                $min = isset($field['min']) ? $field['min'] : '';
                $max = isset($field['max']) ? $field['max'] : '';
                echo '<input type="number" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" min="' . esc_attr($min) . '" max="' . esc_attr($max) . '" class="small-text" />';
                break;
                
            case 'textarea':
                echo '<textarea id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" rows="3" cols="50" class="large-text">' . esc_textarea($value) . '</textarea>';
                break;
                
            case 'checkbox':
                echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="1" ' . checked($value, true, false) . ' />';
                break;
                
            case 'select':
                echo '<select id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '">';
                if (isset($field['options'])) {
                    foreach ($field['options'] as $option_value => $option_label) {
                        echo '<option value="' . esc_attr($option_value) . '" ' . selected($value, $option_value, false) . '>' . esc_html($option_label) . '</option>';
                    }
                }
                echo '</select>';
                break;
        }
        
        if (isset($field['description'])) {
            echo '<p class="description">' . esc_html($field['description']) . '</p>';
        }
        
        echo '</td>';
        echo '</tr>';
    }
    
    public static function render_status_badge($status) {
        $badges = array(
            'active' => '<span class="coupon-status-badge status-active">Ativo</span>',
            'inactive' => '<span class="coupon-status-badge status-inactive">Inativo</span>',
            'error' => '<span class="coupon-status-badge status-error">Erro</span>',
            'not_configured' => '<span class="coupon-status-badge status-not-configured">Não Configurado</span>',
            'not_found' => '<span class="coupon-status-badge status-not-found">Não Encontrado</span>',
        );
        
        return isset($badges[$status]) ? $badges[$status] : '<span class="coupon-status-badge status-unknown">Desconhecido</span>';
    }
    
    /**
     * AJAX: Exportar mapeamentos
     */
    public function ajax_export_mappings() {
        check_ajax_referer('coupon_mapper_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $mappings = \CouponImporter\CouponMapperHelper::export_mappings();
        wp_send_json_success($mappings);
    }
    
    /**
     * AJAX: Importar mapeamentos
     */
    public function ajax_import_mappings() {
        check_ajax_referer('coupon_mapper_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $data_json = sanitize_textarea_field($_POST['data']);
        $data = json_decode($data_json, true);
        
        if (!$data || !is_array($data)) {
            wp_send_json_error(__('Dados inválidos.', '7k-coupons-importer'));
        }
        
        $success = \CouponImporter\CouponMapperHelper::import_mappings($data);
        
        if ($success) {
            wp_send_json_success(__('Mapeamentos importados com sucesso!', '7k-coupons-importer'));
        } else {
            wp_send_json_error(__('Erro ao importar mapeamentos.', '7k-coupons-importer'));
        }
    }
}

// Inicializar classe de mapeamento administrativo
require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/class-mapper-admin-page.php';
$mapper_admin = new MapperAdminPage();