<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_ACF_Translator {
    private static $instance = null;
    private $api;

    private function __construct() {
        $this->api = CGT_API::get_instance();
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Translates ACF (Advanced Custom Fields) fields.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error Success message or an error object.
     */
    public function translate_acf_fields($post_id, $source_lang, $target_lang) {
        if (!function_exists('get_fields')) {
            return new WP_Error('acf_not_active', 'ACF is not active.');
        }

        $fields = get_fields($post_id);
        if (!$fields || empty($fields)) {
            cgt_log("No ACF fields found for post {$post_id}");
            return 'No ACF fields to translate.';
        }

        cgt_log("Found " . count($fields) . " ACF fields for post {$post_id}");

        // Filter out non-translatable fields
        $translatable_fields = $this->filter_translatable_fields($fields);
        
        if (empty($translatable_fields)) {
            cgt_log("No translatable ACF fields found for post {$post_id}");
            return 'No translatable ACF fields found.';
        }

        cgt_log("Found " . count($translatable_fields) . " translatable ACF fields");

        // Preprocess fields to handle newlines and formatting
        $preprocessed_fields = $this->preprocess_fields_for_translation($translatable_fields);

        // Encode fields as JSON
        $fields_json = json_encode($preprocessed_fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($fields_json === false) {
            return new WP_Error('json_encode_error', 'Failed to encode ACF fields as JSON.');
        }

        // Simplified prompt - just translate the data structure
        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

TASK: Translate ACF (Advanced Custom Fields) data

CRITICAL FORMATTING RULES:
1. Return ONLY a JSON object with the same exact structure
2. Translate only text content, keep everything else unchanged
3. Preserve all field names, IDs, URLs, numbers, booleans
4. For repeater fields: translate text in each row while keeping the array structure
5. For image/file fields: keep IDs and URLs, translate alt text and captions
6. PRESERVE ALL FORMATTING: Keep placeholders like [[NEWLINE]] and [[PARAGRAPH_BREAK]] exactly as they are
7. DO NOT convert placeholders to actual newlines or other characters
8. Return the data in the exact same format as provided

FORMATTING PRESERVATION:
- Keep [[NEWLINE]] as [[NEWLINE]]
- Keep [[PARAGRAPH_BREAK]] as [[PARAGRAPH_BREAK]]
- Do not replace these with actual line breaks or 'n' characters

WORDPRESS SHORTCODE RULES - EXTREMELY IMPORTANT:
- Do NOT modify, convert, or expand WordPress shortcodes in square brackets [shortcode]
- Do NOT convert shortcodes to HTML (NEVER change [embed] to <iframe>, [gallery] to <div>, etc.)
- Keep ALL shortcodes exactly as they appear: [embed], [gallery], [video], [contact-form-7], etc.
- Example: [embed width=\"900\"]https://vimeo.com/123[/embed] must stay exactly as [embed width=\"900\"]https://vimeo.com/123[/embed]
- Translate text content around shortcodes, but leave the shortcodes themselves unchanged
- This is critical for WordPress functionality - shortcodes must remain as shortcodes

ACF Data to translate:
{$fields_json}

Return the translated data as JSON only (no explanations, no markdown formatting):";

        // Call API to translate
        cgt_log("Sending ACF fields to AI for translation...");
        $translated_content = $this->api->translate_content($prompt);
        
        if (is_wp_error($translated_content)) {
            cgt_log("AI translation failed: " . $translated_content->get_error_message());
            return $translated_content;
        }

        // Parse the response - expect direct JSON
        $translated_data = $this->parse_response($translated_content);
        if (is_wp_error($translated_data)) {
            cgt_log("Failed to parse AI response: " . $translated_data->get_error_message());
            return $translated_data;
        }

        // Postprocess fields to restore proper formatting
        $postprocessed_data = $this->postprocess_fields_after_translation($translated_data);

        // Update ACF fields
        $updated_count = 0;
        foreach ($postprocessed_data as $field_key => $translated_value) {
            $success = update_field($field_key, $translated_value, $post_id);
            if ($success) {
                $updated_count++;
                cgt_log("Updated ACF field: {$field_key}");
            } else {
                cgt_log("Failed to update ACF field: {$field_key}");
            }
        }

        cgt_log("ACF Translation completed. Updated {$updated_count} fields.");
        return "ACF Translation successful! Updated {$updated_count} fields.";
    }

    /**
     * Get all ACF fields for a post
     *
     * @param int $post_id The post ID
     * @return array|false Array of ACF fields or false if none found
     */
    public function get_acf_fields($post_id) {
        if (!function_exists('get_fields')) {
            return false;
        }

        return get_fields($post_id);
    }

    /**
     * Update individual ACF field
     *
     * @param string     $field_key The ACF field key or name
     * @param mixed      $value     The field value
     * @param int        $post_id   The post ID
     * @return bool Success status
     */
    public function update_acf_field($field_key, $value, $post_id) {
        if (!function_exists('update_field')) {
            return false;
        }

        return update_field($field_key, $value, $post_id);
    }

    /**
     * Check if ACF plugin is active
     *
     * @return bool
     */
    public function is_acf_active() {
        return function_exists('get_fields') && function_exists('update_field');
    }

    /**
     * Filter out non-translatable ACF fields
     *
     * @param array $fields ACF fields array
     * @return array Filtered translatable fields
     */
    private function filter_translatable_fields($fields) {
        $translatable = array();
        
        foreach ($fields as $field_name => $field_value) {
            if ($this->is_field_translatable($field_value)) {
                $translatable[$field_name] = $field_value;
            } else {
                cgt_log("Skipping non-translatable ACF field: {$field_name}");
            }
        }
        
        return $translatable;
    }

    /**
     * Check if a field value is translatable
     *
     * @param mixed $value Field value
     * @return bool True if translatable
     */
    private function is_field_translatable($value) {
        // Translatable: strings with content
        if (is_string($value)) {
            return !empty(trim($value));
        }
        
        // Translatable: arrays (including repeater fields)
        if (is_array($value)) {
            return $this->array_has_translatable_content($value);
        }
        
        // Not translatable: numbers, booleans, null, objects
        return false;
    }

    /**
     * Check if an array has translatable content
     *
     * @param array $array Array to check
     * @return bool True if has translatable content
     */
    private function array_has_translatable_content($array) {
        foreach ($array as $key => $value) {
            if (is_string($value) && !empty(trim($value))) {
                return true;
            }
            if (is_array($value) && $this->array_has_translatable_content($value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Parse AI response and extract translated data
     *
     * @param string $response AI response
     * @return array|WP_Error Parsed data or error
     */
    private function parse_response($response) {
        // Clean up the response
        $response = trim($response);
        
        // Remove markdown code blocks if present
        $response = preg_replace('/```json\s*/', '', $response);
        $response = preg_replace('/\s*```$/', '', $response);
        $response = trim($response);
        
        // Log the cleaned response for debugging
        cgt_log("Cleaned AI response: " . substr($response, 0, 500) . (strlen($response) > 500 ? '...' : ''));
        
        // Try to decode JSON
        $decoded = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error_msg = "JSON decode error: " . json_last_error_msg();
            cgt_log("ACF Translation JSON Error: " . $error_msg);
            cgt_log("Raw response: " . $response);
            return new WP_Error('json_decode_error', $error_msg);
        }
        
        if (!is_array($decoded)) {
            return new WP_Error('invalid_response', 'Response is not a valid array');
        }
        
        return $decoded;
    }

    /**
     * Preprocess fields before translation to handle formatting
     *
     * @param array $fields Fields to preprocess
     * @return array Preprocessed fields
     */
    private function preprocess_fields_for_translation($fields) {
        return $this->process_fields_recursive($fields, 'preprocess');
    }

    /**
     * Postprocess fields after translation to restore formatting
     *
     * @param array $fields Fields to postprocess
     * @return array Postprocessed fields
     */
    private function postprocess_fields_after_translation($fields) {
        return $this->process_fields_recursive($fields, 'postprocess');
    }

    /**
     * Recursively process fields to handle newlines and formatting
     *
     * @param mixed $data Data to process
     * @param string $mode 'preprocess' or 'postprocess'
     * @return mixed Processed data
     */
    private function process_fields_recursive($data, $mode) {
        if (is_string($data)) {
            return $this->process_string_formatting($data, $mode);
        }
        
        if (is_array($data)) {
            $processed = array();
            foreach ($data as $key => $value) {
                $processed[$key] = $this->process_fields_recursive($value, $mode);
            }
            return $processed;
        }
        
        // Return non-string, non-array values as-is
        return $data;
    }

    /**
     * Process string formatting
     *
     * @param string $text Text to process
     * @param string $mode 'preprocess' or 'postprocess'
     * @return string Processed text
     */
    private function process_string_formatting($text, $mode) {
        if ($mode === 'preprocess') {
            // First convert video iframes to shortcode placeholders for better AI handling
            $text = $this->convert_iframes_to_shortcode_placeholders($text);
            
            // Convert newlines to placeholder
            $text = str_replace("\n", '[[NEWLINE]]', $text);
            $text = str_replace("\r\n", '[[NEWLINE]]', $text);
            $text = str_replace("\r", '[[NEWLINE]]', $text);
            
            // Also handle double newlines (paragraph breaks)
            $text = str_replace('[[NEWLINE]][[NEWLINE]]', '[[PARAGRAPH_BREAK]]', $text);
            
            return $text;
        } else {
            // After translation: Convert placeholders back to newlines
            $text = str_replace('[[PARAGRAPH_BREAK]]', "\n\n", $text);
            $text = str_replace('[[NEWLINE]]', "\n", $text);
            
            // Fix common AI mistakes with our placeholders
            $text = str_replace('[NEWLINE]', "\n", $text);
            $text = str_replace('[PARAGRAPH_BREAK]', "\n\n", $text);
            $text = str_replace('[[NEWLINE]', "\n", $text);
            $text = str_replace('[NEWLINE]]', "\n", $text);
            
            // Fix the "n" issue - sometimes AI outputs literal "n" instead of newlines
            $text = preg_replace('/\bn\b(?=\s*[A-Z]|\s*$)/', "\n", $text);
            
            // Clean up multiple consecutive newlines (max 2)
            $text = preg_replace('/\n{3,}/', "\n\n", $text);
            
            // Convert shortcode placeholders back to iframes
            $text = $this->convert_shortcode_placeholders_back_to_iframes($text);
            
            return trim($text);
        }
    }

    /**
     * Convert video iframes to shortcode placeholders for translation
     *
     * @param string $text Text containing iframes
     * @return string Text with iframes converted to placeholders
     */
    private function convert_iframes_to_shortcode_placeholders($text) {
        cgt_log("IFRAME CONVERSION: Converting iframes to placeholders");
        cgt_log("Input text length: " . strlen($text));
        
        // Pattern to match video iframes (Vimeo, YouTube, etc.)
        $pattern = '/<iframe[^>]*src=["\']([^"\']*(?:vimeo\.com|youtube\.com|youtu\.be)[^"\']*)["\'][^>]*>.*?<\/iframe>/is';
        
        return preg_replace_callback($pattern, function($matches) {
            $full_iframe = $matches[0];
            $src_url = $matches[1];
            
            // Extract video ID and create shortcode placeholder
            if (strpos($src_url, 'vimeo.com') !== false) {
                // Extract Vimeo ID: https://player.vimeo.com/video/347450011
                if (preg_match('/vimeo\.com\/video\/(\d+)/', $src_url, $vimeo_matches)) {
                    $video_id = $vimeo_matches[1];
                    cgt_log("IFRAME CONVERSION: Found Vimeo video ID: {$video_id}");
                    return "[[EMBED_SHORTCODE:vimeo:{$video_id}]]";
                }
            } elseif (strpos($src_url, 'youtube.com') !== false || strpos($src_url, 'youtu.be') !== false) {
                // Extract YouTube ID
                if (preg_match('/(?:youtube\.com\/embed\/|youtu\.be\/)([^?&]+)/', $src_url, $youtube_matches)) {
                    $video_id = $youtube_matches[1];
                    return "[[EMBED_SHORTCODE:youtube:{$video_id}]]";
                }
            }
            
            // If we can't identify the video platform, create a generic placeholder
            return "[[IFRAME_PLACEHOLDER:" . base64_encode($full_iframe) . "]]";
            
        }, $text);
    }

    /**
     * Convert shortcode placeholders back to iframes after translation
     *
     * @param string $text Text containing shortcode placeholders
     * @return string Text with placeholders converted back to iframes
     */
    private function convert_shortcode_placeholders_back_to_iframes($text) {
        cgt_log("IFRAME CONVERSION: Converting placeholders back to iframes");
        cgt_log("Input text length: " . strlen($text));
        
        // Convert Vimeo placeholders back to iframes
        $text = preg_replace_callback('/\[\[EMBED_SHORTCODE:vimeo:(\d+)\]\]/', function($matches) {
            $video_id = $matches[1];
            return '<iframe loading="lazy" src="https://player.vimeo.com/video/' . $video_id . '?dnt=1&amp;app_id=122963" width="889" height="500" frameborder="0" allow="autoplay; fullscreen; picture-in-picture; clipboard-write"></iframe>';
        }, $text);
        
        // Convert YouTube placeholders back to iframes
        $text = preg_replace_callback('/\[\[EMBED_SHORTCODE:youtube:([^]]+)\]\]/', function($matches) {
            $video_id = $matches[1];
            return '<iframe loading="lazy" src="https://www.youtube.com/embed/' . $video_id . '" width="889" height="500" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>';
        }, $text);
        
        // Convert generic iframe placeholders back
        $text = preg_replace_callback('/\[\[IFRAME_PLACEHOLDER:([^]]+)\]\]/', function($matches) {
            return base64_decode($matches[1]);
        }, $text);
        
        return $text;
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

}