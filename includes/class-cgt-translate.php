<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Translate {
    private static $instance = null;
    private $api;
    
    // Specialized translator instances
    private $title_translator;
    private $url_translator;
    private $yoast_translator;
    private $acf_translator;
    private $excerpt_translator;
    private $content_translator;
    private $block_translator;
    private $batch_translator;
    private $content_analyzer;

    /**
     * Private constructor to enforce singleton pattern.
     */
    private function __construct() {
        $this->api = CGT_API::get_instance();
        
        // Initialize specialized translators
        $this->title_translator = CGT_Title_Translator::get_instance();
        $this->url_translator = CGT_URL_Translator::get_instance();
        $this->yoast_translator = CGT_Yoast_Translator::get_instance();
        $this->acf_translator = CGT_ACF_Translator::get_instance();
        $this->excerpt_translator = CGT_Excerpt_Translator::get_instance();
        $this->content_translator = CGT_Content_Translator::get_instance();
        $this->block_translator = CGT_Block_Translator::get_instance();
        $this->batch_translator = CGT_Batch_Translator::get_instance();
        $this->content_analyzer = CGT_Content_Analyzer::get_instance();
    }

    /**
     * Get the custom translation query template with language substitution
     */
    private function get_translation_prompt($source_lang, $target_lang) {
        $template = get_option('cgt_translation_query_template', '');
        
        // If no custom template, get default from settings class
        if (empty($template)) {
            $settings = CGT_Settings::get_instance();
            $template = $settings->get_default_query_template();
        }
        
        // Replace language placeholders
        $prompt = str_replace(
            array('{source_lang}', '{target_lang}'),
            array($source_lang, $target_lang),
            $template
        );
        
        return $prompt;
    }


    function decode_all_unicode_escape_sequences($str) {
        // Decode Unicode escape sequences like \u003c to <
        $str = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', function ($matches) {
            return mb_convert_encoding(pack('H*', $matches[1]), 'UTF-8', 'UTF-16BE');
        }, $str);

        // Decode unescaped sequences like u003c to <
        $str = preg_replace_callback('/u([0-9a-fA-F]{4})/', function ($matches) {
            return mb_convert_encoding(pack('H*', $matches[1]), 'UTF-8', 'UTF-16BE');
        }, $str);

        // Remove unintended "rn" resulting from \r\n
        $str = str_replace(["\r", "\n"], '', $str);

        return $str;
    }


    /**
     * Retrieves the singleton instance.
     *
     * @return CGT_Translate
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Translates the post content.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated content or an error object.
     */
    public function translate_post_content($post_id, $source_lang, $target_lang) {
        cgt_log("=== STARTING CONTENT TRANSLATION ===");
        cgt_log("Post ID: {$post_id}, Source: {$source_lang}, Target: {$target_lang}");
        
        // Check if content contains Gutenberg blocks
        $original_content = get_post_field('post_content', $post_id);
        if (!$original_content) {
            cgt_log("No content found to translate for post {$post_id}", 'ERROR');
            return new WP_Error('no_content', 'No content found to translate.');
        }
        
        $has_blocks = has_blocks($original_content);
        cgt_log("Content has Gutenberg blocks: " . ($has_blocks ? 'YES' : 'NO'));
        
        // Analyze content to determine best translation strategy
        if ($has_blocks) {
            $analysis = $this->content_analyzer->analyze_post_content($post_id);
            cgt_log("Content analysis recommendation: " . $analysis['recommendation']);
            cgt_log("Analysis reason: " . $analysis['reason']);
            
            if ($analysis['recommendation'] === 'batch') {
                cgt_log("Using batch translation for pure Gutenberg content");
                $translated_content = $this->batch_translator->translate_post_content_batch($post_id, $source_lang, $target_lang);
                
                if (is_wp_error($translated_content)) {
                    cgt_log("Batch translation failed, falling back to individual block translation", 'WARNING');
                    $translated_content = $this->block_translator->translate_post_blocks_individually($post_id, $source_lang, $target_lang);
                }
                
                if (!is_wp_error($translated_content)) {
                    // Save using batch translator
                    $save_result = $this->batch_translator->update_post_content($post_id, $translated_content);
                    if (is_wp_error($save_result)) {
                        cgt_log("Batch save failed, trying block translator save", 'WARNING');
                        $save_result = $this->block_translator->update_post_content($post_id, $translated_content);
                    }
                } else {
                    $save_result = $translated_content; // Pass through the error
                }
            } else {
                cgt_log("Using individual block translation");
                $translated_content = $this->block_translator->translate_post_blocks_individually($post_id, $source_lang, $target_lang);
                
                if (is_wp_error($translated_content)) {
                    return $translated_content;
                }
                
                // Save the translated content
                $save_result = $this->block_translator->update_post_content($post_id, $translated_content);
                if (is_wp_error($save_result)) {
                    return $save_result;
                }
            }
            
            // Check if we have save_result from batch translation
            if (isset($save_result) && is_wp_error($save_result)) {
                return $save_result;
            }
        } else {
            cgt_log("Content has no blocks, delegating to content translator");
            $translated_content = $this->content_translator->translate_post_content($post_id, $source_lang, $target_lang, false);
            
            if (is_wp_error($translated_content)) {
                return $translated_content;
            }
            
            // Save the translated content
            $save_result = $this->content_translator->update_post_content($post_id, $translated_content);
            if (is_wp_error($save_result)) {
                return $save_result;
            }
        }

        cgt_log("Content translation completed successfully for post {$post_id}");
        cgt_log("=== CONTENT TRANSLATION COMPLETED ===");
        
        return $translated_content;
    }

    /**
     * Detect if this is a staging environment
     */
    private function is_staging_environment() {
        $site_url = site_url();
        $server_name = $_SERVER['SERVER_NAME'] ?? '';
        
        // Common staging indicators
        $staging_indicators = array(
            'staging', 'dev', 'test', 'demo', 'preview', 'beta', 'alpha',
            'clixsysites.com', 'wpengine', 'pantheon', 'kinsta', 'local'
        );
        
        foreach ($staging_indicators as $indicator) {
            if (strpos(strtolower($site_url), $indicator) !== false ||
                strpos(strtolower($server_name), $indicator) !== false) {
                return true;
            }
        }
        
        // Check environment constants
        if (defined('WP_ENV') && in_array(WP_ENV, array('staging', 'development', 'dev', 'test'))) {
            return true;
        }
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            return true;
        }
        
        return false;
    }

    /**
     * Translates ACF fields.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error Success message or an error object.
     */
    /**
     * Facade method: Delegates to specialized ACF translator
     */
    public function translate_acf_fields($post_id, $source_lang, $target_lang) {
        return $this->acf_translator->translate_acf_fields($post_id, $source_lang, $target_lang);
    }

    /**
     * Translates the post excerpt.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated excerpt or an error object.
     */
    /**
     * Facade method: Delegates to specialized excerpt translator
     */
    public function translate_excerpt($post_id, $source_lang, $target_lang) {
        $translated_excerpt = $this->excerpt_translator->translate_excerpt($post_id, $source_lang, $target_lang);
        
        if (is_wp_error($translated_excerpt)) {
            return $translated_excerpt;
        }

        // Update the excerpt
        $update_result = $this->excerpt_translator->update_post_excerpt($post_id, $translated_excerpt);
        
        if (is_wp_error($update_result)) {
            return $update_result;
        }

        return $translated_excerpt;
    }

    /**
     * Translates the post URL slug.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated URL slug or an error object.
     */
    public function translate_url($post_id, $source_lang, $target_lang) {
        return $this->url_translator->translate_url($post_id, $source_lang, $target_lang);
    }

    /**
     * Translates Yoast SEO meta fields.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error Success message or an error object.
     */
    public function translate_yoast_fields($post_id, $source_lang, $target_lang) {
        if (!defined('WPSEO_VERSION')) {
            return new WP_Error('yoast_not_active', 'Yoast SEO is not active.');
        }

        $yoast_fields = array(
            '_yoast_wpseo_title',
            '_yoast_wpseo_metadesc',
            '_yoast_wpseo_focuskw',
            '_yoast_wpseo_linkdex',
            '_yoast_wpseo_meta-robots-noindex',
            '_yoast_wpseo_meta-robots-nofollow',
        );

        $fields = array();
        foreach ($yoast_fields as $field_key) {
            $value = get_post_meta($post_id, $field_key, true);
            if ($value) {
                $fields[$field_key] = $value;
            }
        }

        if (empty($fields)) {
            return new WP_Error('no_yoast_fields', 'No Yoast meta fields found.');
        }

        // Encode fields as JSON
        $fields_json = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($fields_json === false) {
            return new WP_Error('json_encode_error', 'Failed to encode Yoast fields as JSON.');
        }

        // Craft the prompt with explicit instructions for the 'fields' key
        $prompt = "Translate the following Yoast SEO meta fields from {$source_lang} to {$target_lang}. Return the translated fields in JSON format with a top-level key 'fields', maintaining the original field keys. Ensure that the JSON structure is preserved and all strings are properly translated.
    
        Content:
        {$fields_json}
        
        Example Output:
        ```json
        {
            \"fields\": {
                \"_yoast_wpseo_title\": \"Translated Title\",
                \"_yoast_wpseo_metadesc\": \"Translated Meta Description\",
                \"_yoast_wpseo_focuskw\": \"Translated Focus Keyword\"
            }
        }```";

        // Call API to translate
        $translated_content = $this->api->translate_content($prompt);

        // Log the raw response for debugging
        error_log('Translated Yoast Content: ' . $translated_content);

        if (is_wp_error($translated_content)) {
            return $translated_content;
        }

        // Extract 'fields' from JSON
        $translated_data = $this->extract_json($translated_content, 'fields');
        if (is_wp_error($translated_data)) {
            return $translated_data;
        }

        // Update Yoast fields
        foreach ($translated_data['fields'] as $field_key => $translated_value) {
            update_post_meta($post_id, $field_key, $translated_value);
        }

        return $translated_data['fields'];
    }


    /**
     * Translates the post title.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated title or an error object.
     */
    /**
     * Facade method: Delegates to specialized title translator
     */
    public function translate_title($post_id, $source_lang, $target_lang) {
        $translated_title = $this->title_translator->translate_title($post_id, $source_lang, $target_lang);
        
        if (is_wp_error($translated_title)) {
            return $translated_title;
        }

        // Update the post title
        $update_result = $this->title_translator->update_post_title($post_id, $translated_title);
        
        if (is_wp_error($update_result)) {
            return $update_result;
        }

        return $translated_title;
    }

    /**
     * Updates meta fields based on user input.
     *
     * @param int    $post_id The ID of the post to update.
     * @param string $field   The meta field to update.
     * @param mixed  $value   The value to set.
     *
     * @return void
     */
    public function update_meta_field($post_id, $field, $value) {
        if ($field === '_cgt_translated_page') {
            $value = $value === '1' ? '1' : '0';
            update_post_meta($post_id, $field, $value);
        } elseif ($field === '_cgt_canonical_page_url') {
            $value = intval($value);
            update_post_meta($post_id, $field, $value);
        }
    }

    /**
     * Extracts JSON data from the API response.
     *
     * @param string $text The raw text response from the API.
     * @param string $key  The key to extract from the JSON (default 'content').
     *
     * @return array|WP_Error The decoded JSON data or an error object.
     */
    private function extract_json($text, $key = 'content') {
        // Attempt to extract JSON within ```json ... ```
        if (preg_match('/```json\s*(\{.*\})\s*```/s', $text, $matches)) {
            $json_text = $matches[1];
        } else {
            // Fallback: Extract JSON between the first { and last }
            $json_start = strpos($text, '{');
            $json_end = strrpos($text, '}');

            if ($json_start === false || $json_end === false) {
                error_log("JSON Extraction Error: Failed to locate JSON braces in response.");
                return new WP_Error('json_extract_error', 'Failed to extract JSON.');
            }

            $json_text = substr($text, $json_start, $json_end - $json_start + 1);
        }

        // Decode the JSON
        $decoded = json_decode($json_text, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("JSON Decode Error: " . json_last_error_msg());
            return new WP_Error('json_decode_error', json_last_error_msg());
        }

        if (!isset($decoded[$key])) {
            error_log("JSON Structure Error: '{$key}' key not found in the decoded JSON.");
            return new WP_Error('invalid_json', "JSON does not contain '{$key}'.");
        }

        return $decoded;
    }
    
    /**
     * Extract JSON response from API, handling various formats
     */
    private function extract_json_response($response) {
        // Clean the response first
        $response = trim($response);
        
        // First try to extract from ```json code blocks
        if (preg_match('/```json\s*(\{.*?\})\s*```/s', $response, $matches)) {
            $json_text = $matches[1];
        } elseif (preg_match('/```json\s*(\[.*?\])\s*```/s', $response, $matches)) {
            $json_text = $matches[1];
        } else {
            // Try to find JSON in the response - look for both arrays and objects
            $json_start = strpos($response, '[');
            $object_start = strpos($response, '{');
            
            // Choose the first occurrence
            if ($json_start !== false && ($object_start === false || $json_start < $object_start)) {
                $json_end = $this->find_matching_bracket($response, $json_start, '[', ']');
                if ($json_end !== false) {
                    $json_text = substr($response, $json_start, $json_end - $json_start + 1);
                }
            } elseif ($object_start !== false) {
                $json_end = $this->find_matching_bracket($response, $object_start, '{', '}');
                if ($json_end !== false) {
                    $json_text = substr($response, $object_start, $json_end - $object_start + 1);
                }
            }
            
            if (!isset($json_text)) {
                return new WP_Error('no_json_found', 'No JSON found in response: ' . substr($response, 0, 200));
            }
        }
        
        // Clean up common JSON issues
        $json_text = $this->clean_json_text($json_text);
        
        $decoded = json_decode($json_text, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            cgt_log("JSON decode error: " . json_last_error_msg() . " for text: " . substr($json_text, 0, 500), 'WARNING');
            return new WP_Error('json_decode_error', 'JSON decode error: ' . json_last_error_msg() . '. JSON text: ' . substr($json_text, 0, 200));
        }
        
        return $decoded;
    }
    
    /**
     * Find matching bracket in JSON text
     */
    private function find_matching_bracket($text, $start, $open_bracket, $close_bracket) {
        $depth = 0;
        $in_string = false;
        $escape_next = false;
        
        for ($i = $start; $i < strlen($text); $i++) {
            $char = $text[$i];
            
            if ($escape_next) {
                $escape_next = false;
                continue;
            }
            
            if ($char === '\\') {
                $escape_next = true;
                continue;
            }
            
            if ($char === '"' && !$escape_next) {
                $in_string = !$in_string;
                continue;
            }
            
            if (!$in_string) {
                if ($char === $open_bracket) {
                    $depth++;
                } elseif ($char === $close_bracket) {
                    $depth--;
                    if ($depth === 0) {
                        return $i;
                    }
                }
            }
        }
        
        return false;
    }
    
    /**
     * Clean JSON text of common formatting issues
     */
    private function clean_json_text($json_text) {
        cgt_log("Cleaning JSON text - input: " . substr($json_text, 0, 200) . "...");
        
        // Remove potential trailing commas before closing brackets
        $json_text = preg_replace('/,(\s*[}\]])/', '$1', $json_text);
        
        // Fix the specific AI inconsistency we're seeing:
        // The AI randomly uses escaped \" and unescaped " in the same JSON
        // This creates patterns like: "blockName\": "value", \"attrs": "value"
        
        // Step 1: Normalize all field names to use unescaped quotes
        $json_text = preg_replace('/([{\s,])"([^"]+)\\":\s*/', '$1"$2": ', $json_text);
        $json_text = preg_replace('/([{\s,])\\"([^"]+)":\s*/', '$1"$2": ', $json_text);
        
        // Step 2: Fix HTML content by escaping quotes inside HTML attributes
        // Find innerHTML and innerContent values and fix the quotes inside them
        $json_text = preg_replace_callback(
            '/"(innerHTML|innerContent)":\s*"([^"]*(?:\\.[^"]*)*)"/',
            function($matches) {
                $field = $matches[1];
                $content = $matches[2];
                
                // Fix unescaped quotes in HTML attributes
                $content = preg_replace('/([a-zA-Z-]+)="([^"]*)"/', '$1=\\"$2\\"', $content);
                
                return '"' . $field . '": "' . $content . '"';
            },
            $json_text
        );
        
        // Step 3: Fix array content
        $json_text = preg_replace_callback(
            '/"(innerContent)":\s*\[([^\]]*)\]/',
            function($matches) {
                $field = $matches[1];
                $array_content = $matches[2];
                
                // Fix quotes in array elements
                $array_content = preg_replace('/([a-zA-Z-]+)="([^"]*)"/', '$1=\\"$2\\"', $array_content);
                
                return '"' . $field . '": [' . $array_content . ']';
            },
            $json_text
        );
        
        // Apply unicode decoding to fix escaped characters
        $json_text = $this->decode_all_unicode_escape_sequences($json_text);
        
        cgt_log("Cleaning JSON text - output: " . substr($json_text, 0, 200) . "...");
        
        return $json_text;
    }
    
    /**
     * Resolve translated parent page URL for proper child page URL construction
     * Delegates to CGT_URL_Translator for actual logic.
     * 
     * @param int $post_id Child post ID
     * @param string $target_lang Target language
     * @return string|false Translated parent URL or false if not found
     */
    public function resolve_translated_parent_url($post_id, $target_lang) {
        return $this->url_translator->resolve_translated_parent_url($post_id, $target_lang);
    }

    /**
     * Get full hierarchy of translated parent URLs
     * Delegates to CGT_URL_Translator for actual logic.
     * 
     * @param int $post_id Child post ID
     * @param string $target_lang Target language
     * @return array Array of parent URLs from root to immediate parent
     */
    public function get_translated_parent_hierarchy($post_id, $target_lang) {
        return $this->url_translator->get_translated_parent_hierarchy($post_id, $target_lang);
    }

    /**
     * Log server environment information for debugging streaming issues
     */
    private function log_streaming_environment() {
        $env_info = array(
            'Server Software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'PHP SAPI' => php_sapi_name(),
            'FastCGI Available' => function_exists('fastcgi_finish_request') ? 'Yes' : 'No',
            'Output Buffering' => ini_get('output_buffering') ? 'Enabled (' . ini_get('output_buffering') . ')' : 'Disabled',
            'Implicit Flush' => ini_get('implicit_flush') ? 'Enabled' : 'Disabled',
            'OB Handlers' => implode(', ', ob_list_handlers()) ?: 'None',
            'Current OB Level' => ob_get_level(),
            'Headers Sent' => headers_sent() ? 'Yes' : 'No'
        );
        
        cgt_log("STREAMING ENVIRONMENT: " . print_r($env_info, true));
        
        // Check for common production buffering issues
        if (strpos($_SERVER['SERVER_SOFTWARE'] ?? '', 'cloudflare') !== false) {
            cgt_log("WARNING: CloudFlare detected - streaming may be buffered", 'WARNING');
        }
        
        if (php_sapi_name() === 'fpm-fcgi' && !function_exists('fastcgi_finish_request')) {
            cgt_log("WARNING: PHP-FPM without fastcgi_finish_request - streaming may not work", 'WARNING');
        }
    }
    
    /**
     * Debug function to log blocks content that would be sent to AI model
     * Does not perform translation, only logs what would be translated
     *
     * @param int $post_id The post ID to analyze
     * @return array Debug information about the blocks
     */
    public function debug_log_blocks_content($post_id) {
        cgt_log("=== DEBUGGING BLOCKS CONTENT FOR POST {$post_id} ===");
        
        // Get post content
        $original_content = get_post_field('post_content', $post_id);
        if (!$original_content) {
            cgt_log("ERROR: No content found for post {$post_id}");
            return array('error' => 'No content found');
        }
        
        cgt_log("Raw content length: " . strlen($original_content) . " characters");
        cgt_log("Raw content preview (first 200 chars): " . substr($original_content, 0, 200));
        
        // Parse blocks
        $blocks = parse_blocks($original_content);
        $total_blocks = count($blocks);
        cgt_log("Total blocks found: {$total_blocks}");
        
        $debug_info = array(
            'post_id' => $post_id,
            'content_length' => strlen($original_content),
            'total_blocks' => $total_blocks,
            'blocks_analysis' => array()
        );
        
        foreach ($blocks as $index => $block) {
            $block_name = $block['blockName'] ?? 'null';
            
            // Get the raw serialized block content as it appears in the post
            $raw_block_content = serialize_block($block);
            
            // Log in the requested format: block name - raw serialized block
            cgt_log("{$block_name} - {$raw_block_content}");
            
            // Store block info for return data
            $block_info = array(
                'index' => $index,
                'blockName' => $block_name,
                'raw_content' => $raw_block_content,
                'content_length' => strlen($raw_block_content),
                'has_innerBlocks' => isset($block['innerBlocks']) && !empty($block['innerBlocks']),
                'innerBlocks_count' => isset($block['innerBlocks']) ? count($block['innerBlocks']) : 0
            );
            
            // Handle nested blocks
            if (isset($block['innerBlocks']) && !empty($block['innerBlocks'])) {
                cgt_log("  └─ Has {$block_info['innerBlocks_count']} nested blocks:");
                $this->debug_log_nested_blocks($block['innerBlocks'], 1);
            }
            
            $debug_info['blocks_analysis'][] = $block_info;
        }
        
        // Summary
        cgt_log("=== SUMMARY ===");
        cgt_log("Post {$post_id} has {$total_blocks} blocks ready for translation");
        cgt_log("Content would be processed " . ($total_blocks > 30 ? "in parallel batches" : "individually"));
        cgt_log("=== END DEBUG ===");
        
        return $debug_info;
    }
    
    /**
     * Helper function to log nested blocks recursively
     *
     * @param array $nested_blocks The nested blocks to log
     * @param int $indent_level The indentation level for logging
     */
    private function debug_log_nested_blocks($nested_blocks, $indent_level = 1) {
        $indent = str_repeat('  ', $indent_level);
        
        foreach ($nested_blocks as $nested_block) {
            $block_name = $nested_block['blockName'] ?? 'null';
            
            // Get the raw serialized block content as it appears in the post
            $raw_block_content = serialize_block($nested_block);
            
            // Log in the same format: block name - raw serialized block
            cgt_log($indent . "{$block_name} - {$raw_block_content}");
            
            // Handle further nested blocks
            if (isset($nested_block['innerBlocks']) && !empty($nested_block['innerBlocks'])) {
                cgt_log($indent . "  └─ Has " . count($nested_block['innerBlocks']) . " further nested blocks:");
                $this->debug_log_nested_blocks($nested_block['innerBlocks'], $indent_level + 1);
            }
        }
    }
    
    /**
     * Simple block-by-block translation function
     * Sends each serialized block to AI and expects translated block back in same format
     *
     * @param int $post_id The post ID to translate
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string|WP_Error Translated content or error
     */
    public function translate_post_blocks_individually($post_id, $source_lang, $target_lang) {
        return $this->block_translator->translate_post_blocks_individually($post_id, $source_lang, $target_lang);
    }
    
    /**
     * Debug function to test translation with a specific post and log all AI conversations
     * This function is perfect for debugging translation issues
     *
     * @param int $post_id The post ID to test translation on
     * @param string $source_lang Source language (default: 'en')
     * @param string $target_lang Target language (default: 'es')
     * @return array Debug results with detailed logs
     */
    public function debug_translation_with_full_logs($post_id, $source_lang = 'en', $target_lang = 'es') {
        cgt_log("############################################");
        cgt_log("### STARTING FULL TRANSLATION DEBUG ###");
        cgt_log("############################################");
        cgt_log("POST ID: {$post_id}");
        cgt_log("SOURCE LANGUAGE: {$source_lang}");
        cgt_log("TARGET LANGUAGE: {$target_lang}");
        cgt_log("TIMESTAMP: " . current_time('Y-m-d H:i:s'));
        cgt_log("");
        
        $debug_results = array(
            'post_id' => $post_id,
            'source_lang' => $source_lang,
            'target_lang' => $target_lang,
            'started_at' => current_time('Y-m-d H:i:s'),
            'blocks_processed' => 0,
            'blocks_translated' => 0,
            'blocks_failed' => 0,
            'errors' => array(),
            'success' => false,
            'final_content' => ''
        );
        
        // Get original content
        $original_content = get_post_field('post_content', $post_id);
        if (!$original_content) {
            $error = "No content found for post {$post_id}";
            cgt_log("ERROR: {$error}");
            $debug_results['errors'][] = $error;
            cgt_log("### TRANSLATION DEBUG ENDED (NO CONTENT) ###");
            return $debug_results;
        }
        
        cgt_log("ORIGINAL CONTENT LENGTH: " . strlen($original_content) . " characters");
        cgt_log("ORIGINAL CONTENT PREVIEW:");
        cgt_log(substr($original_content, 0, 500) . "...");
        cgt_log("");
        
        // Parse blocks
        $blocks = parse_blocks($original_content);
        $total_blocks = count($blocks);
        $debug_results['total_blocks'] = $total_blocks;
        
        cgt_log("TOTAL BLOCKS FOUND: {$total_blocks}");
        cgt_log("");
        
        $translated_blocks = array();
        
        foreach ($blocks as $index => $block) {
            $block_name = $block['blockName'] ?? 'null';
            
            cgt_log("----------------------------------------");
            cgt_log("PROCESSING BLOCK {$index}: {$block_name}");
            cgt_log("----------------------------------------");
            
            $debug_results['blocks_processed']++;
            
            // Get serialized block content
            $serialized_block = serialize_block($block);
            cgt_log("SERIALIZED BLOCK:");
            cgt_log($serialized_block);
            cgt_log("BLOCK LENGTH: " . strlen($serialized_block) . " characters");
            
            // Skip empty blocks (same logic as main translation function)
            if ($this->is_empty_block_debug($serialized_block)) {
                cgt_log("SKIPPING EMPTY/WHITESPACE BLOCK - no translation needed");
                $translated_blocks[] = $serialized_block;
                cgt_log("BLOCK {$index} PROCESSING COMPLETE (SKIPPED)");
                cgt_log("");
                continue;
            }
            
            cgt_log("");
            
            // Translate the block (this will log the full AI conversation)
            $translated_block = $this->translate_single_serialized_block_debug($serialized_block, $source_lang, $target_lang);
            
            if (is_wp_error($translated_block)) {
                $error_msg = "Block {$index} ({$block_name}) failed: " . $translated_block->get_error_message();
                cgt_log("BLOCK TRANSLATION FAILED: " . $error_msg);
                $debug_results['errors'][] = $error_msg;
                $debug_results['blocks_failed']++;
                
                // Keep original block
                $translated_blocks[] = $serialized_block;
                cgt_log("KEEPING ORIGINAL BLOCK");
            } else {
                cgt_log("BLOCK TRANSLATION SUCCESSFUL");
                $debug_results['blocks_translated']++;
                $translated_blocks[] = $translated_block;
                
                cgt_log("FINAL TRANSLATED BLOCK:");
                cgt_log($translated_block);
            }
            
            cgt_log("BLOCK {$index} PROCESSING COMPLETE");
            cgt_log("");
        }
        
        // Combine all translated blocks
        $final_translated_content = implode("\n\n", $translated_blocks);
        $debug_results['final_content'] = $final_translated_content;
        $debug_results['final_content_length'] = strlen($final_translated_content);
        
        cgt_log("========================================");
        cgt_log("TRANSLATION SUMMARY:");
        cgt_log("Total Blocks: {$total_blocks}");
        cgt_log("Blocks Processed: " . $debug_results['blocks_processed']);
        cgt_log("Blocks Translated: " . $debug_results['blocks_translated']);
        cgt_log("Blocks Failed: " . $debug_results['blocks_failed']);
        cgt_log("Final Content Length: " . strlen($final_translated_content) . " characters");
        
        if ($debug_results['blocks_failed'] === 0) {
            $debug_results['success'] = true;
            cgt_log("STATUS: SUCCESS - All blocks translated successfully");
        } else {
            cgt_log("STATUS: PARTIAL SUCCESS - Some blocks failed translation");
        }
        
        cgt_log("");
        cgt_log("FINAL TRANSLATED CONTENT:");
        cgt_log($final_translated_content);
        
        $debug_results['completed_at'] = current_time('Y-m-d H:i:s');
        
        cgt_log("");
        cgt_log("############################################");
        cgt_log("###  TRANSLATION DEBUG COMPLETED  ###");
        cgt_log("############################################");
        
        return $debug_results;
    }
    
    /**
     * Quick debug function - just call this with a post ID for fast debugging
     * Usage: CGT_Translate::get_instance()->quick_debug_translation(123);
     *
     * @param int $post_id Post ID to debug
     * @param string $source_lang Source language
     * @param string $target_lang Target language
     */
    public function quick_debug_translation($post_id, $source_lang = 'en', $target_lang = 'es') {
        $result = $this->debug_translation_with_full_logs($post_id, $source_lang, $target_lang);
        
        // Also output a quick summary to the log
        cgt_log("=== QUICK DEBUG SUMMARY ===");
        cgt_log("Post {$post_id}: {$result['blocks_translated']}/{$result['total_blocks']} blocks translated successfully");
        if (!empty($result['errors'])) {
            cgt_log("ERRORS:");
            foreach ($result['errors'] as $error) {
                cgt_log("- {$error}");
            }
        }
        cgt_log("=== END QUICK SUMMARY ===");
        
        return $result;
    }

    /**
     * Save content with verification and retry mechanism
     * 
     * @param int $post_id Post ID to update
     * @param string $content Content to save
     * @param int $max_retries Maximum number of retry attempts (default: 3)
     * @return true|WP_Error True on success, WP_Error on failure
     */
    private function save_and_verify_content($post_id, $content, $max_retries = 3) {
        cgt_log("=== STARTING ROBUST CONTENT SAVE ===");
        cgt_log("Post ID: {$post_id}");
        cgt_log("Expected content length: " . strlen($content) . " characters");
        
        $expected_length = strlen($content);
        $expected_hash = md5($content);
        $attempt = 0;
        
        while ($attempt < $max_retries) {
            $attempt++;
            cgt_log("Save attempt {$attempt}/{$max_retries}");
            
            // Clear any potential caches before saving
            if ($attempt > 1) {
                clean_post_cache($post_id);
                wp_cache_delete($post_id, 'posts');
                cgt_log("Cleared post cache before retry");
            }
            
            // Try to save the content
            $save_success = false;
            
            if ($attempt === 1) {
                // First attempt: Use standard wp_update_post
                cgt_log("Using wp_update_post() method");
                $update_result = wp_update_post(wp_slash(array(
                    'ID'           => $post_id,
                    'post_content' => $content,
                )), true); // Return WP_Error on failure
                
                if (is_wp_error($update_result)) {
                    cgt_log("wp_update_post failed: " . $update_result->get_error_message(), 'ERROR');
                } else {
                    $save_success = true;
                    cgt_log("wp_update_post reported success");
                }
            } else {
                // Retry attempts: Use direct database update as fallback
                cgt_log("Using direct database update (fallback method)");
                global $wpdb;
                
                $db_result = $wpdb->update(
                    $wpdb->posts,
                    array(
                        'post_content' => wp_unslash($content),
                        'post_modified' => current_time('mysql'),
                        'post_modified_gmt' => current_time('mysql', 1)
                    ),
                    array('ID' => $post_id),
                    array('%s', '%s', '%s'),
                    array('%d')
                );
                
                if ($db_result === false) {
                    cgt_log("Direct database update failed: " . $wpdb->last_error, 'ERROR');
                } else {
                    $save_success = true;
                    cgt_log("Direct database update reported success (rows affected: {$db_result})");
                    
                    // Clear cache after direct DB update
                    clean_post_cache($post_id);
                    wp_cache_delete($post_id, 'posts');
                }
            }
            
            if (!$save_success) {
                cgt_log("Save operation failed, will retry", 'WARNING');
                
                if ($attempt < $max_retries) {
                    $wait_time = $attempt * 2; // Exponential backoff: 2s, 4s, 6s
                    cgt_log("Waiting {$wait_time} seconds before retry...");
                    sleep($wait_time);
                }
                continue;
            }
            
            // Wait a moment for database to commit
            usleep(500000); // 0.5 seconds
            
            // Verify the content was saved correctly
            cgt_log("Verifying saved content...");
            
            // Clear cache before verification
            clean_post_cache($post_id);
            wp_cache_delete($post_id, 'posts');
            
            // Get the saved content from database (bypassing cache)
            global $wpdb;
            $saved_content = $wpdb->get_var($wpdb->prepare(
                "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d",
                $post_id
            ));
            
            if ($saved_content === null) {
                cgt_log("ERROR: Could not retrieve saved content from database", 'ERROR');
                
                if ($attempt < $max_retries) {
                    cgt_log("Will retry save operation", 'WARNING');
                    sleep($attempt * 2);
                    continue;
                }
                
                return new WP_Error(
                    'content_save_verify_failed',
                    'Could not verify saved content after ' . $max_retries . ' attempts'
                );
            }
            
            $saved_length = strlen($saved_content);
            $saved_hash = md5($saved_content);
            
            cgt_log("Saved content length: {$saved_length} characters");
            cgt_log("Expected content hash: {$expected_hash}");
            cgt_log("Saved content hash: {$saved_hash}");
            
            // Check if content is empty
            if ($saved_length === 0) {
                cgt_log("ERROR: Saved content is empty!", 'ERROR');
                
                if ($attempt < $max_retries) {
                    cgt_log("Will retry save operation", 'WARNING');
                    sleep($attempt * 2);
                    continue;
                }
                
                return new WP_Error(
                    'content_save_empty',
                    'Saved content is empty after ' . $max_retries . ' attempts'
                );
            }
            
            // WordPress may apply transformations (autop, kses, etc.)
            // So we check if the content is "close enough" rather than exact match
            $length_difference = abs($saved_length - $expected_length);
            $length_tolerance = max(100, $expected_length * 0.02); // 2% or 100 chars tolerance
            
            cgt_log("Length difference: {$length_difference} characters (tolerance: {$length_tolerance})");
            
            // Check hash match (best case) or length similarity (good enough)
            if ($saved_hash === $expected_hash) {
                cgt_log("✓ Content hash matches exactly - save verified!", 'SUCCESS');
                cgt_log("=== ROBUST CONTENT SAVE SUCCESSFUL ===");
                return true;
            } elseif ($length_difference <= $length_tolerance) {
                cgt_log("✓ Content length is within tolerance - save verified!", 'SUCCESS');
                cgt_log("Note: Hash doesn't match (WordPress may have applied transformations)");
                
                // Log a sample comparison for debugging
                $expected_preview = substr($content, 0, 200);
                $saved_preview = substr($saved_content, 0, 200);
                cgt_log("Expected preview: {$expected_preview}...");
                cgt_log("Saved preview: {$saved_preview}...");
                
                // Check for major differences in content
                if ($this->content_has_major_differences($content, $saved_content)) {
                    cgt_log("WARNING: Detected major differences in content despite similar length", 'WARNING');
                    
                    if ($attempt < $max_retries) {
                        cgt_log("Will retry save operation due to major differences", 'WARNING');
                        sleep($attempt * 2);
                        continue;
                    }
                    
                    cgt_log("Accepting saved content after {$max_retries} attempts", 'WARNING');
                }
                
                cgt_log("=== ROBUST CONTENT SAVE SUCCESSFUL (WITH TRANSFORMATIONS) ===");
                return true;
            } else {
                cgt_log("ERROR: Content length mismatch exceeds tolerance", 'ERROR');
                cgt_log("Expected: {$expected_length} chars, Got: {$saved_length} chars, Diff: {$length_difference} chars");
                
                // Log more details for debugging
                $expected_preview = substr($content, 0, 500);
                $saved_preview = substr($saved_content, 0, 500);
                cgt_log("Expected content preview: {$expected_preview}...");
                cgt_log("Saved content preview: {$saved_preview}...");
                
                if ($attempt < $max_retries) {
                    $wait_time = $attempt * 2;
                    cgt_log("Will retry save operation in {$wait_time} seconds", 'WARNING');
                    sleep($wait_time);
                    continue;
                }
                
                return new WP_Error(
                    'content_save_mismatch',
                    "Content length mismatch after {$max_retries} attempts. Expected: {$expected_length}, Got: {$saved_length}"
                );
            }
        }
        
        // If we get here, all retries failed
        cgt_log("ERROR: All {$max_retries} save attempts failed", 'ERROR');
        return new WP_Error(
            'content_save_failed',
            "Failed to save content after {$max_retries} attempts"
        );
    }
    
    /**
     * Check if two content strings have major differences
     * Uses multiple heuristics to detect significant changes
     * 
     * @param string $expected Expected content
     * @param string $saved Saved content
     * @return bool True if major differences detected
     */
    private function content_has_major_differences($expected, $saved) {
        // Check 1: Compare first and last 500 characters
        $expected_start = substr($expected, 0, 500);
        $expected_end = substr($expected, -500);
        $saved_start = substr($saved, 0, 500);
        $saved_end = substr($saved, -500);
        
        $start_similarity = similar_text($expected_start, $saved_start, $start_percent);
        $end_similarity = similar_text($expected_end, $saved_end, $end_percent);
        
        if ($start_percent < 80 || $end_percent < 80) {
            cgt_log("Major difference detected: Start similarity: {$start_percent}%, End similarity: {$end_percent}%");
            return true;
        }
        
        // Check 2: Count Gutenberg blocks
        $expected_block_count = substr_count($expected, '<!-- wp:');
        $saved_block_count = substr_count($saved, '<!-- wp:');
        
        if ($expected_block_count > 0 && $saved_block_count !== $expected_block_count) {
            cgt_log("Major difference detected: Block count mismatch. Expected: {$expected_block_count}, Got: {$saved_block_count}");
            return true;
        }
        
        // Check 3: Compare paragraph counts (for non-block content)
        $expected_para_count = substr_count($expected, '<p>');
        $saved_para_count = substr_count($saved, '<p>');
        
        $para_diff = abs($expected_para_count - $saved_para_count);
        if ($expected_para_count > 0 && $para_diff > 2) {
            cgt_log("Major difference detected: Paragraph count mismatch. Expected: {$expected_para_count}, Got: {$saved_para_count}");
            return true;
        }
        
        // No major differences detected
        return false;
    }

    /**
     * Helper method for debug functions: Check if a block is empty
     * @param string $serialized_block The serialized block content
     * @return bool True if block is empty/whitespace only
     */
    private function is_empty_block_debug($serialized_block) {
        $trimmed = trim($serialized_block);
        
        if (empty($trimmed) || strlen($trimmed) <= 5) {
            return true;
        }
        
        if (preg_match('/^[\s\n\r]*$/', $serialized_block)) {
            return true;
        }
        
        if (strpos($serialized_block, '"blockName":null') !== false && strlen($trimmed) < 20) {
            return true;
        }
        
        if (strpos($serialized_block, "wp:fsb/flexible-spacer") !== false) {
            return true;
        }
        
        return false;
    }

    /**
     * Helper method for debug functions: Translate a single serialized block
     * @param string $serialized_block The serialized block content
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string|WP_Error Translated block or error
     */
    private function translate_single_serialized_block_debug($serialized_block, $source_lang, $target_lang) {
        // Convert language codes to full names for better AI understanding
        $language_names = array(
            'en' => 'English', 'es' => 'Spanish', 'fr' => 'French', 'de' => 'German',
            'it' => 'Italian', 'pt' => 'Portuguese', 'ru' => 'Russian', 'zh' => 'Chinese',
            'ja' => 'Japanese', 'ko' => 'Korean'
        );
        
        $source_language_name = isset($language_names[$source_lang]) ? $language_names[$source_lang] : $source_lang;
        $target_language_name = isset($language_names[$target_lang]) ? $language_names[$target_lang] : $target_lang;
        
        $prompt = "Translate the following WordPress block from {$source_language_name} to {$target_language_name}. Return the block in the exact same format with only the translatable text content translated. Keep all HTML structure, attributes, field names, and technical elements unchanged.\n\nBlock to translate:\n{$serialized_block}";
        
        $response = $this->api->translate_content($prompt);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $translated_content = trim($response);
        
        // Basic validation
        if (empty($translated_content) || !preg_match('/^<!--\s*wp:/', $translated_content)) {
            return new WP_Error('invalid_translation', 'AI returned invalid block format');
        }
        
        return $translated_content;
    }

}
