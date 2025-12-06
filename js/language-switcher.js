/**
 * Language Switcher Frontend JavaScript
 * Handles dropdown interactions, AJAX language switching, and responsive behavior
 */

(function($) {
    'use strict';

    // Main Language Switcher object
    const CGT_LanguageSwitcher = {
        
        /**
         * Initialize the language switcher
         */
        init: function() {
            this.bindEvents();
            this.initDropdowns();
            this.setupAccessibility();
            this.handleMobileOptimization();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Dropdown toggle
            $(document).on('click', '.cgt-dropdown-trigger', this.toggleDropdown);
            $(document).on('keydown', '.cgt-dropdown-trigger', this.handleDropdownKeyboard);
            
            // Close dropdown when clicking outside
            $(document).on('click', this.closeDropdownsOnOutsideClick);
            
            // Language switching
            $(document).on('click', '.cgt-lang-button, .cgt-dropdown-item, .cgt-flag-link, .cgt-lang-link', this.handleLanguageSwitch);
            
            // Keyboard navigation for dropdown items
            $(document).on('keydown', '.cgt-dropdown-item', this.handleDropdownItemKeyboard);
            
            // Escape key handling
            $(document).on('keydown', this.handleEscapeKey);
            
            // Window resize handling
            $(window).on('resize', this.handleWindowResize);
        },

        /**
         * Initialize dropdown functionality
         */
        initDropdowns: function() {
            $('.cgt-format-dropdown').each(function() {
                const $dropdown = $(this);
                const $trigger = $dropdown.find('.cgt-dropdown-trigger');
                const $menu = $dropdown.find('.cgt-dropdown-menu');
                
                // Set initial ARIA attributes
                $trigger.attr({
                    'aria-haspopup': 'true',
                    'aria-expanded': 'false',
                    'role': 'button'
                });
                
                $menu.attr({
                    'role': 'menu',
                    'aria-hidden': 'true'
                });
                
                // Set menu item roles
                $menu.find('.cgt-dropdown-item').attr('role', 'menuitem');
            });
        },

        /**
         * Setup accessibility features
         */
        setupAccessibility: function() {
            // Add screen reader text for flags
            $('.cgt-flag').each(function() {
                const $flag = $(this);
                const langCode = $flag.closest('[data-language]').data('language');
                if (langCode && !$flag.attr('aria-label')) {
                    const langName = CGT_LanguageSwitcher.getLanguageName(langCode);
                    $flag.attr('aria-label', langName + ' flag');
                }
            });

            // Add skip links for keyboard users
            $('.cgt-language-switcher').each(function() {
                const $switcher = $(this);
                if (!$switcher.find('.cgt-skip-link').length) {
                    $switcher.prepend('<a href="#" class="cgt-skip-link sr-only" tabindex="0">Skip language switcher</a>');
                }
            });
        },

        /**
         * Toggle dropdown open/closed state
         */
        toggleDropdown: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $trigger = $(this);
            const $dropdown = $trigger.closest('.cgt-format-dropdown');
            const $menu = $dropdown.find('.cgt-dropdown-menu');
            const isOpen = $dropdown.hasClass('cgt-dropdown-open');
            
            // Close all other dropdowns first
            CGT_LanguageSwitcher.closeAllDropdowns();
            
            if (!isOpen) {
                // Open this dropdown
                $dropdown.addClass('cgt-dropdown-open');
                $trigger.attr('aria-expanded', 'true');
                $menu.attr('aria-hidden', 'false');
                
                // Focus first menu item
                setTimeout(() => {
                    $menu.find('.cgt-dropdown-item:first').focus();
                }, 100);
                
                // Position dropdown if needed
                CGT_LanguageSwitcher.positionDropdown($dropdown);
            }
        },

        /**
         * Handle keyboard navigation for dropdown trigger
         */
        handleDropdownKeyboard: function(e) {
            const $trigger = $(this);
            
            switch(e.key) {
                case 'Enter':
                case ' ':
                case 'ArrowDown':
                    e.preventDefault();
                    CGT_LanguageSwitcher.toggleDropdown.call(this, e);
                    break;
                case 'Escape':
                    CGT_LanguageSwitcher.closeAllDropdowns();
                    break;
            }
        },

        /**
         * Handle keyboard navigation for dropdown items
         */
        handleDropdownItemKeyboard: function(e) {
            const $item = $(this);
            const $menu = $item.closest('.cgt-dropdown-menu');
            const $items = $menu.find('.cgt-dropdown-item');
            const currentIndex = $items.index($item);
            
            switch(e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    const nextIndex = (currentIndex + 1) % $items.length;
                    $items.eq(nextIndex).focus();
                    break;
                case 'ArrowUp':
                    e.preventDefault();
                    const prevIndex = currentIndex === 0 ? $items.length - 1 : currentIndex - 1;
                    $items.eq(prevIndex).focus();
                    break;
                case 'Escape':
                    e.preventDefault();
                    CGT_LanguageSwitcher.closeAllDropdowns();
                    $item.closest('.cgt-format-dropdown').find('.cgt-dropdown-trigger').focus();
                    break;
                case 'Enter':
                case ' ':
                    e.preventDefault();
                    $item.click();
                    break;
                case 'Home':
                    e.preventDefault();
                    $items.first().focus();
                    break;
                case 'End':
                    e.preventDefault();
                    $items.last().focus();
                    break;
            }
        },

        /**
         * Handle escape key globally
         */
        handleEscapeKey: function(e) {
            if (e.key === 'Escape') {
                CGT_LanguageSwitcher.closeAllDropdowns();
            }
        },

        /**
         * Close dropdowns when clicking outside
         */
        closeDropdownsOnOutsideClick: function(e) {
            if (!$(e.target).closest('.cgt-format-dropdown').length) {
                CGT_LanguageSwitcher.closeAllDropdowns();
            }
        },

        /**
         * Close all open dropdowns
         */
        closeAllDropdowns: function() {
            $('.cgt-format-dropdown.cgt-dropdown-open').each(function() {
                const $dropdown = $(this);
                const $trigger = $dropdown.find('.cgt-dropdown-trigger');
                const $menu = $dropdown.find('.cgt-dropdown-menu');
                
                $dropdown.removeClass('cgt-dropdown-open');
                $trigger.attr('aria-expanded', 'false');
                $menu.attr('aria-hidden', 'true');
            });
        },

        /**
         * Position dropdown to avoid viewport overflow
         */
        positionDropdown: function($dropdown) {
            const $menu = $dropdown.find('.cgt-dropdown-menu');
            const dropdownOffset = $dropdown.offset();
            const dropdownHeight = $dropdown.outerHeight();
            const menuHeight = $menu.outerHeight();
            const windowHeight = $(window).height();
            const scrollTop = $(window).scrollTop();
            
            // Reset any previous positioning
            $menu.removeClass('cgt-dropdown-up');
            
            // Check if dropdown would overflow bottom of viewport
            if (dropdownOffset.top + dropdownHeight + menuHeight > scrollTop + windowHeight) {
                $menu.addClass('cgt-dropdown-up');
                $menu.css({
                    top: 'auto',
                    bottom: '100%',
                    marginBottom: '4px',
                    marginTop: '0'
                });
            } else {
                $menu.css({
                    top: '100%',
                    bottom: 'auto',
                    marginTop: '4px',
                    marginBottom: '0'
                });
            }
        },

        /**
         * Handle language switching
         */
        handleLanguageSwitch: function(e) {
            e.preventDefault();
            
            const $link = $(this);
            const targetLanguage = $link.data('language');
            const targetUrl = $link.attr('href');
            
            if (!targetLanguage || !targetUrl) {
                console.warn('CGT Language Switcher: Missing language or URL data');
                return;
            }

            // Show loading state
            CGT_LanguageSwitcher.showLoadingState($link);
            
            // Check if this is an AJAX switch or regular navigation
            if ($link.closest('.cgt-language-switcher').data('ajax-switch') === true) {
                CGT_LanguageSwitcher.performAjaxSwitch(targetLanguage, $link);
            } else {
                // Regular navigation with smooth transition
                CGT_LanguageSwitcher.performRegularSwitch(targetUrl, $link);
            }
        },

        /**
         * Show loading state for language switch
         */
        showLoadingState: function($element) {
            $element.addClass('cgt-switching');
            
            // Add loading indicator
            if (!$element.find('.cgt-switch-loader').length) {
                $element.append('<span class="cgt-switch-loader"></span>');
            }
            
            // Disable all language switchers temporarily
            $('.cgt-language-switcher').addClass('cgt-switching-in-progress');
        },

        /**
         * Hide loading state
         */
        hideLoadingState: function($element) {
            $element.removeClass('cgt-switching');
            $element.find('.cgt-switch-loader').remove();
            $('.cgt-language-switcher').removeClass('cgt-switching-in-progress');
        },

        /**
         * Perform AJAX language switch
         */
        performAjaxSwitch: function(targetLanguage, $link) {
            const currentUrl = window.location.href;
            
            $.ajax({
                url: cgt_language_switcher.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_switch_language',
                    language: targetLanguage,
                    current_url: currentUrl,
                    nonce: cgt_language_switcher.nonce
                },
                timeout: 10000,
                success: function(response) {
                    if (response.success && response.data.redirect_url) {
                        // Successful AJAX switch with redirect
                        window.location.href = response.data.redirect_url;
                    } else {
                        // Handle error
                        CGT_LanguageSwitcher.showError($link, response.data?.message || cgt_language_switcher.strings.error);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('CGT Language Switch Error:', {xhr, status, error});
                    
                    if (status === 'timeout') {
                        CGT_LanguageSwitcher.showError($link, 'Request timed out. Trying regular navigation...');
                        // Fallback to regular navigation
                        setTimeout(() => {
                            window.location.href = $link.attr('href');
                        }, 1000);
                    } else {
                        CGT_LanguageSwitcher.showError($link, cgt_language_switcher.strings.error);
                    }
                },
                complete: function() {
                    CGT_LanguageSwitcher.hideLoadingState($link);
                }
            });
        },

        /**
         * Perform regular language switch with smooth transition
         */
        performRegularSwitch: function(targetUrl, $link) {
            // Add smooth transition effect
            $('body').addClass('cgt-page-transitioning');
            
            // Brief delay for visual feedback, then navigate
            setTimeout(() => {
                window.location.href = targetUrl;
            }, 200);
        },

        /**
         * Show error message
         */
        showError: function($element, message) {
            // Remove any existing error messages
            $('.cgt-switch-error').remove();
            
            // Create error message
            const $error = $('<div class="cgt-switch-error">' + message + '</div>');
            $element.closest('.cgt-language-switcher').append($error);
            
            // Auto-remove error after 5 seconds
            setTimeout(() => {
                $error.fadeOut(() => $error.remove());
            }, 5000);
        },

        /**
         * Handle mobile optimization
         */
        handleMobileOptimization: function() {
            // Touch device detection
            if ('ontouchstart' in window || navigator.maxTouchPoints > 0) {
                $('body').addClass('cgt-touch-device');
                
                // Optimize dropdown behavior for touch
                $('.cgt-format-dropdown').addClass('cgt-touch-optimized');
            }
            
            // Handle initial mobile check
            this.checkMobileLayout();
        },

        /**
         * Handle window resize
         */
        handleWindowResize: function() {
            // Debounce resize handler
            clearTimeout(CGT_LanguageSwitcher.resizeTimeout);
            CGT_LanguageSwitcher.resizeTimeout = setTimeout(() => {
                CGT_LanguageSwitcher.checkMobileLayout();
                CGT_LanguageSwitcher.repositionDropdowns();
            }, 250);
        },

        /**
         * Check and adjust mobile layout
         */
        checkMobileLayout: function() {
            const isMobile = window.innerWidth <= 768;
            
            $('.cgt-language-switcher').each(function() {
                const $switcher = $(this);
                
                if (isMobile) {
                    $switcher.addClass('cgt-mobile-layout');
                    
                    // Convert horizontal button layouts to vertical on small screens
                    if ($switcher.hasClass('cgt-format-buttons') && $switcher.hasClass('cgt-position-horizontal')) {
                        $switcher.addClass('cgt-mobile-vertical');
                    }
                } else {
                    $switcher.removeClass('cgt-mobile-layout cgt-mobile-vertical');
                }
            });
        },

        /**
         * Reposition all open dropdowns
         */
        repositionDropdowns: function() {
            $('.cgt-format-dropdown.cgt-dropdown-open').each(function() {
                CGT_LanguageSwitcher.positionDropdown($(this));
            });
        },

        /**
         * Get language name from code
         */
        getLanguageName: function(langCode) {
            const languages = {
                'en': 'English',
                'es': 'Spanish',
                'fr': 'French',
                'de': 'German',
                'it': 'Italian',
                'pt': 'Portuguese',
                'ru': 'Russian',
                'zh': 'Chinese',
                'ja': 'Japanese',
                'ko': 'Korean'
            };
            
            return languages[langCode] || langCode.toUpperCase();
        },

        /**
         * Debug mode logging
         */
        log: function(message, data) {
            if (window.console && console.log && cgt_language_switcher.debug) {
                console.log('[CGT Language Switcher]', message, data || '');
            }
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        CGT_LanguageSwitcher.init();
        CGT_LanguageSwitcher.log('Language Switcher initialized');
    });

    // Expose to global scope for external access
    window.CGT_LanguageSwitcher = CGT_LanguageSwitcher;

})(jQuery);