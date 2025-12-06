<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Title_Translator {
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
     * Translates the post title.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated title or an error object.
     */
    public function translate_title($post_id, $source_lang, $target_lang) {
        // Clear cache before fetching to avoid stale data from other translators
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("Title Translator: Cleared cache before fetching title");
        
        $original_title = get_post_field('post_title', $post_id);
        if (!$original_title) {
            return new WP_Error('no_title', 'No title found to translate.');
        }

        // Get custom translation prompt from settings
        $base_prompt = $this->get_translation_prompt($source_lang, $target_lang);
        
        $prompt = $base_prompt . "

            SPECIFIC TASK: Post Title Translation

            TITLE TRANSLATION GUIDELINES:
            - Maintain a professional, authoritative tone appropriate for legal/business websites
            - Use proper legal terminology and industry-standard phrases
            - Ensure the translation is compelling and natural, not literal word-for-word
            - Adapt for the target audience while preserving the original meaning
            - Keep the title concise and impactful
            - Preserve any proper nouns, brand names, or location references appropriately

            TITLE TO TRANSLATE:
            {$original_title}

            Return the translated title in JSON format with the key 'content'. The 'content' should be a string. Ensure all inner quotes are properly escaped. Return only the JSON object without any extra text, explanations, or code blocks.

            Example Output:
            ```json
            {
            \"content\": \"Translated title here\"
            }```";

        $translated_content = $this->api->translate_content($prompt);
        if (is_wp_error($translated_content)) {
            return $translated_content;
        }

        $translated_data = $this->extract_json($translated_content, 'content');
        if (is_wp_error($translated_data)) {
            return $translated_data;
        }

        return $translated_data['content'];
    }

    /**
     * Updates the post title
     */
    public function update_post_title($post_id, $translated_title) {
        $post_data = array(
            'ID' => $post_id,
            'post_title' => $translated_title
        );

        $result = wp_update_post($post_data, true);
        
        if (is_wp_error($result)) {
            return $result;
        }

        // Clear cache after save so other translators get fresh data
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("Title Translator: Cleared cache after save");

        return true;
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