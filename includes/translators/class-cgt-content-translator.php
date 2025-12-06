<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Content_Translator {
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
     * Translates the post content (legacy content without Gutenberg blocks).
     *
     * @param int    $post_id     The ID of the post to translate.
     * @param string $source_lang The source language code.
     * @param string $target_lang The target language code.
     * @param bool   $force_legacy Whether to force legacy translation ignoring blocks.
     *
     * @return string|WP_Error The translated content or an error object.
     */
    public function translate_post_content($post_id, $source_lang, $target_lang, $force_legacy = false) {
        // Force logging to ensure it works
        cgt_log("CGT-FORCE: Starting content translation for post {$post_id}");
        cgt_log("=== STARTING CONTENT TRANSLATION ===");
        cgt_log("Post ID: {$post_id}, Source: {$source_lang}, Target: {$target_lang}");
        
        // CRITICAL: Clear WordPress cache before fetching content
        // This prevents reading stale data if other translators have run first
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        wp_cache_delete($post_id, 'post_meta');
        cgt_log("Cleared WordPress cache before fetching content");
        
        // Fetch content directly from database to bypass any remaining cache
        global $wpdb;
        $original_content = $wpdb->get_var($wpdb->prepare(
            "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d",
            $post_id
        ));
        
        if (!$original_content) {
            cgt_log("CGT-FORCE: No content found for post {$post_id}");
            cgt_log("No content found to translate for post {$post_id}", 'ERROR');
            return new WP_Error('no_content', 'No content found to translate.');
        }
        
        cgt_log("Fetched fresh content from database (bypassed cache)");
        
        // Pre-process content to fix existing escape issues
        $original_content = $this->preprocess_content_for_translation($original_content);

        $content_length = strlen($original_content);
        cgt_log("CGT-FORCE: Content length is {$content_length} characters");
        cgt_log("Original content length: " . $content_length);
        cgt_log("Original content preview: " . substr($original_content, 0, 200) . "...");
        
        // Check if content contains Gutenberg blocks
        $has_blocks = has_blocks($original_content);
        cgt_log("CGT-FORCE: Has blocks: " . ($has_blocks ? 'YES' : 'NO'));
        cgt_log("Content has Gutenberg blocks: " . ($has_blocks ? 'YES' : 'NO'));
        
        // This class is for legacy content (no blocks), so if blocks exist, delegate to block translator
        // UNLESS force_legacy is enabled, which bypasses block detection
        if ($has_blocks && !$force_legacy) {
            cgt_log("Content has blocks - should use block translator instead", 'WARNING');
            return new WP_Error('has_blocks', 'Content contains blocks. Use CGT_Block_Translator instead.');
        } elseif ($has_blocks && $force_legacy) {
            cgt_log("Content has blocks but force_legacy enabled - proceeding with legacy translation", 'INFO');
        }

        // Legacy content translator always uses complete content translation
        // No chunking - let AI handle the full content naturally
        cgt_log("CGT Content Translator: Processing legacy content as complete unit (no chunking)");
        cgt_log("Content length: {$content_length} chars - translating as single unit...");
        $translated_content = $this->translate_content_simple($original_content, $source_lang, $target_lang);

        if (is_wp_error($translated_content)) {
            cgt_log("Translation failed: " . $translated_content->get_error_message(), 'ERROR');
            return $translated_content;
        }

        cgt_log("Translation completed, length: " . strlen($translated_content));
        cgt_log("Content translation completed successfully for post {$post_id}");
        cgt_log("=== CONTENT TRANSLATION COMPLETED ===");
        
        return $translated_content;
    }

    /**
     * Update the post content
     *
     * @param int    $post_id           The post ID
     * @param string $translated_content The translated content
     * @return bool|WP_Error Success status or error
     */
    public function update_post_content($post_id, $translated_content) {
        cgt_log("Content Translator: Updating post content with robust verification...");
        cgt_log("Post ID: {$post_id}");
        cgt_log("Content to save (length: " . strlen($translated_content) . ")");
        cgt_log("Content preview: " . substr($translated_content, 0, 500) . "...");
        
        // Use the robust save method from CGT_Translate class with verification and retry
        $cgt_translate = CGT_Translate::get_instance();
        $save_result = $this->robust_save_content($post_id, $translated_content);
        
        if (is_wp_error($save_result)) {
            cgt_log("Content Translator: Robust save failed: " . $save_result->get_error_message(), 'ERROR');
            return $save_result;
        }

        cgt_log("Content Translator: Content saved and verified successfully!");
        
        // CRITICAL: Immediately verify content one more time after return from save
        // This catches if something overwrote it between verification and return
        usleep(100000); // Wait 0.1 seconds
        clean_post_cache($post_id);
        wp_cache_delete($post_id, 'posts');
        
        global $wpdb;
        $final_check = $wpdb->get_var($wpdb->prepare(
            "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d",
            $post_id
        ));
        
        $final_length = strlen($final_check);
        $expected_length = strlen($translated_content);
        
        cgt_log("=== FINAL CONTENT VERIFICATION (After Save) ===");
        cgt_log("Post ID: {$post_id}");
        cgt_log("Expected length: {$expected_length}");
        cgt_log("Final DB length: {$final_length}");
        cgt_log("Expected content: " . substr($translated_content, 0, 100) . "...");
        cgt_log("Final DB content: " . substr($final_check, 0, 100) . "...");
        
        if ($final_length !== $expected_length) {
            cgt_log("WARNING: Content changed after save! Something overwrote it!", 'ERROR');
            cgt_log("Length changed from {$expected_length} to {$final_length}", 'ERROR');
        } else {
            cgt_log("✓ Final verification passed - content still correct in DB");
        }
        
        return true;
    }
    
    /**
     * Robust save with verification and retry (mirrors CGT_Translate logic)
     * 
     * @param int $post_id Post ID to update
     * @param string $content Content to save
     * @param int $max_retries Maximum number of retry attempts
     * @return true|WP_Error True on success, WP_Error on failure
     */
    private function robust_save_content($post_id, $content, $max_retries = 3) {
        cgt_log("=== STARTING ROBUST CONTENT SAVE (Content Translator) ===");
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
                    $wait_time = $attempt * 2;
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
            
            // WordPress may apply transformations
            $length_difference = abs($saved_length - $expected_length);
            $length_tolerance = max(100, $expected_length * 0.02); // 2% or 100 chars tolerance
            
            cgt_log("Length difference: {$length_difference} characters (tolerance: {$length_tolerance})");
            
            // Check hash match or length similarity
            if ($saved_hash === $expected_hash) {
                cgt_log("✓ Content hash matches exactly - save verified!", 'SUCCESS');
                
                // CRITICAL: Clear cache after successful save so other translators get fresh data
                clean_post_cache($post_id);
                wp_cache_delete($post_id, 'posts');
                wp_cache_delete($post_id, 'post_meta');
                cgt_log("Cleared cache after save to ensure other translators get fresh data");
                
                cgt_log("=== ROBUST CONTENT SAVE SUCCESSFUL ===");
                return true;
            } elseif ($length_difference <= $length_tolerance) {
                cgt_log("✓ Content length is within tolerance - save verified!", 'SUCCESS');
                cgt_log("Note: Hash doesn't match (WordPress may have applied transformations)");
                
                // CRITICAL: Clear cache after successful save so other translators get fresh data
                clean_post_cache($post_id);
                wp_cache_delete($post_id, 'posts');
                wp_cache_delete($post_id, 'post_meta');
                cgt_log("Cleared cache after save to ensure other translators get fresh data");
                
                cgt_log("=== ROBUST CONTENT SAVE SUCCESSFUL (WITH TRANSFORMATIONS) ===");
                return true;
            } else {
                cgt_log("ERROR: Content length mismatch exceeds tolerance", 'ERROR');
                cgt_log("Expected: {$expected_length} chars, Got: {$saved_length} chars, Diff: {$length_difference} chars");
                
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
     * Preprocess content to fix existing escape issues before translation
     */
    private function preprocess_content_for_translation($content) {
        cgt_log("Preprocessing content - input length: " . strlen($content));
        cgt_log("Preprocessing content - sample: " . substr($content, 0, 200) . "...");
        
        // Fix existing unicode escape sequences in content first
        $content = $this->decode_all_unicode_escape_sequences($content);
        
        // Fix double line breaks that show as "nn"
        $content = str_replace('nn<!--', "\n\n<!--", $content);
        $content = str_replace('-->nn', "-->\n\n", $content);
        
        // Clean up any malformed escape sequences
        $content = html_entity_decode($content, ENT_QUOTES, 'UTF-8');
        
        cgt_log("Content preprocessing completed - output length: " . strlen($content));
        cgt_log("Content preprocessing completed - sample: " . substr($content, 0, 200) . "...");
        
        return $content;
    }


    /**
     * Translate content using simple text-based approach
     */
    private function translate_content_simple($content, $source_lang, $target_lang) {
        cgt_log("Using simple text translation approach");
        
        // Create a simple, direct prompt that won't be translated itself
        // DO NOT use get_translation_prompt() as it may contain language variables that get substituted
        $full_prompt = "Translate the following content from {$source_lang} to {$target_lang}. 

        IMPORTANT: Return ONLY the translated text. Do not include any instructions, explanations, or additional text in your response.

        Content to translate:
        {$content}";

        cgt_log("Sending simple translation request to API (content length: " . strlen($content) . ")...");
        cgt_log("Full prompt length: " . strlen($full_prompt) . " characters");
        cgt_log("Prompt preview: " . substr($full_prompt, 0, 300) . "...");

        // Legacy content translator always uses complete content without chunking
        // Let the AI and API handle token limits naturally
        cgt_log("Processing complete legacy content (no artificial chunking)");
        $translated_content = $this->api->translate_content($full_prompt);

        if (is_wp_error($translated_content)) {
            return $translated_content;
        }

        // Decode Unicode escape sequences
        $translated_content = wp_specialchars_decode($translated_content, ENT_QUOTES);
        $decoded_content = $this->decode_all_unicode_escape_sequences($translated_content);
        
        return $decoded_content;
    }


    /**
     * Decode all unicode escape sequences
     */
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
}