<?php
/**
 * Cron Class
 * Manages automatic scheduling, configurable frequency per provider
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class Cron {
    
    private $hook_name = 'coupon_importer_cron_hook';
    private $publish_hook = 'coupon_importer_publish_queue';
    
    public function __construct() {
        add_action('init', array($this, 'schedule_events'));
        add_filter('cron_schedules', array($this, 'add_custom_schedules'));
    }
    
    public function add_custom_schedules($schedules) {
        // Add custom intervals
        $schedules['every_15_minutes'] = array(
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => __('A cada 15 minutos', '7k-coupons-importer')
        );
        
        $schedules['every_30_minutes'] = array(
            'interval' => 30 * MINUTE_IN_SECONDS,
            'display' => __('A cada 30 minutos', '7k-coupons-importer')
        );
        
        $schedules['every_2_hours'] = array(
            'interval' => 2 * HOUR_IN_SECONDS,
            'display' => __('A cada 2 horas', '7k-coupons-importer')
        );
        
        $schedules['every_4_hours'] = array(
            'interval' => 4 * HOUR_IN_SECONDS,
            'display' => __('A cada 4 horas', '7k-coupons-importer')
        );
        
        $schedules['every_6_hours'] = array(
            'interval' => 6 * HOUR_IN_SECONDS,
            'display' => __('A cada 6 horas', '7k-coupons-importer')
        );
        
        $schedules['every_12_hours'] = array(
            'interval' => 12 * HOUR_IN_SECONDS,
            'display' => __('A cada 12 horas', '7k-coupons-importer')
        );
        
        return $schedules;
    }
    
    public function schedule_events() {
        if (!wp_next_scheduled($this->hook_name)) {
            wp_schedule_event(time(), 'hourly', $this->hook_name);
        }
        if (!wp_next_scheduled($this->publish_hook)) {
            wp_schedule_event(time(), 'hourly', $this->publish_hook);
        }
    }
    
    public function get_available_schedules() {
        return array(
            'disabled' => __('Desabilitado', '7k-coupons-importer'),
            'every_15_minutes' => __('A cada 15 minutos', '7k-coupons-importer'),
            'every_30_minutes' => __('A cada 30 minutos', '7k-coupons-importer'),
            'hourly' => __('A cada hora', '7k-coupons-importer'),
            'every_2_hours' => __('A cada 2 horas', '7k-coupons-importer'),
            'every_4_hours' => __('A cada 4 horas', '7k-coupons-importer'),
            'every_6_hours' => __('A cada 6 horas', '7k-coupons-importer'),
            'every_12_hours' => __('A cada 12 horas', '7k-coupons-importer'),
            'daily' => __('Diariamente', '7k-coupons-importer'),
            'weekly' => __('Semanalmente', '7k-coupons-importer'),
        );
    }
    
    public function update_schedule($schedule) {
        // Clear existing schedule
        $this->clear_schedule();

        // Schedule new events if not disabled
        if ($schedule !== 'disabled') {
            wp_schedule_event(time(), $schedule, $this->hook_name);
            wp_schedule_event(time(), $schedule, $this->publish_hook);
            return true;
        }

        return true;
    }
    
    public function clear_schedule() {
        $timestamp = wp_next_scheduled($this->hook_name);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $this->hook_name);
        }
        $p = wp_next_scheduled($this->publish_hook);
        if ($p) {
            wp_unschedule_event($p, $this->publish_hook);
        }
    }
    
    public function get_next_scheduled() {
        $timestamp = wp_next_scheduled($this->hook_name);
        if ($timestamp) {
            return array(
                'timestamp' => $timestamp,
                'formatted' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp),
                'human' => human_time_diff($timestamp, current_time('timestamp'))
            );
        }
        
        return false;
    }
    
    public function get_cron_status() {
        $next_run = $this->get_next_scheduled();
        
        if (!$next_run) {
            return array(
                'status' => 'disabled',
                'message' => __('Importação automática desabilitada', '7k-coupons-importer')
            );
        }
        
        $now = current_time('timestamp');
        
        if ($next_run['timestamp'] < $now) {
            return array(
                'status' => 'overdue',
                'message' => sprintf(__('Atrasado: deveria ter executado %s atrás', '7k-coupons-importer'), $next_run['human']),
                'next_run' => $next_run
            );
        }
        
        return array(
            'status' => 'scheduled',
            'message' => sprintf(__('Próxima execução em %s', '7k-coupons-importer'), $next_run['human']),
            'next_run' => $next_run
        );
    }
    
    public function run_manual_import() {
        if (!current_user_can('manage_options')) {
            return array(
                'success' => false,
                'message' => __('Permissão negada', '7k-coupons-importer')
            );
        }
        
        // Run the import
        $importer = new Importer();
        $importer->run_scheduled_import();
        
        return array(
            'success' => true,
            'message' => __('Importação manual executada com sucesso', '7k-coupons-importer')
        );
    }
    
    public function get_cron_history($limit = 10) {
        $logger = new Logger();
        
        return $logger->get_logs(array(
            'action' => array('cron_start', 'cron_success', 'cron_error'),
            'limit' => $limit,
            'order' => 'DESC'
        ));
    }
    
    public function is_wp_cron_working() {
        // Check if WP-Cron is disabled
        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            return array(
                'working' => false,
                'message' => __('WP-Cron está desabilitado via DISABLE_WP_CRON', '7k-coupons-importer')
            );
        }
        
        // Check if there are any scheduled events
        $cron_array = _get_cron_array();
        if (empty($cron_array)) {
            return array(
                'working' => false,
                'message' => __('Nenhum evento agendado encontrado', '7k-coupons-importer')
            );
        }
        
        // Check if our hook is scheduled
        $next_run = wp_next_scheduled($this->hook_name);
        if (!$next_run) {
            return array(
                'working' => false,
                'message' => __('Nosso hook não está agendado', '7k-coupons-importer')
            );
        }
        
        return array(
            'working' => true,
            'message' => __('WP-Cron está funcionando corretamente', '7k-coupons-importer')
        );
    }
    
    public function test_cron_execution() {
        // Schedule a test event
        $test_hook = 'coupon_importer_test_cron';
        
        // Clear any existing test events
        wp_clear_scheduled_hook($test_hook);
        
        // Schedule test event for 1 minute from now
        wp_schedule_single_event(time() + 60, $test_hook);
        
        // Add action to handle test event
        add_action($test_hook, function() {
            update_option('coupon_importer_cron_test_result', array(
                'executed' => true,
                'timestamp' => current_time('timestamp')
            ));
        });
        
        return array(
            'success' => true,
            'message' => __('Teste de cron agendado para 1 minuto', '7k-coupons-importer'),
            'check_option' => 'coupon_importer_cron_test_result'
        );
    }
    
    public function get_system_cron_info() {
        return array(
            'wp_cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
            'alternate_cron' => defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON,
            'cron_url' => site_url('wp-cron.php'),
            'server_time' => current_time('mysql'),
            'wp_time' => current_time('mysql', true),
            'timezone' => get_option('timezone_string') ?: get_option('gmt_offset'),
            'next_scheduled' => $this->get_next_scheduled(),
            'all_scheduled' => wp_get_schedules()
        );
    }
}
