<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Batch_Translator {
    private static $instance = null;
    private $api;
    private $content_analyzer;

    private function __construct() {
        $this->api = CGT_API::get_instance();
        $this->content_analyzer = CGT_Content_Analyzer::get_instance();
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Translate content in a single batch request
     *
     * @param string $content Content to translate
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string|WP_Error Translated content or error
     */
    public function translate_content_batch($content, $source_lang, $target_lang) {
        cgt_log("=== STARTING BATCH TRANSLATION ===");
        cgt_log("Source: {$source_lang}, Target: {$target_lang}");
        cgt_log("Content length: " . strlen($content));

        // First analyze the content to ensure it's suitable for batch translation
        $analysis = $this->content_analyzer->analyze_content($content);
        
        if ($analysis['recommendation'] !== 'batch') {
            cgt_log("Content not suitable for batch translation: " . $analysis['reason'], 'WARNING');
            return new WP_Error('not_suitable', 'Content not suitable for batch translation: ' . $analysis['reason']);
        }

        cgt_log("Content analysis passed: " . $analysis['reason']);

        // Get translation prompt template
        $settings = CGT_Settings::get_instance();
        $template = get_option('cgt_translation_query_template', '');
        
        if (empty($template)) {
            $template = $settings->get_default_query_template();
        }

        // Enhance the prompt for batch translation to preserve block structure
        $batch_prompt = $this->get_batch_translation_prompt($template, $source_lang, $target_lang);
        
        // Add the content to translate
        $full_prompt = $batch_prompt . "\n\nContent to translate:\n" . $content;

        cgt_log("Using enhanced batch prompt for Gutenberg blocks");

        $translated_content = $this->api->translate_content($full_prompt);

        if (is_wp_error($translated_content)) {
            cgt_log("Batch translation failed: " . $translated_content->get_error_message(), 'ERROR');
            return $translated_content;
        }

        // Validate that the translated content still has proper block structure
        if (!$this->validate_translated_blocks($content, $translated_content)) {
            cgt_log("Translated content failed validation - block structure corrupted", 'ERROR');
            return new WP_Error('validation_failed', 'Translated content lost block structure. Fallback to individual block translation recommended.');
        }

        cgt_log("Batch translation completed successfully. Output length: " . strlen($translated_content));
        cgt_log("=== BATCH TRANSLATION COMPLETE ===");

        return $translated_content;
    }

    /**
     * Translate post content using batch method
     *
     * @param int $post_id Post ID
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string|WP_Error Translated content or error
     */
    public function translate_post_content_batch($post_id, $source_lang, $target_lang) {
        cgt_log("Starting batch translation for post {$post_id}");

        $content = get_post_field('post_content', $post_id);
        if (!$content) {
            return new WP_Error('no_content', 'No content found to translate.');
        }

        return $this->translate_content_batch($content, $source_lang, $target_lang);
    }

    /**
     * Get enhanced prompt for batch translation
     *
     * @param string $template Base translation template
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string Enhanced prompt
     */
    private function get_batch_translation_prompt($template, $source_lang, $target_lang) {
        // Replace language placeholders in the base template
        $prompt = str_replace(
            array('{source_lang}', '{target_lang}'),
            array($source_lang, $target_lang),
            $template
        );

        // Add specific instructions for Gutenberg block translation
        $batch_instructions = "\n\nIMPORTANT INSTRUCTIONS FOR GUTENBERG BLOCK TRANSLATION:\n" .
            "1. This content contains WordPress Gutenberg blocks (HTML comments like <!-- wp:paragraph --> and <!-- /wp:paragraph -->)\n" .
            "2. You MUST preserve ALL block delimiters and structure exactly as they appear\n" .
            "3. Only translate the actual text content INSIDE the blocks, not the block markup itself\n" .
            "4. Preserve all HTML attributes, CSS classes, and block parameters\n" .
            "5. Do not modify the block structure, spacing, or formatting\n" .
            "6. Translate the entire content in one response while maintaining perfect block structure\n" .
            "7. Pay special attention to preserving:\n" .
            "   - Block opening comments (<!-- wp:blockname -->)\n" .
            "   - Block closing comments (<!-- /wp:blockname -->)\n" .
            "   - Block attributes in JSON format\n" .
            "   - HTML structure within blocks\n" .
            "   - Image alt text and captions\n" .
            "   - Link URLs and titles\n\n" .
            "Example of proper block preservation:\n" .
            "<!-- wp:paragraph -->\n" .
            "<p>Original text</p>\n" .
            "<!-- /wp:paragraph -->\n\n" .
            "Should become:\n" .
            "<!-- wp:paragraph -->\n" .
            "<p>Translated text</p>\n" .
            "<!-- /wp:paragraph -->\n";

        return $prompt . $batch_instructions;
    }

    /**
     * Validate that translated content maintains block structure
     *
     * @param string $original_content Original content
     * @param string $translated_content Translated content
     * @return bool True if validation passes
     */
    private function validate_translated_blocks($original_content, $translated_content) {
        // Check if both contents have blocks
        $original_has_blocks = has_blocks($original_content);
        $translated_has_blocks = has_blocks($translated_content);

        if ($original_has_blocks !== $translated_has_blocks) {
            cgt_log("Block structure validation failed: original has blocks: " . ($original_has_blocks ? 'YES' : 'NO') . 
                   ", translated has blocks: " . ($translated_has_blocks ? 'YES' : 'NO'), 'ERROR');
            return false;
        }

        if (!$original_has_blocks) {
            // If neither has blocks, that's fine
            return true;
        }

        // Parse blocks from both contents
        $original_blocks = parse_blocks($original_content);
        $translated_blocks = parse_blocks($translated_content);

        // Check if block count matches
        if (count($original_blocks) !== count($translated_blocks)) {
            cgt_log("Block count validation failed: original: " . count($original_blocks) . 
                   ", translated: " . count($translated_blocks), 'ERROR');
            return false;
        }

        // Check if block types match
        for ($i = 0; $i < count($original_blocks); $i++) {
            $original_block = $original_blocks[$i];
            $translated_block = $translated_blocks[$i];

            if ($original_block['blockName'] !== $translated_block['blockName']) {
                cgt_log("Block type mismatch at position {$i}: original: " . $original_block['blockName'] . 
                       ", translated: " . $translated_block['blockName'], 'ERROR');
                return false;
            }

            // Check if block attributes structure is preserved (keys should match)
            if (!empty($original_block['attrs']) || !empty($translated_block['attrs'])) {
                $original_keys = array_keys($original_block['attrs'] ?? array());
                $translated_keys = array_keys($translated_block['attrs'] ?? array());
                
                if ($original_keys !== $translated_keys) {
                    cgt_log("Block attributes structure changed at position {$i}", 'WARNING');
                    // This is a warning, not a failure, as content might still be usable
                }
            }
        }

        cgt_log("Block structure validation passed successfully");
        return true;
    }

    /**
     * Check if content is suitable for batch translation
     *
     * @param string $content Content to check
     * @return bool True if suitable for batch translation
     */
    public function is_suitable_for_batch_translation($content) {
        $analysis = $this->content_analyzer->analyze_content($content);
        return $analysis['recommendation'] === 'batch';
    }

    /**
     * Update post content with batch translated content
     *
     * @param int $post_id Post ID
     * @param string $translated_content Translated content
     * @return bool|WP_Error Success status or error
     */
    public function update_post_content($post_id, $translated_content) {
        cgt_log("Updating post content with batch translated content...");
        cgt_log("Post ID: {$post_id}");
        cgt_log("Content length: " . strlen($translated_content));

        $update_result = wp_update_post(wp_slash(array(
            'ID'           => $post_id,
            'post_content' => $translated_content,
        )));

        if (is_wp_error($update_result)) {
            cgt_log("Error updating post content: " . $update_result->get_error_message(), 'ERROR');
            return $update_result;
        }

        // Verify content was saved correctly and blocks are intact
        $saved_content = get_post_field('post_content', $post_id);
        $saved_has_blocks = has_blocks($saved_content);
        cgt_log("Saved content has blocks: " . ($saved_has_blocks ? 'YES' : 'NO'));

        if (!$saved_has_blocks && has_blocks($translated_content)) {
            cgt_log("WARNING: Block structure was lost during save", 'WARNING');
            return new WP_Error('blocks_lost', 'Block structure was lost when saving to database');
        }

        return true;
    }
}

CGT_Batch_Translator::get_instance();