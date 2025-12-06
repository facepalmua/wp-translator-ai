<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Settings {
    private static $instance = null;

    private function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function add_settings_page() {
        add_menu_page(
            __('Clixsy AI Settings', 'cgt-translate'),
            __('ChatGPT Translate', 'cgt-translate'),
            'manage_options',
            'cgt-translate-settings',
            array($this, 'render_settings_page'),
            'dashicons-translation',
            81
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Bulk Translate', 'cgt-translate'),
            __('Bulk Translate', 'cgt-translate'),
            'edit_posts',
            'cgt-bulk-translate',
            array($this, 'render_bulk_translate_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Translation Logs', 'cgt-translate'),
            __('Translation Logs', 'cgt-translate'),
            'manage_options',
            'cgt-translation-logs',
            array($this, 'render_logs_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('String Translation', 'cgt-translate'),
            __('String Translation', 'cgt-translate'),
            'manage_options',
            'cgt-string-translate',
            array($this, 'render_string_translation_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Internal Links', 'cgt-translate'),
            __('Internal Links', 'cgt-translate'),
            'edit_posts',
            'cgt-internal-links',
            array($this, 'render_internal_links_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Menu Translations', 'cgt-translate'),
            __('Menu Translations', 'cgt-translate'),
            'edit_theme_options',
            'cgt-menu-translations',
            array($this, 'render_menu_translations_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Fix Permalinks', 'cgt-translate'),
            __('Fix Permalinks', 'cgt-translate'),
            'manage_options',
            'cgt-fix-permalinks',
            array($this, 'render_fix_permalinks_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Shortcodes', 'cgt-translate'),
            __('Shortcodes', 'cgt-translate'),
            'manage_options',
            'cgt-shortcodes',
            array($this, 'render_shortcodes_page')
        );

        add_submenu_page(
            'cgt-translate-settings',
            __('Test Translation', 'cgt-translate'),
            __('Test Translation', 'cgt-translate'),
            'manage_options',
            'cgt-test-translation',
            array(CGT_Test_Translation::get_instance(), 'render_test_translation_page')
        );
    }

    public function register_settings() {
        register_setting(
            'cgt_translate_settings_group',
            'cgt_openai_api_key',
            array(
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_custom_languages',
            array(
                'sanitize_callback' => array($this, 'sanitize_custom_languages'),
                'default'           => '',
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_force_parallel_processing',
            array(
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => false,
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_translation_query_template',
            array(
                'sanitize_callback' => 'wp_kses_post',
                'default'           => $this->get_default_query_template(),
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_api_temperature',
            array(
                'sanitize_callback' => array($this, 'sanitize_temperature'),
                'default'           => 0.2,
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_api_model',
            array(
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'gpt-4o-mini',
            )
        );

        register_setting(
            'cgt_translate_settings_group',
            'cgt_default_page_template',
            array(
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            )
        );

        add_settings_section(
            'cgt_translate_settings_section',
            __('API Settings', 'cgt-translate'),
            array($this, 'settings_section_callback'),
            'cgt-translate-settings'
        );

        add_settings_field(
            'cgt_openai_api_key',
            __('OpenAI API Key', 'cgt-translate'),
            array($this, 'api_key_field_callback'),
            'cgt-translate-settings',
            'cgt_translate_settings_section'
        );

        add_settings_section(
            'cgt_languages_settings_section',
            __('Language Settings', 'cgt-translate'),
            array($this, 'languages_section_callback'),
            'cgt-translate-settings'
        );

        add_settings_field(
            'cgt_custom_languages',
            __('Custom Languages', 'cgt-translate'),
            array($this, 'custom_languages_field_callback'),
            'cgt-translate-settings',
            'cgt_languages_settings_section'
        );

        add_settings_section(
            'cgt_performance_settings_section',
            __('Performance Settings', 'cgt-translate'),
            array($this, 'performance_section_callback'),
            'cgt-translate-settings'
        );

        add_settings_field(
            'cgt_force_parallel_processing',
            __('Force Parallel Processing', 'cgt-translate'),
            array($this, 'force_parallel_field_callback'),
            'cgt-translate-settings',
            'cgt_performance_settings_section'
        );

        add_settings_section(
            'cgt_chatgpt_settings_section',
            __('ChatGPT Configuration', 'cgt-translate'),
            array($this, 'chatgpt_section_callback'),
            'cgt-translate-settings'
        );

        add_settings_field(
            'cgt_api_model',
            __('API Model', 'cgt-translate'),
            array($this, 'api_model_field_callback'),
            'cgt-translate-settings',
            'cgt_chatgpt_settings_section'
        );

        add_settings_field(
            'cgt_api_temperature',
            __('Temperature', 'cgt-translate'),
            array($this, 'api_temperature_field_callback'),
            'cgt-translate-settings',
            'cgt_chatgpt_settings_section'
        );

        add_settings_field(
            'cgt_translation_query_template',
            __('Translation Query Template', 'cgt-translate'),
            array($this, 'query_template_field_callback'),
            'cgt-translate-settings',
            'cgt_chatgpt_settings_section'
        );

        add_settings_field(
            'cgt_default_page_template',
            __('Default Page Template for Duplicated Pages', 'cgt-translate'),
            array($this, 'page_template_field_callback'),
            'cgt-translate-settings',
            'cgt_chatgpt_settings_section'
        );
    }

    public function settings_section_callback() {
        echo '<p>' . esc_html__('Enter your OpenAI API key to enable translations.', 'cgt-translate') . '</p>';
    }

    public function api_key_field_callback() {
        $api_key = get_option('cgt_openai_api_key', '');
        echo '<input type="text" id="cgt_openai_api_key" name="cgt_openai_api_key" value="' . esc_attr($api_key) . '" size="50" />';
    }

    public function languages_section_callback() {
        echo '<p>' . esc_html__('Configure custom languages when Polylang is not available. Leave empty to use default languages.', 'cgt-translate') . '</p>';
    }

    public function custom_languages_field_callback() {
        $custom_languages = get_option('cgt_custom_languages', array());
        
        // Convert old format to new format if needed
        if (is_string($custom_languages)) {
            $custom_languages = $this->convert_old_language_format($custom_languages);
            update_option('cgt_custom_languages', $custom_languages);
        }
        
        if (empty($custom_languages)) {
            $custom_languages = array();
        }
        
        $available_languages = $this->get_all_languages_with_variants();
        ?>
        <div id="cgt-custom-languages-repeater">
            <div id="cgt-languages-container">
                <?php 
                if (!empty($custom_languages)) {
                    foreach ($custom_languages as $index => $language) {
                        $this->render_language_row($index, $language, $available_languages);
                    }
                }
                ?>
            </div>
            
            <button type="button" class="button button-secondary" id="add-language-row">
                <?php esc_html_e('Add Language', 'cgt-translate'); ?>
            </button>
            
            <p class="description">
                <?php esc_html_e('Select languages and their regional variants. This will be used when Polylang is not available.', 'cgt-translate'); ?>
            </p>
        </div>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            var languageIndex = <?php echo count($custom_languages); ?>;
            var availableLanguages = <?php echo json_encode($available_languages); ?>;
            
            $('#add-language-row').on('click', function() {
                var newRow = createLanguageRow(languageIndex, '', '', availableLanguages);
                $('#cgt-languages-container').append(newRow);
                languageIndex++;
            });
            
            $(document).on('click', '.remove-language-row', function() {
                $(this).closest('.language-row').fadeOut(300, function() {
                    $(this).remove();
                    reindexLanguageRows();
                });
            });
            
            $(document).on('change', '.language-select', function() {
                var selectedValue = $(this).val();
                var row = $(this).closest('.language-row');
                var variantSelect = row.find('.variant-select');
                var currentVariant = variantSelect.val();
                
                updateVariantOptions(variantSelect, selectedValue, availableLanguages, currentVariant);
                updateSelectedLanguageDisplay(row, selectedValue);
            });
            
            $(document).on('change', '.variant-select', function() {
                var row = $(this).closest('.language-row');
                var selectedVariant = $(this).val();
                var selectedLanguage = row.find('.language-select').val();
                updateSelectedLanguageDisplay(row, selectedLanguage, selectedVariant);
            });
            
            function createLanguageRow(index, selectedLanguage, selectedVariant, availableLanguages) {
                var row = $('<div class="cgt-language-row language-row">');
                
                // Language selection column
                var languageCol = $('<div class="language-col">');
                languageCol.append('<label class="language-label"><?php esc_html_e("Base Language", "cgt-translate"); ?></label>');
                
                var languageSelect = $('<select class="language-select" name="cgt_custom_languages[' + index + '][language]">');
                languageSelect.append('<option value=""><?php esc_html_e("Select Language", "cgt-translate"); ?></option>');
                
                var groupedLanguages = {};
                for (var code in availableLanguages) {
                    var lang = availableLanguages[code];
                    var baseCode = code.split('-')[0];
                    if (!groupedLanguages[baseCode]) {
                        groupedLanguages[baseCode] = [];
                    }
                    groupedLanguages[baseCode].push({code: code, name: lang.name});
                }
                
                for (var baseCode in groupedLanguages) {
                    var group = $('<optgroup label="' + baseCode.toUpperCase() + ' Languages">');
                    groupedLanguages[baseCode].forEach(function(lang) {
                        var option = $('<option value="' + lang.code + '">' + lang.name + '</option>');
                        if (lang.code === selectedLanguage) {
                            option.attr('selected', 'selected');
                        }
                        group.append(option);
                    });
                    languageSelect.append(group);
                }
                
                languageCol.append(languageSelect);
                
                // Variant selection column
                var variantCol = $('<div class="variant-col">');
                variantCol.append('<label class="variant-label"><?php esc_html_e("Regional Variant", "cgt-translate"); ?></label>');
                
                var variantSelect = $('<select class="variant-select" name="cgt_custom_languages[' + index + '][variant]">');
                variantSelect.append('<option value=""><?php esc_html_e("Use base language", "cgt-translate"); ?></option>');
                
                variantCol.append(variantSelect);
                
                // Selected language display
                var displayCol = $('<div class="display-col">');
                displayCol.append('<label class="display-label"><?php esc_html_e("Selected", "cgt-translate"); ?></label>');
                var displayDiv = $('<div class="selected-language-display">');
                displayDiv.html('<em><?php esc_html_e("No language selected", "cgt-translate"); ?></em>');
                displayCol.append(displayDiv);
                
                // Actions column
                var actionsCol = $('<div class="actions-col">');
                var removeButton = $('<button type="button" class="button remove-language-row">' +
                    '<span class="dashicons dashicons-trash"></span> <?php esc_html_e("Remove", "cgt-translate"); ?></button>');
                actionsCol.append(removeButton);
                
                row.append(languageCol);
                row.append(variantCol);
                row.append(displayCol);
                row.append(actionsCol);
                
                if (selectedLanguage) {
                    updateVariantOptions(variantSelect, selectedLanguage, availableLanguages, selectedVariant);
                    updateSelectedLanguageDisplay(row, selectedLanguage, selectedVariant);
                }
                
                return row;
            }
            
            function updateVariantOptions(variantSelect, selectedLanguage, availableLanguages, currentVariant) {
                variantSelect.empty();
                variantSelect.append('<option value=""><?php esc_html_e("Use base language", "cgt-translate"); ?></option>');
                
                if (selectedLanguage && availableLanguages[selectedLanguage] && availableLanguages[selectedLanguage].variants) {
                    availableLanguages[selectedLanguage].variants.forEach(function(variant) {
                        var option = $('<option value="' + variant.code + '">' + variant.name + '</option>');
                        if (variant.code === currentVariant) {
                            option.attr('selected', 'selected');
                        }
                        variantSelect.append(option);
                    });
                }
            }
            
            function updateSelectedLanguageDisplay(row, selectedLanguage, selectedVariant) {
                var displayDiv = row.find('.selected-language-display');
                
                if (!selectedLanguage) {
                    displayDiv.html('<em><?php esc_html_e("No language selected", "cgt-translate"); ?></em>');
                    return;
                }
                
                var languageName = availableLanguages[selectedLanguage] ? availableLanguages[selectedLanguage].name : selectedLanguage;
                var finalCode = selectedLanguage;
                var finalName = languageName;
                
                if (selectedVariant && availableLanguages[selectedLanguage] && availableLanguages[selectedLanguage].variants) {
                    availableLanguages[selectedLanguage].variants.forEach(function(variant) {
                        if (variant.code === selectedVariant) {
                            finalCode = variant.code;
                            finalName = variant.name;
                        }
                    });
                }
                
                displayDiv.html('<strong>' + finalName + '</strong><br><code>' + finalCode + '</code>');
            }
            
            function reindexLanguageRows() {
                $('#cgt-languages-container .language-row').each(function(index) {
                    $(this).find('select').each(function() {
                        var name = $(this).attr('name');
                        if (name) {
                            var newName = name.replace(/\[\d+\]/, '[' + index + ']');
                            $(this).attr('name', newName);
                        }
                    });
                });
            }
        });
        </script>
        
        <style>
        #cgt-custom-languages-repeater {
            max-width: 100%;
        }
        
        .cgt-language-row {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr auto;
            gap: 15px;
            margin-bottom: 15px;
            padding: 20px;
            border: 1px solid #c3c4c7;
            border-radius: 6px;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .cgt-language-row:hover {
            border-color: #0073aa;
            box-shadow: 0 2px 6px rgba(0, 115, 170, 0.1);
        }
        
        .language-col, .variant-col, .display-col, .actions-col {
            display: flex;
            flex-direction: column;
        }
        
        .language-label, .variant-label, .display-label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #1d2327;
            font-size: 13px;
        }
        
        .language-select, .variant-select {
            width: 100%;
            min-height: 36px;
            padding: 6px 8px;
            border: 1px solid #8c8f94;
            border-radius: 4px;
            font-size: 14px;
            background-color: #fff;
        }
        
        .language-select:focus, .variant-select:focus {
            border-color: #0073aa;
            box-shadow: 0 0 0 1px #0073aa;
            outline: none;
        }
        
        .selected-language-display {
            padding: 8px 12px;
            background: #f6f7f7;
            border: 1px solid #dcdcde;
            border-radius: 4px;
            min-height: 36px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            font-size: 13px;
            line-height: 1.4;
        }
        
        .selected-language-display strong {
            color: #1d2327;
            margin-bottom: 2px;
        }
        
        .selected-language-display code {
            background: #2271b1;
            color: #fff;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-family: Consolas, Monaco, monospace;
            align-self: flex-start;
        }
        
        .actions-col {
            justify-content: flex-end;
            align-items: flex-end;
        }
        
        .remove-language-row {
            background: #dc3232;
            color: #fff;
            border: none;
            padding: 8px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background-color 0.2s ease;
        }
        
        .remove-language-row:hover {
            background: #c32d2d;
        }
        
        .remove-language-row .dashicons {
            font-size: 16px;
            width: 16px;
            height: 16px;
        }
        
        #add-language-row {
            background: #0073aa;
            color: #fff;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            margin-top: 10px;
            transition: background-color 0.2s ease;
        }
        
        #add-language-row:hover {
            background: #005a87;
        }
        
        #add-language-row:before {
            content: '\f132';
            font-family: dashicons;
            margin-right: 5px;
        }
        
        @media (max-width: 1200px) {
            .cgt-language-row {
                grid-template-columns: 1fr 1fr;
                grid-template-rows: auto auto;
            }
            
            .display-col {
                grid-column: 1 / -1;
            }
            
            .actions-col {
                grid-column: 2;
                grid-row: 1;
                justify-content: flex-start;
                align-items: flex-start;
            }
        }
        
        @media (max-width: 768px) {
            .cgt-language-row {
                grid-template-columns: 1fr;
                grid-template-rows: auto;
            }
            
            .actions-col {
                grid-column: 1;
                grid-row: auto;
                justify-content: center;
                align-items: center;
                margin-top: 10px;
            }
        }
        </style>
        <?php
    }

    public function performance_section_callback() {
        echo '<p>' . esc_html__('Configure performance and processing options for translations.', 'cgt-translate') . '</p>';
    }

    public function force_parallel_field_callback() {
        $force_parallel = get_option('cgt_force_parallel_processing', false);
        $checked = $force_parallel ? 'checked="checked"' : '';
        ?>
        <input type="checkbox" id="cgt_force_parallel_processing" name="cgt_force_parallel_processing" value="1" <?php echo $checked; ?> />
        <label for="cgt_force_parallel_processing">
            <?php esc_html_e('Force parallel processing for all block translations (faster but more resource intensive)', 'cgt-translate'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('Enable this to use parallel processing even for small numbers of blocks. This can speed up translations significantly but may consume more server resources. Normally parallel processing is only used for 30+ blocks.', 'cgt-translate'); ?>
        </p>
        <?php
    }

    public function chatgpt_section_callback() {
        echo '<p>' . esc_html__('Configure ChatGPT model settings and customize translation queries to improve translation quality.', 'cgt-translate') . '</p>';
    }

    public function api_model_field_callback() {
        $model = get_option('cgt_api_model', 'gpt-5-mini');
        $models = array(
            // Frontier Models (Latest GPT-5 Series)
            'gpt-5' => 'GPT-5 (Best for coding and agentic tasks across domains)',
            'gpt-5-mini' => 'GPT-5 Mini (Recommended - Faster, cost-efficient version of GPT-5)',
            'gpt-5-nano' => 'GPT-5 Nano (Fastest, most cost-efficient version of GPT-5)',
            'gpt-5-pro' => 'GPT-5 Pro (Smarter and more precise responses)',
            'gpt-4.1' => 'GPT-4.1 (Smartest non-reasoning model)',
            
            // Legacy Models
            'gpt-4o' => 'GPT-4o (Legacy - Higher Quality, More Expensive)',
            'gpt-4o-mini' => 'GPT-4o Mini (Legacy - Fast & Cost-effective)',
            'gpt-4-turbo' => 'GPT-4 Turbo (Legacy)',
            'gpt-3.5-turbo' => 'GPT-3.5 Turbo (Legacy - Budget Option)'
        );
        ?>
        <select id="cgt_api_model" name="cgt_api_model">
            <?php foreach ($models as $value => $label): ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($model, $value); ?>>
                    <?php echo esc_html($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e('Choose the ChatGPT model for translations. GPT-4o Mini offers the best balance of quality and cost.', 'cgt-translate'); ?>
        </p>
        <?php
    }

    public function api_temperature_field_callback() {
        $temperature = get_option('cgt_api_temperature', 0.2);
        ?>
        <input type="range" id="cgt_api_temperature" name="cgt_api_temperature" 
               min="0" max="1" step="0.1" value="<?php echo esc_attr($temperature); ?>" 
               oninput="this.nextElementSibling.value = this.value">
        <output><?php echo esc_html($temperature); ?></output>
        <p class="description">
            <?php esc_html_e('Controls randomness in translations. Lower values (0.1-0.3) produce more consistent, focused translations. Higher values (0.7-1.0) produce more creative but less predictable results.', 'cgt-translate'); ?>
        </p>
        <?php
    }

    public function query_template_field_callback() {
        $template = get_option('cgt_translation_query_template', $this->get_default_query_template());
        ?>
        <textarea id="cgt_translation_query_template" name="cgt_translation_query_template" 
                  rows="15" cols="80" style="font-family: monospace; font-size: 13px;"><?php echo esc_textarea($template); ?></textarea>
        <p class="description">
            <?php esc_html_e('Customize the prompt sent to ChatGPT for translations. Use {source_lang} and {target_lang} as placeholders. The content to translate will be appended after this prompt.', 'cgt-translate'); ?>
        </p>
        <div style="margin-top: 10px;">
            <button type="button" class="button button-secondary" id="restore-default-template">
                <?php esc_html_e('Restore Default Template', 'cgt-translate'); ?>
            </button>
            <button type="button" class="button button-secondary" id="preview-template" style="margin-left: 10px;">
                <?php esc_html_e('Preview Template', 'cgt-translate'); ?>
            </button>
        </div>
        <div id="template-preview" style="display: none; margin-top: 15px; padding: 10px; background: #f1f1f1; border-radius: 4px;">
            <h4><?php esc_html_e('Template Preview:', 'cgt-translate'); ?></h4>
            <div id="preview-content" style="font-family: monospace; font-size: 12px; white-space: pre-wrap;"></div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            // Restore default template
            $('#restore-default-template').click(function() {
                if (confirm('<?php esc_html_e('Are you sure you want to restore the default template? This will overwrite your current customizations.', 'cgt-translate'); ?>')) {
                    $('#cgt_translation_query_template').val(<?php echo json_encode($this->get_default_query_template()); ?>);
                }
            });

            // Preview template
            $('#preview-template').click(function() {
                const template = $('#cgt_translation_query_template').val();
                const preview = template
                    .replace('{source_lang}', 'English')
                    .replace('{target_lang}', 'Spanish');
                
                $('#preview-content').text(preview + '\n\n[Your content to translate will appear here]');
                $('#template-preview').slideToggle();
            });
        });
        </script>
        <?php
    }

    public function sanitize_temperature($input) {
        $temperature = floatval($input);
        return max(0, min(1, $temperature)); // Clamp between 0 and 1
    }

    public function page_template_field_callback() {
        $selected_template = get_option('cgt_default_page_template', '');
        $templates = $this->get_available_page_templates();
        ?>
        <select id="cgt_default_page_template" name="cgt_default_page_template">
            <option value="" <?php selected($selected_template, ''); ?>><?php esc_html_e('Use Original Page Template (Default)', 'cgt-translate'); ?></option>
            <?php foreach ($templates as $template_file => $template_name): ?>
                <option value="<?php echo esc_attr($template_file); ?>" <?php selected($selected_template, $template_file); ?>>
                    <?php echo esc_html($template_name); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e('Select a page template to apply to all duplicated pages during translation. If "Use Original Page Template" is selected, duplicated pages will keep the same template as the original page.', 'cgt-translate'); ?>
        </p>
        <?php
    }

    /**
     * Get available page templates
     */
    private function get_available_page_templates() {
        $templates = array();
        
        // Get page templates from current theme
        $page_templates = wp_get_theme()->get_page_templates();
        
        // Add default template
        $templates['page.php'] = __('Default Page Template', 'cgt-translate');
        
        // Add custom page templates
        foreach ($page_templates as $template_file => $template_name) {
            $templates[$template_file] = $template_name;
        }
        
        return $templates;
    }

    public function get_default_query_template() {
        return "You are a professional translator specializing in website content localization. Your task is to translate content from {source_lang} to {target_lang} while maintaining the original meaning, tone, and structure.

CRITICAL REQUIREMENTS:
1. Preserve all HTML tags, attributes, and structure exactly as they appear
2. Maintain WordPress Gutenberg block format and JSON structure if present
3. Do not translate URLs, email addresses, or technical identifiers
4. Keep brand names, product names, and proper nouns in their original form unless they have established translations
5. Maintain the same level of formality and tone as the original
6. For technical content, use industry-standard terminology in the target language
7. If content contains code, placeholders, or special formatting, preserve them exactly
8. Ensure cultural appropriateness for the target language audience
9. For marketing content, adapt idioms and expressions to be natural in the target language
10. Return only the translated content without explanations or additional text

TRANSLATION CONTEXT:
- Source Language: {source_lang}
- Target Language: {target_lang}
- Content Type: Web content (may include HTML, Gutenberg blocks, or plain text)
- Audience: Website visitors in the target language region

Content to translate:";
    }

    /**
     * Convert old string format to new array format
     */
    private function convert_old_language_format($old_format) {
        $languages = array();
        
        if (empty($old_format)) {
            return $languages;
        }
        
        $lines = explode("\n", $old_format);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            if (strpos($line, ':') !== false) {
                list($code, $name) = explode(':', $line, 2);
                $code = trim($code);
                $name = trim($name);
                
                if (!empty($code) && !empty($name)) {
                    $languages[] = array(
                        'language' => $code,
                        'variant' => ''
                    );
                }
            }
        }
        
        return $languages;
    }
    
    /**
     * Get comprehensive list of languages with regional variants
     */
    private function get_all_languages_with_variants() {
        return array(
            // English variants
            'en' => array(
                'name' => 'English [en]',
                'variants' => array(
                    array('code' => 'en-US', 'name' => 'English (United States [en-US])'),
                    array('code' => 'en-GB', 'name' => 'English (United Kingdom [en-GB])'),
                    array('code' => 'en-AU', 'name' => 'English (Australia [en-AU])'),
                    array('code' => 'en-CA', 'name' => 'English (Canada [en-CA])'),
                    array('code' => 'en-IE', 'name' => 'English (Ireland [en-IE])'),
                    array('code' => 'en-NZ', 'name' => 'English (New Zealand [en-NZ])'),
                    array('code' => 'en-ZA', 'name' => 'English (South Africa [en-ZA])')
                )
            ),
            // Spanish variants
            'es' => array(
                'name' => 'Spanish [es]',
                'variants' => array(
                    array('code' => 'es-ES', 'name' => 'Spanish (Spain [es-ES])'),
                    array('code' => 'es-MX', 'name' => 'Spanish (Mexico [es-MX])'),
                    array('code' => 'es-AR', 'name' => 'Spanish (Argentina [es-AR])'),
                    array('code' => 'es-CO', 'name' => 'Spanish (Colombia [es-CO])'),
                    array('code' => 'es-CL', 'name' => 'Spanish (Chile [es-CL])'),
                    array('code' => 'es-PE', 'name' => 'Spanish (Peru [es-PE])'),
                    array('code' => 'es-VE', 'name' => 'Spanish (Venezuela [es-VE])'),
                    array('code' => 'es-US', 'name' => 'Spanish (United States [es-US])')
                )
            ),
            // French variants
            'fr' => array(
                'name' => 'French [fr]',
                'variants' => array(
                    array('code' => 'fr-FR', 'name' => 'French (France [fr-FR])'),
                    array('code' => 'fr-CA', 'name' => 'French (Canada [fr-CA])'),
                    array('code' => 'fr-BE', 'name' => 'French (Belgium [fr-BE])'),
                    array('code' => 'fr-CH', 'name' => 'French (Switzerland [fr-CH])')
                )
            ),
            // German variants
            'de' => array(
                'name' => 'German [de]',
                'variants' => array(
                    array('code' => 'de-DE', 'name' => 'German (Germany [de-DE])'),
                    array('code' => 'de-AT', 'name' => 'German (Austria [de-AT])'),
                    array('code' => 'de-CH', 'name' => 'German (Switzerland [de-CH])')
                )
            ),
            // Portuguese variants
            'pt' => array(
                'name' => 'Portuguese [pt]',
                'variants' => array(
                    array('code' => 'pt-PT', 'name' => 'Portuguese (Portugal [pt-PT])'),
                    array('code' => 'pt-BR', 'name' => 'Portuguese (Brazil [pt-BR])')
                )
            ),
            // Italian variants
            'it' => array(
                'name' => 'Italian [it]',
                'variants' => array(
                    array('code' => 'it-IT', 'name' => 'Italian (Italy [it-IT])'),
                    array('code' => 'it-CH', 'name' => 'Italian (Switzerland [it-CH])')
                )
            ),
            // Russian
            'ru' => array(
                'name' => 'Russian [ru]',
                'variants' => array(
                    array('code' => 'ru-RU', 'name' => 'Russian (Russia [ru-RU])')
                )
            ),
            // Chinese variants
            'zh' => array(
                'name' => 'Chinese [zh]',
                'variants' => array(
                    array('code' => 'zh-CN', 'name' => 'Chinese (Simplified [zh-CN])'),
                    array('code' => 'zh-TW', 'name' => 'Chinese (Traditional [zh-TW])'),
                    array('code' => 'zh-HK', 'name' => 'Chinese (Hong Kong [zh-HK])')
                )
            ),
            // Japanese
            'ja' => array(
                'name' => 'Japanese [ja]',
                'variants' => array(
                    array('code' => 'ja-JP', 'name' => 'Japanese (Japan [ja-JP])')
                )
            ),
            // Korean
            'ko' => array(
                'name' => 'Korean [ko]',
                'variants' => array(
                    array('code' => 'ko-KR', 'name' => 'Korean (South Korea [ko-KR])')
                )
            ),
            // Arabic variants
            'ar' => array(
                'name' => 'Arabic [ar]',
                'variants' => array(
                    array('code' => 'ar-SA', 'name' => 'Arabic (Saudi Arabia [ar-SA])'),
                    array('code' => 'ar-EG', 'name' => 'Arabic (Egypt [ar-EG])'),
                    array('code' => 'ar-AE', 'name' => 'Arabic (UAE [ar-AE])'),
                    array('code' => 'ar-JO', 'name' => 'Arabic (Jordan [ar-JO])'),
                    array('code' => 'ar-LB', 'name' => 'Arabic (Lebanon [ar-LB])')
                )
            ),
            // Dutch variants
            'nl' => array(
                'name' => 'Dutch [nl]',
                'variants' => array(
                    array('code' => 'nl-NL', 'name' => 'Dutch (Netherlands [nl-NL])'),
                    array('code' => 'nl-BE', 'name' => 'Dutch (Belgium [nl-BE])')
                )
            ),
            // Other languages (single variant)
            'da' => array('name' => 'Danish [da]', 'variants' => array()),
            'sv' => array('name' => 'Swedish [sv]', 'variants' => array()),
            'no' => array('name' => 'Norwegian [no]', 'variants' => array()),
            'fi' => array('name' => 'Finnish [fi]', 'variants' => array()),
            'pl' => array('name' => 'Polish [pl]', 'variants' => array()),
            'cs' => array('name' => 'Czech [cs]', 'variants' => array()),
            'sk' => array('name' => 'Slovak [sk]', 'variants' => array()),
            'hu' => array('name' => 'Hungarian [hu]', 'variants' => array()),
            'ro' => array('name' => 'Romanian [ro]', 'variants' => array()),
            'bg' => array('name' => 'Bulgarian [bg]', 'variants' => array()),
            'hr' => array('name' => 'Croatian [hr]', 'variants' => array()),
            'sl' => array('name' => 'Slovenian [sl]', 'variants' => array()),
            'et' => array('name' => 'Estonian [et]', 'variants' => array()),
            'lv' => array('name' => 'Latvian [lv]', 'variants' => array()),
            'lt' => array('name' => 'Lithuanian [lt]', 'variants' => array()),
            'el' => array('name' => 'Greek [el]', 'variants' => array()),
            'tr' => array('name' => 'Turkish [tr]', 'variants' => array()),
            'he' => array('name' => 'Hebrew [he]', 'variants' => array()),
            'hi' => array('name' => 'Hindi [hi]', 'variants' => array()),
            'th' => array('name' => 'Thai [th]', 'variants' => array()),
            'vi' => array('name' => 'Vietnamese [vi]', 'variants' => array()),
            'id' => array('name' => 'Indonesian [id]', 'variants' => array()),
            'ms' => array('name' => 'Malay [ms]', 'variants' => array()),
            'tl' => array('name' => 'Filipino [tl]', 'variants' => array()),
            'uk' => array('name' => 'Ukrainian [uk]', 'variants' => array()),
            'be' => array('name' => 'Belarusian [be]', 'variants' => array()),
            'ka' => array('name' => 'Georgian [ka]', 'variants' => array()),
            'hy' => array('name' => 'Armenian [hy]', 'variants' => array()),
            'az' => array('name' => 'Azerbaijani [az]', 'variants' => array()),
            'kk' => array('name' => 'Kazakh [kk]', 'variants' => array()),
            'ky' => array('name' => 'Kyrgyz [ky]', 'variants' => array()),
            'uz' => array('name' => 'Uzbek [uz]', 'variants' => array()),
            'mn' => array('name' => 'Mongolian [mn]', 'variants' => array()),
            'bn' => array('name' => 'Bengali [bn]', 'variants' => array()),
            'ur' => array('name' => 'Urdu [ur]', 'variants' => array()),
            'fa' => array('name' => 'Persian [fa]', 'variants' => array()),
            'ps' => array('name' => 'Pashto [ps]', 'variants' => array()),
            'sw' => array('name' => 'Swahili [sw]', 'variants' => array()),
            'am' => array('name' => 'Amharic [am]', 'variants' => array()),
            'mt' => array('name' => 'Maltese [mt]', 'variants' => array()),
            'is' => array('name' => 'Icelandic [is]', 'variants' => array()),
            'ga' => array('name' => 'Irish [ga]', 'variants' => array()),
            'cy' => array('name' => 'Welsh [cy]', 'variants' => array())
        );
    }
    
    /**
     * Render a single language row for server-side rendering
     */
    private function render_language_row($index, $language, $available_languages) {
        $selected_language = isset($language['language']) ? $language['language'] : '';
        $selected_variant = isset($language['variant']) ? $language['variant'] : '';
        
        // Determine final language info for display
        $final_code = $selected_language;
        $final_name = '';
        
        if ($selected_language && isset($available_languages[$selected_language])) {
            $final_name = $available_languages[$selected_language]['name'];
            
            if ($selected_variant && isset($available_languages[$selected_language]['variants'])) {
                foreach ($available_languages[$selected_language]['variants'] as $variant) {
                    if ($variant['code'] === $selected_variant) {
                        $final_code = $variant['code'];
                        $final_name = $variant['name'];
                        break;
                    }
                }
            }
        }
        ?>
        <div class="cgt-language-row language-row">
            <!-- Language Selection Column -->
            <div class="language-col">
                <label class="language-label"><?php esc_html_e('Base Language', 'cgt-translate'); ?></label>
                <select class="language-select" name="cgt_custom_languages[<?php echo $index; ?>][language]">
                    <option value=""><?php esc_html_e('Select Language', 'cgt-translate'); ?></option>
                    <?php
                    // Group languages by base code
                    $grouped_languages = array();
                    foreach ($available_languages as $code => $lang) {
                        $base_code = explode('-', $code)[0];
                        if (!isset($grouped_languages[$base_code])) {
                            $grouped_languages[$base_code] = array();
                        }
                        $grouped_languages[$base_code][] = array('code' => $code, 'name' => $lang['name']);
                    }
                    
                    foreach ($grouped_languages as $base_code => $languages) {
                        echo '<optgroup label="' . strtoupper($base_code) . ' Languages">';
                        foreach ($languages as $lang) {
                            $selected = ($lang['code'] === $selected_language) ? 'selected="selected"' : '';
                            echo '<option value="' . esc_attr($lang['code']) . '" ' . $selected . '>' . esc_html($lang['name']) . '</option>';
                        }
                        echo '</optgroup>';
                    }
                    ?>
                </select>
            </div>
            
            <!-- Variant Selection Column -->
            <div class="variant-col">
                <label class="variant-label"><?php esc_html_e('Regional Variant', 'cgt-translate'); ?></label>
                <select class="variant-select" name="cgt_custom_languages[<?php echo $index; ?>][variant]">
                    <option value=""><?php esc_html_e('Use base language', 'cgt-translate'); ?></option>
                    <?php
                    if ($selected_language && isset($available_languages[$selected_language]['variants'])) {
                        foreach ($available_languages[$selected_language]['variants'] as $variant) {
                            $selected = ($variant['code'] === $selected_variant) ? 'selected="selected"' : '';
                            echo '<option value="' . esc_attr($variant['code']) . '" ' . $selected . '>' . esc_html($variant['name']) . '</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            
            <!-- Selected Language Display Column -->
            <div class="display-col">
                <label class="display-label"><?php esc_html_e('Selected', 'cgt-translate'); ?></label>
                <div class="selected-language-display">
                    <?php if ($final_name): ?>
                        <strong><?php echo esc_html($final_name); ?></strong><br>
                        <code><?php echo esc_html($final_code); ?></code>
                    <?php else: ?>
                        <em><?php esc_html_e('No language selected', 'cgt-translate'); ?></em>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Actions Column -->
            <div class="actions-col">
                <button type="button" class="button remove-language-row">
                    <span class="dashicons dashicons-trash"></span> <?php esc_html_e('Remove', 'cgt-translate'); ?>
                </button>
            </div>
        </div>
        <?php
    }

    public function sanitize_custom_languages($input) {
        if (empty($input) || !is_array($input)) {
            return array();
        }

        $sanitized_languages = array();
        
        foreach ($input as $language) {
            if (isset($language['language']) && !empty($language['language'])) {
                $sanitized_language = array(
                    'language' => sanitize_text_field($language['language']),
                    'variant' => isset($language['variant']) ? sanitize_text_field($language['variant']) : ''
                );
                $sanitized_languages[] = $sanitized_language;
            }
        }

        return $sanitized_languages;
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('ChatGPT Translate Settings', 'cgt-translate'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('cgt_translate_settings_group');
                do_settings_sections('cgt-translate-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function get_openai_api_key() {
        return get_option('cgt_openai_api_key', '');
    }

    public function enqueue_admin_scripts($hook) {
        // Enqueue scripts for bulk translate page
        if ($hook === 'chatgpt-translate_page_cgt-bulk-translate') {
            wp_enqueue_script('jquery');
            wp_enqueue_style(
                'cgt-bulk-translate-css',
                plugin_dir_url(__FILE__) . '../css/bulk-translate.css',
                array(),
                '1.0'
            );
            wp_enqueue_script(
                'cgt-bulk-translate-multithread',
                plugin_dir_url(__FILE__) . '../js/bulk-translate-multithread.js',
                array('jquery'),
                '1.0',
                true
            );
            wp_enqueue_script(
                'cgt-bulk-translate-dependency-manager',
                plugin_dir_url(__FILE__) . '../js/bulk-translate-dependency-manager.js',
                array('jquery', 'cgt-bulk-translate-multithread'),
                '1.0',
                true
            );
            wp_enqueue_script(
                'cgt-bulk-translate',
                plugin_dir_url(__FILE__) . '../js/bulk-translate.js',
                array('jquery', 'cgt-bulk-translate-multithread', 'cgt-bulk-translate-dependency-manager'),
                '1.0',
                true
            );

            wp_localize_script('cgt-bulk-translate', 'cgt_bulk_ajax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'bulk_nonce' => wp_create_nonce('cgt_bulk_translate_nonce'),
                'translate_nonce' => wp_create_nonce('cgt_translate_nonce'),
                'languages' => $this->get_available_languages()
            ));

            // Expose OpenAI configuration for JavaScript-based translations
            wp_add_inline_script('cgt-bulk-translate', 
                'window.cgtConfig = ' . json_encode(array(
                    'openaiApiKey' => $this->get_openai_api_key(),
                    'model' => get_option('cgt_api_model', 'gpt-4o-mini'),
                    'temperature' => floatval(get_option('cgt_api_temperature', 0.2))
                )) . ';', 
                'before'
            );
        }
        
        // Enqueue scripts for internal links page
        if ($hook === 'chatgpt-translate_page_cgt-internal-links') {
            wp_enqueue_script('jquery');
            wp_enqueue_style(
                'cgt-internal-links-css',
                plugin_dir_url(__FILE__) . '../css/internal-links.css',
                array(),
                '1.0'
            );
            wp_enqueue_script(
                'cgt-internal-links',
                plugin_dir_url(__FILE__) . '../js/internal-links.js',
                array('jquery'),
                '1.0',
                true
            );
            // Note: JavaScript localization is done in render_internal_links_page method
        }

        // Enqueue scripts for fix permalinks page
        if ($hook === 'chatgpt-translate_page_cgt-fix-permalinks') {
            wp_enqueue_script('jquery');
            wp_enqueue_style(
                'cgt-fix-permalinks-css',
                plugin_dir_url(__FILE__) . '../css/fix-permalinks.css',
                array(),
                '1.0'
            );
            wp_enqueue_script(
                'cgt-fix-permalinks',
                plugin_dir_url(__FILE__) . '../js/fix-permalinks.js',
                array('jquery'),
                '1.0',
                true
            );
            // Note: JavaScript localization is done in render_fix_permalinks_page method
        }
    }

    public function render_bulk_translate_page() {
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Get search and pagination parameters
        $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
        $post_type_filter = isset($_GET['post_type_filter']) ? sanitize_text_field($_GET['post_type_filter']) : '';
        $tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'all';
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 100;
        
        // Get sorting parameters
        $orderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : '';
        $order = isset($_GET['order']) && in_array(strtoupper($_GET['order']), array('ASC', 'DESC')) ? strtoupper($_GET['order']) : 'ASC';
        
        // Validate per_page value - allow -1 for "All" or valid positive numbers
        if ($per_page !== -1 && ($per_page < 5 || $per_page > 1000)) {
            $per_page = 100; // Default fallback
        }

        // Handle post type filtering - support multiple post types
        $allowed_post_types = array('post', 'page'); // Default fallback
        if (!empty($post_type_filter)) {
            $selected_types = explode(',', $post_type_filter);
            // Get all public post types and filter to only those selected
            $available_post_types = get_post_types(array('public' => true));
            unset($available_post_types['attachment']); // Remove attachments
            $allowed_post_types = array_intersect($selected_types, array_keys($available_post_types));
            
            // If no valid types selected, fall back to default
            if (empty($allowed_post_types)) {
                $allowed_post_types = array('post', 'page');
            }
        }

        // Build query arguments with hierarchy-aware ordering
        $query_args = array(
            'post_type' => $allowed_post_types,
            'post_status' => array('publish', 'draft'),
            'posts_per_page' => $per_page,
            'paged' => $paged
        );

        // Handle sorting
        if ($orderby === 'translation') {
            // For translation status sorting, we need to use meta_query and orderby
            $query_args['meta_query'] = array(
                'relation' => 'OR',
                'translation_exists' => array(
                    'key' => '_cgt_translated_page',
                    'compare' => 'EXISTS'
                ),
                'translation_not_exists' => array(
                    'key' => '_cgt_translated_page',
                    'compare' => 'NOT EXISTS'
                )
            );
            $query_args['orderby'] = array(
                'translation_exists' => $order,
                'post_parent' => 'ASC',  // Maintain hierarchy
                'menu_order' => 'ASC',
                'date' => 'DESC'
            );
        } else {
            // Default hierarchy-aware ordering
            $query_args['orderby'] = array(
                'post_parent' => 'ASC',  // Parents first (0 = no parent)
                'menu_order' => 'ASC',   // Then by menu order
                'date' => 'DESC'         // Finally by date
            );
        }

        // Add search functionality
        if (!empty($search)) {
            // Check if search contains multiple IDs/titles separated by commas
            if (strpos($search, ',') !== false) {
                $search_terms = array_map('trim', explode(',', $search));
                $post_ids = array();
                $title_terms = array();
                
                foreach ($search_terms as $term) {
                    if (is_numeric($term)) {
                        $post_ids[] = intval($term);
                    } else {
                        $title_terms[] = $term;
                    }
                }
                
                // If we have post IDs, use them first
                if (!empty($post_ids)) {
                    $query_args['post__in'] = $post_ids;
                    // If we also have title terms, we'll need to do a more complex query
                    if (!empty($title_terms)) {
                        // Add custom title search via meta_query (will be handled below)
                        $query_args['_title_search_terms'] = $title_terms;
                    }
                } else if (!empty($title_terms)) {
                    // Only title search terms - use first one for main search, handle others via filter
                    $query_args['s'] = $title_terms[0];
                    if (count($title_terms) > 1) {
                        $query_args['_additional_title_terms'] = array_slice($title_terms, 1);
                    }
                }
            } else {
                // Single search term
                if (is_numeric($search)) {
                    // Search by post ID
                    $query_args['post__in'] = array(intval($search));
                } else {
                    // Search by title
                    $query_args['s'] = $search;
                }
            }
        }

        // Note: post_type is already set correctly in $query_args on line 1197
        // with $allowed_post_types which handles multiple types properly
        // No need to overwrite it here

        // Add translated filter
        if ($tab === 'translated') {
            $query_args['meta_query'] = array(
                array(
                    'key' => '_cgt_translated_page',
                    'value' => '1',
                    'compare' => '='
                )
            );
        }

        // Handle custom search scenarios
        $custom_search_active = false;
        if (!empty($search) && strpos($search, ',') !== false) {
            $search_terms = array_map('trim', explode(',', $search));
            $post_ids = array();
            $title_terms = array();
            
            foreach ($search_terms as $term) {
                if (is_numeric($term)) {
                    $post_ids[] = intval($term);
                } else {
                    $title_terms[] = $term;
                }
            }
            
            // If we have both IDs and titles, we need a custom query
            if (!empty($post_ids) && !empty($title_terms)) {
                $custom_search_active = true;
                
                // First get posts by IDs
                $id_query_args = $query_args;
                $id_query_args['post__in'] = $post_ids;
                $id_query_args['posts_per_page'] = -1; // Get all matching posts for ID search
                $id_query_args['paged'] = 1; // Reset pagination for ID search
                unset($id_query_args['s']);
                unset($id_query_args['_title_search_terms']);
                $id_query = new WP_Query($id_query_args);
                
                // Then get posts by title terms
                $title_query_args = $query_args;
                unset($title_query_args['post__in']);
                unset($title_query_args['_title_search_terms']);
                
                // Build OR query for multiple title terms
                global $wpdb;
                $title_conditions = array();
                foreach ($title_terms as $term) {
                    $title_conditions[] = $wpdb->prepare("{$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like($term) . '%');
                }
                
                $title_query_args['posts_per_page'] = -1; // Get all matching posts for title search
                $title_query_args['paged'] = 1; // Reset pagination for title search
                
                if (!empty($title_conditions)) {
                    $where_filter = function($where) use ($title_conditions) {
                        $where .= " AND (" . implode(' OR ', $title_conditions) . ")";
                        return $where;
                    };
                    
                    add_filter('posts_where', $where_filter);
                    $title_query = new WP_Query($title_query_args);
                    remove_filter('posts_where', $where_filter);
                } else {
                    // If no title conditions, create empty query
                    $title_query = new WP_Query(array('post__in' => array(0)));
                }
                
                // Combine results
                $combined_posts = array_merge($id_query->posts, $title_query->posts);
                
                // Remove duplicates based on post ID
                $unique_posts = array();
                $seen_ids = array();
                foreach ($combined_posts as $post) {
                    if (!in_array($post->ID, $seen_ids)) {
                        $unique_posts[] = $post;
                        $seen_ids[] = $post->ID;
                    }
                }
                
                // Create a custom query object
                $posts_query = new stdClass();
                $posts_query->posts = $unique_posts;
                $posts_query->found_posts = count($unique_posts);
                $posts_query->max_num_pages = ceil(count($unique_posts) / $per_page);
                
                // Apply pagination to combined results
                $posts_query->posts = array_slice($posts_query->posts, ($paged - 1) * $per_page, $per_page);
            }
        }
        
        // Get posts using regular query if no custom search
        if (!$custom_search_active) {
            $posts_query = new WP_Query($query_args);
        }
        $posts = $posts_query->posts;
        $total_posts = $posts_query->found_posts;
        $total_pages = $posts_query->max_num_pages;

        $languages = $this->get_available_languages();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Bulk Translate Posts and Pages', 'cgt-translate'); ?></h1>
            
            <div class="cgt-bulk-translate-container">
                <div class="cgt-translation-settings">
                    <h2><?php esc_html_e('Translation Settings', 'cgt-translate'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Source Language', 'cgt-translate'); ?></th>
                            <td>
                                <select id="cgt-source-language">
                                    <?php foreach ($languages as $code => $name): ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($code, 'en'); ?>>
                                            <?php echo esc_html($name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Target Language', 'cgt-translate'); ?></th>
                            <td>
                                <select id="cgt-target-language">
                                    <option value=""><?php esc_html_e('Select target language', 'cgt-translate'); ?></option>
                                    <?php foreach ($languages as $code => $name): ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($code, 'es'); ?>>
                                            <?php echo esc_html($name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Translation Options', 'cgt-translate'); ?></th>
                            <td>
                                <label><input type="checkbox" id="cgt-translate-title" checked> <?php esc_html_e('Title', 'cgt-translate'); ?></label><br>
                                <label><input type="checkbox" id="cgt-translate-content" checked> <?php esc_html_e('Content', 'cgt-translate'); ?></label><br>
                                <label><input type="checkbox" id="cgt-translate-excerpt" checked> <?php esc_html_e('Excerpt', 'cgt-translate'); ?></label><br>
                                <label><input type="checkbox" id="cgt-translate-url" checked> <?php esc_html_e('URL/Slug', 'cgt-translate'); ?></label><br>
                                <label><input type="checkbox" id="cgt-translate-acf" checked> <?php esc_html_e('ACF Fields', 'cgt-translate'); ?></label><br>
                                <label><input type="checkbox" id="cgt-translate-yoast" checked> <?php esc_html_e('Yoast SEO', 'cgt-translate'); ?></label><br><br>
                                <label><input type="checkbox" id="cgt-force-legacy-content"> <strong><?php esc_html_e('Force Legacy Content Translation', 'cgt-translate'); ?></strong></label><br>
                                <small style="color: #666;"><?php esc_html_e('Check this if your content doesn\'t use Gutenberg blocks (HTML/text content only)', 'cgt-translate'); ?></small><br><br>
                                <label><input type="checkbox" id="cgt-translate-in-place"> <strong><?php esc_html_e('Translate Selected Pages (No Duplication)', 'cgt-translate'); ?></strong></label><br>
                                <small style="color: #666;"><?php esc_html_e('When checked, translates the selected pages directly without creating duplicates. The original content will be replaced with translated content.', 'cgt-translate'); ?></small>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Performance Options', 'cgt-translate'); ?></th>
                            <td>
                                <label><input type="checkbox" id="cgt-use-multithreading"> <strong><?php esc_html_e('Enable Multithreaded Translation', 'cgt-translate'); ?></strong></label><br>
                                <small style="color: #666;"><?php esc_html_e('Process multiple pages simultaneously for faster translation. Recommended for 10+ pages.', 'cgt-translate'); ?></small><br>
                                
                                <div class="cgt-multithreading-settings" style="display: none; margin-top: 15px; padding: 15px; background: #f9f9f9; border-radius: 5px;">
                                    <label for="cgt-max-workers" style="display: block; margin-bottom: 10px;">
                                        <strong><?php esc_html_e('Concurrent Workers:', 'cgt-translate'); ?></strong>
                                        <span id="cgt-max-workers-display">10</span>
                                    </label>
                                    <input type="range" id="cgt-max-workers" min="1" max="10" value="10" style="width: 300px;">
                                    <div style="display: flex; justify-content: space-between; width: 300px; font-size: 12px; color: #666; margin-top: 5px;">
                                        <span>1 (Slower)</span>
                                        <span>5 (Balanced)</span>
                                        <span>10 (Fastest)</span>
                                    </div>
                                    <p style="margin-top: 10px; font-size: 13px; color: #555;">
                                        <strong>⚡ Performance Boost:</strong> 
                                        <?php esc_html_e('Translating 100 pages: ~7 hours (1 worker) → ~40 minutes (10 workers)', 'cgt-translate'); ?>
                                    </p>
                                    
                                    <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
                                        <h4 style="margin: 0 0 10px 0; font-size: 14px;"><?php esc_html_e('Dependency Management', 'cgt-translate'); ?></h4>
                                        <div style="background: #e8f4f8; padding: 10px; border-radius: 4px; border-left: 4px solid #0073aa;">
                                            <strong><?php esc_html_e('Automatic Smart Processing:', 'cgt-translate'); ?></strong>
                                            <ul style="margin: 8px 0 0 20px; font-size: 12px;">
                                                <li><?php esc_html_e('Phase 1: Parent pages (sequential) - preserves URL hierarchy', 'cgt-translate'); ?></li>
                                                <li><?php esc_html_e('Phase 2: Content translation (parallel) - maximum speed', 'cgt-translate'); ?></li>
                                                <li><?php esc_html_e('Phase 3: URL/slug translation (sequential) - maintains relationships', 'cgt-translate'); ?></li>
                                                <li><?php esc_html_e('Phase 4: Metadata (parallel) - titles, ACF, Yoast', 'cgt-translate'); ?></li>
                                                <li><?php esc_html_e('Phase 5: Finalization (sequential) - Polylang relationships', 'cgt-translate'); ?></li>
                                            </ul>
                                        </div>
                                        <p style="margin-top: 8px; font-size: 11px; color: #666;">
                                            <?php esc_html_e('The system automatically manages dependencies to prevent URL conflicts and maintain parent-child relationships.', 'cgt-translate'); ?>
                                        </p>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="cgt-posts-list">
                    <h2><?php esc_html_e('Select Posts/Pages to Translate', 'cgt-translate'); ?></h2>
                    
                    <!-- Tab Navigation -->
                    <div class="cgt-tab-navigation">
                        <?php
                        $base_url = admin_url('admin.php?page=cgt-bulk-translate');
                        $all_url = add_query_arg(array('tab' => 'all'), $base_url);
                        $translated_url = add_query_arg(array('tab' => 'translated'), $base_url);
                        
                        // Preserve search and filter parameters
                        if (!empty($search)) {
                            $all_url = add_query_arg('search', $search, $all_url);
                            $translated_url = add_query_arg('search', $search, $translated_url);
                        }
                        if (!empty($post_type_filter)) {
                            $all_url = add_query_arg('post_type_filter', $post_type_filter, $all_url);
                            $translated_url = add_query_arg('post_type_filter', $post_type_filter, $translated_url);
                        }
                        if ($per_page != 100) {
                            $all_url = add_query_arg('per_page', $per_page, $all_url);
                            $translated_url = add_query_arg('per_page', $per_page, $translated_url);
                        }
                        ?>
                        <a href="<?php echo esc_url($all_url); ?>" class="nav-tab <?php echo $tab === 'all' ? 'nav-tab-active' : ''; ?>">
                            <?php esc_html_e('All Posts', 'cgt-translate'); ?>
                        </a>
                        <a href="<?php echo esc_url($translated_url); ?>" class="nav-tab <?php echo $tab === 'translated' ? 'nav-tab-active' : ''; ?>">
                            🌐 <?php esc_html_e('Translated Posts', 'cgt-translate'); ?>
                        </a>
                    </div>
                    
                    <!-- Search and Filter Bar -->
                    <div class="cgt-search-bar">
                        <input type="text" id="cgt-search-input" placeholder="<?php esc_attr_e('Search by title, post ID, or multiple (e.g. 123, 456, title)', 'cgt-translate'); ?>" value="<?php echo esc_attr($search); ?>">
                        <div class="cgt-post-type-wrapper">
                            <select id="cgt-post-type-filter" multiple title="<?php esc_attr_e('Hold Ctrl/Cmd to select multiple post types', 'cgt-translate'); ?>">
                                <?php
                                // Get all public post types
                                $available_post_types = get_post_types(array('public' => true), 'objects');
                                $selected_types = !empty($post_type_filter) ? explode(',', $post_type_filter) : array();
                                
                                foreach ($available_post_types as $post_type) {
                                    if ($post_type->name === 'attachment') continue; // Skip attachments
                                    $is_selected = in_array($post_type->name, $selected_types);
                                    ?>
                                    <option value="<?php echo esc_attr($post_type->name); ?>" <?php echo $is_selected ? 'selected' : ''; ?>>
                                        <?php echo esc_html($post_type->label); ?>
                                    </option>
                                    <?php
                                }
                                ?>
                            </select>
                            <small class="cgt-post-type-helper">
                                <?php esc_html_e('Hold Ctrl/Cmd to select multiple post types', 'cgt-translate'); ?>
                            </small>
                        </div>
                        <select id="cgt-per-page-filter">
                            <option value="10" <?php selected($per_page, 10); ?>>10 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="20" <?php selected($per_page, 20); ?>>20 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="50" <?php selected($per_page, 50); ?>>50 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="100" <?php selected($per_page, 100); ?>>100 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="200" <?php selected($per_page, 200); ?>>200 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="500" <?php selected($per_page, 500); ?>>500 <?php esc_html_e('per page', 'cgt-translate'); ?></option>
                            <option value="-1" <?php selected($per_page, -1); ?>><?php esc_html_e('All', 'cgt-translate'); ?></option>
                        </select>
                        <button type="button" id="cgt-search-btn" class="button"><?php esc_html_e('Search', 'cgt-translate'); ?></button>
                        <button type="button" id="cgt-clear-search" class="button"><?php esc_html_e('Clear', 'cgt-translate'); ?></button>
                    </div>

                    <!-- Bulk Actions -->
                    <div class="cgt-bulk-actions">
                        <button id="cgt-select-all" class="button"><?php esc_html_e('Select All', 'cgt-translate'); ?></button>
                        <button id="cgt-deselect-all" class="button"><?php esc_html_e('Deselect All', 'cgt-translate'); ?></button>
                        <button id="cgt-start-translation" class="button button-primary" disabled><?php esc_html_e('Start Translation', 'cgt-translate'); ?></button>
                        <button id="cgt-bulk-delete" class="button" disabled style="color: #d63638; border-color: #d63638;" title="<?php esc_attr_e('Delete selected posts', 'cgt-translate'); ?>">🗑️ <?php esc_html_e('Delete Selected', 'cgt-translate'); ?></button>
                    </div>

                    <!-- Translation Progress -->
                    <div id="cgt-translation-progress" style="display: none;">
                        <h3>
                            <?php esc_html_e('Translation Progress', 'cgt-translate'); ?>
                            <span id="cgt-translation-mode" style="font-size: 14px; color: #666; font-weight: normal;"></span>
                        </h3>
                        <div id="cgt-progress-bar">
                            <div id="cgt-progress-fill"></div>
                        </div>
                        <div id="cgt-progress-text">0%</div>
                        <div style="margin-top: 10px;">
                            <button onclick="window.stopTranslation && window.stopTranslation()" class="button" style="margin-right: 10px;"><?php esc_html_e('Stop Translation', 'cgt-translate'); ?></button>
                            <button onclick="window.forceStopTranslation && window.forceStopTranslation()" class="button" style="color: #d63638;"><?php esc_html_e('Force Stop', 'cgt-translate'); ?></button>
                        </div>
                        <div id="cgt-progress-log"></div>
                    </div>

                    <!-- Posts Table -->
                    <div class="cgt-posts-table-container">
                        <?php if (empty($posts)): ?>
                            <div class="cgt-no-results">
                                <?php if (!empty($search)): ?>
                                    <?php esc_html_e('No posts found matching your search criteria.', 'cgt-translate'); ?>
                                <?php else: ?>
                                    <?php esc_html_e('No posts found.', 'cgt-translate'); ?>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <table class="cgt-posts-table">
                                <thead>
                                    <tr>
                                        <th class="check-column"><input type="checkbox" id="cgt-select-all-checkbox"></th>
                                        <th class="column-title"><?php esc_html_e('Title', 'cgt-translate'); ?></th>
                                        <th class="column-type"><?php esc_html_e('Type', 'cgt-translate'); ?></th>
                                        <th class="column-status"><?php esc_html_e('Status', 'cgt-translate'); ?></th>
                                        <th class="column-language"><?php esc_html_e('Language', 'cgt-translate'); ?></th>
                                        <th class="column-date"><?php esc_html_e('Date', 'cgt-translate'); ?></th>
                                        <th class="column-translation sortable <?php echo ($orderby === 'translation') ? 'sorted ' . strtolower($order) : 'asc'; ?>">
                                            <a href="<?php echo esc_url($this->get_sortable_link('translation', $orderby, $order)); ?>">
                                                <span><?php esc_html_e('Translation', 'cgt-translate'); ?></span>
                                                <span class="sorting-indicator"></span>
                                            </a>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($posts as $post): ?>
                                        <tr>
                                            <td class="check-column">
                                                <input type="checkbox" name="cgt-post-select" value="<?php echo esc_attr($post->ID); ?>">
                                            </td>
                                            <td>
                                                <?php
                                                // Calculate post hierarchy depth for visual indentation
                                                $post_depth = 0;
                                                $temp_post = $post;
                                                while ($temp_post->post_parent && $post_depth < 10) {
                                                    $temp_post = get_post($temp_post->post_parent);
                                                    if (!$temp_post) break;
                                                    $post_depth++;
                                                }
                                                $indent_style = $post_depth > 0 ? 'margin-left: ' . ($post_depth * 20) . 'px;' : '';
                                                $hierarchy_indicator = $post_depth > 0 ? str_repeat('└─ ', 1) : '';
                                                ?>
                                                <a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>" class="post-title" style="<?php echo esc_attr($indent_style); ?>">
                                                    <?php echo esc_html($hierarchy_indicator . ($post->post_title ?: __('(no title)', 'cgt-translate'))); ?>
                                                    <span class="post-status-label">[<?php echo esc_html(ucfirst($post->post_status)); ?>]</span>
                                                    <?php if ($post_depth > 0): ?>
                                                        <span class="hierarchy-indicator" title="Child page (depth: <?php echo esc_attr($post_depth); ?>)">📄</span>
                                                    <?php endif; ?>
                                                </a>
                                                <div class="row-actions">
                                                    <span class="id">ID: <?php echo esc_html($post->ID); ?></span> | 
                                                    <span class="edit">
                                                        <a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>"><?php esc_html_e('Edit', 'cgt-translate'); ?></a>
                                                    </span> | 
                                                    <span class="view">
                                                        <a href="<?php echo esc_url(get_permalink($post->ID)); ?>" target="_blank"><?php esc_html_e('View', 'cgt-translate'); ?></a>
                                                    </span> | 
                                                    <span class="delete">
                                                        <a href="#" class="cgt-delete-post" data-post-id="<?php echo esc_attr($post->ID); ?>" data-post-title="<?php echo esc_attr($post->post_title); ?>" style="color: #d63638;"><?php esc_html_e('Delete', 'cgt-translate'); ?></a>
                                                    </span>
                                                </div>
                                            </td>
                                            <td><?php echo esc_html(ucfirst($post->post_type)); ?></td>
                                            <td><?php echo esc_html(ucfirst($post->post_status)); ?></td>
                                            <td><?php echo $this->get_post_language_display($post->ID); ?></td>
                                            <td><?php echo esc_html(get_the_date('M j, Y', $post->ID)); ?></td>
                                            <td>
                                                <?php
                                                $is_translated = get_post_meta($post->ID, '_cgt_translated_page', true);
                                                if ($is_translated) {
                                                    echo '<span class="cgt-translation-status translated">';
                                                    echo '<span class="dashicons dashicons-yes-alt"></span> ';
                                                    
                                                    // Check if this is a translated post (has original_post_id)
                                                    $original_post_id = get_post_meta($post->ID, '_cgt_original_post_id', true);
                                                    
                                                    if ($original_post_id && get_post($original_post_id)) {
                                                        // This is a translated post - show edit link for this post and original link
                                                        $edit_link = admin_url('post.php?post=' . $post->ID . '&action=edit');
                                                        echo '<a href="' . esc_url($edit_link) . '" target="_blank">';
                                                        echo esc_html__('Edit', 'cgt-translate');
                                                        echo ' <span class="dashicons dashicons-external"></span></a>';
                                                        
                                                        // Add link to original page
                                                        $original_edit_link = admin_url('post.php?post=' . $original_post_id . '&action=edit');
                                                        echo '<br><small>';
                                                        echo '<a href="' . esc_url($original_edit_link) . '" target="_blank" class="cgt-original-link">';
                                                        echo '<span class="dashicons dashicons-arrow-left-alt2"></span> ';
                                                        echo esc_html__('Original', 'cgt-translate');
                                                        echo '</a>';
                                                        echo '</small>';
                                                    } else {
                                                        // This is an original post with translations
                                                        $translated_posts = get_post_meta($post->ID, '_cgt_translations', true);
                                                        $translated_post_id = null;
                                                        
                                                        if (!empty($translated_posts) && is_array($translated_posts)) {
                                                            $translated_post_id = $translated_posts[0]; // Get first translation
                                                        }
                                                        
                                                        if ($translated_post_id && get_post($translated_post_id)) {
                                                            $edit_link = admin_url('post.php?post=' . $translated_post_id . '&action=edit');
                                                            echo '<a href="' . esc_url($edit_link) . '" target="_blank">';
                                                            echo esc_html__('Edit Translation', 'cgt-translate');
                                                            echo ' <span class="dashicons dashicons-external"></span></a>';
                                                            
                                                            // Add link to original page (this current post)
                                                            $original_edit_link = admin_url('post.php?post=' . $post->ID . '&action=edit');
                                                            echo '<br><small>';
                                                            echo '<a href="' . esc_url($original_edit_link) . '" target="_blank" class="cgt-original-link">';
                                                            echo '<span class="dashicons dashicons-arrow-left-alt2"></span> ';
                                                            echo esc_html__('Original', 'cgt-translate');
                                                            echo '</a>';
                                                            echo '</small>';
                                                        } else {
                                                            echo esc_html__('Translated', 'cgt-translate');
                                                        }
                                                    }
                                                    echo '</span>';
                                                } else {
                                                    echo '<span class="cgt-translation-status not-translated">';
                                                    echo '<span class="dashicons dashicons-minus"></span> ';
                                                    echo esc_html__('Not translated', 'cgt-translate');
                                                    echo '</span>';
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="cgt-pagination">
                            <div class="cgt-pagination-info">
                                <?php
                                $start = ($paged - 1) * $per_page + 1;
                                $end = min($paged * $per_page, $total_posts);
                                printf(
                                    esc_html__('Showing %1$d-%2$d of %3$d posts', 'cgt-translate'),
                                    $start,
                                    $end,
                                    $total_posts
                                );
                                ?>
                            </div>
                            <div class="cgt-pagination-links">
                                <?php
                                $base_url = remove_query_arg('paged');
                                if (!empty($search)) {
                                    $base_url = add_query_arg('search', urlencode($search), $base_url);
                                }
                                if (!empty($post_type_filter)) {
                                    $base_url = add_query_arg('post_type_filter', $post_type_filter, $base_url);
                                }
                                if ($per_page != 100) {
                                    $base_url = add_query_arg('per_page', $per_page, $base_url);
                                }

                                // Previous page
                                if ($paged > 1) {
                                    $prev_url = add_query_arg('paged', $paged - 1, $base_url);
                                    echo '<a href="' . esc_url($prev_url) . '">&laquo; ' . esc_html__('Previous', 'cgt-translate') . '</a>';
                                } else {
                                    echo '<span class="disabled">&laquo; ' . esc_html__('Previous', 'cgt-translate') . '</span>';
                                }

                                // Page numbers
                                $range = 3;
                                $start_page = max(1, $paged - $range);
                                $end_page = min($total_pages, $paged + $range);

                                if ($start_page > 1) {
                                    $first_url = add_query_arg('paged', 1, $base_url);
                                    echo '<a href="' . esc_url($first_url) . '">1</a>';
                                    if ($start_page > 2) {
                                        echo '<span>...</span>';
                                    }
                                }

                                for ($i = $start_page; $i <= $end_page; $i++) {
                                    if ($i == $paged) {
                                        echo '<span class="current">' . $i . '</span>';
                                    } else {
                                        $page_url = add_query_arg('paged', $i, $base_url);
                                        echo '<a href="' . esc_url($page_url) . '">' . $i . '</a>';
                                    }
                                }

                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) {
                                        echo '<span>...</span>';
                                    }
                                    $last_url = add_query_arg('paged', $total_pages, $base_url);
                                    echo '<a href="' . esc_url($last_url) . '">' . $total_pages . '</a>';
                                }

                                // Next page
                                if ($paged < $total_pages) {
                                    $next_url = add_query_arg('paged', $paged + 1, $base_url);
                                    echo '<a href="' . esc_url($next_url) . '">' . esc_html__('Next', 'cgt-translate') . ' &raquo;</a>';
                                } else {
                                    echo '<span class="disabled">' . esc_html__('Next', 'cgt-translate') . ' &raquo;</span>';
                                }
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function get_available_languages() {
        // Try to get languages from Polylang first
        if (function_exists('pll_languages_list') && function_exists('PLL')) {
            $pll_languages = pll_languages_list();
            $pll_names = array();
            
            foreach ($pll_languages as $lang_code) {
                $lang_obj = PLL()->model->get_language($lang_code);
                if ($lang_obj) {
                    $pll_names[$lang_code] = $lang_obj->name;
                }
            }
            
            if (!empty($pll_names)) {
                return $pll_names;
            }
        }

        // Try to get custom languages from settings
        $custom_languages = get_option('cgt_custom_languages', '');
        if (!empty($custom_languages)) {
            // Handle both old format (string) and new format (array)
            if (is_string($custom_languages)) {
                // Convert old format
                $custom_lang_array = array();
                $lines = explode("\n", $custom_languages);
                
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    
                    if (strpos($line, ':') !== false) {
                        list($code, $name) = explode(':', $line, 2);
                        $code = trim($code);
                        $name = trim($name);
                        
                        if (!empty($code) && !empty($name)) {
                            $custom_lang_array[$code] = $name;
                        }
                    }
                }
                
                if (!empty($custom_lang_array)) {
                    return $custom_lang_array;
                }
            } else if (is_array($custom_languages)) {
                // Handle new array format
                $custom_lang_array = array();
                
                foreach ($custom_languages as $language_config) {
                    if (isset($language_config['language']) && !empty($language_config['language'])) {
                        $code = $language_config['language'];
                        $variant = isset($language_config['variant']) ? $language_config['variant'] : '';
                        
                        // Use variant if specified, otherwise use base language
                        $final_code = !empty($variant) ? $variant : $code;
                        
                        // Get the language name from our comprehensive list
                        $all_languages = $this->get_all_languages_with_variants();
                        if (isset($all_languages[$code])) {
                            $name = $all_languages[$code]['name'];
                            
                            // If variant is selected, find variant name
                            if (!empty($variant) && isset($all_languages[$code]['variants'])) {
                                foreach ($all_languages[$code]['variants'] as $variant_info) {
                                    if ($variant_info['code'] === $variant) {
                                        $name = $variant_info['name'];
                                        break;
                                    }
                                }
                            }
                            
                            $custom_lang_array[$final_code] = $name;
                        }
                    }
                }
                
                if (!empty($custom_lang_array)) {
                    return $custom_lang_array;
                }
            }
        }

        // Fallback to default languages
        $default_languages = array(
            'en' => 'English',
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese',
            'ru' => 'Russian',
            'zh' => 'Chinese',
            'ja' => 'Japanese',
            'ko' => 'Korean'
        );

        return $default_languages;
    }

    /**
     * Render the translation logs page
     */
    public function render_logs_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Handle actions
        if (isset($_POST['action'])) {
            // Verify nonce for security
            if (!isset($_POST['cgt_logs_nonce']) || !wp_verify_nonce($_POST['cgt_logs_nonce'], 'cgt_logs_action')) {
                echo '<div class="notice notice-error"><p>Security check failed. Please try again.</p></div>';
                return;
            }
            
            switch ($_POST['action']) {
                case 'clear_logs':
                    $this->clear_translation_logs();
                    echo '<div class="notice notice-success"><p>Translation logs cleared successfully!</p></div>';
                    break;
                case 'export_logs':
                    $this->export_translation_logs();
                    return;
            }
        }

        // Get current logs
        $log_entries = $this->get_translation_logs();
        $system_info = $this->get_system_info();
        
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Translation Logs', 'cgt-translate'); ?></h1>
            
            <div class="cgt-logs-container">
                <!-- Top Row: System Information and Performance Stats (50% each) -->
                <div style="display: flex; gap: 20px; margin-bottom: 20px;">
                    <div class="card" style="flex: 1; max-width: none;">
                        <h2>System Information</h2>
                        <table class="fixed widefat striped">
                            <tbody>
                                <?php foreach ($system_info as $key => $value): ?>
                                <tr>
                                    <td style="width: 200px;"><strong><?php echo esc_html($key); ?></strong></td>
                                    <td><?php echo esc_html($value); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="card" style="flex: 1; max-width: none;">
                        <h2>Translation Performance</h2>
                        <?php $stats = $this->get_translation_stats($log_entries); ?>
                        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin: 20px 0;">
                            <div class="cgt-stat-box">
                                <h3>Total Translations</h3>
                                <div class="cgt-stat-number"><?php echo esc_html($stats['total_translations']); ?></div>
                            </div>
                            <div class="cgt-stat-box">
                                <h3>Parallel Requests</h3>
                                <div class="cgt-stat-number"><?php echo esc_html($stats['parallel_requests']); ?></div>
                            </div>
                            <div class="cgt-stat-box">
                                <h3>Average Time</h3>
                                <div class="cgt-stat-number"><?php echo esc_html($stats['avg_time']); ?>s</div>
                            </div>
                            <div class="cgt-stat-box">
                                <h3>Errors</h3>
                                <div class="cgt-stat-number cgt-error"><?php echo esc_html($stats['errors']); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Log Entries (Full Width) -->
                <div class="card" style="max-width: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h2 style="margin: 0;">Recent Log Entries (Last 200)</h2>
                        
                        <!-- Log Actions -->
                        <div class="cgt-log-actions">
                            <form method="post" style="display: inline-block; margin-right: 10px;">
                                <?php wp_nonce_field('cgt_logs_action', 'cgt_logs_nonce'); ?>
                                <input type="hidden" name="action" value="clear_logs">
                                <button type="submit" class="button button-secondary" 
                                        onclick="return confirm('Are you sure you want to clear all logs?')">
                                    Clear All Logs
                                </button>
                            </form>
                            
                            <form method="post" style="display: inline-block; margin-right: 10px;">
                                <?php wp_nonce_field('cgt_logs_action', 'cgt_logs_nonce'); ?>
                                <input type="hidden" name="action" value="export_logs">
                                <button type="submit" class="button button-secondary">
                                    Export Logs
                                </button>
                            </form>
                            
                            <button type="button" class="button button-primary" id="refresh-logs">
                                Refresh
                            </button>
                        </div>
                    </div>
                    
                    <!-- Log Filters -->
                    <div class="cgt-log-filters" style="margin: 20px 0; padding: 15px; background: #f1f1f1; border-radius: 4px;">
                        <label for="log-level-filter">Filter by Level:</label>
                        <select id="log-level-filter" style="margin-right: 15px;">
                            <option value="">All Levels</option>
                            <option value="INFO">INFO</option>
                            <option value="WARNING">WARNING</option>
                            <option value="ERROR">ERROR</option>
                        </select>
                        
                        <label for="log-search">Search:</label>
                        <input type="text" id="log-search" placeholder="Search logs..." style="width: 200px;">
                    </div>

                    <div class="cgt-log-entries" style="max-height: 600px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">
                        <?php if (empty($log_entries)): ?>
                        <p style="text-align: center; color: #666; font-style: italic;">No log entries found. Start translating to see logs here.</p>
                        <?php else: ?>
                        <?php foreach ($log_entries as $entry): ?>
                        <div class="cgt-log-entry cgt-log-<?php echo esc_attr(strtolower($entry['level'])); ?>" 
                             style="margin-bottom: 10px; padding: 10px; border-left: 4px solid #ddd; background: #f9f9f9;">
                            <div class="cgt-log-header" style="font-size: 12px; color: #666; margin-bottom: 5px;">
                                <span class="cgt-log-time"><?php echo esc_html($entry['timestamp']); ?></span>
                                <span class="cgt-log-level cgt-level-<?php echo esc_attr(strtolower($entry['level'])); ?>" 
                                      style="margin-left: 10px; padding: 2px 6px; border-radius: 3px; font-weight: bold;">
                                    <?php echo esc_html($entry['level']); ?>
                                </span>
                            </div>
                            <div class="cgt-log-message" style="font-family: monospace; font-size: 13px; line-height: 1.4;">
                                <?php echo esc_html($entry['message']); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <style>
        .cgt-stat-box {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .cgt-stat-box h3 {
            margin: 0 0 8px 0;
            font-size: 13px;
            color: #666;
            text-transform: uppercase;
            font-weight: 600;
        }
        .cgt-stat-number {
            font-size: 20px;
            font-weight: bold;
            color: #0073aa;
        }
        .cgt-stat-number.cgt-error {
            color: #d63638;
        }
        
        .cgt-log-info { border-left-color: #0073aa !important; }
        .cgt-log-warning { border-left-color: #dba617 !important; }
        .cgt-log-error { border-left-color: #d63638 !important; }
        
        .cgt-level-info { background: #0073aa; color: white; }
        .cgt-level-warning { background: #dba617; color: white; }
        .cgt-level-error { background: #d63638; color: white; }
        
        .cgt-log-entry.hidden { display: none; }
        
        .cgt-log-actions {
            white-space: nowrap;
        }
        
        /* Responsive design */
        @media (max-width: 1200px) {
            .cgt-logs-container > div:first-child {
                flex-direction: column !important;
            }
            .cgt-logs-container > div:first-child .card {
                flex: none !important;
            }
        }
        
        @media (max-width: 768px) {
            .cgt-log-actions {
                margin-top: 15px;
            }
            .cgt-log-actions .button {
                margin-bottom: 5px;
                font-size: 12px;
                padding: 4px 8px;
            }
            .cgt-stat-box {
                padding: 10px;
            }
            .cgt-stat-number {
                font-size: 18px;
            }
        }

        /* Tab Navigation Styles */
        .cgt-tab-navigation {
            margin: 15px 0;
            border-bottom: 1px solid #ccd0d4;
        }
        .cgt-tab-navigation .nav-tab {
            padding: 8px 16px;
            margin-bottom: -1px;
            text-decoration: none;
            color: #0073aa;
            background: #f1f1f1;
            border: 1px solid #ccd0d4;
            border-bottom: none;
            border-radius: 4px 4px 0 0;
            display: inline-block;
        }
        .cgt-tab-navigation .nav-tab:hover {
            background: #e6e6e6;
            color: #005a87;
        }
        .cgt-tab-navigation .nav-tab-active {
            background: #fff;
            color: #0073aa;
            border-bottom: 1px solid #fff;
        }
        .cgt-tab-navigation .nav-tab-active:hover {
            background: #fff;
        }

        /* Translation Column Styles */
        .cgt-translation-status {
            display: inline-block;
        }
        .cgt-translation-status.translated {
            color: #46b450;
        }
        .cgt-translation-status.not-translated {
            color: #dc3232;
        }
        .cgt-original-link {
            color: #666;
            text-decoration: none;
            font-size: 12px;
        }
        .cgt-original-link:hover {
            color: #0073aa;
        }
        .cgt-original-link .dashicons {
            font-size: 12px;
            width: 12px;
            height: 12px;
        }
        </style>

        <script>
        jQuery(document).ready(function($) {
            // Log filtering
            $('#log-level-filter, #log-search').on('change keyup', function() {
                const levelFilter = $('#log-level-filter').val().toLowerCase();
                const searchFilter = $('#log-search').val().toLowerCase();
                
                $('.cgt-log-entry').each(function() {
                    const entry = $(this);
                    const level = entry.find('.cgt-log-level').text().toLowerCase();
                    const message = entry.find('.cgt-log-message').text().toLowerCase();
                    
                    const levelMatch = !levelFilter || level.includes(levelFilter);
                    const searchMatch = !searchFilter || message.includes(searchFilter);
                    
                    if (levelMatch && searchMatch) {
                        entry.removeClass('hidden');
                    } else {
                        entry.addClass('hidden');
                    }
                });
            });
            
            // Refresh logs
            $('#refresh-logs').click(function() {
                location.reload();
            });
        });
        </script>
        <?php
    }

    /**
     * Get translation logs from plugin-specific log file and WordPress error log
     */
    private function get_translation_logs() {
        $log_entries = array();
        
        // Plugin-specific log file (highest priority)
        $plugin_log = plugin_dir_path(dirname(__FILE__)) . 'logs/cgt-translation.log';
        
        $log_file = null;
        $log_source = '';
        
        // Check plugin-specific log file first
        if (file_exists($plugin_log) && is_readable($plugin_log) && filesize($plugin_log) > 0) {
            $log_file = $plugin_log;
            $log_source = 'Plugin-specific log file';
        } else {
            // Fallback to WordPress debug log and other sources
            $fallback_logs = array(
                WP_CONTENT_DIR . '/debug.log',
                ABSPATH . 'wp-content/debug.log',
                ini_get('error_log'),
                '/Users/bogdanzaharchyshyn/Local Sites/clixsy/kogan-disalvo.local/logs/php/error.log', // Local development
                '/var/log/php_errors.log',
                '/var/log/apache2/error.log'
            );
            
            foreach ($fallback_logs as $potential_log) {
                if ($potential_log && file_exists($potential_log) && is_readable($potential_log)) {
                    $log_file = $potential_log;
                    $log_source = 'WordPress debug log (fallback)';
                    break;
                }
            }
        }
        
        if (!$log_file || !file_exists($log_file) || !is_readable($log_file)) {
            return array(
                array(
                    'timestamp' => date('Y-m-d H:i:s'),
                    'level' => 'WARNING',
                    'message' => 'No readable log file found. Plugin-specific log: ' . ($plugin_log ?: 'null') . 
                                 (file_exists($plugin_log) ? ' (exists but empty)' : ' (does not exist)')
                ),
                array(
                    'timestamp' => date('Y-m-d H:i:s'),
                    'level' => 'INFO',
                    'message' => 'Perform a translation to generate logs, or ensure WordPress debug logging is enabled'
                )
            );
        }
        
        // Add a diagnostic entry showing which log file we're reading
        $diagnostic_entry = array(
            'timestamp' => date('Y-m-d H:i:s'),
            'level' => 'INFO',
            'message' => 'Reading from: ' . $log_source . ' (' . basename($log_file) . ') - Size: ' . number_format(filesize($log_file)) . ' bytes'
        );
        
        // Read the last 1000 lines of the log file
        $lines = $this->read_log_file_lines($log_file, 1000);
        
        // If we're reading from plugin-specific log, all entries are relevant
        // If we're reading from debug log, filter for CGT entries
        $is_plugin_log = ($log_file === $plugin_log);
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            if ($is_plugin_log) {
                // Plugin-specific log - all entries are relevant
                $entry = $this->parse_log_line($line);
                if ($entry) {
                    $log_entries[] = $entry;
                }
            } else {
                // Debug log - filter for CGT entries
                if (strpos($line, 'CGT') !== false || 
                    strpos($line, 'ChatGPT') !== false || 
                    strpos($line, 'translate') !== false ||
                    strpos($line, 'parallel') !== false ||
                    strpos($line, 'cgt_') !== false) {
                    $entry = $this->parse_log_line($line);
                    if ($entry) {
                        $log_entries[] = $entry;
                    }
                }
            }
        }
        
        // Add diagnostic entry and return most recent first, limit to 200
        $log_entries[] = $diagnostic_entry;
        return array_slice(array_reverse($log_entries), 0, 200);
    }

    /**
     * Parse a log line into structured data
     */
    private function parse_log_line($line) {
        // Match different log formats
        $patterns = array(
            '/\[([^\]]+)\] CGT-([A-Z]+):\s*(.+)/',     // [timestamp] CGT-LEVEL: message (our format)
            '/\[([^\]]+)\] (.+?)CGT[^:]*:\s*(.+)/',    // [timestamp] prefix CGT: message  
            '/\[([^\]]+)\] (.+)/',                      // [timestamp] message
            '/(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) (.+)/' // timestamp message
        );
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line, $matches)) {
                $timestamp = isset($matches[1]) ? $matches[1] : date('Y-m-d H:i:s');
                
                // Handle our CGT format specifically
                if (isset($matches[3]) && isset($matches[2]) && strlen($matches[2]) <= 10) {
                    // This is our CGT-LEVEL format
                    $level = $matches[2];
                    $message = $matches[3];
                } else {
                    // Other formats
                    $message = isset($matches[3]) ? $matches[3] : (isset($matches[2]) ? $matches[2] : '');
                    
                    // Determine log level from message content
                    $level = 'INFO';
                    if (stripos($message, 'error') !== false || stripos($message, 'failed') !== false) {
                        $level = 'ERROR';
                    } elseif (stripos($message, 'warning') !== false || stripos($message, 'timeout') !== false) {
                        $level = 'WARNING';
                    }
                }
                
                return array(
                    'timestamp' => $timestamp,
                    'level' => $level,
                    'message' => trim($message)
                );
            }
        }
        
        return null;
    }

    /**
     * Read last N lines from a file efficiently
     */
    private function tail_log_file($file, $lines = 100) {
        $handle = fopen($file, 'r');
        if (!$handle) {
            return array();
        }
        
        $line_count = 0;
        $pos = -2;
        $beginning = false;
        $text = array();
        
        while ($line_count < $lines) {
            if (fseek($handle, $pos, SEEK_END) == -1) {
                $beginning = true;
                break;
            }
            
            $char = fgetc($handle);
            if ($char == "\n") {
                $line_count++;
            }
            $pos--;
        }
        
        if (!$beginning) {
            fgetc($handle);
        }
        
        while (!feof($handle)) {
            $text[] = fgets($handle);
        }
        
        fclose($handle);
        return $text;
    }

    /**
     * Read lines from log file (simpler and more reliable method)
     */
    private function read_log_file_lines($file, $max_lines = 1000) {
        if (!file_exists($file) || !is_readable($file)) {
            return array();
        }
        
        // Read entire file and split into lines
        $content = file_get_contents($file);
        if ($content === false) {
            return array();
        }
        
        $lines = explode("\n", $content);
        
        // Remove empty lines and get the last N lines
        $lines = array_filter($lines, function($line) {
            return !empty(trim($line));
        });
        
        // Return the last N lines (most recent)
        return array_slice($lines, -$max_lines);
    }

    /**
     * Get the plugin version dynamically from the main plugin file
     */
    private function get_plugin_version() {
        $plugin_file = plugin_dir_path(dirname(__FILE__)) . 'chatgpt-translate.php';
        
        if (!file_exists($plugin_file)) {
            return 'Unknown';
        }
        
        // Get plugin data using WordPress function
        if (!function_exists('get_plugin_data')) {
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }
        
        $plugin_data = get_plugin_data($plugin_file);
        return $plugin_data['Version'] ?? 'Unknown';
    }

    /**
     * Get post language display with emoji flag
     */
    private function get_post_language_display($post_id) {
        // Language flags mapping
        $language_flags = array(
            'en' => '🇺🇸 English',
            'es' => '🇪🇸 Spanish', 
            'fr' => '🇫🇷 French',
            'de' => '🇩🇪 German',
            'it' => '🇮🇹 Italian',
            'pt' => '🇵🇹 Portuguese',
            'ru' => '🇷🇺 Russian',
            'zh' => '🇨🇳 Chinese',
            'ja' => '🇯🇵 Japanese',
            'ko' => '🇰🇷 Korean',
            'ar' => '🇸🇦 Arabic',
            'hi' => '🇮🇳 Hindi',
            'nl' => '🇳🇱 Dutch',
            'sv' => '🇸🇪 Swedish',
            'da' => '🇩🇰 Danish',
            'no' => '🇳🇴 Norwegian',
            'fi' => '🇫🇮 Finnish',
            'pl' => '🇵🇱 Polish',
            'tr' => '🇹🇷 Turkish',
            'he' => '🇮🇱 Hebrew'
        );

        // Try to get language from Polylang if available
        $language = '';
        if (function_exists('pll_get_post_language')) {
            $language = pll_get_post_language($post_id);
        }
        
        // Fallback to meta fields
        if (empty($language)) {
            $language = get_post_meta($post_id, '_cgt_current_language', true);
        }
        
        // Final fallback to English
        if (empty($language)) {
            $language = 'en';
        }
        
        // Return flag with language name or just language code if not found
        return isset($language_flags[$language]) ? $language_flags[$language] : $language;
    }

    /**
     * Get system information for diagnostics
     */
    private function get_system_info() {
        return array(
            'WordPress Version' => get_bloginfo('version'),
            'PHP Version' => PHP_VERSION,
            'Plugin Version' => $this->get_plugin_version(),
            'cURL Available' => function_exists('curl_init') ? 'Yes' : 'No',
            'cURL Multi Available' => function_exists('curl_multi_init') ? 'Yes' : 'No',
            'Memory Limit' => ini_get('memory_limit'),
            'Max Execution Time' => ini_get('max_execution_time') . 's',
            'Parallel Processing' => get_option('cgt_force_parallel_processing', false) ? 'Forced ON' : 'Auto',
            'Server Time' => date('Y-m-d H:i:s T'),
            'WordPress Debug' => defined('WP_DEBUG') && WP_DEBUG ? 'Enabled' : 'Disabled'
        );
    }

    /**
     * Get translation statistics from log entries
     */
    private function get_translation_stats($log_entries) {
        $stats = array(
            'total_translations' => 0,
            'parallel_requests' => 0,
            'errors' => 0,
            'total_time' => 0,
            'time_count' => 0
        );
        
        foreach ($log_entries as $entry) {
            $message = $entry['message'];
            
            if (stripos($message, 'translation successful') !== false) {
                $stats['total_translations']++;
            }
            
            if (stripos($message, 'parallel') !== false) {
                $stats['parallel_requests']++;
            }
            
            if ($entry['level'] === 'ERROR') {
                $stats['errors']++;
            }
            
            // Extract timing information - handle multiple timing formats
            if (preg_match('/(?:completed in|took)\s+(\d+\.\d+)\s*seconds?/i', $message, $matches)) {
                $stats['total_time'] += floatval($matches[1]);
                $stats['time_count']++;
            }
        }
        
        $stats['avg_time'] = $stats['time_count'] > 0 ? 
            number_format($stats['total_time'] / $stats['time_count'], 2) : '0.00';
        
        return $stats;
    }

    /**
     * Clear translation logs
     */
    private function clear_translation_logs() {
        // Clear plugin-specific log file first
        $plugin_log = plugin_dir_path(dirname(__FILE__)) . 'logs/cgt-translation.log';
        if (file_exists($plugin_log) && is_writable($plugin_log)) {
            file_put_contents($plugin_log, ''); // Clear the file
            cgt_log('Translation logs cleared by user', 'INFO');
            return;
        }
        
        // Fallback: try to clear CGT entries from WordPress debug log
        $debug_log = WP_CONTENT_DIR . '/debug.log';
        if (file_exists($debug_log) && is_writable($debug_log)) {
            $log_content = file_get_contents($debug_log);
            $lines = explode("\n", $log_content);
            $filtered_lines = array();
            
            foreach ($lines as $line) {
                // Keep lines that don't contain CGT- prefix
                if (strpos($line, 'CGT-') === false) {
                    $filtered_lines[] = $line;
                }
            }
            
            file_put_contents($debug_log, implode("\n", $filtered_lines));
        }
        
        update_option('cgt_logs_cleared', current_time('mysql'));
    }

    /**
     * Export translation logs as CSV
     */
    private function export_translation_logs() {
        // Clean any output buffers to prevent HTML interference
        if (ob_get_length()) {
            ob_clean();
        }
        
        $log_entries = $this->get_translation_logs();
        
        $filename = 'cgt-translation-logs-' . date('Y-m-d-H-i-s') . '.csv';
        
        // Set proper headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Create file pointer connected to the output stream
        $output = fopen('php://output', 'w');
        
        // Add BOM for proper UTF-8 encoding in Excel
        fwrite($output, "\xEF\xBB\xBF");
        
        // CSV headers
        fputcsv($output, array('Timestamp', 'Level', 'Message'));
        
        // CSV data
        if (!empty($log_entries)) {
            foreach ($log_entries as $entry) {
                fputcsv($output, array(
                    $entry['timestamp'] ?? '',
                    $entry['level'] ?? '',
                    $entry['message'] ?? ''
                ));
            }
        } else {
            // Add a row indicating no logs found
            fputcsv($output, array(date('Y-m-d H:i:s'), 'INFO', 'No translation logs found'));
        }
        
        fclose($output);
        
        // Ensure we exit cleanly without any additional output
        wp_die();
    }
    
    /**
     * Render the string translation page
     */
    public function render_string_translation_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Initialize string settings if not already loaded
        if (!class_exists('CGT_String_Settings')) {
            require_once plugin_dir_path(__FILE__) . 'class-cgt-string-settings.php';
        }
        
        $string_settings = CGT_String_Settings::get_instance();
        $string_settings->render_string_translation_page();
    }

    /**
     * Render the shortcodes page
     */
    public function render_shortcodes_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Handle form submission
        if (isset($_POST['cgt_save_button_styles']) && wp_verify_nonce($_POST['cgt_shortcode_nonce'], 'cgt_shortcode_settings')) {
            $this->save_button_style_settings($_POST);
            echo '<div class="notice notice-success"><p>' . __('Button style settings saved successfully!', 'cgt-translate') . '</p></div>';
        }

        $current_settings = get_option('cgt_shortcode_button_styles', array());
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <div class="cgt-shortcodes-container">
                <!-- Usage Section -->
                <div class="cgt-shortcode-section">
                    <h2><?php _e('Language Toggle Shortcode', 'cgt-translate'); ?></h2>
                    <p><?php _e('Use this shortcode to display a button that links to the translated version of the current page (if it exists).', 'cgt-translate'); ?></p>
                    
                    <div class="cgt-shortcode-example">
                        <h3><?php _e('Shortcode Usage', 'cgt-translate'); ?></h3>
                        <code>[cgt_language_toggle]</code>
                        <p class="description">
                            <?php _e('This shortcode will automatically detect if the current page has a translated version and display a CTA button to switch languages.', 'cgt-translate'); ?>
                        </p>
                    </div>

                    <div class="cgt-shortcode-features">
                        <h3><?php _e('Features', 'cgt-translate'); ?></h3>
                        <ul>
                            <li><?php _e('Automatically detects translated page relationships', 'cgt-translate'); ?></li>
                            <li><?php _e('Uses existing translation meta data (_cgt_translations, _cgt_original_post_id)', 'cgt-translate'); ?></li>
                            <li><?php _e('Button labels are translatable via String Translation system', 'cgt-translate'); ?></li>
                            <li><?php _e('Fully customizable button styling', 'cgt-translate'); ?></li>
                            <li><?php _e('Mobile responsive design', 'cgt-translate'); ?></li>
                            <li><?php _e('Only displays when translated version exists', 'cgt-translate'); ?></li>
                        </ul>
                    </div>
                </div>

                <!-- Live Preview Section -->
                <div class="cgt-shortcode-section">
                    <h2><?php _e('Live Preview', 'cgt-translate'); ?></h2>
                    <p><?php _e('Preview how your buttons will look with current settings:', 'cgt-translate'); ?></p>
                    <div class="cgt-language-button-preview" id="cgt-live-preview">
                        <div class="cgt-language-toggle" id="preview-container" style="text-align: <?php echo esc_attr($current_settings['container_alignment'] ?? 'center'); ?>; margin: <?php echo esc_attr($current_settings['container_margin'] ?? 20); ?>px 0;">
                            <a href="#" class="cgt-language-button cgt-to-spanish" id="preview-spanish" style="<?php echo $this->get_preview_button_styles($current_settings, 'spanish'); ?>">
                                <?php echo esc_html(str_replace('[Language]', 'Spanish', get_option('cgt_shortcode_default_label', 'View in [Language]'))); ?>
                            </a>
                            <span style="margin: 0 20px; color: #666;"><?php _e('or', 'cgt-translate'); ?></span>
                            <a href="#" class="cgt-language-button cgt-to-english" id="preview-english" style="<?php echo $this->get_preview_button_styles($current_settings, 'english'); ?>">
                                <?php echo esc_html(str_replace('[Language]', 'English', get_option('cgt_shortcode_default_label', 'View in [Language]'))); ?>
                            </a>
                        </div>
                    </div>
                    <p class="description" style="text-align: center; margin-top: 10px; font-style: italic;">
                        <?php _e('Changes to the settings below will be reflected here in real-time.', 'cgt-translate'); ?>
                    </p>
                </div>

                <!-- Button Style Configuration -->
                <div class="cgt-shortcode-section">
                    <h2><?php _e('Button Style Configuration', 'cgt-translate'); ?></h2>
                    <p><?php _e('Customize the appearance of your language toggle buttons. Changes are reflected in the preview above.', 'cgt-translate'); ?></p>

                    <form method="post" action="" id="cgt-style-form">
                        <?php wp_nonce_field('cgt_shortcode_settings', 'cgt_shortcode_nonce'); ?>
                            
                            <div class="cgt-style-sections">
                                <!-- Container Settings -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Container Settings', 'cgt-translate'); ?></h3>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Container Alignment', 'cgt-translate'); ?></th>
                                            <td>
                                                <select name="cgt_button_styles[container_alignment]">
                                                    <option value="left" <?php selected($current_settings['container_alignment'] ?? 'center', 'left'); ?>><?php _e('Left', 'cgt-translate'); ?></option>
                                                    <option value="center" <?php selected($current_settings['container_alignment'] ?? 'center', 'center'); ?>><?php _e('Center', 'cgt-translate'); ?></option>
                                                    <option value="right" <?php selected($current_settings['container_alignment'] ?? 'center', 'right'); ?>><?php _e('Right', 'cgt-translate'); ?></option>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Container Margin (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[container_margin]" 
                                                       value="<?php echo esc_attr($current_settings['container_margin'] ?? 20); ?>" 
                                                       min="0" max="100" />
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Button Spacing -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Button Spacing', 'cgt-translate'); ?></h3>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Vertical Padding (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_padding_vertical]" 
                                                       value="<?php echo esc_attr($current_settings['button_padding_vertical'] ?? 14); ?>" 
                                                       min="0" max="50" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Horizontal Padding (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_padding_horizontal]" 
                                                       value="<?php echo esc_attr($current_settings['button_padding_horizontal'] ?? 28); ?>" 
                                                       min="0" max="100" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Button Margin (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_margin]" 
                                                       value="<?php echo esc_attr($current_settings['button_margin'] ?? 5); ?>" 
                                                       min="0" max="50" />
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Button Appearance -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Button Appearance', 'cgt-translate'); ?></h3>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Font Size (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_font_size]" 
                                                       value="<?php echo esc_attr($current_settings['button_font_size'] ?? 16); ?>" 
                                                       min="10" max="30" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Font Weight', 'cgt-translate'); ?></th>
                                            <td>
                                                <select name="cgt_button_styles[button_font_weight]">
                                                    <option value="normal" <?php selected($current_settings['button_font_weight'] ?? 'bold', 'normal'); ?>><?php _e('Normal', 'cgt-translate'); ?></option>
                                                    <option value="bold" <?php selected($current_settings['button_font_weight'] ?? 'bold', 'bold'); ?>><?php _e('Bold', 'cgt-translate'); ?></option>
                                                    <option value="600" <?php selected($current_settings['button_font_weight'] ?? 'bold', '600'); ?>><?php _e('Semi Bold', 'cgt-translate'); ?></option>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Border Radius (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_border_radius]" 
                                                       value="<?php echo esc_attr($current_settings['button_border_radius'] ?? 8); ?>" 
                                                       min="0" max="50" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Border Width (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[button_border_width]" 
                                                       value="<?php echo esc_attr($current_settings['button_border_width'] ?? 0); ?>" 
                                                       min="0" max="10" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Border Color', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[button_border_color]" 
                                                       value="<?php echo esc_attr($current_settings['button_border_color'] ?? '#cccccc'); ?>" />
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Color Settings -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Button Colors', 'cgt-translate'); ?></h3>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Text Color', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[button_text_color]" 
                                                       value="<?php echo esc_attr($current_settings['button_text_color'] ?? '#ffffff'); ?>" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('English Button Background', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[english_button_bg]" 
                                                       value="<?php echo esc_attr($current_settings['english_button_bg'] ?? '#0073aa'); ?>" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('English Button Hover', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[english_button_bg_hover]" 
                                                       value="<?php echo esc_attr($current_settings['english_button_bg_hover'] ?? '#005a87'); ?>" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Spanish Button Background', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[spanish_button_bg]" 
                                                       value="<?php echo esc_attr($current_settings['spanish_button_bg'] ?? '#d63638'); ?>" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Spanish Button Hover', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="color" name="cgt_button_styles[spanish_button_bg_hover]" 
                                                       value="<?php echo esc_attr($current_settings['spanish_button_bg_hover'] ?? '#b32629'); ?>" />
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Mobile Settings -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Mobile Responsive Settings', 'cgt-translate'); ?></h3>
                                    <p class="description"><?php _e('These settings apply on screens smaller than 768px width.', 'cgt-translate'); ?></p>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Mobile Font Size (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[mobile_font_size]" 
                                                       value="<?php echo esc_attr($current_settings['mobile_font_size'] ?? 14); ?>" 
                                                       min="10" max="24" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Mobile Vertical Padding (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[mobile_padding_vertical]" 
                                                       value="<?php echo esc_attr($current_settings['mobile_padding_vertical'] ?? 12); ?>" 
                                                       min="0" max="30" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Mobile Horizontal Padding (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[mobile_padding_horizontal]" 
                                                       value="<?php echo esc_attr($current_settings['mobile_padding_horizontal'] ?? 24); ?>" 
                                                       min="0" max="60" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Mobile Margin (px)', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="number" name="cgt_button_styles[mobile_margin]" 
                                                       value="<?php echo esc_attr($current_settings['mobile_margin'] ?? 3); ?>" 
                                                       min="0" max="20" />
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Button Labels -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Button Labels', 'cgt-translate'); ?></h3>
                                    <p class="description"><?php _e('Configure the default button text. Use String Translation to create translated versions.', 'cgt-translate'); ?></p>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Default Button Text', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="text" name="cgt_shortcode_label" 
                                                       value="<?php echo esc_attr(get_option('cgt_shortcode_default_label', 'View in [Language]')); ?>" 
                                                       class="regular-text" placeholder="View in [Language]" />
                                                <p class="description"><?php _e('Default text for language toggle buttons. Use [Language] as placeholder for the target language name. You can translate this string via String Translation to show different text based on the current page language.', 'cgt-translate'); ?></p>
                                            </td>
                                        </tr>
                                    </table>
                                </div>

                                <!-- Custom CSS and Classes -->
                                <div class="cgt-style-group">
                                    <h3><?php _e('Custom Styling', 'cgt-translate'); ?></h3>
                                    <p class="description"><?php _e('Advanced customization options for developers.', 'cgt-translate'); ?></p>
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Custom CSS Class', 'cgt-translate'); ?></th>
                                            <td>
                                                <input type="text" name="cgt_custom_class" 
                                                       value="<?php echo esc_attr(get_option('cgt_shortcode_custom_class', '')); ?>" 
                                                       placeholder="my-custom-button-class"
                                                       class="regular-text" />
                                                <p class="description"><?php _e('Additional CSS class to add to all language toggle buttons.', 'cgt-translate'); ?></p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Custom CSS', 'cgt-translate'); ?></th>
                                            <td>
                                                <textarea name="cgt_custom_css" rows="10" cols="50" class="large-text code"
                                                          placeholder="/* Your custom CSS here */
.cgt-language-button {
    /* Custom styles */
}"><?php echo esc_textarea(get_option('cgt_shortcode_custom_css', '')); ?></textarea>
                                                <p class="description">
                                                    <?php _e('Custom CSS that will be added to the page when the shortcode is used. Use this for advanced styling that cannot be achieved with the settings above.', 'cgt-translate'); ?><br>
                                                    <strong><?php _e('Tip:', 'cgt-translate'); ?></strong> <?php _e('You can target the custom class field above using CSS selectors like', 'cgt-translate'); ?> <code>.your-custom-class { color: red !important; }</code>
                                                </p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Load Styles Globally', 'cgt-translate'); ?></th>
                                            <td>
                                                <label>
                                                    <input type="checkbox" name="cgt_load_styles_globally" value="1" 
                                                           <?php checked(get_option('cgt_shortcode_load_globally', true)); ?> />
                                                    <?php _e('Load shortcode styles on all pages', 'cgt-translate'); ?>
                                                </label>
                                                <p class="description"><?php _e('When enabled, shortcode styles will be loaded on all frontend pages. When disabled, styles will only load on pages that contain the shortcode (recommended for performance).', 'cgt-translate'); ?></p>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </div>

                            <p class="submit">
                                <input type="submit" name="cgt_save_button_styles" class="button-primary" 
                                       value="<?php esc_attr_e('Save Button Styles', 'cgt-translate'); ?>" />
                            </p>
                        </form>
                    </div>
                </div>
            </div>

            <style>
                .cgt-shortcodes-container {
                    max-width: 1000px;
                    margin: 20px 0;
                }
                .cgt-shortcode-section {
                    background: #fff;
                    border: 1px solid #ccd0d4;
                    border-radius: 4px;
                    padding: 20px;
                    margin-bottom: 20px;
                }
                .cgt-shortcode-example {
                    background: #f8f9fa;
                    border: 1px solid #e1e5e9;
                    border-radius: 4px;
                    padding: 15px;
                    margin: 15px 0;
                }
                .cgt-shortcode-example code {
                    background: #f1f3f4;
                    padding: 8px 12px;
                    border-radius: 4px;
                    font-size: 14px;
                    display: inline-block;
                    margin: 10px 0;
                }
                .cgt-shortcode-preview {
                    margin: 20px 0;
                    padding: 15px;
                    background: #f9f9f9;
                    border-radius: 4px;
                }
                .cgt-language-button-preview {
                    margin: 15px 0;
                    padding: 20px;
                    background: #f8f9fa;
                    border: 1px solid #e1e5e9;
                    border-radius: 8px;
                    min-height: 80px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                #cgt-live-preview .cgt-language-toggle {
                    margin: 0;
                }
                #cgt-live-preview .cgt-language-button {
                    display: inline-block;
                    text-decoration: none;
                    cursor: pointer;
                    transition: all 0.3s ease;
                }
                #cgt-live-preview .cgt-language-button:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 4px 8px rgba(0,0,0,0.15) !important;
                }
                .cgt-live-preview-label {
                    text-align: center;
                    margin-bottom: 10px;
                    font-weight: 600;
                    color: #555;
                }
                .cgt-shortcode-features ul {
                    list-style-type: disc;
                    margin-left: 20px;
                }
                .cgt-shortcode-features li {
                    margin: 8px 0;
                }
                .cgt-style-group {
                    background: #f9f9f9;
                    border: 1px solid #ddd;
                    border-radius: 4px;
                    padding: 20px;
                    margin: 20px 0;
                }
                .cgt-style-group h3 {
                    margin-top: 0;
                    color: #23282d;
                }
                .cgt-style-sections {
                    margin: 20px 0;
                }
                .form-table th {
                    width: 200px;
                    font-weight: 600;
                }
                .form-table input[type="number"] {
                    width: 80px;
                }
                .form-table input[type="color"] {
                    width: 50px;
                    height: 30px;
                    border: 1px solid #ddd;
                    border-radius: 3px;
                }
                .form-table select {
                    min-width: 150px;
                }
                .form-table .code {
                    font-family: Consolas, Monaco, monospace;
                    background: #f1f1f1;
                    border: 1px solid #ddd;
                }
                .form-table .regular-text {
                    min-width: 300px;
                }
                .form-table input[type="checkbox"] {
                    margin-right: 8px;
                }
                /* Clearfix for footer overlap prevention */
                .cgt-shortcodes-container::after {
                    content: "";
                    display: table;
                    clear: both;
                }
                .clear {
                    clear: both;
                    height: 20px;
                }
            </style>
            
            <!-- Custom CSS for live preview -->
            <style id="cgt-custom-css-preview">
                <?php 
                $custom_css = get_option('cgt_shortcode_custom_css', '');
                if (!empty($custom_css)) {
                    echo wp_strip_all_tags($custom_css);
                }
                ?>
            </style>
            
            <script>
                jQuery(document).ready(function($) {
                    // Initialize preview with current settings
                    updatePreview();
                    
                    // Update preview on any form field change
                    $('#cgt-style-form input, #cgt-style-form select').on('input change', function() {
                        updatePreview();
                    });
                    
                    // Handle custom CSS changes separately
                    $('textarea[name="cgt_custom_css"]').on('input change', function() {
                        updateCustomCSS();
                    });
                    
                    // Handle custom class changes
                    $('input[name="cgt_custom_class"]').on('input change', function() {
                        updatePreview();
                    });
                    
                    // Handle label changes
                    $('input[name="cgt_shortcode_label"]').on('input change', function() {
                        updateButtonLabels();
                    });
                    
                    function updatePreview() {
                        var settings = getFormSettings();
                        var customClass = $('input[name="cgt_custom_class"]').val();
                        
                        // Update container alignment
                        $('#preview-container').css('text-align', settings.container_alignment);
                        $('#preview-container').css('margin', settings.container_margin + 'px 0');
                        
                        // Update both buttons
                        var baseStyles = {
                            'padding': settings.button_padding_vertical + 'px ' + settings.button_padding_horizontal + 'px',
                            'font-size': settings.button_font_size + 'px',
                            'font-weight': settings.button_font_weight,
                            'border-radius': settings.button_border_radius + 'px',
                            'border': settings.button_border_width + 'px solid ' + settings.button_border_color,
                            'margin': settings.button_margin + 'px',
                            'color': settings.button_text_color,
                            'text-decoration': 'none',
                            'display': 'inline-block',
                            'transition': 'all 0.3s ease',
                            'box-shadow': '0 2px 4px rgba(0,0,0,0.1)'
                        };
                        
                        // Apply base styles to both buttons
                        $('#preview-spanish, #preview-english').css(baseStyles);
                        
                        // Apply language-specific colors
                        $('#preview-spanish').css('background-color', settings.spanish_button_bg);
                        $('#preview-english').css('background-color', settings.english_button_bg);
                        
                        // Remove any previous custom classes and add new one
                        $('#preview-spanish, #preview-english').removeClass(function(index, className) {
                            return (className.match(/\S+/g) || []).filter(function(cls) {
                                return !cls.match(/^(cgt-language-button|cgt-to-spanish|cgt-to-english)$/);
                            }).join(' ');
                        });
                        
                        // Add custom class if specified
                        if (customClass) {
                            $('#preview-spanish, #preview-english').addClass(customClass);
                        }
                        
                        // Add hover effects
                        $('#preview-spanish').off('mouseenter mouseleave').hover(
                            function() { $(this).css('background-color', settings.spanish_button_bg_hover); },
                            function() { $(this).css('background-color', settings.spanish_button_bg); }
                        );
                        
                        $('#preview-english').off('mouseenter mouseleave').hover(
                            function() { $(this).css('background-color', settings.english_button_bg_hover); },
                            function() { $(this).css('background-color', settings.english_button_bg); }
                        );
                    }
                    
                    function updateCustomCSS() {
                        var customCSS = $('textarea[name="cgt_custom_css"]').val();
                        $('#cgt-custom-css-preview').text(customCSS);
                    }
                    
                    function updateButtonLabels() {
                        var labelTemplate = $('input[name="cgt_shortcode_label"]').val() || 'View in [Language]';
                        var spanishLabel = labelTemplate.replace('[Language]', 'Spanish');
                        var englishLabel = labelTemplate.replace('[Language]', 'English');
                        
                        $('#preview-spanish').text(spanishLabel);
                        $('#preview-english').text(englishLabel);
                    }
                    
                    function getFormSettings() {
                        return {
                            container_alignment: $('select[name="cgt_button_styles[container_alignment]"]').val() || 'center',
                            container_margin: parseInt($('input[name="cgt_button_styles[container_margin]"]').val()) || 20,
                            button_padding_vertical: parseInt($('input[name="cgt_button_styles[button_padding_vertical]"]').val()) || 14,
                            button_padding_horizontal: parseInt($('input[name="cgt_button_styles[button_padding_horizontal]"]').val()) || 28,
                            button_margin: parseInt($('input[name="cgt_button_styles[button_margin]"]').val()) || 5,
                            button_font_size: parseInt($('input[name="cgt_button_styles[button_font_size]"]').val()) || 16,
                            button_font_weight: $('select[name="cgt_button_styles[button_font_weight]"]').val() || 'bold',
                            button_border_radius: parseInt($('input[name="cgt_button_styles[button_border_radius]"]').val()) || 8,
                            button_border_width: parseInt($('input[name="cgt_button_styles[button_border_width]"]').val()) || 0,
                            button_border_color: $('input[name="cgt_button_styles[button_border_color]"]').val() || '#cccccc',
                            button_text_color: $('input[name="cgt_button_styles[button_text_color]"]').val() || '#ffffff',
                            spanish_button_bg: $('input[name="cgt_button_styles[spanish_button_bg]"]').val() || '#d63638',
                            spanish_button_bg_hover: $('input[name="cgt_button_styles[spanish_button_bg_hover]"]').val() || '#b32629',
                            english_button_bg: $('input[name="cgt_button_styles[english_button_bg]"]').val() || '#0073aa',
                            english_button_bg_hover: $('input[name="cgt_button_styles[english_button_bg_hover]"]').val() || '#005a87'
                        };
                    }
                });
            </script>
            
            <div class="clear"></div>
        </div>
        <?php
    }

    /**
     * Save button style settings
     */
    private function save_button_style_settings($post_data) {
        if (!isset($post_data['cgt_button_styles']) || !is_array($post_data['cgt_button_styles'])) {
            return;
        }

        $settings = $post_data['cgt_button_styles'];
        $sanitized_settings = array();

        // Sanitize all settings
        $numeric_fields = array(
            'container_margin', 'button_padding_vertical', 'button_padding_horizontal', 
            'button_margin', 'button_font_size', 'button_border_radius', 'button_border_width',
            'mobile_font_size', 'mobile_padding_vertical', 'mobile_padding_horizontal', 'mobile_margin'
        );

        $color_fields = array(
            'button_text_color', 'english_button_bg', 'english_button_bg_hover', 
            'spanish_button_bg', 'spanish_button_bg_hover', 'button_border_color'
        );

        $text_fields = array(
            'container_alignment', 'button_font_weight'
        );

        // Sanitize numeric fields
        foreach ($numeric_fields as $field) {
            if (isset($settings[$field])) {
                $sanitized_settings[$field] = intval($settings[$field]);
            }
        }

        // Sanitize color fields
        foreach ($color_fields as $field) {
            if (isset($settings[$field])) {
                $color = sanitize_hex_color($settings[$field]);
                if ($color) {
                    $sanitized_settings[$field] = $color;
                }
            }
        }

        // Sanitize text fields
        foreach ($text_fields as $field) {
            if (isset($settings[$field])) {
                $sanitized_settings[$field] = sanitize_text_field($settings[$field]);
            }
        }

        // Save to database
        update_option('cgt_shortcode_button_styles', $sanitized_settings);

        // Handle custom class and CSS
        if (isset($post_data['cgt_custom_class'])) {
            update_option('cgt_shortcode_custom_class', sanitize_text_field($post_data['cgt_custom_class']));
        }

        if (isset($post_data['cgt_custom_css'])) {
            // Allow CSS but strip dangerous content
            $custom_css = wp_strip_all_tags($post_data['cgt_custom_css']);
            update_option('cgt_shortcode_custom_css', $custom_css);
        }

        // Handle global loading option
        $load_globally = isset($post_data['cgt_load_styles_globally']) ? true : false;
        update_option('cgt_shortcode_load_globally', $load_globally);

        // Handle button label
        if (isset($post_data['cgt_shortcode_label'])) {
            update_option('cgt_shortcode_default_label', sanitize_text_field($post_data['cgt_shortcode_label']));
        }
    }

    /**
     * Generate inline styles for preview buttons
     */
    private function get_preview_button_styles($settings, $language) {
        $defaults = array(
            'button_padding_vertical' => 14,
            'button_padding_horizontal' => 28,
            'button_margin' => 5,
            'button_border_radius' => 8,
            'button_font_size' => 16,
            'button_font_weight' => 'bold',
            'button_border_width' => 0,
            'button_border_color' => '#cccccc',
            'button_text_color' => '#ffffff',
            'english_button_bg' => '#0073aa',
            'spanish_button_bg' => '#d63638',
        );

        $merged_settings = array_merge($defaults, $settings);
        
        $base_styles = sprintf(
            'display: inline-block; padding: %dpx %dpx; font-size: %dpx; font-weight: %s; border-radius: %dpx; border: %dpx solid %s; margin: %dpx; color: %s; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.1);',
            $merged_settings['button_padding_vertical'],
            $merged_settings['button_padding_horizontal'],
            $merged_settings['button_font_size'],
            $merged_settings['button_font_weight'],
            $merged_settings['button_border_radius'],
            $merged_settings['button_border_width'],
            $merged_settings['button_border_color'],
            $merged_settings['button_margin'],
            $merged_settings['button_text_color']
        );

        $bg_color = ($language === 'spanish') ? $merged_settings['spanish_button_bg'] : $merged_settings['english_button_bg'];
        $base_styles .= sprintf(' background-color: %s;', $bg_color);

        return $base_styles;
    }

    /**
     * Render the Internal Links page
     */
    public function render_internal_links_page() {
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Get available languages and post types
        $link_manager = CGT_Link_Manager::get_instance();
        $available_languages = $link_manager->get_available_languages();
        $available_post_types = $link_manager->get_available_post_types();

        // Handle pagination and filtering
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $language_filter = isset($_GET['language_filter']) ? sanitize_text_field($_GET['language_filter']) : '';
        $post_type_filter = isset($_GET['post_type_filter']) ? sanitize_text_field($_GET['post_type_filter']) : '';
        $search_filter = isset($_GET['search_filter']) ? sanitize_text_field($_GET['search_filter']) : '';
        $per_page = isset($_GET['per_page']) ? max(1, intval($_GET['per_page'])) : 20;

        // Get translated pages
        $query_args = array(
            'page' => $current_page,
            'language' => $language_filter,
            'post_type' => $post_type_filter,
            'search' => $search_filter,
            'posts_per_page' => $per_page
        );
        
        $pages_data = $link_manager->get_translated_pages($query_args);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="cgt-internal-links-container">
                <div class="cgt-internal-links-description">
                    <p><?php _e('Scan translated pages to find internal links that can be updated to point to translated versions of linked pages.', 'cgt-translate'); ?></p>
                </div>

                <!-- Filter Section -->
                <div class="cgt-filter-section">
                    <form method="get" action="" class="cgt-filter-form">
                        <input type="hidden" name="page" value="cgt-internal-links" />
                        
                        <div class="cgt-filter-row">
                            <div class="cgt-filter-group">
                                <div class="cgt-filter-item">
                                    <label for="language_filter"><?php _e('Language:', 'cgt-translate'); ?></label>
                                    <select name="language_filter" id="language_filter">
                                        <option value=""><?php _e('All Languages', 'cgt-translate'); ?></option>
                                        <?php foreach ($available_languages as $lang) : ?>
                                            <option value="<?php echo esc_attr($lang); ?>" <?php selected($language_filter, $lang); ?>>
                                                <?php echo esc_html(strtoupper($lang)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="post_type_filter"><?php _e('Post Type:', 'cgt-translate'); ?></label>
                                    <select name="post_type_filter" id="post_type_filter">
                                        <option value=""><?php _e('All Types', 'cgt-translate'); ?></option>
                                        <?php foreach ($available_post_types as $post_type) : ?>
                                            <option value="<?php echo esc_attr($post_type); ?>" <?php selected($post_type_filter, $post_type); ?>>
                                                <?php echo esc_html(ucfirst($post_type)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="search_filter"><?php _e('Search:', 'cgt-translate'); ?></label>
                                    <input type="text" name="search_filter" id="search_filter" value="<?php echo esc_attr($search_filter); ?>" placeholder="<?php _e('Search posts...', 'cgt-translate'); ?>" />
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="per_page"><?php _e('Show:', 'cgt-translate'); ?></label>
                                    <select name="per_page" id="per_page">
                                        <option value="20" <?php selected($per_page, 20); ?>>20</option>
                                        <option value="50" <?php selected($per_page, 50); ?>>50</option>
                                        <option value="100" <?php selected($per_page, 100); ?>>100</option>
                                        <option value="200" <?php selected($per_page, 200); ?>>200</option>
                                        <option value="500" <?php selected($per_page, 500); ?>>500</option>
                                        <option value="-1" <?php selected($per_page, -1); ?>><?php _e('All', 'cgt-translate'); ?></option>
                                    </select>
                                </div>
                            </div>

                            <div class="cgt-filter-actions">
                                <input type="submit" class="button button-primary" value="<?php _e('Filter', 'cgt-translate'); ?>" />
                                <a href="<?php echo admin_url('admin.php?page=cgt-internal-links'); ?>" class="button"><?php _e('Reset', 'cgt-translate'); ?></a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Posts Table -->
                <div class="cgt-posts-section">
                    <div class="cgt-bulk-actions">
                        <div class="alignleft actions">
                            <input type="checkbox" id="cgt-select-all-checkbox" />
                            <label for="cgt-select-all-checkbox"><?php _e('Select All', 'cgt-translate'); ?></label>
                            <button type="button" class="button action" id="cgt-scan-selected" disabled>
                                <?php _e('Scan Selected Pages', 'cgt-translate'); ?>
                            </button>
                            <button type="button" class="button button-primary action" id="cgt-apply-all-changes" disabled>
                                <?php _e('Apply All Changes', 'cgt-translate'); ?>
                            </button>
                            <button type="button" class="button action" id="cgt-export-report" disabled>
                                <?php _e('Export Report', 'cgt-translate'); ?>
                            </button>
                        </div>
                        <div class="tablenav-pages">
                            <?php if ($pages_data['total_pages'] > 1) : ?>
                                <?php
                                // Build pagination URL with all current filters preserved
                                $base_url = admin_url('admin.php');
                                $query_args = array(
                                    'page' => 'cgt-internal-links',
                                    'language_filter' => $language_filter,
                                    'post_type_filter' => $post_type_filter,
                                    'search_filter' => $search_filter,
                                    'per_page' => $per_page,
                                    'paged' => '%#%'
                                );
                                
                                // Remove empty values
                                $query_args = array_filter($query_args);
                                
                                $pagination_args = array(
                                    'base' => add_query_arg($query_args, $base_url),
                                    'format' => '',
                                    'prev_text' => __('&laquo;'),
                                    'next_text' => __('&raquo;'),
                                    'total' => $pages_data['total_pages'],
                                    'current' => $current_page
                                );
                                echo paginate_links($pagination_args);
                                ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <table class="fixed wp-list-table widefat striped posts">
                        <thead>
                            <tr>
                                <th scope="col" class="check-column">
                                    <input type="checkbox" id="cgt-select-all-table-checkbox" />
                                </th>
                                <th scope="col" class="column-title"><?php _e('Title', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-type"><?php _e('Type', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-language"><?php _e('Language', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-status"><?php _e('Status', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-published-date"><?php _e('Published Date', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-translation"><?php _e('Translation', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-links"><?php _e('Links Found', 'cgt-translate'); ?></th>
                                <th scope="col" class="column-actions"><?php _e('Actions', 'cgt-translate'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($pages_data['posts'])) : ?>
                                <?php foreach ($pages_data['posts'] as $post) : ?>
                                    <?php
                                    $post_language = get_post_meta($post->ID, '_cgt_current_language', true);
                                    if (!$post_language && function_exists('pll_get_post_language')) {
                                        $post_language = pll_get_post_language($post->ID);
                                    }
                                    $post_language = $post_language ?: 'en';
                                    
                                    $status_text = ucfirst($post->post_status);
                                    ?>
                                    <tr data-post-id="<?php echo esc_attr($post->ID); ?>" data-post-language="<?php echo esc_attr($post_language); ?>">
                                        <th scope="row" class="check-column">
                                            <input type="checkbox" name="cgt-post-select" value="<?php echo esc_attr($post->ID); ?>" />
                                        </th>
                                        <td class="column-title">
                                            <?php
                                            // Calculate post hierarchy depth for visual indentation
                                            $post_depth = 0;
                                            $temp_post = $post;
                                            while ($temp_post->post_parent && $post_depth < 10) {
                                                $temp_post = get_post($temp_post->post_parent);
                                                if (!$temp_post) break;
                                                $post_depth++;
                                            }
                                            $indent_style = $post_depth > 0 ? 'margin-left: ' . ($post_depth * 20) . 'px;' : '';
                                            $hierarchy_indicator = $post_depth > 0 ? str_repeat('└─ ', 1) : '';
                                            ?>
                                            <a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>" class="post-title" style="<?php echo esc_attr($indent_style); ?>">
                                                <?php echo esc_html($hierarchy_indicator . ($post->post_title ?: __('(no title)', 'cgt-translate'))); ?>
                                                <span class="post-status-label">[<?php echo esc_html($status_text); ?>]</span>
                                                <?php if ($post_depth > 0): ?>
                                                    <span class="hierarchy-indicator" title="Child page (depth: <?php echo esc_attr($post_depth); ?>)">📄</span>
                                                <?php endif; ?>
                                            </a>
                                            <div class="row-actions">
                                                <span class="id">ID: <?php echo esc_html($post->ID); ?></span> | 
                                                <span class="edit">
                                                    <a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>"><?php esc_html_e('Edit', 'cgt-translate'); ?></a>
                                                </span> | 
                                                <span class="view">
                                                    <a href="<?php echo esc_url(get_permalink($post->ID)); ?>" target="_blank"><?php esc_html_e('View', 'cgt-translate'); ?></a>
                                                </span> | 
                                                <span class="delete">
                                                    <a href="#" class="cgt-delete-post" data-post-id="<?php echo esc_attr($post->ID); ?>" data-post-title="<?php echo esc_attr($post->post_title); ?>" style="color: #d63638;"><?php esc_html_e('Delete', 'cgt-translate'); ?></a>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="column-type"><?php echo esc_html(ucfirst($post->post_type)); ?></td>
                                        <td class="column-language"><?php echo esc_html(strtoupper($post_language)); ?></td>
                                        <td class="column-status"><?php echo esc_html($status_text); ?></td>
                                        <td class="column-published-date"><?php echo esc_html(get_the_date('Y-m-d H:i', $post->ID)); ?></td>
                                        <td class="column-translation">
                                            <?php
                                            $is_translated = get_post_meta($post->ID, '_cgt_translated_page', true);
                                            if ($is_translated) {
                                                echo '<span class="cgt-translation-status translated">';
                                                echo '<span class="dashicons dashicons-yes-alt"></span> ';
                                                
                                                // Check if this is a translated post (has original_post_id)
                                                $original_post_id = get_post_meta($post->ID, '_cgt_original_post_id', true);
                                                
                                                if ($original_post_id && get_post($original_post_id)) {
                                                    // This is a translated post - show edit link for this post and original link
                                                    $edit_link = admin_url('post.php?post=' . $post->ID . '&action=edit');
                                                    echo '<a href="' . esc_url($edit_link) . '" target="_blank">';
                                                    echo esc_html__('Edit', 'cgt-translate');
                                                    echo ' <span class="dashicons dashicons-external"></span></a>';
                                                    
                                                    // Add link to original page
                                                    $original_edit_link = admin_url('post.php?post=' . $original_post_id . '&action=edit');
                                                    echo '<br><small>';
                                                    echo '<a href="' . esc_url($original_edit_link) . '" target="_blank" class="cgt-original-link">';
                                                    echo '<span class="dashicons dashicons-arrow-left-alt2"></span> ';
                                                    echo esc_html__('Original', 'cgt-translate');
                                                    echo '</a>';
                                                    echo '</small>';
                                                } else {
                                                    // This is an original post with translations
                                                    $translated_posts = get_post_meta($post->ID, '_cgt_translations', true);
                                                    $translated_post_id = null;
                                                    
                                                    if (!empty($translated_posts) && is_array($translated_posts)) {
                                                        $translated_post_id = $translated_posts[0]; // Get first translation
                                                    }
                                                    
                                                    if ($translated_post_id && get_post($translated_post_id)) {
                                                        $edit_link = admin_url('post.php?post=' . $translated_post_id . '&action=edit');
                                                        echo '<a href="' . esc_url($edit_link) . '" target="_blank">';
                                                        echo esc_html__('Edit Translation', 'cgt-translate');
                                                        echo ' <span class="dashicons dashicons-external"></span></a>';
                                                        
                                                        // Add link to original page (this current post)
                                                        $original_edit_link = admin_url('post.php?post=' . $post->ID . '&action=edit');
                                                        echo '<br><small>';
                                                        echo '<a href="' . esc_url($original_edit_link) . '" target="_blank" class="cgt-original-link">';
                                                        echo '<span class="dashicons dashicons-arrow-left-alt2"></span> ';
                                                        echo esc_html__('Original', 'cgt-translate');
                                                        echo '</a>';
                                                        echo '</small>';
                                                    } else {
                                                        echo esc_html__('Translated', 'cgt-translate');
                                                    }
                                                }
                                                echo '</span>';
                                            } else {
                                                echo '<span class="cgt-translation-status not-translated">';
                                                echo '<span class="dashicons dashicons-minus"></span> ';
                                                echo esc_html__('Not translated', 'cgt-translate');
                                                echo '</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="column-links">
                                            <?php
                                            // Get stored scan data
                                            $scan_data = get_post_meta($post->ID, '_cgt_link_scan_data', true);
                                            $has_scan_data = !empty($scan_data) && isset($scan_data['last_scan_date']);
                                            $scan_status = $has_scan_data ? ($scan_data['status'] ?? 'scanned') : 'not_scanned';
                                            ?>
                                            <span class="cgt-links-count" data-post-id="<?php echo esc_attr($post->ID); ?>" data-status="<?php echo esc_attr($scan_status); ?>">
                                                <span class="spinner"></span>
                                                <span class="links-text">
                                                    <?php
                                                    if ($has_scan_data) {
                                                        if ($scan_status === 'replaced' && isset($scan_data['links_replaced'])) {
                                                            // Show replacement info
                                                            printf(
                                                                esc_html__('✓ %d links replaced', 'cgt-translate'),
                                                                $scan_data['links_replaced']
                                                            );
                                                            echo '<br><small style="color: #666;">';
                                                            printf(
                                                                esc_html__('on %s', 'cgt-translate'),
                                                                date_i18n('Y-m-d H:i', strtotime($scan_data['last_replacement_date']))
                                                            );
                                                            echo '</small>';
                                                        } else {
                                                            // Show scan info
                                                            printf(
                                                                esc_html__('%d total, %d replaceable', 'cgt-translate'),
                                                                $scan_data['total_links'] ?? 0,
                                                                $scan_data['replaceable_links'] ?? 0
                                                            );
                                                            echo '<br><small style="color: #666;">';
                                                            printf(
                                                                esc_html__('scanned %s', 'cgt-translate'),
                                                                date_i18n('Y-m-d H:i', strtotime($scan_data['last_scan_date']))
                                                            );
                                                            echo '</small>';
                                                        }
                                                    } else {
                                                        esc_html_e('Not scanned', 'cgt-translate');
                                                    }
                                                    ?>
                                                </span>
                                            </span>
                                        </td>
                                        <td class="column-actions">
                                            <button type="button" class="button button-small cgt-scan-individual" 
                                                    data-post-id="<?php echo esc_attr($post->ID); ?>">
                                                <?php _e('Scan Links', 'cgt-translate'); ?>
                                            </button>
                                            <?php
                                            // Enable preview button if there are replaceable links in stored data
                                            $enable_preview = $has_scan_data && 
                                                             isset($scan_data['replaceable_links']) && 
                                                             $scan_data['replaceable_links'] > 0 &&
                                                             $scan_status !== 'replaced';
                                            ?>
                                            <button type="button" class="button button-small cgt-preview-changes" 
                                                    data-post-id="<?php echo esc_attr($post->ID); ?>" 
                                                    <?php echo $enable_preview ? '' : 'disabled'; ?>>
                                                <?php _e('Preview', 'cgt-translate'); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr>
                                    <td colspan="8" class="no-posts-found">
                                        <?php _e('No translated posts found. Try adjusting your filters or ensure you have translated content.', 'cgt-translate'); ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <!-- Bottom pagination -->
                    <?php if ($pages_data['total_pages'] > 1) : ?>
                        <div class="tablenav bottom">
                            <div class="tablenav-pages">
                                <?php echo paginate_links($pagination_args); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Progress Section (Hidden by default) -->
                <div id="cgt-scanning-progress" class="cgt-progress-section" style="display: none;">
                    <h3><?php _e('Scanning Progress', 'cgt-translate'); ?></h3>
                    <div class="cgt-progress-bar">
                        <div id="cgt-progress-fill" class="cgt-progress-fill"></div>
                    </div>
                    <div id="cgt-progress-text" class="cgt-progress-text">0%</div>
                    <div id="cgt-progress-log" class="cgt-progress-log"></div>
                </div>

                <!-- Results Section (Hidden by default) -->
                <div id="cgt-scan-results" class="cgt-results-section" style="display: none;">
                    <h3><?php _e('Scan Results', 'cgt-translate'); ?></h3>
                    <div id="cgt-results-summary" class="cgt-results-summary"></div>
                    <div id="cgt-results-details" class="cgt-results-details"></div>
                </div>
            </div>
        </div>

        <?php
        // Add JavaScript variables for AJAX
        wp_localize_script('cgt-internal-links', 'cgt_internal_links_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cgt_bulk_translate_nonce'),
            'strings' => array(
                'scanning' => __('Scanning...', 'cgt-translate'),
                'scanned' => __('Scanned', 'cgt-translate'),
                'links_found' => __('%d links found, %d replaceable', 'cgt-translate'),
                'no_links' => __('No links found', 'cgt-translate'),
                'error' => __('Error occurred', 'cgt-translate'),
                'select_posts' => __('Please select posts to scan.', 'cgt-translate'),
                'confirm_apply' => __('Are you sure you want to apply these link changes?', 'cgt-translate'),
                'confirm_bulk_apply' => __('Are you sure you want to apply all link changes to the selected pages? This action cannot be undone.', 'cgt-translate'),
                'processing' => __('Processing...', 'cgt-translate'),
                'completed' => __('Completed', 'cgt-translate'),
                'failed' => __('Failed', 'cgt-translate'),
                'apply_all_changes' => __('Apply All Changes', 'cgt-translate'),
                'applying_changes' => __('Applying Changes...', 'cgt-translate'),
                'changes_applied' => __('Changes Applied', 'cgt-translate'),
            )
        ));

        // Add pagination data for JavaScript
        wp_localize_script('cgt-internal-links', 'cgt_internal_links_pagination', array(
            'total_posts' => $pages_data['total_posts'],
            'current_page' => $current_page,
            'per_page' => $per_page
        ));
        ?>
        <?php
    }

    /**
     * Render the Fix Permalinks page
     */
    public function render_fix_permalinks_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get available languages and post types
        $link_manager = CGT_Link_Manager::get_instance();
        $available_languages = $link_manager->get_available_languages();
        $available_post_types = $link_manager->get_available_post_types();

        // Handle pagination and filtering
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $language_filter = isset($_GET['language_filter']) ? sanitize_text_field($_GET['language_filter']) : '';
        $post_type_filter = isset($_GET['post_type_filter']) ? sanitize_text_field($_GET['post_type_filter']) : '';
        $search_filter = isset($_GET['search_filter']) ? sanitize_text_field($_GET['search_filter']) : '';
        $per_page = isset($_GET['per_page']) ? max(1, intval($_GET['per_page'])) : 50;

        // Get pages with custom permalinks
        $query_args = array(
            'post_type' => !empty($post_type_filter) ? $post_type_filter : array('post', 'page'),
            'posts_per_page' => $per_page,
            'paged' => $current_page,
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => '_custom_permalink',
                    'compare' => 'EXISTS'
                ),
                array(
                    'key' => 'custom_permalink',
                    'compare' => 'EXISTS'
                )
            )
        );

        // Add language filter if specified
        if (!empty($language_filter)) {
            $query_args['meta_query'][] = array(
                'key' => '_cgt_current_language',
                'value' => $language_filter,
                'compare' => '='
            );
        }

        // Add search filter if specified
        if (!empty($search_filter)) {
            $query_args['s'] = $search_filter;
        }

        $query = new WP_Query($query_args);
        $total_pages = $query->max_num_pages;
        $total_posts = $query->found_posts;

        // Localize script
        wp_localize_script('cgt-fix-permalinks', 'cgtFixPermalinks', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cgt_fix_permalinks_nonce'),
            'languages' => $available_languages
        ));
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="cgt-fix-permalinks-container">
                <div class="cgt-fix-permalinks-description">
        <p><?php _e('Scan pages with custom permalinks to find and fix missing trailing slashes and optionally language prefixes. This prevents unnecessary 301 redirects and improves SEO.', 'cgt-translate'); ?></p>
        <div class="cgt-notice cgt-notice-info">
            <strong><?php _e('What gets checked:', 'cgt-translate'); ?></strong>
            <ul>
                <li><?php _e('<strong>Trailing Slashes:</strong> Always checked. Ensures URLs end with "/" (e.g., <code>servicios/</code> not <code>servicios</code>)', 'cgt-translate'); ?></li>
                <li><?php _e('<strong>Language Prefixes:</strong> Optional. When enabled, verifies translated pages have correct language prefix (e.g., <code>es/servicios/</code> not <code>servicios/</code>)', 'cgt-translate'); ?></li>
                <li><?php _e('<strong>URL Structure:</strong> When language check is enabled, ensures language prefix is at the beginning of the path', 'cgt-translate'); ?></li>
            </ul>
            <strong><?php _e('Why this matters:', 'cgt-translate'); ?></strong>
            <ul>
                <li><?php _e('URLs without trailing slashes trigger 301 redirects', 'cgt-translate'); ?></li>
                <li><?php _e('Missing language prefixes can break multilingual navigation', 'cgt-translate'); ?></li>
                <li><?php _e('Redirects slow down page loads and waste server resources', 'cgt-translate'); ?></li>
                <li><?php _e('Consistent URL format improves SEO and user experience', 'cgt-translate'); ?></li>
            </ul>
        </div>
                </div>

                <!-- Filter Section -->
                <div class="cgt-filter-section">
                    <form method="get" action="" class="cgt-filter-form">
                        <input type="hidden" name="page" value="cgt-fix-permalinks" />
                        
                        <div class="cgt-filter-row">
                            <div class="cgt-filter-group">
                                <div class="cgt-filter-item">
                                    <label for="language_filter"><?php _e('Language:', 'cgt-translate'); ?></label>
                                    <select name="language_filter" id="language_filter">
                                        <option value=""><?php _e('All Languages', 'cgt-translate'); ?></option>
                                        <?php foreach ($available_languages as $lang) : ?>
                                            <option value="<?php echo esc_attr($lang); ?>" <?php selected($language_filter, $lang); ?>>
                                                <?php echo esc_html(strtoupper($lang)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="post_type_filter"><?php _e('Post Type:', 'cgt-translate'); ?></label>
                                    <select name="post_type_filter" id="post_type_filter">
                                        <option value=""><?php _e('All Types', 'cgt-translate'); ?></option>
                                        <?php foreach ($available_post_types as $post_type) : ?>
                                            <option value="<?php echo esc_attr($post_type); ?>" <?php selected($post_type_filter, $post_type); ?>>
                                                <?php echo esc_html(ucfirst($post_type)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="search_filter"><?php _e('Search:', 'cgt-translate'); ?></label>
                                    <input type="text" name="search_filter" id="search_filter" value="<?php echo esc_attr($search_filter); ?>" placeholder="<?php _e('Search posts...', 'cgt-translate'); ?>" />
                                </div>

                                <div class="cgt-filter-item">
                                    <label for="per_page"><?php _e('Show:', 'cgt-translate'); ?></label>
                                    <select name="per_page" id="per_page">
                                        <option value="20" <?php selected($per_page, 20); ?>>20</option>
                                        <option value="50" <?php selected($per_page, 50); ?>>50</option>
                                        <option value="100" <?php selected($per_page, 100); ?>>100</option>
                                        <option value="200" <?php selected($per_page, 200); ?>>200</option>
                                        <option value="500" <?php selected($per_page, 500); ?>>500</option>
                                        <option value="-1" <?php selected($per_page, -1); ?>><?php _e('All', 'cgt-translate'); ?></option>
                                    </select>
                                </div>
                            </div>

                            <div class="cgt-filter-actions">
                                <input type="submit" class="button button-primary" value="<?php _e('Filter', 'cgt-translate'); ?>" />
                                <a href="<?php echo admin_url('admin.php?page=cgt-fix-permalinks'); ?>" class="button"><?php _e('Reset', 'cgt-translate'); ?></a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Options Section -->
                <div class="cgt-options-section">
                    <h3><?php _e('Scan Options', 'cgt-translate'); ?></h3>
                    <div class="cgt-option-item">
                        <label>
                            <input type="checkbox" id="cgt-check-language-prefix" checked />
                            <strong><?php _e('Check for language prefixes', 'cgt-translate'); ?></strong>
                        </label>
                        <p class="description">
                            <?php _e('Verify that translated pages have the correct language prefix in their permalinks (e.g., <code>es/servicios/</code> instead of <code>servicios/</code>). Recommended for multilingual sites.', 'cgt-translate'); ?>
                        </p>
                    </div>
                </div>

                <!-- Stats Section -->
                <div class="cgt-stats-section">
                    <div class="cgt-stat-box">
                        <span class="cgt-stat-label"><?php _e('Total Pages:', 'cgt-translate'); ?></span>
                        <span class="cgt-stat-value"><?php echo number_format($total_posts); ?></span>
                    </div>
                    <div class="cgt-stat-box">
                        <span class="cgt-stat-label"><?php _e('Pages Scanned:', 'cgt-translate'); ?></span>
                        <span class="cgt-stat-value" id="cgt-scanned-count">0</span>
                    </div>
                    <div class="cgt-stat-box cgt-stat-warning">
                        <span class="cgt-stat-label"><?php _e('Need Fixing:', 'cgt-translate'); ?></span>
                        <span class="cgt-stat-value" id="cgt-needs-fixing-count">0</span>
                    </div>
                    <div class="cgt-stat-box cgt-stat-success">
                        <span class="cgt-stat-label"><?php _e('Fixed:', 'cgt-translate'); ?></span>
                        <span class="cgt-stat-value" id="cgt-fixed-count">0</span>
                    </div>
                </div>

                <!-- Posts Table -->
                <div class="cgt-posts-section">
                    <div class="cgt-bulk-actions">
                        <div class="alignleft actions">
                            <input type="checkbox" id="cgt-select-all-checkbox" />
                            <label for="cgt-select-all-checkbox"><?php _e('Select All', 'cgt-translate'); ?></label>
                            <button type="button" class="button action" id="cgt-scan-selected" disabled>
                                <?php _e('Scan Selected Pages', 'cgt-translate'); ?>
                            </button>
                            <button type="button" class="button button-primary action" id="cgt-fix-selected" disabled>
                                <?php _e('Fix Selected Pages', 'cgt-translate'); ?>
                            </button>
                        </div>
                        <div class="alignright actions">
                            <span class="cgt-selection-info"><?php _e('No pages selected', 'cgt-translate'); ?></span>
                        </div>
                    </div>

                    <?php if ($query->have_posts()) : ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                                <tr>
                                    <th style="width: 30px;">
                                        <input type="checkbox" id="cgt-select-all-header" />
                                    </th>
                                    <th style="width: 50px;"><?php _e('ID', 'cgt-translate'); ?></th>
                                    <th><?php _e('Title', 'cgt-translate'); ?></th>
                                    <th><?php _e('Custom Permalink', 'cgt-translate'); ?></th>
                                    <th><?php _e('Language', 'cgt-translate'); ?></th>
                                    <th><?php _e('Type', 'cgt-translate'); ?></th>
                                    <th style="width: 100px;"><?php _e('Status', 'cgt-translate'); ?></th>
                                    <th style="width: 150px;"><?php _e('Actions', 'cgt-translate'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($query->have_posts()) : $query->the_post(); 
                                    $post_id = get_the_ID();
                                    $custom_permalink = get_post_meta($post_id, '_custom_permalink', true);
                                    if (empty($custom_permalink)) {
                                        $custom_permalink = get_post_meta($post_id, 'custom_permalink', true);
                                    }
                                    $post_language = get_post_meta($post_id, '_cgt_current_language', true);
                                    if (empty($post_language) && function_exists('pll_get_post_language')) {
                                        $post_language = pll_get_post_language($post_id);
                                    }
                                    if (empty($post_language)) {
                                        $post_language = 'en';
                                    }
                                ?>
                                    <tr data-post-id="<?php echo esc_attr($post_id); ?>" class="cgt-permalink-row">
                                        <td>
                                            <input type="checkbox" class="cgt-post-checkbox" value="<?php echo esc_attr($post_id); ?>" />
                                        </td>
                                        <td><?php echo esc_html($post_id); ?></td>
                                        <td>
                                            <strong><?php echo esc_html(get_the_title()); ?></strong>
                                            <div class="row-actions">
                                                <span class="view">
                                                    <a href="<?php echo get_permalink($post_id); ?>" target="_blank"><?php _e('View', 'cgt-translate'); ?></a>
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <code class="cgt-permalink-value"><?php echo esc_html($custom_permalink); ?></code>
                                        </td>
                                        <td><?php echo esc_html(strtoupper($post_language)); ?></td>
                                        <td><?php echo esc_html(get_post_type($post_id)); ?></td>
                                        <td class="cgt-status-cell">
                                            <span class="cgt-status cgt-status-pending"><?php _e('Not Scanned', 'cgt-translate'); ?></span>
                                        </td>
                                        <td class="cgt-actions-cell">
                                            <button type="button" class="button button-small cgt-scan-single" data-post-id="<?php echo esc_attr($post_id); ?>">
                                                <?php _e('Scan', 'cgt-translate'); ?>
                                            </button>
                                            <button type="button" class="button button-primary button-small cgt-fix-single" data-post-id="<?php echo esc_attr($post_id); ?>" style="display:none;">
                                                <?php _e('Fix', 'cgt-translate'); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>

                        <!-- Pagination -->
                        <?php if ($total_pages > 1) : ?>
                            <div class="tablenav bottom">
                                <div class="tablenav-pages">
                                    <?php
                                    $pagination_args = array(
                                        'base' => add_query_arg('paged', '%#%'),
                                        'format' => '',
                                        'total' => $total_pages,
                                        'current' => $current_page,
                                        'show_all' => false,
                                        'end_size' => 1,
                                        'mid_size' => 2,
                                        'prev_next' => true,
                                        'prev_text' => __('« Previous'),
                                        'next_text' => __('Next »'),
                                        'type' => 'plain',
                                    );
                                    echo paginate_links($pagination_args);
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>

                    <?php else : ?>
                        <div class="cgt-no-results">
                            <p><?php _e('No pages with custom permalinks found.', 'cgt-translate'); ?></p>
                            <p><?php _e('Custom permalinks are set using the Custom Permalinks plugin or similar tools.', 'cgt-translate'); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php wp_reset_postdata(); ?>
                </div>

                <!-- Progress Log -->
                <div class="cgt-progress-section" style="display:none;">
                    <h3><?php _e('Progress Log', 'cgt-translate'); ?></h3>
                    <div class="cgt-progress-log" id="cgt-progress-log"></div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Menu Translations page
     */
    public function render_menu_translations_page() {
        if (!current_user_can('edit_theme_options')) {
            return;
        }

        // Get available menus and languages
        $menu_manager = CGT_Menu_Manager::get_instance();
        $all_menus = wp_get_nav_menus();
        $available_languages = $menu_manager->get_available_languages();
        $menu_locations = get_registered_nav_menus();

        // Handle pagination and filtering
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $search_filter = isset($_GET['search_filter']) ? sanitize_text_field($_GET['search_filter']) : '';

        // Get menus data
        $query_args = array(
            'page' => $current_page,
            'search' => $search_filter
        );
        
        $menus_data = $menu_manager->get_available_menus($query_args);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="cgt-menu-translations-container">
                <div class="cgt-menu-translations-description">
                    <p><?php _e('Create and manage translated versions of your WordPress navigation menus. The system will automatically update internal links to point to translated pages.', 'cgt-translate'); ?></p>
                </div>

                <!-- Filter Section -->
                <div class="cgt-filter-section">
                    <form method="get" action="" class="cgt-filter-form">
                        <input type="hidden" name="page" value="cgt-menu-translations" />
                        
                        <div class="cgt-filter-row">
                            <div class="cgt-filter-group">
                                <div class="cgt-filter-item">
                                    <label for="search_filter"><?php _e('Search:', 'cgt-translate'); ?></label>
                                    <input type="text" 
                                           id="search_filter" 
                                           name="search_filter" 
                                           value="<?php echo esc_attr($search_filter); ?>" 
                                           placeholder="<?php _e('Search menus...', 'cgt-translate'); ?>" />
                                </div>
                            </div>
                            
                            <div class="cgt-filter-actions">
                                <input type="submit" class="button button-primary" value="<?php _e('Filter', 'cgt-translate'); ?>" />
                                <a href="<?php echo admin_url('admin.php?page=cgt-menu-translations'); ?>" class="button"><?php _e('Reset', 'cgt-translate'); ?></a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Menus Section -->
                <div class="cgt-menus-section">
                    <div class="cgt-bulk-actions">
                        <div class="alignleft">
                            <input type="checkbox" id="cgt-select-all-checkbox" />
                            <label for="cgt-select-all-checkbox"><?php _e('Select All', 'cgt-translate'); ?></label>
                            
                            <button type="button" id="cgt-scan-selected" class="button" disabled>
                                <?php _e('Scan Selected Menus', 'cgt-translate'); ?>
                            </button>
                            
                            <button type="button" id="cgt-create-translations" class="button button-primary" disabled>
                                <?php _e('Create Translations', 'cgt-translate'); ?>
                            </button>
                        </div>
                        
                        <div class="alignright">
                            <span class="displaying-num">
                                <?php printf(_n('%s menu', '%s menus', $menus_data['total_menus'], 'cgt-translate'), number_format_i18n($menus_data['total_menus'])); ?>
                            </span>
                        </div>
                    </div>

                    <?php if (!empty($menus_data['menus'])) : ?>
                        <table class="fixed wp-list-table widefat striped">
                            <thead>
                                <tr>
                                    <td id="cb" class="manage-column column-cb check-column">
                                        <input id="cgt-select-all-table-checkbox" type="checkbox" />
                                    </td>
                                    <th scope="col" class="manage-column column-menu-name"><?php _e('Menu Name', 'cgt-translate'); ?></th>
                                    <th scope="col" class="manage-column column-items"><?php _e('Items', 'cgt-translate'); ?></th>
                                    <th scope="col" class="manage-column column-locations"><?php _e('Locations', 'cgt-translate'); ?></th>
                                    <th scope="col" class="manage-column column-translations"><?php _e('Translations', 'cgt-translate'); ?></th>
                                    <th scope="col" class="manage-column column-scan-status"><?php _e('Scan Status', 'cgt-translate'); ?></th>
                                    <th scope="col" class="manage-column column-actions"><?php _e('Actions', 'cgt-translate'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($menus_data['menus'] as $menu) : 
                                    $menu_items = wp_get_nav_menu_items($menu->term_id);
                                    $item_count = $menu_items ? count($menu_items) : 0;
                                    
                                    // Get locations where this menu is assigned
                                    $assigned_locations = array();
                                    $nav_menu_locations = get_nav_menu_locations();
                                    foreach ($nav_menu_locations as $location_key => $assigned_menu_id) {
                                        if ($assigned_menu_id == $menu->term_id && isset($menu_locations[$location_key])) {
                                            $assigned_locations[] = $menu_locations[$location_key];
                                        }
                                    }
                                ?>
                                    <tr data-menu-id="<?php echo esc_attr($menu->term_id); ?>">
                                        <th scope="row" class="check-column">
                                            <input type="checkbox" name="cgt-menu-select" value="<?php echo esc_attr($menu->term_id); ?>" />
                                        </th>
                                        
                                        <td class="column-menu-name">
                                            <strong>
                                                <a href="<?php echo admin_url('nav-menus.php?action=edit&menu=' . $menu->term_id); ?>" class="menu-title">
                                                    <?php echo esc_html($menu->name); ?>
                                                </a>
                                            </strong>
                                            <div class="row-actions">
                                                <span class="edit">
                                                    <a href="<?php echo admin_url('nav-menus.php?action=edit&menu=' . $menu->term_id); ?>">
                                                        <?php _e('Edit', 'cgt-translate'); ?>
                                                    </a> | 
                                                </span>
                                                <span class="scan">
                                                    <a href="#" class="cgt-scan-individual" data-menu-id="<?php echo esc_attr($menu->term_id); ?>">
                                                        <?php _e('Scan', 'cgt-translate'); ?>
                                                    </a>
                                                </span>
                                            </div>
                                        </td>
                                        
                                        <td class="column-items">
                                            <?php printf(_n('%d item', '%d items', $item_count, 'cgt-translate'), $item_count); ?>
                                        </td>
                                        
                                        <td class="column-locations">
                                            <?php if (!empty($assigned_locations)) : ?>
                                                <?php echo esc_html(implode(', ', $assigned_locations)); ?>
                                            <?php else : ?>
                                                <span style="color: #666;"><?php _e('No locations', 'cgt-translate'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td class="column-translations">
                                            <div class="cgt-translation-status">
                                                <?php
                                                $translation_count = 0;
                                                foreach ($available_languages as $lang) {
                                                    if ($lang === 'en') continue;
                                                    $translated_menu_id = $menu_manager->get_translated_menu_id($menu->term_id, $lang);
                                                    if ($translated_menu_id) {
                                                        $translation_count++;
                                                    }
                                                }
                                                
                                                if ($translation_count > 0) {
                                                    echo '<span class="translated" style="color: #46b450;">✓ ' . sprintf(_n('%d translation', '%d translations', $translation_count, 'cgt-translate'), $translation_count) . '</span>';
                                                } else {
                                                    echo '<span class="not-translated" style="color: #dc3232;">○ ' . __('Not translated', 'cgt-translate') . '</span>';
                                                }
                                                ?>
                                            </div>
                                        </td>
                                        
                                        <td class="column-scan-status">
                                            <div class="cgt-scan-status">
                                                <span class="scan-text"><?php _e('Not scanned', 'cgt-translate'); ?></span>
                                                <span class="spinner" style="display: none;"></span>
                                            </div>
                                        </td>
                                        
                                        <td class="column-actions">
                                            <button type="button" class="button cgt-scan-menu" data-menu-id="<?php echo esc_attr($menu->term_id); ?>">
                                                <?php _e('Scan Menu', 'cgt-translate'); ?>
                                            </button>
                                            <button type="button" class="button cgt-manage-translations" data-menu-id="<?php echo esc_attr($menu->term_id); ?>">
                                                <?php _e('Manage', 'cgt-translate'); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- Pagination -->
                        <?php if ($menus_data['total_pages'] > 1) : ?>
                            <div class="cgt-pagination">
                                <?php
                                $pagination_args = array(
                                    'base' => add_query_arg('paged', '%#%'),
                                    'format' => '',
                                    'current' => $current_page,
                                    'total' => $menus_data['total_pages'],
                                    'prev_text' => __('&laquo; Previous', 'cgt-translate'),
                                    'next_text' => __('Next &raquo;', 'cgt-translate'),
                                );
                                echo paginate_links($pagination_args);
                                ?>
                            </div>
                        <?php endif; ?>

                    <?php else : ?>
                        <div class="no-menus-found">
                            <?php _e('No menus found. Please create menus in the WordPress Menus interface.', 'cgt-translate'); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Progress Section (Hidden by default) -->
                <div id="cgt-scanning-progress" class="cgt-progress-section" style="display: none;">
                    <h3><?php _e('Menu Scanning Progress', 'cgt-translate'); ?></h3>
                    <div class="cgt-progress-bar">
                        <div id="cgt-progress-fill" class="cgt-progress-fill"></div>
                    </div>
                    <div id="cgt-progress-text" class="cgt-progress-text">0%</div>
                    <div id="cgt-progress-log" class="cgt-progress-log"></div>
                </div>

                <!-- Results Section (Hidden by default) -->
                <div id="cgt-scan-results" class="cgt-results-section" style="display: none;">
                    <h3><?php _e('Scan Results', 'cgt-translate'); ?></h3>
                    <div id="cgt-results-summary" class="cgt-results-summary"></div>
                </div>
            </div>
        </div>

        <?php
        // Enqueue scripts and styles
        wp_enqueue_script('cgt-menu-translations', plugin_dir_url(__FILE__) . '../js/menu-translations.js', array('jquery'), '1.0', true);
        wp_enqueue_style('cgt-menu-translations', plugin_dir_url(__FILE__) . '../css/menu-translations.css', array(), '1.0');

        // Localize script
        wp_localize_script('cgt-menu-translations', 'cgt_menu_translations_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cgt_menu_translate_nonce'),
            'strings' => array(
                'scanning' => __('Scanning...', 'cgt-translate'),
                'scanned' => __('Scanned', 'cgt-translate'),
                'error' => __('Error', 'cgt-translate'),
                'no_menus' => __('No menus found', 'cgt-translate'),
                'select_menus' => __('Please select menus to scan.', 'cgt-translate'),
                'confirm_create' => __('Are you sure you want to create translations for the selected menus?', 'cgt-translate'),
                'processing' => __('Processing...', 'cgt-translate'),
                'completed' => __('Completed', 'cgt-translate'),
                'failed' => __('Failed', 'cgt-translate'),
                'menu_found' => __('%d translatable items found', 'cgt-translate'),
                'creating_menu' => __('Creating translated menu...', 'cgt-translate'),
                'menu_created' => __('Menu created successfully', 'cgt-translate'),
            )
        ));
        ?>
        <?php
    }

    // Test translation page moved to CGT_Test_Translation class

    /**
     * Generate sortable link for table headers
     */
    private function get_sortable_link($column, $current_orderby, $current_order) {
        $base_url = admin_url('admin.php?page=cgt-bulk-translate');
        
        // Determine new order direction
        if ($current_orderby === $column) {
            $new_order = ($current_order === 'ASC') ? 'DESC' : 'ASC';
        } else {
            $new_order = 'ASC';
        }
        
        // Preserve existing URL parameters
        $params = array(
            'orderby' => $column,
            'order' => $new_order
        );
        
        // Preserve other query parameters
        $preserve_params = array('search', 'post_type_filter', 'tab', 'per_page', 'paged');
        foreach ($preserve_params as $param) {
            if (!empty($_GET[$param])) {
                $params[$param] = sanitize_text_field($_GET[$param]);
            }
        }
        
        return add_query_arg($params, $base_url);
    }
}
