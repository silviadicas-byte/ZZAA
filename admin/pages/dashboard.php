<?php
/**
 * Dashboard Page
 * Displays logs, metrics and statistics
 */

if (!defined('ABSPATH')) {
    exit;
}

$logger = new \CouponImporter\Logger();
$provider_manager = new \CouponImporter\ProviderManager();
$cron = new \CouponImporter\Cron();

// Get statistics
$stats = $logger->get_import_stats(30);
$provider_status = $provider_manager->get_all_provider_status();
$cron_status = $cron->get_cron_status();

// Handle manual import
if (isset($_POST['manual_import']) && wp_verify_nonce($_POST['_wpnonce'], 'manual_import')) {
    $provider_key = sanitize_text_field($_POST['provider']);
    $result = $provider_manager->import_from_provider($provider_key);
    
    if ($result['success']) {
        echo '<div class="notice notice-success"><p>Importação concluída: ' . $result['imported'] . ' importados, ' . $result['skipped'] . ' ignorados, ' . $result['errors'] . ' erros.</p></div>';
    } else {
        echo '<div class="notice notice-error"><p>Erro na importação: ' . esc_html($result['message']) . '</p></div>';
    }
}
?>

<div class="wrap">
    <h1><?php _e('Dashboard - 7K Coupons Importer', '7k-coupons-importer'); ?></h1>
    
    <!-- Status Cards -->
    <div class="coupon-dashboard-cards">
        <div class="coupon-card">
            <h3><?php _e('Total de Cupons', '7k-coupons-importer'); ?></h3>
            <div class="coupon-card-number">
                <?php 
                $total_coupons = wp_count_posts('coupon');
                echo number_format($total_coupons->publish);
                ?>
            </div>
        </div>
        
        <div class="coupon-card">
            <h3><?php _e('Importados (30 dias)', '7k-coupons-importer'); ?></h3>
            <div class="coupon-card-number">
                <?php 
                $imported_count = 0;
                foreach ($stats['imports_by_provider'] as $provider_stat) {
                    $imported_count += $provider_stat->count;
                }
                echo number_format($imported_count);
                ?>
            </div>
        </div>
        
        <div class="coupon-card">
            <h3><?php _e('Provedores Ativos', '7k-coupons-importer'); ?></h3>
            <div class="coupon-card-number">
                <?php 
                $active_count = 0;
                foreach ($provider_status as $status) {
                    if ($status['status'] === 'active') $active_count++;
                }
                echo $active_count;
                ?>
            </div>
        </div>
        
        <div class="coupon-card">
            <h3><?php _e('Status do Cron', '7k-coupons-importer'); ?></h3>
            <div class="coupon-card-status <?php echo esc_attr($cron_status['status']); ?>">
                <?php echo esc_html($cron_status['message']); ?>
            </div>
        </div>
    </div>
    
    <!-- Provider Status -->
    <div class="coupon-section">
        <h2><?php _e('Status dos Provedores', '7k-coupons-importer'); ?></h2>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Provedor', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Status', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Importados (30d)', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Erros (30d)', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Ações', '7k-coupons-importer'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($provider_status as $key => $status): ?>
                    <?php 
                    $provider_stats = $logger->get_provider_stats($key, 30);
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($status['name']); ?></strong></td>
                        <td><?php echo \CouponImporter\Admin\Admin::render_status_badge($status['status']); ?></td>
                        <td><?php echo number_format($provider_stats['imported']); ?></td>
                        <td><?php echo number_format($provider_stats['errors']); ?></td>
                        <td>
                            <?php if ($status['status'] === 'active'): ?>
                                <form method="post" style="display: inline;">
                                    <?php wp_nonce_field('manual_import'); ?>
                                    <input type="hidden" name="provider" value="<?php echo esc_attr($key); ?>">
                                    <input type="submit" name="manual_import" class="button button-small" value="<?php _e('Importar Agora', '7k-coupons-importer'); ?>">
                                </form>
                            <?php endif; ?>
                            <a href="<?php echo admin_url('admin.php?page=coupon-importer-providers&provider=' . $key); ?>" class="button button-small"><?php _e('Configurar', '7k-coupons-importer'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Daily Statistics Chart -->
    <div class="coupon-section">
        <h2><?php _e('Estatísticas Diárias (Últimos 30 dias)', '7k-coupons-importer'); ?></h2>
        <div class="coupon-chart-container">
            <canvas id="dailyStatsChart" width="400" height="200"></canvas>
        </div>
    </div>
    
    <!-- Recent Activity -->
    <div class="coupon-section">
        <h2><?php _e('Atividade Recente', '7k-coupons-importer'); ?></h2>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Data', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Provedor', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Ação', '7k-coupons-importer'); ?></th>
                    <th><?php _e('Mensagem', '7k-coupons-importer'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($stats['recent_activity'])): ?>
                    <?php foreach ($stats['recent_activity'] as $activity): ?>
                        <tr>
                            <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($activity->created_at))); ?></td>
                            <td><?php echo esc_html($activity->provider); ?></td>
                            <td><?php echo esc_html($activity->action); ?></td>
                            <td><?php echo esc_html($activity->message); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4"><?php _e('Nenhuma atividade recente encontrada.', '7k-coupons-importer'); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Quick Actions -->
    <div class="coupon-section">
        <h2><?php _e('Ações Rápidas', '7k-coupons-importer'); ?></h2>
        <div class="coupon-quick-actions">
            <a href="<?php echo admin_url('admin.php?page=coupon-importer-providers'); ?>" class="button button-primary"><?php _e('Configurar Provedores', '7k-coupons-importer'); ?></a>
            <a href="<?php echo admin_url('admin.php?page=coupon-importer-settings'); ?>" class="button"><?php _e('Configurações Gerais', '7k-coupons-importer'); ?></a>
            <a href="<?php echo admin_url('admin.php?page=coupon-importer-logs'); ?>" class="button"><?php _e('Ver Logs Completos', '7k-coupons-importer'); ?></a>
            <a href="<?php echo admin_url('edit.php?post_type=coupon'); ?>" class="button"><?php _e('Gerenciar Cupons', '7k-coupons-importer'); ?></a>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    // Chart data
    var dailyStats = <?php echo wp_json_encode($stats['daily_stats']); ?>;
    
    if (dailyStats.length > 0 && typeof Chart !== 'undefined') {
        var ctx = document.getElementById('dailyStatsChart').getContext('2d');
        var chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: dailyStats.map(function(item) { return item.date; }),
                datasets: [{
                    label: 'Importados',
                    data: dailyStats.map(function(item) { return item.imported; }),
                    borderColor: 'rgb(75, 192, 192)',
                    tension: 0.1
                }, {
                    label: 'Erros',
                    data: dailyStats.map(function(item) { return item.errors; }),
                    borderColor: 'rgb(255, 99, 132)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
});
</script>