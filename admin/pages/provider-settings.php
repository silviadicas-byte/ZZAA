<?php
if (!defined('ABSPATH')) {
    exit;
}

$provider_manager = new \CouponImporter\ProviderManager();
$providers = $provider_manager->get_providers();
$current_provider = isset($_GET['provider']) ? sanitize_text_field($_GET['provider']) : '';

$notice = '';

// Handle form submission (Salvar / Testar / Ativar / Desativar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $provider_key = sanitize_text_field($_POST['provider_key']);
    $action = sanitize_text_field($_POST['action'] ?? 'save');
    $settings = isset($_POST['provider_settings']) ? $_POST['provider_settings'] : array();

    // Sanitize settings
    $sanitized_settings = array();
    foreach ($settings as $key => $value) {
        if (is_array($value)) {
            $sanitized_settings[$key] = array_map('sanitize_text_field', $value);
        } else {
            $sanitized_settings[$key] = sanitize_text_field($value);
        }
    }

    switch ($action) {
        case 'save':
            if ($provider_manager->update_provider_settings($provider_key, $sanitized_settings)) {
                $notice = '<div class="notice notice-success"><p>' . __('Configurações salvas com sucesso!', '7k-coupons-importer') . '</p></div>';
            } else {
                $notice = '<div class="notice notice-error"><p>' . __('Erro ao salvar configurações.', '7k-coupons-importer') . '</p></div>';
            }
            break;

        case 'test':
            if ($provider_manager->validate_provider_credentials($provider_key, $sanitized_settings)) {
                $notice = '<div class="notice notice-success"><p>' . __('Conexão testada com sucesso!', '7k-coupons-importer') . '</p></div>';
            } else {
                $notice = '<div class="notice notice-error"><p>' . __('Falha no teste de conexão. Verifique suas credenciais.', '7k-coupons-importer') . '</p></div>';
            }
            break;

        case 'activate':
            $provider_manager->activate_provider($provider_key);
            $notice = '<div class="notice notice-success"><p>' . __('Provedor ativado com sucesso!', '7k-coupons-importer') . '</p></div>';
            break;

        case 'deactivate':
            $provider_manager->deactivate_provider($provider_key);
            $notice = '<div class="notice notice-success"><p>' . __('Provedor desativado com sucesso!', '7k-coupons-importer') . '</p></div>';
            break;
    }
}

$provider_status = $provider_manager->get_all_provider_status();
?>

<div class="wrap">
    <h1><?php _e('Configurações de Provedores - 7K Coupons Importer', '7k-coupons-importer'); ?></h1>

    <?php echo $notice; ?>

    <?php if (empty($current_provider)) : ?>
        <!-- Lista de provedores -->
        <div class="coupon-providers-grid">
            <?php foreach ($providers as $key => $provider) :
                $status = $provider_status[$key];
            ?>
                <div class="coupon-provider-card">
                    <div class="provider-header">
                        <h3><?php echo esc_html($provider->get_name()); ?></h3>
                        <?php echo \CouponImporter\Admin\Admin::render_status_badge($status['status']); ?>
                    </div>
                    <div class="provider-actions">
                        <a href="<?php echo admin_url('admin.php?page=coupon-importer-providers&provider=' . $key); ?>" class="button button-primary">
                            <?php _e('Configurar', '7k-coupons-importer'); ?>
                        </a>
                        <form method="post" style="display:inline;">
                            <?php wp_nonce_field('provider_settings'); ?>
                            <input type="hidden" name="provider_key" value="<?php echo esc_attr($key); ?>">
                            <input type="hidden" name="action" value="<?php echo $provider_manager->is_provider_active($key) ? 'deactivate' : 'activate'; ?>">
                            <input type="submit" class="button" value="<?php echo $provider_manager->is_provider_active($key) ? __('Desativar', '7k-coupons-importer') : __('Ativar', '7k-coupons-importer'); ?>">
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else : ?>
        <!-- Configuração do provedor individual -->
        <?php
        $provider = $provider_manager->get_provider($current_provider);
        if (!$provider) {
            echo '<div class="notice notice-error"><p>' . __('Provedor não encontrado.', '7k-coupons-importer') . '</p></div>';
            return;
        }
        $settings = $provider_manager->get_provider_settings($current_provider);
        $fields = $provider->get_settings_fields();
        ?>

        <form method="post" action="">
            <?php wp_nonce_field('provider_settings'); ?>
            <input type="hidden" name="provider_key" value="<?php echo esc_attr($current_provider); ?>">

            <table class="form-table">
                <tbody>
                    <?php foreach ($fields as $field_name => $field) :
                        $value = $settings[$field_name] ?? ($field['default'] ?? '');
                        \CouponImporter\Admin\Admin::render_field($field, $field_name, $value, '');
                    endforeach; ?>
                </tbody>
            </table>

            <p class="submit">
                <button type="submit" name="action" value="save" class="button button-primary"><?php _e('Salvar Configurações', '7k-coupons-importer'); ?></button>
                <button type="submit" name="action" value="test" class="button"><?php _e('Testar Conexão', '7k-coupons-importer'); ?></button>
                <button type="submit" name="action" value="<?php echo $provider_manager->is_provider_active($current_provider) ? 'deactivate' : 'activate'; ?>" class="button button-secondary">
                    <?php echo $provider_manager->is_provider_active($current_provider) ? __('Desativar Provedor', '7k-coupons-importer') : __('Ativar Provedor', '7k-coupons-importer'); ?>
                </button>
            </p>
        </form>
        
        <!-- Seção de Mapeamento de Lojas e Categorias -->
        <?php \CouponImporter\Admin\MapperAdminPage::render_mapping_section(); ?>
        
    <?php endif; ?>
</div>