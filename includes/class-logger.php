<?php
/**
 * Logger Class
 * Records detailed logs of imports, errors, duplicates
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class Logger {
    
    private $table_name;
    
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'coupon_importer_logs';
    }
    
    public function log($provider, $action, $message, $data = null) {
        global $wpdb;
        
        $log_data = array(
            'provider' => sanitize_text_field($provider),
            'action' => sanitize_text_field($action),
            'message' => sanitize_text_field($message),
            'data' => $data ? wp_json_encode($data) : null,
            'created_at' => current_time('mysql')
        );
        
        $result = $wpdb->insert($this->table_name, $log_data);
        
        if ($result === false) {
            error_log('Coupon Importer: Failed to insert log - ' . $wpdb->last_error);
        }
        
        // Also log to WordPress debug log if enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'Coupon Importer [%s][%s]: %s',
                $provider,
                $action,
                $message
            ));
        }
        
        return $result !== false;
    }
    
    public function get_logs($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'provider' => '',
            'action' => '',
            'limit' => 50,
            'offset' => 0,
            'order' => 'DESC',
            'date_from' => '',
            'date_to' => ''
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $where_conditions = array('1=1');
        $where_values = array();
        
        if (!empty($args['provider'])) {
            if (is_array($args['provider'])) {
                $placeholders = implode(',', array_fill(0, count($args['provider']), '%s'));
                $where_conditions[] = "provider IN ($placeholders)";
                $where_values = array_merge($where_values, $args['provider']);
            } else {
                $where_conditions[] = 'provider = %s';
                $where_values[] = $args['provider'];
            }
        }
        
        if (!empty($args['action'])) {
            if (is_array($args['action'])) {
                $placeholders = implode(',', array_fill(0, count($args['action']), '%s'));
                $where_conditions[] = "action IN ($placeholders)";
                $where_values = array_merge($where_values, $args['action']);
            } else {
                $where_conditions[] = 'action = %s';
                $where_values[] = $args['action'];
            }
        }
        
        if (!empty($args['date_from'])) {
            $where_conditions[] = 'created_at >= %s';
            $where_values[] = $args['date_from'];
        }
        
        if (!empty($args['date_to'])) {
            $where_conditions[] = 'created_at <= %s';
            $where_values[] = $args['date_to'];
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        $order = in_array(strtoupper($args['order']), array('ASC', 'DESC')) ? $args['order'] : 'DESC';
        
        $query = "SELECT * FROM {$this->table_name} WHERE {$where_clause} ORDER BY created_at {$order}";
        
        if ($args['limit'] > 0) {
            $query .= $wpdb->prepare(' LIMIT %d OFFSET %d', $args['limit'], $args['offset']);
        }
        
        if (!empty($where_values)) {
            $query = $wpdb->prepare($query, $where_values);
        }
        
        $results = $wpdb->get_results($query);
        
        // Decode JSON data
        foreach ($results as $result) {
            if (!empty($result->data)) {
                $result->data = json_decode($result->data, true);
            }
        }
        
        return $results;
    }
    
    public function get_import_stats($days = 30) {
        global $wpdb;
        
        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        // Get total imports by provider
        $imports_by_provider = $wpdb->get_results($wpdb->prepare("
            SELECT provider, COUNT(*) as count
            FROM {$this->table_name}
            WHERE action = 'coupon_imported' AND created_at >= %s
            GROUP BY provider
        ", $date_from));
        
        // Get errors by provider
        $errors_by_provider = $wpdb->get_results($wpdb->prepare("
            SELECT provider, COUNT(*) as count
            FROM {$this->table_name}
            WHERE action IN ('validation_error', 'create_error', 'cron_error') AND created_at >= %s
            GROUP BY provider
        ", $date_from));
        
        // Get daily stats
        $daily_stats = $wpdb->get_results($wpdb->prepare("
            SELECT DATE(created_at) as date, 
                   COUNT(CASE WHEN action = 'coupon_imported' THEN 1 END) as imported,
                   COUNT(CASE WHEN action = 'duplicate_skipped' THEN 1 END) as duplicates,
                   COUNT(CASE WHEN action = 'expired_skipped' THEN 1 END) as expired,
                   COUNT(CASE WHEN action IN ('validation_error', 'create_error') THEN 1 END) as errors
            FROM {$this->table_name}
            WHERE created_at >= %s
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ", $date_from));
        
        // Get recent activity
        $recent_activity = $this->get_logs(array(
            'limit' => 20,
            'order' => 'DESC'
        ));
        
        return array(
            'imports_by_provider' => $imports_by_provider,
            'errors_by_provider' => $errors_by_provider,
            'daily_stats' => $daily_stats,
            'recent_activity' => $recent_activity,
            'period_days' => $days
        );
    }
    
    public function get_provider_stats($provider, $days = 30) {
        global $wpdb;
        
        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $stats = $wpdb->get_row($wpdb->prepare("
            SELECT 
                COUNT(CASE WHEN action = 'coupon_imported' THEN 1 END) as imported,
                COUNT(CASE WHEN action = 'duplicate_skipped' THEN 1 END) as duplicates,
                COUNT(CASE WHEN action = 'expired_skipped' THEN 1 END) as expired,
                COUNT(CASE WHEN action IN ('validation_error', 'create_error') THEN 1 END) as errors,
                COUNT(CASE WHEN action = 'cron_success' THEN 1 END) as successful_runs,
                COUNT(CASE WHEN action = 'cron_error' THEN 1 END) as failed_runs
            FROM {$this->table_name}
            WHERE provider = %s AND created_at >= %s
        ", $provider, $date_from), ARRAY_A);
        
        return $stats ?: array(
            'imported' => 0,
            'duplicates' => 0,
            'expired' => 0,
            'errors' => 0,
            'successful_runs' => 0,
            'failed_runs' => 0
        );
    }
    
    public function clear_old_logs($days = 90) {
        global $wpdb;
        
        $date_threshold = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $deleted = $wpdb->query($wpdb->prepare("
            DELETE FROM {$this->table_name}
            WHERE created_at < %s
        ", $date_threshold));
        
        $this->log('system', 'cleanup', "Logs antigos removidos: {$deleted} registros");
        
        return $deleted;
    }
    
    public function export_logs($args = array()) {
        $logs = $this->get_logs($args);
        
        if (empty($logs)) {
            return false;
        }
        
        $csv_data = array();
        $csv_data[] = array('Data', 'Provedor', 'Ação', 'Mensagem', 'Dados');
        
        foreach ($logs as $log) {
            $csv_data[] = array(
                $log->created_at,
                $log->provider,
                $log->action,
                $log->message,
                $log->data ? wp_json_encode($log->data) : ''
            );
        }
        
        return $csv_data;
    }
    
    public function get_error_summary($days = 7) {
        global $wpdb;
        
        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $errors = $wpdb->get_results($wpdb->prepare("
            SELECT provider, action, message, COUNT(*) as count
            FROM {$this->table_name}
            WHERE action IN ('validation_error', 'create_error', 'cron_error') 
            AND created_at >= %s
            GROUP BY provider, action, message
            ORDER BY count DESC
        ", $date_from));
        
        return $errors;
    }
    
    public function log_error($provider, $message, $data = null) {
        return $this->log($provider, 'error', $message, $data);
    }

    public function log_api_request($provider, $endpoint, $response_code, $response_time = null, $error = null) {
        $data = array(
            'endpoint' => $endpoint,
            'response_code' => $response_code,
            'response_time' => $response_time,
        );

        if ($error) {
            $data['error'] = $error;
            $this->log($provider, 'api_error', "Erro na API: {$endpoint}", $data);
        } else {
            $this->log($provider, 'api_request', "Requisição API: {$endpoint}", $data);
        }
    }
    
    public function get_api_performance($provider, $days = 7) {
        global $wpdb;
        
        $date_from = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $performance = $wpdb->get_results($wpdb->prepare("
            SELECT 
                JSON_EXTRACT(data, '$.endpoint') as endpoint,
                AVG(CAST(JSON_EXTRACT(data, '$.response_time') AS DECIMAL(10,2))) as avg_response_time,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN action = 'api_error' THEN 1 END) as errors
            FROM {$this->table_name}
            WHERE provider = %s 
            AND action IN ('api_request', 'api_error')
            AND created_at >= %s
            AND JSON_EXTRACT(data, '$.response_time') IS NOT NULL
            GROUP BY JSON_EXTRACT(data, '$.endpoint')
        ", $provider, $date_from));
        
        return $performance;
    }
}