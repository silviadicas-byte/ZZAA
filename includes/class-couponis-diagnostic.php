<?php
/**
 * Couponis Diagnostic Tool
 * Ferramenta para diagnosticar e corrigir problemas com campos CMB do Couponis
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class CouponisDiagnostic {

    /**
     * Verifica como um cupom Couponis está salvo no banco
     */
    public static function check_coupon_meta($coupon_id) {
        $coupon_id = absint($coupon_id);

        if (!$coupon_id || get_post_type($coupon_id) !== 'coupon') {
            return array('error' => 'ID inválido ou não é um cupom Couponis');
        }

        // Buscar TODOS os metadados do cupom
        global $wpdb;
        $all_meta = $wpdb->get_results($wpdb->prepare("
            SELECT meta_key, meta_value
            FROM {$wpdb->postmeta}
            WHERE post_id = %d
            ORDER BY meta_key
        ", $coupon_id), ARRAY_A);

        // Campos importantes do Couponis
        $important_fields = array(
            'ctype',
            'coupon_code',
            'coupon_affiliate',
            'coupon_spec_link',
            'coupon_url',
            'exclusive',
            'expire'
        );

        $report = array();
        $report['coupon_id'] = $coupon_id;
        $report['post_title'] = get_the_title($coupon_id);
        $report['all_meta_count'] = count($all_meta);
        $report['important_fields'] = array();

        foreach ($important_fields as $field) {
            $raw_value = get_post_meta($coupon_id, $field, true);
            $is_array = is_array($raw_value);

            $report['important_fields'][$field] = array(
                'exists' => metadata_exists('post', $coupon_id, $field),
                'is_array' => $is_array,
                'raw_value' => $raw_value,
                'serialized' => $is_array ? maybe_serialize($raw_value) : 'N/A',
                'cmb_field_0_value' => $is_array && isset($raw_value['cmb-field-0']) ? $raw_value['cmb-field-0'] : null
            );
        }

        $report['all_meta_keys'] = array_column($all_meta, 'meta_key');

        return $report;
    }

    /**
     * Compara cupom importado com cupom convertido
     */
    public static function compare_imported_to_couponis($imported_id) {
        $imported_id = absint($imported_id);

        if (!$imported_id || get_post_type($imported_id) !== 'imported_coupon') {
            return array('error' => 'ID inválido ou não é um cupom importado');
        }

        $coupon_id = get_post_meta($imported_id, 'converted_to_couponis', true);

        if (!$coupon_id) {
            return array('error' => 'Cupom ainda não foi convertido');
        }

        // Dados do cupom importado
        $imported_data = array(
            'title' => get_the_title($imported_id),
            'link' => get_post_meta($imported_id, 'imported_coupon_link', true),
            'code' => get_post_meta($imported_id, 'imported_coupon_code', true),
            'discount' => get_post_meta($imported_id, 'imported_coupon_discount', true),
            'expiration' => get_post_meta($imported_id, 'imported_coupon_expiration', true),
            'advertiser' => get_post_meta($imported_id, 'imported_coupon_advertiser', true),
            'deeplink' => get_post_meta($imported_id, 'deeplink', true),
        );

        // Dados do cupom Couponis
        $couponis_data = self::check_coupon_meta($coupon_id);

        return array(
            'imported_id' => $imported_id,
            'coupon_id' => $coupon_id,
            'imported_data' => $imported_data,
            'couponis_data' => $couponis_data,
            'mapping_correct' => self::verify_mapping($imported_data, $couponis_data)
        );
    }

    /**
     * Verifica se o mapeamento está correto
     */
    private static function verify_mapping($imported_data, $couponis_data) {
        $checks = array();

        // Verificar tipo de cupom
        $expected_ctype = !empty($imported_data['code']) ? '1' : '3';
        $actual_ctype = $couponis_data['important_fields']['ctype']['cmb_field_0_value'] ?? null;
        $checks['ctype'] = array(
            'expected' => $expected_ctype,
            'actual' => $actual_ctype,
            'correct' => $expected_ctype === $actual_ctype
        );

        // Verificar código do cupom (se for cupom com código)
        if ($expected_ctype === '1' && !empty($imported_data['code'])) {
            $actual_code = $couponis_data['important_fields']['coupon_code']['cmb_field_0_value'] ?? null;
            $checks['coupon_code'] = array(
                'expected' => $imported_data['code'],
                'actual' => $actual_code,
                'correct' => $imported_data['code'] === $actual_code
            );
        }

        // Verificar link de afiliado
        $expected_link = !empty($imported_data['deeplink']) ? $imported_data['deeplink'] : $imported_data['link'];
        $actual_affiliate = $couponis_data['important_fields']['coupon_affiliate']['cmb_field_0_value'] ?? null;
        $checks['coupon_affiliate'] = array(
            'expected' => $expected_link,
            'actual' => $actual_affiliate,
            'correct' => $expected_link === $actual_affiliate
        );

        // Verificar spec_link
        $actual_spec = $couponis_data['important_fields']['coupon_spec_link']['cmb_field_0_value'] ?? null;
        $checks['coupon_spec_link'] = array(
            'expected' => $expected_link,
            'actual' => $actual_spec,
            'correct' => $expected_link === $actual_spec
        );

        // Verificar coupon_url para ofertas
        if ($expected_ctype === '3') {
            $actual_url = $couponis_data['important_fields']['coupon_url']['cmb_field_0_value'] ?? null;
            $checks['coupon_url'] = array(
                'expected' => $expected_link,
                'actual' => $actual_url,
                'correct' => $expected_link === $actual_url
            );
        }

        return $checks;
    }

    /**
     * Corrige cupons que estão com dados incorretos
     * Força re-salvamento no formato correto
     */
    public static function fix_coupon_cmb_format($coupon_id) {
        $coupon_id = absint($coupon_id);

        if (!$coupon_id || get_post_type($coupon_id) !== 'coupon') {
            return array('error' => 'ID inválido ou não é um cupom Couponis');
        }

        // Buscar cupom importado original
        global $wpdb;
        $imported_id = $wpdb->get_var($wpdb->prepare("
            SELECT post_id
            FROM {$wpdb->postmeta}
            WHERE meta_key = 'converted_to_couponis'
            AND meta_value = %d
            LIMIT 1
        ", $coupon_id));

        if (!$imported_id) {
            return array('error' => 'Cupom importado original não encontrado');
        }

        // Usar o mapper para re-converter
        $mapper = new CouponisMapper();
        $result = $mapper->fix_existing_coupons(array($imported_id));

        return array(
            'success' => true,
            'coupon_id' => $coupon_id,
            'imported_id' => $imported_id,
            'fix_result' => $result
        );
    }

    /**
     * Testa salvamento de um campo CMB
     */
    public static function test_cmb_save($post_id, $field_name, $value) {
        // Formato CMB padrão
        $cmb_data = array('cmb-field-0' => $value);

        // Salvar
        update_post_meta($post_id, $field_name, $cmb_data);

        // Ler de volta
        $saved_value = get_post_meta($post_id, $field_name, true);

        // Ler diretamente do banco
        global $wpdb;
        $db_value = $wpdb->get_var($wpdb->prepare("
            SELECT meta_value
            FROM {$wpdb->postmeta}
            WHERE post_id = %d AND meta_key = %s
        ", $post_id, $field_name));

        return array(
            'post_id' => $post_id,
            'field_name' => $field_name,
            'original_value' => $value,
            'cmb_data_sent' => $cmb_data,
            'saved_value_get_post_meta' => $saved_value,
            'saved_value_database_raw' => $db_value,
            'is_serialized' => is_serialized($db_value),
            'unserialized' => maybe_unserialize($db_value)
        );
    }
}
