<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Block_Translator {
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
     * Translates post blocks individually with smart batching strategy.
     *
     * @param int    $post_id     The post ID
     * @param string $source_lang Source language code
     * @param string $target_lang Target language code
     * @return string|WP_Error Translated content or error
     */
    public function translate_post_blocks_individually($post_id, $source_lang, $target_lang) {
        cgt_log("=== STARTING INDIVIDUAL BLOCK TRANSLATION ===");
        cgt_log("Post ID: {$post_id}, Source: {$source_lang}, Target: {$target_lang}");
        
        // Get post type to determine batching strategy
        $post_type = get_post_type($post_id);
        cgt_log("Post type: {$post_type}");
        
        // Get original content
        $original_content = get_post_field('post_content', $post_id);
        if (!$original_content) {
            cgt_log("ERROR: No content found for post {$post_id}");
            return new WP_Error('no_content', 'No content found to translate.');
        }
        
        // Parse blocks
        $blocks = parse_blocks($original_content);
        $total_blocks = count($blocks);
        cgt_log("Found {$total_blocks} blocks to translate");
        
        // Check if we should use smart batching for posts with core blocks
        if ($post_type === 'post' && $this->should_use_smart_batching($blocks)) {
            cgt_log("Using smart batching for post content with core blocks");
            return $this->translate_post_with_smart_batching($blocks, $source_lang, $target_lang);
        } else {
            cgt_log("Using individual block translation");
            return $this->translate_blocks_individually_legacy($blocks, $source_lang, $target_lang);
        }
    }

    /**
     * Update the post content with translated blocks
     *
     * @param int    $post_id           The post ID
     * @param string $translated_content The translated content
     * @return bool|WP_Error Success status or error
     */
    public function update_post_content($post_id, $translated_content) {
        cgt_log("Updating post content with translated blocks...");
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

        // Verify blocks are still intact
        $saved_content = get_post_field('post_content', $post_id);
        $saved_has_blocks = has_blocks($saved_content);
        cgt_log("Saved content has blocks: " . ($saved_has_blocks ? 'YES' : 'NO'));

        return true;
    }

    /**
     * Determine if smart batching should be used based on block types
     */
    private function should_use_smart_batching($blocks) {
        $core_block_types = array('core/paragraph', 'core/heading', 'core/list', 'core/quote');
        $core_block_count = 0;
        $total_translatable_blocks = 0;
        
        foreach ($blocks as $block) {
            if (!$this->is_empty_block(serialize_block($block))) {
                $total_translatable_blocks++;
                if (in_array($block['blockName'], $core_block_types)) {
                    $core_block_count++;
                }
            }
        }
        
        // Use smart batching if we have 3+ core blocks and they make up at least 50% of content
        $use_batching = $core_block_count >= 3 && ($core_block_count / max($total_translatable_blocks, 1)) >= 0.5;
        
        cgt_log("Core blocks: {$core_block_count}/{$total_translatable_blocks}, Use batching: " . ($use_batching ? 'YES' : 'NO'));
        
        return $use_batching;
    }

    /**
     * Translate post content using smart batching for core blocks
     */
    private function translate_post_with_smart_batching($blocks, $source_lang, $target_lang) {
        cgt_log("=== STARTING SMART BATCHING TRANSLATION ===");
        
        $core_block_types = array('core/paragraph', 'core/heading', 'core/list', 'core/quote');
        $core_blocks = array();
        $other_blocks = array();
        $block_positions = array(); // Track original positions
        
        // Separate core blocks from others
        foreach ($blocks as $index => $block) {
            $serialized_block = serialize_block($block);
            
            if ($this->is_empty_block($serialized_block)) {
                $other_blocks[$index] = $serialized_block;
            } elseif (in_array($block['blockName'], $core_block_types)) {
                $core_blocks[] = array(
                    'index' => $index,
                    'block' => $block,
                    'serialized' => $serialized_block
                );
            } else {
                $block_positions[$index] = 'individual';
                $other_blocks[$index] = null; // Will be translated individually
            }
        }
        
        cgt_log("Smart batching breakdown: " . count($core_blocks) . " core blocks for batching, " . count(array_filter($other_blocks, function($v) { return $v === null; })) . " blocks for individual translation");
        
        $translated_results = array();
        
        // Translate core blocks in batches
        if (!empty($core_blocks)) {
            $batched_results = $this->translate_core_blocks_in_smart_batches($core_blocks, $source_lang, $target_lang);
            
            if (is_wp_error($batched_results)) {
                cgt_log("Smart batching failed, falling back to individual translation");
                return $this->translate_blocks_individually_legacy($blocks, $source_lang, $target_lang);
            }
            
            // Map batch results back to positions
            foreach ($batched_results as $index => $result) {
                if (isset($core_blocks[$index])) {
                    $original_index = $core_blocks[$index]['index'];
                    $translated_results[$original_index] = $result;
                }
            }
        }
        
        // Translate other blocks individually
        foreach ($block_positions as $index => $type) {
            if ($type === 'individual') {
                $this->send_progress_update(count($translated_results) + 1, count($blocks), $blocks[$index]['blockName']);
                
                $translated_block = $this->translate_single_block($blocks[$index], $source_lang, $target_lang);
                
                if (is_wp_error($translated_block)) {
                    cgt_log("Error translating individual block, using original", 'WARNING');
                    $translated_results[$index] = $blocks[$index];
                } else {
                    $translated_results[$index] = $translated_block;
                }
                
                sleep(1); // Small delay between individual blocks
            }
        }
        
        // Reconstruct final content
        $final_blocks = $blocks;
        
        // Apply translated results
        foreach ($translated_results as $index => $translated_block) {
            $final_blocks[$index] = $translated_block;
        }
        
        // Apply other blocks (empty or unchanged)
        foreach ($other_blocks as $index => $block_content) {
            if ($block_content !== null) {
                // Keep original block for empty blocks
                // Final blocks already has the original, so no change needed
            }
        }
        
        // Serialize final content
        $final_content = '';
        foreach ($final_blocks as $block) {
            $final_content .= serialize_block($block);
        }
        
        cgt_log("Smart batching translation completed");
        
        return $final_content;
    }

    /**
     * Translate core blocks using smart batching
     */
    private function translate_core_blocks_in_smart_batches($core_blocks, $source_lang, $target_lang) {
        cgt_log("Translating " . count($core_blocks) . " core blocks in smart batches");
        
        // Create smart batches respecting context limits
        $batches = $this->create_smart_batches($core_blocks, 4000); // Conservative limit
        cgt_log("Created " . count($batches) . " smart batches");
        
        $all_results = array();
        
        foreach ($batches as $batch_index => $batch) {
            cgt_log("Processing smart batch " . ($batch_index + 1) . "/" . count($batches) . " with " . count($batch) . " blocks");
            
            $batch_results = $this->translate_core_block_batch($batch, $source_lang, $target_lang);
            
            if (is_wp_error($batch_results)) {
                cgt_log("Smart batch {$batch_index} failed: " . $batch_results->get_error_message(), 'ERROR');
                return $batch_results;
            }
            
            $all_results = array_merge($all_results, $batch_results);
            
            // Delay between batches
            if ($batch_index < count($batches) - 1) {
                sleep(2);
            }
        }
        
        return $all_results;
    }

    /**
     * Create smart batches respecting context limits
     */
    private function create_smart_batches($core_blocks, $max_batch_chars) {
        $batches = array();
        $current_batch = array();
        $current_size = 0;
        
        // Estimate prompt overhead (roughly 500 chars)
        $prompt_overhead = 500;
        $effective_limit = $max_batch_chars - $prompt_overhead;
        
        foreach ($core_blocks as $block_data) {
            $block_size = strlen($block_data['serialized']);
            
            // If adding this block would exceed limit and we have blocks, start new batch
            if ($current_size + $block_size > $effective_limit && !empty($current_batch)) {
                $batches[] = $current_batch;
                $current_batch = array($block_data);
                $current_size = $block_size;
            } else {
                $current_batch[] = $block_data;
                $current_size += $block_size;
            }
        }
        
        // Add last batch if not empty
        if (!empty($current_batch)) {
            $batches[] = $current_batch;
        }
        
        return $batches;
    }

    /**
     * Translate a batch of core blocks with optimized AI prompt
     */
    private function translate_core_block_batch($batch, $source_lang, $target_lang) {
        $batch_content = array();
        
        foreach ($batch as $index => $block_data) {
            $batch_content[] = "BLOCK_{$index}:\n" . $block_data['serialized'];
        }
        
        $combined_content = implode("\n\n", $batch_content);
        
        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

            SPECIFIC TASK: Core Block Batch Translation

            BATCH TRANSLATION GUIDELINES:
            1. Translate each block separately while preserving Gutenberg structure
            2. Keep block delimiters and HTML comments intact
            3. Translate only text content within blocks
            4. Preserve all attributes, classes, and formatting
            5. Return blocks in the same order with BLOCK_N: prefix

            Blocks to translate:
            {$combined_content}

            Return translated blocks with BLOCK_0:, BLOCK_1:, etc. prefixes.";

        $translated_content = $this->api->translate_content($prompt);
        
        if (is_wp_error($translated_content)) {
            return $translated_content;
        }
        
        return $this->parse_batch_response($translated_content, count($batch));
    }

    /**
     * Parse batch translation response
     */
    private function parse_batch_response($response, $expected_count) {
        $results = array();
        
        // Split by BLOCK_N: markers
        $pattern = '/BLOCK_(\d+):\s*/';
        $parts = preg_split($pattern, $response, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        // Remove empty first element if it exists
        if (empty($parts[0])) {
            array_shift($parts);
        }
        
        // Parse results in pairs (index, content)
        for ($i = 0; $i < count($parts); $i += 2) {
            if (isset($parts[$i]) && isset($parts[$i + 1])) {
                $block_index = intval($parts[$i]);
                $block_content = trim($parts[$i + 1]);
                
                // Parse block content back to block array
                $parsed_blocks = parse_blocks($block_content);
                if (!empty($parsed_blocks)) {
                    $results[$block_index] = $parsed_blocks[0];
                }
            }
        }
        
        // Validate we got expected number of results
        if (count($results) !== $expected_count) {
            cgt_log("Expected {$expected_count} blocks, got " . count($results), 'WARNING');
        }
        
        return $results;
    }

    /**
     * Legacy method: translate blocks individually
     */
    private function translate_blocks_individually_legacy($blocks, $source_lang, $target_lang) {
        cgt_log("=== STARTING LEGACY INDIVIDUAL BLOCK TRANSLATION ===");
        
        $translated_blocks = array();
        $translatable_blocks = 0;
        
        // Count translatable blocks for progress
        foreach ($blocks as $block) {
            if (!$this->is_empty_block(serialize_block($block))) {
                $translatable_blocks++;
            }
        }
        
        cgt_log("Found {$translatable_blocks} translatable blocks out of " . count($blocks) . " total blocks");
        
        $current_translatable = 0;
        
        foreach ($blocks as $index => $block) {
            $serialized_block = serialize_block($block);
            
            if ($this->is_empty_block($serialized_block)) {
                $translated_blocks[] = $block;
                continue;
            }
            
            $current_translatable++;
            $this->send_progress_update($current_translatable, $translatable_blocks, $block['blockName']);
            
            $translated_content = $this->translate_single_serialized_block($serialized_block, $source_lang, $target_lang);
            
            if (is_wp_error($translated_content)) {
                cgt_log("Error translating block {$index}: " . $translated_content->get_error_message(), 'ERROR');
                $translated_blocks[] = $block; // Keep original on error
            } else {
                // Parse the translated content back to blocks
                $parsed_blocks = parse_blocks($translated_content);
                if (!empty($parsed_blocks)) {
                    $translated_blocks[] = $parsed_blocks[0];
                } else {
                    cgt_log("Failed to parse translated block {$index}, keeping original", 'WARNING');
                    $translated_blocks[] = $block;
                }
            }
            
            // Add delay between blocks
            if ($index < count($blocks) - 1) {
                sleep(1);
            }
        }
        
        // Reconstruct content from translated blocks
        $final_content = '';
        foreach ($translated_blocks as $block) {
            $final_content .= serialize_block($block);
        }
        
        cgt_log("=== LEGACY BLOCK TRANSLATION COMPLETED ===");
        
        return $final_content;
    }

    /**
     * Translate a single serialized block
     */
    private function translate_single_serialized_block($block_content, $source_lang, $target_lang) {
        // Special handling for HTML blocks with non-translatable content (iframes, embeds, etc.)
        if (strpos($block_content, 'wp:html') !== false) {
            // Check if this HTML block contains iframes or other embeds
            if (preg_match('/<(iframe|video|audio|embed|object|canvas|script)[^>]*>/i', $block_content)) {
                cgt_log("HTML block contains iframe/embed content - preserving original");
                return $block_content; // Return unchanged - no translation needed for iframe content
            }
            
            // For HTML blocks with translatable text content, add special instructions
            if (preg_match('/[a-zA-Z]{3,}/', $block_content)) {
                $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

                SPECIFIC TASK: HTML Block Translation

                CRITICAL INSTRUCTIONS FOR HTML BLOCKS:
                1. This is a WordPress HTML block (wp:html)
                2. PRESERVE ALL HTML tags, attributes, and structure EXACTLY
                3. Translate ONLY readable text content within HTML tags
                4. Keep ALL iframes, embeds, scripts, and multimedia elements unchanged
                5. Maintain all WordPress block comments and delimiters
                6. Do NOT modify any URLs, src attributes, or HTML attributes

                HTML Block to translate:
                {$block_content}

                Return the HTML block with ONLY the readable text translated, everything else preserved exactly.";
                
                cgt_log("Translating HTML block with text content (length: " . strlen($block_content) . ")");
                return $this->api->translate_content($prompt);
            } else {
                cgt_log("HTML block has no translatable text - preserving original");
                return $block_content; // Return unchanged if no translatable text
            }
        }
        
        // Standard block translation for non-HTML blocks
        $prompt = $this->get_translation_prompt($source_lang, $target_lang) . "

            SPECIFIC TASK: Single Gutenberg Block Translation

            BLOCK TRANSLATION GUIDELINES:
            1. Preserve all Gutenberg block structure and HTML comments
            2. Translate only the text content within the block
            3. Keep all attributes, classes, and formatting intact
            4. Maintain block delimiters exactly as they are
            5. Do not add or remove any HTML tags or block markup

            Block to translate:
            {$block_content}

            Return the translated block with structure preserved exactly.";

        cgt_log("Translating single block (length: " . strlen($block_content) . ")");
        
        $translated_content = $this->api->translate_content($prompt);
        
        if (is_wp_error($translated_content)) {
            cgt_log("API error translating block: " . $translated_content->get_error_message(), 'ERROR');
            return $translated_content;
        }
        
        // Clean up the response
        $translated_content = trim($translated_content);
        
        cgt_log("Block translation completed (output length: " . strlen($translated_content) . ")");
        
        return $translated_content;
    }

    /**
     * Translate a single Gutenberg block with recursive nested block handling
     */
    private function translate_single_block($block, $source_lang, $target_lang) {
        // Check if this is an ACF block (starts with 'acf/')
        if (isset($block['blockName']) && strpos($block['blockName'], 'acf/') === 0) {
            cgt_log("Detected ACF block: {$block['blockName']}");
            return $this->translate_acf_block($block, $source_lang, $target_lang);
        }
        
        // Skip empty blocks (but not blocks with nested content)
        if (empty($block['innerHTML']) && empty($block['innerContent']) && !$this->has_translatable_nested_blocks($block)) {
            return $block;
        }
        
        cgt_log("Translating single block: {$block['blockName']}");
        
        // Check if this block has nested blocks (like columns, groups, etc.)
        if (isset($block['innerBlocks']) && !empty($block['innerBlocks'])) {
            cgt_log("Block has nested blocks, using recursive translation");
            return $this->translate_block_with_nested_content($block, $source_lang, $target_lang);
        }
        
        // For simple blocks without nested content, use direct translation
        return $this->translate_simple_block($block, $source_lang, $target_lang);
    }

    /**
     * Translate block with nested content recursively
     */
    private function translate_block_with_nested_content($block, $source_lang, $target_lang) {
        cgt_log("Translating block with nested content: {$block['blockName']}");
        
        $translated_block = $block; // Start with original block
        
        // First, translate any direct content in the parent block (if it has any)
        if (!empty($block['innerHTML']) || !empty($block['innerContent'])) {
            // Create a temporary block without innerBlocks for translation
            $temp_block = array(
                'blockName' => $block['blockName'],
                'attrs' => $block['attrs'],
                'innerHTML' => $block['innerHTML'],
                'innerContent' => $block['innerContent'],
                'innerBlocks' => array() // Empty for this translation
            );
            
            $translated_temp = $this->translate_simple_block($temp_block, $source_lang, $target_lang);
            if (!is_wp_error($translated_temp)) {
                $translated_block['innerHTML'] = $translated_temp['innerHTML'];
                $translated_block['innerContent'] = $translated_temp['innerContent'];
            }
        }
        
        // Then, recursively translate each nested block
        $translated_inner_blocks = array();
        foreach ($block['innerBlocks'] as $inner_block) {
            cgt_log("Translating nested block: {$inner_block['blockName']}");
            $translated_inner_block = $this->translate_single_block($inner_block, $source_lang, $target_lang);
            
            if (is_wp_error($translated_inner_block)) {
                cgt_log("Error translating nested block, using original", 'WARNING');
                $translated_inner_blocks[] = $inner_block;
            } else {
                $translated_inner_blocks[] = $translated_inner_block;
            }
        }
        
        $translated_block['innerBlocks'] = $translated_inner_blocks;
        
        cgt_log("Completed translation of block with nested content");
        return $translated_block;
    }

    /**
     * Translate simple block without nesting
     */
    private function translate_simple_block($block, $source_lang, $target_lang) {
        // Prepare single block for translation
        $block_data = array(
            'blockName' => $block['blockName'],
            'attrs' => $block['attrs'],
            'innerHTML' => $block['innerHTML'],
            'innerContent' => $block['innerContent'],
            'innerBlocks' => isset($block['innerBlocks']) ? $block['innerBlocks'] : array()
        );
        
        $content_json = json_encode($block_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        
        // Get custom translation prompt from settings
        $base_prompt = $this->get_translation_prompt($source_lang, $target_lang);
        
        $prompt = $base_prompt . "

            SPECIFIC TASK: WordPress Gutenberg Block Translation

            CRITICAL JSON FORMAT REQUIREMENTS:
            1. Return ONLY a valid JSON object starting with { and ending with }
            2. ALL string values must use double quotes \"like this\"
            3. ALL quotes inside HTML content must be escaped as \\\"
            4. NO trailing commas before closing brackets
            5. NO extra text, explanations, or code blocks around the JSON

            TRANSLATION RULES:
            1. MAINTAIN STRUCTURE: Keep the exact JSON structure - only translate text values, never keys
            2. TRANSLATE ONLY TEXT: Only translate human-readable text content within 'innerHTML' and 'innerContent'
            3. PRESERVE SHORTCODES: Keep all shortcodes [shortcode_name] exactly as they are
            4. PRESERVE HTML TAGS: Keep all HTML tags and attributes exactly as they are
            5. PRESERVE blockName, attrs, and innerBlocks exactly as provided

            EXAMPLE OF CORRECT JSON FORMAT:
            {
                \"blockName\": \"core/paragraph\",
                \"attrs\": {},
                \"innerHTML\": \"<p class=\\\"example\\\">Translated text</p>\",
                \"innerContent\": [\"<p class=\\\"example\\\">Translated text</p>\"],
                \"innerBlocks\": []
            }

            Block to translate:
            {$content_json}

            Return ONLY the JSON object with proper escaping:";

        cgt_log("Translating simple block: {$block['blockName']}");
        cgt_log("Block translation prompt (last 200 chars): " . substr($prompt, -200));
        
        $translated_response = $this->api->translate_content($prompt);
        
        if (is_wp_error($translated_response)) {
            return $translated_response;
        }
        
        // Extract and validate JSON response
        cgt_log("Raw API response (first 500 chars): " . substr($translated_response, 0, 500) . "...");
        cgt_log("Raw API response (last 200 chars): " . substr($translated_response, -200));
        
        $translated_data = $this->extract_json_response($translated_response);
        if (is_wp_error($translated_data)) {
            cgt_log("JSON parsing failed for block: " . $translated_data->get_error_message(), 'WARNING');
            cgt_log("Attempting fallback text extraction translation");
            
            // Fallback: try to extract and translate just the text content
            $fallback_result = $this->fallback_text_translation($block, $translated_response, $source_lang, $target_lang);
            if (!is_wp_error($fallback_result)) {
                cgt_log("Fallback translation successful");
                return $fallback_result;
            }
            
            cgt_log("Using original block due to translation failure");
            return $block;
        }
        
        // Validate the translated block structure
        if (!isset($translated_data['blockName']) || !isset($translated_data['innerHTML']) || !isset($translated_data['innerContent'])) {
            cgt_log("Invalid block structure returned, using original", 'WARNING');
            return $block;
        }
        
        // Ensure innerBlocks is set
        if (!isset($translated_data['innerBlocks'])) {
            $translated_data['innerBlocks'] = isset($block['innerBlocks']) ? $block['innerBlocks'] : array();
        }
        
        // Apply unicode decoding to innerHTML and innerContent
        if (isset($translated_data['innerHTML'])) {
            $translated_data['innerHTML'] = $this->decode_all_unicode_escape_sequences($translated_data['innerHTML']);
        }
        
        if (isset($translated_data['innerContent']) && is_array($translated_data['innerContent'])) {
            foreach ($translated_data['innerContent'] as $key => $content) {
                if (is_string($content)) {
                    $translated_data['innerContent'][$key] = $this->decode_all_unicode_escape_sequences($content);
                }
            }
        }
        
        // Log successful block translation
        cgt_log("Block translation successful: " . $translated_data['blockName']);
        cgt_log("Original innerHTML: " . substr($block['innerHTML'], 0, 200) . "...");
        cgt_log("Translated innerHTML: " . substr($translated_data['innerHTML'], 0, 200) . "...");
        
        return $translated_data;
    }

    /**
     * Translate ACF blocks
     */
    private function translate_acf_block($block, $source_lang, $target_lang) {
        cgt_log("Translating ACF block: " . $block['blockName']);
        
        // For ACF blocks, we need to be careful with the data structure
        // For now, just translate innerHTML and innerContent like a simple block
        return $this->translate_simple_block($block, $source_lang, $target_lang);
    }

    /**
     * Check if a block has translatable nested blocks
     */
    private function has_translatable_nested_blocks($block) {
        if (!isset($block['innerBlocks']) || empty($block['innerBlocks'])) {
            return false;
        }
        
        foreach ($block['innerBlocks'] as $inner_block) {
            if (!empty($inner_block['innerHTML']) || !empty($inner_block['innerContent'])) {
                return true;
            }
            
            // Recursively check nested blocks
            if ($this->has_translatable_nested_blocks($inner_block)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Check if a block is empty or should be skipped
     */
    private function is_empty_block($block_content) {
        // Remove HTML comments and whitespace
        $content = preg_replace('/<!--.*?-->/s', '', $block_content);
        $content = trim($content);
        
        // Empty if no content left
        if (empty($content)) {
            return true;
        }
        
        // Skip spacer and separator blocks
        if (strpos($block_content, 'wp:spacer') !== false ||
            strpos($block_content, 'wp:separator') !== false) {
            return true;
        }
        
        // Special handling for HTML blocks with meaningful content (iframes, embeds, etc.)
        if (strpos($block_content, 'wp:html') !== false) {
            // HTML blocks containing iframes, videos, or other embeds should not be considered empty
            if (preg_match('/<(iframe|video|audio|embed|object|canvas|svg|script)[^>]*>/i', $content)) {
                return false; // These have meaningful content even without text
            }
        }
        
        // Check for blocks with only non-text content (but exclude HTML blocks with meaningful elements)
        if (preg_match('/<[^>]+>/', $content) && !preg_match('/[a-zA-Z]/', $content)) {
            return true;
        }
        
        return false;
    }

    /**
     * Send progress update
     */
    private function send_progress_update($current, $total, $block_name = '') {
        if (ob_get_level()) {
            $percentage = round(($current / $total) * 100, 1);
            $message = "Translating block {$current}/{$total}";
            
            if (!empty($block_name)) {
                $message .= " ({$block_name})";
            }
            
            $progress_data = array(
                'type' => 'block_progress',
                'current' => $current,
                'total' => $total,
                'percentage' => $percentage . '%',
                'block_name' => $block_name,
                'message' => $message
            );
            
            echo json_encode($progress_data) . "\n";
            ob_flush();
            flush();
        }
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
     * Decode all unicode escape sequences
     */
    private function decode_all_unicode_escape_sequences($str) {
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
     * Fallback text translation when JSON parsing fails
     */
    private function fallback_text_translation($original_block, $failed_response, $source_lang, $target_lang) {
        // Extract any translatable text from the failed response
        $text_content = '';
        
        // Try to extract text content from the response, even if JSON is malformed
        if (preg_match('/"innerHTML":\s*"([^"]*)"/', $failed_response, $matches)) {
            $text_content = $matches[1];
        } elseif (preg_match('/innerHTML[^:]*:\s*["\']([^"\']*)["\']/', $failed_response, $matches)) {
            $text_content = $matches[1];
        }
        
        if (empty($text_content)) {
            return new WP_Error('no_fallback_text', 'No translatable text found in failed response');
        }
        
        // Decode and clean the extracted text
        $text_content = html_entity_decode($text_content, ENT_QUOTES, 'UTF-8');
        $text_content = $this->decode_all_unicode_escape_sequences($text_content);
        
        // If we found meaningful text and it's different from original, use it
        $original_text = strip_tags($original_block['innerHTML']);
        if (!empty($text_content) && $text_content !== $original_text) {
            $modified_block = $original_block;
            
            // Simple text replacement in innerHTML and innerContent
            if (isset($modified_block['innerHTML'])) {
                $modified_block['innerHTML'] = str_replace($original_text, $text_content, $modified_block['innerHTML']);
            }
            
            if (isset($modified_block['innerContent']) && is_array($modified_block['innerContent'])) {
                foreach ($modified_block['innerContent'] as $key => $content) {
                    if (is_string($content)) {
                        $modified_block['innerContent'][$key] = str_replace($original_text, $text_content, $content);
                    }
                }
            }
            
            cgt_log("Fallback translation applied to block text");
            return $modified_block;
        }
        
        return new WP_Error('fallback_failed', 'Fallback text translation failed');
    }

    /**
     * Calculate optimal batch size based on content complexity
     */
    private function calculate_optimal_batch_size($blocks) {
        $total_content_length = 0;
        $complex_blocks = 0;
        
        foreach ($blocks as $block) {
            $block_content = $block['innerHTML'] . implode('', $block['innerContent']);
            $total_content_length += strlen($block_content);
            
            // Complex blocks (tables, lists, etc.) should be in smaller batches
            if (in_array($block['blockName'], ['core/table', 'core/list', 'core/group', 'core/columns'])) {
                $complex_blocks++;
            }
        }
        
        $avg_content_length = $total_content_length / count($blocks);
        
        // Adjust batch size based on content characteristics
        if ($avg_content_length > 1000 || $complex_blocks > count($blocks) * 0.3) {
            return 3; // Smaller batches for complex/large content
        } elseif ($avg_content_length > 500) {
            return 5; // Medium batches
        } else {
            return 8; // Larger batches for simple content
        }
    }

    /**
     * Translate blocks in optimized batches for better performance
     */
    private function translate_blocks_in_batches($blocks, $source_lang, $target_lang) {
        cgt_log("Starting batch translation for " . count($blocks) . " blocks");
        
        // Configure batch size based on content complexity
        $batch_size = $this->calculate_optimal_batch_size($blocks);
        cgt_log("Using batch size: {$batch_size}");
        
        $batches = array_chunk($blocks, $batch_size);
        $total_batches = count($batches);
        $translated_results = array();
        $processed_blocks = 0;
        
        foreach ($batches as $batch_index => $batch) {
            cgt_log("Processing batch " . ($batch_index + 1) . "/{$total_batches} with " . count($batch) . " blocks");
            
            // Send progress update
            $this->send_progress_update($processed_blocks + 1, count($blocks), "Batch " . ($batch_index + 1) . "/{$total_batches}");
            
            $batch_result = $this->translate_block_batch($batch, $source_lang, $target_lang);
            
            if (is_wp_error($batch_result)) {
                cgt_log("Batch {$batch_index} failed: " . $batch_result->get_error_message(), 'ERROR');
                // Fallback to individual translation for this batch
                $individual_results = $this->translate_blocks_individually($batch, $source_lang, $target_lang);
                if (is_wp_error($individual_results)) {
                    return $individual_results;
                }
                $batch_result = $individual_results;
            }
            
            // Add results to the main array
            foreach ($batch_result as $result) {
                $translated_results[] = $result;
            }
            
            $processed_blocks += count($batch);
            
            // Send progress update
            $this->send_progress_update($processed_blocks, count($blocks), "Completed batch " . ($batch_index + 1));
            
            // Adaptive delay based on API performance
            if ($batch_index < $total_batches - 1) {
                // Reduce delay for better performance
                sleep(1);
            }
        }
        
        cgt_log("Batch translation completed successfully");
        return $translated_results;
    }

    /**
     * Translate blocks individually (fallback method)
     */
    private function translate_blocks_individually($blocks, $source_lang, $target_lang) {
        cgt_log("Starting individual translation for " . count($blocks) . " blocks");
        
        $translated_results = array();
        
        foreach ($blocks as $index => $block) {
            cgt_log("Translating individual block " . ($index + 1) . "/" . count($blocks) . ": {$block['blockName']}");
            
            // Send progress update
            $this->send_progress_update($index + 1, count($blocks), $block['blockName']);
            
            $translated_block = $this->translate_single_block($block, $source_lang, $target_lang);
            
            if (is_wp_error($translated_block)) {
                cgt_log("Error translating block {$index}: " . $translated_block->get_error_message(), 'ERROR');
                // Use original block if translation fails
                $translated_results[] = $block;
            } else {
                $translated_results[] = $translated_block;
            }
            
            // Minimal delay between blocks for individual processing
            if ($index < count($blocks) - 1) {
                usleep(500000); // 0.5 seconds instead of 1 second
            }
        }
        
        return $translated_results;
    }

    /**
     * Translate a batch of blocks in a single API call
     */
    private function translate_block_batch($batch, $source_lang, $target_lang) {
        cgt_log("Translating batch of " . count($batch) . " blocks");
        
        // Prepare batch data for translation
        $batch_data = array();
        foreach ($batch as $index => $block) {
            $batch_data[] = array(
                'index' => $index,
                'blockName' => $block['blockName'],
                'attrs' => $block['attrs'],
                'innerHTML' => $block['innerHTML'],
                'innerContent' => $block['innerContent'],
                'innerBlocks' => isset($block['innerBlocks']) ? $block['innerBlocks'] : array()
            );
        }
        
        $content_json = json_encode($batch_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        
        // Get custom translation prompt from settings
        $base_prompt = $this->get_translation_prompt($source_lang, $target_lang);
        
        $prompt = $base_prompt . "

            SPECIFIC TASK: WordPress Gutenberg Blocks Array Translation (Batch Processing)

            CRITICAL JSON FORMAT REQUIREMENTS:
            1. Return ONLY a valid JSON array starting with [ and ending with ]
            2. ALL string values must use double quotes \"like this\"
            3. ALL quotes inside HTML content must be escaped as \\\"
            4. NO trailing commas before closing brackets
            5. NO extra text, explanations, or code blocks around the JSON

            TRANSLATION RULES:
            1. MAINTAIN STRUCTURE: Keep the exact JSON array structure - only translate text values, never keys
            2. TRANSLATE ONLY TEXT: Only translate human-readable text content within 'innerHTML' and 'innerContent'
            3. PRESERVE SHORTCODES: Keep all shortcodes [shortcode_name] exactly as they are
            4. PRESERVE HTML TAGS: Keep all HTML tags and attributes exactly as they are
            5. PRESERVE blockName, attrs, and innerBlocks exactly as provided
            6. PRESERVE ORDER: Maintain the exact order of blocks in the array

            EXAMPLE OF CORRECT JSON ARRAY FORMAT:
            [
                {
                    \"blockName\": \"core/paragraph\",
                    \"attrs\": {},
                    \"innerHTML\": \"<p class=\\\"example\\\">Translated text</p>\",
                    \"innerContent\": [\"<p class=\\\"example\\\">Translated text</p>\"],
                    \"innerBlocks\": []
                }
            ]

            Blocks array to translate:
            {$content_json}

            Return ONLY the JSON array with proper escaping:";

        cgt_log("Sending batch translation request (content length: " . strlen($content_json) . ")");
        
        // Use shorter timeout for batch requests to fail faster if needed
        $translated_response = $this->api->translate_content($prompt, 2);
        
        if (is_wp_error($translated_response)) {
            cgt_log("Batch API call failed: " . $translated_response->get_error_message(), 'ERROR');
            return $translated_response;
        }
        
        // Extract and validate JSON response
        $translated_data = $this->extract_json_response($translated_response);
        if (is_wp_error($translated_data)) {
            cgt_log("Batch JSON parsing failed: " . $translated_data->get_error_message(), 'ERROR');
            return $translated_data;
        }
        
        // Validate that we got the expected number of blocks
        if (!is_array($translated_data) || count($translated_data) !== count($batch)) {
            cgt_log("Batch returned incorrect number of blocks. Expected: " . count($batch) . ", Got: " . count($translated_data), 'ERROR');
            return new WP_Error('invalid_batch_response', 'Batch translation returned incorrect number of blocks');
        }
        
        // Validate each block in the batch
        $validated_blocks = array();
        foreach ($translated_data as $index => $block_data) {
            if (!isset($block_data['blockName']) || !isset($block_data['innerHTML']) || !isset($block_data['innerContent'])) {
                cgt_log("Block {$index} in batch has invalid structure", 'ERROR');
                return new WP_Error('invalid_block_structure', "Block {$index} has invalid structure");
            }
            
            // Ensure innerBlocks is set
            if (!isset($block_data['innerBlocks'])) {
                $original_block = $batch[$index];
                $block_data['innerBlocks'] = isset($original_block['innerBlocks']) ? $original_block['innerBlocks'] : array();
            }
            
            // Apply unicode decoding to innerHTML and innerContent
            if (isset($block_data['innerHTML'])) {
                $block_data['innerHTML'] = $this->decode_all_unicode_escape_sequences($block_data['innerHTML']);
            }
            
            if (isset($block_data['innerContent']) && is_array($block_data['innerContent'])) {
                foreach ($block_data['innerContent'] as $content_key => $content) {
                    if (is_string($content)) {
                        $block_data['innerContent'][$content_key] = $this->decode_all_unicode_escape_sequences($content);
                    }
                }
            }
            
            $validated_blocks[] = $block_data;
        }
        
        cgt_log("Batch translation successful for " . count($validated_blocks) . " blocks");
        return $validated_blocks;
    }
}