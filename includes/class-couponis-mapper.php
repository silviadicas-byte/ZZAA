<?php
/**
 * Couponis Mapper Class - REFATORADO
 * Maps imported coupons to Couponis theme format with improved mapping and logging
 */

namespace CouponImporter;

use DateTime;

if (!defined('ABSPATH')) {
    exit;
}

class CouponisMapper {
    
    private $logger;
    
    public function __construct() {
        $this->logger = new Logger();
    }
    
    /**
     * Converte cupons importados para o formato do tema Couponis
     */
    public function convert_imported_coupons($coupon_ids) {
        $coupon_ids = array_filter(array_map('absint', $coupon_ids));
        if (empty($coupon_ids)) {
            return array('success' => false, 'message' => __('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }

        $converted = 0;
        $errors = 0;
        $messages = array();

        foreach ($coupon_ids as $imported_id) {
            $result = $this->convert_single_coupon($imported_id);
            
            if ($result['success']) {
                $converted++;
            } else {
                $errors++;
                $messages[] = $result['message'];
            }
        }

        return array(
            'success' => true,
            'converted' => $converted,
            'errors' => $errors,
            'messages' => $messages
        );
    }
    
    /**
     * Converte um único cupom importado para Couponis
     */
    private function convert_single_coupon($imported_id) {
        $imported_post = get_post($imported_id);
        
        if (!$imported_post || $imported_post->post_type !== 'imported_coupon') {
            return array('success' => false, 'message' => 'Cupom importado não encontrado');
        }

        // Extrair dados do cupom importado
        $imported_data = $this->extract_imported_data($imported_id);
        
        // Verificar se já existe cupom Couponis com mesmo external_id
        if ($this->coupon_exists_in_couponis($imported_data['external_id'])) {
            error_log("⚠️ [Couponis Mapper] Cupom já existe: {$imported_data['external_id']}");
            return array('success' => false, 'message' => 'Cupom já existe no Couponis');
        }

        // Criar post do tipo 'coupon' (Couponis)
        $coupon_data = array(
            'post_title' => $imported_post->post_title,
            'post_content' => $imported_post->post_content,
            'post_excerpt' => $imported_post->post_excerpt,
            'post_status' => 'publish',
            'post_type' => 'coupon',
            'post_author' => $imported_post->post_author,
        );

        $coupon_id = wp_insert_post($coupon_data);
        
        if (is_wp_error($coupon_id)) {
            error_log("❌ [Couponis Mapper] Erro ao criar post: " . $coupon_id->get_error_message());
            return array('success' => false, 'message' => $coupon_id->get_error_message());
        }

        error_log("✅ [Couponis Mapper] Post criado: ID {$coupon_id} - {$imported_post->post_title}");

        // Mapear metadados para o formato Couponis
        $this->map_coupon_meta($coupon_id, $imported_data);
        
        // Mapear taxonomias (com mapeamento de nomes)
        $this->map_coupon_taxonomies($coupon_id, $imported_data);

        // Marcar cupom importado como convertido
        update_post_meta($imported_id, 'converted_to_couponis', $coupon_id);
        update_post_meta($imported_id, 'conversion_date', current_time('mysql'));

        $this->logger->log('couponis_mapper', 'coupon_converted', 
            sprintf('Cupom convertido: %s -> %s', $imported_id, $coupon_id), 
            array('imported_id' => $imported_id, 'coupon_id' => $coupon_id)
        );

        error_log("🎉 [Couponis Mapper] Conversão concluída: {$imported_id} -> {$coupon_id}");

        return array('success' => true, 'coupon_id' => $coupon_id);
    }
    
    /**
     * Extrai dados do cupom importado - VERSÃO MELHORADA
     */
    private function extract_imported_data($imported_id) {
        // Buscar dados básicos
        $link = get_post_meta($imported_id, 'imported_coupon_link', true);
        $code = get_post_meta($imported_id, 'imported_coupon_code', true);
        $advertiser = get_post_meta($imported_id, 'imported_coupon_advertiser', true);
        $provider = get_post_meta($imported_id, 'imported_coupon_provider', true);
        
        // Determinar tipo baseado no código
        $coupon_type = !empty($code) ? 1 : 3; // 1=cupom, 3=oferta
        
        // Buscar deeplink específico ou usar link principal
        $deeplink = get_post_meta($imported_id, 'deeplink', true);
        if (empty($deeplink)) {
            $deeplink = $link; // Fallback para link principal
        }
        
        // Verificar exclusividade baseada em indicadores
        $is_exclusive = $this->determine_exclusivity($imported_id);
        
        return array(
            // Dados básicos
            'link' => $link,
            'code' => $code,
            'discount' => get_post_meta($imported_id, 'imported_coupon_discount', true),
            'expiration' => get_post_meta($imported_id, 'imported_coupon_expiration', true),
            'start_date' => get_post_meta($imported_id, 'imported_coupon_start_date', true),
            'advertiser' => $advertiser,
            'provider' => $provider,
            'external_id' => get_post_meta($imported_id, 'imported_coupon_external_id', true),
            
            // Dados específicos para mapeamento - usar valores salvos ou determinar automaticamente
            'coupon_type' => get_post_meta($imported_id, 'coupon_type', true) ?: $coupon_type,
            'is_exclusive' => get_post_meta($imported_id, 'is_exclusive', true) ?: $is_exclusive,
            'deeplink' => $deeplink,
            'promotion_type' => get_post_meta($imported_id, 'promotion_type', true),
            
            // Taxonomias
            'categories' => wp_get_object_terms($imported_id, 'imported_coupon_category', array('fields' => 'names')),
            'tags' => wp_get_object_terms($imported_id, 'imported_coupon_tags', array('fields' => 'names')),
        );
    }
    
    /**
     * Determina se o cupom é exclusivo baseado em indicadores textuais
     */
    private function determine_exclusivity($imported_id) {
        $post = get_post($imported_id);
        if (!$post) return 0;
        
        $exclusive_indicators = array('exclusive', 'exclusivo', 'especial', 'vip', 'limited', 'limitado');
        
        $text_to_check = strtolower(
            $post->post_title . ' ' . 
            $post->post_content . ' ' . 
            get_post_meta($imported_id, 'promotion_type', true)
        );
        
        foreach ($exclusive_indicators as $indicator) {
            if (strpos($text_to_check, $indicator) !== false) {
                return 1; // Exclusivo
            }
        }
        
        return 0; // Não exclusivo
    }
    
    /**
     * Mapeia metadados para o formato Couponis - VERSÃO CORRIGIDA COM TIMESTAMP
     */
    private function map_coupon_meta($coupon_id, $data) {
        error_log("🔧 [Couponis Mapper] Iniciando mapeamento de meta para cupom ID: {$coupon_id}");
        error_log("📋 [Couponis Mapper] Dados recebidos: " . print_r($data, true));

        // DETERMINAR TIPO DE CUPOM BASEADO NO CÓDIGO
        $ctype = !empty($data['code']) ? '1' : '3';

        // Salvar TIPO DE CUPOM - tentar ambos os formatos
        update_post_meta($coupon_id, 'ctype', $ctype);
        update_post_meta($coupon_id, '_ctype', 'field_' . $ctype);
        error_log("✅ [Couponis Mapper] ctype definido como: {$ctype} " . ($ctype === '1' ? '(cupom)' : '(oferta)'));

        // CÓDIGO DO CUPOM (apenas para cupons com código - ctype=1)
        if ($ctype === '1' && !empty($data['code'])) {
            $coupon_code = sanitize_text_field($data['code']);
            update_post_meta($coupon_id, 'coupon_code', $coupon_code);
            error_log("✅ [Couponis Mapper] coupon_code definido como: {$coupon_code}");
        }

        // LINKS DE AFILIADO - CAMPOS OBRIGATÓRIOS
        $main_link = !empty($data['deeplink']) ? $data['deeplink'] : $data['link'];

        if (!empty($main_link)) {
            $sanitized_link = esc_url_raw($main_link);

            // coupon_affiliate - link principal de afiliado
            update_post_meta($coupon_id, 'coupon_affiliate', $sanitized_link);
            error_log("✅ [Couponis Mapper] coupon_affiliate definido como: {$sanitized_link}");

            // coupon_spec_link - link específico (Specific Link)
            update_post_meta($coupon_id, 'coupon_spec_link', $sanitized_link);
            error_log("✅ [Couponis Mapper] coupon_spec_link definido como: {$sanitized_link}");

            // coupon_url - usado para ofertas (ctype=3) - Link do Cupom para ofertas
            if ($ctype === '3') {
                update_post_meta($coupon_id, 'coupon_url', $sanitized_link);
                error_log("✅ [Couponis Mapper] coupon_url definido como: {$sanitized_link} (oferta)");
            }
        } else {
            error_log("⚠️ [Couponis Mapper] Nenhum link disponível para o cupom ID: {$coupon_id}");
        }

        // EXCLUSIVIDADE (checkbox)
        $exclusive = !empty($data['is_exclusive']) ? 'on' : '';
        if ($exclusive) {
            update_post_meta($coupon_id, 'exclusive', $exclusive);
            error_log("✅ [Couponis Mapper] exclusive definido como: {$exclusive}");
        }

        // DATA DE EXPIRAÇÃO - Salvar como TIMESTAMP (formato Unix)
        if (!empty($data['expiration'])) {
            $timestamp = strtotime($data['expiration']);
            if ($timestamp !== false) {
                // Salvar timestamp (formato que CMB2 date picker usa)
                update_post_meta($coupon_id, 'expire', $timestamp);
                error_log("✅ [Couponis Mapper] expire definido como TIMESTAMP: {$timestamp} (" . date('Y-m-d H:i:s', $timestamp) . ")");

                // Também salvar formato legível para compatibilidade
                $formatted_date = $this->format_date_for_couponis_input($data['expiration']);
                update_post_meta($coupon_id, 'expire_formatted', $formatted_date);
            }
        }

        // DATA DE INÍCIO - Salvar como TIMESTAMP
        if (!empty($data['start_date'])) {
            $timestamp_start = strtotime($data['start_date']);
            if ($timestamp_start !== false) {
                update_post_meta($coupon_id, 'coupon_start_date', $timestamp_start);
                update_post_meta($coupon_id, 'start_date', $timestamp_start);
                error_log("✅ [Couponis Mapper] start_date definido como TIMESTAMP: {$timestamp_start} (" . date('Y-m-d H:i:s', $timestamp_start) . ")");
            }
        }

        // INFORMAÇÕES DE DESCONTO
        if (!empty($data['discount'])) {
            $discount_value = sanitize_text_field($data['discount']);
            update_post_meta($coupon_id, 'coupon_discount', $discount_value);
            update_post_meta($coupon_id, 'discount', $discount_value);
            error_log("✅ [Couponis Mapper] discount definido como: {$discount_value}");
        }

        // NOME DA LOJA (com mapeamento aplicado)
        if (!empty($data['advertiser'])) {
            $mapped_store_name = CouponMapperHelper::map_store_name($data['advertiser']);
            $store_name_clean = sanitize_text_field($mapped_store_name);

            update_post_meta($coupon_id, 'coupon_store_name', $store_name_clean);
            update_post_meta($coupon_id, 'store_name', $store_name_clean);
            error_log("✅ [Couponis Mapper] store_name definido como: {$store_name_clean} (original: {$data['advertiser']})");
        }

        // TIPO DE PROMOÇÃO
        if (!empty($data['promotion_type'])) {
            $promo_type = sanitize_text_field($data['promotion_type']);
            update_post_meta($coupon_id, 'promotion_type', $promo_type);
            error_log("✅ [Couponis Mapper] promotion_type definido como: {$promo_type}");
        }

        // CAMPOS DE RASTREAMENTO E CONTROLE
        update_post_meta($coupon_id, 'coupon_provider', $data['provider']);
        update_post_meta($coupon_id, 'coupon_external_id', $data['external_id']);
        update_post_meta($coupon_id, 'imported_from', 'coupon_importer');
        update_post_meta($coupon_id, 'import_date', current_time('mysql'));

        error_log("✅ [Couponis Mapper] Campos de controle definidos - Provider: {$data['provider']}, External ID: {$data['external_id']}");

        error_log("🎯 [Couponis Mapper] Mapeamento de meta concluído para cupom ID: {$coupon_id}");
    }
    
    /**
     * Formata data para o padrão do Couponis input (MM/DD/YYYY HH:MM:SS)
     */
    private function format_date_for_couponis_input($date_string) {
        if (empty($date_string)) {
            return '';
        }
        
        // Tentar converter para timestamp
        $timestamp = strtotime($date_string);
        if ($timestamp === false) {
            error_log("⚠️ [Couponis Mapper] Data inválida: {$date_string}");
            return $date_string; // Retornar original se não conseguir converter
        }
        
        // Formato esperado pelo Couponis: MM/DD/YYYY HH:MM:SS
        return date('m/d/Y 23:59:59', $timestamp);
    }
    
    /**
     * Formata data para o padrão do Couponis (YYYY-MM-DD) - mantido para compatibilidade
     */
    private function format_date_for_couponis($date_string) {
        if (empty($date_string)) {
            return '';
        }
        
        // Tentar converter para timestamp
        $timestamp = strtotime($date_string);
        if ($timestamp === false) {
            error_log("⚠️ [Couponis Mapper] Data inválida: {$date_string}");
            return $date_string; // Retornar original se não conseguir converter
        }
        
        return date('Y-m-d', $timestamp);
    }
    
    /**
     * Mapeia taxonomias para o formato Couponis - COM MAPEAMENTO DE NOMES
     */
    private function map_coupon_taxonomies($coupon_id, $data) {
        error_log("🏷️ [Couponis Mapper] Iniciando mapeamento de taxonomias para cupom ID: {$coupon_id}");
        
        // MAPEAMENTO DE CATEGORIAS: coupon-category
        if (!empty($data['categories']) && is_array($data['categories'])) {
            $category_ids = array();
            
            foreach ($data['categories'] as $original_category_name) {
                // Aplicar mapeamento de categoria configurado pelo admin
                $mapped_category_name = CouponMapperHelper::map_category_name($original_category_name);
                
                // Buscar ou criar categoria no Couponis
                $term = get_term_by('name', $mapped_category_name, 'coupon-category');
                if (!$term) {
                    $term_data = wp_insert_term($mapped_category_name, 'coupon-category');
                    if (!is_wp_error($term_data)) {
                        $category_ids[] = $term_data['term_id'];
                        error_log("✅ [Couponis Mapper] Categoria criada: {$mapped_category_name} (ID: {$term_data['term_id']})");
                    } else {
                        error_log("❌ [Couponis Mapper] Erro ao criar categoria: {$mapped_category_name} - " . $term_data->get_error_message());
                    }
                } else {
                    $category_ids[] = $term->term_id;
                    error_log("✅ [Couponis Mapper] Categoria encontrada: {$mapped_category_name} (ID: {$term->term_id})");
                }
            }
            
            if (!empty($category_ids)) {
                wp_set_object_terms($coupon_id, $category_ids, 'coupon-category');
                error_log("✅ [Couponis Mapper] Categorias atribuídas ao cupom: " . implode(', ', $category_ids));
            }
        }
        
        // MAPEAMENTO DE LOJA: coupon-store
        if (!empty($data['advertiser'])) {
            // Aplicar mapeamento de loja configurado pelo admin
            $mapped_store_name = CouponMapperHelper::map_store_name($data['advertiser']);
            
            // Buscar ou criar loja no Couponis
            $store_term = get_term_by('name', $mapped_store_name, 'coupon-store');
            if (!$store_term) {
                $store_data = wp_insert_term($mapped_store_name, 'coupon-store');
                if (!is_wp_error($store_data)) {
                    wp_set_object_terms($coupon_id, $store_data['term_id'], 'coupon-store');
                    error_log("✅ [Couponis Mapper] Loja criada e atribuída: {$mapped_store_name} (ID: {$store_data['term_id']})");
                } else {
                    error_log("❌ [Couponis Mapper] Erro ao criar loja: {$mapped_store_name} - " . $store_data->get_error_message());
                }
            } else {
                wp_set_object_terms($coupon_id, $store_term->term_id, 'coupon-store');
                error_log("✅ [Couponis Mapper] Loja encontrada e atribuída: {$mapped_store_name} (ID: {$store_term->term_id})");
            }
        }
        
        // MAPEAMENTO DE TAGS: coupon-tag (se a taxonomia existir)
        if (!empty($data['tags']) && is_array($data['tags'])) {
            $tag_taxonomy = null;
            
            // Verificar qual taxonomia de tags existe
            if (taxonomy_exists('coupon-tag')) {
                $tag_taxonomy = 'coupon-tag';
            } elseif (taxonomy_exists('coupon_tag')) {
                $tag_taxonomy = 'coupon_tag';
            }
            
            if ($tag_taxonomy) {
                // Aplicar mapeamento nas tags também (usando mapeamento de categoria)
                $mapped_tags = CouponMapperHelper::map_category_array($data['tags']);
                
                if (!empty($mapped_tags)) {
                    wp_set_object_terms($coupon_id, $mapped_tags, $tag_taxonomy);
                    error_log("✅ [Couponis Mapper] Tags atribuídas ({$tag_taxonomy}): " . implode(', ', $mapped_tags));
                }
            } else {
                error_log("ℹ️ [Couponis Mapper] Taxonomia de tags não encontrada (coupon-tag ou coupon_tag)");
            }
        }
        
        error_log("🏁 [Couponis Mapper] Mapeamento de taxonomias concluído para cupom ID: {$coupon_id}");
    }
    
    /**
     * Verifica se cupom já existe no Couponis
     */
    private function coupon_exists_in_couponis($external_id) {
        if (empty($external_id)) {
            return false;
        }
        
        $existing = get_posts(array(
            'post_type' => 'coupon',
            'post_status' => 'any',
            'meta_query' => array(
                array(
                    'key' => 'coupon_external_id',
                    'value' => $external_id,
                    'compare' => '='
                )
            ),
            'numberposts' => 1
        ));
        
        return !empty($existing);
    }
    
    /**
     * Corrige cupons existentes que estão com problema de mapeamento
     */
    public function fix_existing_coupons() {
        $fixed_count = 0;
        $error_count = 0;
        
        // Buscar todos os cupons do tipo 'coupon' (Couponis)
        $coupons = get_posts(array(
            'post_type' => 'coupon',
            'post_status' => 'any',
            'numberposts' => -1,
            'meta_query' => array(
                array(
                    'key' => 'imported_from_id',
                    'compare' => 'EXISTS'
                )
            )
        ));
        
        foreach ($coupons as $coupon) {
            $imported_id = get_post_meta($coupon->ID, 'imported_from_id', true);
            
            if ($imported_id) {
                $result = $this->map_coupon_data($imported_id, $coupon->ID);
                if ($result) {
                    $fixed_count++;
                    error_log("COUPONIS MAPPER - Corrigido cupom ID: " . $coupon->ID);
                } else {
                    $error_count++;
                    error_log("COUPONIS MAPPER - Erro ao corrigir cupom ID: " . $coupon->ID);
                }
            }
        }
        
        return array(
            'fixed' => $fixed_count,
            'errors' => $error_count,
            'total' => count($coupons)
        );
    }
    
    /**
     * Função para re-converter cupons com problemas
     */
    public function reconvert_problematic_coupons($force_reconvert = false) {
        error_log("🔄 [Couponis Mapper] Iniciando re-conversão de cupons problemáticos");
        
        global $wpdb;
        
        // Buscar cupons convertidos
        $converted_pairs = $wpdb->get_results("
            SELECT post_id as imported_id, meta_value as coupon_id 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = 'converted_to_couponis'
        ", ARRAY_A);
        
        $reconverted = 0;
        $skipped = 0;
        $errors = 0;
        $details = array();
        
        foreach ($converted_pairs as $pair) {
            $imported_id = $pair['imported_id'];
            $coupon_id = $pair['coupon_id'];
            
            // Verificar se o cupom Couponis ainda existe
            if (!get_post($coupon_id)) {
                error_log("🗑️ [Couponis Mapper] Cupom Couponis não existe mais: {$coupon_id}, removendo referência");
                delete_post_meta($imported_id, 'converted_to_couponis');
                
                // Re-converter
                $result = $this->convert_single_coupon($imported_id);
                if ($result['success']) {
                    $reconverted++;
                    $details[] = "Cupom {$imported_id} re-convertido (cupom anterior {$coupon_id} não existia)";
                } else {
                    $errors++;
                    $details[] = "Erro ao re-converter cupom {$imported_id}: {$result['message']}";
                }
                continue;
            }
            
            // Verificar qualidade do mapeamento
            if (!$force_reconvert) {
                $debug_info = $this->debug_coupon_mapping($imported_id);
                $mapping_status = $debug_info['mapping_status'];
                
                if ($mapping_status['complete'] && $mapping_status['score'] >= 70) {
                    $skipped++;
                    continue; // Pular cupons que já estão bem mapeados
                }
            }
            
            // Re-mapear dados
            try {
                $imported_data = $this->extract_imported_data($imported_id);
                $this->map_coupon_meta($coupon_id, $imported_data);
                $this->map_coupon_taxonomies($coupon_id, $imported_data);
                
                $reconverted++;
                $details[] = "Cupom {$imported_id} -> {$coupon_id} re-mapeado com sucesso";
                
            } catch (Exception $e) {
                $errors++;
                $details[] = "Erro ao re-mapear cupom {$imported_id}: " . $e->getMessage();
            }
        }
        
        return array(
            'success' => true,
            'reconverted' => $reconverted,
            'skipped' => $skipped,
            'errors' => $errors,
            'total_processed' => count($converted_pairs),
            'details' => $details,
            'message' => sprintf('Processados %d cupons: %d re-convertidos, %d ignorados, %d erros', 
                count($converted_pairs), $reconverted, $skipped, $errors)
        );
    }
    
    /**
     * Obtém informações detalhadas de um cupom convertido para debug - VERSÃO MELHORADA
     */
    public function debug_coupon_mapping($imported_id) {
        $imported_post = get_post($imported_id);
        if (!$imported_post || $imported_post->post_type !== 'imported_coupon') {
            return array('error' => 'Cupom importado não encontrado');
        }
        
        $coupon_id = get_post_meta($imported_id, 'converted_to_couponis', true);
        if (empty($coupon_id)) {
            return array('error' => 'Cupom não foi convertido ainda');
        }
        
        $coupon_post = get_post($coupon_id);
        if (!$coupon_post) {
            return array('error' => 'Cupom convertido não existe mais');
        }
        
        // Dados do cupom importado
        $imported_data = $this->extract_imported_data($imported_id);
        
        // Dados do cupom convertido - buscar todos os meta fields
        $converted_meta = get_post_meta($coupon_id);
        
        // Verificar campos específicos do Couponis
        $couponis_fields = array(
            'ctype' => get_post_meta($coupon_id, 'ctype', true),
            'coupon_code' => get_post_meta($coupon_id, 'coupon_code', true),
            'coupon_affiliate' => get_post_meta($coupon_id, 'coupon_affiliate', true),
            'coupon_spec_link' => get_post_meta($coupon_id, 'coupon_spec_link', true),
            'coupon_url' => get_post_meta($coupon_id, 'coupon_url', true),
            'exclusive' => get_post_meta($coupon_id, 'exclusive', true),
            'expire' => get_post_meta($coupon_id, 'expire', true),
        );
        
        // Verificar taxonomias
        $taxonomies = array(
            'coupon-category' => wp_get_object_terms($coupon_id, 'coupon-category', array('fields' => 'names')),
            'coupon-store' => wp_get_object_terms($coupon_id, 'coupon-store', array('fields' => 'names')),
        );
        
        return array(
            'imported_id' => $imported_id,
            'coupon_id' => $coupon_id,
            'imported_data' => $imported_data,
            'couponis_fields' => $couponis_fields,
            'taxonomies' => $taxonomies,
            'all_meta' => $converted_meta,
            'coupon_post' => array(
                'title' => $coupon_post->post_title,
                'content' => $coupon_post->post_content,
                'status' => $coupon_post->post_status,
                'type' => $coupon_post->post_type
            ),
            'mapping_status' => $this->check_mapping_completeness($couponis_fields, $imported_data)
        );
    }
    
    /**
     * Verifica se o mapeamento está completo
     */
    private function check_mapping_completeness($couponis_fields, $imported_data) {
        $issues = array();
        $warnings = array();
        
        // Verificar tipo de cupom
        if (empty($couponis_fields['ctype'])) {
            $issues[] = 'Campo ctype não definido';
        }
        
        // Verificar links de afiliado
        if (empty($couponis_fields['coupon_affiliate'])) {
            $issues[] = 'Campo coupon_affiliate não definido';
        }
        
        if (empty($couponis_fields['coupon_spec_link'])) {
            $issues[] = 'Campo coupon_spec_link não definido';
        }
        
        // Verificar código para cupons
        $ctype = is_array($couponis_fields['ctype']) ? $couponis_fields['ctype']['cmb-field-0'] ?? '' : $couponis_fields['ctype'];
        if ($ctype == 1 && empty($couponis_fields['coupon_code'])) {
            $issues[] = 'Cupom tipo 1 sem código definido';
        }
        
        // Verificar URL para ofertas
        if ($ctype == 3 && empty($couponis_fields['coupon_url'])) {
            $warnings[] = 'Oferta tipo 3 sem coupon_url definido';
        }
        
        // Verificar data de expiração
        if (empty($couponis_fields['expire']) && !empty($imported_data['expiration'])) {
            $warnings[] = 'Data de expiração não mapeada';
        }
        
        return array(
            'complete' => empty($issues),
            'issues' => $issues,
            'warnings' => $warnings,
            'score' => $this->calculate_mapping_score($couponis_fields, $imported_data)
        );
    }
    
    /**
     * Calcula score de completude do mapeamento (0-100)
     */
    private function calculate_mapping_score($couponis_fields, $imported_data) {
        $total_fields = 0;
        $mapped_fields = 0;
        
        // Campos obrigatórios
        $required_fields = array('ctype', 'coupon_affiliate', 'coupon_spec_link');
        foreach ($required_fields as $field) {
            $total_fields++;
            if (!empty($couponis_fields[$field])) {
                $mapped_fields++;
            }
        }
        
        // Campos condicionais
        $ctype = is_array($couponis_fields['ctype']) ? $couponis_fields['ctype']['cmb-field-0'] ?? '' : $couponis_fields['ctype'];
        
        if ($ctype == 1) { // Cupom
            $total_fields++;
            if (!empty($couponis_fields['coupon_code'])) {
                $mapped_fields++;
            }
        }
        
        if ($ctype == 3) { // Oferta
            $total_fields++;
            if (!empty($couponis_fields['coupon_url'])) {
                $mapped_fields++;
            }
        }
        
        // Campos opcionais mas importantes
        $optional_fields = array('exclusive', 'expire');
        foreach ($optional_fields as $field) {
            $total_fields++;
            if (!empty($couponis_fields[$field])) {
                $mapped_fields++;
            }
        }
        
        return $total_fields > 0 ? round(($mapped_fields / $total_fields) * 100) : 0;
    }
    
    /**
     * Obtém estatísticas de conversão
     */
    public function get_conversion_stats() {
        global $wpdb;
        
        // Total de cupons importados
        $total_imported = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->posts} 
            WHERE post_type = 'imported_coupon'
        ");
        
        // Total convertidos
        $total_converted = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = 'converted_to_couponis'
        ");
        
        // Conversões por provedor
        $by_provider = $wpdb->get_results("
            SELECT pm2.meta_value as provider, COUNT(*) as count
            FROM {$wpdb->postmeta} pm1
            JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
            WHERE pm1.meta_key = 'converted_to_couponis'
            AND pm2.meta_key = 'imported_coupon_provider'
            GROUP BY pm2.meta_value
        ");
        
        return array(
            'total_imported' => intval($total_imported),
            'total_converted' => intval($total_converted),
            'conversion_rate' => $total_imported > 0 ? round(($total_converted / $total_imported) * 100, 2) : 0,
            'by_provider' => $by_provider
        );
    }
    
    /**
     * Mapeia os dados do cupom importado para os campos do Couponis
     */
    private function map_coupon_data($imported_coupon_id, $couponis_coupon_id) {
        // Obter dados do cupom importado
        $imported_data = $this->get_imported_coupon_data($imported_coupon_id);
        
        if (empty($imported_data)) {
            $this->logger->log('couponis_mapper', 'error', 'Dados do cupom importado não encontrados', array('imported_id' => $imported_coupon_id));
            return false;
        }

        error_log("🔧 [Couponis Mapper] Iniciando mapeamento de meta para cupom ID: " . $couponis_coupon_id);
        error_log("📋 [Couponis Mapper] Dados recebidos: " . print_r($imported_data, true));

        // Determinar tipo de cupom baseado nos dados
        $coupon_type = !empty($imported_data['code']) ? '1' : '3';
        if (isset($imported_data['coupon_type'])) {
            $coupon_type = strval($imported_data['coupon_type']);
        }

        // FORMATO CORRETO PARA CMB2: Salvar diretamente o valor, não array
        
        // 1. TIPO DE CUPOM (ctype) - CRÍTICO
        update_post_meta($couponis_coupon_id, 'ctype', $coupon_type);
        error_log("✅ [Couponis Mapper] ctype definido como: " . $coupon_type . " (" . ($coupon_type == '1' ? 'cupom' : 'oferta') . ")");

        // 2. LINKS DE AFILIADO
        if (!empty($imported_data['link']) || !empty($imported_data['deeplink'])) {
            $affiliate_link = !empty($imported_data['deeplink']) ? $imported_data['deeplink'] : $imported_data['link'];
            $affiliate_link = esc_url_raw($affiliate_link);
            
            update_post_meta($couponis_coupon_id, 'coupon_affiliate', $affiliate_link);
            update_post_meta($couponis_coupon_id, 'coupon_spec_link', $affiliate_link);
            error_log("✅ [Couponis Mapper] coupon_affiliate definido como: " . $affiliate_link);
            error_log("✅ [Couponis Mapper] coupon_spec_link definido como: " . $affiliate_link);
            
            // Para ofertas (tipo 3), também salvar como coupon_url
            if ($coupon_type === '3') {
                update_post_meta($couponis_coupon_id, 'coupon_url', $affiliate_link);
                error_log("✅ [Couponis Mapper] coupon_url definido como: " . $affiliate_link . " (oferta)");
            }
        }

        // 3. CÓDIGO DO CUPOM (apenas para tipo 1)
        if ($coupon_type === '1' && !empty($imported_data['code'])) {
            $coupon_code = sanitize_text_field($imported_data['code']);
            update_post_meta($couponis_coupon_id, 'coupon_code', $coupon_code);
            error_log("✅ [Couponis Mapper] coupon_code definido como: " . $coupon_code);
        }

        // 4. DATA DE EXPIRAÇÃO
        if (!empty($imported_data['expiration'])) {
            $expiration_date = $this->format_expiration_date($imported_data['expiration']);
            update_post_meta($couponis_coupon_id, 'expire', $expiration_date);
            error_log("✅ [Couponis Mapper] expire definido como: " . $expiration_date);
        }

        // 5. DATA DE INÍCIO
        if (!empty($imported_data['start_date'])) {
            $start_date = $this->format_expiration_date($imported_data['start_date']);
            update_post_meta($couponis_coupon_id, 'start_date', $start_date);
            error_log("✅ [Couponis Mapper] start_date definido como: " . $start_date);
        }

        // 6. EXCLUSIVIDADE
        $is_exclusive = !empty($imported_data['is_exclusive']) && $imported_data['is_exclusive'] == '1' ? '1' : '';
        if ($is_exclusive) {
            update_post_meta($couponis_coupon_id, 'exclusive', '1');
            error_log("✅ [Couponis Mapper] exclusive definido como: 1");
        }

        // 7. DESCONTO
        if (!empty($imported_data['discount'])) {
            $discount = sanitize_text_field($imported_data['discount']);
            update_post_meta($couponis_coupon_id, 'coupon_discount', $discount);
            error_log("✅ [Couponis Mapper] coupon_discount definido como: " . $discount);
        }

        // 8. NOME DA LOJA
        if (!empty($imported_data['advertiser'])) {
            $store_name = $this->map_store_name($imported_data['advertiser']);
            update_post_meta($couponis_coupon_id, 'store_name', $store_name);
            error_log("✅ [Couponis Mapper] store_name definido como: " . $store_name . " (original: " . $imported_data['advertiser'] . ")");
        }

        // 9. CAMPOS DE CONTROLE (para rastreamento)
        update_post_meta($couponis_coupon_id, 'imported_from_provider', $imported_data['provider']);
        update_post_meta($couponis_coupon_id, 'imported_external_id', $imported_data['external_id']);
        update_post_meta($couponis_coupon_id, 'imported_from_id', $imported_coupon_id);
        error_log("✅ [Couponis Mapper] Campos de controle definidos - Provider: " . $imported_data['provider'] . ", External ID: " . $imported_data['external_id']);

        error_log("🎯 [Couponis Mapper] Mapeamento de meta concluído para cupom ID: " . $couponis_coupon_id);
        
        // TESTE: Verificar se os campos foram salvos corretamente
        $this->test_coupon_fields($couponis_coupon_id);
        
        return true;
    }

    /**
     * Obtém dados do cupom importado
     */
    private function get_imported_coupon_data($imported_coupon_id) {
        $post = get_post($imported_coupon_id);
        if (!$post || $post->post_type !== 'imported_coupon') {
            return false;
        }
        
        return array(
            'title' => $post->post_title,
            'content' => $post->post_content,
            'excerpt' => $post->post_excerpt,
            'link' => get_post_meta($imported_coupon_id, 'imported_coupon_link', true),
            'code' => get_post_meta($imported_coupon_id, 'imported_coupon_code', true),
            'discount' => get_post_meta($imported_coupon_id, 'imported_coupon_discount', true),
            'expiration' => get_post_meta($imported_coupon_id, 'imported_coupon_expiration', true),
            'start_date' => get_post_meta($imported_coupon_id, 'imported_coupon_start_date', true),
            'advertiser' => get_post_meta($imported_coupon_id, 'imported_coupon_advertiser', true),
            'provider' => get_post_meta($imported_coupon_id, 'imported_coupon_provider', true),
            'external_id' => get_post_meta($imported_coupon_id, 'imported_coupon_external_id', true),
        );
    }

    /**
     * Formata a data de expiração para o formato esperado pelo Couponis
     */
    private function format_expiration_date($expiration) {
        // Tentar diferentes formatos de data
        $formats = array('Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'm/d/Y', 'Y/m/d');
        
        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $expiration);
            if ($date !== false) {
                // Retornar no formato esperado pelo Couponis: m/d/Y H:i:s
                return $date->format('m/d/Y 23:59:59');
            }
        }
        
        // Se não conseguir converter, tentar strtotime
        $timestamp = strtotime($expiration);
        if ($timestamp !== false) {
            return date('m/d/Y 23:59:59', $timestamp);
        }
        
        // Fallback: data atual + 30 dias
        return date('m/d/Y 23:59:59', strtotime('+30 days'));
    }
    
    /**
     * Testa e verifica se os campos estão sendo salvos corretamente
     */
    public function test_coupon_fields($coupon_id) {
        error_log("🔍 [Couponis Mapper] TESTE - Verificando campos do cupom ID: " . $coupon_id);
        
        $fields_to_check = array(
            'ctype' => 'Tipo de Cupom',
            'coupon_code' => 'Código do Cupom',
            'coupon_url' => 'URL da Oferta',
            'coupon_affiliate' => 'Link de Afiliado',
            'coupon_spec_link' => 'Link Específico',
            'expire' => 'Data de Expiração',
            'exclusive' => 'Exclusivo',
            'store_name' => 'Nome da Loja'
        );
        
        foreach ($fields_to_check as $field => $label) {
            $value = get_post_meta($coupon_id, $field, true);
            $type = gettype($value);
            
            if (is_array($value)) {
                error_log("❌ [Couponis Mapper] TESTE - {$label} ({$field}): ARRAY - " . print_r($value, true));
            } else {
                error_log("✅ [Couponis Mapper] TESTE - {$label} ({$field}): {$type} - '{$value}'");
            }
        }
        
        // Verificar também todos os meta fields do cupom
        $all_meta = get_post_meta($coupon_id);
        error_log("📋 [Couponis Mapper] TESTE - Todos os meta fields: " . print_r($all_meta, true));
        
        return $all_meta;
    }
}