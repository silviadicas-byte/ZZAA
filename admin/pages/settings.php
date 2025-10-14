<?php
/**
 * Settings Page
 * General plugin settings
 */

if (!defined('ABSPATH')) {
    exit;
}

$cron = new \CouponImporter\Cron();
$settings = get_option('coupon_importer_settings', array());

// Handle form submission
if (isset($_POST['submit']) && wp_verify_nonce($_POST['_wpnonce'], 'coupon_importer_settings')) {
    $new_settings = array(
        'import_limit' => absint($_POST['coupon_importer_settings']['import_limit']),
        'email_notifications' => isset($_POST['coupon_importer_settings']['email_notifications']),
        'notification_email' => sanitize_email($_POST['coupon_importer_settings']['notification_email']),
        'cron_schedule' => sanitize_text_field($_POST['coupon_importer_settings']['cron_schedule']),
        'auto_cleanup_days' => absint($_POST['coupon_importer_settings']['auto_cleanup_days']),
        'ai_provider' => isset($_POST['coupon_importer_settings']['ai_provider']) ? sanitize_text_field($_POST['coupon_importer_settings']['ai_provider']) : '',
        'ai_model' => isset($_POST['coupon_importer_settings']['ai_model']) ? sanitize_text_field($_POST['coupon_importer_settings']['ai_model']) : '',
        'ai_api_key' => isset($_POST['coupon_importer_settings']['ai_api_key']) ? sanitize_text_field($_POST['coupon_importer_settings']['ai_api_key']) : '',
    );
    
    update_option('coupon_importer_settings', $new_settings);
    
    // Update cron schedule
    $cron->update_schedule($new_settings['cron_schedule']);
    
    echo '<div class="notice notice-success"><p>' . __('Configurações salvas com sucesso!', '7k-coupons-importer') . '</p></div>';
    $settings = $new_settings;
}

// Handle manual cleanup
if (isset($_POST['manual_cleanup']) && wp_verify_nonce($_POST['_wpnonce'], 'manual_cleanup')) {
    $logger = new \CouponImporter\Logger();
    $days = absint($_POST['cleanup_days']);
    $deleted = $logger->clear_old_logs($days);
    
    echo '<div class="notice notice-success"><p>' . sprintf(__('%d registros de log foram removidos.', '7k-coupons-importer'), $deleted) . '</p></div>';
}

// Default values
$defaults = array(
    'import_limit' => 100,
    'email_notifications' => true,
    'notification_email' => get_option('admin_email'),
    'cron_schedule' => 'hourly',
    'auto_cleanup_days' => 90,
    'ai_provider' => '',
    'ai_model' => '',
    'ai_api_key' => '',
);

$settings = wp_parse_args($settings, $defaults);
$cron_status = $cron->get_cron_status();
$available_schedules = $cron->get_available_schedules();
?>

<div class="wrap">
    <h1><?php _e('Configurações - 7K Coupons Importer', '7k-coupons-importer'); ?></h1>
    
    <form method="post" action="">
        <?php wp_nonce_field('coupon_importer_settings'); ?>
        
        <table class="form-table">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="import_limit"><?php _e('Limite de Importação', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="import_limit" name="coupon_importer_settings[import_limit]" value="<?php echo esc_attr($settings['import_limit']); ?>" min="1" max="1000" class="small-text" />
                        <p class="description"><?php _e('Número máximo de cupons por importação (padrão para todos os provedores)', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="cron_schedule"><?php _e('Frequência de Importação', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <select id="cron_schedule" name="coupon_importer_settings[cron_schedule]">
                            <?php foreach ($available_schedules as $key => $label): ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php selected($settings['cron_schedule'], $key); ?>>
                                    <?php echo esc_html($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php _e('Frequência da importação automática via cron', '7k-coupons-importer'); ?></p>
                        
                        <div class="coupon-cron-status">
                            <strong><?php _e('Status atual:', '7k-coupons-importer'); ?></strong>
                            <span class="status-<?php echo esc_attr($cron_status['status']); ?>">
                                <?php echo esc_html($cron_status['message']); ?>
                            </span>
                        </div>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="email_notifications"><?php _e('Notificações por E-mail', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="checkbox" id="email_notifications" name="coupon_importer_settings[email_notifications]" value="1" <?php checked($settings['email_notifications']); ?> />
                        <label for="email_notifications"><?php _e('Enviar e-mail em caso de erro na importação', '7k-coupons-importer'); ?></label>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="notification_email"><?php _e('E-mail para Notificações', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="email" id="notification_email" name="coupon_importer_settings[notification_email]" value="<?php echo esc_attr($settings['notification_email']); ?>" class="regular-text" />
                        <p class="description"><?php _e('E-mail que receberá as notificações de erro', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="auto_cleanup_days"><?php _e('Limpeza Automática de Logs', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="auto_cleanup_days" name="coupon_importer_settings[auto_cleanup_days]" value="<?php echo esc_attr($settings['auto_cleanup_days']); ?>" min="7" max="365" class="small-text" />
                        <span><?php _e('dias', '7k-coupons-importer'); ?></span>
                        <p class="description"><?php _e('Logs mais antigos que este período serão removidos automaticamente', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ai_provider"><?php _e('Provedor de IA', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <select id="ai_provider" name="coupon_importer_settings[ai_provider]">
                            <option value="">—</option>
                            <option value="openai" <?php selected($settings['ai_provider'], 'openai'); ?>>OpenAI</option>
                            <option value="gemini" <?php selected($settings['ai_provider'], 'gemini'); ?>>Gemini</option>
                        </select>
                        <p class="description"><?php _e('Usado para reescrever títulos na Curadoria.', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ai_model"><?php _e('Modelo de IA', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="ai_model" name="coupon_importer_settings[ai_model]" value="<?php echo esc_attr($settings['ai_model']); ?>" class="regular-text" />
                        <p class="description"><?php _e('Ex.: gpt-4o-mini (OpenAI) ou gemini-1.5-flash (Gemini).', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ai_api_key"><?php _e('API Key da IA', '7k-coupons-importer'); ?></label>
                    </th>
                    <td>
                        <input type="password" id="ai_api_key" name="coupon_importer_settings[ai_api_key]" value="<?php echo esc_attr($settings['ai_api_key']); ?>" class="regular-text" autocomplete="off" />
                        <p class="description"><?php _e('Chave usada para chamadas à IA.', '7k-coupons-importer'); ?></p>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php submit_button(__('Salvar Configurações', '7k-coupons-importer')); ?>
    </form>
    
    <!-- System Information -->
    <div class="coupon-section">
        <h2><?php _e('Informações do Sistema', '7k-coupons-importer'); ?></h2>
        
        <?php 
        $system_info = $cron->get_system_cron_info();
        $wp_cron_status = $cron->is_wp_cron_working();
        ?>
        
        <table class="wp-list-table widefat fixed striped">
            <tbody>
                <tr>
                    <th><?php _e('WP-Cron Status', '7k-coupons-importer'); ?></th>
                    <td>
                        <span class="status-<?php echo $wp_cron_status['working'] ? 'active' : 'error'; ?>">
                            <?php echo esc_html($wp_cron_status['message']); ?>
                        </span>
                    </td>
                </tr>
                <tr>
                    <th><?php _e('WP-Cron Desabilitado', '7k-coupons-importer'); ?></th>
                    <td><?php echo $system_info['wp_cron_disabled'] ? __('Sim', '7k-coupons-importer') : __('Não', '7k-coupons-importer'); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Cron Alternativo', '7k-coupons-importer'); ?></th>
                    <td><?php echo $system_info['alternate_cron'] ? __('Sim', '7k-coupons-importer') : __('Não', '7k-coupons-importer'); ?></td>
                </tr>
                <tr>
                    <th><?php _e('URL do Cron', '7k-coupons-importer'); ?></th>
                    <td><code><?php echo esc_html($system_info['cron_url']); ?></code></td>
                </tr>
                <tr>
                    <th><?php _e('Hora do Servidor', '7k-coupons-importer'); ?></th>
                    <td><?php echo esc_html($system_info['server_time']); ?></td>
                </tr>
                <tr>
                    <th><?php _e('Timezone', '7k-coupons-importer'); ?></th>
                    <td><?php echo esc_html($system_info['timezone']); ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    
    <!-- Manual Cleanup -->
    <div class="coupon-section">
        <h2><?php _e('Limpeza Manual de Logs', '7k-coupons-importer'); ?></h2>
        <p><?php _e('Remove logs antigos para liberar espaço no banco de dados.', '7k-coupons-importer'); ?></p>
        
        <form method="post" action="" onsubmit="return confirm('<?php _e('Tem certeza que deseja remover os logs antigos?', '7k-coupons-importer'); ?>');">
            <?php wp_nonce_field('manual_cleanup'); ?>
            <table class="form-table">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="cleanup_days"><?php _e('Remover logs mais antigos que', '7k-coupons-importer'); ?></label>
                        </th>
                        <td>
                            <input type="number" id="cleanup_days" name="cleanup_days" value="90" min="7" max="365" class="small-text" />
                            <span><?php _e('dias', '7k-coupons-importer'); ?></span>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <?php submit_button(__('Limpar Logs', '7k-coupons-importer'), 'secondary', 'manual_cleanup'); ?>
        </form>
    </div>
    
    <!-- Test Cron -->
    <div class="coupon-section">
        <h2><?php _e('Teste de Cron', '7k-coupons-importer'); ?></h2>
        <p><?php _e('Teste se o WP-Cron está funcionando corretamente.', '7k-coupons-importer'); ?></p>
        
        <button type="button" id="test-cron" class="button"><?php _e('Testar Cron', '7k-coupons-importer'); ?></button>
        <div id="cron-test-result"></div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    $('#test-cron').on('click', function() {
        var button = $(this);
        var result = $('#cron-test-result');
        
        button.prop('disabled', true).text('<?php _e('Testando...', '7k-coupons-importer'); ?>');
        
        $.post(ajaxurl, {
            action: 'coupon_importer_test_cron',
            nonce: '<?php echo wp_create_nonce('test_cron'); ?>'
        }, function(response) {
            if (response.success) {
                result.html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
            } else {
                result.html('<div class="notice notice-error"><p>' + response.data.message + '</p></div>');
            }
        }).always(function() {
            button.prop('disabled', false).text('<?php _e('Testar Cron', '7k-coupons-importer'); ?>');
        });
    });
});
</script>
