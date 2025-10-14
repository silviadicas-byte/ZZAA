<?php
/**
 * Imported Coupons Admin
 * Registers curation submenu and renders WP_List_Table with actions
 */

namespace CouponImporter\Admin;

use CouponImporter\AIHelper;
use CouponImporter\CouponQueue;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ImportedCouponsAdmin {
    private $menu_slug = 'coupon-importer-curation';

    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu'));
    }

    public function add_menu() {
        add_submenu_page(
            'coupon-importer',
            __('Curadoria de Cupons', '7k-coupons-importer'),
            __('Curadoria', '7k-coupons-importer'),
            'manage_options',
            $this->menu_slug,
            array($this, 'render_page')
        );
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada.', '7k-coupons-importer'));
        }

        $queue = new CouponQueue();
        $ai = new AIHelper();
        $message = '';

        $list_table = new Imported_Coupons_List_Table();
        $list_table->prepare_items();

        $action = $list_table->current_action();
        $ids = isset($_POST['coupon_ids']) ? array_map('absint', (array) $_POST['coupon_ids']) : array();

        if (!empty($action) && !empty($ids) && check_admin_referer('bulk-imported_coupons')) {
            switch ($action) {
                case 'approve':
                    $count = $queue->approve($ids);
                    $message = sprintf(_n('%d cupom aprovado.', '%d cupons aprovados.', $count, '7k-coupons-importer'), $count);
                    break;
                case 'remove':
                    $count = $queue->remove($ids);
                    $message = sprintf(_n('%d cupom removido.', '%d cupons removidos.', $count, '7k-coupons-importer'), $count);
                    break;
                case 'rewrite_titles':
                    $result = $ai->rewrite_coupon_titles($ids);
                    if ($result['success']) {
                        $message = sprintf(__('%d títulos reescritos.', '7k-coupons-importer'), count($result['results']));
                    } else {
                        $message = esc_html($result['message']);
                    }
                    break;
                case 'rewrite_descriptions':
                    $result = $ai->rewrite_coupon_descriptions($ids);
                    if ($result['success']) {
                        $message = sprintf(__('%d descrições reescritas.', '7k-coupons-importer'), count($result['results']));
                    } else {
                        $message = esc_html($result['message']);
                    }
                    break;
            }

            if ($message) {
                echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
            }

            wp_safe_redirect(remove_query_arg(array('action', 'action2', 'coupon_ids', '_wpnonce'), admin_url('admin.php?page=' . $this->menu_slug)));
            exit;
        }

        // Manual publish now
        if (isset($_POST['publish_now']) && check_admin_referer('publish_now_action')) {
            $res = $queue->publish_approved(50);
            $msg = sprintf(__('Publicados: %d, Ignorados: %d', '7k-coupons-importer'), $res['published'], $res['skipped']);
            echo '<div class="notice notice-success"><p>' . esc_html($msg) . '</p></div>';
        }

        // Fix existing coupons
        if (isset($_POST['fix_existing']) && check_admin_referer('fix_existing_action')) {
            $mapper = new \CouponImporter\CouponisMapper();
            $res = $mapper->fix_existing_coupons();
            $msg = sprintf(__('Cupons corrigidos: %d, Erros: %d', '7k-coupons-importer'), $res['fixed'], $res['errors']);
            echo '<div class="notice notice-success"><p>' . esc_html($msg) . '</p></div>';
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Curadoria de Cupons Importados', '7k-coupons-importer') . '</h1>';

        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=' . $this->menu_slug)) . '" style="margin-bottom:12px;">';
        wp_nonce_field('publish_now_action');
        echo '<button type="submit" name="publish_now" class="button button-primary">' . esc_html__('Publicar aprovados agora', '7k-coupons-importer') . '</button>';
        echo '</form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=' . $this->menu_slug)) . '" style="margin-bottom:12px;">';
        wp_nonce_field('fix_existing_action');
        echo '<button type="submit" name="fix_existing" class="button button-secondary">' . esc_html__('Corrigir cupons já publicados', '7k-coupons-importer') . '</button>';
        echo '<p class="description">' . esc_html__('Corrige o mapeamento de cupons que já foram publicados mas podem estar com dados faltando.', '7k-coupons-importer') . '</p>';
        echo '</form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=' . $this->menu_slug)) . '">';
        wp_nonce_field('bulk-imported_coupons');
        $list_table->display();
        echo '</form>';
        echo '</div>';
    }
}

class Imported_Coupons_List_Table extends \WP_List_Table {
    public function __construct() {
        parent::__construct(array(
            'singular' => 'imported_coupon',
            'plural'   => 'imported_coupons',
            'ajax'     => false,
        ));
    }

    public function get_columns() {
        return array(
            'cb' => '<input type="checkbox" />',
            'title' => __('Título', '7k-coupons-importer'),
            'advertiser' => __('Loja', '7k-coupons-importer'),
            'description' => __('Descrição', '7k-coupons-importer'),
            'code' => __('Código', '7k-coupons-importer'),
            'type' => __('Tipo', '7k-coupons-importer'),
            'expiration' => __('Válido até', '7k-coupons-importer'),
            'provider' => __('Provedor', '7k-coupons-importer'),
            'status' => __('Status', '7k-coupons-importer'),
            'actions' => __('Ações', '7k-coupons-importer'),
        );
    }

    protected function get_sortable_columns() {
        return array(
            'title' => array('title', true),
            'expiration' => array('expiration', false),
        );
    }

    protected function column_cb($item) {
        return sprintf('<input type="checkbox" name="coupon_ids[]" value="%d" />', $item['ID']);
    }

    protected function column_title($item) {
        $edit_link = get_edit_post_link($item['ID']);
        return '<strong><a href="' . esc_url($edit_link) . '">' . esc_html($item['post_title']) . '</a></strong>';
    }

    protected function column_advertiser($item) {
        $adv = get_post_meta($item['ID'], 'imported_coupon_advertiser', true);
        return $adv ? esc_html($adv) : '<span class="description">—</span>';
    }

    protected function column_description($item) {
        $desc = get_post_meta($item['ID'], 'imported_coupon_description', true) ?: get_post_field('post_content', $item['ID']);
        if (strlen($desc) > 100) {
            return '<span title="' . esc_attr($desc) . '">' . esc_html(substr($desc, 0, 100)) . '…</span>';
        }
        return esc_html($desc);
    }

    protected function column_code($item) {
        $code = get_post_meta($item['ID'], 'imported_coupon_code', true);
        return $code ? esc_html($code) : '<span class="description">—</span>';
    }

    protected function column_type($item) {
        $code = get_post_meta($item['ID'], 'imported_coupon_code', true);
        return $code ? __('Cupom', '7k-coupons-importer') : __('Oferta', '7k-coupons-importer');
    }

    protected function column_expiration($item) {
        $exp = get_post_meta($item['ID'], 'imported_coupon_expiration', true);
        if (!$exp) return '<span class="description">—</span>';
        $t = strtotime($exp);
        return $t ? esc_html(date_i18n(get_option('date_format'), $t)) : esc_html($exp);
    }

    protected function column_provider($item) {
        $provider = get_post_meta($item['ID'], 'imported_coupon_provider', true);
        return $provider ? esc_html($provider) : '<span class="description">—</span>';
    }

    protected function column_status($item) {
        $status = get_post_meta($item['ID'], 'imported_coupon_status', true);
        if (get_post_meta($item['ID'], 'imported_coupon_published', true)) {
            return '<span class="coupon-status-badge status-active">' . esc_html__('Publicado', '7k-coupons-importer') . '</span>';
        }
        if ($status === 'approved') {
            return '<span class="coupon-status-badge status-inactive">' . esc_html__('Aprovado', '7k-coupons-importer') . '</span>';
        }
        return '<span class="coupon-status-badge status-not-configured">' . esc_html__('Pendente', '7k-coupons-importer') . '</span>';
    }

    protected function column_actions($item) {
        $base = admin_url('admin.php?page=coupon-importer-curation');
        $approve_url = wp_nonce_url(add_query_arg(array('approve_single' => $item['ID']), $base), 'approve_single_' . $item['ID']);
        $remove_url = wp_nonce_url(add_query_arg(array('remove_single' => $item['ID']), $base), 'remove_single_' . $item['ID']);
        $links = array();
        $links[] = '<a href="' . esc_url($approve_url) . '">' . esc_html__('Aprovar', '7k-coupons-importer') . '</a>';
        $links[] = '<a href="' . esc_url($remove_url) . '" class="submitdelete">' . esc_html__('Remover', '7k-coupons-importer') . '</a>';
        return implode(' | ', $links);
    }

    protected function get_bulk_actions() {
        return array(
            'approve' => __('Aprovar', '7k-coupons-importer'),
            'remove' => __('Remover', '7k-coupons-importer'),
            'rewrite_titles' => __('Reescrever títulos (IA)', '7k-coupons-importer'),
            'rewrite_descriptions' => __('Reescrever descrições (IA)', '7k-coupons-importer'),
        );
    }

    public function prepare_items() {
        $per_page = 20;
        $current_page = $this->get_pagenum();

        $args = array(
            'post_type' => 'imported_coupon',
            'posts_per_page' => $per_page,
            'paged' => $current_page,
            'post_status' => array('draft', 'pending', 'publish'),
            'orderby' => 'date',
            'order' => 'DESC',
        );

        $query = new \WP_Query($args);
        $items = array();
        foreach ($query->posts as $post) {
            $items[] = array(
                'ID' => $post->ID,
                'post_title' => $post->post_title,
            );
        }

        $this->items = $items;
        $this->_column_headers = array($this->get_columns(), array(), $this->get_sortable_columns());

        $this->set_pagination_args(array(
            'total_items' => $query->found_posts,
            'per_page' => $per_page,
            'total_pages' => $query->max_num_pages,
        ));
    }
}