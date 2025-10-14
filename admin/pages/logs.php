<?php
/**
 * Logs Page
 * Display detailed logs and activity
 */

if (!defined('ABSPATH')) {
    exit;
}

$logger = new \CouponImporter\Logger();

// Handle filters
$provider_filter = isset($_GET['provider']) ? sanitize_text_field($_GET['provider']) : '';
$action_filter = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';
$date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : '';
$per_page = 50;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$offset = ($current_page - 1) * $per_page;

// Build filter args
$filter_args = array(
    'limit' => $per_page,
    'offset' => $offset,
    'order' => 'DESC'
);

if (!empty($provider_filter)) {
    $filter_args['provider'] = $provider_filter;
}

if (!empty($action_filter)) {
    $filter_args['action'] = $action_filter;
}

if (!empty($date_from)) {
    $filter_args['date_from'] = $date_from . ' 00:00:00';
}

if (!empty($date_to)) {
    $filter_args['date_to'] = $date_to . ' 23:59:59';
}

// Get logs
$logs = $logger->get_logs($filter_args);

// Get total count for pagination
$total_args = $filter_args;
unset($total_args['limit'], $total_args['offset']);
$total_logs = count($logger->get_logs($total_args));
$total_pages = ceil($total_logs / $per_page);

// Handle export
if (isset($_POST['export_logs']) && wp_verify_nonce($_POST['_wpnonce'], 'export_logs')) {
    $export_data = $logger->export_logs($filter_args);
    
    if ($export_data) {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="coupon-importer-logs-' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        foreach ($export_data as $row) {
            fputcsv($output, $row);
        }
        fclose($output);
        exit;
    }
}

// Get available providers and actions for filters
$provider_manager = new \CouponImporter\ProviderManager();
$providers = $provider_manager->get_providers();

$available_actions = array(
    'coupon_imported' => __('Cupom Importado', '7k-coupons-importer'),
    'duplicate_skipped' => __('Duplicado Ignorado', '7k-coupons-importer'),
    'expired_skipped' => __('Expirado Ignorado', '7k-coupons-importer'),
    'validation_error' => __('Erro de Validação', '7k-coupons-importer'),
    'create_error' => __('Erro de Criação', '7k-coupons-importer'),
    'cron_start' => __('Cron Iniciado', '7k-coupons-importer'),
    'cron_success' => __('Cron Sucesso', '7k-coupons-importer'),
    'cron_error' => __('Cron Erro', '7k-coupons-importer'),
    'api_request' => __('Requisição API', '7k-coupons-importer'),
    'api_error' => __('Erro API', '7k-coupons-importer'),
);
?>

<div class="wrap">
    <h1><?php _e('Logs - 7K Coupons Importer', '7k-coupons-importer'); ?></h1>
    
    <!-- Filters -->
    <div class="coupon-logs-filters">
        <form method="get" action="">
            <input type="hidden" name="page" value="<?php echo esc_attr($_GET['page']); ?>">
            
            <div class="filter-group">
                <label for="provider"><?php _e('Provedor', '7k-coupons-importer'); ?></label>
                <select name="provider" id="provider">
                    <option value=""><?php _e('Todos os provedores', '7k-coupons-importer'); ?></option>
                    <?php foreach ($providers as $key => $provider): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($provider_filter, $key); ?>>
                            <?php echo esc_html($provider->get_name()); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label for="action"><?php _e('Ação', '7k-coupons-importer'); ?></label>
                <select name="action" id="action">
                    <option value=""><?php _e('Todas as ações', '7k-coupons-importer'); ?></option>
                    <?php foreach ($available_actions as $key => $label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($action_filter, $key); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label for="date_from"><?php _e('Data Inicial', '7k-coupons-importer'); ?></label>
                <input type="date" name="date_from" id="date_from" value="<?php echo esc_attr($date_from); ?>">
            </div>
            
            <div class="filter-group">
                <label for="date_to"><?php _e('Data Final', '7k-coupons-importer'); ?></label>
                <input type="date" name="date_to" id="date_to" value="<?php echo esc_attr($date_to); ?>">
            </div>
            
            <div class="filter-group">
                <label>&nbsp;</label>
                <input type="submit" class="button" value="<?php _e('Filtrar', '7k-coupons-importer'); ?>">
                <a href="<?php echo admin_url('admin.php?page=coupon-importer-logs'); ?>" class="button"><?php _e('Limpar', '7k-coupons-importer'); ?></a>
            </div>
        </form>
    </div>
    
    <!-- Export Button -->
    <div class="coupon-section">
        <form method="post" style="display: inline;">
            <?php wp_nonce_field('export_logs'); ?>
            <input type="submit" name="export_logs" class="button" value="<?php _e('Exportar Logs (CSV)', '7k-coupons-importer'); ?>">
        </form>
        
        <span class="description" style="margin-left: 10px;">
            <?php printf(__('Mostrando %d de %d registros', '7k-coupons-importer'), count($logs), $total_logs); ?>
        </span>
    </div>
    
    <!-- Logs Table -->
    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th style="width: 150px;"><?php _e('Data/Hora', '7k-coupons-importer'); ?></th>
                <th style="width: 120px;"><?php _e('Provedor', '7k-coupons-importer'); ?></th>
                <th style="width: 150px;"><?php _e('Ação', '7k-coupons-importer'); ?></th>
                <th><?php _e('Mensagem', '7k-coupons-importer'); ?></th>
                <th style="width: 80px;"><?php _e('Dados', '7k-coupons-importer'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($logs)): ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td>
                            <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($log->created_at))); ?>
                        </td>
                        <td>
                            <strong><?php echo esc_html($log->provider); ?></strong>
                        </td>
                        <td>
                            <span class="coupon-log-action action-<?php echo esc_attr($log->action); ?>">
                                <?php echo isset($available_actions[$log->action]) ? esc_html($available_actions[$log->action]) : esc_html($log->action); ?>
                            </span>
                        </td>
                        <td>
                            <?php echo esc_html($log->message); ?>
                        </td>
                        <td>
                            <?php if (!empty($log->data)): ?>
                                <button type="button" class="button button-small coupon-view-data" data-log-id="<?php echo esc_attr($log->id); ?>">
                                    <?php _e('Ver', '7k-coupons-importer'); ?>
                                </button>
                            <?php else: ?>
                                <span class="description"><?php _e('N/A', '7k-coupons-importer'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    
                    <?php if (!empty($log->data)): ?>
                        <tr class="coupon-log-data" id="log-data-<?php echo esc_attr($log->id); ?>" style="display: none;">
                            <td colspan="5">
                                <div class="coupon-log-data-content">
                                    <strong><?php _e('Dados:', '7k-coupons-importer'); ?></strong>
                                    <pre><?php echo esc_html(wp_json_encode($log->data, JSON_PRETTY_PRINT)); ?></pre>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 40px;">
                        <?php _e('Nenhum log encontrado com os filtros aplicados.', '7k-coupons-importer'); ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div class="coupon-pagination">
            <?php
            $base_url = admin_url('admin.php?page=coupon-importer-logs');
            $query_args = array();
            
            if (!empty($provider_filter)) $query_args['provider'] = $provider_filter;
            if (!empty($action_filter)) $query_args['action'] = $action_filter;
            if (!empty($date_from)) $query_args['date_from'] = $date_from;
            if (!empty($date_to)) $query_args['date_to'] = $date_to;
            
            // Previous page
            if ($current_page > 1) {
                $prev_args = array_merge($query_args, array('paged' => $current_page - 1));
                echo '<a href="' . esc_url(add_query_arg($prev_args, $base_url)) . '" class="page-numbers">&laquo; ' . __('Anterior', '7k-coupons-importer') . '</a>';
            }
            
            // Page numbers
            $start_page = max(1, $current_page - 2);
            $end_page = min($total_pages, $current_page + 2);
            
            if ($start_page > 1) {
                $first_args = array_merge($query_args, array('paged' => 1));
                echo '<a href="' . esc_url(add_query_arg($first_args, $base_url)) . '" class="page-numbers">1</a>';
                if ($start_page > 2) {
                    echo '<span class="page-numbers dots">...</span>';
                }
            }
            
            for ($i = $start_page; $i <= $end_page; $i++) {
                if ($i == $current_page) {
                    echo '<span class="page-numbers current">' . $i . '</span>';
                } else {
                    $page_args = array_merge($query_args, array('paged' => $i));
                    echo '<a href="' . esc_url(add_query_arg($page_args, $base_url)) . '" class="page-numbers">' . $i . '</a>';
                }
            }
            
            if ($end_page < $total_pages) {
                if ($end_page < $total_pages - 1) {
                    echo '<span class="page-numbers dots">...</span>';
                }
                $last_args = array_merge($query_args, array('paged' => $total_pages));
                echo '<a href="' . esc_url(add_query_arg($last_args, $base_url)) . '" class="page-numbers">' . $total_pages . '</a>';
            }
            
            // Next page
            if ($current_page < $total_pages) {
                $next_args = array_merge($query_args, array('paged' => $current_page + 1));
                echo '<a href="' . esc_url(add_query_arg($next_args, $base_url)) . '" class="page-numbers">' . __('Próximo', '7k-coupons-importer') . ' &raquo;</a>';
            }
            ?>
        </div>
    <?php endif; ?>
    
    <!-- Error Summary -->
    <?php 
    $error_summary = $logger->get_error_summary(7);
    if (!empty($error_summary)): 
    ?>
        <div class="coupon-section">
            <h2><?php _e('Resumo de Erros (Últimos 7 dias)', '7k-coupons-importer'); ?></h2>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Provedor', '7k-coupons-importer'); ?></th>
                        <th><?php _e('Tipo de Erro', '7k-coupons-importer'); ?></th>
                        <th><?php _e('Mensagem', '7k-coupons-importer'); ?></th>
                        <th><?php _e('Ocorrências', '7k-coupons-importer'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($error_summary as $error): ?>
                        <tr>
                            <td><?php echo esc_html($error->provider); ?></td>
                            <td><?php echo isset($available_actions[$error->action]) ? esc_html($available_actions[$error->action]) : esc_html($error->action); ?></td>
                            <td><?php echo esc_html($error->message); ?></td>
                            <td><strong><?php echo number_format($error->count); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<style>
.coupon-log-action {
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
}

.action-coupon_imported { background: #d4edda; color: #155724; }
.action-duplicate_skipped { background: #fff3cd; color: #856404; }
.action-expired_skipped { background: #f8d7da; color: #721c24; }
.action-validation_error { background: #f5c6cb; color: #721c24; }
.action-create_error { background: #f5c6cb; color: #721c24; }
.action-cron_start { background: #d1ecf1; color: #0c5460; }
.action-cron_success { background: #d4edda; color: #155724; }
.action-cron_error { background: #f5c6cb; color: #721c24; }
.action-api_request { background: #e2e3e5; color: #383d41; }
.action-api_error { background: #f5c6cb; color: #721c24; }

.coupon-log-data-content {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 4px;
    margin: 10px 0;
}

.coupon-log-data-content pre {
    background: #fff;
    padding: 10px;
    border: 1px solid #dee2e6;
    border-radius: 3px;
    font-size: 12px;
    max-height: 200px;
    overflow-y: auto;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Toggle log data visibility
    $('.coupon-view-data').on('click', function() {
        var logId = $(this).data('log-id');
        var dataRow = $('#log-data-' + logId);
        
        if (dataRow.is(':visible')) {
            dataRow.hide();
            $(this).text('<?php _e('Ver', '7k-coupons-importer'); ?>');
        } else {
            dataRow.show();
            $(this).text('<?php _e('Ocultar', '7k-coupons-importer'); ?>');
        }
    });
});
</script>