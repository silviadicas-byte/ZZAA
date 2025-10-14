jQuery(document).ready(function($) {
    
    // Salvar mapeamento existente
    $('.save-mapping').on('click', function() {
        var $row = $(this).closest('tr');
        var type = $row.data('type');
        var original = $row.data('original');
        var mapped = $row.find('.mapped-name').val();
        
        if (!mapped.trim()) {
            alert(couponMapperAjax.strings.fill_fields);
            return;
        }
        
        saveMappingAjax(type, original, mapped, $(this));
    });
    
    // Remover mapeamento
    $('.remove-mapping').on('click', function() {
        if (!confirm(couponMapperAjax.strings.confirm_remove)) {
            return;
        }
        
        var $row = $(this).closest('tr');
        var type = $row.data('type');
        var original = $row.data('original');
        
        removeMappingAjax(type, original, $row);
    });
    
    // Adicionar novo mapeamento de loja
    $('#add-store-mapping').on('click', function() {
        var original = $('#new-store-original').val().trim();
        var mapped = $('#new-store-mapped').val().trim();
        
        if (!original || !mapped) {
            alert(couponMapperAjax.strings.fill_fields);
            return;
        }
        
        addNewMapping('store', original, mapped, '#store-mappings-table tbody');
    });
    
    // Adicionar novo mapeamento de categoria
    $('#add-category-mapping').on('click', function() {
        var original = $('#new-category-original').val().trim();
        var mapped = $('#new-category-mapped').val().trim();
        
        if (!original || !mapped) {
            alert(couponMapperAjax.strings.fill_fields);
            return;
        }
        
        addNewMapping('category', original, mapped, '#category-mappings-table tbody');
    });
    
    // Exportar mapeamentos
    $('#export-mappings').on('click', function() {
        $.post(couponMapperAjax.ajaxurl, {
            action: 'export_coupon_mappings',
            nonce: couponMapperAjax.nonce
        }, function(response) {
            if (response.success) {
                var dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(response.data));
                var downloadAnchorNode = document.createElement('a');
                downloadAnchorNode.setAttribute("href", dataStr);
                downloadAnchorNode.setAttribute("download", "coupon-mappings-" + new Date().toISOString().slice(0,10) + ".json");
                document.body.appendChild(downloadAnchorNode);
                downloadAnchorNode.click();
                downloadAnchorNode.remove();
                
                showNotice(couponMapperAjax.strings.exported, 'success');
            } else {
                showNotice(response.data || couponMapperAjax.strings.error, 'error');
            }
        });
    });
    
    // Importar mapeamentos
    $('#import-mappings').on('click', function() {
        $('#import-mappings-file').click();
    });
    
    $('#import-mappings-file').on('change', function() {
        var file = this.files[0];
        if (!file) return;
        
        var reader = new FileReader();
        reader.onload = function(e) {
            try {
                var data = JSON.parse(e.target.result);
                
                $.post(couponMapperAjax.ajaxurl, {
                    action: 'import_coupon_mappings',
                    nonce: couponMapperAjax.nonce,
                    data: JSON.stringify(data)
                }, function(response) {
                    if (response.success) {
                        showNotice(couponMapperAjax.strings.imported, 'success');
                        location.reload(); // Recarregar para mostrar novos mapeamentos
                    } else {
                        showNotice(response.data || couponMapperAjax.strings.error, 'error');
                    }
                });
                
            } catch (error) {
                showNotice(couponMapperAjax.strings.invalid_file, 'error');
            }
        };
        reader.readAsText(file);
    });
    
    // Função para salvar mapeamento via AJAX
    function saveMappingAjax(type, original, mapped, $button) {
        var originalText = $button.text();
        $button.text('Salvando...').prop('disabled', true);
        
        $.post(couponMapperAjax.ajaxurl, {
            action: 'save_coupon_mappings',
            nonce: couponMapperAjax.nonce,
            type: type,
            original: original,
            mapped: mapped
        }, function(response) {
            if (response.success) {
                showNotice(couponMapperAjax.strings.saved, 'success');
            } else {
                showNotice(response.data || couponMapperAjax.strings.error, 'error');
            }
        }).always(function() {
            $button.text(originalText).prop('disabled', false);
        });
    }
    
    // Função para remover mapeamento via AJAX
    function removeMappingAjax(type, original, $row) {
        $.post(couponMapperAjax.ajaxurl, {
            action: 'remove_coupon_mapping',
            nonce: couponMapperAjax.nonce,
            type: type,
            original: original
        }, function(response) {
            if (response.success) {
                $row.fadeOut(function() {
                    $row.remove();
                    checkEmptyTable();
                });
                showNotice(couponMapperAjax.strings.removed, 'success');
            } else {
                showNotice(response.data || couponMapperAjax.strings.error, 'error');
            }
        });
    }
    
    // Função para adicionar novo mapeamento
    function addNewMapping(type, original, mapped, tableSelector) {
        saveMappingAjax(type, original, mapped, $('#add-' + type + '-mapping'));
        
        // Adicionar linha na tabela
        var newRow = '<tr data-type="' + type + '" data-original="' + escapeHtml(original) + '">' +
            '<td><input type="text" class="regular-text original-name" value="' + escapeHtml(original) + '" readonly></td>' +
            '<td><input type="text" class="regular-text mapped-name" value="' + escapeHtml(mapped) + '"></td>' +
            '<td>' +
                '<button type="button" class="button save-mapping">Salvar</button> ' +
                '<button type="button" class="button remove-mapping">Remover</button>' +
            '</td>' +
        '</tr>';
        
        // Remover linha "no items" se existir
        $(tableSelector + ' .no-items').remove();
        
        // Adicionar nova linha
        var $newRow = $(newRow);
        $(tableSelector).append($newRow);
        
        // Bind events para nova linha
        $newRow.find('.save-mapping').on('click', function() {
            var $row = $(this).closest('tr');
            var rowType = $row.data('type');
            var rowOriginal = $row.data('original');
            var rowMapped = $row.find('.mapped-name').val();
            
            if (!rowMapped.trim()) {
                alert(couponMapperAjax.strings.fill_fields);
                return;
            }
            
            saveMappingAjax(rowType, rowOriginal, rowMapped, $(this));
        });
        
        $newRow.find('.remove-mapping').on('click', function() {
            if (!confirm(couponMapperAjax.strings.confirm_remove)) {
                return;
            }
            
            var $row = $(this).closest('tr');
            var rowType = $row.data('type');
            var rowOriginal = $row.data('original');
            
            removeMappingAjax(rowType, rowOriginal, $row);
        });
        
        // Limpar campos
        $('#new-' + type + '-original').val('');
        $('#new-' + type + '-mapped').val('');
    }
    
    // Função para verificar tabelas vazias
    function checkEmptyTable() {
        $('#store-mappings-table tbody, #category-mappings-table tbody').each(function() {
            if ($(this).find('tr').length === 0) {
                var type = $(this).closest('table').attr('id').includes('store') ? 'loja' : 'categoria';
                $(this).append('<tr class="no-items"><td colspan="3">Nenhum mapeamento de ' + type + ' configurado.</td></tr>');
            }
        });
    }
    
    // Função para mostrar notificações
    function showNotice(message, type) {
        var noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
        var $notice = $('<div class="notice ' + noticeClass + ' is-dismissible"><p>' + escapeHtml(message) + '</p></div>');
        
        $('.coupon-mapper-section').prepend($notice);
        
        // Auto-remover após 5 segundos
        setTimeout(function() {
            $notice.fadeOut();
        }, 5000);
        
        // Scroll para o topo
        $('html, body').animate({
            scrollTop: $('.coupon-mapper-section').offset().top - 50
        }, 500);
    }
    
    // Função para escapar HTML
    function escapeHtml(text) {
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }
    
    // Enter key nos campos de novo mapeamento
    $('#new-store-original, #new-store-mapped').on('keypress', function(e) {
        if (e.which === 13) {
            $('#add-store-mapping').click();
        }
    });
    
    $('#new-category-original, #new-category-mapped').on('keypress', function(e) {
        if (e.which === 13) {
            $('#add-category-mapping').click();
        }
    });
});