<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Yoast_Translator {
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
        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

            SPECIFIC TASK: Yoast SEO Meta Fields Translation

            YOAST SEO TRANSLATION GUIDELINES:
            1. SEO Title (_yoast_wpseo_title): Translate while keeping it compelling and SEO-friendly
            2. Meta Description (_yoast_wpseo_metadesc): Translate maintaining the call-to-action and key benefits
            3. Focus Keyword (_yoast_wpseo_focuskw): Translate the primary keyword while keeping SEO value
            4. Keep technical fields unchanged (robots, linkdex)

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

        if (is_wp_error($translated_content)) {
            // Log the error for debugging
            error_log('Yoast Translation Error: ' . $translated_content->get_error_message());
            return $translated_content;
        }

        // Log the raw response for debugging
        error_log('Translated Yoast Content: ' . $translated_content);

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
     * Updates individual Yoast meta field
     *
     * @param int    $post_id The post ID
     * @param string $field   The meta field key
     * @param string $value   The translated value
     * @return bool Success status
     */
    public function update_yoast_field($post_id, $field, $value) {
        $valid_fields = array(
            '_yoast_wpseo_title',
            '_yoast_wpseo_metadesc',
            '_yoast_wpseo_focuskw',
            '_yoast_wpseo_linkdex',
            '_yoast_wpseo_meta-robots-noindex',
            '_yoast_wpseo_meta-robots-nofollow',
        );

        if (!in_array($field, $valid_fields)) {
            return false;
        }

        return update_post_meta($post_id, $field, $value);
    }

    /**
     * Get all Yoast fields for a post
     *
     * @param int $post_id The post ID
     * @return array Array of Yoast fields
     */
    public function get_yoast_fields($post_id) {
        if (!defined('WPSEO_VERSION')) {
            return array();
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

        return $fields;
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

    /**
     * Extracts JSON data from API response.
     *
     * @param string $content The API response content.
     * @param string $key     The key to extract from JSON.
     *
     * @return array|WP_Error The extracted data or an error object.
     */
    private function extract_json($content, $key = '') {
        // Remove any markdown code block formatting
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/\s*```$/', '', $content);
        $content = trim($content);

        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_decode_error', 'Failed to decode JSON: ' . json_last_error_msg());
        }

        if (!empty($key)) {
            if (!isset($data[$key])) {
                return new WP_Error('key_not_found', "Key '{$key}' not found in JSON response.");
            }
            return array($key => $data[$key]);
        }

        return $data;
    }
}