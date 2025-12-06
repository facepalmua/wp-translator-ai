<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_URL_Translator {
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
     * Translates the post URL slug.
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     *
     * @return string|WP_Error The translated URL slug or an error object.
     */
    public function translate_url($post_id, $source_lang, $target_lang) {
        cgt_log("Starting URL translation for post {$post_id} from {$source_lang} to {$target_lang}");
        
        // Clear cache before fetching to avoid stale data from other translators
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("URL Translator: Cleared cache before fetching post");
        
        $post = get_post($post_id);
        if (!$post) {
            cgt_log("Post {$post_id} not found for URL translation", 'ERROR');
            return new WP_Error('post_not_found', 'Post not found.');
        }

        // Check if Custom Permalinks plugin is active and has custom permalink
        $custom_permalink = $this->get_custom_permalink($post_id);
        $has_custom_permalink = !empty($custom_permalink);
        
        $translated_result = null;
        
        if ($has_custom_permalink) {
            cgt_log("Custom permalink detected for post {$post_id}: {$custom_permalink}");
            $translated_result = $this->translate_custom_permalink($post_id, $custom_permalink, $source_lang, $target_lang);
        } else {
            cgt_log("No custom permalink found, translating WordPress slug for post {$post_id}");
            $translated_result = $this->translate_wordpress_slug($post_id, $source_lang, $target_lang);
        }
        
        // If translation was successful and URL language prefixes are enabled, apply them
        if (!is_wp_error($translated_result)) {
            $url_settings = get_option('cgt_url_settings', array('enabled' => false));
            if ($url_settings['enabled']) {
                $url_manager = CGT_URL_Manager::get_instance();
                
                // Get the original URL and translated slug from the result
                $original_url = get_permalink($post_id);
                $translated_slug = '';
                
                if (is_array($translated_result) && isset($translated_result['slug'])) {
                    $translated_slug = $translated_result['slug'];
                } elseif (is_string($translated_result)) {
                    $translated_slug = $translated_result;
                }
                
                // Generate the full translated URL with language prefix
                $translated_url = $url_manager->generate_translated_url($original_url, $target_lang, $translated_slug);
                
                cgt_log("URL with language prefix generated: {$translated_url}");
                
                // Return the result with the full URL
                if (is_array($translated_result)) {
                    $translated_result['full_url'] = $translated_url;
                } else {
                    $translated_result = array(
                        'slug' => $translated_slug,
                        'full_url' => $translated_url
                    );
                }
            }
        }
        
        return $translated_result;
    }

    /**
     * Get custom permalink for a post if Custom Permalinks plugin is active
     */
    private function get_custom_permalink($post_id) {
        // Check if Custom Permalinks plugin is active
        if (!$this->is_custom_permalinks_active()) {
            return false;
        }
        
        // Try different meta field names used by Custom Permalinks plugin
        $custom_permalink_fields = array('_custom_permalink', 'custom_permalink', '_custom_permalink_old');
        
        foreach ($custom_permalink_fields as $field) {
            $custom_permalink = get_post_meta($post_id, $field, true);
            if (!empty($custom_permalink)) {
                cgt_log("Found custom permalink in meta field '{$field}': {$custom_permalink}");
                return $custom_permalink;
            }
        }
        
        return false;
    }

    /**
     * Check if Custom Permalinks plugin is active
     */
    private function is_custom_permalinks_active() {
        // Check multiple ways the plugin might be detected
        return (
            function_exists('custom_permalink_meta_box') ||
            class_exists('Custom_Permalinks') ||
            class_exists('Custom_Permalinks_Main') ||
            class_exists('Yasglobal_Custom_Permalinks') ||
            is_plugin_active('custom-permalinks/custom-permalinks.php') ||
            is_plugin_active('custom-permalinks/custom-permalinks-main.php')
        );
    }

    /**
     * Translate custom permalink from Custom Permalinks plugin with hierarchical support
     */
    private function translate_custom_permalink($post_id, $custom_permalink, $source_lang, $target_lang) {
        cgt_log("Translating custom permalink with hierarchical support: {$custom_permalink}");
        
        $post = get_post($post_id);
        
        // Extract the path part of the custom permalink (remove domain and leading slash)
        $permalink_path = trim(parse_url($custom_permalink, PHP_URL_PATH), '/');
        if (empty($permalink_path)) {
            $permalink_path = trim($custom_permalink, '/');
        }
        
        // Build hierarchical URL by checking each path segment
        $translated_path = $this->build_hierarchical_translated_url($permalink_path, $source_lang, $target_lang);
        
        if (is_wp_error($translated_path)) {
            cgt_log("Failed to build hierarchical translated URL: " . $translated_path->get_error_message(), 'ERROR');
            return $translated_path;
        }
        
        // Update the custom permalink meta field
        $meta_field = $this->get_custom_permalink_meta_field($post_id);
        if ($meta_field) {
            update_post_meta($post_id, $meta_field, $translated_path);
            cgt_log("Updated custom permalink meta field '{$meta_field}' for post {$post_id}: {$translated_path}");
            
            // Also update WordPress slug as fallback
            $slug_parts = explode('/', $translated_path);
            $translated_slug = sanitize_title(end($slug_parts));
            
            wp_update_post(array(
                'ID' => $post_id,
                'post_name' => $translated_slug
            ));
            
            // Clear cache after save so other translators get fresh data
            clean_post_cache($post_id);
            wp_cache_delete($post_id, 'posts');
            
            cgt_log("Also updated WordPress slug to: {$translated_slug}");
            cgt_log("URL Translator: Cleared cache after custom permalink save");
            
            return $translated_slug;
        } else {
            cgt_log("Could not find custom permalink meta field to update", 'ERROR');
            return new WP_Error('custom_permalink_update_failed', 'Could not update custom permalink.');
        }
    }

    /**
     * Build hierarchical translated URL by checking each path segment for existing pages
     */
    private function build_hierarchical_translated_url($permalink_path, $source_lang, $target_lang) {
        cgt_log("Building hierarchical translated URL for path: {$permalink_path}");
        
        $path_segments = explode('/', $permalink_path);
        $translated_segments = array();
        $current_path = '';
        
        foreach ($path_segments as $index => $segment) {
            $current_path .= ($current_path ? '/' : '') . $segment;
            cgt_log("Processing segment '{$segment}', current path: '{$current_path}'");
            
            // Check if a page exists for this path segment
            $page_id = $this->find_page_by_custom_permalink($current_path);
            
            if ($page_id) {
                cgt_log("Found page {$page_id} for path segment: {$current_path}");
                
                // Check if this page is already translated
                $translated_page_id = $this->find_translated_page($page_id, $target_lang);
                
                if ($translated_page_id) {
                    cgt_log("Found translated page {$translated_page_id} for page {$page_id}");
                    
                    // Get the translated page's custom permalink
                    $translated_custom_permalink = $this->get_custom_permalink($translated_page_id);
                    
                    if ($translated_custom_permalink) {
                        // Use the translated page's URL segments
                        $translated_path_segments = explode('/', trim($translated_custom_permalink, '/'));
                        
                        // Take the segments up to current depth
                        $depth = $index + 1;
                        $translated_segments = array_slice($translated_path_segments, 0, $depth);
                        
                        cgt_log("Using translated segments from page {$translated_page_id}: " . implode('/', $translated_segments));
                        
                        // Update current path to match translated segments
                        $current_path = implode('/', $translated_segments);
                    } else {
                        // Page exists but no custom permalink, translate the segment
                        $translated_segments[] = $this->translate_url_segment($segment, $source_lang, $target_lang);
                    }
                } else {
                    cgt_log("Page {$page_id} not translated to {$target_lang}, translating segment: {$segment}");
                    
                    // Page exists but not translated, translate the segment directly
                    $translated_segments[] = $this->translate_url_segment($segment, $source_lang, $target_lang);
                }
            } else {
                cgt_log("No page found for path segment: {$current_path}, translating segment: {$segment}");
                
                // No page found, translate the segment directly
                $translated_segments[] = $this->translate_url_segment($segment, $source_lang, $target_lang);
            }
        }
        
        $final_translated_path = implode('/', $translated_segments);
        cgt_log("Final hierarchical translated URL: {$final_translated_path}");
        
        return $final_translated_path;
    }

    /**
     * Find page by custom permalink path
     */
    private function find_page_by_custom_permalink($path) {
        global $wpdb;
        
        // Try different custom permalink meta field names
        $meta_fields = array('_custom_permalink', 'custom_permalink');
        
        foreach ($meta_fields as $meta_field) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} pm 
                 INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID 
                 WHERE pm.meta_key = %s 
                 AND pm.meta_value = %s 
                 AND p.post_status = 'publish'",
                $meta_field,
                $path
            ));
            
            if ($post_id) {
                return $post_id;
            }
        }
        
        return null;
    }

    /**
     * Find translated page for given post ID and language
     */
    private function find_translated_page($post_id, $target_lang) {
        // Get translation metadata
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        
        if (is_array($translations)) {
            foreach ($translations as $translated_post_id) {
                $translated_post_lang = get_post_meta($translated_post_id, '_cgt_current_language', true);
                if ($translated_post_lang === $target_lang) {
                    return $translated_post_id;
                }
            }
        }
        
        return null;
    }

    /**
     * Translate individual URL segment
     */
    private function translate_url_segment($segment, $source_lang, $target_lang) {
        // Get custom translation prompt from settings
        $base_prompt = $this->get_translation_prompt($source_lang, $target_lang);
        
        $prompt = $base_prompt . "

            SPECIFIC TASK: URL Segment Translation

            CRITICAL SEGMENT REQUIREMENTS:
            1. Translate ONLY the individual words in the segment
            2. Keep location names, proper nouns, and brand names in their original form
            3. Use hyphens to separate words (never underscores or spaces)
            4. Use lowercase letters only
            5. Do NOT create new descriptive content - only translate existing words
            6. Keep numbers and technical identifiers unchanged (e.g., '18-wheeler' should translate to something like 'camion-18-ruedas' NOT just 'camion')
            7. For segments with numbers, translate the descriptive parts but keep numbers: '18-wheeler' → 'camion-18-ruedas'

            EXAMPLES:
            - 'areas-we-serve' → 'zonas-que-servimos'
            - 'truck-accident-lawyer' → 'abogado-accidentes-camion'
            - '18-wheeler' → 'camion-18-ruedas'
            - 'rockledge-fl' → 'rockledge-fl' (location name)

            Segment to translate: {$segment}

            Provide ONLY the direct translation of the segment in JSON format with the key 'content'. Return only the JSON object without any extra text, explanations, or code blocks.

            Example Output:
            ```json
            {
            \"content\": \"zonas-que-servimos\"
            }```";

        $translated_content = $this->api->translate_content($prompt);
        if (is_wp_error($translated_content)) {
            cgt_log("Failed to translate URL segment '{$segment}': " . $translated_content->get_error_message(), 'ERROR');
            return $segment; // Return original if translation fails
        }

        $translated_data = $this->extract_json($translated_content, 'content');
        if (is_wp_error($translated_data)) {
            cgt_log("Failed to extract JSON from URL segment translation for '{$segment}'", 'ERROR');
            return $segment; // Return original if extraction fails
        }

        $translated_segment = sanitize_title($translated_data['content']);
        cgt_log("Translated segment '{$segment}' to '{$translated_segment}'");
        
        return $translated_segment;
    }

    /**
     * Get the correct meta field name for custom permalinks
     */
    private function get_custom_permalink_meta_field($post_id) {
        $custom_permalink_fields = array('_custom_permalink', 'custom_permalink');
        
        foreach ($custom_permalink_fields as $field) {
            if (get_post_meta($post_id, $field, true) !== '') {
                return $field;
            }
        }
        
        // Default to most common field name
        return '_custom_permalink';
    }

    /**
     * Translate WordPress default slug (fallback when no custom permalink)
     */
    private function translate_wordpress_slug($post_id, $source_lang, $target_lang) {
        $post = get_post($post_id);
        $slug = $post->post_name;
        $title = $post->post_title;
        
        // Get first 200 characters of content for context
        $content_preview = wp_strip_all_tags($post->post_content);
        $content_preview = substr($content_preview, 0, 200);

        // Get custom translation prompt from settings
        $base_prompt = $this->get_translation_prompt($source_lang, $target_lang);
        
        $prompt = $base_prompt . "

            SPECIFIC TASK: URL Slug Translation

            CONTEXT INFORMATION:
            - Current URL Slug: {$slug}

            CRITICAL SLUG REQUIREMENTS:
            1. Translate ONLY the individual words in the slug, maintaining the same structure
            2. Keep location names, proper nouns, and brand names in their original form
            3. Use hyphens to separate words (never underscores or spaces)
            4. Keep the same number of words as the original slug
            5. Use lowercase letters only
            6. Do NOT create new descriptive content - only translate existing words
            7. For single word slugs like 'about', translate to single word equivalent like 'acerca'

            EXAMPLES:
            - 'about' → 'acerca'
            - 'services' → 'servicios'
            - 'contact-us' → 'contactanos'
            - 'boynton-beach-injury' → 'lesiones-boynton-beach'
            - 'miami-car-accident' → 'accidente-auto-miami'

            Original slug: {$slug}

            Provide ONLY the direct translation of the slug words in JSON format with the key 'content'. Return only the JSON object without any extra text, explanations, or code blocks.

            Example Output:
            ```json
            {
            \"content\": \"acerca\"
            }```";

        $translated_content = $this->api->translate_content($prompt);
        if (is_wp_error($translated_content)) {
            return $translated_content;
        }

        $translated_data = $this->extract_json($translated_content, 'content');
        if (is_wp_error($translated_data)) {
            return $translated_data;
        }

        $translated_slug = sanitize_title($translated_data['content']);
        
        // Update the post slug in the database
        $update_result = wp_update_post(array(
            'ID' => $post_id,
            'post_name' => $translated_slug
        ));
        
        // Clear cache after save so other translators get fresh data
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        cgt_log("URL Translator: Cleared cache after slug save");
        
        if (is_wp_error($update_result)) {
            cgt_log("Error updating post slug: " . $update_result->get_error_message(), 'ERROR');
            return $update_result;
        }
        
        cgt_log("Updated WordPress slug for post {$post_id} from '{$slug}' to '{$translated_slug}'");
        
        return $translated_slug;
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

    /**
     * Resolve translated parent URL for hierarchical pages
     * 
     * @param int $post_id Child post ID
     * @param string $target_lang Target language
     * @return string|false Translated parent URL or false if not found
     */
    public function resolve_translated_parent_url($post_id, $target_lang) {
        $post = get_post($post_id);
        if (!$post || !$post->post_parent) {
            return false;
        }

        cgt_log("Resolving translated parent URL for post {$post_id} with parent {$post->post_parent} in language {$target_lang}");

        // First, check if parent is already translated
        $parent_translation_id = false;
        
        // Try Polylang integration first
        if (function_exists('pll_get_post')) {
            $parent_translation_id = pll_get_post($post->post_parent, $target_lang);
        }
        
        // Fallback: Check our translation meta
        if (!$parent_translation_id) {
            $translations = get_post_meta($post->post_parent, '_cgt_translations', true);
            if (is_array($translations) && isset($translations[$target_lang])) {
                $parent_translation_id = $translations[$target_lang];
            }
        }
        
        if (!$parent_translation_id) {
            cgt_log("No translated parent found for post {$post->post_parent} in language {$target_lang}");
            return false;
        }

        // Get the translated parent's URL
        $parent_translated_url = get_permalink($parent_translation_id);
        
        // Check for custom permalink
        $custom_permalink = $this->get_custom_permalink($parent_translation_id);
        if ($custom_permalink) {
            $parent_translated_url = home_url($custom_permalink);
            cgt_log("Using custom permalink for translated parent: {$parent_translated_url}");
        }

        // Apply URL language prefix if URL Manager is available
        if (class_exists('CGT_URL_Manager')) {
            $url_manager = CGT_URL_Manager::get_instance();
            $parent_translated_url = $url_manager->add_language_to_link($parent_translated_url, $target_lang);
            cgt_log("Added language prefix to parent URL: {$parent_translated_url}");
        }

        cgt_log("Resolved translated parent URL: {$parent_translated_url}");
        return $parent_translated_url;
    }

    /**
     * Get full hierarchy of translated parent URLs
     * 
     * @param int $post_id Child post ID
     * @param string $target_lang Target language
     * @return array Array of parent URLs from root to immediate parent
     */
    public function get_translated_parent_hierarchy($post_id, $target_lang) {
        $hierarchy = array();
        $current_post = get_post($post_id);
        
        // Traverse up the parent chain (max 10 levels to prevent infinite loops)
        $depth = 0;
        while ($current_post && $current_post->post_parent && $depth < 10) {
            $parent_url = $this->resolve_translated_parent_url($current_post->ID, $target_lang);
            if ($parent_url) {
                array_unshift($hierarchy, array(
                    'post_id' => $current_post->post_parent,
                    'url' => $parent_url,
                    'depth' => $depth
                ));
            }
            
            $current_post = get_post($current_post->post_parent);
            $depth++;
        }
        
        cgt_log("Built parent hierarchy for post {$post_id}: " . count($hierarchy) . " levels");
        return $hierarchy;
    }
}