<?php
/**
 * AI Helper
 * Provides integration with OpenAI and Gemini to rewrite coupon titles and descriptions
 */

namespace CouponImporter;

if (!defined('ABSPATH')) {
    exit;
}

class AIHelper {
    /**
     * Get AI settings from options
     */
    private function get_settings() {
        $settings = get_option('coupon_importer_settings', array());
        return array(
            'provider' => sanitize_text_field($settings['ai_provider'] ?? ''),
            'api_key'  => trim($settings['ai_api_key'] ?? ''),
            'model'    => sanitize_text_field($settings['ai_model'] ?? ''),
        );
    }

    /* -------------------------------------------------------------------------
     * TÍTULOS - VERSÃO MELHORADA
     * ---------------------------------------------------------------------- */

    /**
     * Reescreve títulos de cupons (versão em massa) - MELHORADA
     */
    public function rewrite_coupon_titles(array $coupon_ids) {
        $coupon_ids = array_filter(array_map('absint', $coupon_ids));
        if (empty($coupon_ids)) {
            return array('success' => false, 'message' => __('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }

        $inputs = [];
        foreach ($coupon_ids as $id) {
            $post = get_post($id);
            if ($post && $post->post_type === 'imported_coupon') {
                // Buscar nome da loja nos metadados do cupom importado
                $store = get_post_meta($id, 'imported_coupon_advertiser', true);
                
                // Se não encontrar, tentar buscar em outros campos
                if (empty($store)) {
                    $store = get_post_meta($id, 'coupon-store', true);
                }
                
                $inputs[] = [
                    'title' => wp_strip_all_tags($post->post_title),
                    'store' => wp_strip_all_tags($store ?: 'Loja'),
                ];
            }
        }

        if (empty($inputs)) {
            return array('success' => false, 'message' => __('Não há títulos válidos para reescrever.', '7k-coupons-importer'));
        }

        $rewritten = $this->rewrite_titles_via_ai($inputs);
        if (!$rewritten['success']) return $rewritten;

        $new_titles = $rewritten['titles'];
        $updated = [];
        foreach ($coupon_ids as $i => $id) {
            if (!empty($new_titles[$i])) {
                $new_title = sanitize_text_field($new_titles[$i]);
                wp_update_post(['ID' => $id, 'post_title' => $new_title]);
                $updated[$id] = $new_title;
            }
        }

        return array('success' => true, 'results' => $updated);
    }

    /**
     * Chama IA para reescrever títulos - PROMPT MELHORADO
     * @param array $inputs [['title' => ..., 'store' => ...], ...]
     */
    public function rewrite_titles_via_ai(array $inputs) {
        $settings = $this->get_settings();
        if (empty($settings['provider']) || empty($settings['api_key'])) {
            return array('success' => false, 'message' => __('Configuração de IA ausente. Defina provedor e API key em Configurações.', '7k-coupons-importer'));
        }

        $prompt = "Você é um especialista em marketing digital e copywriting para e-commerce brasileiro.\\n\\n".
            "TAREFA: Reescreva cada título de cupom/oferta seguindo estas diretrizes:\\n\\n".
            "REGRAS OBRIGATÓRIAS:\\n".
            "- SEMPRE inclua o nome da loja no início do título\\n".
            "- Mantenha entre 8-15 palavras\\n".
            "- Use linguagem natural e atrativa para o público brasileiro\\n".
            "- Destaque claramente o benefício (desconto, frete grátis, cashback, etc.)\\n".
            "- NÃO use emojis, aspas ou caracteres especiais\\n".
            "- NÃO use palavras como 'Cupom', 'Código', 'Oferta' no título\\n".
            "- Seja direto e claro sobre a vantagem\\n".
            "- Use formato: [LOJA]: [BENEFÍCIO] em [PRODUTO/CATEGORIA]\\n\\n".
            "FORMATO DE RESPOSTA: Uma linha por título, na mesma ordem dos inputs.\\n\\n".
            "EXEMPLOS CORRETOS:\\n".
            "- Loja: Nike | Título: 20% OFF em tênis esportivos\\n".
            "  → Nike: 20% de desconto em tênis esportivos\\n\\n".
            "- Loja: Amazon | Título: Frete grátis acima de R$ 100\\n".
            "  → Amazon: Frete grátis em compras acima de R$ 100\\n\\n".
            "- Loja: Netshoes | Título: Até 50% OFF em calçados\\n".
            "  → Netshoes: Até 50% de desconto em calçados\\n\\n".
            "TÍTULOS PARA REESCREVER:\\n\\n";

        foreach ($inputs as $i => $data) {
            $prompt .= "- Loja: {$data['store']} | Título: {$data['title']}\\n";
        }

        return $this->call_ai($settings, $prompt, 'titles');
    }

    /* -------------------------------------------------------------------------
     * DESCRIÇÕES - NOVA FUNCIONALIDADE
     * ---------------------------------------------------------------------- */

    /**
     * Reescreve descrições de cupons usando IA - NOVA FUNCIONALIDADE
     * @param array $coupon_ids
     * @return array
     */
    public function rewrite_coupon_descriptions(array $coupon_ids) {
        if (empty($coupon_ids)) {
            return array('success' => false, 'message' => __('Nenhum cupom selecionado.', '7k-coupons-importer'));
        }

        // Preparar dados para IA
        $inputs = array();
        foreach ($coupon_ids as $coupon_id) {
            $post = get_post($coupon_id);
            if (!$post || $post->post_type !== 'imported_coupon') {
                continue;
            }

            $store = get_post_meta($coupon_id, 'imported_coupon_advertiser', true);
            $description = get_post_meta($coupon_id, 'imported_coupon_description', true) ?: $post->post_content;

            if (!empty($store) && !empty($description)) {
                $inputs[] = array(
                    'coupon_id' => $coupon_id,
                    'store' => $store,
                    'description' => $description
                );
            }
        }

        if (empty($inputs)) {
            return array('success' => false, 'message' => __('Nenhum cupom válido encontrado para reescrita.', '7k-coupons-importer'));
        }

        // Chamar IA
        $ai_result = $this->rewrite_descriptions_via_ai($inputs);
        if (!$ai_result['success']) {
            return $ai_result;
        }

        // Aplicar resultados
        $results = array();
        $descriptions = explode("\n\n", trim($ai_result['content']));
        
        foreach ($inputs as $index => $input) {
            if (isset($descriptions[$index]) && !empty(trim($descriptions[$index]))) {
                $new_description = trim($descriptions[$index]);
                
                // Atualizar descrição
                update_post_meta($input['coupon_id'], 'imported_coupon_description', $new_description);
                
                // Atualizar também o post_content
                wp_update_post(array(
                    'ID' => $input['coupon_id'],
                    'post_content' => $new_description
                ));
                
                $results[] = array(
                    'coupon_id' => $input['coupon_id'],
                    'original' => $input['description'],
                    'rewritten' => $new_description
                );
                
                $this->logger->log('ai_helper', 'description_rewritten', 
                    sprintf('Descrição reescrita para cupom %d', $input['coupon_id']), 
                    array('coupon_id' => $input['coupon_id'], 'original' => $input['description'], 'rewritten' => $new_description)
                );
            }
        }

        return array(
            'success' => true,
            'results' => $results,
            'message' => sprintf(__('%d descrições reescritas com sucesso.', '7k-coupons-importer'), count($results))
        );
    }

    /**
     * Chama IA para reescrever descrições - PROMPT MELHORADO
     * @param array $inputs [['description' => ..., 'store' => ...], ...]
     */
    public function rewrite_descriptions_via_ai(array $inputs) {
        $settings = $this->get_settings();
        if (empty($settings['provider']) || empty($settings['api_key'])) {
            return array('success' => false, 'message' => __('Configuração de IA ausente. Defina provedor e API key em Configurações.', '7k-coupons-importer'));
        }

        $prompt = "Você é um copywriter especializado em e-commerce brasileiro e marketing de cupons.\\n\\n".
            "TAREFA: Reescreva cada descrição de cupom/oferta seguindo estas diretrizes:\\n\\n".
            "REGRAS OBRIGATÓRIAS:\\n".
            "- Mencione a loja de forma natural no texto\\n".
            "- Destaque claramente o benefício principal (desconto, frete grátis, cashback, etc.)\\n".
            "- Use 2-4 frases curtas e diretas\\n".
            "- Inclua call-to-action sutil (ex: 'Aproveite agora', 'Garanta já', 'Não perca')\\n".
            "- Mantenha tom persuasivo mas profissional\\n".
            "- Use linguagem adequada ao público brasileiro\\n".
            "- NÃO use emojis ou caracteres especiais\\n".
            "- NÃO repita informações desnecessárias\\n".
            "- Foque no valor e economia para o cliente\\n".
            "- Crie senso de urgência quando apropriado\\n\\n".
            "FORMATO DE RESPOSTA: Uma descrição por cupom, separadas por linha dupla (\\n\\n).\\n\\n".
            "EXEMPLOS CORRETOS:\\n".
            "- Loja: Nike | Descrição: Desconto de 20% em tênis\\n".
            "  → Aproveite 20% de desconto em toda linha de tênis Nike. Válido para modelos selecionados de corrida e lifestyle. Garanta já o seu e economize na compra dos melhores calçados esportivos.\\n\\n".
            "- Loja: Amazon | Descrição: Frete grátis\\n".
            "  → Frete grátis em toda Amazon para compras acima de R$ 100. Receba seus produtos sem custo adicional de entrega em todo o Brasil. Aproveite esta oportunidade e economize ainda mais!\\n\\n".
            "DESCRIÇÕES PARA REESCREVER:\\n\\n";

        foreach ($inputs as $data) {
            $prompt .= "- Loja: {$data['store']} | Descrição: {$data['description']}\\n\\n";
        }

        return $this->call_ai($settings, $prompt, 'descriptions');
    }

    /* -------------------------------------------------------------------------
     * CORE - Mantido igual
     * ---------------------------------------------------------------------- */

    private function call_ai($settings, $content, $type = 'titles') {
        $provider = $settings['provider'];
        $api_key = $settings['api_key'];
        $model   = $settings['model'] ?: ($provider === 'gemini' ? 'gemini-1.5-flash' : 'gpt-4o-mini');

        if ($provider === 'openai') {
            return $this->call_openai($api_key, $model, $content, $type);
        } elseif ($provider === 'gemini') {
            return $this->call_gemini($api_key, $model, $content, $type);
        }
        return ['success' => false, 'message' => __('Provedor de IA inválido.', '7k-coupons-importer')];
    }

    /**
     * Chamada OpenAI
     */
    private function call_openai($api_key, $model, $content, $type) {
        $endpoint = 'https://api.openai.com/v1/chat/completions';
        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => 'Você é um assistente de marketing especializado em cupons e ofertas.'],
                ['role' => 'user', 'content' => $content],
            ],
            'temperature' => 0.5,
        ];

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 60,
            'body' => wp_json_encode($body),
        ]);

        return $this->parse_ai_response($response, $type, 'OpenAI');
    }

    /**
     * Chamada Gemini
     */
    private function call_gemini($api_key, $model, $content, $type) {
        $endpoint = sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s', rawurlencode($model), rawurlencode($api_key));
        $body = ['contents' => [['parts' => [['text' => $content]]]]];

        $response = wp_remote_post($endpoint, [
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => 60,
            'body' => wp_json_encode($body),
        ]);

        return $this->parse_ai_response($response, $type, 'Gemini');
    }

    /**
     * Trata resposta de IA genérica
     */
    private function parse_ai_response($response, $type, $source) {
        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true);

        if ($code >= 400) {
            $msg = $json['error']['message'] ?? "Erro na API {$source}";
            return ['success' => false, 'message' => $msg];
        }

        // Extrair texto
        $text = '';
        if ($source === 'OpenAI') {
            $text = trim($json['choices'][0]['message']['content'] ?? '');
        } else {
            $text = trim($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
        }

        if ($text === '') {
            return ['success' => false, 'message' => "Resposta vazia da {$source}."];
        }

        // Converter em array baseado no tipo
        if ($type === 'descriptions') {
            // Para descrições, separar por linha dupla
            $lines = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $text))));
        } else {
            // Para títulos, separar por linha simples
            $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        }
        
        return ['success' => true, $type => $lines];
    }
}