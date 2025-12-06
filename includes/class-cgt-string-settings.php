<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CGT String Settings
 * 
 * Admin interface for string translation management
 */
class CGT_String_Settings {
    private static $instance = null;
    private $string_scanner;
    private $string_manager;
    
    private function __construct() {
        $this->string_scanner = CGT_String_Scanner::get_instance();
        $this->string_manager = CGT_String_Manager::get_instance();
        
        add_action('admin_enqueue_scripts', array($this, 'enqueue_string_scripts'));
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Add string translation submenu page
     */
    public function add_string_translation_page() {
        add_submenu_page(
            'cgt-translate-settings',
            __('String Translation', 'cgt-translate'),
            __('String Translation', 'cgt-translate'),
            'manage_options',
            'cgt-string-translate',
            array($this, 'render_string_translation_page')
        );
    }
    
    /**
     * Enqueue scripts for string translation
     */
    public function enqueue_string_scripts($hook_suffix) {
        if (strpos($hook_suffix, 'cgt-string-translate') === false) {
            return;
        }
        
        wp_enqueue_script(
            'cgt-string-translate',
            plugin_dir_url(dirname(__FILE__)) . 'js/string-translate.js',
            array('jquery'),
            '1.0.0',
            true
        );
        
        wp_localize_script('cgt-string-translate', 'cgtStringTranslate', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cgt_string_translate_nonce'),
            'strings' => array(
                'confirmScan' => __('This will scan all selected plugins/themes for translatable strings. Continue?', 'cgt-translate'),
                'confirmBulkTranslate' => __('This will translate all selected strings using GPT. Continue?', 'cgt-translate'),
                'scanInProgress' => __('Scanning in progress...', 'cgt-translate'),
                'translationInProgress' => __('Translation in progress...', 'cgt-translate'),
                'selectStrings' => __('Please select strings to translate.', 'cgt-translate'),
                'selectLanguage' => __('Please select a target language.', 'cgt-translate')
            )
        ));
        
        wp_enqueue_style(
            'cgt-string-translate-css',
            plugin_dir_url(dirname(__FILE__)) . 'css/string-translate.css',
            array(),
            '1.0.0'
        );
    }
    
    /**
     * Render string translation page
     */
    public function render_string_translation_page() {
        $current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'scan';
        
        ?>
        <div class="wrap">
            <h1><?php _e('String Translation', 'cgt-translate'); ?></h1>
            
            <nav class="nav-tab-wrapper">
                <a href="?page=cgt-string-translate&tab=scan" 
                   class="nav-tab <?php echo $current_tab === 'scan' ? 'nav-tab-active' : ''; ?>">
                    <?php _e('Scan & Import', 'cgt-translate'); ?>
                </a>
                <a href="?page=cgt-string-translate&tab=manage" 
                   class="nav-tab <?php echo $current_tab === 'manage' ? 'nav-tab-active' : ''; ?>">
                    <?php _e('Manage Strings', 'cgt-translate'); ?>
                </a>
                <a href="?page=cgt-string-translate&tab=translate" 
                   class="nav-tab <?php echo $current_tab === 'translate' ? 'nav-tab-active' : ''; ?>">
                    <?php _e('Translate', 'cgt-translate'); ?>
                </a>
                <a href="?page=cgt-string-translate&tab=export" 
                   class="nav-tab <?php echo $current_tab === 'export' ? 'nav-tab-active' : ''; ?>">
                    <?php _e('Export/Import', 'cgt-translate'); ?>
                </a>
                <a href="?page=cgt-string-translate&tab=stats" 
                   class="nav-tab <?php echo $current_tab === 'stats' ? 'nav-tab-active' : ''; ?>">
                    <?php _e('Statistics', 'cgt-translate'); ?>
                </a>
            </nav>
            
            <div class="tab-content">
                <?php
                switch ($current_tab) {
                    case 'scan':
                        $this->render_scan_tab();
                        break;
                    case 'manage':
                        $this->render_manage_tab();
                        break;
                    case 'translate':
                        $this->render_translate_tab();
                        break;
                    case 'export':
                        $this->render_export_tab();
                        break;
                    case 'stats':
                        $this->render_stats_tab();
                        break;
                    default:
                        $this->render_scan_tab();
                }
                ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render scan & import tab
     */
    private function render_scan_tab() {
        $available_plugins = $this->string_scanner->get_available_plugins();
        $theme_data = $this->string_scanner->scan_theme();
        
        ?>
        <div class="cgt-string-scan-container">
            <div class="cgt-scan-section">
                <h2><?php _e('Scan for Translatable Strings', 'cgt-translate'); ?></h2>
                <p><?php _e('Select plugins and themes to scan for translatable strings. This will identify all text that can be translated using WordPress translation functions.', 'cgt-translate'); ?></p>
                
                <form id="cgt-string-scan-form">
                    <?php wp_nonce_field('cgt_string_scan', 'cgt_string_scan_nonce'); ?>
                    
                    <div class="cgt-scan-sources">
                        <div class="cgt-source-section">
                            <h3>
                                <label>
                                    <input type="checkbox" id="cgt-scan-theme" name="scan_theme" value="1" checked>
                                    <?php _e('Active Theme', 'cgt-translate'); ?>
                                </label>
                            </h3>
                            <div class="cgt-theme-info">
                                <strong><?php echo esc_html($theme_data['name']); ?></strong>
                                <span class="description">
                                    (<?php printf(__('Text Domain: %s', 'cgt-translate'), esc_html($theme_data['text_domain'])); ?>)
                                </span>
                            </div>
                        </div>
                        
                        <div class="cgt-source-section">
                            <h3><?php _e('Active Plugins', 'cgt-translate'); ?></h3>
                            <div class="cgt-plugin-selection">
                                <div class="cgt-bulk-actions">
                                    <button type="button" id="cgt-select-all-plugins"><?php _e('Select All', 'cgt-translate'); ?></button>
                                    <button type="button" id="cgt-deselect-all-plugins"><?php _e('Deselect All', 'cgt-translate'); ?></button>
                                </div>
                                
                                <?php foreach ($available_plugins as $plugin_file => $plugin_data): ?>
                                    <label class="cgt-plugin-item">
                                        <input type="checkbox" name="scan_plugins[]" value="<?php echo esc_attr($plugin_file); ?>" checked>
                                        <strong><?php echo esc_html($plugin_data['name']); ?></strong>
                                        <span class="description">
                                            (<?php printf(__('Text Domain: %s', 'cgt-translate'), esc_html($plugin_data['text_domain'])); ?>)
                                        </span>
                                        <?php if (!empty($plugin_data['description'])): ?>
                                            <div class="plugin-description"><?php echo esc_html(wp_trim_words($plugin_data['description'], 20)); ?></div>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="cgt-scan-options">
                        <h3><?php _e('Scan Options', 'cgt-translate'); ?></h3>
                        <label>
                            <input type="checkbox" name="include_php" value="1" checked>
                            <?php _e('Include PHP files (recommended)', 'cgt-translate'); ?>
                        </label>
                        <label>
                            <input type="checkbox" name="include_js" value="1" checked>
                            <?php _e('Include JavaScript files', 'cgt-translate'); ?>
                        </label>
                        <label>
                            <input type="checkbox" name="include_vue" value="1">
                            <?php _e('Include Vue.js components', 'cgt-translate'); ?>
                        </label>
                        <label>
                            <input type="checkbox" name="update_existing" value="1">
                            <?php _e('Update existing strings (refresh last seen dates)', 'cgt-translate'); ?>
                        </label>
                    </div>
                    
                    <div class="cgt-scan-actions">
                        <button type="submit" class="button button-primary" id="cgt-start-scan">
                            <?php _e('Start Scan', 'cgt-translate'); ?>
                        </button>
                    </div>
                </form>
                
                <div id="cgt-scan-progress" class="cgt-progress-container" style="display: none;">
                    <div class="cgt-progress-bar">
                        <div class="cgt-progress-fill"></div>
                    </div>
                    <div class="cgt-progress-text"><?php _e('Scanning...', 'cgt-translate'); ?></div>
                </div>
                
                <div id="cgt-scan-results" class="cgt-results-container" style="display: none;">
                    <h3><?php _e('Scan Results', 'cgt-translate'); ?></h3>
                    <div id="cgt-scan-results-content"></div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render manage strings tab
     */
    private function render_manage_tab() {
        // Get filter parameters
        $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
        $text_domain = isset($_GET['text_domain']) ? sanitize_text_field($_GET['text_domain']) : '';
        $source_type = isset($_GET['source_type']) ? sanitize_text_field($_GET['source_type']) : '';
        $has_translation = isset($_GET['has_translation']) ? sanitize_text_field($_GET['has_translation']) : '';
        $page = isset($_GET['paged']) ? absint($_GET['paged']) : 1;
        
        // Get strings with filters
        $args = [
            'page' => $page,
            'per_page' => 20,
            'search' => $search,
            'text_domain' => $text_domain,
            'source_type' => $source_type,
            'has_translation' => $has_translation
        ];
        
        $result = $this->string_manager->get_strings($args);
        $text_domains = $this->string_manager->get_text_domains();
        
        ?>
        <div class="cgt-string-manage-container">
            <h2><?php _e('Manage Translatable Strings', 'cgt-translate'); ?></h2>
            
            <!-- Filters -->
            <div class="cgt-filters">
                <form method="get" action="">
                    <input type="hidden" name="page" value="cgt-string-translate">
                    <input type="hidden" name="tab" value="manage">
                    
                    <div class="cgt-filter-row">
                        <input type="text" name="search" value="<?php echo esc_attr($search); ?>" 
                               placeholder="<?php _e('Search strings...', 'cgt-translate'); ?>">
                        
                        <select name="text_domain">
                            <option value=""><?php _e('All Text Domains', 'cgt-translate'); ?></option>
                            <?php foreach ($text_domains as $domain): ?>
                                <option value="<?php echo esc_attr($domain); ?>" <?php selected($text_domain, $domain); ?>>
                                    <?php echo esc_html($domain); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        
                        <select name="source_type">
                            <option value=""><?php _e('All Sources', 'cgt-translate'); ?></option>
                            <option value="plugin" <?php selected($source_type, 'plugin'); ?>><?php _e('Plugins', 'cgt-translate'); ?></option>
                            <option value="theme" <?php selected($source_type, 'theme'); ?>><?php _e('Theme', 'cgt-translate'); ?></option>
                        </select>
                        
                        <select name="has_translation">
                            <option value=""><?php _e('All Strings', 'cgt-translate'); ?></option>
                            <option value="yes" <?php selected($has_translation, 'yes'); ?>><?php _e('Translated', 'cgt-translate'); ?></option>
                            <option value="no" <?php selected($has_translation, 'no'); ?>><?php _e('Untranslated', 'cgt-translate'); ?></option>
                        </select>
                        
                        <button type="submit" class="button"><?php _e('Filter', 'cgt-translate'); ?></button>
                        <a href="?page=cgt-string-translate&tab=manage" class="button"><?php _e('Clear', 'cgt-translate'); ?></a>
                    </div>
                </form>
                
                <!-- Sync to Theme Files Button -->
                <div class="cgt-sync-section" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
                    <button type="button" id="cgt-sync-to-theme-files" class="button button-primary" style="margin-right: 10px;">
                        <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                        <?php _e('Sync to Theme Files', 'cgt-translate'); ?>
                    </button>
                    
                    <select id="cgt-sync-text-domain" style="margin-right: 10px;">
                        <option value=""><?php _e('Select Text Domain...', 'cgt-translate'); ?></option>
                        <?php foreach ($text_domains as $domain): ?>
                            <option value="<?php echo esc_attr($domain); ?>"><?php echo esc_html($domain); ?></option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select id="cgt-sync-language" style="margin-right: 10px;">
                        <option value="es"><?php _e('Spanish (es)', 'cgt-translate'); ?></option>
                    </select>
                    
                    <div id="cgt-sync-progress" style="display: none; margin-left: 10px;">
                        <span class="spinner is-active" style="float: none; margin: 0;"></span>
                        <span class="sync-message"><?php _e('Syncing translations...', 'cgt-translate'); ?></span>
                    </div>
                    
                    <div id="cgt-sync-result" style="margin-top: 10px;"></div>
                    
                    <p class="description" style="margin-top: 10px;">
                        <?php _e('Export database translations directly to your active theme\'s language files. This will update the .po and .mo files so WordPress can display the translated text.', 'cgt-translate'); ?>
                    </p>
                </div>
            </div>
            
            <!-- Results info -->
            <div class="cgt-results-info">
                <p><?php printf(__('Showing %d of %d strings', 'cgt-translate'), count($result['strings']), $result['total_items']); ?></p>
            </div>
            
            <!-- Strings table -->
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 40%;"><?php _e('Original String', 'cgt-translate'); ?></th>
                        <th style="width: 15%;"><?php _e('Source', 'cgt-translate'); ?></th>
                        <th style="width: 15%;"><?php _e('Text Domain', 'cgt-translate'); ?></th>
                        <th style="width: 10%;"><?php _e('Context', 'cgt-translate'); ?></th>
                        <th style="width: 10%;"><?php _e('Translations', 'cgt-translate'); ?></th>
                        <th style="width: 10%;"><?php _e('Actions', 'cgt-translate'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($result['strings'])): ?>
                        <tr>
                            <td colspan="6" class="no-items">
                                <?php _e('No strings found. Try scanning for strings first.', 'cgt-translate'); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($result['strings'] as $string): ?>
                            <tr data-string-id="<?php echo esc_attr($string->string_id); ?>">
                                <td>
                                    <strong><?php echo esc_html(wp_trim_words($string->original_string, 10)); ?></strong>
                                    <div class="row-actions">
                                        <span class="source-info">
                                            <?php printf(__('File: %s:%d', 'cgt-translate'), 
                                                esc_html($string->source_file), 
                                                esc_html($string->line_number)
                                            ); ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <span class="source-type <?php echo esc_attr($string->source_type); ?>">
                                        <?php echo esc_html(ucfirst($string->source_type)); ?>
                                    </span>
                                    <div class="source-name"><?php echo esc_html($string->source_name); ?></div>
                                </td>
                                <td><?php echo esc_html($string->text_domain); ?></td>
                                <td><?php echo esc_html($string->context); ?></td>
                                <td>
                                    <?php if (!empty($string->translations)): ?>
                                        <div class="translations-inline">
                                            <?php foreach ($string->translations as $translation): ?>
                                                <div class="translation-item-inline" data-translation-id="<?php echo esc_attr($translation->id); ?>">
                                                    <span class="language-code"><?php echo esc_html($translation->language_code); ?>:</span>
                                                    <span class="translation-text cgt-editable-translation"><?php echo esc_html($translation->translated_string); ?></span>
                                                    <input type="text" class="translation-edit-input" style="display:none;" value="<?php echo esc_attr($translation->translated_string); ?>" />
                                                    <span class="translation-actions" style="display:none;">
                                                        <button class="save-translation cgt-save-inline">Save</button>
                                                        <button class="cancel-edit cgt-cancel-inline">Cancel</button>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="no-translations">No translations</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="button button-small cgt-translate-string" 
                                            data-string-id="<?php echo esc_attr($string->string_id); ?>"
                                            style="margin-right: 5px;">
                                        <?php _e('Translate', 'cgt-translate'); ?>
                                    </button>
                                    <button class="button button-small cgt-delete-string" 
                                            data-string-id="<?php echo esc_attr($string->string_id); ?>"
                                            data-string-text="<?php echo esc_attr(wp_trim_words($string->original_string, 5)); ?>"
                                            style="color: #dc3232;">
                                        <?php _e('Delete', 'cgt-translate'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <!-- Pagination -->
            <?php if ($result['total_pages'] > 1): ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        $base_url = add_query_arg([
                            'page' => 'cgt-string-translate',
                            'tab' => 'manage',
                            'search' => $search,
                            'text_domain' => $text_domain,
                            'source_type' => $source_type,
                            'has_translation' => $has_translation
                        ], admin_url('admin.php'));
                        
                        echo paginate_links([
                            'base' => add_query_arg('paged', '%#%', $base_url),
                            'format' => '',
                            'current' => $result['current_page'],
                            'total' => $result['total_pages'],
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;'
                        ]);
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Render translate tab
     */
    private function render_translate_tab() {
        // Get available languages from main settings
        $cgt_settings = CGT_Settings::get_instance();
        $all_languages = $cgt_settings->get_available_languages();
        
        // Remove English as it's the source language
        unset($all_languages['en']);
        $available_languages = $all_languages;
        
        // Auto-select if only one language available
        $auto_selected_language = '';
        if (count($available_languages) === 1) {
            $auto_selected_language = array_keys($available_languages)[0];
        }
        
        ?>
        <div class="cgt-string-translate-container">
            <h2><?php _e('Translate Strings', 'cgt-translate'); ?></h2>
            
            <div class="cgt-translate-options">
                <div class="cgt-option-group">
                    <label for="cgt-target-language"><?php _e('Target Language:', 'cgt-translate'); ?></label>
                    <select id="cgt-target-language" name="target_language">
                        <?php if (empty($auto_selected_language)): ?>
                            <option value=""><?php _e('Select Language...', 'cgt-translate'); ?></option>
                        <?php endif; ?>
                        <?php foreach ($available_languages as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>" 
                                    <?php selected($code, $auto_selected_language); ?>>
                                <?php echo esc_html($name . ' (' . $code . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="cgt-option-group">
                    <label for="cgt-translation-method"><?php _e('Translation Method:', 'cgt-translate'); ?></label>
                    <select id="cgt-translation-method" name="translation_method">
                        <option value="manual"><?php _e('Manual Translation', 'cgt-translate'); ?></option>
                        <option value="gpt" selected><?php _e('GPT Translation', 'cgt-translate'); ?></option>
                    </select>
                </div>
            </div>
            
            <div class="cgt-bulk-translate-section">
                <h3><?php _e('Bulk Translation', 'cgt-translate'); ?></h3>
                <p><?php _e('Select strings to translate in bulk using GPT.', 'cgt-translate'); ?></p>
                
                <div class="cgt-bulk-filters">
                    <select id="cgt-bulk-text-domain">
                        <option value=""><?php _e('All Text Domains', 'cgt-translate'); ?></option>
                        <?php foreach ($this->string_manager->get_text_domains() as $domain): ?>
                            <option value="<?php echo esc_attr($domain); ?>"><?php echo esc_html($domain); ?></option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select id="cgt-bulk-source-type">
                        <option value=""><?php _e('All Sources', 'cgt-translate'); ?></option>
                        <option value="plugin"><?php _e('Plugins Only', 'cgt-translate'); ?></option>
                        <option value="theme"><?php _e('Theme Only', 'cgt-translate'); ?></option>
                    </select>
                    
                    <button type="button" id="cgt-load-strings" class="button">
                        <?php _e('Load Strings', 'cgt-translate'); ?>
                    </button>
                </div>
                
                <div id="cgt-strings-for-translation" class="cgt-strings-list" style="display: none;">
                    <div class="cgt-strings-header">
                        <label>
                            <input type="checkbox" id="cgt-select-all-strings">
                            <?php _e('Select All', 'cgt-translate'); ?>
                        </label>
                        <button type="button" id="cgt-bulk-translate-selected" class="button button-primary">
                            <?php _e('Translate Selected', 'cgt-translate'); ?>
                        </button>
                    </div>
                    
                    <div id="cgt-strings-content"></div>
                </div>
                
                <div id="cgt-translation-progress" class="cgt-progress-container" style="display: none;">
                    <div class="cgt-progress-bar">
                        <div class="cgt-progress-fill"></div>
                    </div>
                    <div class="cgt-progress-text"><?php _e('Translating strings...', 'cgt-translate'); ?></div>
                </div>
            </div>
            
            <div class="cgt-individual-translate-section">
                <h3><?php _e('Individual Translation', 'cgt-translate'); ?></h3>
                <div id="cgt-individual-translate-form" style="display: none;">
                    <div class="cgt-translate-item">
                        <div class="cgt-original-string">
                            <label><?php _e('Original String:', 'cgt-translate'); ?></label>
                            <div id="cgt-original-text"></div>
                        </div>
                        
                        <div class="cgt-translation-input">
                            <label for="cgt-translation-text"><?php _e('Translation:', 'cgt-translate'); ?></label>
                            <textarea id="cgt-translation-text" rows="3" cols="50"></textarea>
                        </div>
                        
                        <div class="cgt-translate-actions">
                            <button type="button" id="cgt-gpt-translate-single" class="button">
                                <?php _e('Translate with GPT', 'cgt-translate'); ?>
                            </button>
                            <button type="button" id="cgt-save-translation" class="button button-primary">
                                <?php _e('Save Translation', 'cgt-translate'); ?>
                            </button>
                            <button type="button" id="cgt-cancel-translation" class="button">
                                <?php _e('Cancel', 'cgt-translate'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render export/import tab
     */
    private function render_export_tab() {
        // Get available languages from main settings
        $cgt_settings = CGT_Settings::get_instance();
        $all_languages = $cgt_settings->get_available_languages();
        unset($all_languages['en']); // Remove English as it's the source language
        $available_languages = $all_languages;
        ?>
        <div class="cgt-string-export-container">
            <h2><?php _e('Export & Import Translations', 'cgt-translate'); ?></h2>
            
            <div class="cgt-export-section">
                <h3><?php _e('Export Translations', 'cgt-translate'); ?></h3>
                <p><?php _e('Export translations to PO/POT files for use with other translation tools.', 'cgt-translate'); ?></p>
                
                <form id="cgt-export-form">
                    <div class="cgt-export-options">
                        <div class="cgt-option-group">
                            <label for="cgt-export-language"><?php _e('Language:', 'cgt-translate'); ?></label>
                            <select id="cgt-export-language" name="export_language" required>
                                <option value=""><?php _e('Select Language...', 'cgt-translate'); ?></option>
                                <?php foreach ($available_languages as $code => $name): ?>
                                    <option value="<?php echo esc_attr($code); ?>"><?php echo esc_html($name . ' (' . $code . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="cgt-option-group">
                            <label for="cgt-export-text-domain"><?php _e('Text Domain:', 'cgt-translate'); ?></label>
                            <select id="cgt-export-text-domain" name="export_text_domain">
                                <option value=""><?php _e('All Text Domains', 'cgt-translate'); ?></option>
                                <?php foreach ($this->string_manager->get_text_domains() as $domain): ?>
                                    <option value="<?php echo esc_attr($domain); ?>"><?php echo esc_html($domain); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="cgt-option-group">
                            <label for="cgt-export-format"><?php _e('Format:', 'cgt-translate'); ?></label>
                            <select id="cgt-export-format" name="export_format">
                                <option value="po"><?php _e('PO File (.po)', 'cgt-translate'); ?></option>
                                <option value="pot"><?php _e('POT Template (.pot)', 'cgt-translate'); ?></option>
                                <option value="json"><?php _e('JSON (.json)', 'cgt-translate'); ?></option>
                            </select>
                        </div>
                    </div>
                    
                    <button type="submit" class="button button-primary">
                        <?php _e('Export Translations', 'cgt-translate'); ?>
                    </button>
                </form>
            </div>
            
            <div class="cgt-import-section">
                <h3><?php _e('Import Translations', 'cgt-translate'); ?></h3>
                <p><?php _e('Import translations from PO files.', 'cgt-translate'); ?></p>
                
                <form id="cgt-import-form" enctype="multipart/form-data">
                    <?php wp_nonce_field('cgt_import_translations', 'cgt_import_nonce'); ?>
                    
                    <div class="cgt-import-options">
                        <div class="cgt-option-group">
                            <label for="cgt-import-file"><?php _e('Select PO File:', 'cgt-translate'); ?></label>
                            <input type="file" id="cgt-import-file" name="import_file" accept=".po,.pot" required>
                        </div>
                        
                        <div class="cgt-option-group">
                            <label for="cgt-import-language"><?php _e('Target Language:', 'cgt-translate'); ?></label>
                            <input type="text" id="cgt-import-language" name="import_language" 
                                   placeholder="<?php _e('e.g., es, fr, de', 'cgt-translate'); ?>" required>
                        </div>
                        
                        <div class="cgt-option-group">
                            <label>
                                <input type="checkbox" name="overwrite_existing" value="1">
                                <?php _e('Overwrite existing translations', 'cgt-translate'); ?>
                            </label>
                        </div>
                    </div>
                    
                    <button type="submit" class="button button-primary">
                        <?php _e('Import Translations', 'cgt-translate'); ?>
                    </button>
                </form>
                
                <div id="cgt-import-results" style="display: none;"></div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render statistics tab
     */
    private function render_stats_tab() {
        $overall_stats = $this->string_manager->get_translation_stats();
        $language_stats = [];
        
        // Get stats for common languages
        $common_languages = ['es', 'fr', 'de', 'it', 'pt', 'ru'];
        foreach ($common_languages as $lang) {
            $language_stats[$lang] = $this->string_manager->get_translation_stats($lang);
        }
        
        ?>
        <div class="cgt-string-stats-container">
            <h2><?php _e('Translation Statistics', 'cgt-translate'); ?></h2>
            
            <div class="cgt-stats-overview">
                <div class="cgt-stat-box">
                    <h3><?php _e('Total Strings', 'cgt-translate'); ?></h3>
                    <div class="cgt-stat-number"><?php echo number_format($overall_stats['total_strings']); ?></div>
                </div>
                
                <div class="cgt-stat-box">
                    <h3><?php _e('Translated Strings', 'cgt-translate'); ?></h3>
                    <div class="cgt-stat-number"><?php echo number_format($overall_stats['translated_strings']); ?></div>
                    <div class="cgt-stat-percentage">
                        <?php 
                        $percentage = $overall_stats['total_strings'] > 0 
                            ? round(($overall_stats['translated_strings'] / $overall_stats['total_strings']) * 100, 1)
                            : 0;
                        echo $percentage . '%';
                        ?>
                    </div>
                </div>
                
                <div class="cgt-stat-box">
                    <h3><?php _e('Untranslated Strings', 'cgt-translate'); ?></h3>
                    <div class="cgt-stat-number"><?php echo number_format($overall_stats['untranslated_strings']); ?></div>
                </div>
            </div>
            
            <div class="cgt-stats-by-language">
                <h3><?php _e('Translation Progress by Language', 'cgt-translate'); ?></h3>
                <table class="wp-list-table widefat">
                    <thead>
                        <tr>
                            <th><?php _e('Language', 'cgt-translate'); ?></th>
                            <th><?php _e('Translated', 'cgt-translate'); ?></th>
                            <th><?php _e('Progress', 'cgt-translate'); ?></th>
                            <th><?php _e('Methods Used', 'cgt-translate'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($language_stats as $lang_code => $stats): ?>
                            <tr>
                                <td><strong><?php echo strtoupper($lang_code); ?></strong></td>
                                <td><?php echo number_format($stats['translated_strings']); ?> / <?php echo number_format($stats['total_strings']); ?></td>
                                <td>
                                    <?php 
                                    $progress = $stats['total_strings'] > 0 
                                        ? round(($stats['translated_strings'] / $stats['total_strings']) * 100, 1)
                                        : 0;
                                    ?>
                                    <div class="cgt-progress-bar">
                                        <div class="cgt-progress-fill" style="width: <?php echo $progress; ?>%;"></div>
                                    </div>
                                    <span><?php echo $progress; ?>%</span>
                                </td>
                                <td>
                                    <?php if (!empty($stats['by_method'])): ?>
                                        <?php foreach ($stats['by_method'] as $method => $count): ?>
                                            <span class="cgt-method-tag"><?php echo esc_html(ucfirst($method)); ?>: <?php echo $count; ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="description"><?php _e('No translations', 'cgt-translate'); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="cgt-stats-by-source">
                <div class="cgt-stat-section">
                    <h3><?php _e('Strings by Source Type', 'cgt-translate'); ?></h3>
                    <ul class="cgt-stat-list">
                        <?php foreach ($overall_stats['by_source_type'] as $type => $count): ?>
                            <li>
                                <strong><?php echo esc_html(ucfirst($type)); ?>:</strong> 
                                <?php echo number_format($count); ?> strings
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <div class="cgt-stat-section">
                    <h3><?php _e('Top Text Domains', 'cgt-translate'); ?></h3>
                    <ul class="cgt-stat-list">
                        <?php foreach ($overall_stats['by_text_domain'] as $domain => $count): ?>
                            <li>
                                <strong><?php echo esc_html($domain); ?>:</strong> 
                                <?php echo number_format($count); ?> strings
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            
            <div class="cgt-stats-actions">
                <button type="button" class="button" onclick="location.reload();">
                    <?php _e('Refresh Statistics', 'cgt-translate'); ?>
                </button>
                <button type="button" id="cgt-cleanup-deprecated" class="button">
                    <?php _e('Cleanup Deprecated Strings', 'cgt-translate'); ?>
                </button>
            </div>
        </div>
        <?php
    }
}