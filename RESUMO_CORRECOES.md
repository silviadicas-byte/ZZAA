# Resumo das Correções - Mapeamento de Campos Couponis

## Problema Identificado

Você relatou que os campos do tema Couponis estavam mostrando a palavra "Array" ao invés dos dados corretos dos cupons (códigos, links, datas, etc.).

## Análise do Problema

O tema Couponis utiliza **Custom Meta Boxes (CMB)** que salva metadados em um formato específico:
- Formato CMB: `array('cmb-field-0' => 'valor')`
- Este array é serializado automaticamente pelo WordPress no banco de dados
- Quando visualizado incorretamente, aparece como "Array" ao invés do valor

## Correções Implementadas

### 1. Ajustes no Mapeamento de Metadados (`class-couponis-mapper.php`)

#### Campos Corrigidos:

**Tipo de Cupom (ctype)**
- ✅ Salva como string '1' para cupons com código
- ✅ Salva como string '3' para ofertas sem código
- ✅ Formato CMB: `array('cmb-field-0' => '1')` ou `array('cmb-field-0' => '3')`

**Código do Cupom (coupon_code)**
- ✅ Apenas para cupons com código (ctype = 1)
- ✅ Sanitizado com `sanitize_text_field()`
- ✅ Formato CMB: `array('cmb-field-0' => 'CODIGO123')`

**Link de Afiliado (coupon_affiliate)**
- ✅ Usa `deeplink` se disponível, senão usa `link`
- ✅ Sanitizado com `esc_url_raw()`
- ✅ Formato CMB: `array('cmb-field-0' => 'https://...')`

**Link Específico (coupon_spec_link)**
- ✅ Mesmo valor que coupon_affiliate
- ✅ Formato CMB: `array('cmb-field-0' => 'https://...')`

**Link do Cupom (coupon_url)**
- ✅ Apenas para ofertas (ctype = 3)
- ✅ Mesmo valor dos links de afiliado
- ✅ Formato CMB: `array('cmb-field-0' => 'https://...')`

**Exclusividade (exclusive)**
- ✅ Salva como '1' se exclusivo, vazio se não
- ✅ Formato CMB: `array('cmb-field-0' => '1')` ou não salva

**Data de Expiração (expire)**
- ✅ Formato: `MM/DD/YYYY 23:59:59` (exemplo: `10/16/2025 23:59:59`)
- ✅ Formato CMB: `array('cmb-field-0' => '10/16/2025 23:59:59')`

### 2. Campos de Compatibilidade Adicional

Para garantir máxima compatibilidade, adicionei campos duplicados com valores diretos:
- `_coupon_code_direct`: Valor direto do código (sem CMB)
- `_coupon_affiliate_direct`: Valor direto do link (sem CMB)
- `_coupon_spec_link_direct`: Valor direto do link específico (sem CMB)
- `_coupon_url_direct`: Valor direto do link da oferta (sem CMB)

### 3. Logs Detalhados para Debug

Todos os campos agora geram logs detalhados em `wp-content/debug.log`:
- ✅ Início do mapeamento
- ✅ Dados recebidos
- ✅ Cada campo salvo individualmente
- ✅ Valores aplicados
- ✅ Conclusão do mapeamento

Para ativar os logs, garanta que o `wp-config.php` tenha:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

### 4. Ferramenta de Diagnóstico

Criei a classe `CouponisDiagnostic` que permite:
- ✅ Verificar como os dados estão salvos no banco
- ✅ Comparar cupom importado com cupom convertido
- ✅ Validar se o mapeamento está correto
- ✅ Testar salvamento de campos CMB

**Como usar via Console do Navegador:**
```javascript
// Verificar cupom (substitua 123 pelo ID real do cupom Couponis)
jQuery.post(ajaxurl, {
    action: 'diagnostic_check_coupon',
    nonce: couponImporter.nonce,
    coupon_id: 123
}, function(response) {
    console.log('DIAGNÓSTICO:', response);
});

// Comparar cupom importado com convertido (ID do imported_coupon)
jQuery.post(ajaxurl, {
    action: 'diagnostic_compare_coupons',
    nonce: couponImporter.nonce,
    imported_id: 456
}, function(response) {
    console.log('COMPARAÇÃO:', response);
});
```

## Mapeamento Completo dos Campos

| Campo Couponis | Valor Salvo | Origem dos Dados |
|----------------|-------------|------------------|
| `ctype` | '1' (cupom) ou '3' (oferta) | Baseado na presença de código |
| `coupon_code` | Código do cupom | `imported_coupon_code` |
| `coupon_affiliate` | Link de afiliado | `deeplink` ou `imported_coupon_link` |
| `coupon_spec_link` | Link específico | Mesmo que `coupon_affiliate` |
| `coupon_url` | Link da oferta | Mesmo que `coupon_affiliate` (só para ofertas) |
| `exclusive` | '1' ou vazio | `is_exclusive` |
| `expire` | Data formatada | `imported_coupon_expiration` |
| `coupon_discount` | Desconto | `imported_coupon_discount` |
| `coupon_store_name` | Nome da loja | `imported_coupon_advertiser` (com mapeamento) |

## Próximos Passos

### Se ainda aparecer "Array":

1. **Execute o Diagnóstico** usando as ferramentas fornecidas
2. **Verifique os logs** em `wp-content/debug.log`
3. **Compare com cupom manual** do Couponis para ver o formato esperado
4. **Leia o arquivo** `INSTRUCOES_TESTE_CMB.md` para testes detalhados

### Para Re-converter Cupons Existentes:

```javascript
// Via Console do Navegador no Admin do WordPress
jQuery.post(ajaxurl, {
    action: 'fix_existing_coupons',
    nonce: couponImporter.nonce
}, function(response) {
    console.log('Resultado:', response);
    alert('Cupons corrigidos: ' + response.data.fixed);
});
```

## Arquivos Modificados

1. ✅ `/includes/class-couponis-mapper.php` - Correção do mapeamento
2. ✅ `/includes/class-couponis-diagnostic.php` - Nova ferramenta de diagnóstico (CRIADO)
3. ✅ `/includes/class-plugin.php` - Adicionados endpoints AJAX para diagnóstico
4. ✅ `INSTRUCOES_TESTE_CMB.md` - Guia de testes (CRIADO)
5. ✅ `RESUMO_CORRECOES.md` - Este arquivo (CRIADO)

## Notas Importantes

1. **Formato CMB é Padrão**: O WordPress salva arrays serializados automaticamente
2. **Valores são Strings**: Todos os valores são convertidos para string para compatibilidade
3. **Sanitização**: Todos os valores são sanitizados antes de salvar
4. **Compatibilidade**: Salvamos em formato CMB E formato direto para máxima compatibilidade

## Suporte

Se o problema persistir após essas correções:

1. Execute o diagnóstico completo conforme `INSTRUCOES_TESTE_CMB.md`
2. Compartilhe o output do diagnóstico
3. Verifique se há alguma versão específica do CMB instalada como plugin
4. Compare o formato de salvamento com um cupom criado manualmente no Couponis

O código agora está preparado para salvar corretamente no formato esperado pelo tema Couponis!
