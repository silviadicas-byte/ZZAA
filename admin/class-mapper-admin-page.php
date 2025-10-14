<?php
/**
 * Mapper Admin Page Class
 * Interface administrativa para configurar mapeamentos de lojas e categorias
 */

namespace CouponImporter\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class MapperAdminPage {
    
    public function __construct() {
        add_action('wp_ajax_save_coupon_mappings', array($this, 'ajax_save_mappings'));
        add_action('wp_ajax_remove_coupon_mapping', array($this, 'ajax_remove_mapping'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Renderiza a seção de mapeamentos na página de provedores
     */
    public static function render_mapping_section() {
        $store_mappings = \CouponImporter\CouponMapperHelper::get_store_mappings();
        $category_mappings = \CouponImporter\CouponMapperHelper::get_category_mappings();
        ?>
        
        <div class="coupon-mapper-section">
            <h2><?php _e('Mapeamento de Lojas e Categorias', '7k-coupons-importer'); ?></h2>
            <p class="description">
                <?php _e('Configure como os nomes de lojas e categorias dos provedores devem ser convertidos para o WordPress. Isso permite padronizar nomes que vêm diferentes dos provedores.', '7k-coupons-importer'); ?>
            </p>
            
            <!-- Mapeamento de Lojas -->
            <div class="mapper-subsection">
                <h3><?php _e('Mapeamento de Lojas', '7k-coupons-importer'); ?></h3>
                <div class="mapper-table-container">
                    <table class="wp-list-table widefat fixed striped" id="store-mappings-table">
                        <thead>
                            <tr>
                                <th><?php _e('Nome do Provedor', '7k-coupons-importer'); ?></th>
                                <th><?php _e('Nome no WordPress', '7k-coupons-importer'); ?></th>
                                <th><?php _e('Ações', '7k-coupons-importer'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($store_mappings)) : ?>
                                <?php foreach ($store_mappings as $original => $mapped) : ?>
                                    <tr data-type="store" data-original="<?php echo esc_attr($original); ?>">
                                        <td>
                                            <input type="text" class="regular-text original-name" value="<?php echo esc_attr($original); ?>" readonly>
                                        </td>
                                        <td>
                                            <input type="text" class="regular-text mapped-name" value="<?php echo esc_attr($mapped); ?>">
                                        </td>
                                        <td>
                                            <button type="button" class="button save-mapping"><?php _e('Salvar', '7k-coupons-importer'); ?></button>
                                            <button type="button" class="button remove-mapping"><?php _e('Remover', '7k-coupons-importer'); ?></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr class="no-items">
                                    <td colspan="3"><?php _e('Nenhum mapeamento de loja configurado.', '7k-coupons-importer'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    
                    <div class="add-mapping-row">
                        <h4><?php _e('Adicionar Novo Mapeamento de Loja', '7k-coupons-importer'); ?></h4>
                        <table class="form-table">
                            <tr>
                                <td>
                                    <input type="text" id="new-store-original" class="regular-text" placeholder="<?php _e('Nome da loja no provedor', '7k-coupons-importer'); ?>">
                                </td>
                                <td>
                                    <input type="text" id="new-store-mapped" class="regular-text" placeholder="<?php _e('Nome desejado no WordPress', '7k-coupons-importer'); ?>">
                                </td>
                                <td>
                                    <button type="button" class="button button-primary" id="add-store-mapping"><?php _e('Adicionar', '7k-coupons-importer'); ?></button>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Mapeamento de Categorias -->
            <div class="mapper-subsection">
                <h3><?php _e('Mapeamento de Categorias', '7k-coupons-importer'); ?></h3>
                <div class="mapper-table-container">
                    <table class="wp-list-table widefat fixed striped" id="category-mappings-table">
                        <thead>
                            <tr>
                                <th><?php _e('Categoria do Provedor', '7k-coupons-importer'); ?></th>
                                <th><?php _e('Categoria no WordPress', '7k-coupons-importer'); ?></th>
                                <th><?php _e('Ações', '7k-coupons-importer'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($category_mappings)) : ?>
                                <?php foreach ($category_mappings as $original => $mapped) : ?>
                                    <tr data-type="category" data-original="<?php echo esc_attr($original); ?>">
                                        <td>
                                            <input type="text" class="regular-text original-name" value="<?php echo esc_attr($original); ?>" readonly>
                                        </td>
                                        <td>
                                            <input type="text" class="regular-text mapped-name" value="<?php echo esc_attr($mapped); ?>">
                                        </td>
                                        <td>
                                            <button type="button" class="button save-mapping"><?php _e('Salvar', '7k-coupons-importer'); ?></button>
                                            <button type="button" class="button remove-mapping"><?php _e('Remover', '7k-coupons-importer'); ?></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr class="no-items">
                                    <td colspan="3"><?php _e('Nenhum mapeamento de categoria configurado.', '7k-coupons-importer'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    
                    <div class="add-mapping-row">
                        <h4><?php _e('Adicionar Novo Mapeamento de Categoria', '7k-coupons-importer'); ?></h4>
                        <table class="form-table">
                            <tr>
                                <td>
                                    <input type="text" id="new-category-original" class="regular-text" placeholder="<?php _e('Categoria no provedor', '7k-coupons-importer'); ?>">
                                </td>
                                <td>
                                    <input type="text" id="new-category-mapped" class="regular-text" placeholder="<?php _e('Categoria desejada no WordPress', '7k-coupons-importer'); ?>">
                                </td>
                                <td>
                                    <button type="button" class="button button-primary" id="add-category-mapping"><?php _e('Adicionar', '7k-coupons-importer'); ?></button>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Estatísticas e Ações -->
            <div class="mapper-stats">
                <?php $stats = \CouponImporter\CouponMapperHelper::get_mapping_stats(); ?>
                <p>
                    <strong><?php _e('Estatísticas:', '7k-coupons-importer'); ?></strong>
                    <?php printf(__('%d mapeamentos de lojas, %d mapeamentos de categorias', '7k-coupons-importer'), $stats['store_mappings_count'], $stats['category_mappings_count']); ?>
                </p>
                
                <div class="mapper-actions">
                    <button type="button" class="button" id="export-mappings"><?php _e('Exportar Mapeamentos', '7k-coupons-importer'); ?></button>
                    <input type="file" id="import-mappings-file" accept=".json" style="display: none;">
                    <button type="button" class="button" id="import-mappings"><?php _e('Importar Mapeamentos', '7k-coupons-importer'); ?></button>
                </div>
            </div>
        </div>
        
        <style>
        .coupon-mapper-section {
            margin-top: 30px;
            padding: 20px;
            background: #fff;
            border: 1px solid #ccd0d4;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }
        .mapper-subsection {
            margin-bottom: 30px;
        }
        .mapper-table-container {
            margin-bottom: 20px;
        }
        .add-mapping-row {
            background: #f9f9f9;
            padding: 15px;
            border: 1px solid #ddd;
            margin-top: 10px;
        }
        .add-mapping-row h4 {
            margin-top: 0;
        }
        .add-mapping-row table {
            margin: 0;
        }
        .add-mapping-row td {
            padding: 5px 10px 5px 0;
        }
        .mapper-stats {
            background: #f0f0f1;
            padding: 15px;
            border-left: 4px solid #72aee6;
            margin-top: 20px;
        }
        .mapper-actions {
            margin-top: 10px;
        }
        .mapper-actions .button {
            margin-right: 10px;
        }
        </style>
        <?php
    }
    
    /**
     * Enfileira scripts necessários
     */
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'coupon-importer-providers') === false) {
            return;
        }
        
        // Enfileirar CSS
        wp_enqueue_style(
            'coupon-mapper-admin-css',
            COUPON_IMPORTER_PLUGIN_URL . 'admin/assets/css/mapper-admin.css',
            array(),
            '1.0.0'
        );
        
        // Enfileirar JavaScript
        wp_enqueue_script(
            'coupon-mapper-admin',
            COUPON_IMPORTER_PLUGIN_URL . 'admin/assets/js/mapper-admin.js',
            array('jquery'),
            '1.0.0',
            true
        );
        
        wp_localize_script('coupon-mapper-admin', 'couponMapperAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('coupon_mapper_nonce'),
            'strings' => array(
                'confirm_remove' => __('Tem certeza que deseja remover este mapeamento?', '7k-coupons-importer'),
                'saved' => __('Mapeamento salvo com sucesso!', '7k-coupons-importer'),
                'removed' => __('Mapeamento removido com sucesso!', '7k-coupons-importer'),
                'error' => __('Erro ao processar solicitação.', '7k-coupons-importer'),
                'fill_fields' => __('Preencha ambos os campos.', '7k-coupons-importer'),
                'exported' => __('Mapeamentos exportados com sucesso!', '7k-coupons-importer'),
                'imported' => __('Mapeamentos importados com sucesso!', '7k-coupons-importer'),
                'invalid_file' => __('Arquivo inválido.', '7k-coupons-importer')
            )
        ));
    }
    
    /**
     * AJAX: Salvar mapeamento
     */
    public function ajax_save_mappings() {
        check_ajax_referer('coupon_mapper_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $type = sanitize_text_field($_POST['type']);
        $original = sanitize_text_field($_POST['original']);
        $mapped = sanitize_text_field($_POST['mapped']);
        
        if (empty($original) || empty($mapped)) {
            wp_send_json_error(__('Campos obrigatórios não preenchidos.', '7k-coupons-importer'));
        }
        
        $success = false;
        
        if ($type === 'store') {
            $mappings = \CouponImporter\CouponMapperHelper::get_store_mappings();
            $mappings[$original] = $mapped;
            $success = \CouponImporter\CouponMapperHelper::save_store_mappings($mappings);
        } elseif ($type === 'category') {
            $mappings = \CouponImporter\CouponMapperHelper::get_category_mappings();
            $mappings[$original] = $mapped;
            $success = \CouponImporter\CouponMapperHelper::save_category_mappings($mappings);
        }
        
        if ($success) {
            wp_send_json_success(__('Mapeamento salvo com sucesso!', '7k-coupons-importer'));
        } else {
            wp_send_json_error(__('Erro ao salvar mapeamento.', '7k-coupons-importer'));
        }
    }
    
    /**
     * AJAX: Remover mapeamento
     */
    public function ajax_remove_mapping() {
        check_ajax_referer('coupon_mapper_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }
        
        $type = sanitize_text_field($_POST['type']);
        $original = sanitize_text_field($_POST['original']);
        
        $success = false;
        
        if ($type === 'store') {
            $success = \CouponImporter\CouponMapperHelper::remove_store_mapping($original);
        } elseif ($type === 'category') {
            $success = \CouponImporter\CouponMapperHelper::remove_category_mapping($original);
        }
        
        if ($success) {
            wp_send_json_success(__('Mapeamento removido com sucesso!', '7k-coupons-importer'));
        } else {
            wp_send_json_error(__('Erro ao remover mapeamento.', '7k-coupons-importer'));
        }
    }
}