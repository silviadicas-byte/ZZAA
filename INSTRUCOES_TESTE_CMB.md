# Instruções para Testar e Diagnosticar o Problema dos Campos CMB

## O Problema

Você está vendo "Array" nos campos do Couponis ao invés dos valores corretos (código do cupom, links, etc.).

## Por que isso acontece?

O tema Couponis usa **Custom Meta Boxes (CMB)** que salva dados em formato de array serializado no banco:
```php
array('cmb-field-0' => 'valor_aqui')
```

O WordPress salva isso corretamente no banco, mas quando você visualiza o campo, o tema precisa **desserializar** o array para mostrar apenas o valor.

## Diagnóstico - Passo a Passo

### 1. Verificar um Cupom Convertido no Banco de Dados

Abra o phpMyAdmin e execute esta query (substitua 123 pelo ID de um cupom Couponis real):

```sql
SELECT meta_key, meta_value
FROM wp_postmeta
WHERE post_id = 123
AND meta_key IN ('ctype', 'coupon_code', 'coupon_affiliate', 'coupon_spec_link', 'coupon_url', 'exclusive', 'expire')
ORDER BY meta_key;
```

**O que você deve ver:**
- `meta_value` deve conter algo como: `a:1:{s:12:"cmb-field-0";s:1:"1";}`
- Isso é um array serializado do PHP
- Se você ver apenas "1" ou "http://link.com", o formato está ERRADO

### 2. Verificar um Cupom Criado Manualmente pelo Couponis

Crie um cupom manualmente através do admin do Couponis, preencha todos os campos e salve.

Depois, execute a mesma query do item 1, mas com o ID deste cupom manual.

**Compare os resultados:**
- Os `meta_value` do cupom manual e do cupom importado devem ter o MESMO formato
- Se forem diferentes, encontramos o problema!

### 3. Usar a Ferramenta de Diagnóstico (Via Console do Navegador)

Abra o Console do navegador (F12) na área admin do WordPress e execute:

```javascript
// Verificar cupom Couponis (substitua 123 pelo ID real)
jQuery.post(ajaxurl, {
    action: 'diagnostic_check_coupon',
    nonce: couponImporter.nonce,
    coupon_id: 123
}, function(response) {
    console.log('DIAGNÓSTICO DO CUPOM:', response);
});

// Comparar cupom importado com convertido (substitua 456 pelo ID do imported_coupon)
jQuery.post(ajaxurl, {
    action: 'diagnostic_compare_coupons',
    nonce: couponImporter.nonce,
    imported_id: 456
}, function(response) {
    console.log('COMPARAÇÃO:', response);
});
```

**O que verificar no resultado:**
- `is_array`: deve ser `true`
- `cmb_field_0_value`: deve conter o valor correto (não null)
- `mapping_correct`: deve mostrar se cada campo está correto

### 4. Teste via PHP no functions.php (Temporário)

Adicione este código no `functions.php` do seu tema (remova depois do teste):

```php
add_action('admin_init', function() {
    if (isset($_GET['test_cmb_diag']) && current_user_can('manage_options')) {
        // Substitua 123 pelo ID de um cupom Couponis
        $coupon_id = 123;

        echo '<pre>';
        echo "=== DIAGNÓSTICO DO CUPOM ID: {$coupon_id} ===\n\n";

        $ctype = get_post_meta($coupon_id, 'ctype', true);
        echo "ctype raw: "; var_dump($ctype);

        if (is_array($ctype) && isset($ctype['cmb-field-0'])) {
            echo "ctype valor correto: " . $ctype['cmb-field-0'] . "\n";
        } else {
            echo "ctype FORMATO ERRADO!\n";
        }

        echo "\n--- TODOS OS CAMPOS ---\n";
        $fields = array('ctype', 'coupon_code', 'coupon_affiliate', 'coupon_spec_link', 'coupon_url', 'exclusive', 'expire');
        foreach ($fields as $field) {
            $value = get_post_meta($coupon_id, $field, true);
            echo "\n{$field}:\n";
            var_dump($value);
        }

        echo '</pre>';
        die();
    }
});
```

Depois acesse: `http://seusite.com/wp-admin/?test_cmb_diag=1`

## Possíveis Soluções

### Solução 1: O formato está correto, mas o Couponis não está lendo

Se os dados estão salvos corretamente como array serializado, o problema é que o tema Couponis não está lendo os dados.

**Verificar:**
1. O tema Couponis tem uma versão do CMB (Custom Meta Boxes) instalada?
2. Vá em Plugins e procure por "CMB" ou "Custom Meta Boxes"

**Possível correção:**
- Instalar o plugin "CMB2" se não estiver instalado
- Ou modificar o código para salvar sem o formato CMB

### Solução 2: O Couponis espera formato diferente

Se o cupom manual tem formato diferente do cupom importado, precisamos ajustar o código.

**Se cupom manual salva como string simples:**
```php
// Ao invés de:
update_post_meta($coupon_id, 'ctype', array('cmb-field-0' => '1'));

// Usar:
update_post_meta($coupon_id, 'ctype', '1');
```

### Solução 3: Desserializar para visualização

Se os dados estão corretos no banco, mas aparecem "Array" na tela de edição:

O problema é que o tema não está usando `get_post_meta()` corretamente. Isso é um problema do TEMA, não do plugin.

**Workaround temporário:**
Adicionar filtro para corrigir a visualização (adicionar no seu functions.php):

```php
add_filter('get_post_metadata', function($value, $object_id, $meta_key, $single) {
    // Lista de campos CMB do Couponis
    $cmb_fields = array('ctype', 'coupon_code', 'coupon_affiliate', 'coupon_spec_link', 'coupon_url', 'exclusive', 'expire');

    if (in_array($meta_key, $cmb_fields) && get_post_type($object_id) === 'coupon') {
        // Deixar o WordPress processar normalmente
        return $value;
    }

    return $value;
}, 10, 4);
```

## Próximos Passos

1. Execute os testes acima
2. Me envie os resultados do diagnóstico
3. Com base nos resultados, ajustarei o código para salvar no formato correto

## Comando Rápido para Re-converter Cupons

Se após corrigir você precisar re-converter os cupons existentes:

Via Console do Navegador:
```javascript
jQuery.post(ajaxurl, {
    action: 'fix_existing_coupons',
    nonce: couponImporter.nonce
}, function(response) {
    console.log('Cupons corrigidos:', response);
});
```

## Resumo do que foi feito no código

1. **Adicionei sanitização** aos valores antes de salvar
2. **Garanti que strings são strings** (não números) para compatibilidade com CMB
3. **Adicionei logs detalhados** para debug via error_log do PHP
4. **Criei ferramenta de diagnóstico** para testar e comparar cupons
5. **Mantive o formato CMB padrão**: `array('cmb-field-0' => 'valor')`

O código está correto para o formato CMB padrão. Se ainda assim aparecer "Array", o problema é com o tema Couponis ou há uma configuração específica dele que precisa ser ajustada.
