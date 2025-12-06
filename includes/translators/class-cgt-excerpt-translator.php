<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Excerpt_Translator {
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
     * Translates the post excerpt.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated excerpt or an error object.
     */
    public function translate_excerpt($post_id, $source_lang, $target_lang) {
        // Clear cache before fetching to avoid stale data from other translators
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("Excerpt Translator: Cleared cache before fetching excerpt");
        
        $excerpt = get_post_field('post_excerpt', $post_id);
        if (!$excerpt) {
            return new WP_Error('no_excerpt', 'No excerpt found.');
        }

        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

            SPECIFIC TASK: Post Excerpt Translation

            EXCERPT TRANSLATION GUIDELINES:
            1. Maintain the compelling and concise nature of the excerpt
            2. Preserve the marketing tone and call-to-action elements
            3. Keep the same length and structure as the original
            4. Ensure the excerpt remains engaging and informative
            5. Adapt industry-specific terminology appropriately
            6. Maintain the same formatting and line breaks

            Excerpt:
            {$excerpt}

            Provide the translated excerpt in JSON format with the key 'content'. The 'content' should be a string. Ensure all inner quotes are properly escaped. Return only the JSON object without any extra text, explanations, or code blocks.

            Example Output:
            ```json
            {
            \"content\": \"Translated excerpt here.\"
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
     * Updates the post excerpt
     *
     * @param int    $post_id          The post ID
     * @param string $translated_excerpt The translated excerpt
     * @return bool|WP_Error Success status or error
     */
    public function update_post_excerpt($post_id, $translated_excerpt) {
        $post_data = array(
            'ID' => $post_id,
            'post_excerpt' => $translated_excerpt
        );

        $result = wp_update_post($post_data, true);
        
        if (is_wp_error($result)) {
            return $result;
        }

        // Clear cache after save so other translators get fresh data
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("Excerpt Translator: Cleared cache after save");

        return true;
    }

    /**
     * Get the post excerpt
     *
     * @param int $post_id The post ID
     * @return string|false The excerpt or false if none found
     */
    public function get_post_excerpt($post_id) {
        $excerpt = get_post_field('post_excerpt', $post_id);
        return !empty($excerpt) ? $excerpt : false;
    }

    /**
     * Generate excerpt from content if no manual excerpt exists
     *
     * @param int $post_id The post ID
     * @param int $length  The maximum length of the excerpt
     * @return string The generated excerpt
     */
    public function generate_excerpt_from_content($post_id, $length = 150) {
        $post = get_post($post_id);
        if (!$post || empty($post->post_content)) {
            return '';
        }

        // Strip HTML and shortcodes
        $content = wp_strip_all_tags(strip_shortcodes($post->post_content));
        
        // Remove extra whitespace
        $content = preg_replace('/\s+/', ' ', trim($content));
        
        // Truncate to specified length
        if (strlen($content) > $length) {
            $content = substr($content, 0, $length);
            $content = substr($content, 0, strrpos($content, ' ')) . '...';
        }

        return $content;
    }

    /**
     * Translate excerpt with automatic fallback to content if no excerpt exists
     *
     * @param int    $post_id     The post ID
     * @param string $source_lang The source language
     * @param string $target_lang The target language
     * @return string|WP_Error The translated excerpt or error
     */
    public function translate_excerpt_with_fallback($post_id, $source_lang, $target_lang) {
        // Try to get existing excerpt first
        $excerpt = $this->get_post_excerpt($post_id);
        
        // If no excerpt, generate one from content
        if (!$excerpt) {
            $excerpt = $this->generate_excerpt_from_content($post_id, 200);
            if (empty($excerpt)) {
                return new WP_Error('no_content_for_excerpt', 'No content available to generate excerpt.');
            }
        }

        // Translate the excerpt (either existing or generated)
        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

            SPECIFIC TASK: Post Excerpt Translation

            Excerpt to translate:
            {$excerpt}

            Return the translated excerpt in JSON format with the key 'content'.

            Example Output:
            ```json
            {
            \"content\": \"Translated excerpt here.\"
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