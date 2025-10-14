<?php
/**
 * Main Plugin Class
 * Initializes the plugin, registers hooks and filters
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin {
    
    private static $instance = null;
    private $provider_manager;
    private $importer;
    private $cron;
    private $logger;
    private $admin;
    private $queue;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init();
    }
    
    private function init() {
        // Load dependencies
        $this->load_dependencies();
        
        // Initialize components
        $this->provider_manager = new ProviderManager();
        $this->importer = new Importer();
        $this->cron = new Cron();
        $this->logger = new Logger();
        $this->queue = new CouponQueue();

        // Initialize admin if in admin area
        if (is_admin()) {
            require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/class-admin.php';
            require_once COUPON_IMPORTER_PLUGIN_DIR . 'admin/class-imported-coupons-admin.php';
            $this->admin = new \CouponImporter\Admin\Admin();
            new \CouponImporter\Admin\ImportedCouponsAdmin();
        }
        
        // Register hooks
        $this->register_hooks();
    }
    
    private function load_dependencies() {
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-provider-manager.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-importer.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-cron.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-logger.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-coupon-queue.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-aihelper.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-couponis-mapper.php';
        require_once COUPON_IMPORTER_PLUGIN_DIR . 'includes/class-couponis-diagnostic.php';
    }
    
    private function register_hooks() {
        // Plugin activation/deactivation
        add_action('init', array($this, 'register_post_types'));
        add_action('init', array($this, 'register_taxonomies'));
        
        // Enqueue scripts and styles
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        
        // Register shortcodes
        add_shortcode('coupon_list', array($this, 'coupon_list_shortcode'));
        
        // AJAX hooks
        add_action('wp_ajax_import_coupons', array($this, 'ajax_import_coupons'));
        add_action('wp_ajax_get_import_stats', array($this, 'ajax_get_import_stats'));
        add_action('wp_ajax_rewrite_titles_ai', array($this, 'ajax_rewrite_titles_ai'));
        add_action('wp_ajax_rewrite_descriptions_ai', array($this, 'ajax_rewrite_descriptions_ai'));
        add_action('wp_ajax_convert_to_couponis', array($this, 'ajax_convert_to_couponis'));
        add_action('wp_ajax_get_conversion_stats', array($this, 'ajax_get_conversion_stats'));
        add_action('wp_ajax_fix_existing_coupons', array($this, 'ajax_fix_existing_coupons'));
        add_action('wp_ajax_debug_coupon_mapping', array($this, 'ajax_debug_coupon_mapping'));
        add_action('wp_ajax_reconvert_problematic_coupons', array($this, 'ajax_reconvert_problematic_coupons'));
        add_action('wp_ajax_diagnostic_check_coupon', array($this, 'ajax_diagnostic_check_coupon'));
        add_action('wp_ajax_diagnostic_compare_coupons', array($this, 'ajax_diagnostic_compare_coupons'));
        
        // Cron hooks
        add_action('coupon_importer_cron_hook', array($this->importer, 'run_scheduled_import'));
        add_action('coupon_importer_publish_queue', array($this->queue, 'publish_approved'));
    }
    
    public function register_post_types() {
        $labels = array(
            'name' => __('Cupons Importados', '7k-coupons-importer'),
            'singular_name' => __('Cupom Importado', '7k-coupons-importer'),
            'menu_name' => __('Cupons Importados', '7k-coupons-importer'),
            'add_new' => __('Adicionar Novo', '7k-coupons-importer'),
            'add_new_item' => __('Adicionar Novo Cupom', '7k-coupons-importer'),
            'edit_item' => __('Editar Cupom', '7k-coupons-importer'),
            'new_item' => __('Novo Cupom', '7k-coupons-importer'),
            'view_item' => __('Ver Cupom', '7k-coupons-importer'),
            'search_items' => __('Buscar Cupons', '7k-coupons-importer'),
            'not_found' => __('Nenhum cupom encontrado', '7k-coupons-importer'),
        );
        
        $args = array(
            'labels' => $labels,
            'public' => true,
            'publicly_queryable' => true,
            'show_ui' => true,
            'show_in_menu' => false,
            'query_var' => true,
            'rewrite' => array('slug' => 'imported-coupon'),
            'capability_type' => 'post',
            'has_archive' => true,
            'hierarchical' => false,
            'menu_position' => null,
            'supports' => array('title', 'editor', 'thumbnail', 'excerpt'),
            'show_in_rest' => true,
        );
        
        register_post_type('imported_coupon', $args);
        
        // Register meta fields
        register_post_meta('imported_coupon', 'imported_coupon_link', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_code', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_discount', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_expiration', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_start_date', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_advertiser', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_provider', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
        
        register_post_meta('imported_coupon', 'imported_coupon_external_id', array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ));
    }
    
    public function register_taxonomies() {
        // Provider taxonomy
        register_taxonomy('imported_coupon_provider', 'imported_coupon', array(
            'hierarchical' => false,
            'labels' => array(
                'name' => __('Provedores de Importação', '7k-coupons-importer'),
                'singular_name' => __('Provedor de Importação', '7k-coupons-importer'),
            ),
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => array('slug' => 'imported-provider'),
            'show_in_rest' => true,
        ));
        
        // Category taxonomy
        register_taxonomy('imported_coupon_category', 'imported_coupon', array(
            'hierarchical' => true,
            'labels' => array(
                'name' => __('Categorias de Importação', '7k-coupons-importer'),
                'singular_name' => __('Categoria de Importação', '7k-coupons-importer'),
            ),
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => array('slug' => 'imported-category'),
            'show_in_rest' => true,
        ));
        
        // Tags taxonomy
        register_taxonomy('imported_coupon_tags', 'imported_coupon', array(
            'hierarchical' => false,
            'labels' => array(
                'name' => __('Tags de Importação', '7k-coupons-importer'),
                'singular_name' => __('Tag de Importação', '7k-coupons-importer'),
            ),
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => array('slug' => 'imported-tag'),
            'show_in_rest' => true,
        ));
    }
    
    public function enqueue_frontend_assets() {
        wp_enqueue_style(
            'coupon-importer-frontend',
            COUPON_IMPORTER_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            COUPON_IMPORTER_VERSION
        );
        
        wp_enqueue_script(
            'coupon-importer-frontend',
            COUPON_IMPORTER_PLUGIN_URL . 'assets/js/frontend.js',
            array('jquery'),
            COUPON_IMPORTER_VERSION,
            true
        );
    }
    
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'coupon-importer') === false) {
            return;
        }
        
        wp_enqueue_style(
            'coupon-importer-admin',
            COUPON_IMPORTER_PLUGIN_URL . 'admin/assets/css/admin.css',
            array(),
            COUPON_IMPORTER_VERSION
        );
        
        wp_enqueue_script(
            'coupon-importer-admin',
            COUPON_IMPORTER_PLUGIN_URL . 'admin/assets/js/admin.js',
            array('jquery'),
            COUPON_IMPORTER_VERSION,
            true
        );
        
        wp_localize_script('coupon-importer-admin', 'couponImporter', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('coupon_importer_nonce'),
        ));
    }
    
    public function coupon_list_shortcode($atts) {
        $atts = shortcode_atts(array(
            'limit' => 10,
            'provider' => '',
            'category' => '',
            'show_expired' => 'no',
        ), $atts);
        
        $args = array(
            'post_type' => 'imported_coupon',
            'posts_per_page' => intval($atts['limit']),
            'post_status' => 'publish',
        );
        
        if (!empty($atts['provider'])) {
            $args['tax_query'][] = array(
                'taxonomy' => 'imported_coupon_provider',
                'field' => 'slug',
                'terms' => $atts['provider'],
            );
        }
        
        if (!empty($atts['category'])) {
            $args['tax_query'][] = array(
                'taxonomy' => 'imported_coupon_category',
                'field' => 'slug',
                'terms' => $atts['category'],
            );
        }
        
        if ($atts['show_expired'] === 'no') {
            $args['meta_query'][] = array(
                'key' => 'imported_coupon_expiration',
                'value' => current_time('Y-m-d'),
                'compare' => '>=',
                'type' => 'DATE',
            );
        }
        
        $coupons = new \WP_Query($args);
        
        ob_start();
        if ($coupons->have_posts()) {
            echo '<div class="imported-coupon-list">';
            while ($coupons->have_posts()) {
                $coupons->the_post();
                $this->render_coupon_item(get_the_ID());
            }
            echo '</div>';
            wp_reset_postdata();
        } else {
            echo '<p>' . __('Nenhum cupom encontrado.', '7k-coupons-importer') . '</p>';
        }
        
        return ob_get_clean();
    }
    
    private function render_coupon_item($coupon_id) {
        $link = get_post_meta($coupon_id, 'imported_coupon_link', true);
        $code = get_post_meta($coupon_id, 'imported_coupon_code', true);
        $discount = get_post_meta($coupon_id, 'imported_coupon_discount', true);
        $expiration = get_post_meta($coupon_id, 'imported_coupon_expiration', true);
        $advertiser = get_post_meta($coupon_id, 'imported_coupon_advertiser', true);
        
        ?>
        <div class="imported-coupon-item">
            <div class="imported-coupon-content">
                <h3 class="imported-coupon-title"><?php echo get_the_title($coupon_id); ?></h3>
                <div class="imported-coupon-excerpt"><?php echo get_the_excerpt($coupon_id); ?></div>
                <?php if ($advertiser): ?>
                    <div class="imported-coupon-advertiser">Loja: <?php echo esc_html($advertiser); ?></div>
                <?php endif; ?>
                <?php if ($code): ?>
                    <div class="imported-coupon-code">Código: <strong><?php echo esc_html($code); ?></strong></div>
                <?php endif; ?>
                <?php if ($discount): ?>
                    <div class="imported-coupon-discount"><?php echo esc_html($discount); ?></div>
                <?php endif; ?>
                <?php if ($expiration): ?>
                    <div class="imported-coupon-expiration">Expira em: <?php echo esc_html(date('d/m/Y', strtotime($expiration))); ?></div>
                <?php endif; ?>
                <a href="<?php echo esc_url($link); ?>" target="_blank" class="imported-coupon-link">Ver Oferta</a>
            </div>
        </div>
        <?php
    }
    
    public function ajax_import_coupons() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $provider = sanitize_text_field($_POST['provider']);
        $result = $this->importer->import_from_provider($provider);
        
        wp_send_json($result);
    }
    
    public function ajax_get_import_stats() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $stats = $this->logger->get_import_stats();
        wp_send_json($stats);
    }
    
    public function ajax_rewrite_titles_ai() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $coupon_ids = isset($_POST['coupon_ids']) ? array_map('intval', $_POST['coupon_ids']) : array();
        
        if (empty($coupon_ids)) {
            wp_send_json_error(__('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }
        
        $ai_helper = new AIHelper();
        $result = $ai_helper->rewrite_coupon_titles($coupon_ids);
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result['message']);
        }
    }
    
    public function ajax_rewrite_descriptions_ai() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $coupon_ids = isset($_POST['coupon_ids']) ? array_map('intval', $_POST['coupon_ids']) : array();
        
        if (empty($coupon_ids)) {
            wp_send_json_error(__('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }
        
        $ai_helper = new AIHelper();
        $result = $ai_helper->rewrite_coupon_descriptions($coupon_ids);
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result['message']);
        }
    }
    
    public function ajax_convert_to_couponis() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $coupon_ids = isset($_POST['coupon_ids']) ? array_map('intval', $_POST['coupon_ids']) : array();
        
        if (empty($coupon_ids)) {
            wp_send_json_error(__('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }
        
        $mapper = new CouponisMapper();
        $result = $mapper->convert_imported_coupons($coupon_ids);
        
        wp_send_json_success($result);
    }
    
    public function ajax_get_conversion_stats() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $mapper = new CouponisMapper();
        $stats = $mapper->get_conversion_stats();
        
        wp_send_json_success($stats);
    }
    
    public function ajax_fix_existing_coupons() {
        // Verificar nonce e permissões
        if (!wp_verify_nonce($_POST['nonce'], 'coupon_importer_nonce') || !current_user_can('manage_options')) {
            wp_die('Acesso negado');
        }
        
        $mapper = new CouponisMapper();
        $result = $mapper->fix_existing_coupons();
        
        wp_send_json_success($result);
    }
    
    public function ajax_debug_coupon_mapping() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $imported_id = isset($_POST['imported_id']) ? intval($_POST['imported_id']) : 0;
        
        if (empty($imported_id)) {
            wp_send_json_error(__('ID do cupom importado não fornecido.', '7k-coupons-importer'));
        }
        
        $mapper = new CouponisMapper();
        $debug_info = $mapper->debug_coupon_mapping($imported_id);
        
        if (isset($debug_info['error'])) {
            wp_send_json_error($debug_info['error']);
        } else {
            wp_send_json_success($debug_info);
        }
    }
    
    public function ajax_reconvert_problematic_coupons() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }

        $force_reconvert = isset($_POST['force_reconvert']) ? (bool)$_POST['force_reconvert'] : false;

        $mapper = new CouponisMapper();
        $result = $mapper->reconvert_problematic_coupons($force_reconvert);

        wp_send_json_success($result);
    }

    public function ajax_diagnostic_check_coupon() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }

        $coupon_id = isset($_POST['coupon_id']) ? intval($_POST['coupon_id']) : 0;

        if (empty($coupon_id)) {
            wp_send_json_error(__('ID do cupom não fornecido.', '7k-coupons-importer'));
        }

        $report = CouponisDiagnostic::check_coupon_meta($coupon_id);

        if (isset($report['error'])) {
            wp_send_json_error($report['error']);
        } else {
            wp_send_json_success($report);
        }
    }

    public function ajax_diagnostic_compare_coupons() {
        check_ajax_referer('coupon_importer_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }

        $imported_id = isset($_POST['imported_id']) ? intval($_POST['imported_id']) : 0;

        if (empty($imported_id)) {
            wp_send_json_error(__('ID do cupom importado não fornecido.', '7k-coupons-importer'));
        }

        $comparison = CouponisDiagnostic::compare_imported_to_couponis($imported_id);

        if (isset($comparison['error'])) {
            wp_send_json_error($comparison['error']);
        } else {
            wp_send_json_success($comparison);
        }
    }
    
    public static function activate() {
        // Create database tables
        self::create_tables();
        
        // Set default options
        add_option('coupon_importer_version', COUPON_IMPORTER_VERSION);
        add_option('coupon_importer_settings', array(
            'import_limit' => 100,
            'email_notifications' => true,
            'notification_email' => get_option('admin_email'),
        ));
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    public static function deactivate() {
        // Clear scheduled cron jobs
        wp_clear_scheduled_hook('coupon_importer_cron_hook');
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    private static function create_tables() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'coupon_importer_logs';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            provider varchar(50) NOT NULL,
            action varchar(50) NOT NULL,
            message text NOT NULL,
            data longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY provider (provider),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
}