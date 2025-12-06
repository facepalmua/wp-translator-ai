<?php
/**
 * Theme Translation Manager
 * Handles theme language folder creation, translation file generation, and URL-based locale switching
 */

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Theme_Manager {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('wp_ajax_cgt_setup_theme_translations', array($this, 'ajax_setup_theme_translations'));
        add_action('wp_ajax_cgt_generate_theme_files', array($this, 'ajax_generate_theme_files'));
        add_action('wp_ajax_cgt_add_url_pattern', array($this, 'ajax_add_url_pattern'));
        add_action('wp_ajax_cgt_remove_url_pattern', array($this, 'ajax_remove_url_pattern'));
        add_action('wp_ajax_cgt_save_template_assignments', array($this, 'ajax_save_template_assignments'));
        add_action('wp_ajax_cgt_save_url_settings', array($this, 'ajax_save_url_settings'));
        add_action('wp_ajax_cgt_get_url_examples', array($this, 'ajax_get_url_examples'));
    }
    
    /**
     * Get the selected Spanish language code from custom languages settings
     * Converts hyphenated codes (es-US) to underscore format (es_US) for WordPress compatibility
     * 
     * @return string The WordPress locale code (e.g., es_US, es_ES, es_MX)
     */
    private function get_selected_spanish_locale() {
        // Default fallback
        $default_locale = 'es_ES';
        
        // Get custom languages from settings
        $custom_languages = get_option('cgt_custom_languages', array());
        
        if (empty($custom_languages)) {
            return $default_locale;
        }
        
        // Handle both old format (string) and new format (array)
        if (is_string($custom_languages)) {
            // Old format - look for any Spanish code
            $lines = explode("\n", $custom_languages);
            foreach ($lines as $line) {
                $line = trim($line);
                if (strpos($line, ':') !== false) {
                    list($code, $name) = explode(':', $line, 2);
                    $code = trim($code);
                    if (strpos($code, 'es') === 0) {
                        // Convert hyphenated to underscore (es-US -> es_US)
                        return str_replace('-', '_', $code);
                    }
                }
            }
        } else if (is_array($custom_languages)) {
            // New array format - look for Spanish language configurations
            foreach ($custom_languages as $language_config) {
                if (isset($language_config['language']) && $language_config['language'] === 'es') {
                    $variant = isset($language_config['variant']) ? $language_config['variant'] : '';
                    
                    if (!empty($variant)) {
                        // Use variant code (e.g., es-US -> es_US)
                        return str_replace('-', '_', $variant);
                    } else {
                        // Use base language (es -> es_ES as default)
                        return $default_locale;
                    }
                }
            }
        }
        
        return $default_locale;
    }
    
    /**
     * Get the human-readable language name for a locale code
     * 
     * @param string $locale The locale code (e.g., es_US, es_ES)
     * @return string The language name
     */
    private function get_language_name_for_locale($locale) {
        $language_names = array(
            'es_ES' => 'Spanish (Spain)',
            'es_US' => 'Spanish (United States)', 
            'es_MX' => 'Spanish (Mexico)',
            'es_AR' => 'Spanish (Argentina)',
            'es_CO' => 'Spanish (Colombia)',
            'es_CL' => 'Spanish (Chile)',
            'es_PE' => 'Spanish (Peru)',
            'es_VE' => 'Spanish (Venezuela)',
            'es_EC' => 'Spanish (Ecuador)',
            'es_GT' => 'Spanish (Guatemala)',
            'es_CU' => 'Spanish (Cuba)',
            'es_DO' => 'Spanish (Dominican Republic)',
            'es_HN' => 'Spanish (Honduras)',
            'es_PY' => 'Spanish (Paraguay)',
            'es_UY' => 'Spanish (Uruguay)',
            'es_CR' => 'Spanish (Costa Rica)',
            'es_PA' => 'Spanish (Panama)',
            'es_SV' => 'Spanish (El Salvador)',
            'es_NI' => 'Spanish (Nicaragua)',
            'es_BO' => 'Spanish (Bolivia)'
        );
        
        return isset($language_names[$locale]) ? $language_names[$locale] : 'Spanish';
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_submenu_page(
            'cgt-translate-settings',
            'Theme Translations',
            'Theme Translations',
            'manage_options',
            'cgt-theme-translations',
            array($this, 'admin_page')
        );
    }
    
    /**
     * Admin page content
     */
    public function admin_page() {
        $active_theme = get_template();
        $child_theme = get_stylesheet();
        $theme_dir = get_stylesheet_directory();
        $languages_dir = $theme_dir . '/languages';
        
        // Get child theme text domain from style.css
        $display_theme = $child_theme;
        $child_text_domain = $child_theme;
        if ($child_theme !== $active_theme && file_exists($theme_dir . '/style.css')) {
            $style_content = file_get_contents($theme_dir . '/style.css');
            if (preg_match('/Text Domain:\s*(.+)/i', $style_content, $matches)) {
                $child_text_domain = trim($matches[1]);
            }
            if (preg_match('/Theme Name:\s*(.+)/i', $style_content, $matches)) {
                $display_theme = trim($matches[1]);
            }
        }
        
        ?>
        <div class="wrap">
            <h1>Theme Translations Setup</h1>
            
            <div class="nav-tab-wrapper">
                <a href="#setup" class="nav-tab nav-tab-active">Setup</a>
                <a href="#url-settings" class="nav-tab">URL Settings</a>
                <a href="#url-patterns" class="nav-tab">URL Patterns</a>
                <a href="#template-assignments" class="nav-tab">Template Assignments</a>
                <a href="#generate-files" class="nav-tab">Generate Files</a>
                <a href="#instructions" class="nav-tab">Instructions</a>
            </div>
            
            <!-- Setup Tab -->
            <div id="setup" class="tab-content">
                <div class="card">
                    <h2>Theme Translation Setup</h2>
                    <p><strong>Active Theme:</strong> <?php echo esc_html($display_theme); ?> 
                    <?php if ($child_theme !== $active_theme): ?>
                        <small>(Child of <?php echo esc_html($active_theme); ?>)</small>
                        <br><strong>Text Domain:</strong> <?php echo esc_html($child_text_domain); ?>
                    <?php endif; ?>
                    </p>
                    <p><strong>Theme Directory:</strong> <?php echo esc_html($theme_dir); ?></p>
                    
                    <div class="setup-status">
                        <?php $this->display_setup_status(); ?>
                    </div>
                    
                    <div class="setup-actions">
                        <button type="button" class="button button-primary" id="setup-theme-translations">
                            Setup Theme Translations
                        </button>
                        <p class="description">This will create the languages folder, add text domain loading to functions.php, and create the must-use plugin for URL detection.</p>
                    </div>
                </div>
            </div>
            
            <!-- URL Settings Tab -->
            <div id="url-settings" class="tab-content" style="display:none;">
                <div class="card">
                    <h2>URL Structure Settings</h2>
                    <p>Configure how language codes appear in URLs for translated content.</p>
                    
                    <?php $this->display_url_settings_form(); ?>
                </div>
            </div>
            
            <!-- URL Patterns Tab -->
            <div id="url-patterns" class="tab-content" style="display:none;">
                <div class="card">
                    <h2>URL Pattern Configuration</h2>
                    <p>Configure URL patterns that should trigger Spanish translations:</p>
                    
                    <div class="url-patterns-list">
                        <?php $this->display_url_patterns(); ?>
                    </div>
                    
                    <div class="add-pattern">
                        <h3>Add New URL Pattern</h3>
                        <input type="text" id="new-url-pattern" placeholder="/spanish-page/" />
                        <button type="button" class="button" id="add-url-pattern">Add Pattern</button>
                        <p class="description">Examples: /es/, /spanish/, /nuestros-abogados/, /consulta/</p>
                    </div>
                </div>
            </div>
            
            <!-- Template Assignments Tab -->
            <div id="template-assignments" class="tab-content" style="display:none;">
                <div class="card">
                    <h2>Template Language Assignments</h2>
                    <p>Assign languages to specific template files. This is an alternative to URL patterns.</p>
                    
                    <div class="assignment-method">
                        <h3>Choose Assignment Method</h3>
                        <label>
                            <input type="radio" name="assignment_method" value="url_patterns" checked> 
                            Use URL Patterns (recommended)
                        </label>
                        <label>
                            <input type="radio" name="assignment_method" value="templates"> 
                            Assign Languages to Templates
                        </label>
                    </div>
                    
                    <div id="template-assignment-section" style="display:none;">
                        <?php $this->display_assignment_summary(); ?>
                        <h3>Template Files</h3>
                        <div class="template-assignments">
                            <?php $this->display_template_assignments(); ?>
                        </div>
                        
                        <div class="assignment-actions">
                            <button type="button" class="button button-primary" id="save-template-assignments">
                                Save Template Assignments
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Generate Files Tab -->
            <div id="generate-files" class="tab-content" style="display:none;">
                <div class="card">
                    <h2>Generate Translation Files</h2>
                    <p>Generate PO and MO files from your string translations:</p>
                    
                    <div class="generation-options">
                        <label>
                            <input type="checkbox" checked> Include Plugin Strings
                        </label>
                        <label>
                            <input type="checkbox" checked> Include Theme Strings
                        </label>
                    </div>
                    
                    <button type="button" class="button button-primary" id="generate-theme-files">
                        Generate Translation Files
                    </button>
                    
                    <div id="generation-results"></div>
                </div>
            </div>
            
            <!-- Instructions Tab -->
            <div id="instructions" class="tab-content" style="display:none;">
                <div class="card">
                    <h2>Implementation Instructions</h2>
                    
                    <h3>1. Automatic Setup (Recommended)</h3>
                    <p>Use the "Setup Theme Translations" button above to automatically configure everything.</p>
                    
                    <h3>2. Manual Implementation</h3>
                    <div class="code-example">
                        <h4>Step 1: Add to functions.php</h4>
                        <pre><code>// Load theme text domain for translations
load_theme_textdomain('<?php echo esc_html($active_theme); ?>', get_stylesheet_directory() . '/languages');</code></pre>
                        
                        <h4>Step 2: Use translation functions in templates</h4>
                        <pre><code>&lt;?php _e('Connect with us!', '<?php echo esc_html($active_theme); ?>'); ?&gt;
&lt;?php echo __('Menu', '<?php echo esc_html($active_theme); ?>'); ?&gt;</code></pre>
                        
                        <h4>Step 3: URL-based Language Detection</h4>
                        <p>The plugin automatically creates a must-use plugin that detects Spanish URLs and switches locale.</p>
                    </div>
                    
                    <h3>3. Supported Translation Functions</h3>
                    <ul>
                        <li><code>_e('text', 'domain')</code> - Echo translated text</li>
                        <li><code>__('text', 'domain')</code> - Return translated text</li>
                        <li><code>_x('text', 'context', 'domain')</code> - Contextual translation</li>
                        <li><code>_n('singular', 'plural', $count, 'domain')</code> - Plural translations</li>
                    </ul>
                </div>
            </div>
        </div>
        
        <style>
        .tab-content { margin-top: 20px; }
        .card { background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 20px; }
        .setup-status { margin: 15px 0; }
        .status-item { margin: 10px 0; }
        .status-ok { color: #46b450; }
        .status-error { color: #d63638; }
        .code-example { background: #f9f9f9; padding: 15px; border-left: 4px solid #0073aa; }
        .code-example pre { background: #fff; padding: 10px; border: 1px solid #ddd; }
        .url-patterns-list { margin: 15px 0; }
        .pattern-item { display: flex; align-items: center; margin: 5px 0; }
        .pattern-item input { margin-right: 10px; }
        .generation-options label { display: block; margin: 10px 0; }
        
        /* Template Assignments Styles */
        .assignment-method { margin: 20px 0; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; }
        .assignment-method label { display: block; margin: 10px 0; }
        .assignment-method input[type="radio"] { margin-right: 8px; }
        
        .template-assignments-grid { max-height: 500px; overflow-y: auto; border: 1px solid #ddd; }
        .template-assignment-item { display: flex; align-items: center; padding: 15px; border-bottom: 1px solid #eee; }
        .template-assignment-item:last-child { border-bottom: none; }
        .template-assignment-item:hover { background: #f9f9f9; }
        
        .template-info { flex: 1; }
        .template-info strong { color: #0073aa; font-family: monospace; }
        .template-description { color: #666; font-size: 12px; margin-top: 3px; }
        
        .language-assignment { min-width: 150px; }
        .language-assignment select { width: 100%; }
        
        .assignment-actions { margin-top: 20px; text-align: center; }
        
        .assignment-summary { margin: 15px 0; padding: 15px; background: #fff; border: 1px solid #ddd; border-radius: 4px; }
        .assignment-summary h4 { margin-top: 0; margin-bottom: 10px; color: #0073aa; }
        .current-assignments { display: flex; flex-wrap: wrap; gap: 8px; }
        .assignment-badge { background: #e7f3ff; color: #0073aa; padding: 4px 8px; border-radius: 3px; font-size: 12px; border: 1px solid #c3e6ff; }
        .assignment-badge code { background: transparent; color: #d63638; font-weight: bold; }
        .no-assignments { color: #666; font-style: italic; margin: 0; }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            // Tab switching with persistence
            function switchToTab(tabId) {
                $('.nav-tab').removeClass('nav-tab-active');
                $('.nav-tab[href="' + tabId + '"]').addClass('nav-tab-active');
                $('.tab-content').hide();
                $(tabId).show();
                
                // Save active tab in localStorage
                localStorage.setItem('cgt_theme_active_tab', tabId);
            }
            
            // Restore active tab on page load
            var activeTab = localStorage.getItem('cgt_theme_active_tab');
            if (activeTab && $(activeTab).length) {
                switchToTab(activeTab);
            }
            
            $('.nav-tab').click(function(e) {
                e.preventDefault();
                var tabId = $(this).attr('href');
                switchToTab(tabId);
            });
            
            // Setup theme translations
            $('#setup-theme-translations').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Setting up...');
                
                $.post(ajaxurl, {
                    action: 'cgt_setup_theme_translations',
                    nonce: '<?php echo wp_create_nonce('cgt_theme_setup'); ?>'
                }, function(response) {
                    if (response.success) {
                        alert('Theme translations setup completed successfully!');
                        // Preserve current tab on reload
                        var currentTab = localStorage.getItem('cgt_theme_active_tab') || '#setup';
                        window.location.href = window.location.pathname + window.location.search + currentTab;
                    } else {
                        alert('Error: ' + response.data);
                    }
                }).always(function() {
                    button.prop('disabled', false).text('Setup Theme Translations');
                });
            });
            
            // Generate theme files
            $('#generate-theme-files').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Generating...');
                
                $.post(ajaxurl, {
                    action: 'cgt_generate_theme_files',
                    nonce: '<?php echo wp_create_nonce('cgt_theme_generate'); ?>'
                }, function(response) {
                    if (response.success) {
                        $('#generation-results').html('<div class="notice notice-success"><p>' + response.data + '</p></div>');
                    } else {
                        $('#generation-results').html('<div class="notice notice-error"><p>Error: ' + response.data + '</p></div>');
                    }
                }).always(function() {
                    button.prop('disabled', false).text('Generate Translation Files');
                });
            });
            
            // Add URL pattern
            $('#add-url-pattern').click(function() {
                var pattern = $('#new-url-pattern').val().trim();
                if (!pattern) {
                    alert('Please enter a URL pattern');
                    return;
                }
                
                var button = $(this);
                var input = $('#new-url-pattern');
                button.prop('disabled', true).text('Adding...');
                
                $.post(ajaxurl, {
                    action: 'cgt_add_url_pattern',
                    pattern: pattern,
                    nonce: '<?php echo wp_create_nonce('cgt_url_pattern'); ?>'
                }, function(response) {
                    if (response.success) {
                        // Add the new pattern to the list
                        var newPatternHtml = '<div class="pattern-item" style="display:none;">' +
                            '<input type="text" value="' + pattern + '" readonly />' +
                            '<button type="button" class="button button-small remove-pattern" data-pattern="' + pattern + '">Remove</button>' +
                            '</div>';
                        
                        $('.url-patterns-list').append(newPatternHtml);
                        $('.pattern-item:last').fadeIn(300);
                        
                        // Clear input and show success message
                        input.val('');
                        var successMsg = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>Pattern added successfully!</p></div>');
                        $('.url-patterns-list').prepend(successMsg);
                        
                        // Auto-dismiss success message
                        setTimeout(function() {
                            successMsg.fadeOut(500, function() { $(this).remove(); });
                        }, 3000);
                    } else {
                        alert('Error: ' + response.data);
                    }
                }).fail(function() {
                    alert('Network error occurred');
                }).always(function() {
                    button.prop('disabled', false).text('Add Pattern');
                });
            });
            
            // Allow adding pattern with Enter key
            $('#new-url-pattern').keypress(function(e) {
                if (e.which === 13) { // Enter key
                    $('#add-url-pattern').click();
                }
            });
            
            // Restore assignment method on page load
            var savedMethod = localStorage.getItem('cgt_assignment_method');
            var hasTemplateAssignments = $('.template-assignments-grid select').filter(function() {
                return $(this).val() !== '';
            }).length > 0;
            
            // If no saved method but template assignments exist, default to templates
            if (!savedMethod && hasTemplateAssignments) {
                savedMethod = 'templates';
                localStorage.setItem('cgt_assignment_method', savedMethod);
            }
            
            if (savedMethod) {
                $('input[name="assignment_method"][value="' + savedMethod + '"]').prop('checked', true);
                updateAssignmentMethodUI(savedMethod);
            }
            
            // Template assignment method switching
            $('input[name="assignment_method"]').change(function() {
                var method = $(this).val();
                localStorage.setItem('cgt_assignment_method', method);
                updateAssignmentMethodUI(method);
            });
            
            function updateAssignmentMethodUI(method) {
                if (method === 'templates') {
                    $('#template-assignment-section').show();
                    // Show info message about template assignments
                    var infoMsg = $('.template-assignment-info');
                    if (infoMsg.length === 0) {
                        $('#template-assignment-section').prepend(
                            '<div class="notice notice-info template-assignment-info">' +
                            '<p><strong>Template Assignment Mode:</strong> Language switching based on template files. URL patterns will be ignored.</p>' +
                            '</div>'
                        );
                    }
                } else {
                    $('#template-assignment-section').hide();
                    $('.template-assignment-info').remove();
                }
            }
            
            // Save template assignments
            $('#save-template-assignments').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('Saving...');
                
                var assignments = {};
                $('select[name^="template_assignments"]').each(function() {
                    var name = $(this).attr('name').match(/\[(.*?)\]/)[1];
                    var value = $(this).val();
                    if (value) {
                        assignments[name] = value;
                    }
                });
                
                $.post(ajaxurl, {
                    action: 'cgt_save_template_assignments',
                    assignments: assignments,
                    nonce: '<?php echo wp_create_nonce('cgt_template_assignments'); ?>'
                }, function(response) {
                    if (response.success) {
                        var successMsg = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>Template assignments saved successfully!</p></div>');
                        $('.template-assignments').prepend(successMsg);
                        
                        // Update assignment summary - reload page to refresh summary
                        setTimeout(function() {
                            var currentTab = localStorage.getItem('cgt_theme_active_tab') || '#template-assignments';
                            window.location.href = window.location.pathname + window.location.search + currentTab;
                        }, 1500);
                    } else {
                        alert('Error: ' + response.data);
                    }
                }).fail(function() {
                    alert('Network error occurred');
                }).always(function() {
                    button.prop('disabled', false).text('Save Template Assignments');
                });
            });
            
            // Remove URL pattern
            $(document).on('click', '.remove-pattern', function() {
                var pattern = $(this).data('pattern');
                var patternItem = $(this).closest('.pattern-item');
                
                if (!confirm('Are you sure you want to remove this pattern: ' + pattern + '?')) {
                    return;
                }
                
                var button = $(this);
                button.prop('disabled', true).text('Removing...');
                
                $.post(ajaxurl, {
                    action: 'cgt_remove_url_pattern',
                    pattern: pattern,
                    nonce: '<?php echo wp_create_nonce('cgt_url_pattern'); ?>'
                }, function(response) {
                    if (response.success) {
                        // Remove the pattern item from the list
                        patternItem.fadeOut(300, function() {
                            $(this).remove();
                        });
                        
                        // Show success message
                        var successMsg = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>Pattern removed successfully!</p></div>');
                        $('.url-patterns-list').prepend(successMsg);
                        
                        // Auto-dismiss success message
                        setTimeout(function() {
                            successMsg.fadeOut(500, function() { $(this).remove(); });
                        }, 3000);
                    } else {
                        alert('Error: ' + response.data);
                        button.prop('disabled', false).text('Remove');
                    }
                }).fail(function() {
                    alert('Network error occurred');
                    button.prop('disabled', false).text('Remove');
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * Display setup status
     */
    private function display_setup_status() {
        $theme_dir = get_stylesheet_directory();
        $languages_dir = $theme_dir . '/languages';
        $functions_file = $theme_dir . '/functions.php';
        $mu_plugin = WP_CONTENT_DIR . '/mu-plugins/cgt-theme-locale.php';
        
        echo '<h3>Setup Status</h3>';
        
        // Check languages directory
        if (is_dir($languages_dir)) {
            echo '<div class="status-item status-ok">✓ Languages directory exists</div>';
        } else {
            echo '<div class="status-item status-error">✗ Languages directory missing</div>';
        }
        
        // Check functions.php
        if (file_exists($functions_file)) {
            $content = file_get_contents($functions_file);
            if (strpos($content, 'load_theme_textdomain') !== false) {
                echo '<div class="status-item status-ok">✓ Text domain loading configured</div>';
            } else {
                echo '<div class="status-item status-error">✗ Text domain loading not configured</div>';
            }
        }
        
        // Check must-use plugin
        if (file_exists($mu_plugin)) {
            echo '<div class="status-item status-ok">✓ URL detection plugin active</div>';
        } else {
            echo '<div class="status-item status-error">✗ URL detection plugin missing</div>';
        }
        
        // Check translation files
        $spanish_locale = $this->get_selected_spanish_locale();
        $po_file = $languages_dir . '/' . get_template() . '-' . $spanish_locale . '.po';
        $mo_file = $languages_dir . '/' . get_template() . '-' . $spanish_locale . '.mo';
        
        if (file_exists($po_file) && file_exists($mo_file)) {
            echo '<div class="status-item status-ok">✓ Translation files exist</div>';
        } else {
            echo '<div class="status-item status-error">✗ Translation files missing</div>';
        }
    }
    
    /**
     * Display assignment summary
     */
    private function display_assignment_summary() {
        $assignments = get_option('cgt_template_assignments', array());
        
        if (!empty($assignments)) {
            echo '<div class="assignment-summary">';
            echo '<h4>Current Template Assignments (' . count($assignments) . ')</h4>';
            echo '<div class="current-assignments">';
            
            foreach ($assignments as $template => $language) {
                $language_name = $this->get_language_name($language);
                echo '<span class="assignment-badge">';
                echo '<code>' . esc_html($template) . '</code> → ' . esc_html($language_name);
                echo '</span>';
            }
            
            echo '</div>';
            echo '</div>';
        } else {
            echo '<div class="assignment-summary">';
            echo '<p class="no-assignments">No template assignments configured yet.</p>';
            echo '</div>';
        }
    }
    
    /**
     * Get language name from code
     */
    private function get_language_name($code) {
        $languages = $this->get_available_languages();
        return isset($languages[$code]) ? $languages[$code] : $code;
    }
    
    /**
     * Display template assignments
     */
    private function display_template_assignments() {
        $theme_dir = get_stylesheet_directory();
        $template_files = $this->get_theme_template_files($theme_dir);
        $assignments = get_option('cgt_template_assignments', array());
        
        if (empty($template_files)) {
            echo '<p>No template files found in the active theme.</p>';
            return;
        }
        
        echo '<div class="template-assignments-grid">';
        
        foreach ($template_files as $template_file) {
            $relative_path = str_replace($theme_dir . '/', '', $template_file);
            $assigned_language = isset($assignments[$relative_path]) ? $assignments[$relative_path] : '';
            
            echo '<div class="template-assignment-item">';
            echo '<div class="template-info">';
            echo '<strong>' . esc_html($relative_path) . '</strong>';
            echo '<div class="template-description">' . $this->get_template_description($relative_path) . '</div>';
            echo '</div>';
            echo '<div class="language-assignment">';
            echo '<select name="template_assignments[' . esc_attr($relative_path) . ']">';
            echo '<option value="">Default (English)</option>';
            
            $languages = $this->get_available_languages();
            foreach ($languages as $code => $name) {
                $selected = ($assigned_language === $code) ? 'selected' : '';
                echo '<option value="' . esc_attr($code) . '" ' . $selected . '>' . esc_html($name) . '</option>';
            }
            
            echo '</select>';
            echo '</div>';
            echo '</div>';
        }
        
        echo '</div>';
    }
    
    /**
     * Get theme template files
     */
    private function get_theme_template_files($theme_dir) {
        $template_files = array();
        $extensions = array('php');
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($theme_dir)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $extension = strtolower($file->getExtension());
                if (in_array($extension, $extensions)) {
                    $file_path = $file->getPathname();
                    
                    // Skip certain directories and files
                    if (strpos($file_path, '/node_modules/') !== false ||
                        strpos($file_path, '/vendor/') !== false ||
                        strpos($file_path, '/.git/') !== false ||
                        strpos($file_path, '/languages/') !== false) {
                        continue;
                    }
                    
                    $template_files[] = $file_path;
                }
            }
        }
        
        sort($template_files);
        return $template_files;
    }
    
    /**
     * Get template description
     */
    private function get_template_description($template_file) {
        $descriptions = array(
            'index.php' => 'Main template file',
            'header.php' => 'Header template',
            'footer.php' => 'Footer template',
            'sidebar.php' => 'Sidebar template',
            'single.php' => 'Single post template',
            'page.php' => 'Page template',
            'archive.php' => 'Archive template',
            'home.php' => 'Home page template',
            'front-page.php' => 'Front page template',
            '404.php' => '404 error template',
            'search.php' => 'Search results template',
        );
        
        // Check for pattern matches
        if (strpos($template_file, 'header-') === 0) {
            return 'Header variant template';
        } elseif (strpos($template_file, 'footer-') === 0) {
            return 'Footer variant template';
        } elseif (strpos($template_file, 'page-') === 0) {
            return 'Custom page template';
        } elseif (strpos($template_file, 'single-') === 0) {
            return 'Custom post type template';
        }
        
        return isset($descriptions[$template_file]) ? $descriptions[$template_file] : 'Custom template';
    }
    
    /**
     * Get available languages
     */
    private function get_available_languages() {
        // Get languages from main plugin settings
        $settings = CGT_Settings::get_instance();
        if (method_exists($settings, 'get_available_languages')) {
            return $settings->get_available_languages();
        }
        
        // Fallback to default languages
        return array(
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese'
        );
    }
    
    /**
     * Display URL patterns
     */
    private function display_url_patterns() {
        $patterns = get_option('cgt_url_patterns', array('/es/', '/spanish/', '/nuestros-abogados/'));
        
        echo '<h3>Current URL Patterns</h3>';
        foreach ($patterns as $pattern) {
            echo '<div class="pattern-item">';
            echo '<input type="text" value="' . esc_attr($pattern) . '" readonly />';
            echo '<button type="button" class="button button-small remove-pattern" data-pattern="' . esc_attr($pattern) . '">Remove</button>';
            echo '</div>';
        }
    }
    
    /**
     * AJAX: Setup theme translations
     */
    public function ajax_setup_theme_translations() {
        check_ajax_referer('cgt_theme_setup', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        try {
            $this->setup_theme_translations();
            wp_send_json_success('Theme translations setup completed successfully!');
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Setup theme translations
     */
    private function setup_theme_translations() {
        $theme_dir = get_stylesheet_directory();
        $languages_dir = $theme_dir . '/languages';
        $functions_file = $theme_dir . '/functions.php';
        $active_theme = get_template();
        $child_theme = get_stylesheet();
        
        // Get child theme text domain from style.css
        $child_text_domain = $child_theme;
        if ($child_theme !== $active_theme && file_exists($theme_dir . '/style.css')) {
            $style_content = file_get_contents($theme_dir . '/style.css');
            if (preg_match('/Text Domain:\s*(.+)/i', $style_content, $matches)) {
                $child_text_domain = trim($matches[1]);
            }
        }
        
        // Use child theme text domain for setup, fallback to parent
        $setup_text_domain = ($child_theme !== $active_theme) ? $child_text_domain : $active_theme;
        
        // Create languages directory
        if (!is_dir($languages_dir)) {
            if (!wp_mkdir_p($languages_dir)) {
                throw new Exception('Failed to create languages directory');
            }
        }
        
        // Add text domain loading to functions.php
        if (file_exists($functions_file)) {
            $content = file_get_contents($functions_file);
            if (strpos($content, 'load_theme_textdomain') === false) {
                // Find the theme setup function
                $setup_pattern = '/function\s+\w*setup\s*\(\s*\)\s*\{/';
                if (preg_match($setup_pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
                    // Existing setup function found - add text domain loading
                    $insert_pos = $matches[0][1] + strlen($matches[0][0]);
                    $text_domain_code = "\n        // Load theme text domain for translations\n";
                    $text_domain_code .= "        load_theme_textdomain('{$setup_text_domain}', get_stylesheet_directory() . '/languages');\n";
                    
                    $content = substr_replace($content, $text_domain_code, $insert_pos, 0);
                    file_put_contents($functions_file, $content);
                } else {
                    // No setup function found - create one
                    $this->create_theme_setup_function($functions_file, $setup_text_domain);
                }
            }
        } else {
            // No functions.php file - create one with setup function
            $this->create_functions_file($functions_file, $setup_text_domain);
        }
        
        // Create must-use plugin
        $this->create_mu_plugin();
        
        // Generate basic translation files
        $this->generate_basic_translation_files();
    }
    
    /**
     * Create must-use plugin for URL detection
     */
    private function create_mu_plugin() {
        global $wpdb;
        
        $mu_dir = WP_CONTENT_DIR . '/mu-plugins';
        if (!is_dir($mu_dir)) {
            wp_mkdir_p($mu_dir);
        }
        
        $patterns = get_option('cgt_url_patterns', array('/es/', '/spanish/', '/nuestros-abogados/'));
        $active_theme = get_template();
        $child_theme = get_stylesheet();
        $spanish_locale = $this->get_selected_spanish_locale();
        
        // Get child theme text domain from style.css
        $child_theme_path = get_stylesheet_directory() . '/style.css';
        $child_text_domain = $child_theme; // fallback to stylesheet name
        if (file_exists($child_theme_path)) {
            $style_content = file_get_contents($child_theme_path);
            if (preg_match('/Text Domain:\s*(.+)/i', $style_content, $matches)) {
                $child_text_domain = trim($matches[1]);
            }
        }
        
        // Convert underscore to hyphen for HTML lang attribute (es_US -> es-US)
        $html_lang = str_replace('_', '-', $spanish_locale);
        
        // Get database translations
        $strings_table = $wpdb->prefix . 'cgt_strings';
        $translations_table = $wpdb->prefix . 'cgt_string_translations';
        $base_language = explode('_', $spanish_locale)[0];
        
        $query = "SELECT s.original_string, st.translated_string 
                  FROM {$strings_table} s 
                  JOIN {$translations_table} st ON s.string_id = st.string_id 
                  WHERE st.language_code = %s AND st.status = 'active'
                  ORDER BY s.original_string";
        
        $query = $wpdb->prepare($query, $base_language);
        $results = $wpdb->get_results($query);
        
        // Build translations array for PHP export
        $db_translations = array();
        if ($results) {
            foreach ($results as $result) {
                $db_translations[$result->original_string] = $result->translated_string;
            }
        }
        
        // Fallback hardcoded translations
        $fallback_translations = array(
            'Connect with us!' => '¡Conéctate con nosotros!',
            'Call now for a FREE consultation' => 'Llame ahora para una consulta GRATUITA',
            'Menu' => 'Menú',
            'Search Our Site...' => 'Buscar en nuestro sitio...',
            'Go' => 'Ir',
            'Call' => 'Llamar',
            'Text' => 'Texto'
        );
        
        // Merge database and fallback translations
        $all_translations = array_merge($fallback_translations, $db_translations);
        
        $plugin_content = "<?php\n";
        $plugin_content .= "/**\n";
        $plugin_content .= " * CGT Theme Locale Switcher\n";
        $plugin_content .= " * Auto-generated by CGT Plugin\n";
        $plugin_content .= " * Using locale: {$spanish_locale}\n";
        $plugin_content .= " */\n\n";
        $plugin_content .= "\$request_uri = \$_SERVER['REQUEST_URI'] ?? '';\n";
        $plugin_content .= "\$spanish_patterns = " . var_export($patterns, true) . ";\n\n";
        $plugin_content .= "\$is_spanish = false;\n";
        $plugin_content .= "foreach (\$spanish_patterns as \$pattern) {\n";
        $plugin_content .= "    if (strpos(\$request_uri, \$pattern) !== false) {\n";
        $plugin_content .= "        \$is_spanish = true;\n";
        $plugin_content .= "        break;\n";
        $plugin_content .= "    }\n";
        $plugin_content .= "}\n\n";
        $plugin_content .= "if (\$is_spanish) {\n";
        $plugin_content .= "    add_filter('locale', function() { return '{$spanish_locale}'; }, 1);\n";
        $plugin_content .= "    add_filter('pre_option_WPLANG', function() { return '{$spanish_locale}'; });\n";
        $plugin_content .= "    add_filter('language_attributes', function() { return 'lang=\"{$html_lang}\"'; });\n";
        $plugin_content .= "    \n";
        $plugin_content .= "    add_action('after_setup_theme', function() {\n";
        $plugin_content .= "        global \$locale;\n";
        $plugin_content .= "        \$locale = '{$spanish_locale}';\n";
        $plugin_content .= "        unload_textdomain('{$active_theme}');\n";
        $plugin_content .= "        load_textdomain('{$active_theme}', get_stylesheet_directory() . '/languages/{$active_theme}-{$spanish_locale}.mo');\n";
        if ($child_theme !== $active_theme) {
            $plugin_content .= "        unload_textdomain('{$child_text_domain}');\n";
            $plugin_content .= "        load_textdomain('{$child_text_domain}', get_stylesheet_directory() . '/languages/{$child_text_domain}-{$spanish_locale}.mo');\n";
        }
        $plugin_content .= "    }, 999);\n";
        $plugin_content .= "    \n";
        $plugin_content .= "    \$translations = " . var_export($all_translations, true) . ";\n";
        $plugin_content .= "    \n";
        $plugin_content .= "    add_filter('gettext', function(\$translation, \$text, \$domain) use (\$translations) {\n";
        $plugin_content .= "        // Handle parent theme domain\n";
        $plugin_content .= "        if (\$domain === '{$active_theme}') {\n";
        $plugin_content .= "            if (isset(\$translations[\$text])) {\n";
        $plugin_content .= "                return \$translations[\$text];\n";
        $plugin_content .= "            }\n";
        $plugin_content .= "        }\n";
        if ($child_theme !== $active_theme) {
            $plugin_content .= "        // Handle child theme domain\n";
            $plugin_content .= "        if (\$domain === '{$child_text_domain}') {\n";
            $plugin_content .= "            if (isset(\$translations[\$text])) {\n";
            $plugin_content .= "                return \$translations[\$text];\n";
            $plugin_content .= "            }\n";
            $plugin_content .= "        }\n";
        }
        $plugin_content .= "        return \$translation;\n";
        $plugin_content .= "    }, 10, 3);\n";
        $plugin_content .= "}\n";
        
        file_put_contents($mu_dir . '/cgt-theme-locale.php', $plugin_content);
    }
    
    /**
     * Generate basic translation files
     */
    private function generate_basic_translation_files() {
        $theme_dir = get_stylesheet_directory();
        $languages_dir = $theme_dir . '/languages';
        $active_theme = get_template();
        $child_theme = get_stylesheet();
        $spanish_locale = $this->get_selected_spanish_locale();
        
        // Get child theme text domain from style.css
        $child_text_domain = $child_theme;
        if ($child_theme !== $active_theme && file_exists($theme_dir . '/style.css')) {
            $style_content = file_get_contents($theme_dir . '/style.css');
            if (preg_match('/Text Domain:\s*(.+)/i', $style_content, $matches)) {
                $child_text_domain = trim($matches[1]);
            }
        }
        
        // Get language name for the selected locale
        $language_name = $this->get_language_name_for_locale($spanish_locale);
        
        // Basic translations
        $translations = array(
            'Connect with us!' => '¡Conéctate con nosotros!',
            'Call now for a FREE consultation' => 'Llame ahora para una consulta GRATUITA',
            'EN Español >' => 'English >',
            'English >' => 'En Español >',
            'Text' => 'Texto',
            'Call' => 'Llamar',
            'Menu' => 'Menú',
            'Search Our Site...' => 'Buscar en nuestro sitio...',
            'Go' => 'Ir'
        );
        
        // Generate PO file
        $po_content = "# Translation file for {$active_theme} theme\n";
        $po_content .= "# Language: {$language_name} ({$spanish_locale})\n";
        $po_content .= "# Generated: " . date('Y-m-d H:i:s') . "\n";
        $po_content .= "# Generator: CGT Plugin\n\n";
        
        $po_content .= "msgid \"\"\n";
        $po_content .= "msgstr \"\"\n";
        $po_content .= "\"Language: {$spanish_locale}\\n\"\n";
        $po_content .= "\"MIME-Version: 1.0\\n\"\n";
        $po_content .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
        $po_content .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
        $po_content .= "\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n\n";
        
        foreach ($translations as $original => $translated) {
            $po_content .= "msgid \"" . addslashes($original) . "\"\n";
            $po_content .= "msgstr \"" . addslashes($translated) . "\"\n\n";
        }
        
        $po_file = $languages_dir . "/{$active_theme}-{$spanish_locale}.po";
        $mo_file = $languages_dir . "/{$active_theme}-{$spanish_locale}.mo";
        
        file_put_contents($po_file, $po_content);
        
        // Generate MO file
        if (function_exists('exec')) {
            $msgfmt = `which msgfmt 2>/dev/null`;
            if (!empty($msgfmt)) {
                exec("msgfmt -o " . escapeshellarg($mo_file) . " " . escapeshellarg($po_file));
            }
        }
        
        // Also generate files for child theme text domain if different from parent
        if ($child_theme !== $active_theme) {
            // Generate child theme PO file
            $child_po_content = "# Translation file for {$child_text_domain} (child theme)\n";
            $child_po_content .= "# Language: {$language_name} ({$spanish_locale})\n";
            $child_po_content .= "# Generated: " . date('Y-m-d H:i:s') . "\n";
            $child_po_content .= "# Generator: CGT Plugin\n\n";
            
            $child_po_content .= "msgid \"\"\n";
            $child_po_content .= "msgstr \"\"\n";
            $child_po_content .= "\"Language: {$spanish_locale}\\n\"\n";
            $child_po_content .= "\"MIME-Version: 1.0\\n\"\n";
            $child_po_content .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
            $child_po_content .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
            $child_po_content .= "\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n\n";
            
            foreach ($translations as $original => $translated) {
                $child_po_content .= "msgid \"" . addslashes($original) . "\"\n";
                $child_po_content .= "msgstr \"" . addslashes($translated) . "\"\n\n";
            }
            
            $child_po_file = $languages_dir . "/{$child_text_domain}-{$spanish_locale}.po";
            $child_mo_file = $languages_dir . "/{$child_text_domain}-{$spanish_locale}.mo";
            
            file_put_contents($child_po_file, $child_po_content);
            
            // Generate child theme MO file
            if (function_exists('exec')) {
                $msgfmt = `which msgfmt 2>/dev/null`;
                if (!empty($msgfmt)) {
                    exec("msgfmt -o " . escapeshellarg($child_mo_file) . " " . escapeshellarg($child_po_file));
                }
            }
        }
        
        // Fallback: simple MO generation
        if (!file_exists($mo_file)) {
            $this->generate_mo_file($translations, $mo_file);
        }
    }
    
    /**
     * Simple MO file generation
     */
    private function generate_mo_file($translations, $mo_file) {
        $entries = count($translations);
        
        // MO file header
        $mo_content = pack('V', 0x950412de); // Magic number
        $mo_content .= pack('V', 0); // Version
        $mo_content .= pack('V', $entries); // Number of strings
        $mo_content .= pack('V', 28); // Offset of table with original strings
        $mo_content .= pack('V', 28 + 8 * $entries); // Offset of table with translation strings
        $mo_content .= pack('V', 0); // Size of hashing table
        $mo_content .= pack('V', 0); // Offset of hashing table
        
        // Build string tables
        $originals = '';
        $translations_str = '';
        $original_offsets = array();
        $translation_offsets = array();
        
        $offset = 0;
        foreach ($translations as $original => $translated) {
            $original_offsets[] = array(strlen($original), $offset);
            $originals .= $original . "\0";
            $offset += strlen($original) + 1;
        }
        
        $offset = 0;
        foreach ($translations as $original => $translated) {
            $translation_offsets[] = array(strlen($translated), $offset);
            $translations_str .= $translated . "\0";
            $offset += strlen($translated) + 1;
        }
        
        // Add offset tables
        $strings_offset = 28 + 16 * $entries;
        $original_table_offset = $strings_offset;
        
        foreach ($original_offsets as $offset_data) {
            $mo_content .= pack('V', $offset_data[0]); // Length
            $mo_content .= pack('V', $original_table_offset + $offset_data[1]); // Offset
        }
        
        $translation_table_offset = $original_table_offset + strlen($originals);
        foreach ($translation_offsets as $offset_data) {
            $mo_content .= pack('V', $offset_data[0]); // Length
            $mo_content .= pack('V', $translation_table_offset + $offset_data[1]); // Offset
        }
        
        // Add strings
        $mo_content .= $originals;
        $mo_content .= $translations_str;
        
        file_put_contents($mo_file, $mo_content);
    }
    
    /**
     * AJAX: Generate theme files
     */
    public function ajax_generate_theme_files() {
        check_ajax_referer('cgt_theme_generate', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        try {
            $this->generate_from_plugin_strings();
            wp_send_json_success('Translation files generated successfully from plugin strings!');
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Generate translation files from plugin string translations
     */
    private function generate_from_plugin_strings() {
        global $wpdb;
        
        $active_theme = get_template();
        $spanish_locale = $this->get_selected_spanish_locale();
        $strings_table = $wpdb->prefix . 'cgt_strings';
        $translations_table = $wpdb->prefix . 'cgt_string_translations';
        
        // Get the base language code (es) from the locale (es_US -> es)
        $base_language = explode('_', $spanish_locale)[0];
        
        // Get all Spanish translations for the base language
        $query = "SELECT s.original_string, st.translated_string 
                  FROM {$strings_table} s 
                  JOIN {$translations_table} st ON s.string_id = st.string_id 
                  WHERE st.language_code = %s AND st.status = 'active'
                  ORDER BY s.original_string";
        
        $query = $wpdb->prepare($query, $base_language);
        
        $results = $wpdb->get_results($query);
        
        if (empty($results)) {
            throw new Exception("No {$base_language} translations found in plugin database");
        }
        
        $translations = array();
        foreach ($results as $result) {
            $translations[$result->original_string] = $result->translated_string;
        }
        
        // Generate files
        $theme_dir = get_stylesheet_directory();
        $languages_dir = $theme_dir . '/languages';
        
        if (!is_dir($languages_dir)) {
            wp_mkdir_p($languages_dir);
        }
        
        // Get language name for the selected locale
        $language_name = $this->get_language_name_for_locale($spanish_locale);
        
        // Generate PO file
        $po_content = "# Translation file for {$active_theme} theme\n";
        $po_content .= "# Language: {$language_name} ({$spanish_locale})\n";
        $po_content .= "# Generated: " . date('Y-m-d H:i:s') . "\n";
        $po_content .= "# Generator: CGT Plugin (from string translations)\n\n";
        
        $po_content .= "msgid \"\"\n";
        $po_content .= "msgstr \"\"\n";
        $po_content .= "\"Language: {$spanish_locale}\\n\"\n";
        $po_content .= "\"MIME-Version: 1.0\\n\"\n";
        $po_content .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
        $po_content .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
        $po_content .= "\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n\n";
        
        foreach ($translations as $original => $translated) {
            $po_content .= "msgid \"" . addslashes($original) . "\"\n";
            $po_content .= "msgstr \"" . addslashes($translated) . "\"\n\n";
        }
        
        $po_file = $languages_dir . "/{$active_theme}-{$spanish_locale}.po";
        $mo_file = $languages_dir . "/{$active_theme}-{$spanish_locale}.mo";
        
        file_put_contents($po_file, $po_content);
        $this->generate_mo_file($translations, $mo_file);
        
        // Update must-use plugin with new translations
        $this->update_mu_plugin_translations($translations);
    }
    
    /**
     * Update must-use plugin with new translations
     */
    private function update_mu_plugin_translations($translations) {
        $patterns = get_option('cgt_url_patterns', array('/es/', '/spanish/', '/nuestros-abogados/'));
        $active_theme = get_template();
        $spanish_locale = $this->get_selected_spanish_locale();
        
        // Convert underscore to hyphen for HTML lang attribute (es_US -> es-US)
        $html_lang = str_replace('_', '-', $spanish_locale);
        
        $plugin_content = "<?php\n";
        $plugin_content .= "/**\n";
        $plugin_content .= " * CGT Theme Locale Switcher\n";
        $plugin_content .= " * Auto-generated by CGT Plugin\n";
        $plugin_content .= " * Updated: " . date('Y-m-d H:i:s') . "\n";
        $plugin_content .= " * Using locale: {$spanish_locale}\n";
        $plugin_content .= " */\n\n";
        $plugin_content .= "\$request_uri = \$_SERVER['REQUEST_URI'] ?? '';\n";
        $plugin_content .= "\$spanish_patterns = " . var_export($patterns, true) . ";\n\n";
        $plugin_content .= "\$is_spanish = false;\n";
        $plugin_content .= "foreach (\$spanish_patterns as \$pattern) {\n";
        $plugin_content .= "    if (strpos(\$request_uri, \$pattern) !== false) {\n";
        $plugin_content .= "        \$is_spanish = true;\n";
        $plugin_content .= "        break;\n";
        $plugin_content .= "    }\n";
        $plugin_content .= "}\n\n";
        $plugin_content .= "if (\$is_spanish) {\n";
        $plugin_content .= "    add_filter('locale', function() { return '{$spanish_locale}'; }, 1);\n";
        $plugin_content .= "    add_filter('pre_option_WPLANG', function() { return '{$spanish_locale}'; });\n";
        $plugin_content .= "    add_filter('language_attributes', function() { return 'lang=\"{$html_lang}\"'; });\n";
        $plugin_content .= "    \n";
        $plugin_content .= "    add_action('after_setup_theme', function() {\n";
        $plugin_content .= "        global \$locale;\n";
        $plugin_content .= "        \$locale = '{$spanish_locale}';\n";
        $plugin_content .= "        unload_textdomain('{$active_theme}');\n";
        $plugin_content .= "        load_textdomain('{$active_theme}', get_stylesheet_directory() . '/languages/{$active_theme}-{$spanish_locale}.mo');\n";
        $plugin_content .= "    }, 999);\n";
        $plugin_content .= "    \n";
        $plugin_content .= "    add_filter('gettext', function(\$translation, \$text, \$domain) {\n";
        $plugin_content .= "        if (\$domain === '{$active_theme}') {\n";
        $plugin_content .= "            \$translations = " . var_export($translations, true) . ";\n";
        $plugin_content .= "            if (isset(\$translations[\$text])) {\n";
        $plugin_content .= "                return \$translations[\$text];\n";
        $plugin_content .= "            }\n";
        $plugin_content .= "        }\n";
        $plugin_content .= "        return \$translation;\n";
        $plugin_content .= "    }, 10, 3);\n";
        $plugin_content .= "}\n";
        
        $mu_dir = WP_CONTENT_DIR . '/mu-plugins';
        if (!is_dir($mu_dir)) {
            wp_mkdir_p($mu_dir);
        }
        
        file_put_contents($mu_dir . '/cgt-theme-locale.php', $plugin_content);
    }
    
    /**
     * AJAX: Add URL pattern
     */
    public function ajax_add_url_pattern() {
        check_ajax_referer('cgt_url_pattern', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $pattern = sanitize_text_field($_POST['pattern']);
        if (empty($pattern)) {
            wp_send_json_error('Pattern cannot be empty');
        }
        
        $patterns = get_option('cgt_url_patterns', array());
        if (!in_array($pattern, $patterns)) {
            $patterns[] = $pattern;
            update_option('cgt_url_patterns', $patterns);
            
            // Regenerate must-use plugin
            $this->create_mu_plugin();
        }
        
        wp_send_json_success('Pattern added successfully');
    }
    
    /**
     * AJAX: Remove URL pattern
     */
    public function ajax_remove_url_pattern() {
        check_ajax_referer('cgt_url_pattern', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $pattern = sanitize_text_field($_POST['pattern']);
        if (empty($pattern)) {
            wp_send_json_error('Pattern cannot be empty');
        }
        
        $patterns = get_option('cgt_url_patterns', array());
        $key = array_search($pattern, $patterns);
        
        if ($key !== false) {
            unset($patterns[$key]);
            $patterns = array_values($patterns); // Re-index array
            update_option('cgt_url_patterns', $patterns);
            
            // Regenerate must-use plugin
            $this->create_mu_plugin();
            
            wp_send_json_success('Pattern removed successfully');
        } else {
            wp_send_json_error('Pattern not found');
        }
    }
    
    /**
     * AJAX: Save template assignments
     */
    public function ajax_save_template_assignments() {
        check_ajax_referer('cgt_template_assignments', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $assignments = isset($_POST['assignments']) ? $_POST['assignments'] : array();
        
        // Sanitize assignments
        $clean_assignments = array();
        foreach ($assignments as $template => $language) {
            $clean_template = sanitize_text_field($template);
            $clean_language = sanitize_text_field($language);
            if (!empty($clean_template) && !empty($clean_language)) {
                $clean_assignments[$clean_template] = $clean_language;
            }
        }
        
        // Save assignments
        update_option('cgt_template_assignments', $clean_assignments);
        
        // Regenerate must-use plugin to use template assignments
        $this->create_template_based_mu_plugin($clean_assignments);
        
        wp_send_json_success('Template assignments saved successfully');
    }
    
    /**
     * Create template-based must-use plugin
     */
    private function create_template_based_mu_plugin($assignments) {
        $mu_dir = WP_CONTENT_DIR . '/mu-plugins';
        if (!is_dir($mu_dir)) {
            wp_mkdir_p($mu_dir);
        }
        
        $active_theme = get_template();
        $spanish_locale = $this->get_selected_spanish_locale();
        
        // Convert underscore to hyphen for HTML lang attribute (es_US -> es-US)
        $html_lang = str_replace('_', '-', $spanish_locale);
        
        // Get base language code for database lookups (es_US -> es)
        $base_language = explode('_', $spanish_locale)[0];
        
        $plugin_content = "<?php\n";
        $plugin_content .= "/**\n";
        $plugin_content .= " * CGT Template-Based Locale Switcher\n";
        $plugin_content .= " * Auto-generated by CGT Plugin\n";
        $plugin_content .= " * Updated: " . date('Y-m-d H:i:s') . "\n";
        $plugin_content .= " * Using locale: {$spanish_locale}\n";
        $plugin_content .= " */\n\n";
        
        if (!empty($assignments)) {
            // Get base language for database queries
            $base_language = explode('_', $spanish_locale)[0];
            
            $plugin_content .= "// Apply template-based language switching\n";
            $plugin_content .= "add_action('template_include', function(\$template) {\n";
            $plugin_content .= "    \$current_template = basename(\$template);\n";
            $plugin_content .= "    \n";
            $plugin_content .= "    // Debug: Log template detection\n";
            $plugin_content .= "    error_log(\"CGT Debug: Template detected: '{\$current_template}'\");\n";
            $plugin_content .= "    \n";
            $plugin_content .= "    \$template_assignments = " . var_export($assignments, true) . ";\n";
            $plugin_content .= "    \n";
            $plugin_content .= "    if (isset(\$template_assignments[\$current_template])) {\n";
            $plugin_content .= "        \$language = \$template_assignments[\$current_template];\n";
            $plugin_content .= "        error_log(\"CGT Debug: Template '{\$current_template}' assigned to language '{\$language}'\");\n";
            $plugin_content .= "        \n";
            $plugin_content .= "        // Check for Spanish language (both es and es-US formats)\n";
            $plugin_content .= "        if (\$language === 'es' || strpos(\$language, 'es') === 0) {\n";
            $plugin_content .= "            error_log(\"CGT Debug: Spanish language detected, setting up filters\");\n";
            $plugin_content .= "            add_filter('locale', function() { return '{$spanish_locale}'; }, 999);\n";
            $plugin_content .= "            add_filter('pre_option_WPLANG', function() { return '{$spanish_locale}'; });\n";
            $plugin_content .= "            add_filter('language_attributes', function() { return 'lang=\"{$html_lang}\"'; });\n";
            $plugin_content .= "            \n";
            $plugin_content .= "            add_action('wp_head', function() {\n";
            $plugin_content .= "                global \$locale;\n";
            $plugin_content .= "                \$locale = '{$spanish_locale}';\n";
            $plugin_content .= "                unload_textdomain('{$active_theme}');\n";
            $plugin_content .= "                load_textdomain('{$active_theme}', get_stylesheet_directory() . '/languages/{$active_theme}-{$spanish_locale}.mo');\n";
            $plugin_content .= "            }, 1);\n";
            $plugin_content .= "            \n";
            $plugin_content .= "            // Add gettext filter for string translations from database\n";
            $plugin_content .= "            add_filter('gettext', function(\$translation, \$text, \$domain) {\n";
            $plugin_content .= "                global \$wpdb;\n";
            $plugin_content .= "                \n";
            $plugin_content .= "                if (\$domain === '{$active_theme}') {\n";
            $plugin_content .= "                    // Get translation from database - try multiple language code formats\n";
            $plugin_content .= "                    \$strings_table = \$wpdb->prefix . 'cgt_strings';\n";
            $plugin_content .= "                    \$translations_table = \$wpdb->prefix . 'cgt_string_translations';\n";
            $plugin_content .= "                    \n";
            $plugin_content .= "                    // Try different language code formats: es-US, es_US, es\n";
            $plugin_content .= "                    \$language_codes = ['{$html_lang}', '{$spanish_locale}', '{$base_language}'];\n";
            $plugin_content .= "                    \n";
            $plugin_content .= "                    foreach (\$language_codes as \$lang_code) {\n";
            $plugin_content .= "                        \$query = \"SELECT st.translated_string \n";
            $plugin_content .= "                                  FROM {\$strings_table} s \n";
            $plugin_content .= "                                  JOIN {\$translations_table} st ON s.string_id = st.string_id \n";
            $plugin_content .= "                                  WHERE s.original_string = %s \n";
            $plugin_content .= "                                  AND st.language_code = %s \n";
            $plugin_content .= "                                  AND st.status = 'active' \n";
            $plugin_content .= "                                  LIMIT 1\";\n";
            $plugin_content .= "                        \n";
            $plugin_content .= "                        \$translated = \$wpdb->get_var(\$wpdb->prepare(\$query, \$text, \$lang_code));\n";
            $plugin_content .= "                        \n";
            $plugin_content .= "                        if (!empty(\$translated)) {\n";
            $plugin_content .= "                            // Debug logging\n";
            $plugin_content .= "                            error_log(\"CGT Translation found: '{\$text}' -> '{\$translated}' (lang: {\$lang_code})\");\n";
            $plugin_content .= "                            return \$translated;\n";
            $plugin_content .= "                        }\n";
            $plugin_content .= "                    }\n";
            $plugin_content .= "                    \n";
            $plugin_content .= "                    // Debug logging for missing translations\n";
            $plugin_content .= "                    error_log(\"CGT Translation not found for: '{\$text}' (domain: {\$domain})\");\n";
            $plugin_content .= "                }\n";
            $plugin_content .= "                \n";
            $plugin_content .= "                return \$translation;\n";
            $plugin_content .= "            }, 10, 3);\n";
            $plugin_content .= "        }\n";
            $plugin_content .= "    }\n";
            $plugin_content .= "    \n";
            $plugin_content .= "    return \$template;\n";
            $plugin_content .= "}, 1);\n";
        } else {
            $plugin_content .= "// No template assignments configured\n";
        }
        
        file_put_contents($mu_dir . '/cgt-theme-locale.php', $plugin_content);
    }
    
    /**
     * Create theme setup function if it doesn't exist
     */
    private function create_theme_setup_function($functions_file, $text_domain) {
        $content = file_get_contents($functions_file);
        
        // Get the active theme name for function naming (always use parent theme)
        $active_theme = get_template();
        $function_name = str_replace('-', '_', $active_theme);
        
        // Create setup function at the end of the file
        $setup_function = "\n\n/**\n";
        $setup_function .= " * Theme setup function\n";
        $setup_function .= " * Added by CGT Plugin for translation support\n";
        $setup_function .= " */\n";
        $setup_function .= "if (!function_exists('{$function_name}_setup')) {\n";
        $setup_function .= "    function {$function_name}_setup() {\n";
        $setup_function .= "        // Load theme text domain for translations\n";
        $setup_function .= "        load_theme_textdomain('{$text_domain}', get_stylesheet_directory() . '/languages');\n";
        $setup_function .= "        \n";
        $setup_function .= "        // Add theme support for various features\n";
        $setup_function .= "        add_theme_support('post-thumbnails');\n";
        $setup_function .= "        add_theme_support('title-tag');\n";
        $setup_function .= "        add_theme_support('html5', array('search-form', 'comment-form', 'comment-list'));\n";
        $setup_function .= "    }\n";
        $setup_function .= "}\n";
        $setup_function .= "add_action('after_setup_theme', '{$function_name}_setup');\n";
        
        // Find the last closing tag to insert before it, or append to end
        if (preg_match('/\?\>\s*$/', $content)) {
            $content = preg_replace('/\?\>\s*$/', $setup_function . "\n?>", $content);
        } else {
            $content .= $setup_function;
        }
        
        file_put_contents($functions_file, $content);
    }
    
    /**
     * Create functions.php file if it doesn't exist
     */
    private function create_functions_file($functions_file, $text_domain) {
        // Get the active theme name for function naming (always use parent theme)
        $active_theme = get_template();
        $function_name = str_replace('-', '_', $active_theme);
        
        $functions_content = "<?php\n";
        $functions_content .= "/**\n";
        $functions_content .= " * Theme functions and definitions\n";
        $functions_content .= " * Generated by CGT Plugin\n";
        $functions_content .= " */\n\n";
        $functions_content .= "// Prevent direct access\n";
        $functions_content .= "if (!defined('ABSPATH')) {\n";
        $functions_content .= "    exit;\n";
        $functions_content .= "}\n\n";
        $functions_content .= "/**\n";
        $functions_content .= " * Theme setup function\n";
        $functions_content .= " */\n";
        $functions_content .= "if (!function_exists('{$function_name}_setup')) {\n";
        $functions_content .= "    function {$function_name}_setup() {\n";
        $functions_content .= "        // Load theme text domain for translations\n";
        $functions_content .= "        load_theme_textdomain('{$text_domain}', get_stylesheet_directory() . '/languages');\n";
        $functions_content .= "        \n";
        $functions_content .= "        // Add theme support for various features\n";
        $functions_content .= "        add_theme_support('post-thumbnails');\n";
        $functions_content .= "        add_theme_support('title-tag');\n";
        $functions_content .= "        add_theme_support('html5', array('search-form', 'comment-form', 'comment-list'));\n";
        $functions_content .= "        add_theme_support('automatic-feed-links');\n";
        $functions_content .= "    }\n";
        $functions_content .= "}\n";
        $functions_content .= "add_action('after_setup_theme', '{$function_name}_setup');\n";
        
        file_put_contents($functions_file, $functions_content);
    }
    
    /**
     * Display URL settings form
     */
    private function display_url_settings_form() {
        $url_settings = get_option('cgt_url_settings', array(
            'enabled' => false,
            'rewrite' => true,
            'hide_default' => true,
            'default_language' => 'en'
        ));
        
        $custom_languages = get_option('cgt_custom_languages', array());
        ?>
        <form id="cgt-url-settings-form">
            <?php wp_nonce_field('cgt_url_settings', 'cgt_url_settings_nonce'); ?>
            
            <table class="form-table">
                <tr>
                    <th scope="row">Enable URL Language Prefixes</th>
                    <td>
                        <label>
                            <input type="checkbox" name="url_enabled" value="1" <?php checked($url_settings['enabled']); ?>>
                            Add language codes to URLs (e.g., /es/page-name/)
                        </label>
                        <p class="description">When enabled, translated pages will include language codes in their URLs.</p>
                    </td>
                </tr>
                
                <tr class="url-dependent" <?php echo !$url_settings['enabled'] ? 'style="display:none;"' : ''; ?>>
                    <th scope="row">Default Language</th>
                    <td>
                        <select name="default_language">
                            <?php
                            // Get first language as default
                            $first_language = 'en';
                            if (!empty($custom_languages) && is_array($custom_languages)) {
                                $first_config = reset($custom_languages);
                                if (isset($first_config['language'])) {
                                    $first_language = $first_config['language'];
                                }
                            }
                            
                            if (!empty($custom_languages) && is_array($custom_languages)) {
                                foreach ($custom_languages as $language_config) {
                                    if (isset($language_config['language'])) {
                                        $lang_code = $language_config['language'];
                                        $variant = isset($language_config['variant']) ? $language_config['variant'] : '';
                                        $display_code = !empty($variant) ? $variant : $lang_code;
                                        $selected = selected($url_settings['default_language'], $lang_code, false);
                                        echo "<option value='{$lang_code}' {$selected}>{$display_code}</option>";
                                    }
                                }
                            } else {
                                echo '<option value="en" selected>en (English)</option>';
                                echo '<option value="es">es (Spanish)</option>';
                            }
                            ?>
                        </select>
                        <p class="description">The primary language of your website. This is typically the language your content is originally written in.</p>
                    </td>
                </tr>
                
                <tr class="url-dependent" <?php echo !$url_settings['enabled'] ? 'style="display:none;"' : ''; ?>>
                    <th scope="row">Hide Default Language from URLs</th>
                    <td>
                        <label>
                            <input type="checkbox" name="hide_default" value="1" <?php checked($url_settings['hide_default']); ?>>
                            Don't show language code for default language
                        </label>
                        <p class="description">
                            <strong>Enabled:</strong> Default language URLs have no prefix (e.g., /page-name/), other languages do (e.g., /es/page-name/)<br>
                            <strong>Disabled:</strong> All languages show prefixes (e.g., /en/page-name/, /es/page-name/)
                        </p>
                    </td>
                </tr>
                
                <tr class="url-dependent" <?php echo !$url_settings['enabled'] ? 'style="display:none;"' : ''; ?>>
                    <th scope="row">URL Structure</th>
                    <td>
                        <label>
                            <input type="radio" name="rewrite" value="1" <?php checked($url_settings['rewrite'], true); ?>>
                            Clean URLs (Recommended)
                        </label>
                        <p class="description">Language appears directly after domain: <code>site.com/es/page-name/</code></p>
                        
                        <label>
                            <input type="radio" name="rewrite" value="0" <?php checked($url_settings['rewrite'], false); ?>>
                            Language directory URLs
                        </label>
                        <p class="description">Language appears after /language/: <code>site.com/language/es/page-name/</code></p>
                    </td>
                </tr>
            </table>
            
            <div class="url-examples" <?php echo !$url_settings['enabled'] ? 'style="display:none;"' : ''; ?>>
                <h3>URL Examples</h3>
                <div id="url-examples-content">
                    <?php $this->display_url_examples($url_settings); ?>
                </div>
            </div>
            
            <p class="submit">
                <button type="submit" class="button button-primary">Save URL Settings</button>
            </p>
        </form>
        
        <script>
        jQuery(document).ready(function($) {
            // Show/hide dependent fields
            $('input[name="url_enabled"]').change(function() {
                if ($(this).is(':checked')) {
                    $('.url-dependent, .url-examples').show();
                } else {
                    $('.url-dependent, .url-examples').hide();
                }
            });
            
            // Update examples when settings change
            $('input[name="hide_default"], input[name="rewrite"], select[name="default_language"]').change(function() {
                updateUrlExamples();
            });
            
            function updateUrlExamples() {
                var hideDefault = $('input[name="hide_default"]').is(':checked');
                var useRewrite = $('input[name="rewrite"]:checked').val() == '1';
                var defaultLang = $('select[name="default_language"]').val();
                
                $.post(ajaxurl, {
                    action: 'cgt_get_url_examples',
                    nonce: '<?php echo wp_create_nonce('cgt_url_examples'); ?>',
                    hide_default: hideDefault,
                    rewrite: useRewrite,
                    default_language: defaultLang
                }, function(response) {
                    if (response.success) {
                        $('#url-examples-content').html(response.data);
                    }
                });
            }
            
            // Save form
            $('#cgt-url-settings-form').submit(function(e) {
                e.preventDefault();
                
                var formData = {
                    action: 'cgt_save_url_settings',
                    nonce: $('input[name="cgt_url_settings_nonce"]').val(),
                    url_enabled: $('input[name="url_enabled"]').is(':checked') ? 1 : 0,
                    hide_default: $('input[name="hide_default"]').is(':checked') ? 1 : 0,
                    rewrite: $('input[name="rewrite"]:checked').val(),
                    default_language: $('select[name="default_language"]').val()
                };
                
                $.post(ajaxurl, formData, function(response) {
                    if (response.success) {
                        $('<div class="notice notice-success is-dismissible"><p>URL settings saved successfully!</p></div>')
                            .insertAfter('.nav-tab-wrapper');
                    } else {
                        $('<div class="notice notice-error is-dismissible"><p>Error saving settings: ' + response.data + '</p></div>')
                            .insertAfter('.nav-tab-wrapper');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * Display URL examples based on current settings
     */
    private function display_url_examples($settings) {
        $examples = array();
        $base_url = home_url();
        
        // Default language examples
        if ($settings['hide_default']) {
            $examples['Default Language (' . $settings['default_language'] . ')'] = $base_url . '/sample-page/';
        } else {
            $prefix = $settings['rewrite'] ? '/' . $settings['default_language'] . '/' : '/language/' . $settings['default_language'] . '/';
            $examples['Default Language (' . $settings['default_language'] . ')'] = $base_url . $prefix . 'sample-page/';
        }
        
        // Other language examples
        $other_langs = array('es', 'fr', 'de');
        foreach ($other_langs as $lang) {
            if ($lang !== $settings['default_language']) {
                $prefix = $settings['rewrite'] ? '/' . $lang . '/' : '/language/' . $lang . '/';
                $examples[ucfirst($lang)] = $base_url . $prefix . 'sample-page/';
                break; // Just show one example
            }
        }
        
        echo '<table class="widefat">';
        foreach ($examples as $language => $url) {
            echo '<tr>';
            echo '<td><strong>' . esc_html($language) . '</strong></td>';
            echo '<td><code>' . esc_html($url) . '</code></td>';
            echo '</tr>';
        }
        echo '</table>';
    }
    
    /**
     * AJAX handler for saving URL settings
     */
    public function ajax_save_url_settings() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_url_settings')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        $settings = array(
            'enabled' => intval($_POST['url_enabled']),
            'hide_default' => intval($_POST['hide_default']),
            'rewrite' => intval($_POST['rewrite']),
            'default_language' => sanitize_text_field($_POST['default_language'])
        );
        
        update_option('cgt_url_settings', $settings);
        
        // If URL settings are enabled, we need to flush rewrite rules
        if ($settings['enabled']) {
            // Add the URL rewrite functionality
            $this->setup_url_rewriting();
            flush_rewrite_rules();
        }
        
        wp_send_json_success('URL settings saved successfully!');
    }
    
    /**
     * Setup URL rewriting functionality
     */
    private function setup_url_rewriting() {
        $url_settings = get_option('cgt_url_settings');
        if ($url_settings['enabled']) {
            // Initialize the URL Manager to handle rewrite rules
            CGT_URL_Manager::get_instance();
        }
    }
    
    /**
     * AJAX handler for getting URL examples
     */
    public function ajax_get_url_examples() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_url_examples')) {
            wp_die('Security check failed');
        }
        
        $settings = array(
            'enabled' => true,
            'hide_default' => isset($_POST['hide_default']) ? (bool)$_POST['hide_default'] : false,
            'rewrite' => isset($_POST['rewrite']) ? (bool)$_POST['rewrite'] : true,
            'default_language' => sanitize_text_field($_POST['default_language'])
        );
        
        ob_start();
        $this->display_url_examples($settings);
        $html = ob_get_clean();
        
        wp_send_json_success($html);
    }
}

// Initialize
CGT_Theme_Manager::get_instance();