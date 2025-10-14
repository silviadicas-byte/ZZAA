<?php
/**
 * Coupon Queue
 * Manages approval and publishing of imported coupons to Couponis CPT
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class CouponQueue {
    /**
     * Mark coupons as approved and enqueue for publishing
     * @param int[] $ids
     * @return int number approved
     */
    public function approve(array $ids) {
        $count = 0;
        foreach ($ids as $id) {
            $post = get_post(absint($id));
            if (!$post || $post->post_type !== 'imported_coupon') {
                continue;
            }
            update_post_meta($post->ID, 'imported_coupon_status', 'approved');
            update_post_meta($post->ID, 'imported_coupon_approved_at', current_time('mysql'));
            $count++;
        }
        return $count;
    }

    /**
     * Remove coupons from imported queue (delete posts)
     * @param int[] $ids
     * @return int number deleted
     */
    public function remove(array $ids) {
        $deleted = 0;
        foreach ($ids as $id) {
            $post = get_post(absint($id));
            if ($post && $post->post_type === 'imported_coupon') {
                wp_delete_post($post->ID, true);
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * Publish approved coupons to Couponis CPT 'coupon' - VERSÃO CORRIGIDA
     * @param int $limit
     * @return array result summary
     */
    public function publish_approved($limit = 20) {
        $args = array(
            'post_type' => 'imported_coupon',
            'post_status' => array('draft', 'pending', 'publish'),
            'meta_query' => array(
                array(
                    'key' => 'imported_coupon_status',
                    'value' => 'approved',
                    'compare' => '=',
                ),
                array(
                    'key' => 'imported_coupon_published',
                    'compare' => 'NOT EXISTS',
                ),
            ),
            'posts_per_page' => absint($limit),
            'orderby' => 'date',
            'order' => 'ASC',
            'fields' => 'ids',
        );
        $ids = get_posts($args);
        if (empty($ids)) {
            return array('success' => true, 'published' => 0, 'skipped' => 0);
        }

        // USAR O COUPONIS MAPPER PARA CONVERSÃO CORRETA
        $mapper = new CouponisMapper();
        $result = $mapper->convert_imported_coupons($ids);
        
        // Marcar como publicados os que foram convertidos com sucesso
        $published = $result['converted'];
        foreach ($ids as $imported_id) {
            $coupon_id = get_post_meta($imported_id, 'converted_to_couponis', true);
            if ($coupon_id) {
                update_post_meta($imported_id, 'imported_coupon_published', 1);
                update_post_meta($imported_id, 'imported_coupon_published_id', (int) $coupon_id);
            }
        }
        
        return array(
            'success' => true, 
            'published' => $published, 
            'skipped' => $result['errors']
        );
    }

    /**
     * Publish a single imported coupon - VERSÃO CORRIGIDA
     * @param int $imported_id
     * @return bool
     */
    public function publish_single($imported_id) {
        $post = get_post($imported_id);
        if (!$post || $post->post_type !== 'imported_coupon') {
            return false;
        }
        if (get_post_meta($imported_id, 'imported_coupon_published', true)) {
            return false;
        }

        // USAR O COUPONIS MAPPER PARA CONVERSÃO CORRETA
        $mapper = new CouponisMapper();
        $result = $mapper->convert_imported_coupons(array($imported_id));
        
        if ($result['success'] && $result['converted'] > 0) {
            // Marcar como publicado
            $coupon_id = get_post_meta($imported_id, 'converted_to_couponis', true);
            if ($coupon_id) {
                update_post_meta($imported_id, 'imported_coupon_published', 1);
                update_post_meta($imported_id, 'imported_coupon_published_id', (int) $coupon_id);
                return true;
            }
        }
        
        return false;
    }
}