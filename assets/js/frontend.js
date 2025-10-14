/**
 * Frontend JavaScript for 7K Coupons Importer
 */

(function($) {
    'use strict';
    
    // Initialize when document is ready
    $(document).ready(function() {
        CouponImporterFrontend.init();
    });
    
    // Main frontend object
    window.CouponImporterFrontend = {
        
        // Initialize all functionality
        init: function() {
            this.bindEvents();
            this.initFilters();
            this.initLazyLoading();
            this.initCouponTracking();
        },
        
        // Bind event handlers
        bindEvents: function() {
            // Coupon link clicks
            $(document).on('click', '.coupon-link', this.handleCouponClick);
            
            // Filter changes
            $(document).on('change', '.coupon-filter select, .coupon-filter input', this.handleFilterChange);
            
            // Filter button
            $(document).on('click', '.coupon-filter-button', this.handleFilterSubmit);
            
            // Load more button
            $(document).on('click', '.coupon-load-more', this.handleLoadMore);
            
            // Copy coupon code
            $(document).on('click', '.coupon-code', this.handleCopyCode);
            
            // Favorite toggle
            $(document).on('click', '.coupon-favorite', this.handleFavoriteToggle);
        },
        
        // Initialize filters
        initFilters: function() {
            // Auto-submit filters on change (with debounce)
            var filterTimeout;
            $('.coupon-filter input, .coupon-filter select').on('input change', function() {
                clearTimeout(filterTimeout);
                filterTimeout = setTimeout(function() {
                    CouponImporterFrontend.applyFilters();
                }, 500);
            });
        },
        
        // Initialize lazy loading for images
        initLazyLoading: function() {
            if ('IntersectionObserver' in window) {
                var imageObserver = new IntersectionObserver(function(entries, observer) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            var img = entry.target;
                            img.src = img.dataset.src;
                            img.classList.remove('lazy');
                            imageObserver.unobserve(img);
                        }
                    });
                });
                
                document.querySelectorAll('img[data-src]').forEach(function(img) {
                    imageObserver.observe(img);
                });
            }
        },
        
        // Initialize coupon tracking
        initCouponTracking: function() {
            // Track coupon views
            $('.coupon-item').each(function() {
                var couponId = $(this).data('coupon-id');
                if (couponId) {
                    CouponImporterFrontend.trackCouponView(couponId);
                }
            });
        },
        
        // Handle coupon link clicks
        handleCouponClick: function(e) {
            var link = $(this);
            var couponId = link.closest('.coupon-item').data('coupon-id');
            var couponTitle = link.closest('.coupon-item').find('.coupon-title').text();
            
            // Track click
            if (couponId) {
                CouponImporterFrontend.trackCouponClick(couponId, couponTitle);
            }
            
            // Add visual feedback
            link.addClass('clicked');
            setTimeout(function() {
                link.removeClass('clicked');
            }, 200);
            
            // Open in new tab
            if (!e.ctrlKey && !e.metaKey) {
                e.preventDefault();
                window.open(link.attr('href'), '_blank');
            }
        },
        
        // Handle filter changes
        handleFilterChange: function() {
            // Visual feedback
            $(this).addClass('changed');
            setTimeout(function() {
                $('.coupon-filter input, .coupon-filter select').removeClass('changed');
            }, 300);
        },
        
        // Handle filter submit
        handleFilterSubmit: function(e) {
            e.preventDefault();
            CouponImporterFrontend.applyFilters();
        },
        
        // Apply filters
        applyFilters: function() {
            var filters = {};
            
            // Collect filter values
            $('.coupon-filter input, .coupon-filter select').each(function() {
                var name = $(this).attr('name');
                var value = $(this).val();
                
                if (name && value) {
                    filters[name] = value;
                }
            });
            
            // Show loading state
            $('.coupon-list').addClass('loading');
            
            // Make AJAX request
            $.ajax({
                url: couponImporterFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_filter_coupons',
                    filters: filters,
                    nonce: couponImporterFrontend.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('.coupon-list').html(response.data.html);
                        CouponImporterFrontend.updatePagination(response.data.pagination);
                        CouponImporterFrontend.initLazyLoading();
                    } else {
                        CouponImporterFrontend.showMessage('error', 'Erro ao filtrar cupons.');
                    }
                },
                error: function() {
                    CouponImporterFrontend.showMessage('error', 'Erro de conexão.');
                },
                complete: function() {
                    $('.coupon-list').removeClass('loading');
                }
            });
        },
        
        // Handle load more
        handleLoadMore: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var page = button.data('page') || 2;
            var originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .html('<span class="coupon-loading-spinner"></span> Carregando...');
            
            // Make AJAX request
            $.ajax({
                url: couponImporterFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_load_more',
                    page: page,
                    nonce: couponImporterFrontend.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('.coupon-list').append(response.data.html);
                        
                        if (response.data.has_more) {
                            button.data('page', page + 1);
                        } else {
                            button.hide();
                        }
                        
                        CouponImporterFrontend.initLazyLoading();
                    } else {
                        CouponImporterFrontend.showMessage('error', 'Erro ao carregar mais cupons.');
                    }
                },
                error: function() {
                    CouponImporterFrontend.showMessage('error', 'Erro de conexão.');
                },
                complete: function() {
                    button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        // Handle copy coupon code
        handleCopyCode: function(e) {
            e.preventDefault();
            
            var codeElement = $(this);
            var code = codeElement.text().trim();
            
            // Copy to clipboard
            if (navigator.clipboard) {
                navigator.clipboard.writeText(code).then(function() {
                    CouponImporterFrontend.showCopyFeedback(codeElement);
                });
            } else {
                // Fallback for older browsers
                var textArea = document.createElement('textarea');
                textArea.value = code;
                document.body.appendChild(textArea);
                textArea.select();
                document.execCommand('copy');
                document.body.removeChild(textArea);
                CouponImporterFrontend.showCopyFeedback(codeElement);
            }
        },
        
        // Show copy feedback
        showCopyFeedback: function(element) {
            var originalText = element.text();
            element.text('Copiado!').addClass('copied');
            
            setTimeout(function() {
                element.text(originalText).removeClass('copied');
            }, 2000);
        },
        
        // Handle favorite toggle
        handleFavoriteToggle: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var couponId = button.data('coupon-id');
            var isFavorite = button.hasClass('favorited');
            
            // Make AJAX request
            $.ajax({
                url: couponImporterFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_toggle_favorite',
                    coupon_id: couponId,
                    favorite: !isFavorite,
                    nonce: couponImporterFrontend.nonce
                },
                success: function(response) {
                    if (response.success) {
                        button.toggleClass('favorited');
                        
                        var icon = button.find('i');
                        if (button.hasClass('favorited')) {
                            icon.removeClass('far').addClass('fas');
                        } else {
                            icon.removeClass('fas').addClass('far');
                        }
                    }
                }
            });
        },
        
        // Track coupon view
        trackCouponView: function(couponId) {
            // Only track once per session
            var viewedKey = 'coupon_viewed_' + couponId;
            if (sessionStorage.getItem(viewedKey)) {
                return;
            }
            
            $.ajax({
                url: couponImporterFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_track_view',
                    coupon_id: couponId,
                    nonce: couponImporterFrontend.nonce
                },
                success: function() {
                    sessionStorage.setItem(viewedKey, '1');
                }
            });
        },
        
        // Track coupon click
        trackCouponClick: function(couponId, couponTitle) {
            $.ajax({
                url: couponImporterFrontend.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'coupon_importer_track_click',
                    coupon_id: couponId,
                    coupon_title: couponTitle,
                    nonce: couponImporterFrontend.nonce
                }
            });
            
            // Google Analytics tracking (if available)
            if (typeof gtag !== 'undefined') {
                gtag('event', 'coupon_click', {
                    'coupon_id': couponId,
                    'coupon_title': couponTitle
                });
            }
        },
        
        // Update pagination
        updatePagination: function(paginationHtml) {
            $('.coupon-pagination').html(paginationHtml);
        },
        
        // Show message
        showMessage: function(type, message) {
            var messageElement = $('<div class="coupon-message coupon-message-' + type + '">' + message + '</div>');
            
            // Remove existing messages
            $('.coupon-message').remove();
            
            // Add new message
            $('.coupon-list').before(messageElement);
            
            // Auto-hide after 5 seconds
            setTimeout(function() {
                messageElement.fadeOut();
            }, 5000);
        },
        
        // Utility functions
        debounce: function(func, wait) {
            var timeout;
            return function executedFunction() {
                var context = this;
                var args = arguments;
                
                var later = function() {
                    timeout = null;
                    func.apply(context, args);
                };
                
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }
    };
    
    // CSS for dynamic elements
    $('<style>')
        .prop('type', 'text/css')
        .html(`
            .coupon-link.clicked {
                transform: scale(0.95);
            }
            
            .coupon-filter input.changed,
            .coupon-filter select.changed {
                border-color: #667eea;
                box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.2);
            }
            
            .coupon-code.copied {
                background: #d4edda !important;
                color: #155724 !important;
                border-color: #c3e6cb !important;
            }
            
            .coupon-message {
                padding: 10px 15px;
                margin: 15px 0;
                border-radius: 4px;
                font-weight: 500;
            }
            
            .coupon-message-success {
                background: #d4edda;
                color: #155724;
                border: 1px solid #c3e6cb;
            }
            
            .coupon-message-error {
                background: #f8d7da;
                color: #721c24;
                border: 1px solid #f5c6cb;
            }
            
            .coupon-favorite {
                position: absolute;
                top: 10px;
                left: 10px;
                background: rgba(255,255,255,0.9);
                border: none;
                border-radius: 50%;
                width: 32px;
                height: 32px;
                cursor: pointer;
                transition: all 0.2s ease;
            }
            
            .coupon-favorite:hover {
                background: rgba(255,255,255,1);
                transform: scale(1.1);
            }
            
            .coupon-favorite.favorited i {
                color: #ff6b6b;
            }
        `)
        .appendTo('head');
    
})(jQuery);