/**
 * Admin JavaScript for 7K Coupons Importer
 */

(function($) {
    'use strict';
    
    // Initialize when document is ready
    $(document).ready(function() {
        CouponImporter.init();
    });
    
    // Main CouponImporter object
    window.CouponImporter = {
        
        // Initialize all functionality
        init: function() {
            this.bindEvents();
            this.initTooltips();
            this.initCharts();
            this.initAutoRefresh();
        },
        
        // Bind event handlers
        bindEvents: function() {
            // Manual import buttons
            $(document).on('click', '.coupon-manual-import', this.handleManualImport);
            
            // Test connection buttons
            $(document).on('click', '.coupon-test-connection', this.handleTestConnection);
            
            // Provider toggle buttons
            $(document).on('click', '.coupon-toggle-provider', this.handleToggleProvider);
            
            // Refresh stats button
            $(document).on('click', '.coupon-refresh-stats', this.handleRefreshStats);
            
            // Export logs button
            $(document).on('click', '.coupon-export-logs', this.handleExportLogs);
            
            // Clear logs button
            $(document).on('click', '.coupon-clear-logs', this.handleClearLogs);
            
            // Form validation
            $(document).on('submit', '.coupon-provider-form', this.validateProviderForm);
            
            // Auto-save settings
            $(document).on('change', '.coupon-auto-save', this.handleAutoSave);
        },
        
        // Initialize tooltips
        initTooltips: function() {
            $('.coupon-tooltip').each(function() {
                $(this).attr('title', $(this).data('tooltip'));
            });
        },
        
        // Initialize charts
        initCharts: function() {
            if (typeof Chart === 'undefined') {
                return;
            }
            
            // Daily stats chart
            var dailyStatsCanvas = document.getElementById('dailyStatsChart');
            if (dailyStatsCanvas && window.couponDailyStats) {
                this.createDailyStatsChart(dailyStatsCanvas, window.couponDailyStats);
            }
            
            // Provider stats chart
            var providerStatsCanvas = document.getElementById('providerStatsChart');
            if (providerStatsCanvas && window.couponProviderStats) {
                this.createProviderStatsChart(providerStatsCanvas, window.couponProviderStats);
            }
        },
        
        // Create daily stats chart
        createDailyStatsChart: function(canvas, data) {
            new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels: data.map(function(item) { return item.date; }),
                    datasets: [{
                        label: 'Importados',
                        data: data.map(function(item) { return item.imported; }),
                        borderColor: 'rgb(75, 192, 192)',
                        backgroundColor: 'rgba(75, 192, 192, 0.1)',
                        tension: 0.1,
                        fill: true
                    }, {
                        label: 'Erros',
                        data: data.map(function(item) { return item.errors; }),
                        borderColor: 'rgb(255, 99, 132)',
                        backgroundColor: 'rgba(255, 99, 132, 0.1)',
                        tension: 0.1,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top'
                        }
                    }
                }
            });
        },
        
        // Create provider stats chart
        createProviderStatsChart: function(canvas, data) {
            new Chart(canvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: data.map(function(item) { return item.provider; }),
                    datasets: [{
                        data: data.map(function(item) { return item.count; }),
                        backgroundColor: [
                            'rgb(255, 99, 132)',
                            'rgb(54, 162, 235)',
                            'rgb(255, 205, 86)',
                            'rgb(75, 192, 192)',
                            'rgb(153, 102, 255)'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right'
                        }
                    }
                }
            });
        },
        
        // Initialize auto-refresh for dashboard
        initAutoRefresh: function() {
            if ($('.coupon-dashboard-cards').length > 0) {
                setInterval(this.refreshDashboardStats.bind(this), 60000); // Refresh every minute
            }
        },
        
        // Handle manual import
        handleManualImport: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var provider = button.data('provider');
            var originalText = button.text();
            
            if (!provider) {
                CouponImporter.showNotice('error', 'Provedor não especificado.');
                return;
            }
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-spinner"></span> Importando...');
            
            // Make AJAX request
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_manual_import',
                    provider: provider,
                    nonce: couponImporter.nonce
                },
                success: function(response) {
                    if (response.success) {
                        CouponImporter.showNotice('success', response.data.message);
                        CouponImporter.refreshDashboardStats();
                    } else {
                        CouponImporter.showNotice('error', response.data.message || 'Erro na importação.');
                    }
                },
                error: function() {
                    CouponImporter.showNotice('error', 'Erro de conexão. Tente novamente.');
                },
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        // Handle test connection
        handleTestConnection: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var form = button.closest('form');
            var provider = form.find('input[name="provider_key"]').val();
            var originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-spinner"></span> Testando...');
            
            // Get form data
            var formData = form.serialize();
            formData += '&action=coupon_importer_test_connection&nonce=' + couponImporter.nonce;
            
            // Make AJAX request
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: formData,
                success: function(response) {
                    if (response.success) {
                        CouponImporter.showNotice('success', 'Conexão testada com sucesso!');
                    } else {
                        CouponImporter.showNotice('error', response.data.message || 'Falha no teste de conexão.');
                    }
                },
                error: function() {
                    CouponImporter.showNotice('error', 'Erro de conexão. Tente novamente.');
                },
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        // Handle provider toggle
        handleToggleProvider: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var provider = button.data('provider');
            var action = button.data('action');
            var originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-spinner"></span> Processando...');
            
            // Make AJAX request
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_toggle_provider',
                    provider: provider,
                    toggle_action: action,
                    nonce: couponImporter.nonce
                },
                success: function(response) {
                    if (response.success) {
                        CouponImporter.showNotice('success', response.data.message);
                        location.reload(); // Reload to update status
                    } else {
                        CouponImporter.showNotice('error', response.data.message || 'Erro ao alterar status do provedor.');
                    }
                },
                error: function() {
                    CouponImporter.showNotice('error', 'Erro de conexão. Tente novamente.');
                },
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        // Handle refresh stats
        handleRefreshStats: function(e) {
            e.preventDefault();
            CouponImporter.refreshDashboardStats();
        },
        
        // Refresh dashboard stats
        refreshDashboardStats: function() {
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_get_stats',
                    nonce: couponImporter.nonce
                },
                success: function(response) {
                    if (response.success) {
                        CouponImporter.updateDashboardStats(response.data);
                    }
                }
            });
        },
        
        // Update dashboard stats
        updateDashboardStats: function(stats) {
            // Update card numbers
            $('.coupon-card-number').each(function() {
                var card = $(this).closest('.coupon-card');
                var type = card.data('stat-type');
                
                if (stats[type] !== undefined) {
                    $(this).text(CouponImporter.formatNumber(stats[type]));
                }
            });
            
            // Update last refresh time
            var now = new Date();
            $('.coupon-last-refresh').text('Última atualização: ' + now.toLocaleTimeString());
        },
        
        // Handle export logs
        handleExportLogs: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-spinner"></span> Exportando...');
            
            // Create form and submit
            var form = $('<form>', {
                method: 'POST',
                action: window.location.href
            });
            
            form.append($('<input>', {
                type: 'hidden',
                name: 'action',
                value: 'export_logs'
            }));
            
            form.append($('<input>', {
                type: 'hidden',
                name: 'nonce',
                value: couponImporter.nonce
            }));
            
            // Add filters if present
            $('.coupon-logs-filters input, .coupon-logs-filters select').each(function() {
                if ($(this).val()) {
                    form.append($('<input>', {
                        type: 'hidden',
                        name: $(this).attr('name'),
                        value: $(this).val()
                    }));
                }
            });
            
            $('body').append(form);
            form.submit();
            form.remove();
            
            // Reset button
            setTimeout(function() {
                button.prop('disabled', false).text(originalText);
            }, 2000);
        },
        
        // Handle clear logs
        handleClearLogs: function(e) {
            e.preventDefault();
            
            if (!confirm('Tem certeza que deseja limpar os logs? Esta ação não pode ser desfeita.')) {
                return;
            }
            
            var button = $(this);
            var originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-spinner"></span> Limpando...');
            
            // Make AJAX request
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_clear_logs',
                    nonce: couponImporter.nonce
                },
                success: function(response) {
                    if (response.success) {
                        CouponImporter.showNotice('success', response.data.message);
                        location.reload();
                    } else {
                        CouponImporter.showNotice('error', response.data.message || 'Erro ao limpar logs.');
                    }
                },
                error: function() {
                    CouponImporter.showNotice('error', 'Erro de conexão. Tente novamente.');
                },
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        // Validate provider form
        validateProviderForm: function(e) {
            var form = $(this);
            var isValid = true;
            var errors = [];
            
            // Check required fields
            form.find('input[required], select[required]').each(function() {
                if (!$(this).val().trim()) {
                    isValid = false;
                    errors.push('O campo "' + $(this).prev('label').text() + '" é obrigatório.');
                    $(this).addClass('error');
                } else {
                    $(this).removeClass('error');
                }
            });
            
            // Validate email fields
            form.find('input[type="email"]').each(function() {
                var email = $(this).val().trim();
                if (email && !CouponImporter.isValidEmail(email)) {
                    isValid = false;
                    errors.push('O campo "' + $(this).prev('label').text() + '" deve conter um e-mail válido.');
                    $(this).addClass('error');
                }
            });
            
            // Validate URL fields
            form.find('input[type="url"]').each(function() {
                var url = $(this).val().trim();
                if (url && !CouponImporter.isValidUrl(url)) {
                    isValid = false;
                    errors.push('O campo "' + $(this).prev('label').text() + '" deve conter uma URL válida.');
                    $(this).addClass('error');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                CouponImporter.showNotice('error', errors.join('<br>'));
            }
            
            return isValid;
        },
        
        // Handle auto-save
        handleAutoSave: function() {
            var field = $(this);
            var form = field.closest('form');
            
            // Debounce the save
            clearTimeout(field.data('saveTimeout'));
            field.data('saveTimeout', setTimeout(function() {
                CouponImporter.autoSaveField(field, form);
            }, 1000));
        },
        
        // Auto-save field
        autoSaveField: function(field, form) {
            var fieldName = field.attr('name');
            var fieldValue = field.val();
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_auto_save',
                    field: fieldName,
                    value: fieldValue,
                    nonce: couponImporter.nonce
                },
                success: function(response) {
                    if (response.success) {
                        field.addClass('auto-saved');
                        setTimeout(function() {
                            field.removeClass('auto-saved');
                        }, 2000);
                    }
                }
            });
        },
        
        // Show notice
        showNotice: function(type, message) {
            var notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            
            // Remove existing notices
            $('.notice').remove();
            
            // Add new notice
            $('.wrap h1').after(notice);
            
            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                notice.fadeOut();
            }, 5000);
        },
        
        // Utility functions
        formatNumber: function(num) {
            return new Intl.NumberFormat().format(num);
        },
        
        isValidEmail: function(email) {
            var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        },
        
        isValidUrl: function(url) {
            try {
                new URL(url);
                return true;
            } catch (e) {
                return false;
            }
        }
    };
    
})(jQuery);