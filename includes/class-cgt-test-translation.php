<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Test_Translation {
    private static $instance = null;
    private $timeout_manager;
    private $content_analyzer;
    private $batch_translator;
    private $api;

    private function __construct() {
        $this->timeout_manager = CGT_Timeout_Manager::get_instance();
        $this->content_analyzer = CGT_Content_Analyzer::get_instance();
        $this->batch_translator = CGT_Batch_Translator::get_instance();
        $this->api = CGT_API::get_instance();

        // Register AJAX handlers
        add_action('wp_ajax_cgt_test_translate_content', array($this, 'handle_test_translate_content'));
        add_action('wp_ajax_cgt_analyze_test_content', array($this, 'handle_analyze_test_content'));
        add_action('wp_ajax_cgt_test_timeout_diagnostic', array($this, 'handle_test_timeout_diagnostic'));
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Render the test translation page
     */
    public function render_test_translation_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get available languages
        $languages = $this->get_available_languages();
        
        // Get frontend timeout from timeout manager
        $frontend_timeout = $this->timeout_manager->get_frontend_timeout('ajax_frontend');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="cgt-test-translation-container" style="max-width: 1200px;">
                <div style="background: white; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; margin-bottom: 20px;">
                    <h2><?php _e('Test Translation', 'cgt-translate'); ?></h2>
                    <p><?php _e('Use this page to test translation functionality with custom content.', 'cgt-translate'); ?></p>
                    
                    <form id="cgt-test-translation-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="cgt-test-source-lang"><?php _e('Source Language', 'cgt-translate'); ?></label>
                                </th>
                                <td>
                                    <select name="source_lang" id="cgt-test-source-lang" required>
                                        <option value=""><?php _e('Select source language', 'cgt-translate'); ?></option>
                                        <?php 
                                        $default_selected = false;
                                        foreach ($languages as $code): 
                                            $is_default = ($code === 'en' || (!$default_selected && $code === $languages[0]));
                                            if ($is_default) $default_selected = true;
                                        ?>
                                            <option value="<?php echo esc_attr($code); ?>" <?php selected($is_default, true); ?>><?php echo esc_html($code); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="cgt-test-target-lang"><?php _e('Target Language', 'cgt-translate'); ?></label>
                                </th>
                                <td>
                                    <select name="target_lang" id="cgt-test-target-lang" required>
                                        <option value=""><?php _e('Select target language', 'cgt-translate'); ?></option>
                                        <?php 
                                        $target_selected = false;
                                        foreach ($languages as $code): 
                                            $is_target_default = ($code === 'es' || (!$target_selected && $code !== 'en' && count($languages) > 1 && $code === $languages[1]));
                                            if ($is_target_default) $target_selected = true;
                                        ?>
                                            <option value="<?php echo esc_attr($code); ?>" <?php selected($is_target_default, true); ?>><?php echo esc_html($code); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="cgt-test-content"><?php _e('Content to Translate', 'cgt-translate'); ?></label>
                                </th>
                                <td>
                                    <textarea name="content" id="cgt-test-content" rows="10" cols="80" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('Enter the content you want to translate...', 'cgt-translate'); ?>"></textarea>
                                </td>
                            </tr>
                        </table>
                        
                        <div style="margin: 20px 0;">
                            <button type="button" class="button" id="cgt-test-analyze-btn">
                                <?php _e('Analyze Content', 'cgt-translate'); ?>
                            </button>
                            <button type="button" class="button" id="cgt-test-diagnostic-btn">
                                <?php _e('Test Timeouts', 'cgt-translate'); ?>
                            </button>
                            <button type="submit" class="button button-primary" id="cgt-test-translate-btn">
                                <?php _e('Start Translation', 'cgt-translate'); ?>
                            </button>
                            <button type="button" class="button" id="cgt-test-stop-btn" style="display: none;">
                                <?php _e('Stop Translation', 'cgt-translate'); ?>
                            </button>
                        </div>
                    </form>
                </div>

                <div id="cgt-test-progress" style="display: none; background: white; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; margin-bottom: 20px;">
                    <h3><?php _e('Translation Progress', 'cgt-translate'); ?></h3>
                    <div id="cgt-test-progress-content"></div>
                </div>

                <div id="cgt-test-results" style="display: none; background: white; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px;">
                    <h3><?php _e('Translation Results', 'cgt-translate'); ?></h3>
                    <div id="cgt-test-results-content"></div>
                </div>
            </div>
        </div>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            let translationInProgress = false;
            let currentRequest = null;

            $('#cgt-test-translation-form').on('submit', function(e) {
                e.preventDefault();
                
                if (translationInProgress) {
                    return;
                }

                const content = $('#cgt-test-content').val().trim();
                const sourceLang = $('#cgt-test-source-lang').val();
                const targetLang = $('#cgt-test-target-lang').val();

                if (!content) {
                    alert('<?php _e('Please enter content to translate', 'cgt-translate'); ?>');
                    return;
                }

                if (!sourceLang || !targetLang) {
                    alert('<?php _e('Please select both source and target languages', 'cgt-translate'); ?>');
                    return;
                }

                if (sourceLang === targetLang) {
                    alert('<?php _e('Source and target languages cannot be the same', 'cgt-translate'); ?>');
                    return;
                }

                startTestTranslationJS(content, sourceLang, targetLang);
            });

            $('#cgt-test-stop-btn').on('click', function() {
                stopTestTranslation();
            });

            $('#cgt-test-analyze-btn').on('click', function() {
                analyzeTestContent();
            });

            $('#cgt-test-diagnostic-btn').on('click', function() {
                runTimeoutDiagnostic();
            });

            // NEW: JavaScript-based translation (bypasses WordPress HTTP)
            async function startTestTranslationJS(content, sourceLang, targetLang) {
                translationInProgress = true;
                $('#cgt-test-translate-btn').prop('disabled', true).text('<?php _e('Translating...', 'cgt-translate'); ?>');
                $('#cgt-test-stop-btn').show();
                $('#cgt-test-progress').show();
                $('#cgt-test-results').hide();
                
                updateProgress('Starting JavaScript-based translation...', 'info');
                
                try {
                    // Get OpenAI API key from WordPress
                    const apiKey = '<?php echo esc_js($this->api->get_api_key()); ?>';
                    if (!apiKey) {
                        throw new Error('OpenAI API key not configured');
                    }
                    
                    // Create translation prompt
                    const prompt = `Translate the following content from ${sourceLang} to ${targetLang}. Preserve all HTML structure, Gutenberg block comments, and formatting exactly. Only translate the actual text content, not the HTML tags or block attributes:\n\n${content}`;
                    
                    updateProgress('Sending request to OpenAI API...', 'info');
                    
                    // Direct fetch to OpenAI (bypasses WordPress HTTP entirely)
                    const response = await fetch('https://api.openai.com/v1/chat/completions', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Authorization': `Bearer ${apiKey}`,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            model: '<?php echo esc_js(get_option('cgt_api_model', 'gpt-4o-mini')); ?>',
                            messages: [{
                                role: 'user',
                                content: prompt
                            }],
                            temperature: <?php echo floatval(get_option('cgt_api_temperature', 0.2)); ?>
                        })
                    });
                    
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    
                    updateProgress('Parsing OpenAI response...', 'info');
                    
                    const data = await response.json();
                    const translatedContent = data.choices[0].message.content;
                    
                    updateProgress('Translation completed successfully!', 'success');
                    showResults(translatedContent, content, sourceLang, targetLang);
                    
                } catch (error) {
                    updateProgress('JavaScript translation failed: ' + error.message, 'error');
                    console.error('Translation error:', error);
                }
                
                finishTranslation();
            }

            // OLD: WordPress AJAX-based translation (has timeout issues)
            function startTestTranslation(content, sourceLang, targetLang) {
                translationInProgress = true;
                $('#cgt-test-translate-btn').prop('disabled', true).text('<?php _e('Translating...', 'cgt-translate'); ?>');
                $('#cgt-test-stop-btn').show();
                $('#cgt-test-progress').show();
                $('#cgt-test-results').hide();
                
                updateProgress('Starting translation...', 'info');

                currentRequest = $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'cgt_test_translate_content',
                        content: content,
                        source_lang: sourceLang,
                        target_lang: targetLang,
                        nonce: '<?php echo wp_create_nonce('cgt_test_translate_nonce'); ?>'
                    },
                    timeout: <?php echo $frontend_timeout; ?>, // Timeout from timeout manager
                    success: function(response) {
                        if (response.success) {
                            updateProgress('Translation completed successfully!', 'success');
                            showResults(response.data.translated_content, content, sourceLang, targetLang);
                        } else {
                            updateProgress('Error: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'), 'error');
                        }
                    },
                    error: function(xhr, status, error) {
                        if (status === 'abort') {
                            updateProgress('Translation was stopped by user', 'info');
                        } else {
                            updateProgress('Request failed: ' + error, 'error');
                        }
                    },
                    complete: function() {
                        finishTranslation();
                    }
                });
            }

            function analyzeTestContent() {
                const content = $('#cgt-test-content').val().trim();

                if (!content) {
                    alert('<?php _e('Please enter content to analyze', 'cgt-translate'); ?>');
                    return;
                }

                $('#cgt-test-analyze-btn').prop('disabled', true).text('<?php _e('Analyzing...', 'cgt-translate'); ?>');
                $('#cgt-test-progress').show();
                updateProgress('Analyzing content structure...', 'info');

                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'cgt_analyze_test_content',
                        content: content,
                        nonce: '<?php echo wp_create_nonce('cgt_test_translate_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            updateProgress('Content analysis completed!', 'success');
                            showAnalysisResults(response.data);
                        } else {
                            updateProgress('Error: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'), 'error');
                        }
                    },
                    error: function(xhr, status, error) {
                        updateProgress('Analysis failed: ' + error, 'error');
                    },
                    complete: function() {
                        $('#cgt-test-analyze-btn').prop('disabled', false).text('<?php _e('Analyze Content', 'cgt-translate'); ?>');
                    }
                });
            }

            function runTimeoutDiagnostic() {
                $('#cgt-test-diagnostic-btn').prop('disabled', true).text('<?php _e('Testing...', 'cgt-translate'); ?>');
                $('#cgt-test-progress').show();
                updateProgress('Running timeout diagnostics...', 'info');

                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'cgt_test_timeout_diagnostic',
                        nonce: '<?php echo wp_create_nonce('cgt_test_translate_nonce'); ?>'
                    },
                    timeout: 30000, // 30 seconds for the diagnostic itself
                    success: function(response) {
                        if (response.success) {
                            updateProgress('Diagnostic completed!', 'success');
                            showDiagnosticResults(response.data);
                        } else {
                            updateProgress('Diagnostic failed: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'), 'error');
                        }
                    },
                    error: function(xhr, status, error) {
                        updateProgress('Diagnostic request failed: ' + error, 'error');
                    },
                    complete: function() {
                        $('#cgt-test-diagnostic-btn').prop('disabled', false).text('<?php _e('Test Timeouts', 'cgt-translate'); ?>');
                    }
                });
            }

            function stopTestTranslation() {
                if (currentRequest) {
                    currentRequest.abort();
                }
                updateProgress('Stopping translation...', 'info');
            }

            function finishTranslation() {
                translationInProgress = false;
                $('#cgt-test-translate-btn').prop('disabled', false).text('<?php _e('Start Translation', 'cgt-translate'); ?>');
                $('#cgt-test-stop-btn').hide();
                currentRequest = null;
            }

            function updateProgress(message, type) {
                const timestamp = new Date().toLocaleTimeString();
                const statusClass = type === 'error' ? 'notice-error' : (type === 'success' ? 'notice-success' : 'notice-info');
                const progressHtml = '<div class="notice ' + statusClass + ' inline"><p><strong>' + timestamp + ':</strong> ' + message + '</p></div>';
                $('#cgt-test-progress-content').append(progressHtml);
                $('#cgt-test-progress-content').scrollTop($('#cgt-test-progress-content')[0].scrollHeight);
            }

            function showAnalysisResults(analysis) {
                const recommendation = analysis.recommendation.toUpperCase();
                const recommendationColor = 
                    recommendation === 'BATCH' ? '#28a745' : 
                    recommendation === 'INDIVIDUAL' ? '#ffc107' : '#6c757d';

                let blockTypesHtml = '';
                if (Object.keys(analysis.block_types).length > 0) {
                    blockTypesHtml = Object.entries(analysis.block_types)
                        .map(([type, count]) => type + ': ' + count)
                        .join('<br>');
                } else {
                    blockTypesHtml = '<?php _e('No blocks found', 'cgt-translate'); ?>';
                }

                let strategyText = '';
                if (recommendation === 'BATCH') {
                    strategyText = '<?php _e('This content contains only standard Gutenberg blocks and can be translated in a single request for better speed and consistency.', 'cgt-translate'); ?>';
                } else if (recommendation === 'INDIVIDUAL') {
                    strategyText = '<?php _e('This content contains custom or ACF blocks that require individual block translation to maintain formatting.', 'cgt-translate'); ?>';
                } else {
                    strategyText = '<?php _e('This content uses legacy HTML and should be translated as a single text block.', 'cgt-translate'); ?>';
                }

                const analysisHtml = 
                    '<div style="background: #f8f9fa; padding: 15px; border-radius: 4px; margin-bottom: 15px;">' +
                        '<h4 style="margin-top: 0; color: ' + recommendationColor + ';"><?php _e('Recommendation: ', 'cgt-translate'); ?>' + recommendation + ' <?php _e('TRANSLATION', 'cgt-translate'); ?></h4>' +
                        '<p><strong><?php _e('Reason:', 'cgt-translate'); ?></strong> ' + analysis.reason + '</p>' +
                        '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px;">' +
                            '<div>' +
                                '<strong><?php _e('Blocks Found:', 'cgt-translate'); ?></strong><br>' +
                                '<?php _e('Total:', 'cgt-translate'); ?> ' + analysis.block_count + '<br>' +
                                '<?php _e('Core Gutenberg:', 'cgt-translate'); ?> ' + analysis.core_gutenberg_blocks + '<br>' +
                                '<?php _e('Custom Blocks:', 'cgt-translate'); ?> ' + analysis.custom_blocks + '<br>' +
                                '<?php _e('ACF Blocks:', 'cgt-translate'); ?> ' + analysis.acf_blocks +
                            '</div>' +
                            '<div>' +
                                '<strong><?php _e('Block Types:', 'cgt-translate'); ?></strong><br>' +
                                blockTypesHtml +
                            '</div>' +
                        '</div>' +
                        '<div style="margin-top: 15px; padding: 10px; background: white; border-radius: 4px;">' +
                            '<strong><?php _e('Translation Strategy:', 'cgt-translate'); ?></strong><br>' +
                            strategyText +
                        '</div>' +
                    '</div>';
                    
                $('#cgt-test-results-content').html(analysisHtml);
                $('#cgt-test-results').show();
            }

            function showDiagnosticResults(data) {
                let timeoutConfigHtml = '';
                if (data.diagnostic_info.cgt_timeouts) {
                    timeoutConfigHtml = Object.entries(data.diagnostic_info.cgt_timeouts)
                        .map(([key, value]) => '• ' + key + ': ' + value + 's')
                        .join('<br>');
                }

                let errorInfo = '';
                if (data.test_result.error) {
                    errorInfo = '<br>• Error: ' + data.test_result.error;
                }

                const diagnosticHtml = 
                    '<div style="background: #f8f9fa; padding: 15px; border-radius: 4px;">' +
                        '<h4 style="margin-top: 0;"><?php _e('Server Configuration', 'cgt-translate'); ?></h4>' +
                        '<div style="font-family: monospace; font-size: 12px;">' +
                            '<strong>CGT Timeout Configuration:</strong><br>' +
                            timeoutConfigHtml + '<br><br>' +
                            '<strong>PHP Configuration:</strong><br>' +
                            '• Max Execution Time: ' + data.diagnostic_info.php_max_execution_time + 's<br>' +
                            '• Socket Timeout: ' + data.diagnostic_info.php_default_socket_timeout + 's<br>' +
                            '• Memory Limit: ' + data.diagnostic_info.php_memory_limit + '<br>' +
                            '• Version: ' + data.diagnostic_info.php_version + '<br><br>' +
                            '<strong>WordPress HTTP (Filter Tests):</strong><br>' +
                            '• Default Timeout: ' + data.diagnostic_info.wordpress_default_timeout + 's<br>' +
                            '• OpenAI Applied Timeout: ' + data.diagnostic_info.openai_applied_timeout + 's<br>' +
                            '• GitHub Applied Timeout: ' + data.diagnostic_info.github_applied_timeout + 's<br>' +
                            '• Test URL Applied Timeout: ' + data.diagnostic_info.test_applied_timeout + 's<br>' +
                            '• Filter Priority: ' + data.diagnostic_info.filter_priority + '<br><br>' +
                            '<strong>Server:</strong><br>' +
                            '• Software: ' + data.diagnostic_info.server_software + '<br>' +
                            '• cURL Version: ' + data.diagnostic_info.curl_version + '<br><br>' +
                            '<strong>Test Request (5s delay):</strong><br>' +
                            '• Success: ' + (data.test_result.success ? 'YES' : 'NO') + '<br>' +
                            '• Duration: ' + data.test_result.duration + 's' + errorInfo +
                        '</div>' +
                    '</div>';
                    
                $('#cgt-test-results-content').html(diagnosticHtml);
                $('#cgt-test-results').show();
            }

            function showResults(translatedContent, originalContent, sourceLang, targetLang) {
                const resultsHtml = 
                    '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 15px;">' +
                        '<div>' +
                            '<h4><?php _e('Original Content', 'cgt-translate'); ?> (' + sourceLang + ')</h4>' +
                            '<textarea readonly style="width: 100%; height: 300px; font-family: monospace;">' + originalContent + '</textarea>' +
                        '</div>' +
                        '<div>' +
                            '<h4><?php _e('Translated Content', 'cgt-translate'); ?> (' + targetLang + ')</h4>' +
                            '<textarea readonly style="width: 100%; height: 300px; font-family: monospace;">' + translatedContent + '</textarea>' +
                        '</div>' +
                    '</div>';
                    
                $('#cgt-test-results-content').html(resultsHtml);
                $('#cgt-test-results').show();
            }
        });
        </script>
        <?php
    }

    /**
     * Get available languages for the dropdowns
     */
    private function get_available_languages() {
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
                return array_keys($pll_names);
            }
        }

        // Try to get custom languages from settings
        $custom_languages = get_option('cgt_custom_languages', '');
        if (!empty($custom_languages)) {
            $custom_lang_codes = array();
            
            if (is_string($custom_languages)) {
                $lines = explode("\n", $custom_languages);
                
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    
                    if (strpos($line, ':') !== false) {
                        list($code, $name) = explode(':', $line, 2);
                        $code = trim($code);
                        $name = trim($name);
                        
                        if (!empty($code) && !empty($name)) {
                            $custom_lang_codes[] = $code;
                        }
                    }
                }
            } else if (is_array($custom_languages)) {
                foreach ($custom_languages as $language_config) {
                    if (isset($language_config['language']) && !empty($language_config['language'])) {
                        $code = $language_config['language'];
                        $variant = isset($language_config['variant']) ? $language_config['variant'] : '';
                        
                        $final_code = !empty($variant) ? $variant : $code;
                        $custom_lang_codes[] = $final_code;
                    }
                }
            }
            
            if (!empty($custom_lang_codes)) {
                return $custom_lang_codes;
            }
        }

        // Fallback to default language codes
        return array('en', 'es', 'ru');
    }

    /**
     * Handle test translation AJAX request
     */
    public function handle_test_translate_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_test_translate_nonce') || !current_user_can('manage_options')) {
            wp_send_json_error('Security check failed');
        }

        $content = wp_kses_post($_POST['content']); // Allow HTML content for translation
        $source_lang = sanitize_text_field($_POST['source_lang']);
        $target_lang = sanitize_text_field($_POST['target_lang']);

        if (empty($content) || empty($source_lang) || empty($target_lang)) {
            wp_send_json_error('Missing required parameters');
        }

        cgt_log("Test translation started: {$source_lang} -> {$target_lang}");
        cgt_log("Content length: " . strlen($content));

        // Check if we should use batch translation
        $analysis = $this->content_analyzer->analyze_content($content);
        cgt_log("Content analysis: " . $analysis['recommendation'] . " - " . $analysis['reason']);

        if ($analysis['recommendation'] === 'batch') {
            cgt_log("Using batch translator for pure Gutenberg content");
            $translated_content = $this->batch_translator->translate_content_batch($content, $source_lang, $target_lang);
        } else {
            cgt_log("Using standard translation method");
            
            // Get translation prompt template
            $settings = CGT_Settings::get_instance();
            $template = get_option('cgt_translation_query_template', '');
            
            if (empty($template)) {
                $template = $settings->get_default_query_template();
            }
            
            // Replace language placeholders
            $prompt = str_replace(
                array('{source_lang}', '{target_lang}'),
                array($source_lang, $target_lang),
                $template
            );

            // Add the content to translate
            $full_prompt = $prompt . "\n\nContent to translate:\n" . $content;
            $translated_content = $this->api->translate_content($full_prompt);
        }

        if (is_wp_error($translated_content)) {
            cgt_log("Translation failed: " . $translated_content->get_error_message(), 'ERROR');
            wp_send_json_error($translated_content->get_error_message());
        }

        cgt_log("Translation completed successfully. Output length: " . strlen($translated_content));

        wp_send_json_success(array(
            'translated_content' => $translated_content,
            'original_content' => $content,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang
        ));
    }

    /**
     * Handle content analysis AJAX request
     */
    public function handle_analyze_test_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_test_translate_nonce') || !current_user_can('manage_options')) {
            wp_send_json_error('Security check failed');
        }

        $content = wp_kses_post($_POST['content']); // Allow HTML content for analysis

        if (empty($content)) {
            wp_send_json_error('No content provided');
        }

        cgt_log("Content analysis started for content length: " . strlen($content));

        $analysis = $this->content_analyzer->analyze_content($content);
        cgt_log("Content analysis completed: " . json_encode($analysis));

        wp_send_json_success($analysis);
    }

    /**
     * Handle timeout diagnostic test
     */
    public function handle_test_timeout_diagnostic() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_test_translate_nonce') || !current_user_can('manage_options')) {
            wp_send_json_error('Security check failed');
        }

        cgt_log("Starting timeout diagnostic test");

        // Get comprehensive diagnostic info from timeout manager
        $diagnostic_info = $this->timeout_manager->get_diagnostic_info();
        cgt_log("Diagnostic info collected: " . json_encode($diagnostic_info));

        // Test a simple HTTP request with timeout
        $start_time = microtime(true);
        $test_response = wp_remote_get('https://httpbin.org/delay/5', array( // 5 second delay endpoint
            'timeout' => 10,
        ));
        $end_time = microtime(true);
        $test_duration = round($end_time - $start_time, 2);

        $test_result = array(
            'success' => !is_wp_error($test_response),
            'duration' => $test_duration,
            'error' => is_wp_error($test_response) ? $test_response->get_error_message() : null,
        );

        cgt_log("Test HTTP request completed in {$test_duration}s: " . ($test_result['success'] ? 'SUCCESS' : 'FAILED'));

        wp_send_json_success(array(
            'diagnostic_info' => $diagnostic_info,
            'test_result' => $test_result,
        ));
    }
}

CGT_Test_Translation::get_instance();