<?php
/**
 * Coupon Mapper Helper Class
 * Gerencia mapeamentos de lojas e categorias configurados pelo admin
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class CouponMapperHelper {
    
    const STORE_MAP_OPTION = 'coupon_mapper_store_map';
    const CATEGORY_MAP_OPTION = 'coupon_mapper_category_map';
    
    /**
     * Obtém mapeamento de lojas
     */
    public static function get_store_mappings() {
        return get_option(self::STORE_MAP_OPTION, array());
    }
    
    /**
     * Obtém mapeamento de categorias
     */
    public static function get_category_mappings() {
        return get_option(self::CATEGORY_MAP_OPTION, array());
    }
    
    /**
     * Salva mapeamento de lojas
     */
    public static function save_store_mappings($mappings) {
        $sanitized = array();
        if (is_array($mappings)) {
            foreach ($mappings as $original => $mapped) {
                $original = sanitize_text_field($original);
                $mapped = sanitize_text_field($mapped);
                if (!empty($original) && !empty($mapped)) {
                    $sanitized[$original] = $mapped;
                }
            }
        }
        return update_option(self::STORE_MAP_OPTION, $sanitized);
    }
    
    /**
     * Salva mapeamento de categorias
     */
    public static function save_category_mappings($mappings) {
        $sanitized = array();
        if (is_array($mappings)) {
            foreach ($mappings as $original => $mapped) {
                $original = sanitize_text_field($original);
                $mapped = sanitize_text_field($mapped);
                if (!empty($original) && !empty($mapped)) {
                    $sanitized[$original] = $mapped;
                }
            }
        }
        return update_option(self::CATEGORY_MAP_OPTION, $sanitized);
    }
    
    /**
     * Aplica mapeamento de loja
     */
    public static function map_store_name($original_name) {
        if (empty($original_name)) {
            return $original_name;
        }
        
        $mappings = self::get_store_mappings();
        
        // Busca exata primeiro
        if (isset($mappings[$original_name])) {
            error_log("✅ [Coupon Mapper] Loja mapeada: '{$original_name}' -> '{$mappings[$original_name]}'");
            return $mappings[$original_name];
        }
        
        // Busca case-insensitive
        foreach ($mappings as $original => $mapped) {
            if (strcasecmp($original, $original_name) === 0) {
                error_log("✅ [Coupon Mapper] Loja mapeada (case-insensitive): '{$original_name}' -> '{$mapped}'");
                return $mapped;
            }
        }
        
        // Não encontrou mapeamento, usar nome original
        error_log("ℹ️ [Coupon Mapper] Loja sem mapeamento: '{$original_name}' (usando nome original)");
        return $original_name;
    }
    
    /**
     * Aplica mapeamento de categoria
     */
    public static function map_category_name($original_name) {
        if (empty($original_name)) {
            return $original_name;
        }
        
        $mappings = self::get_category_mappings();
        
        // Busca exata primeiro
        if (isset($mappings[$original_name])) {
            error_log("✅ [Coupon Mapper] Categoria mapeada: '{$original_name}' -> '{$mappings[$original_name]}'");
            return $mappings[$original_name];
        }
        
        // Busca case-insensitive
        foreach ($mappings as $original => $mapped) {
            if (strcasecmp($original, $original_name) === 0) {
                error_log("✅ [Coupon Mapper] Categoria mapeada (case-insensitive): '{$original_name}' -> '{$mapped}'");
                return $mapped;
            }
        }
        
        // Não encontrou mapeamento, usar nome original
        error_log("ℹ️ [Coupon Mapper] Categoria sem mapeamento: '{$original_name}' (usando nome original)");
        return $original_name;
    }
    
    /**
     * Aplica mapeamentos em array de categorias
     */
    public static function map_category_array($categories) {
        if (!is_array($categories)) {
            return array();
        }
        
        $mapped_categories = array();
        foreach ($categories as $category) {
            $mapped_category = self::map_category_name($category);
            if (!empty($mapped_category)) {
                $mapped_categories[] = $mapped_category;
            }
        }
        
        return array_unique($mapped_categories);
    }
    
    /**
     * Remove mapeamento de loja
     */
    public static function remove_store_mapping($original_name) {
        $mappings = self::get_store_mappings();
        if (isset($mappings[$original_name])) {
            unset($mappings[$original_name]);
            return self::save_store_mappings($mappings);
        }
        return true;
    }
    
    /**
     * Remove mapeamento de categoria
     */
    public static function remove_category_mapping($original_name) {
        $mappings = self::get_category_mappings();
        if (isset($mappings[$original_name])) {
            unset($mappings[$original_name]);
            return self::save_category_mappings($mappings);
        }
        return true;
    }
    
    /**
     * Obtém estatísticas de mapeamento
     */
    public static function get_mapping_stats() {
        $store_mappings = self::get_store_mappings();
        $category_mappings = self::get_category_mappings();
        
        return array(
            'store_mappings_count' => count($store_mappings),
            'category_mappings_count' => count($category_mappings),
            'total_mappings' => count($store_mappings) + count($category_mappings)
        );
    }
    
    /**
     * Exporta mapeamentos para backup
     */
    public static function export_mappings() {
        return array(
            'store_mappings' => self::get_store_mappings(),
            'category_mappings' => self::get_category_mappings(),
            'export_date' => current_time('mysql'),
            'version' => '1.0'
        );
    }
    
    /**
     * Importa mapeamentos de backup
     */
    public static function import_mappings($data) {
        if (!is_array($data)) {
            return false;
        }
        
        $success = true;
        
        if (isset($data['store_mappings']) && is_array($data['store_mappings'])) {
            $success = $success && self::save_store_mappings($data['store_mappings']);
        }
        
        if (isset($data['category_mappings']) && is_array($data['category_mappings'])) {
            $success = $success && self::save_category_mappings($data['category_mappings']);
        }
        
        return $success;
    }
}