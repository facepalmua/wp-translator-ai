<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_AJAX_Handler {
    private static $instance = null;
    private $translate;
    private $title_translator;
    private $url_translator;
    private $yoast_translator;
    private $acf_translator;
    private $excerpt_translator;
    private $content_translator;
    private $block_translator;
    
    // Static cache for parent pages created/found during bulk operations
    private static $bulk_parent_cache = array();

    private function __construct() {
        $this->translate = CGT_Translate::get_instance();
        
        // Initialize specialized translator instances
        $this->title_translator = CGT_Title_Translator::get_instance();
        $this->url_translator = CGT_URL_Translator::get_instance();
        $this->yoast_translator = CGT_Yoast_Translator::get_instance();
        $this->acf_translator = CGT_ACF_Translator::get_instance();
        $this->excerpt_translator = CGT_Excerpt_Translator::get_instance();
        $this->content_translator = CGT_Content_Translator::get_instance();
        $this->block_translator = CGT_Block_Translator::get_instance();
        add_action('wp_ajax_cgt_translate', array($this, 'handle_translate'));
        add_action('wp_ajax_cgt_translate_blocks_individually', array($this, 'handle_translate_blocks_individually'));
        add_action('wp_ajax_cgt_translate_legacy_content', array($this, 'handle_translate_legacy_content'));
        add_action('wp_ajax_cgt_translate_acf', array($this, 'handle_translate_acf'));
        add_action('wp_ajax_cgt_translate_excerpt', array($this, 'handle_translate_excerpt'));
        add_action('wp_ajax_cgt_translate_url', array($this, 'handle_translate_url'));
        add_action('wp_ajax_cgt_translate_yoast', array($this, 'handle_translate_yoast'));
        add_action('wp_ajax_cgt_translate_title', array($this, 'handle_translate_title'));
        add_action('wp_ajax_cgt_update_meta_fields', array($this, 'handle_update_meta_fields'));
        add_action('wp_ajax_cgt_create_post_copy', array($this, 'handle_create_post_copy'));
        add_action('wp_ajax_cgt_finalize_translation', array($this, 'handle_finalize_translation'));
        add_action('wp_ajax_cgt_check_parent_page', array($this, 'handle_check_parent_page'));
        add_action('wp_ajax_cgt_check_parent_hierarchies_batch', array($this, 'handle_check_parent_hierarchies_batch'));
        add_action('wp_ajax_cgt_diagnose_api', array($this, 'handle_diagnose_api'));
        add_action('wp_ajax_cgt_delete_post', array($this, 'handle_delete_post'));
        add_action('wp_ajax_cgt_bulk_delete_posts', array($this, 'handle_bulk_delete_posts'));
        // Test translation handlers moved to CGT_Test_Translation class
        
        // Hook into WordPress delete actions for comprehensive cleanup
        add_action('before_delete_post', array($this, 'handle_before_delete_post'));
        
        // String translation AJAX handlers
        add_action('wp_ajax_cgt_scan_strings', array($this, 'handle_scan_strings'));
        add_action('wp_ajax_cgt_load_strings_for_translation', array($this, 'handle_load_strings_for_translation'));
        add_action('wp_ajax_cgt_get_string_details', array($this, 'handle_get_string_details'));
        add_action('wp_ajax_cgt_translate_single_string', array($this, 'handle_translate_single_string'));
        add_action('wp_ajax_cgt_bulk_translate_strings', array($this, 'handle_bulk_translate_strings'));
        add_action('wp_ajax_cgt_save_string_translation', array($this, 'handle_save_string_translation'));
        add_action('wp_ajax_cgt_delete_string_translation', array($this, 'handle_delete_string_translation'));
        add_action('wp_ajax_cgt_delete_string', array($this, 'handle_delete_string'));
        add_action('wp_ajax_cgt_export_translations', array($this, 'handle_export_translations'));
        add_action('wp_ajax_cgt_import_translations', array($this, 'handle_import_translations'));
        add_action('wp_ajax_cgt_cleanup_deprecated_strings', array($this, 'handle_cleanup_deprecated_strings'));
        add_action('wp_ajax_cgt_update_translation_inline', array($this, 'handle_update_translation_inline'));
        add_action('wp_ajax_cgt_sync_to_theme_files', array($this, 'handle_sync_to_theme_files'));
        
        // Internal links AJAX handlers
        add_action('wp_ajax_cgt_scan_internal_links', array($this, 'handle_scan_internal_links'));
        add_action('wp_ajax_cgt_preview_link_changes', array($this, 'handle_preview_link_changes'));
        add_action('wp_ajax_cgt_apply_link_changes', array($this, 'handle_apply_link_changes'));
        add_action('wp_ajax_cgt_export_link_report', array($this, 'handle_export_link_report'));
        
        // Menu translation AJAX handlers
        add_action('wp_ajax_cgt_scan_menu_translations', array($this, 'handle_scan_menu_translations'));
        add_action('wp_ajax_cgt_create_translated_menu', array($this, 'handle_create_translated_menu'));
        add_action('wp_ajax_cgt_delete_translated_menu', array($this, 'handle_delete_translated_menu'));
        add_action('wp_ajax_cgt_get_menu_translation_status', array($this, 'handle_get_menu_translation_status'));
        add_action('wp_ajax_cgt_assign_menu_to_language', array($this, 'handle_assign_menu_to_language'));
        
        // Fix permalinks AJAX handlers
        add_action('wp_ajax_cgt_scan_permalink', array($this, 'handle_scan_permalink'));
        add_action('wp_ajax_cgt_fix_permalink', array($this, 'handle_fix_permalink'));
        add_action('wp_ajax_cgt_scan_permalink_batch', array($this, 'handle_scan_permalink_batch'));
        add_action('wp_ajax_cgt_fix_permalink_batch', array($this, 'handle_fix_permalink_batch'));

        // JavaScript translation AJAX handlers (for non-legacy content translation)
        add_action('wp_ajax_cgt_get_post_content_for_translation', array($this, 'handle_get_post_content_for_translation'));
        add_action('wp_ajax_cgt_analyze_post_content', array($this, 'handle_analyze_post_content'));
        add_action('wp_ajax_cgt_save_translated_content', array($this, 'handle_save_translated_content'));

        // Bulk parent cache management
        add_action('wp_ajax_cgt_clear_bulk_parent_cache', array($this, 'handle_clear_bulk_parent_cache'));
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function handle_translate() {
        $this->process_translation('content');
    }

    /**
     * Handle individual block translation AJAX request
     */
    public function handle_translate_blocks_individually() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        // Validate required parameters
        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        cgt_log("AJAX: Starting individual block translation for post {$post_id}");
        
        // Set headers for streaming response if possible
        if (!headers_sent()) {
            header('Content-Type: text/plain');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
        }

        // Start output buffering to ensure we can send streaming data
        if (ob_get_level()) {
            ob_end_flush();
        }

        // Send start message
        $this->send_streaming_response(array(
            'type' => 'start',
            'message' => 'Starting comprehensive block translation with full debug logging...'
        ));

        // Perform the translation using specialized block translator with smart batching
        cgt_log("AJAX: About to call block_translator->translate_post_blocks_individually()");
        $translated_content = $this->block_translator->translate_post_blocks_individually($post_id, $source_lang, $target_lang);
        cgt_log("AJAX: Block translation returned, checking result...");

        // Check if translation was successful
        if (is_wp_error($translated_content)) {
            $error_message = "Translation failed: " . $translated_content->get_error_message();
            cgt_log("AJAX: Translation failed - {$error_message}");
            
            $this->send_streaming_response(array(
                'type' => 'error',
                'message' => $error_message
            ));
            
            wp_send_json_error($error_message);
        } elseif (empty($translated_content)) {
            // CRITICAL: Check for empty/null content
            $error_message = "Translation returned empty content - API may have timed out or failed silently";
            cgt_log("AJAX: Block translation failed - {$error_message}", 'ERROR');
            cgt_log("AJAX: translated_content type: " . gettype($translated_content));
            cgt_log("AJAX: translated_content value: " . var_export($translated_content, true));
            
            $this->send_streaming_response(array(
                'type' => 'error',
                'message' => $error_message
            ));
            
            wp_send_json_error($error_message);
        } else {
            // Send progress update 
            $this->send_streaming_response(array(
                'type' => 'progress',
                'message' => "Translation completed successfully"
            ));
            
            cgt_log("AJAX: Translation successful, updating post content");
            cgt_log("AJAX: Final content length: " . strlen($translated_content));
            
            // Update the post with translated content using block translator
            $update_result = $this->block_translator->update_post_content($post_id, $translated_content);

            if (is_wp_error($update_result)) {
                $error_message = $update_result->get_error_message();
                cgt_log("AJAX: Post update failed - {$error_message}");
                
                $this->send_streaming_response(array(
                    'type' => 'error',
                    'message' => 'Translation completed but failed to update post: ' . $error_message
                ));
                
                wp_send_json_error('Translation completed but failed to update post: ' . $error_message);
            } else {
                cgt_log("AJAX: Post updated successfully");
                
                // Publish the post immediately after successful content update
                cgt_log("AJAX: Setting post {$post_id} to published status");
                
                // CRITICAL: Clear cache before publish to prevent overwriting translated content
                clean_post_cache($post_id);
                wp_cache_delete($post_id, 'posts');
                wp_cache_delete($post_id, 'post_meta');
                cgt_log("AJAX: Cleared cache before publish to protect translated content");
                
                $publish_result = wp_update_post(array(
                    'ID' => $post_id,
                    'post_status' => 'publish'
                ));
                
                if (is_wp_error($publish_result)) {
                    cgt_log("AJAX: Failed to publish post {$post_id}: " . $publish_result->get_error_message(), 'ERROR');
                } else {
                    cgt_log("AJAX: Successfully published post {$post_id}");
                    
                    // Verify post status
                    $final_status = get_post_status($post_id);
                    cgt_log("AJAX: Final post status for {$post_id}: {$final_status}");
                }
                
                $success_message = "Translation and publishing completed successfully";
                
                $this->send_streaming_response(array(
                    'type' => 'complete',
                    'success' => true,
                    'message' => $success_message
                ));
                
                wp_send_json_success(array(
                    'message' => $success_message,
                    'post_id' => $post_id,
                    'post_status' => get_post_status($post_id),
                    'final_content_length' => strlen($translated_content)
                ));
            }
        }
    }

    /**
     * Send streaming response for real-time updates
     */
    private function send_streaming_response($data) {
        echo json_encode($data) . "\n";
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            flush();
        }
    }

    /**
     * Handle legacy content translation AJAX request (for non-Gutenberg content)
     */
    public function handle_translate_legacy_content() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        // Validate required parameters
        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        cgt_log("AJAX: Starting legacy content translation for post {$post_id}");
        
        // Set headers for streaming response if possible
        if (!headers_sent()) {
            header('Content-Type: text/plain');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
        }

        // Start output buffering to ensure we can send streaming data
        if (ob_get_level()) {
            ob_end_flush();
        }

        // Send start message
        $this->send_streaming_response(array(
            'type' => 'start',
            'message' => 'Starting legacy content translation (HTML/text content)...'
        ));

        // Perform the translation using specialized content translator with force_legacy enabled
        cgt_log("AJAX: About to call content_translator->translate_post_content()");
        $translated_content = $this->content_translator->translate_post_content($post_id, $source_lang, $target_lang, true);
        cgt_log("AJAX: Content translation returned, checking result...");

        // Check if translation was successful
        if (is_wp_error($translated_content)) {
            $error_message = "Translation failed: " . $translated_content->get_error_message();
            cgt_log("AJAX: Legacy content translation failed - {$error_message}");
            
            $this->send_streaming_response(array(
                'type' => 'error',
                'message' => $error_message
            ));
            
            wp_send_json_error($error_message);
        } elseif (empty($translated_content)) {
            // CRITICAL: Check for empty/null content
            $error_message = "Translation returned empty content - API may have timed out or failed silently";
            cgt_log("AJAX: Legacy content translation failed - {$error_message}", 'ERROR');
            cgt_log("AJAX: translated_content type: " . gettype($translated_content));
            cgt_log("AJAX: translated_content value: " . var_export($translated_content, true));
            
            $this->send_streaming_response(array(
                'type' => 'error',
                'message' => $error_message
            ));
            
            wp_send_json_error($error_message);
        } else {
            // Send progress update 
            $this->send_streaming_response(array(
                'type' => 'progress',
                'message' => "Legacy content translation completed successfully"
            ));
            
            cgt_log("AJAX: Legacy content translation successful, updating post content");
            cgt_log("AJAX: Final content length: " . strlen($translated_content));
            
            // Update the post with translated content using content translator
            $update_result = $this->content_translator->update_post_content($post_id, $translated_content);

            if (is_wp_error($update_result)) {
                $error_message = $update_result->get_error_message();
                cgt_log("AJAX: Post update failed - {$error_message}");
                
                $this->send_streaming_response(array(
                    'type' => 'error',
                    'message' => 'Translation completed but failed to update post: ' . $error_message
                ));
                
                wp_send_json_error('Translation completed but failed to update post: ' . $error_message);
            } else {
                cgt_log("AJAX: Post updated successfully");
                
                // Publish the post immediately after successful content update
                cgt_log("AJAX: Setting post {$post_id} to published status");
                
                // CRITICAL: Clear cache before publish to prevent overwriting translated content
                clean_post_cache($post_id);
                wp_cache_delete($post_id, 'posts');
                wp_cache_delete($post_id, 'post_meta');
                cgt_log("AJAX: Cleared cache before publish to protect translated content");
                
                $publish_result = wp_update_post(array(
                    'ID' => $post_id,
                    'post_status' => 'publish'
                ));
                
                if (is_wp_error($publish_result)) {
                    cgt_log("AJAX: Failed to publish post {$post_id}: " . $publish_result->get_error_message(), 'ERROR');
                } else {
                    cgt_log("AJAX: Successfully published post {$post_id}");
                    
                    // Verify post status
                    $final_status = get_post_status($post_id);
                    cgt_log("AJAX: Final post status for {$post_id}: {$final_status}");
                }
                
                $success_message = "Legacy content translation and publishing completed successfully";
                
                $this->send_streaming_response(array(
                    'type' => 'complete',
                    'success' => true,
                    'message' => $success_message
                ));
                
                wp_send_json_success(array(
                    'message' => $success_message,
                    'post_id' => $post_id,
                    'post_status' => get_post_status($post_id),
                    'final_content_length' => strlen($translated_content)
                ));
            }
        }
    }

    public function handle_translate_acf() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        $result = $this->acf_translator->translate_acf_fields($post_id, $source_lang, $target_lang);
        if (is_wp_error($result)) {
            cgt_log("Translation Error (ACF): " . $result->get_error_message());
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public function handle_translate_excerpt() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        $translated_excerpt = $this->excerpt_translator->translate_excerpt($post_id, $source_lang, $target_lang);
        if (is_wp_error($translated_excerpt)) {
            cgt_log("Translation Error (Excerpt): " . $translated_excerpt->get_error_message());
            wp_send_json_error($translated_excerpt->get_error_message());
        }

        // Update the excerpt
        $update_result = $this->excerpt_translator->update_post_excerpt($post_id, $translated_excerpt);
        if (is_wp_error($update_result)) {
            cgt_log("Error updating excerpt: " . $update_result->get_error_message(), 'ERROR');
            wp_send_json_error($update_result->get_error_message());
        }

        wp_send_json_success($translated_excerpt);
    }

    public function handle_translate_url() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        $translated_url = $this->url_translator->translate_url($post_id, $source_lang, $target_lang);
        if (is_wp_error($translated_url)) {
            cgt_log("Translation Error (URL): " . $translated_url->get_error_message());
            wp_send_json_error($translated_url->get_error_message());
        }
        wp_send_json_success($translated_url);
    }

    public function handle_translate_yoast() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        $result = $this->yoast_translator->translate_yoast_fields($post_id, $source_lang, $target_lang);
        if (is_wp_error($result)) {
            cgt_log("Translation Error (Yoast): " . $result->get_error_message());
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public function handle_translate_title() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        // Translate title using specialized translator
        $translated_title = $this->title_translator->translate_title($post_id, $source_lang, $target_lang);
        
        if (is_wp_error($translated_title)) {
            cgt_log("Translation Error (Title): " . $translated_title->get_error_message(), 'ERROR');
            wp_send_json_error($translated_title->get_error_message());
        }

        // Update the post title
        $update_result = $this->title_translator->update_post_title($post_id, $translated_title);
        
        if (is_wp_error($update_result)) {
            cgt_log("Error updating title: " . $update_result->get_error_message(), 'ERROR');
            wp_send_json_error($update_result->get_error_message());
        }

        wp_send_json_success($translated_title);
    }

    /**
     * Handles updating of meta fields via AJAX.
     */
    public function handle_update_meta_fields() {
        // Verify nonce for security
        check_ajax_referer('cgt_translate_nonce', 'nonce');

        // Check user capabilities
        if (! current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $field   = isset($_POST['field']) ? sanitize_text_field($_POST['field']) : '';
        $value   = isset($_POST['value']) ? $_POST['value'] : ''; // Allow array for '_cgt_translations'

        // Validate required parameters
        if (! $post_id || ! $field) {
            wp_send_json_error('Missing required parameters.');
        }

        // Define allowed fields with their respective sanitization and validation callbacks
        $allowed_fields = array(
            '_cgt_translated_page'   => array(
                'sanitize_callback' => function ($val) {
                    return filter_var($val, FILTER_VALIDATE_BOOLEAN);
                },
                'validate_callback' => function ($val) {
                    return is_bool($val);
                },
            ),
            '_cgt_alternative_url'   => array(
                'sanitize_callback' => 'esc_url_raw',
                'validate_callback' => function ($val) {
                    return filter_var($val, FILTER_VALIDATE_URL) !== false;
                },
            ),
            '_cgt_current_language'  => array(
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => function ($val) {
                    return !empty($val);
                },
            ),
            '_cgt_original_post_id'  => array(
                'sanitize_callback' => 'absint',
                'validate_callback' => function ($val) {
                    return is_int($val) && $val > 0;
                },
            ),
            '_cgt_original_language' => array(
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => function ($val) {
                    return !empty($val);
                },
            ),
            '_cgt_target_language'   => array(
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => function ($val) {
                    return !empty($val);
                },
            ),
            '_cgt_translations'      => array(
                'sanitize_callback' => function ($val) {
                    if (is_array($val)) {
                        return array_map('absint', $val);
                    }
                    return array();
                },
                'validate_callback' => function ($val) {
                    if (! is_array($val)) {
                        return false;
                    }
                    foreach ($val as $id) {
                        if (! is_int($id) || $id <= 0) {
                            return false;
                        }
                    }
                    return true;
                },
            ),
        );

        // Check if the field is allowed
        if (! array_key_exists($field, $allowed_fields)) {
            wp_send_json_error('Invalid field.');
        }

        // Sanitize the value
        $sanitized_value = call_user_func($allowed_fields[$field]['sanitize_callback'], $value);

        // Validate the sanitized value
        if (! call_user_func($allowed_fields[$field]['validate_callback'], $sanitized_value)) {
            wp_send_json_error('Invalid value for the field.');
        }

        // Update the meta field
        update_post_meta($post_id, $field, $sanitized_value);

        wp_send_json_success('Meta field updated successfully.');
    }

    /**
     * Check parent page hierarchy and translation status (both WordPress parent-child and Custom Permalink hierarchy)
     */
    private function check_parent_page_hierarchy($post_id, $target_lang) {
        $post = get_post($post_id);
        if (!$post) {
            return array('has_parent' => false);
        }

        // Check both WordPress parent-child relationships and Custom Permalink hierarchy
        $wordpress_parents = $this->get_wordpress_parent_chain($post_id, $target_lang);
        $custom_permalink_parents = $this->get_custom_permalink_parent_chain($post_id, $target_lang);
        
        // Merge and deduplicate parent chains
        $all_parents = $this->merge_parent_chains($wordpress_parents, $custom_permalink_parents);
        
        if (empty($all_parents)) {
            return array('has_parent' => false);
        }
        
        $untranslated_parents = array_filter($all_parents, function($parent) {
            return !$parent['translated'];
        });
        
        // Get immediate parent info for backward compatibility
        $immediate_parent = end($all_parents);
        
        cgt_log("Parent hierarchy for post {$post_id}: found " . count($all_parents) . " parents, " . count($untranslated_parents) . " untranslated");
        cgt_log("WordPress parents: " . count($wordpress_parents));
        cgt_log("Custom permalink parents: " . count($custom_permalink_parents));
        
        // Debug log all found parents
        foreach ($all_parents as $parent) {
            cgt_log("Found parent: {$parent['title']} (ID: {$parent['id']}) from {$parent['source']}");
        }
        
        return array(
            'has_parent' => true,
            'parent_id' => $immediate_parent['id'],
            'parent_title' => $immediate_parent['title'],
            'parent_slug' => $immediate_parent['slug'],
            'parent_translated' => $immediate_parent['translated'],
            'parent_translated_id' => $immediate_parent['translated_id'],
            'parent_url' => $immediate_parent['url'],
            // New enhanced data for dependency handling
            'parent_chain' => $all_parents,
            'untranslated_parents' => $untranslated_parents,
            'needs_dependency_resolution' => count($untranslated_parents) > 1,
            'dependency_count' => count($untranslated_parents)
        );
    }

    /**
     * Get parent chain from Custom Permalink structure and URL hierarchy
     */
    private function get_custom_permalink_parent_chain($post_id, $target_lang) {
        $chain = array();
        
        // First check the custom permalink for this post
        $custom_permalink = $this->get_custom_permalink_for_post($post_id);
        
        if ($custom_permalink) {
            cgt_log("Checking Custom Permalink hierarchy for post {$post_id}: {$custom_permalink}");
            $chain = array_merge($chain, $this->analyze_url_hierarchy($custom_permalink, $target_lang, $post_id));
        }
        
        // Always check the actual WordPress URL for this post (this is crucial for Custom Permalinks)
        $post_url = get_permalink($post_id);
        if ($post_url) {
            $parsed_url = parse_url($post_url);
            $url_path = isset($parsed_url['path']) ? trim($parsed_url['path'], '/') : '';
            
            if ($url_path) {
                // Always analyze the actual URL path, regardless of custom permalink setting
                // This is important because custom permalinks show the real URL structure
                cgt_log("Checking actual URL hierarchy for post {$post_id}: {$url_path}");
                $url_chain = $this->analyze_url_hierarchy($url_path, $target_lang, $post_id);
                
                // Mark these as custom permalink source if they differ from WordPress structure
                foreach ($url_chain as &$url_parent) {
                    $url_parent['source'] = 'custom_permalink_url';
                }
                
                $chain = array_merge($chain, $url_chain);
            }
        }
        
        // Remove duplicates based on post ID
        $unique_chain = array();
        $seen_ids = array();
        
        foreach ($chain as $parent) {
            $parent_id = $parent['id'];
            
            if (!in_array($parent_id, $seen_ids)) {
                $unique_chain[] = $parent;
                $seen_ids[] = $parent_id;
            } else {
                // If we already have this parent, prioritize custom permalink sources
                foreach ($unique_chain as &$existing_parent) {
                    if ($existing_parent['id'] == $parent_id) {
                        // Prioritize custom permalink sources over wordpress_parent
                        if (($parent['source'] === 'custom_permalink_url' || $parent['source'] === 'url_hierarchy') 
                            && $existing_parent['source'] === 'wordpress_parent') {
                            
                            // Update with custom permalink information
                            $existing_parent['url_segment'] = $parent['url_segment'];
                            $existing_parent['custom_permalink'] = $parent['custom_permalink'];
                            $existing_parent['source'] = $parent['source'];
                            
                            cgt_log("Updated parent {$parent_id} to use custom permalink info: {$parent['url_segment']}");
                        }
                        break;
                    }
                }
            }
        }
        
        // Sort by depth (root first)
        usort($unique_chain, function($a, $b) {
            return ($b['depth'] ?? 0) - ($a['depth'] ?? 0);
        });
        
        return $unique_chain;
    }

    /**
     * Analyze URL hierarchy to find all possible parent pages
     */
    private function analyze_url_hierarchy($url_path, $target_lang, $current_post_id) {
        $chain = array();
        
        if (empty($url_path)) {
            return $chain;
        }
        
        $path_segments = explode('/', trim($url_path, '/'));
        
        // Check each level of the URL hierarchy
        for ($i = 0; $i < count($path_segments) - 1; $i++) {
            $partial_path = implode('/', array_slice($path_segments, 0, $i + 1));
            
            cgt_log("Checking URL hierarchy level {$i}: {$partial_path}");
            
            // Try multiple methods to find the page
            $page_id = $this->find_page_by_url_segment($partial_path, $path_segments, $i);
            
            if (!$page_id) {
                cgt_log("  ❌ No page found for URL segment: {$partial_path}");
                
                // Try alternative detection strategies for missing segments
                $page_id = $this->try_alternative_detection_strategies($partial_path, $path_segments, $i);
                
                if ($page_id) {
                    cgt_log("  ✅ Found page via alternative strategy: {$page_id}");
                }
            } else {
                cgt_log("  ✅ Found page: {$page_id}");
            }
            
            if ($page_id && $page_id != $current_post_id) {
                $page_post = get_post($page_id);
                if ($page_post && $page_post->post_status === 'publish') {
                    $translated_info = $this->get_translated_parent_info($page_id, $target_lang);
                    
                    $depth = count($path_segments) - $i - 1;
                    
                    // Get custom permalink or extract URL segment for display
                    $custom_permalink = $this->get_custom_permalink_for_post($page_id);
                    $display_url_segment = $this->extract_url_segment_from_permalink($page_id, $custom_permalink);
                    
                    $parent_info = array(
                        'id' => $page_id,
                        'title' => $page_post->post_title,
                        'slug' => $page_post->post_name,
                        'translated' => $translated_info['translated_id'] !== null,
                        'translated_id' => $translated_info['translated_id'],
                        'translated_slug' => $translated_info['translated_slug'],
                        'translated_url' => $translated_info['translated_url'],
                        'translated_custom_permalink' => $translated_info['custom_permalink'],
                        'depth' => $depth,
                        'url' => get_permalink($page_id),
                        'post_type' => $page_post->post_type,
                        'url_segment' => $display_url_segment,
                        'custom_permalink' => $custom_permalink,
                        'source' => 'url_hierarchy'
                    );
                    
                    $chain[] = $parent_info;
                    
                    $trans_slug_info = $translated_info['translated_slug'] ? " -> {$translated_info['translated_slug']}" : " (not translated)";
                    cgt_log("Found URL hierarchy parent: {$page_post->post_title} (ID: {$page_id}) at path: {$partial_path} (depth: {$depth}){$trans_slug_info}");
                }
            }
        }
        
        return $chain;
    }

    /**
     * Find page by URL segment using multiple strategies
     */
    private function find_page_by_url_segment($partial_path, $path_segments, $segment_index) {
        // Strategy 1: Check for exact custom permalink match
        $page_id = $this->find_page_by_custom_permalink($partial_path);
        if ($page_id) {
            cgt_log("Found page ID {$page_id} via custom permalink match for: {$partial_path}");
            return $page_id;
        }
        
        // Strategy 2: Check for URL rewrite rules or pretty permalinks first
        $page_id = $this->find_page_by_url_resolution($partial_path);
        if ($page_id) {
            cgt_log("Found page ID {$page_id} via URL resolution for: {$partial_path}");
            return $page_id;
        }
        
        // Strategy 3: Check for page with matching slug at the current segment
        $current_segment = $path_segments[$segment_index];
        $page_id = $this->find_page_by_slug($current_segment);
        if ($page_id) {
            cgt_log("Found page ID {$page_id} via slug match for segment: {$current_segment}");
            return $page_id;
        }
        
        // Strategy 4: Check for partial slug matches (handles compound slugs)
        $page_id = $this->find_page_by_partial_slug_match($partial_path);
        if ($page_id) {
            cgt_log("Found page ID {$page_id} via partial slug match for: {$partial_path}");
            return $page_id;
        }
        
        // Strategy 5: Check for hierarchical page structure
        if ($segment_index > 0) {
            // Try to find parent page first, then child
            $parent_path = implode('/', array_slice($path_segments, 0, $segment_index));
            $parent_id = $this->find_page_by_url_segment($parent_path, $path_segments, $segment_index - 1);
            
            if ($parent_id) {
                // Look for child page with matching slug under this parent
                $child_id = $this->find_child_page_by_slug($parent_id, $current_segment);
                if ($child_id) {
                    cgt_log("Found page ID {$child_id} via hierarchical match under parent {$parent_id} for segment: {$current_segment}");
                    return $child_id;
                }
            }
        }
        
        cgt_log("No page found for URL segment: {$partial_path}");
        return null;
    }

    /**
     * Find page by partial slug match (handles compound slugs like 'rockledge-fl')
     */
    private function find_page_by_partial_slug_match($partial_path) {
        global $wpdb;
        
        // Try to find pages where the slug contains parts of our path
        $path_segments = explode('/', trim($partial_path, '/'));
        $search_patterns = array();
        
        // Create search patterns
        $search_patterns[] = str_replace('/', '-', $partial_path); // areas-we-serve-rockledge-fl
        $search_patterns[] = str_replace('-', '%', $partial_path); // areas%we%serve%rockledge%fl
        
        foreach ($path_segments as $segment) {
            $search_patterns[] = $segment;
            $search_patterns[] = "%{$segment}%";
        }
        
        foreach ($search_patterns as $pattern) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} 
                 WHERE post_name LIKE %s 
                 AND post_type IN ('page', 'post') 
                 AND post_status = 'publish'
                 ORDER BY CHAR_LENGTH(post_name) ASC
                 LIMIT 1",
                $pattern
            ));
            
            if ($post_id) {
                return (int)$post_id;
            }
        }
        
        return null;
    }

    /**
     * Try alternative detection strategies for missing URL segments
     */
    private function try_alternative_detection_strategies($partial_path, $path_segments, $segment_index) {
        // Strategy 1: Look for pages that contain this path in their custom permalinks
        $page_id = $this->find_page_containing_url_path($partial_path);
        if ($page_id) {
            cgt_log("    Found page {$page_id} containing URL path: {$partial_path}");
            return $page_id;
        }
        
        // Strategy 2: Look for pages with compound slugs that match this pattern
        $compound_slug = str_replace('/', '-', $partial_path);
        $page_id = $this->find_page_by_slug($compound_slug);
        if ($page_id) {
            cgt_log("    Found page {$page_id} with compound slug: {$compound_slug}");
            return $page_id;
        }
        
        // Strategy 3: Search in page titles (sometimes pages have different slugs)
        $page_id = $this->find_page_by_title_pattern($partial_path);
        if ($page_id) {
            cgt_log("    Found page {$page_id} by title pattern for: {$partial_path}");
            return $page_id;
        }
        
        return null;
    }

    /**
     * Find pages that contain a URL path in their custom permalinks
     */
    private function find_page_containing_url_path($url_path) {
        global $wpdb;
        
        $meta_fields = array('_custom_permalink', 'custom_permalink');
        
        foreach ($meta_fields as $meta_field) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT pm.post_id FROM {$wpdb->postmeta} pm 
                 INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID 
                 WHERE pm.meta_key = %s 
                 AND pm.meta_value LIKE %s 
                 AND p.post_status = 'publish'
                 ORDER BY CHAR_LENGTH(pm.meta_value) ASC
                 LIMIT 1",
                $meta_field,
                '%' . $url_path . '%'
            ));
            
            if ($post_id) {
                return (int)$post_id;
            }
        }
        
        return null;
    }

    /**
     * Find page by title pattern (for cases where slug differs from URL)
     */
    private function find_page_by_title_pattern($url_path) {
        global $wpdb;
        
        // Convert URL path to potential title patterns
        $path_parts = explode('/', trim($url_path, '/'));
        $search_patterns = array();
        
        // Create search patterns from URL segments
        foreach ($path_parts as $part) {
            $title_pattern = ucwords(str_replace('-', ' ', $part));
            $search_patterns[] = $title_pattern;
            $search_patterns[] = '%' . $title_pattern . '%';
        }
        
        // Try patterns
        foreach ($search_patterns as $pattern) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} 
                 WHERE post_title LIKE %s 
                 AND post_type IN ('page', 'post') 
                 AND post_status = 'publish'
                 ORDER BY CHAR_LENGTH(post_title) ASC
                 LIMIT 1",
                $pattern
            ));
            
            if ($post_id) {
                return (int)$post_id;
            }
        }
        
        return null;
    }

    /**
     * Extract URL segment from permalink for display purposes
     */
    private function extract_url_segment_from_permalink($post_id, $custom_permalink = null) {
        // First try to get custom permalink
        if (!$custom_permalink) {
            $custom_permalink = $this->get_custom_permalink_for_post($post_id);
        }
        
        if ($custom_permalink) {
            // Use custom permalink as the URL segment
            return trim($custom_permalink, '/');
        }
        
        // Fallback: extract from the actual URL
        $post_url = get_permalink($post_id);
        if ($post_url) {
            $parsed_url = parse_url($post_url);
            $path = isset($parsed_url['path']) ? trim($parsed_url['path'], '/') : '';
            
            if ($path) {
                return $path;
            }
        }
        
        // Last fallback: use the post slug
        $post = get_post($post_id);
        return $post ? $post->post_name : '';
    }

    /**
     * Find page by slug
     */
    private function find_page_by_slug($slug) {
        global $wpdb;
        
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} 
             WHERE post_name = %s 
             AND post_type IN ('page', 'post') 
             AND post_status = 'publish'
             ORDER BY post_type = 'page' DESC
             LIMIT 1",
            $slug
        ));
        
        return $post_id ? (int)$post_id : null;
    }

    /**
     * Find child page by slug under a specific parent
     */
    private function find_child_page_by_slug($parent_id, $slug) {
        global $wpdb;
        
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} 
             WHERE post_name = %s 
             AND post_parent = %d 
             AND post_type IN ('page', 'post') 
             AND post_status = 'publish'
             ORDER BY post_type = 'page' DESC
             LIMIT 1",
            $slug,
            $parent_id
        ));
        
        return $post_id ? (int)$post_id : null;
    }

    /**
     * Find page by URL resolution using WordPress rewrite system
     */
    private function find_page_by_url_resolution($url_path) {
        // Use WordPress's URL resolution system
        $url = home_url('/' . $url_path . '/');
        $post_id = url_to_postid($url);
        
        if ($post_id > 0) {
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish') {
                return $post_id;
            }
        }
        
        return null;
    }
    
    /**
     * Get WordPress native parent-child relationships
     */
    private function get_wordpress_parent_chain($post_id, $target_lang) {
        $chain = array();
        $current_id = $post_id;
        $depth = 0;
        $max_depth = 10; // Prevent infinite loops
        
        while ($current_id && $depth < $max_depth) {
            $post = get_post($current_id);
            if (!$post || !$post->post_parent) {
                break;
            }
            
            $parent_id = $post->post_parent;
            $parent_post = get_post($parent_id);
            
            if (!$parent_post) {
                break;
            }
            
            $translated_info = $this->get_translated_parent_info($parent_id, $target_lang);
            
            // Get custom permalink or extract URL segment for display
            $custom_permalink = $this->get_custom_permalink_for_post($parent_id);
            $display_url_segment = $this->extract_url_segment_from_permalink($parent_id, $custom_permalink);
            
            $chain[] = array(
                'id' => $parent_id,
                'title' => $parent_post->post_title,
                'slug' => $parent_post->post_name,
                'translated' => $translated_info['translated_id'] !== null,
                'translated_id' => $translated_info['translated_id'],
                'translated_slug' => $translated_info['translated_slug'],
                'translated_url' => $translated_info['translated_url'],
                'translated_custom_permalink' => $translated_info['custom_permalink'],
                'depth' => $depth,
                'url' => get_permalink($parent_id),
                'post_type' => $parent_post->post_type,
                'source' => 'wordpress_parent',
                'custom_permalink' => $custom_permalink,
                'url_segment' => $display_url_segment
            );
            
            // Stop if we find a translated parent (dependency chain broken)
            if ($translated_info['translated_id'] !== null) {
                cgt_log("Found translated WordPress parent at depth {$depth}: {$parent_post->post_title} (ID: {$parent_id} -> {$translated_info['translated_id']})");
                break;
            }
            
            $current_id = $parent_id;
            $depth++;
        }
        
        // Return in root-first order
        return array_reverse($chain);
    }
    
    /**
     * Merge WordPress and Custom Permalink parent chains, removing duplicates
     */
    private function merge_parent_chains($wordpress_parents, $custom_permalink_parents) {
        $merged = array();
        $seen_ids = array();
        
        // Add WordPress parents first
        foreach ($wordpress_parents as $parent) {
            if (!in_array($parent['id'], $seen_ids)) {
                $merged[] = $parent;
                $seen_ids[] = $parent['id'];
            }
        }
        
        // Add Custom Permalink parents that weren't already found
        foreach ($custom_permalink_parents as $parent) {
            if (!in_array($parent['id'], $seen_ids)) {
                $merged[] = $parent;
                $seen_ids[] = $parent['id'];
            }
        }
        
        // Sort by depth (root-first)
        usort($merged, function($a, $b) {
            return $b['depth'] - $a['depth']; // Higher depth = closer to root
        });
        
        return $merged;
    }
    
    /**
     * Get custom permalink for a post
     */
    private function get_custom_permalink_for_post($post_id) {
        // Check different meta field names used by Custom Permalinks plugin
        $meta_fields = array('_custom_permalink', 'custom_permalink');
        
        foreach ($meta_fields as $field) {
            $custom_permalink = get_post_meta($post_id, $field, true);
            if (!empty($custom_permalink)) {
                return $custom_permalink;
            }
        }
        
        return false;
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
     * Get complete parent chain with translation status (legacy method for backward compatibility)
     */
    private function get_complete_parent_chain($post_id, $target_lang) {
        // This method now delegates to the new logic for backward compatibility
        $wordpress_parents = $this->get_wordpress_parent_chain($post_id, $target_lang);
        $custom_permalink_parents = $this->get_custom_permalink_parent_chain($post_id, $target_lang);
        return $this->merge_parent_chains($wordpress_parents, $custom_permalink_parents);
    }

    /**
     * Find translated version of parent page
     */
    private function find_translated_parent($parent_id, $target_lang) {
        $cache_key = "{$parent_id}_{$target_lang}";
        
        // FIRST: Check bulk operation cache to prevent duplicates during bulk translation
        if (isset(self::$bulk_parent_cache[$cache_key])) {
            $cached_id = self::$bulk_parent_cache[$cache_key];
            cgt_log("Found parent translation in bulk cache: {$parent_id} -> {$cached_id} ({$target_lang})");
            return $cached_id;
        }
        
        // Second: Check Polylang translations
        if (function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($parent_id);
            if (isset($translations[$target_lang])) {
                $translated_id = $translations[$target_lang];
                cgt_log("Found parent translation via Polylang: {$parent_id} -> {$translated_id}");
                
                // Cache the result for bulk operations
                self::$bulk_parent_cache[$cache_key] = $translated_id;
                return $translated_id;
            }
        }

        // Third: check meta fields for CGT translations
        $args = array(
            'post_type' => 'page',
            'meta_query' => array(
                array(
                    'key' => '_cgt_original_post_id',
                    'value' => $parent_id,
                    'compare' => '='
                ),
                array(
                    'key' => '_cgt_target_language',
                    'value' => $target_lang,
                    'compare' => '='
                )
            ),
            'posts_per_page' => 1
        );

        $translated_posts = get_posts($args);
        if (!empty($translated_posts)) {
            $translated_id = $translated_posts[0]->ID;
            cgt_log("Found parent translation via CGT meta: {$parent_id} -> {$translated_id}");
            
            // Cache the result for bulk operations
            self::$bulk_parent_cache[$cache_key] = $translated_id;
            return $translated_id;
        }

        // Third: check for existing pages by slug pattern to prevent duplicates
        // This is crucial to prevent creating "nuestros-abogados-3" when "nuestros-abogados" already exists
        $parent_post = get_post($parent_id);
        if (!$parent_post) {
            return null;
        }

        // Look for existing pages with the expected translated slug pattern
        $potential_slugs = array(
            $parent_post->post_name, // Original slug might already be in target language
            $parent_post->post_name . '-' . $target_lang, // Slug with language suffix
        );

        // If we have a title, also check for pages with similar titles
        if (!empty($parent_post->post_title)) {
            $sanitized_title = sanitize_title($parent_post->post_title);
            if ($sanitized_title !== $parent_post->post_name) {
                $potential_slugs[] = $sanitized_title;
            }
        }

        foreach ($potential_slugs as $slug) {
            $existing_page = get_page_by_path($slug, OBJECT, 'page');
            if ($existing_page) {
                // Verify this page is in the target language (if Polylang is available)
                if (function_exists('pll_get_post_language')) {
                    $page_language = pll_get_post_language($existing_page->ID);
                    if ($page_language === $target_lang) {
                        cgt_log("Found existing parent page by slug match: '{$slug}' (ID: {$existing_page->ID}) in language {$target_lang}");
                        
                        // Create the translation relationship to prevent future duplicates
                        $this->link_existing_translation($parent_id, $existing_page->ID, $target_lang);
                        
                        // Cache the result for bulk operations
                        self::$bulk_parent_cache[$cache_key] = $existing_page->ID;
                        return $existing_page->ID;
                    }
                } else {
                    // If no Polylang, just check if the page exists and appears to be a suitable parent
                    // Additional check: ensure the page hierarchy makes sense
                    cgt_log("Found potential parent page by slug match: '{$slug}' (ID: {$existing_page->ID}) - no language verification available");
                    
                    // Cache the result for bulk operations
                    self::$bulk_parent_cache[$cache_key] = $existing_page->ID;
                    return $existing_page->ID;
                }
            }
        }

        cgt_log("No translated parent found for ID: {$parent_id}, target language: {$target_lang}");
        return null;
    }

    /**
     * Link existing page as translation to prevent future duplicates
     */
    private function link_existing_translation($original_id, $translated_id, $target_lang) {
        cgt_log("Linking existing translation relationship: {$original_id} -> {$translated_id} ({$target_lang})");
        
        // Set meta fields on the translated page
        update_post_meta($translated_id, '_cgt_original_post_id', $original_id);
        update_post_meta($translated_id, '_cgt_target_language', $target_lang);
        update_post_meta($translated_id, '_cgt_translated_page', true);
        
        // Set meta fields on the original page
        $existing_translations = get_post_meta($original_id, '_cgt_translations', true);
        if (!is_array($existing_translations)) {
            $existing_translations = array();
        }
        
        if (!in_array($translated_id, $existing_translations)) {
            $existing_translations[] = $translated_id;
            update_post_meta($original_id, '_cgt_translations', $existing_translations);
        }
        
        // If Polylang is available, also set up the translation relationship there
        if (function_exists('pll_save_post_translations')) {
            $original_lang = function_exists('pll_get_post_language') ? pll_get_post_language($original_id) : 'en';
            
            $translations = array(
                $original_lang => $original_id,
                $target_lang => $translated_id
            );
            
            // Get existing translations and merge
            if (function_exists('pll_get_post_translations')) {
                $existing_pll_translations = pll_get_post_translations($original_id);
                if (is_array($existing_pll_translations)) {
                    $translations = array_merge($existing_pll_translations, $translations);
                }
            }
            
            pll_save_post_translations($translations);
            cgt_log("Updated Polylang translation relationships");
        }
    }

    /**
     * Find alternative parent page by searching for existing pages with similar characteristics
     * This helps prevent duplicate parent page creation
     */
    private function find_alternative_parent($original_parent_id, $target_lang) {
        if (!$original_parent_id) {
            return null;
        }
        
        $cache_key = "{$original_parent_id}_{$target_lang}";
        
        // Check bulk operation cache first
        if (isset(self::$bulk_parent_cache[$cache_key])) {
            $cached_id = self::$bulk_parent_cache[$cache_key];
            cgt_log("Found alternative parent in bulk cache: {$original_parent_id} -> {$cached_id} ({$target_lang})");
            return $cached_id;
        }

        $original_parent = get_post($original_parent_id);
        if (!$original_parent) {
            return null;
        }

        cgt_log("Searching for alternative parent for '{$original_parent->post_title}' (ID: {$original_parent_id}) in language: {$target_lang}");

        // Method 1: Look for pages with the same or similar title in the target language
        $title_variations = array(
            $original_parent->post_title, // Exact title match
            sanitize_title($original_parent->post_title), // Slug-ified title
        );

        foreach ($title_variations as $title_variation) {
            if (empty($title_variation)) continue;

            $args = array(
                'post_type' => 'page',
                'post_status' => 'publish',
                'posts_per_page' => 5,
                'title' => $title_variation, // Search by exact title
            );

            $potential_parents = get_posts($args);
            
            foreach ($potential_parents as $potential_parent) {
                // If Polylang is available, check the language
                if (function_exists('pll_get_post_language')) {
                    $page_language = pll_get_post_language($potential_parent->ID);
                    if ($page_language === $target_lang) {
                        cgt_log("Found alternative parent by title match: '{$potential_parent->post_title}' (ID: {$potential_parent->ID})");
                        // Cache the result for bulk operations
                        self::$bulk_parent_cache[$cache_key] = $potential_parent->ID;
                        return $potential_parent->ID;
                    }
                } else {
                    // Without Polylang, check if this seems like a reasonable alternative
                    cgt_log("Found potential alternative parent by title: '{$potential_parent->post_title}' (ID: {$potential_parent->ID}) - no language verification");
                    // Cache the result for bulk operations
                    self::$bulk_parent_cache[$cache_key] = $potential_parent->ID;
                    return $potential_parent->ID;
                }
            }
        }

        // Method 2: Look for pages with similar slugs in the target language
        $slug_variations = array(
            $original_parent->post_name,
            $original_parent->post_name . '-' . $target_lang,
            sanitize_title($original_parent->post_title),
        );

        foreach ($slug_variations as $slug) {
            if (empty($slug)) continue;
            
            $existing_page = get_page_by_path($slug, OBJECT, 'page');
            if ($existing_page && $existing_page->ID !== $original_parent_id) {
                // If Polylang is available, verify language
                if (function_exists('pll_get_post_language')) {
                    $page_language = pll_get_post_language($existing_page->ID);
                    if ($page_language === $target_lang) {
                        cgt_log("Found alternative parent by slug match: '{$slug}' (ID: {$existing_page->ID}) in language {$target_lang}");
                        // Cache the result for bulk operations
                        self::$bulk_parent_cache[$cache_key] = $existing_page->ID;
                        return $existing_page->ID;
                    }
                } else {
                    cgt_log("Found alternative parent by slug match: '{$slug}' (ID: {$existing_page->ID}) - no language verification");
                    // Cache the result for bulk operations
                    self::$bulk_parent_cache[$cache_key] = $existing_page->ID;
                    return $existing_page->ID;
                }
            }
        }

        cgt_log("No alternative parent found for original parent ID: {$original_parent_id} in language: {$target_lang}");
        return null;
    }

    /**
     * Clear bulk parent cache (call at start of bulk operations)
     */
    public static function clear_bulk_parent_cache() {
        self::$bulk_parent_cache = array();
        cgt_log("Cleared bulk parent cache for new bulk translation operation");
    }

    /**
     * Manually register a parent translation in the cache
     * This is useful when creating new parent pages during bulk operations
     */
    public static function register_bulk_parent_translation($original_parent_id, $translated_parent_id, $target_lang) {
        $cache_key = "{$original_parent_id}_{$target_lang}";
        self::$bulk_parent_cache[$cache_key] = $translated_parent_id;
        cgt_log("Registered parent translation in bulk cache: {$original_parent_id} -> {$translated_parent_id} ({$target_lang})");
    }

    /**
     * Get current bulk parent cache status (for debugging)
     */
    public static function get_bulk_parent_cache_status() {
        return array(
            'cache_size' => count(self::$bulk_parent_cache),
            'cache_entries' => self::$bulk_parent_cache
        );
    }

    /**
     * Get full translated parent information including URL details
     */
    private function get_translated_parent_info($parent_id, $target_lang) {
        $translated_id = $this->find_translated_parent($parent_id, $target_lang);
        
        if (!$translated_id) {
            return array(
                'translated_id' => null,
                'translated_slug' => null,
                'translated_url' => null,
                'custom_permalink' => null
            );
        }
        
        $translated_post = get_post($translated_id);
        $translated_url = get_permalink($translated_id);
        $translated_custom_permalink = $this->get_custom_permalink_for_post($translated_id);
        
        return array(
            'translated_id' => $translated_id,
            'translated_slug' => $translated_post ? $translated_post->post_name : null,
            'translated_url' => $translated_url,
            'custom_permalink' => $translated_custom_permalink
        );
    }

    /**
     * Handle parent page validation check
     */
    public function handle_check_parent_page() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        $hierarchy_info = $this->check_parent_page_hierarchy($post_id, $target_lang);
        wp_send_json_success($hierarchy_info);
    }

    /**
     * Handle batch parent page hierarchy check for better performance
     */
    public function handle_check_parent_hierarchies_batch() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', $_POST['post_ids']) : array();
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (empty($post_ids) || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        cgt_log("Batch parent hierarchy check for " . count($post_ids) . " posts, target language: {$target_lang}");

        $results = array();
        $all_untranslated_parents = array();
        $dependency_graph = array();

        foreach ($post_ids as $post_id) {
            $hierarchy_info = $this->check_parent_page_hierarchy($post_id, $target_lang);
            $results[$post_id] = $hierarchy_info;

            // Collect all parents (translated and untranslated) for better analysis
            if ($hierarchy_info['has_parent'] && !empty($hierarchy_info['parent_chain'])) {
                cgt_log("Post {$post_id} has " . count($hierarchy_info['parent_chain']) . " parents in chain");
                
                // Log all parents found
                foreach ($hierarchy_info['parent_chain'] as $parent) {
                    $status = $parent['translated'] ? 'TRANSLATED' : 'NOT TRANSLATED';
                    cgt_log("  - {$parent['title']} (ID: {$parent['id']}, depth: {$parent['depth']}) [{$status}] from {$parent['source']}");
                }
                
                // Only collect untranslated parents for dependency resolution
                if (!empty($hierarchy_info['untranslated_parents'])) {
                    foreach ($hierarchy_info['untranslated_parents'] as $parent) {
                        $parent_id = $parent['id'];
                        
                        // Add to dependency graph if not already present
                        if (!isset($dependency_graph[$parent_id])) {
                            $dependency_graph[$parent_id] = $parent;
                            $dependency_graph[$parent_id]['children'] = array();
                            $dependency_graph[$parent_id]['required_for'] = array();
                        }
                        
                        // Mark this parent as required for the child page
                        $dependency_graph[$parent_id]['required_for'][] = $post_id;
                        
                        if (!in_array($parent, $all_untranslated_parents, true)) {
                            $all_untranslated_parents[] = $parent;
                            cgt_log("Added untranslated parent to dependency list: {$parent['title']} (ID: {$parent_id})");
                        }
                    }
                }
            }
        }

        // Resolve dependency order using topological sort
        $ordered_parents = $this->resolve_parent_dependency_order($all_untranslated_parents);

        cgt_log("Dependency resolution completed. Found " . count($ordered_parents) . " parents that need translation");

        wp_send_json_success(array(
            'individual_results' => $results,
            'has_untranslated_parents' => !empty($all_untranslated_parents),
            'untranslated_parents' => $all_untranslated_parents,
            'dependency_graph' => $dependency_graph,
            'ordered_parents' => $ordered_parents,
            'total_dependencies' => count($ordered_parents)
        ));
    }

    /**
     * Resolve parent dependency order using topological sorting
     */
    private function resolve_parent_dependency_order($untranslated_parents) {
        if (empty($untranslated_parents)) {
            return array();
        }

        // Create dependency map by depth (root-first)
        $depth_groups = array();
        foreach ($untranslated_parents as $parent) {
            $depth = $parent['depth'];
            if (!isset($depth_groups[$depth])) {
                $depth_groups[$depth] = array();
            }
            $depth_groups[$depth][] = $parent;
        }

        // Sort by depth (roots first) and return flattened array
        ksort($depth_groups);
        $ordered = array();
        
        foreach ($depth_groups as $depth => $parents) {
            cgt_log("Depth {$depth}: " . count($parents) . " parents");
            foreach ($parents as $parent) {
                $ordered[] = $parent;
                cgt_log("  - {$parent['title']} (ID: {$parent['id']})");
            }
        }

        return $ordered;
    }

    /**
     * Handle Custom Permalinks plugin integration when copying posts
     */
    private function handle_custom_permalink_copy($original_post_id, $new_post_id, $target_lang) {
        // Check if Custom Permalinks plugin is active
        if (!$this->is_custom_permalinks_active()) {
            cgt_log("Custom Permalinks plugin not active, skipping custom permalink handling");
            return;
        }

        // Get the original custom permalink
        $original_custom_permalink = get_post_meta($original_post_id, 'custom_permalink', true);
        
        if (empty($original_custom_permalink)) {
            cgt_log("No custom permalink found for original post {$original_post_id}");
            return;
        }

        cgt_log("Found custom permalink for original post {$original_post_id}: {$original_custom_permalink}");

        // Create a base custom permalink for the new post 
        // Set it to the original one initially - URL translation will handle the proper translation
        // Don't add language suffix here as it will be translated by the URL translator
        update_post_meta($new_post_id, 'custom_permalink', $original_custom_permalink);
        
        // Also copy the language meta if it exists
        $original_permalink_lang = get_post_meta($original_post_id, 'custom_permalink_language', true);
        if (!empty($original_permalink_lang)) {
            update_post_meta($new_post_id, 'custom_permalink_language', $target_lang);
        }

        cgt_log("Initialized custom permalink for new post {$new_post_id}, will be translated during URL translation step");
    }

    /**
     * Check if Custom Permalinks plugin is active
     */
    private function is_custom_permalinks_active() {
        return (
            function_exists('custom_permalink_meta_box') ||
            class_exists('Custom_Permalinks') ||
            class_exists('Custom_Permalinks_Main') ||
            is_plugin_active('custom-permalinks/custom-permalinks.php')
        );
    }

    /**
     * Copy and translate taxonomies (categories, tags, etc.) for translated posts
     */
    private function copy_and_translate_taxonomies($original_post_id, $new_post_id, $target_lang, $post_type) {
        cgt_log("Starting taxonomy copying and translation for post {$new_post_id}");
        
        $taxonomies = get_object_taxonomies($post_type);
        
        // Exclude Polylang's special taxonomies that shouldn't be translated
        $polylang_taxonomies = array(
            'language',           // Polylang language taxonomy
            'post_translations',  // Polylang translation relationships
            'term_language',      // Polylang term language
            'term_translations'   // Polylang term translations
        );
        
        foreach ($taxonomies as $taxonomy) {
            // Skip Polylang special taxonomies
            if (in_array($taxonomy, $polylang_taxonomies)) {
                cgt_log("Skipping Polylang taxonomy '{$taxonomy}' - should not be translated");
                continue;
            }
            
            $original_terms = wp_get_post_terms($original_post_id, $taxonomy);
            
            if (is_wp_error($original_terms) || empty($original_terms)) {
                continue;
            }

            $translated_term_ids = array();
            
            foreach ($original_terms as $original_term) {
                // Check if this term already has a translation
                $translated_term = $this->find_or_create_translated_term($original_term, $taxonomy, $target_lang);
                
                if ($translated_term && !is_wp_error($translated_term)) {
                    $translated_term_ids[] = $translated_term->term_id;
                    cgt_log("Using translated term '{$translated_term->name}' for taxonomy '{$taxonomy}'");
                }
            }
            
            // Assign translated terms to the new post
            if (!empty($translated_term_ids)) {
                wp_set_post_terms($new_post_id, $translated_term_ids, $taxonomy);
                cgt_log("Assigned " . count($translated_term_ids) . " translated terms for taxonomy '{$taxonomy}'");
            }
        }
    }

    /**
     * Find existing translated term or create a new one
     */
    private function find_or_create_translated_term($original_term, $taxonomy, $target_lang) {
        // First check if Polylang has a translation for this term
        if (function_exists('pll_get_term_translations')) {
            $translations = pll_get_term_translations($original_term->term_id);
            if (isset($translations[$target_lang])) {
                $translated_term_id = $translations[$target_lang];
                return get_term($translated_term_id, $taxonomy);
            }
        }

        // Check if we already created a translation using our meta system
        $existing_translation = $this->find_translated_term_by_meta($original_term->term_id, $taxonomy, $target_lang);
        if ($existing_translation) {
            return $existing_translation;
        }

        // No translation found, create a new one
        return $this->create_translated_term($original_term, $taxonomy, $target_lang);
    }

    /**
     * Find existing term by translated name to avoid duplicates
     */
    private function find_existing_term_by_name($term_name, $taxonomy, $target_lang) {
        // First try to find by exact name match
        $existing_term = get_term_by('name', $term_name, $taxonomy);
        if ($existing_term && !is_wp_error($existing_term)) {
            // Check if this term is already associated with the target language
            if (function_exists('pll_get_term_language')) {
                $term_language = pll_get_term_language($existing_term->term_id);
                if ($term_language === $target_lang) {
                    return $existing_term;
                }
            } else {
                // If no Polylang, check our meta system
                $term_language = get_term_meta($existing_term->term_id, '_cgt_target_language', true);
                if ($term_language === $target_lang || empty($term_language)) {
                    return $existing_term;
                }
            }
        }
        
        // Also check for terms with similar slugs to catch variations
        $potential_slug = sanitize_title($term_name);
        $terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => '_cgt_target_language',
                    'value' => $target_lang,
                    'compare' => '='
                ),
                array(
                    'key' => '_cgt_target_language',
                    'compare' => 'NOT EXISTS'
                )
            )
        ));
        
        if (!is_wp_error($terms) && !empty($terms)) {
            foreach ($terms as $term) {
                // Check for exact name match (case insensitive)
                if (strtolower($term->name) === strtolower($term_name)) {
                    return $term;
                }
                
                // Check for slug match
                if ($term->slug === $potential_slug || $term->slug === $potential_slug . '-' . $target_lang) {
                    return $term;
                }
            }
        }
        
        return null;
    }

    /**
     * Find translated term using meta field system
     */
    private function find_translated_term_by_meta($original_term_id, $taxonomy, $target_lang) {
        global $wpdb;
        
        $query = $wpdb->prepare("
            SELECT t.term_id, t.name, t.slug, tt.taxonomy 
            FROM {$wpdb->terms} t
            INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
            INNER JOIN {$wpdb->termmeta} tm ON t.term_id = tm.term_id
            WHERE tt.taxonomy = %s 
            AND tm.meta_key = '_cgt_original_term_id' 
            AND tm.meta_value = %d
            AND EXISTS (
                SELECT 1 FROM {$wpdb->termmeta} tm2 
                WHERE tm2.term_id = t.term_id 
                AND tm2.meta_key = '_cgt_target_language' 
                AND tm2.meta_value = %s
            )
        ", $taxonomy, $original_term_id, $target_lang);
        
        $result = $wpdb->get_row($query);
        
        if ($result) {
            return get_term($result->term_id, $taxonomy);
        }
        
        return null;
    }

    /**
     * Create a new translated term
     */
    private function create_translated_term($original_term, $taxonomy, $target_lang) {
        // Translate the term name
        $translated_name = $this->translate_term_name($original_term->name, $target_lang);
        if (is_wp_error($translated_name)) {
            cgt_log("Failed to translate term name '{$original_term->name}': " . $translated_name->get_error_message(), 'ERROR');
            return $original_term; // Fallback to original term
        }

        // Check if a term with this translated name already exists
        $existing_term = $this->find_existing_term_by_name($translated_name, $taxonomy, $target_lang);
        if ($existing_term) {
            cgt_log("Found existing term with name '{$translated_name}' (ID: {$existing_term->term_id}), reusing instead of creating duplicate");
            
            // Update meta fields to track the translation relationship if not already set
            $original_term_id_meta = get_term_meta($existing_term->term_id, '_cgt_original_term_id', true);
            if (!$original_term_id_meta) {
                update_term_meta($existing_term->term_id, '_cgt_original_term_id', $original_term->term_id);
                update_term_meta($existing_term->term_id, '_cgt_target_language', $target_lang);
                update_term_meta($existing_term->term_id, '_cgt_translated_term', true);
                
                // Set up Polylang relationship if available
                if (function_exists('pll_set_term_language')) {
                    pll_set_term_language($existing_term->term_id, $target_lang);
                    
                    if (function_exists('pll_save_term_translations')) {
                        $original_lang = function_exists('pll_get_term_language') ? pll_get_term_language($original_term->term_id) : 'en';
                        $translations = array(
                            $original_lang => $original_term->term_id,
                            $target_lang => $existing_term->term_id
                        );
                        pll_save_term_translations($translations);
                    }
                }
            }
            
            return $existing_term;
        }

        // Create translated slug
        $translated_slug = sanitize_title($translated_name) . '-' . $target_lang;
        
        // Handle parent terms for hierarchical taxonomies
        $parent_id = 0;
        if ($original_term->parent && $original_term->parent > 0) {
            $parent_term = get_term($original_term->parent, $taxonomy);
            if ($parent_term && !is_wp_error($parent_term)) {
                $translated_parent = $this->find_or_create_translated_term($parent_term, $taxonomy, $target_lang);
                if ($translated_parent && !is_wp_error($translated_parent)) {
                    $parent_id = $translated_parent->term_id;
                }
            }
        }

        // Create the new term
        $new_term = wp_insert_term($translated_name, $taxonomy, array(
            'slug' => $translated_slug,
            'description' => $original_term->description,
            'parent' => $parent_id
        ));

        if (is_wp_error($new_term)) {
            cgt_log("Failed to create translated term: " . $new_term->get_error_message(), 'ERROR');
            return $original_term; // Fallback to original term
        }

        $new_term_id = $new_term['term_id'];
        
        // Set meta fields to track the translation relationship
        update_term_meta($new_term_id, '_cgt_original_term_id', $original_term->term_id);
        update_term_meta($new_term_id, '_cgt_target_language', $target_lang);
        update_term_meta($new_term_id, '_cgt_translated_term', true);
        
        // Copy term meta if exists
        $this->copy_term_meta($original_term->term_id, $new_term_id);

        // Set up Polylang relationship if available
        if (function_exists('pll_set_term_language')) {
            pll_set_term_language($new_term_id, $target_lang);
            
            // Create translation relationship
            if (function_exists('pll_save_term_translations')) {
                $original_lang = function_exists('pll_get_term_language') ? pll_get_term_language($original_term->term_id) : 'en';
                $translations = array(
                    $original_lang => $original_term->term_id,
                    $target_lang => $new_term_id
                );
                pll_save_term_translations($translations);
            }
        }

        cgt_log("Created translated term '{$translated_name}' (ID: {$new_term_id}) for original term '{$original_term->name}' (ID: {$original_term->term_id})");
        
        return get_term($new_term_id, $taxonomy);
    }

    /**
     * Translate term name using AI
     */
    private function translate_term_name($term_name, $target_lang) {
        // Simple translation for common terms - expand this list as needed
        $common_translations = array(
            'es' => array(
                'Uncategorized' => 'Sin categoría',
                'General' => 'General',
                'News' => 'Noticias',
                'Blog' => 'Blog',
                'Services' => 'Servicios',
                'About' => 'Acerca de',
                'Contact' => 'Contacto',
                'Home' => 'Inicio'
            )
        );

        if (isset($common_translations[$target_lang][$term_name])) {
            return $common_translations[$target_lang][$term_name];
        }

        // Use AI translation for other terms
        $translate_instance = CGT_Translate::get_instance();
        $prompt = "Translate the following category/term name from English to {$target_lang}. 
        
        Keep it concise and appropriate for a website category. 
        Provide only the translated term without explanations.
        
        Term to translate: {$term_name}";

        $api_instance = CGT_API::get_instance();
        $result = $api_instance->translate_content($prompt);
        
        if (is_wp_error($result)) {
            return $result;
        }

        return trim($result);
    }

    /**
     * Copy term meta from original to translated term
     */
    private function copy_term_meta($original_term_id, $new_term_id) {
        $meta_fields = get_term_meta($original_term_id);
        
        foreach ($meta_fields as $meta_key => $meta_values) {
            // Skip internal meta fields
            if (strpos($meta_key, '_cgt_') === 0 || strpos($meta_key, '_pll_') === 0) {
                continue;
            }
            
            foreach ($meta_values as $meta_value) {
                update_term_meta($new_term_id, $meta_key, maybe_unserialize($meta_value));
            }
        }
    }

    public function handle_create_post_copy() {
        cgt_log("=== STARTING POST COPY CREATION ===");
        
        // Verify nonce for security (accept both bulk and individual translate nonces)
        $nonce_valid = false;
        if (isset($_POST['nonce'])) {
            $nonce_valid = wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce') || 
                          wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce');
        }
        
        if (!$nonce_valid) {
            cgt_log("Invalid nonce provided", 'ERROR');
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            cgt_log("User lacks edit_posts capability", 'ERROR');
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $original_post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';
        $in_place = isset($_POST['inPlace']) && $_POST['inPlace'] === 'true';

        cgt_log("Original Post ID: {$original_post_id}, Target Language: {$target_lang}, In Place: " . ($in_place ? 'Yes' : 'No'));

        if (!$original_post_id || !$target_lang) {
            cgt_log("Missing required parameters", 'ERROR');
            wp_send_json_error('Missing required parameters.');
        }

        // If in-place translation is requested, skip duplication and return the original post ID
        if ($in_place) {
            cgt_log("In-place translation requested - skipping duplication");
            wp_send_json_success(array(
                'new_post_id' => $original_post_id,
                'original_post_id' => $original_post_id,
                'message' => 'In-place translation - using original post'
            ));
            return;
        }

        // Get the original post
        $original_post = get_post($original_post_id);
        if (!$original_post) {
            cgt_log("Original post {$original_post_id} not found", 'ERROR');
            wp_send_json_error('Original post not found.');
        }

        cgt_log("Original post found: '{$original_post->post_title}' (Type: {$original_post->post_type})");
        cgt_log_polylang_info($original_post_id, "BEFORE COPY");

        // Check for parent page hierarchy and handle translated parent
        $parent_id = 0;
        $parent_url_verified = false;
        if ($original_post->post_parent) {
            $parent_hierarchy = $this->check_parent_page_hierarchy($original_post_id, $target_lang);
            if ($parent_hierarchy['has_parent'] && $parent_hierarchy['parent_translated']) {
                // Use translated parent
                $parent_id = $parent_hierarchy['parent_translated_id'];
                cgt_log("Using translated parent page {$parent_id} for new post");
                
                // Verify translated parent URL is accessible
                $translator = CGT_Translate::get_instance();
                $parent_url = $this->url_translator->resolve_translated_parent_url($original_post_id, $target_lang);
                if ($parent_url) {
                    $parent_url_verified = true;
                    cgt_log("Verified translated parent URL: {$parent_url}");
                } else {
                    cgt_log("Warning: Could not verify translated parent URL");
                }
            } else {
                // IMPROVED LOGIC: Try harder to find existing parent or prevent duplicates
                cgt_log("Parent page not found as translated, attempting additional search methods");
                
                // Try direct search for existing parent page in target language
                $alternative_parent = $this->find_alternative_parent($original_post->post_parent, $target_lang);
                
                if ($alternative_parent) {
                    $parent_id = $alternative_parent;
                    cgt_log("Found alternative parent page {$parent_id} for target language {$target_lang}");
                } else {
                    // CRITICAL: Do NOT use original parent ID to prevent hierarchy conflicts
                    // Instead, create as top-level page to avoid duplicate parent creation
                    $parent_id = 0;
                    cgt_log("WARNING: No suitable parent found in target language {$target_lang}. Creating as top-level page to prevent duplicates. Original parent: {$original_post->post_parent}");
                }
            }
        }

        // Create a copy of the post
        $new_post_data = array(
            'post_title' => $original_post->post_title,
            'post_content' => $original_post->post_content,
            'post_excerpt' => $original_post->post_excerpt,
            'post_status' => 'draft', // Start as draft
            'post_type' => $original_post->post_type,
            'post_author' => $original_post->post_author,
            'post_parent' => $parent_id,
            'menu_order' => $original_post->menu_order,
            'comment_status' => $original_post->comment_status,
            'ping_status' => $original_post->ping_status,
        );

        // Create the new post
        $new_post_id = wp_insert_post($new_post_data);

        if (is_wp_error($new_post_id)) {
            cgt_log("Failed to create post copy: " . $new_post_id->get_error_message(), 'ERROR');
            wp_send_json_error('Failed to create post copy: ' . $new_post_id->get_error_message());
        }

        cgt_log("New post created successfully with ID: {$new_post_id}");

        // Apply selected page template if configured
        $default_template = get_option('cgt_default_page_template', '');
        if (!empty($default_template) && $original_post->post_type === 'page') {
            // Validate that the template file exists in the current theme
            $available_templates = wp_get_theme()->get_page_templates();
            $template_exists = ($default_template === 'default' || $default_template === 'page.php' || array_key_exists($default_template, $available_templates));
            
            if ($template_exists) {
                update_post_meta($new_post_id, '_wp_page_template', $default_template);
                cgt_log("Applied page template '{$default_template}' to duplicated page {$new_post_id}");
            } else {
                cgt_log("WARNING: Invalid page template '{$default_template}' - template file not found in theme. Using original template instead.", 'ERROR');
                // Copy the original page's template instead
                $original_template = get_post_meta($original_post_id, '_wp_page_template', true);
                if (!empty($original_template) && $original_template !== 'default') {
                    update_post_meta($new_post_id, '_wp_page_template', $original_template);
                    cgt_log("Applied original page template '{$original_template}' to duplicated page {$new_post_id}");
                }
            }
        } else {
            // Copy the original page's template
            if ($original_post->post_type === 'page') {
                $original_template = get_post_meta($original_post_id, '_wp_page_template', true);
                if (!empty($original_template) && $original_template !== 'default') {
                    update_post_meta($new_post_id, '_wp_page_template', $original_template);
                    cgt_log("Applied original page template '{$original_template}' to duplicated page {$new_post_id}");
                } else {
                    cgt_log("Using default page template for duplicated page {$new_post_id}");
                }
            }
        }

        // Copy all meta fields from original post
        $meta_fields = get_post_meta($original_post_id);
        foreach ($meta_fields as $meta_key => $meta_values) {
            // Skip certain meta fields that shouldn't be copied
            if (in_array($meta_key, array('_edit_lock', '_edit_last'))) {
                continue;
            }
            
            foreach ($meta_values as $meta_value) {
                add_post_meta($new_post_id, $meta_key, maybe_unserialize($meta_value));
            }
        }

        // Copy ACF fields if ACF is active - enhanced for proper field copying
        if (function_exists('get_field_objects')) {
            $acf_field_objects = get_field_objects($original_post_id);
            if ($acf_field_objects) {
                foreach ($acf_field_objects as $field_name => $field_object) {
                    if ($field_object && isset($field_object['value'])) {
                        $field_value = $field_object['value'];
                        $field_type = isset($field_object['type']) ? $field_object['type'] : '';
                        
                        // Handle different ACF field types
                        switch ($field_type) {
                            case 'image':
                                // For image fields, copy the attachment ID
                                if (is_array($field_value) && isset($field_value['ID'])) {
                                    // Field returns array with image data
                                    update_field($field_name, $field_value['ID'], $new_post_id);
                                } elseif (is_numeric($field_value)) {
                                    // Field returns just the attachment ID
                                    update_field($field_name, $field_value, $new_post_id);
                                }
                                break;
                                
                            case 'gallery':
                                // For gallery fields, copy all attachment IDs
                                if (is_array($field_value)) {
                                    $gallery_ids = array();
                                    foreach ($field_value as $image) {
                                        if (is_array($image) && isset($image['ID'])) {
                                            $gallery_ids[] = $image['ID'];
                                        } elseif (is_numeric($image)) {
                                            $gallery_ids[] = $image;
                                        }
                                    }
                                    update_field($field_name, $gallery_ids, $new_post_id);
                                }
                                break;
                                
                            case 'file':
                                // For file fields, copy the attachment ID
                                if (is_array($field_value) && isset($field_value['ID'])) {
                                    update_field($field_name, $field_value['ID'], $new_post_id);
                                } elseif (is_numeric($field_value)) {
                                    update_field($field_name, $field_value, $new_post_id);
                                }
                                break;
                                
                            case 'repeater':
                                // For repeater fields, recursively copy subfields
                                if (is_array($field_value)) {
                                    update_field($field_name, $field_value, $new_post_id);
                                }
                                break;
                                
                            case 'flexible_content':
                                // For flexible content fields, copy layout and content
                                if (is_array($field_value)) {
                                    update_field($field_name, $field_value, $new_post_id);
                                }
                                break;
                                
                            case 'post_object':
                            case 'relationship':
                                // For post object/relationship fields, copy post IDs
                                if (is_array($field_value)) {
                                    $post_ids = array();
                                    foreach ($field_value as $post_obj) {
                                        if (is_object($post_obj) && isset($post_obj->ID)) {
                                            $post_ids[] = $post_obj->ID;
                                        } elseif (is_numeric($post_obj)) {
                                            $post_ids[] = $post_obj;
                                        }
                                    }
                                    update_field($field_name, $post_ids, $new_post_id);
                                } elseif (is_object($field_value) && isset($field_value->ID)) {
                                    update_field($field_name, $field_value->ID, $new_post_id);
                                } elseif (is_numeric($field_value)) {
                                    update_field($field_name, $field_value, $new_post_id);
                                }
                                break;
                                
                            default:
                                // For all other field types (text, textarea, number, etc.)
                                update_field($field_name, $field_value, $new_post_id);
                                break;
                        }
                        
                        cgt_log("CGT: Copied ACF field '{$field_name}' (type: {$field_type}) to post {$new_post_id}");
                    }
                }
            }
        }
        // Fallback to simple field copying if get_field_objects is not available
        elseif (function_exists('get_fields')) {
            $acf_fields = get_fields($original_post_id);
            if ($acf_fields) {
                foreach ($acf_fields as $field_name => $field_value) {
                    update_field($field_name, $field_value, $new_post_id);
                }
            }
        }

        // Handle Custom Permalinks plugin integration
        $this->handle_custom_permalink_copy($original_post_id, $new_post_id, $target_lang);

        // Get original post details for proper meta field setup
        $original_url = get_permalink($original_post_id);
        $original_language = get_post_meta($original_post_id, '_cgt_current_language', true);
        
        // If no original language is set, try to get it from Polylang
        if (!$original_language && function_exists('pll_get_post_language')) {
            $original_language = pll_get_post_language($original_post_id);
        }
        
        // Default to 'en' if still no language found
        if (!$original_language) {
            $original_language = 'en';
        }

        // Set translation meta fields
        update_post_meta($new_post_id, '_cgt_translated_page', true);
        update_post_meta($new_post_id, '_cgt_original_post_id', $original_post_id);
        update_post_meta($new_post_id, '_cgt_target_language', $target_lang);
        update_post_meta($new_post_id, '_cgt_current_language', $target_lang);
        update_post_meta($new_post_id, '_cgt_original_language', $original_language);
        update_post_meta($new_post_id, '_cgt_alternative_url', $original_url);

        // Update original post to reference the translation
        $existing_translations = get_post_meta($original_post_id, '_cgt_translations', true) ?: array();
        $existing_translations[] = $new_post_id;
        update_post_meta($original_post_id, '_cgt_translations', $existing_translations);

        // Set original post meta if not already set
        if (!get_post_meta($original_post_id, '_cgt_current_language', true)) {
            update_post_meta($original_post_id, '_cgt_current_language', $original_language);
        }

        // Polylang integration
        cgt_log("CGT-FORCE: Starting Polylang integration for post {$new_post_id}");
        cgt_log("=== POLYLANG INTEGRATION START ===");
        
        if (function_exists('pll_set_post_language')) {
            cgt_log("CGT-FORCE: pll_set_post_language function is available");
            cgt_log("Setting language '{$target_lang}' for new post {$new_post_id}");
            
            // Set the language for the new translated post
            $result = pll_set_post_language($new_post_id, $target_lang);
            cgt_log("pll_set_post_language result: " . ($result ? 'SUCCESS' : 'FAILED'));
            
            // Verify the language was set
            if (function_exists('pll_get_post_language')) {
                $set_lang = pll_get_post_language($new_post_id);
                cgt_log("Verified new post language: " . ($set_lang ?: 'NULL'));
            }
            
            // Create translation relationship between original and translated posts
            if (function_exists('pll_save_post_translations')) {
                cgt_log("Creating translation relationships...");
                $translations = array();
                
                // Get existing translations for the original post
                if (function_exists('pll_get_post_translations')) {
                    $existing_translations = pll_get_post_translations($original_post_id);
                    cgt_log_array("Existing translations for original post", $existing_translations);
                    if (is_array($existing_translations)) {
                        $translations = $existing_translations;
                    }
                }
                
                // Add the new translation
                $translations[$target_lang] = $new_post_id;
                
                // Make sure original post is in the translations array
                $translations[$original_language] = $original_post_id;
                
                cgt_log_array("Final translations array to save", $translations);
                
                // Save the translation relationships
                $save_result = pll_save_post_translations($translations);
                cgt_log("pll_save_post_translations result: " . ($save_result ? 'SUCCESS' : 'FAILED'));
                
                cgt_log("Created Polylang translation relationship - Original: {$original_post_id} ({$original_language}) -> Translated: {$new_post_id} ({$target_lang})");
                
                // Verify the relationships were saved
                cgt_log_polylang_info($new_post_id, "AFTER TRANSLATION SETUP");
                cgt_log_polylang_info($original_post_id, "ORIGINAL AFTER TRANSLATION SETUP");
            } else {
                cgt_log("pll_save_post_translations function not available", 'WARNING');
            }
        } else {
            cgt_log("CGT-FORCE: pll_set_post_language function NOT available - Polylang may not be active");
            cgt_log("pll_set_post_language function not available - Polylang may not be active", 'WARNING');
        }
        
        cgt_log("=== POLYLANG INTEGRATION END ===");

        // Copy and translate taxonomies (categories, tags, etc.)
        $this->copy_and_translate_taxonomies($original_post_id, $new_post_id, $target_lang, $original_post->post_type);

        // Set up a WordPress action to handle Polylang integration after response
        if (function_exists('pll_set_post_language')) {
            // Use WordPress shutdown hook to ensure Polylang integration happens
            add_action('shutdown', function() use ($new_post_id, $original_post_id, $target_lang, $original_language) {
                cgt_log("CGT-FORCE: Running Polylang integration in shutdown hook");
                $this->setup_polylang_integration($new_post_id, $original_post_id, $target_lang, $original_language);
            });
        }

        cgt_log("=== POST COPY CREATION COMPLETED SUCCESSFULLY ===");
        cgt_log("Original Post: {$original_post_id} -> New Post: {$new_post_id} (Target Language: {$target_lang})");

        wp_send_json_success(array(
            'new_post_id' => $new_post_id,
            'edit_link' => admin_url('post.php?post=' . $new_post_id . '&action=edit'),
            'message' => 'Post copy created successfully.'
        ));
    }

    /**
     * Set up Polylang integration for translated post
     */
    private function setup_polylang_integration($new_post_id, $original_post_id, $target_lang, $original_language) {
        cgt_log("CGT-FORCE: Setting up Polylang integration - New: {$new_post_id}, Original: {$original_post_id}, Target: {$target_lang}");
        
        if (!function_exists('pll_set_post_language')) {
            cgt_log("CGT-FORCE: pll_set_post_language not available in shutdown hook");
            return;
        }

        // Set the language for the new translated post
        cgt_log("CGT-FORCE: Setting language {$target_lang} for post {$new_post_id}");
        $result = pll_set_post_language($new_post_id, $target_lang);
        cgt_log("CGT-FORCE: pll_set_post_language result: " . ($result ? 'SUCCESS' : 'FAILED'));
        
        // Verify the language was set
        if (function_exists('pll_get_post_language')) {
            $set_lang = pll_get_post_language($new_post_id);
            cgt_log("CGT-FORCE: Verified new post language: " . ($set_lang ?: 'NULL'));
        }
        
        // Create translation relationship between original and translated posts
        if (function_exists('pll_save_post_translations')) {
            cgt_log("CGT-FORCE: Creating translation relationships...");
            $translations = array();
            
            // Get existing translations for the original post
            if (function_exists('pll_get_post_translations')) {
                $existing_translations = pll_get_post_translations($original_post_id);
                cgt_log("CGT-FORCE: Existing translations: " . print_r($existing_translations, true));
                if (is_array($existing_translations)) {
                    $translations = $existing_translations;
                }
            }
            
            // Add the new translation
            $translations[$target_lang] = $new_post_id;
            
            // Make sure original post is in the translations array
            $translations[$original_language] = $original_post_id;
            
            cgt_log("CGT-FORCE: Final translations array: " . print_r($translations, true));
            
            // Save the translation relationships
            $save_result = pll_save_post_translations($translations);
            cgt_log("CGT-FORCE: pll_save_post_translations result: " . ($save_result ? 'SUCCESS' : 'FAILED'));
            
            // Verify the relationships were saved
            if (function_exists('pll_get_post_translations')) {
                $final_translations = pll_get_post_translations($new_post_id);
                cgt_log("CGT-FORCE: Final translations for new post: " . print_r($final_translations, true));
            }
        } else {
            cgt_log("CGT-FORCE: pll_save_post_translations function not available");
        }
        
        cgt_log("CGT-FORCE: Polylang integration completed");
    }

    /**
     * Handle finalizing translation - set up Polylang after all translations complete
     */
    public function handle_finalize_translation() {
        cgt_log("CGT-FORCE: Starting finalize translation handler");
        
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            cgt_log("CGT-FORCE: Invalid nonce in finalize translation");
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Get parameters
        $new_post_id = isset($_POST['new_post_id']) ? intval($_POST['new_post_id']) : 0;
        $original_post_id = isset($_POST['original_post_id']) ? intval($_POST['original_post_id']) : 0;
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$new_post_id || !$original_post_id || !$target_lang) {
            wp_send_json_error('Missing required parameters.');
        }

        cgt_log("CGT-FORCE: Finalizing translation - New: {$new_post_id}, Original: {$original_post_id}, Target: {$target_lang}");

        // Get original language
        $original_language = get_post_meta($original_post_id, '_cgt_current_language', true);
        if (!$original_language && function_exists('pll_get_post_language')) {
            $original_language = pll_get_post_language($original_post_id);
        }
        if (!$original_language) {
            $original_language = 'en';
        }

        // Set up Polylang integration
        $this->setup_polylang_integration($new_post_id, $original_post_id, $target_lang, $original_language);

        // Check current post status and publish only if still draft
        $current_status = get_post_status($new_post_id);
        cgt_log("CGT-FORCE: Current post status for {$new_post_id}: {$current_status}");
        
        if ($current_status === 'draft') {
            // Set post to published status
            cgt_log("CGT-FORCE: Setting post {$new_post_id} to published status (finalization)");
            
            // CRITICAL: Clear cache before publish to prevent overwriting translated content
            clean_post_cache($new_post_id);
            wp_cache_delete($new_post_id, 'posts');
            wp_cache_delete($new_post_id, 'post_meta');
            cgt_log("CGT-FORCE: Cleared cache before finalization publish to protect translated content");
            
            $publish_result = wp_update_post(array(
                'ID' => $new_post_id,
                'post_status' => 'publish'
            ));
            
            if (is_wp_error($publish_result)) {
                cgt_log("CGT-FORCE: Failed to publish post {$new_post_id}: " . $publish_result->get_error_message(), 'ERROR');
            } else {
                cgt_log("CGT-FORCE: Successfully published post {$new_post_id} (finalization)");
                
                // Verify post status
                $final_status = get_post_status($new_post_id);
                cgt_log("CGT-FORCE: Final post status for {$new_post_id}: {$final_status}");
                
                // CRITICAL: Verify content is still correct after publish
                clean_post_cache($new_post_id);
                wp_cache_delete($new_post_id, 'posts');
                global $wpdb;
                $content_after_publish = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d",
                    $new_post_id
                ));
                $content_length_after = strlen($content_after_publish);
                cgt_log("CGT-FORCE: Content verification after publish - length: {$content_length_after} chars");
                cgt_log("CGT-FORCE: Content preview after publish: " . substr($content_after_publish, 0, 100) . "...");
            }
        } else {
            cgt_log("CGT-FORCE: Post {$new_post_id} is already {$current_status}, skipping publish step");
        }

        // Debug URL generation after Polylang setup
        cgt_log("CGT-FORCE: Final URL debugging for post {$new_post_id}");
        
        if (function_exists('pll_get_post_language')) {
            $final_lang = pll_get_post_language($new_post_id);
            cgt_log("CGT-FORCE: Final language assignment: " . ($final_lang ?: 'NULL'));
        }
        
        $final_permalink = get_permalink($new_post_id);
        cgt_log("CGT-FORCE: Final permalink: " . $final_permalink);
        
        $post_slug = get_post_field('post_name', $new_post_id);
        cgt_log("CGT-FORCE: Final post slug: " . $post_slug);
        
        if (function_exists('pll_get_post_translations')) {
            $final_translations = pll_get_post_translations($new_post_id);
            cgt_log("CGT-FORCE: Final translation relationships: " . print_r($final_translations, true));
        }

        // Flush rewrite rules to ensure new URLs work properly
        flush_rewrite_rules(false);
        
        // Clear internal links cache after successful translation
        if (class_exists('CGT_Link_Manager')) {
            CGT_Link_Manager::clear_cache();
        }

        wp_send_json_success(array(
            'message' => 'Translation finalized successfully.',
            'new_post_id' => $new_post_id,
            'permalink' => $final_permalink,
            'debug_info' => array(
                'language' => $final_lang ?? 'unknown',
                'slug' => $post_slug,
                'translations' => $final_translations ?? array()
            )
        ));
    }

    /**
     * Processes the translation based on the type.
     *
     * @param string $type The type of translation ('content', 'acf', 'excerpt', 'url', 'yoast', 'title').
     */
    private function process_translation($type) {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
            wp_die();
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
            wp_die();
        }

        // Sanitize and validate POST data
        $post_id     = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $source_lang = isset($_POST['source_lang']) ? sanitize_text_field($_POST['source_lang']) : '';
        $target_lang = isset($_POST['target_lang']) ? sanitize_text_field($_POST['target_lang']) : '';

        if (!$post_id || !$source_lang || !$target_lang) {
            cgt_log('Translation Error: Missing required parameters.');
            wp_send_json_error('Missing required parameters.');
            wp_die();
        }

        // Log the translation request
        cgt_log("Translation Request - Type: {$type}, Post ID: {$post_id}, Source: {$source_lang}, Target: {$target_lang}");

        // Perform the translation based on type
        switch ($type) {
            case 'content':
                // Enable streaming for content translation with block progress
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('X-Accel-Buffering: no'); // Disable nginx buffering
                    header('Cache-Control: no-cache');
                }
                
                // Start output buffering for streaming
                if (ob_get_level()) {
                    ob_end_clean();
                }
                
                // Set up streaming output
                echo json_encode(array('type' => 'start', 'message' => 'Starting content translation...')) . "\n";

                flush();
                
                $translated = $this->content_translator->translate_post_content($post_id, $source_lang, $target_lang);
                if (is_wp_error($translated)) {
                    cgt_log("Translation Error (Content): " . $translated->get_error_message());
                    echo json_encode(array('type' => 'error', 'message' => $translated->get_error_message())) . "\n";
                    flush();
                    wp_die();
                }
                
                // Send multiple success indicators for better detection
                echo json_encode(array('type' => 'success', 'message' => 'Content translation completed successfully', 'data' => $translated)) . "\n";
                flush();
                
                // Add a second success indicator as fallback
                echo json_encode(array('type' => 'complete', 'success' => true, 'message' => 'Translation finished')) . "\n";
                flush();
                
                // Ensure the response is sent before terminating
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                wp_die();
                break;

            case 'acf':
                $result = $this->acf_translator->translate_acf_fields($post_id, $source_lang, $target_lang);
                if (is_wp_error($result)) {
                    cgt_log("Translation Error (ACF): " . $result->get_error_message());
                    wp_send_json_error($result->get_error_message());
                }
                wp_send_json_success($result);
                break;

            case 'excerpt':
                $translated = $this->excerpt_translator->translate_excerpt($post_id, $source_lang, $target_lang);
                if (is_wp_error($translated)) {
                    cgt_log("Translation Error (Excerpt): " . $translated->get_error_message());
                    wp_send_json_error($translated->get_error_message());
                }
                wp_send_json_success($translated);
                break;

            case 'url':
                $translated = $this->url_translator->translate_url($post_id, $source_lang, $target_lang);
                if (is_wp_error($translated)) {
                    cgt_log("Translation Error (URL): " . $translated->get_error_message());
                    wp_send_json_error($translated->get_error_message());
                }
                wp_send_json_success($translated);
                break;

            case 'yoast':
                $result = $this->yoast_translator->translate_yoast_fields($post_id, $source_lang, $target_lang);
                if (is_wp_error($result)) {
                    cgt_log("Translation Error (Yoast): " . $result->get_error_message());
                    wp_send_json_error($result->get_error_message());
                }
                wp_send_json_success($result);
                break;

            case 'title':
                $translated = $this->title_translator->translate_title($post_id, $source_lang, $target_lang);
                if (is_wp_error($translated)) {
                    cgt_log("Translation Error (Title): " . $translated->get_error_message(), 'ERROR');
                    wp_send_json_error($translated->get_error_message());
                }
                wp_send_json_success($translated);
                break;

            default:
                cgt_log("Translation Error: Invalid translation type '{$type}'.");
                wp_send_json_error('Invalid translation type.');
        }

        wp_die(); // Terminate immediately and return a proper response
    }

    /**
     * Handle API diagnostics request
     */
    public function handle_diagnose_api() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $api = CGT_API::get_instance();
        $diagnostics = $api->diagnose_staging_issues();

        wp_send_json_success(array(
            'message' => 'API diagnostics completed',
            'diagnostics' => $diagnostics,
            'timestamp' => current_time('mysql'),
            'environment' => array(
                'is_staging' => defined('WP_ENV') ? WP_ENV : 'unknown',
                'site_url' => site_url(),
                'php_version' => PHP_VERSION,
                'wp_version' => get_bloginfo('version'),
            )
        ));
    }

    /**
     * Handle post deletion via AJAX
     */
    public function handle_delete_post() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('delete_posts')) {
            wp_send_json_error('Insufficient permissions to delete posts.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

        if (!$post_id) {
            wp_send_json_error('Missing post ID.');
        }

        // Get the post to verify it exists
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found.');
        }

        // Check if user can delete this specific post
        if (!current_user_can('delete_post', $post_id)) {
            wp_send_json_error('You do not have permission to delete this post.');
        }

        cgt_log("Starting post deletion for post ID: {$post_id} ('{$post->post_title}')");

        // Cleanup translation relationships
        $cleanup_results = $this->cleanup_post_relationships($post_id);
        foreach ($cleanup_results as $result) {
            cgt_log($result);
        }

        // Delete the post (move to trash first, then force delete if requested)
        $deleted = wp_delete_post($post_id, false); // false = move to trash, true = force delete

        if ($deleted) {
            cgt_log("Successfully deleted post {$post_id} ('{$post->post_title}')");
            wp_send_json_success(array(
                'message' => sprintf(__('Post "%s" has been moved to trash.', 'cgt-translate'), $post->post_title),
                'post_id' => $post_id,
                'post_title' => $post->post_title
            ));
        } else {
            cgt_log("Failed to delete post {$post_id}", 'ERROR');
            wp_send_json_error('Failed to delete the post. Please try again.');
        }
    }

    /**
     * Handle bulk post deletion via AJAX
     */
    public function handle_bulk_delete_posts() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('delete_posts')) {
            wp_send_json_error('Insufficient permissions to delete posts.');
        }

        // Sanitize and validate POST data
        $post_ids = isset($_POST['post_ids']) ? array_map('intval', (array) $_POST['post_ids']) : array();

        if (empty($post_ids)) {
            wp_send_json_error('No posts selected for deletion.');
        }

        cgt_log("Starting bulk deletion for " . count($post_ids) . " posts: " . implode(', ', $post_ids));

        $deleted_count = 0;
        $failed_posts = array();
        $results = array();

        foreach ($post_ids as $post_id) {
            if (!$post_id) {
                continue;
            }

            // Get the post to verify it exists
            $post = get_post($post_id);
            if (!$post) {
                $failed_posts[] = array(
                    'id' => $post_id,
                    'title' => 'Unknown',
                    'error' => 'Post not found'
                );
                continue;
            }

            // Check if user can delete this specific post
            if (!current_user_can('delete_post', $post_id)) {
                $failed_posts[] = array(
                    'id' => $post_id,
                    'title' => $post->post_title,
                    'error' => 'Insufficient permissions'
                );
                continue;
            }

            // Perform the same cleanup logic as single delete
            $cleanup_result = $this->cleanup_post_relationships($post_id);
            
            // Delete the post
            $deleted = wp_delete_post($post_id, false); // false = move to trash

            if ($deleted) {
                $deleted_count++;
                $results[] = array(
                    'id' => $post_id,
                    'title' => $post->post_title,
                    'status' => 'success'
                );
                cgt_log("Successfully deleted post {$post_id} ('{$post->post_title}') in bulk operation");
            } else {
                $failed_posts[] = array(
                    'id' => $post_id,
                    'title' => $post->post_title,
                    'error' => 'Failed to delete'
                );
                cgt_log("Failed to delete post {$post_id} ('{$post->post_title}') in bulk operation", 'ERROR');
            }
        }

        // Prepare response
        $message = sprintf(
            __('%d posts successfully deleted.', 'cgt-translate'),
            $deleted_count
        );

        if (!empty($failed_posts)) {
            $message .= sprintf(
                __(' %d posts failed to delete.', 'cgt-translate'),
                count($failed_posts)
            );
        }

        cgt_log("Bulk deletion completed: {$deleted_count} successful, " . count($failed_posts) . " failed");

        wp_send_json_success(array(
            'message' => $message,
            'deleted_count' => $deleted_count,
            'failed_count' => count($failed_posts),
            'failed_posts' => $failed_posts,
            'results' => $results
        ));
    }

    /**
     * Cleanup post relationships (extracted from handle_delete_post for reuse)
     */
    private function cleanup_post_relationships($post_id) {
        // Get relationship data
        $is_translated = get_post_meta($post_id, '_cgt_translated_page', true);
        $original_post_id = get_post_meta($post_id, '_cgt_original_post_id', true);
        $translations = get_post_meta($post_id, '_cgt_translations', true);

        $cleanup_results = array();

        if ($is_translated && $original_post_id) {
            // This is a translated post - remove it from the original post's translations list
            $original_translations = get_post_meta($original_post_id, '_cgt_translations', true);
            if (is_array($original_translations)) {
                $updated_translations = array_diff($original_translations, array($post_id));
                update_post_meta($original_post_id, '_cgt_translations', $updated_translations);
                
                // If no translations remain, mark the original post as not translated
                if (empty($updated_translations)) {
                    delete_post_meta($original_post_id, '_cgt_translated_page');
                    delete_post_meta($original_post_id, '_cgt_translations');
                    $cleanup_results[] = "Original post {$original_post_id} marked as not translated";
                }
            }
            $cleanup_results[] = "Removed from original post {$original_post_id} translations";
        }

        if (is_array($translations) && !empty($translations)) {
            // This post has translations - remove the relationship
            foreach ($translations as $translated_post_id) {
                if (get_post($translated_post_id)) {
                    delete_post_meta($translated_post_id, '_cgt_original_post_id');
                    $cleanup_results[] = "Removed original reference from post {$translated_post_id}";
                }
            }
            delete_post_meta($post_id, '_cgt_translations');
        }

        // Handle Polylang relationships if available
        if (function_exists('pll_get_post_translations') && function_exists('pll_save_post_translations')) {
            $polylang_translations = pll_get_post_translations($post_id);
            if (!empty($polylang_translations)) {
                // Remove this post from Polylang translations
                unset($polylang_translations[pll_get_post_language($post_id)]);
                if (!empty($polylang_translations)) {
                    // Update remaining translations
                    foreach ($polylang_translations as $lang => $remaining_post_id) {
                        $updated_translations = $polylang_translations;
                        unset($updated_translations[$lang]); // Remove self reference
                        pll_save_post_translations($updated_translations);
                        break; // Only need to save once
                    }
                }
                $cleanup_results[] = "Cleaned up Polylang relationships";
            }
        }

        // Clean up all CGT meta fields from the deleted post
        $cgt_meta_fields = array(
            '_cgt_translated_page',
            '_cgt_alternative_url', 
            '_cgt_current_language',
            '_cgt_original_language',
            '_cgt_target_language',
            '_cgt_original_post_id',
            '_cgt_translations',
            '_cgt_canonical_page_url',
            '_cgt_switcher_format',
            '_cgt_switcher_show_flags'
        );
        
        foreach ($cgt_meta_fields as $meta_key) {
            delete_post_meta($post_id, $meta_key);
        }
        $cleanup_results[] = "Cleaned up all CGT meta fields from post {$post_id}";
        
        // Clear translation-related cache entries
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE %s OR option_name LIKE %s",
            '_transient_cgt_translated_pages_%',
            '_transient_timeout_cgt_translated_pages_%'
        ));
        $cleanup_results[] = "Cleared translation cache entries";
        
        // Clean up custom translation tables if they exist
        $string_translations_table = $wpdb->prefix . 'cgt_string_translations';
        $menu_translations_table = $wpdb->prefix . 'cgt_menu_translations';
        $menu_item_translations_table = $wpdb->prefix . 'cgt_menu_item_translations';
        
        // Check if tables exist before trying to clean them
        $tables_to_check = array(
            $string_translations_table,
            $menu_translations_table, 
            $menu_item_translations_table
        );
        
        foreach ($tables_to_check as $table_name) {
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
            if ($table_exists) {
                // Clean up any references to this post ID in custom tables
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$table_name} WHERE post_id = %d OR original_post_id = %d",
                    $post_id, $post_id
                ));
                $cleanup_results[] = "Cleaned up references in custom table: " . basename($table_name);
            }
        }
        
        // If this post has any child translations, also clean those references
        if (is_array($translations) && !empty($translations)) {
            foreach ($translations as $translated_post_id) {
                if (get_post($translated_post_id)) {
                    // Clean up alternative URL references that might point to this deleted post
                    $alt_url_meta = get_post_meta($translated_post_id, '_cgt_alternative_url', true);
                    if ($alt_url_meta && strpos($alt_url_meta, "p={$post_id}") !== false) {
                        delete_post_meta($translated_post_id, '_cgt_alternative_url');
                        $cleanup_results[] = "Removed alternative URL reference from post {$translated_post_id}";
                    }
                }
            }
        }
        
        return $cleanup_results;
    }
    
    /**
     * Handle cleanup when WordPress permanently deletes a post 
     * (called by before_delete_post hook)
     */
    public function handle_before_delete_post($post_id) {
        // Only process posts that have CGT translation data
        $is_translated = get_post_meta($post_id, '_cgt_translated_page', true);
        $has_translations = get_post_meta($post_id, '_cgt_translations', true);
        $is_original = get_post_meta($post_id, '_cgt_original_post_id', true);
        
        if ($is_translated || $has_translations || $is_original) {
            cgt_log("WordPress permanently deleting translated post {$post_id} - running comprehensive cleanup");
            
            // Perform the same cleanup as manual deletion
            $cleanup_results = $this->cleanup_post_relationships($post_id);
            foreach ($cleanup_results as $result) {
                cgt_log($result);
            }
            
            cgt_log("Comprehensive cleanup completed for permanently deleted post {$post_id}");
        }
    }
    
    /**
     * Utility method to clean up orphaned translation relationships
     * Can be called manually to fix database inconsistencies
     */
    public static function cleanup_orphaned_translations() {
        global $wpdb;
        
        $cleanup_count = 0;
        $cleanup_results = array();
        
        // Find posts with translation references to non-existent posts
        $posts_with_translations = $wpdb->get_results(
            "SELECT post_id, meta_value 
             FROM {$wpdb->postmeta} 
             WHERE meta_key = '_cgt_translations' 
             AND meta_value != '' 
             AND meta_value IS NOT NULL"
        );
        
        foreach ($posts_with_translations as $row) {
            $translations = maybe_unserialize($row->meta_value);
            if (is_array($translations)) {
                $valid_translations = array();
                $removed_count = 0;
                
                foreach ($translations as $translated_id) {
                    if (get_post($translated_id)) {
                        $valid_translations[] = $translated_id;
                    } else {
                        $removed_count++;
                        $cleanup_results[] = "Removed orphaned translation reference {$translated_id} from post {$row->post_id}";
                    }
                }
                
                if ($removed_count > 0) {
                    if (!empty($valid_translations)) {
                        update_post_meta($row->post_id, '_cgt_translations', $valid_translations);
                    } else {
                        // No valid translations remain
                        delete_post_meta($row->post_id, '_cgt_translations');
                        delete_post_meta($row->post_id, '_cgt_translated_page');
                        $cleanup_results[] = "Removed all translation data from post {$row->post_id} (no valid translations remain)";
                    }
                    $cleanup_count++;
                }
            }
        }
        
        // Find posts with original_post_id references to non-existent posts
        $posts_with_originals = $wpdb->get_results(
            "SELECT post_id, meta_value 
             FROM {$wpdb->postmeta} 
             WHERE meta_key = '_cgt_original_post_id' 
             AND meta_value != '' 
             AND meta_value IS NOT NULL"
        );
        
        foreach ($posts_with_originals as $row) {
            if (!get_post($row->meta_value)) {
                delete_post_meta($row->post_id, '_cgt_original_post_id');
                delete_post_meta($row->post_id, '_cgt_translated_page');
                $cleanup_results[] = "Removed orphaned original post reference {$row->meta_value} from post {$row->post_id}";
                $cleanup_count++;
            }
        }
        
        cgt_log("Orphaned translation cleanup completed: {$cleanup_count} posts cleaned");
        foreach ($cleanup_results as $result) {
            cgt_log($result);
        }
        
        return array(
            'cleaned_posts' => $cleanup_count,
            'results' => $cleanup_results
        );
    }
    
    // ===== STRING TRANSLATION HANDLERS =====
    
    /**
     * Handle string scanning AJAX request
     */
    public function handle_scan_strings() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['cgt_string_scan_nonce'], 'cgt_string_scan')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            // Use timeout manager for long-running string scan operation
            $timeout_manager = CGT_Timeout_Manager::get_instance();
            $timeout_manager->setup_long_running_operation('string_scan');
            
            $scanner = CGT_String_Scanner::get_instance();
            $manager = CGT_String_Manager::get_instance();
            
            // Get scan options
            $options = [
                'include_php' => !empty($_POST['include_php']),
                'include_js' => !empty($_POST['include_js']),
                'include_vue' => !empty($_POST['include_vue']),
                'update_existing' => !empty($_POST['update_existing'])
            ];
            
            cgt_log("Starting string scan with options: " . json_encode($options));
            
            $scan_results = [];
            
            // Scan theme if selected
            if (!empty($_POST['scan_theme'])) {
                $theme_data = $scanner->scan_theme($options);
                $scan_results['theme'] = $theme_data;
                cgt_log("String scan: Found " . count($theme_data['strings']) . " files in theme");
            }
            
            // Scan selected plugins
            $selected_plugins = isset($_POST['scan_plugins']) ? $_POST['scan_plugins'] : [];
            if (!empty($selected_plugins)) {
                $plugin_results = $scanner->scan_plugins($selected_plugins, $options);
                $scan_results = array_merge($scan_results, $plugin_results);
                cgt_log("String scan: Found strings in " . count($plugin_results) . " plugins");
            }
            
            // Save to database
            $save_results = $manager->save_scanned_strings($scan_results);
            
            // Get statistics
            $stats = $scanner->get_scan_stats($scan_results);
            
            cgt_log("String scan completed: {$save_results['saved']} new, {$save_results['updated']} updated");
            
            wp_send_json_success([
                'saved' => $save_results['saved'],
                'updated' => $save_results['updated'],
                'stats' => $stats
            ]);
            
        } catch (Exception $e) {
            cgt_log("String scan error: " . $e->getMessage());
            wp_send_json_error('Scan failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle loading strings for translation
     */
    public function handle_load_strings_for_translation() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $manager = CGT_String_Manager::get_instance();
            $target_language = sanitize_text_field($_POST['target_language'] ?? '');
            
            $args = [
                'page' => 1,
                'per_page' => 1000, // Increase limit to catch more strings
                'text_domain' => sanitize_text_field($_POST['text_domain'] ?? ''),
                'source_type' => sanitize_text_field($_POST['source_type'] ?? ''),
                'status' => 'active'
            ];
            
            // Don't filter by has_translation here, we'll filter after getting results
            $result = $manager->get_strings($args);
            
            cgt_log("DEBUG: Starting translation check for target language: {$target_language}");
            cgt_log("DEBUG: Total strings loaded: " . count($result['strings']));
            
            // Filter out strings that already have translation for target language
            $untranslated_strings = [];
            $debug_count = 0;
            
            foreach ($result['strings'] as $string) {
                $has_translation = false;
                $translation_codes = [];
                
                if (!empty($string->translations)) {
                    foreach ($string->translations as $translation) {
                        // Include both language code and translated text status
                        $translation_codes[] = $translation->language_code . ':' . 
                                              (empty($translation->translated_string) ? 'EMPTY' : 'HAS_TEXT');
                        
                        // Only count as translated if it has actual translated text AND matches language
                        if (($translation->language_code === $target_language || 
                             $this->language_codes_match($translation->language_code, $target_language)) &&
                             !empty($translation->translated_string)) {
                            $has_translation = true;
                            break;
                        }
                    }
                } else {
                    // String has no translations at all
                    $translation_codes = ['NONE'];
                }
                
                // Debug logging for first few strings and specific strings
                if ($debug_count < 10 || strpos($string->original_string, 'Practice Areas') !== false || 
                    strpos($string->original_string, 'Location Widget') !== false) {
                    cgt_log("DEBUG: String '{$string->original_string}' has translations: [" . implode(', ', $translation_codes) . 
                           "] | Target: {$target_language} | Has translation: " . ($has_translation ? 'YES' : 'NO'));
                }
                $debug_count++;
                
                if (!$has_translation) {
                    $untranslated_strings[] = $string;
                }
            }
            
            cgt_log("Loaded {$result['total_items']} total strings, " . count($untranslated_strings) . " untranslated for {$target_language}");
            
            wp_send_json_success([
                'strings' => $untranslated_strings,
                'total' => count($untranslated_strings),
                'total_all' => $result['total_items']
            ]);
            
        } catch (Exception $e) {
            cgt_log("Load strings error: " . $e->getMessage());
            wp_send_json_error('Failed to load strings: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle getting string details for individual translation
     */
    public function handle_get_string_details() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $string_id = sanitize_text_field($_POST['string_id']);
            
            if (empty($string_id)) {
                wp_send_json_error('String ID is required');
            }
            
            global $wpdb;
            $strings_table = $wpdb->prefix . 'cgt_strings';
            
            $string = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$strings_table} WHERE string_id = %s",
                $string_id
            ));
            
            if (!$string) {
                wp_send_json_error('String not found');
            }
            
            // Get existing translations for this string
            $manager = CGT_String_Manager::get_instance();
            $translations = $manager->get_string_translations($string_id);
            
            $result = [
                'string' => $string,
                'translations' => $translations
            ];
            
            wp_send_json_success($result);
            
        } catch (Exception $e) {
            cgt_log("Get string details error: " . $e->getMessage());
            wp_send_json_error('Failed to get string details: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle single string translation
     */
    public function handle_translate_single_string() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $string_id = sanitize_text_field($_POST['string_id']);
            $target_language = sanitize_text_field($_POST['target_language']);
            
            $manager = CGT_String_Manager::get_instance();
            $api = CGT_API::get_instance();
            
            // Get the string
            global $wpdb;
            $strings_table = $wpdb->prefix . 'cgt_strings';
            $string = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$strings_table} WHERE string_id = %s",
                $string_id
            ));
            
            if (!$string) {
                wp_send_json_error('String not found');
            }
            
            // Translate using GPT
            $prompt = "Translate the following text to {$target_language}. " .
                     "Maintain any HTML tags, placeholders, or special formatting. " .
                     "Only return the translated text without quotes or explanations:\n\n" .
                     $string->original_string;
            
            $translation = $api->translate_content($prompt);
            
            if (empty($translation)) {
                wp_send_json_error('Translation failed');
            }
            
            // Clean up the translation (remove quotes if present)
            $translation = trim($translation, '"\'');
            
            cgt_log("String translated: '{$string->original_string}' -> '{$translation}'");
            
            wp_send_json_success([
                'translation' => $translation,
                'confidence' => 0.8 // Default confidence for GPT translations
            ]);
            
        } catch (Exception $e) {
            cgt_log("Single string translation error: " . $e->getMessage());
            wp_send_json_error('Translation failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle bulk string translation (OPTIMIZED: 20 strings per API request)
     */
    public function handle_bulk_translate_strings() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $string_ids = $_POST['string_ids'];
            $target_language = sanitize_text_field($_POST['target_language']);
            
            if (empty($string_ids) || !is_array($string_ids)) {
                wp_send_json_error('No strings selected');
            }
            
            $manager = CGT_String_Manager::get_instance();
            $api = CGT_API::get_instance();
            
            global $wpdb;
            $strings_table = $wpdb->prefix . 'cgt_strings';
            
            $translated_count = 0;
            $failed_count = 0;
            $batch_size = 20; // Process 20 strings per API request
            
            // Collect strings that need translation
            $strings_to_translate = array();
            
            foreach ($string_ids as $string_id) {
                $string_id = sanitize_text_field($string_id);
                
                // Get the string
                $string = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$strings_table} WHERE string_id = %s",
                    $string_id
                ));
                
                if (!$string) {
                    $failed_count++;
                    continue;
                }
                
                // Check if translation already exists
                $existing = $manager->get_string_translations($string_id);
                $has_translation = false;
                foreach ($existing as $trans) {
                    if ($trans->language_code === $target_language) {
                        $has_translation = true;
                        break;
                    }
                }
                
                if ($has_translation) {
                    continue; // Skip already translated strings
                }
                
                $strings_to_translate[] = $string;
            }
            
            if (empty($strings_to_translate)) {
                wp_send_json_success([
                    'translated' => 0,
                    'failed' => 0,
                    'message' => 'All strings already translated'
                ]);
                return;
            }
            
            cgt_log("Starting batch translation: " . count($strings_to_translate) . " strings, batch size: {$batch_size}");
            
            // Process strings in batches
            $batches = array_chunk($strings_to_translate, $batch_size);
            
            foreach ($batches as $batch_index => $batch) {
                cgt_log("Processing batch " . ($batch_index + 1) . "/" . count($batches) . " ({" . count($batch) . "} strings)");
                
                // Build batch prompt with numbered strings
                $batch_prompt = "Translate the following strings to {$target_language}.\n\n";
                $batch_prompt .= "IMPORTANT RULES:\n";
                $batch_prompt .= "1. Maintain any HTML tags, placeholders (like %s, %d), or special formatting\n";
                $batch_prompt .= "2. Preserve line breaks and spacing\n";
                $batch_prompt .= "3. Return ONLY a JSON object with this exact format:\n\n";
                $batch_prompt .= "{\n";
                $batch_prompt .= "  \"translations\": [\n";
                $batch_prompt .= "    \"translated string 1\",\n";
                $batch_prompt .= "    \"translated string 2\",\n";
                $batch_prompt .= "    ...\n";
                $batch_prompt .= "  ]\n";
                $batch_prompt .= "}\n\n";
                $batch_prompt .= "STRINGS TO TRANSLATE:\n\n";
                
                foreach ($batch as $index => $string) {
                    $batch_prompt .= ($index + 1) . ". " . $string->original_string . "\n\n";
                }
                
                try {
                    $response = $api->translate_content($batch_prompt);
                    
                    if (empty($response)) {
                        cgt_log("Batch translation failed: empty response", 'ERROR');
                        $failed_count += count($batch);
                        continue;
                    }
                    
                    // Parse JSON response
                    $response_data = $this->extract_json_from_response($response);
                    
                    if (!$response_data || !isset($response_data['translations']) || !is_array($response_data['translations'])) {
                        cgt_log("Batch translation failed: invalid JSON response", 'ERROR');
                        cgt_log("Response was: " . substr($response, 0, 500));
                        $failed_count += count($batch);
                        continue;
                    }
                    
                    $translations = $response_data['translations'];
                    
                    if (count($translations) !== count($batch)) {
                        cgt_log("Batch translation warning: expected " . count($batch) . " translations, got " . count($translations), 'WARNING');
                    }
                    
                    // Save each translation
                    foreach ($batch as $index => $string) {
                        if (!isset($translations[$index])) {
                            cgt_log("Missing translation for index {$index}: '{$string->original_string}'", 'ERROR');
                            $failed_count++;
                            continue;
                        }
                        
                        $translation = trim($translations[$index], '"\'');
                        
                        if (empty($translation)) {
                            cgt_log("Empty translation for: '{$string->original_string}'", 'ERROR');
                            $failed_count++;
                            continue;
                        }
                        
                        // Save translation
                        $saved = $manager->save_translation(
                            $string->string_id,
                            $target_language,
                            $translation,
                            'gpt_batch',
                            0.8
                        );
                        
                        if ($saved) {
                            $translated_count++;
                            cgt_log("Batch translated [{$batch_index}:{$index}]: '{$string->original_string}' -> '{$translation}'");
                        } else {
                            $failed_count++;
                            cgt_log("Failed to save translation for: '{$string->original_string}'", 'ERROR');
                        }
                    }
                    
                } catch (Exception $e) {
                    cgt_log("Batch translation error: " . $e->getMessage(), 'ERROR');
                    $failed_count += count($batch);
                }
                
                // Small delay between batches to avoid API rate limits
                if ($batch_index < count($batches) - 1) {
                    usleep(200000); // 0.2 second between batches
                }
            }
            
            cgt_log("Bulk translation completed: {$translated_count} translated, {$failed_count} failed");
            
            wp_send_json_success([
                'translated' => $translated_count,
                'failed' => $failed_count
            ]);
            
        } catch (Exception $e) {
            cgt_log("Bulk string translation error: " . $e->getMessage());
            wp_send_json_error('Bulk translation failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle saving string translation
     */
    public function handle_save_string_translation() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $string_id = sanitize_text_field($_POST['string_id']);
            $target_language = sanitize_text_field($_POST['target_language']);
            $translation = wp_kses_post($_POST['translation']);
            
            if (empty($string_id) || empty($target_language) || empty($translation)) {
                wp_send_json_error('Missing required fields');
            }
            
            $manager = CGT_String_Manager::get_instance();
            
            $saved = $manager->save_translation(
                $string_id,
                $target_language,
                $translation,
                'manual'
            );
            
            if ($saved) {
                cgt_log("String translation saved: {$string_id} -> {$target_language}");
                wp_send_json_success(['message' => 'Translation saved successfully']);
            } else {
                wp_send_json_error('Failed to save translation');
            }
            
        } catch (Exception $e) {
            cgt_log("Save string translation error: " . $e->getMessage());
            wp_send_json_error('Save failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle delete string translation
     */
    public function handle_delete_string_translation() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $translation_id = absint($_POST['translation_id']);
            
            if (empty($translation_id)) {
                wp_send_json_error('Missing translation ID');
            }
            
            $manager = CGT_String_Manager::get_instance();
            
            $deleted = $manager->delete_translation_by_id($translation_id);
            
            if ($deleted) {
                cgt_log("String translation deleted: ID {$translation_id}");
                wp_send_json_success(['message' => 'Translation deleted successfully']);
            } else {
                wp_send_json_error('Failed to delete translation');
            }
            
        } catch (Exception $e) {
            cgt_log("Delete string translation error: " . $e->getMessage());
            wp_send_json_error('Delete failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle delete entire string and all its translations
     */
    public function handle_delete_string() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $string_id = sanitize_text_field($_POST['string_id']);
            
            if (empty($string_id)) {
                wp_send_json_error('Missing string ID');
            }
            
            $manager = CGT_String_Manager::get_instance();
            
            $deleted = $manager->delete_string($string_id);
            
            if ($deleted) {
                cgt_log("String and all translations deleted: ID {$string_id}");
                wp_send_json_success(['message' => 'String deleted successfully']);
            } else {
                wp_send_json_error('Failed to delete string');
            }
            
        } catch (Exception $e) {
            cgt_log("Delete string error: " . $e->getMessage());
            wp_send_json_error('Delete failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle export translations
     */
    public function handle_export_translations() {
        // Verify nonce
        if (!wp_verify_nonce($_GET['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        try {
            $language = sanitize_text_field($_GET['language']);
            $text_domain = sanitize_text_field($_GET['text_domain'] ?? '');
            $format = sanitize_text_field($_GET['format'] ?? 'po');
            
            if (empty($language)) {
                wp_die('Language is required');
            }
            
            $manager = CGT_String_Manager::get_instance();
            
            if ($format === 'po' || $format === 'pot') {
                $content = $manager->export_to_po($language, $text_domain);
                $filename = "translations-{$language}" . ($text_domain ? "-{$text_domain}" : '') . ".{$format}";
                $content_type = 'text/plain';
            } else {
                wp_die('Unsupported export format');
            }
            
            // Send file headers
            header('Content-Type: ' . $content_type);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($content));
            
            echo $content;
            exit;
            
        } catch (Exception $e) {
            cgt_log("Export translations error: " . $e->getMessage());
            wp_die('Export failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle import translations
     */
    public function handle_import_translations() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['cgt_import_nonce'], 'cgt_import_translations')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $language = sanitize_text_field($_POST['import_language']);
            $overwrite = !empty($_POST['overwrite_existing']);
            
            if (empty($language)) {
                wp_send_json_error('Language is required');
            }
            
            if (!isset($_FILES['import_file'])) {
                wp_send_json_error('No file uploaded');
            }
            
            $file = $_FILES['import_file'];
            
            if ($file['error'] !== UPLOAD_ERR_OK) {
                wp_send_json_error('File upload error');
            }
            
            // Read PO file content
            $content = file_get_contents($file['tmp_name']);
            if ($content === false) {
                wp_send_json_error('Failed to read file');
            }
            
            // Parse PO file (basic implementation)
            $imported = 0;
            $updated = 0;
            $skipped = 0;
            
            $manager = CGT_String_Manager::get_instance();
            
            // Simple PO parsing
            preg_match_all('/msgid\s+"([^"]+)"\s*msgstr\s+"([^"]*)"/', $content, $matches, PREG_SET_ORDER);
            
            foreach ($matches as $match) {
                $original = $match[1];
                $translation = $match[2];
                
                if (empty($original) || empty($translation)) {
                    continue;
                }
                
                // Find string by original text
                global $wpdb;
                $strings_table = $wpdb->prefix . 'cgt_strings';
                $string_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT string_id FROM {$strings_table} WHERE original_string = %s LIMIT 1",
                    $original
                ));
                
                if ($string_id) {
                    // Check if translation exists
                    $existing = $manager->get_string_translations($string_id);
                    $has_translation = false;
                    foreach ($existing as $trans) {
                        if ($trans->language_code === $language) {
                            $has_translation = true;
                            break;
                        }
                    }
                    
                    if (!$has_translation || $overwrite) {
                        $saved = $manager->save_translation(
                            $string_id,
                            $language,
                            $translation,
                            'imported'
                        );
                        
                        if ($saved) {
                            if ($has_translation) {
                                $updated++;
                            } else {
                                $imported++;
                            }
                        }
                    } else {
                        $skipped++;
                    }
                }
            }
            
            cgt_log("Translation import completed: {$imported} imported, {$updated} updated, {$skipped} skipped");
            
            wp_send_json_success([
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped
            ]);
            
        } catch (Exception $e) {
            cgt_log("Import translations error: " . $e->getMessage());
            wp_send_json_error('Import failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle cleanup deprecated strings
     */
    public function handle_cleanup_deprecated_strings() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $manager = CGT_String_Manager::get_instance();
            $updated = $manager->cleanup_deprecated_strings(30); // 30 days old
            
            cgt_log("Deprecated strings cleanup: {$updated} strings marked as deprecated");
            
            wp_send_json_success([
                'updated' => $updated
            ]);
            
        } catch (Exception $e) {
            cgt_log("Cleanup deprecated strings error: " . $e->getMessage());
            wp_send_json_error('Cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle inline translation update
     */
    public function handle_update_translation_inline() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $translation_id = isset($_POST['translation_id']) ? intval($_POST['translation_id']) : 0;
            $new_translation = isset($_POST['translation']) ? wp_kses_post($_POST['translation']) : '';
            
            // Debug logging
            cgt_log("Inline translation update - ID: {$translation_id}, Translation: '{$new_translation}'");
            cgt_log("POST data: " . print_r($_POST, true));
            
            if (empty($translation_id)) {
                wp_send_json_error('Translation ID is missing or invalid');
            }
            
            if (empty($new_translation)) {
                wp_send_json_error('Translation text is empty');
            }
            
            global $wpdb;
            $translations_table = $wpdb->prefix . 'cgt_string_translations';
            
            // Update the translation directly by id
            $result = $wpdb->update(
                $translations_table,
                [
                    'translated_string' => $new_translation,
                    'translation_method' => 'manual',
                    'updated_at' => current_time('mysql')
                ],
                ['id' => $translation_id],
                ['%s', '%s', '%s'],
                ['%d']
            );
            
            if ($result !== false) {
                cgt_log("Inline translation updated: ID {$translation_id}");
                
                // Clear any relevant caches
                wp_cache_delete('cgt_string_translations_' . $translation_id);
                
                wp_send_json_success([
                    'message' => 'Translation updated successfully',
                    'translation' => $new_translation
                ]);
            } else {
                wp_send_json_error('Failed to update translation');
            }
            
        } catch (Exception $e) {
            cgt_log("Update inline translation error: " . $e->getMessage());
            wp_send_json_error('Update failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle sync to theme files AJAX request
     */
    public function handle_sync_to_theme_files() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_string_translate_nonce')) {
            wp_send_json_error('Security check failed');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $text_domain = sanitize_text_field($_POST['text_domain'] ?? '');
            $language_code = sanitize_text_field($_POST['language_code'] ?? 'es');
            
            if (empty($text_domain)) {
                wp_send_json_error('Text domain is required');
            }
            
            cgt_log("Starting sync to theme files - Text Domain: {$text_domain}, Language: {$language_code}");
            
            // Get string manager
            $manager = CGT_String_Manager::get_instance();
            
            // Export translations from database to PO format
            $po_content = $manager->export_to_po($language_code, $text_domain);
            
            if (empty($po_content)) {
                wp_send_json_error('No translations found for the specified text domain and language');
            }
            
            // Determine theme directory and language file paths
            $theme_dir = get_stylesheet_directory();
            $languages_dir = $theme_dir . '/languages';
            
            // Create languages directory if it doesn't exist
            if (!is_dir($languages_dir)) {
                wp_mkdir_p($languages_dir);
                cgt_log("Created languages directory: {$languages_dir}");
            }
            
            // Convert language code to WordPress locale format (es -> es_ES)
            $wp_locale = $this->convert_to_wp_locale($language_code);
            
            // File paths
            $po_file = $languages_dir . "/{$text_domain}-{$wp_locale}.po";
            $mo_file = $languages_dir . "/{$text_domain}-{$wp_locale}.mo";
            
            // Write PO file
            $po_written = file_put_contents($po_file, $po_content);
            if ($po_written === false) {
                wp_send_json_error("Failed to write PO file: {$po_file}");
            }
            
            cgt_log("PO file written: {$po_file}");
            
            // Generate MO file
            $mo_generated = $this->generate_mo_file($po_file, $mo_file);
            if (!$mo_generated) {
                wp_send_json_error("Failed to generate MO file: {$mo_file}");
            }
            
            cgt_log("MO file generated: {$mo_file}");
            
            // Count translations
            $translation_count = substr_count($po_content, 'msgid ') - 1; // Subtract header
            
            wp_send_json_success([
                'message' => "Successfully synced {$translation_count} translations to theme files",
                'po_file' => $po_file,
                'mo_file' => $mo_file,
                'translation_count' => $translation_count,
                'text_domain' => $text_domain,
                'language' => $language_code
            ]);
            
        } catch (Exception $e) {
            cgt_log("Sync to theme files error: " . $e->getMessage());
            wp_send_json_error('Sync failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Convert language code to WordPress locale format
     */
    private function convert_to_wp_locale($language_code) {
        $locale_map = [
            'es' => 'es_ES',
            'fr' => 'fr_FR', 
            'de' => 'de_DE',
            'it' => 'it_IT',
            'pt' => 'pt_PT',
            'ru' => 'ru_RU',
            'ja' => 'ja_JP',
            'zh' => 'zh_CN'
        ];
        
        return isset($locale_map[$language_code]) ? $locale_map[$language_code] : $language_code . '_' . strtoupper($language_code);
    }
    
    /**
     * Generate MO file from PO file
     */
    private function generate_mo_file($po_file, $mo_file) {
        // Try using msgfmt first (most reliable)
        $msgfmt_available = false;
        exec('which msgfmt 2>/dev/null', $output, $return_var);
        if ($return_var === 0) {
            $command = "msgfmt -o " . escapeshellarg($mo_file) . " " . escapeshellarg($po_file) . " 2>/dev/null";
            exec($command, $output, $return_var);
            
            if ($return_var === 0 && file_exists($mo_file)) {
                cgt_log("MO file generated using msgfmt");
                return true;
            }
        }
        
        // Fallback: Manual MO generation (basic implementation)
        cgt_log("msgfmt not available, using manual MO generation");
        
        try {
            $po_content = file_get_contents($po_file);
            $translations = $this->parse_po_content($po_content);
            
            if (empty($translations)) {
                cgt_log("No translations parsed from PO file");
                return false;
            }
            
            $mo_content = $this->create_mo_content($translations);
            
            $mo_written = file_put_contents($mo_file, $mo_content);
            
            if ($mo_written !== false) {
                cgt_log("MO file generated manually with " . count($translations) . " translations");
                return true;
            }
            
        } catch (Exception $e) {
            cgt_log("Manual MO generation failed: " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * Parse PO file content to extract translations
     */
    private function parse_po_content($po_content) {
        $translations = [];
        $lines = explode("\n", $po_content);
        
        $current_msgid = '';
        $current_msgstr = '';
        $in_msgid = false;
        $in_msgstr = false;
        
        foreach ($lines as $line) {
            $line = trim($line);
            
            if (empty($line) || $line[0] === '#') {
                // Empty line or comment - finalize current translation
                if (!empty($current_msgid) && !empty($current_msgstr)) {
                    $translations[$current_msgid] = $current_msgstr;
                }
                $current_msgid = '';
                $current_msgstr = '';
                $in_msgid = false;
                $in_msgstr = false;
                continue;
            }
            
            if (strpos($line, 'msgid "') === 0) {
                $current_msgid = $this->extract_quoted_string($line);
                $in_msgid = true;
                $in_msgstr = false;
            } elseif (strpos($line, 'msgstr "') === 0) {
                $current_msgstr = $this->extract_quoted_string($line);
                $in_msgid = false;
                $in_msgstr = true;
            } elseif ($line[0] === '"' && ($in_msgid || $in_msgstr)) {
                // Continue multiline string
                if ($in_msgid) {
                    $current_msgid .= $this->extract_quoted_string($line);
                } elseif ($in_msgstr) {
                    $current_msgstr .= $this->extract_quoted_string($line);
                }
            }
        }
        
        // Don't forget the last translation
        if (!empty($current_msgid) && !empty($current_msgstr)) {
            $translations[$current_msgid] = $current_msgstr;
        }
        
        // Remove empty msgid (header)
        unset($translations['']);
        
        return $translations;
    }
    
    /**
     * Extract quoted string from PO line
     */
    private function extract_quoted_string($line) {
        if (preg_match('/"(.*)"/', $line, $matches)) {
            return stripcslashes($matches[1]);
        }
        return '';
    }
    
    /**
     * Create MO file content from translations array
     */
    private function create_mo_content($translations) {
        $count = count($translations);
        
        // MO file header
        $mo_content = pack('V', 0x950412de); // Magic number
        $mo_content .= pack('V', 0); // Version
        $mo_content .= pack('V', $count); // Number of strings
        $mo_content .= pack('V', 28); // Offset of original strings table
        $mo_content .= pack('V', 28 + 8 * $count); // Offset of translation strings table
        $mo_content .= pack('V', 0); // Size of hashing table
        $mo_content .= pack('V', 0); // Offset of hashing table
        
        // Build string tables
        $originals = '';
        $translations_str = '';
        $original_offsets = [];
        $translation_offsets = [];
        
        $current_offset = 0;
        foreach ($translations as $original => $translation) {
            $original_offsets[] = [strlen($original), $current_offset];
            $originals .= $original . "\0";
            $current_offset += strlen($original) + 1;
        }
        
        $current_offset = 0;
        foreach ($translations as $original => $translation) {
            $translation_offsets[] = [strlen($translation), $current_offset];
            $translations_str .= $translation . "\0";
            $current_offset += strlen($translation) + 1;
        }
        
        // Calculate string data offset
        $strings_offset = 28 + 16 * $count;
        
        // Add offset tables
        $original_table_offset = $strings_offset;
        foreach ($original_offsets as $offset) {
            $mo_content .= pack('V', $offset[0]); // Length
            $mo_content .= pack('V', $original_table_offset + $offset[1]); // Offset
        }
        
        $translation_table_offset = $original_table_offset + strlen($originals);
        foreach ($translation_offsets as $offset) {
            $mo_content .= pack('V', $offset[0]); // Length  
            $mo_content .= pack('V', $translation_table_offset + $offset[1]); // Offset
        }
        
        // Add string data
        $mo_content .= $originals;
        $mo_content .= $translations_str;
        
        return $mo_content;
    }
    
    /**
     * Check if two language codes represent the same language
     * Handles variations like es/es_ES, en/en_US, etc.
     */
    private function language_codes_match($code1, $code2) {
        // If codes are identical, they match
        if ($code1 === $code2) {
            return true;
        }
        
        // Extract base language codes (everything before underscore or hyphen)
        $base1 = strtolower(preg_replace('/[_-].*$/', '', $code1));
        $base2 = strtolower(preg_replace('/[_-].*$/', '', $code2));
        
        // Check if base languages match
        return $base1 === $base2;
    }
    
    // ===== INTERNAL LINKS HANDLERS =====
    
    /**
     * Handle internal links scanning AJAX request
     */
    public function handle_scan_internal_links() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_ids = isset($_POST['post_ids']) ? array_map('intval', (array) $_POST['post_ids']) : array();

        if (empty($post_ids)) {
            wp_send_json_error('No posts selected for scanning.');
        }

        cgt_log("Starting internal links scanning for " . count($post_ids) . " posts: " . implode(', ', $post_ids));

        try {
            $link_manager = CGT_Link_Manager::get_instance();
            $results = $link_manager->process_selected_pages($post_ids);
            
            // Generate summary statistics
            $summary = $link_manager->get_scanning_statistics($results);
            
            // Store scan results in post meta for each scanned post
            foreach ($results as $result) {
                if (!isset($result['error']) && isset($result['post_id'])) {
                    $scan_data = array(
                        'last_scan_date' => current_time('mysql'),
                        'total_links' => $result['total_links'],
                        'replaceable_links' => $result['replaceable_links'],
                        'status' => 'scanned'
                    );
                    update_post_meta($result['post_id'], '_cgt_link_scan_data', $scan_data);
                    cgt_log("Stored scan data for post {$result['post_id']}: {$result['total_links']} total, {$result['replaceable_links']} replaceable");
                }
            }
            
            cgt_log("Internal links scanning completed: " . $summary['total_links'] . " total links, " . $summary['replaceable_links'] . " replaceable");

            wp_send_json_success(array(
                'results' => $results,
                'summary' => $summary,
                'message' => sprintf(
                    'Scanned %d posts. Found %d links, %d can be replaced.',
                    $summary['total_posts'],
                    $summary['total_links'],
                    $summary['replaceable_links']
                )
            ));

        } catch (Exception $e) {
            cgt_log("Internal links scanning error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Scanning failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle link changes preview AJAX request
     */
    public function handle_preview_link_changes() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

        if (!$post_id) {
            wp_send_json_error('Missing post ID.');
        }

        try {
            $link_manager = CGT_Link_Manager::get_instance();
            $preview = $link_manager->get_link_replacement_preview($post_id);

            if (isset($preview['error'])) {
                wp_send_json_error($preview['error']);
            }

            wp_send_json_success($preview);

        } catch (Exception $e) {
            cgt_log("Link preview error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Preview failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle applying link changes AJAX request
     */
    public function handle_apply_link_changes() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Sanitize and validate POST data
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $replacements = isset($_POST['replacements']) ? $_POST['replacements'] : array();

        if (!$post_id) {
            wp_send_json_error('Missing post ID.');
        }

        if (empty($replacements)) {
            wp_send_json_error('No replacements selected.');
        }

        try {
            $link_manager = CGT_Link_Manager::get_instance();
            
            // Validate and sanitize replacements
            $validated_replacements = $link_manager->validate_replacements($replacements);
            
            if (empty($validated_replacements)) {
                wp_send_json_error('No valid replacements provided.');
            }

            $result = $link_manager->apply_link_replacements($post_id, $validated_replacements);

            if (isset($result['error'])) {
                wp_send_json_error($result['error']);
            }

            // Update scan data to reflect replacement
            $scan_data = get_post_meta($post_id, '_cgt_link_scan_data', true);
            if (!$scan_data) {
                $scan_data = array();
            }
            
            $scan_data['last_replacement_date'] = current_time('mysql');
            $scan_data['links_replaced'] = $result['total_replacements'];
            $scan_data['status'] = 'replaced';
            
            update_post_meta($post_id, '_cgt_link_scan_data', $scan_data);
            cgt_log("Stored replacement data for post {$post_id}: {$result['total_replacements']} links replaced");

            cgt_log("Applied " . $result['total_replacements'] . " link replacements to post {$post_id}");

            wp_send_json_success(array(
                'result' => $result,
                'message' => sprintf(
                    'Applied %d link replacements successfully.',
                    $result['total_replacements']
                )
            ));

        } catch (Exception $e) {
            cgt_log("Apply link changes error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Apply changes failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle exporting link report AJAX request
     */
    public function handle_export_link_report() {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // Get scan results from POST data
        $results = isset($_POST['results']) ? $_POST['results'] : array();

        if (empty($results)) {
            wp_send_json_error('No scan results to export.');
        }

        try {
            $link_manager = CGT_Link_Manager::get_instance();
            $csv_content = $link_manager->generate_csv_report($results);

            // Generate filename with timestamp
            $timestamp = date('Y-m-d_H-i-s');
            $filename = "internal-links-report_{$timestamp}.csv";

            // Return CSV content and filename
            wp_send_json_success(array(
                'csv_content' => $csv_content,
                'filename' => $filename,
                'message' => 'Report generated successfully.'
            ));

        } catch (Exception $e) {
            cgt_log("Export link report error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Export failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle menu translation scanning
     */
    public function handle_scan_menu_translations() {
        try {
            // Verify nonce
            if (!wp_verify_nonce($_POST['nonce'], 'cgt_menu_translate_nonce')) {
                wp_send_json_error('Invalid security token.');
                return;
            }

            // Check permissions
            if (!current_user_can('edit_theme_options')) {
                wp_send_json_error('Insufficient permissions.');
                return;
            }

            // Get menu IDs to scan
            $menu_ids = isset($_POST['menu_ids']) ? array_map('intval', $_POST['menu_ids']) : array();
            
            if (empty($menu_ids)) {
                wp_send_json_error('No menus selected.');
                return;
            }

            $menu_scanner = CGT_Menu_Scanner::get_instance();
            $results = array();
            $summary = array();

            // Scan each menu
            foreach ($menu_ids as $menu_id) {
                $scan_result = $menu_scanner->scan_menu_for_translations($menu_id);
                $results[] = $scan_result;
            }

            // Generate summary
            $summary = $menu_scanner->generate_scan_summary($results);

            cgt_log("Scanned " . count($menu_ids) . " menus for translations");

            wp_send_json_success(array(
                'results' => $results,
                'summary' => $summary,
                'message' => 'Menu scanning completed successfully.'
            ));

        } catch (Exception $e) {
            cgt_log("Menu scanning error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Menu scanning failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle creating translated menu
     */
    public function handle_create_translated_menu() {
        try {
            // Verify nonce
            if (!wp_verify_nonce($_POST['nonce'], 'cgt_menu_translate_nonce')) {
                wp_send_json_error('Invalid security token.');
                return;
            }

            // Check permissions
            if (!current_user_can('edit_theme_options')) {
                wp_send_json_error('Insufficient permissions.');
                return;
            }

            // Get parameters
            $original_menu_id = isset($_POST['menu_id']) ? intval($_POST['menu_id']) : 0;
            $target_language = isset($_POST['target_language']) ? sanitize_text_field($_POST['target_language']) : '';
            $custom_menu_name = isset($_POST['custom_menu_name']) ? sanitize_text_field($_POST['custom_menu_name']) : '';

            if (!$original_menu_id || !$target_language) {
                wp_send_json_error('Missing required parameters.');
                return;
            }

            $menu_manager = CGT_Menu_Manager::get_instance();
            $result = $menu_manager->create_translated_menu($original_menu_id, $target_language, $custom_menu_name);

            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result['error']);
            }

        } catch (Exception $e) {
            cgt_log("Create translated menu error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Menu creation failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle deleting translated menu
     */
    public function handle_delete_translated_menu() {
        try {
            // Verify nonce
            if (!wp_verify_nonce($_POST['nonce'], 'cgt_menu_translate_nonce')) {
                wp_send_json_error('Invalid security token.');
                return;
            }

            // Check permissions
            if (!current_user_can('edit_theme_options')) {
                wp_send_json_error('Insufficient permissions.');
                return;
            }

            // Get menu ID
            $menu_id = isset($_POST['menu_id']) ? intval($_POST['menu_id']) : 0;

            if (!$menu_id) {
                wp_send_json_error('Menu ID required.');
                return;
            }

            $menu_manager = CGT_Menu_Manager::get_instance();
            $result = $menu_manager->delete_translated_menu($menu_id);

            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result['error']);
            }

        } catch (Exception $e) {
            cgt_log("Delete translated menu error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Menu deletion failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle getting menu translation status
     */
    public function handle_get_menu_translation_status() {
        try {
            // Verify nonce
            if (!wp_verify_nonce($_POST['nonce'], 'cgt_menu_translate_nonce')) {
                wp_send_json_error('Invalid security token.');
                return;
            }

            // Check permissions
            if (!current_user_can('edit_theme_options')) {
                wp_send_json_error('Insufficient permissions.');
                return;
            }

            // Get menu ID
            $menu_id = isset($_POST['menu_id']) ? intval($_POST['menu_id']) : 0;

            if (!$menu_id) {
                wp_send_json_error('Menu ID required.');
                return;
            }

            $menu_manager = CGT_Menu_Manager::get_instance();
            $available_languages = $menu_manager->get_available_languages();
            $translation_status = array();

            // Check translation status for each language
            foreach ($available_languages as $language) {
                if ($language === 'en') continue; // Skip default language
                
                $translated_menu_id = $menu_manager->get_translated_menu_id($menu_id, $language);
                $translation_status[$language] = array(
                    'exists' => $translated_menu_id !== null,
                    'menu_id' => $translated_menu_id,
                    'menu_name' => $translated_menu_id ? wp_get_nav_menu_object($translated_menu_id)->name : null
                );
            }

            wp_send_json_success(array(
                'translation_status' => $translation_status,
                'available_languages' => $available_languages
            ));

        } catch (Exception $e) {
            cgt_log("Get menu translation status error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Failed to get translation status: ' . $e->getMessage());
        }
    }

    /**
     * Handle assigning menu to language
     */
    public function handle_assign_menu_to_language() {
        try {
            // Verify nonce
            if (!wp_verify_nonce($_POST['nonce'], 'cgt_menu_translate_nonce')) {
                wp_send_json_error('Invalid security token.');
                return;
            }

            // Check permissions
            if (!current_user_can('edit_theme_options')) {
                wp_send_json_error('Insufficient permissions.');
                return;
            }

            // Get parameters
            $location = isset($_POST['location']) ? sanitize_text_field($_POST['location']) : '';
            $menu_id = isset($_POST['menu_id']) ? intval($_POST['menu_id']) : 0;
            $language_code = isset($_POST['language_code']) ? sanitize_text_field($_POST['language_code']) : '';

            if (!$location || !$menu_id || !$language_code) {
                wp_send_json_error('Missing required parameters.');
                return;
            }

            $menu_manager = CGT_Menu_Manager::get_instance();
            $success = $menu_manager->assign_menu_to_language($location, $menu_id, $language_code);

            if ($success) {
                wp_send_json_success(array(
                    'message' => 'Menu assigned to language successfully.'
                ));
            } else {
                wp_send_json_error('Failed to assign menu to language.');
            }

        } catch (Exception $e) {
            cgt_log("Assign menu to language error: " . $e->getMessage(), 'ERROR');
            wp_send_json_error('Assignment failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle scan permalink AJAX request
     * Scans a post's custom permalink to check if it needs a trailing slash and optionally language prefix
     */
    public function handle_scan_permalink() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_fix_permalinks_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        
        // Get post ID
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error('Invalid post ID.');
        }
        
        // Get option to check language prefix
        $check_language_prefix = isset($_POST['check_language_prefix']) && $_POST['check_language_prefix'] === '1';
        
        // Get the current custom permalink
        $custom_permalink = get_post_meta($post_id, '_custom_permalink', true);
        if (empty($custom_permalink)) {
            $custom_permalink = get_post_meta($post_id, 'custom_permalink', true);
        }
        
        if (empty($custom_permalink)) {
            wp_send_json_error('No custom permalink found for this post.');
        }
        
        // Get post language
        $post_language = get_post_meta($post_id, '_cgt_current_language', true);
        if (empty($post_language) && function_exists('pll_get_post_language')) {
            $post_language = pll_get_post_language($post_id);
        }
        
        $issues = array();
        $suggested_permalink = $custom_permalink;
        
        // Check if it needs a trailing slash
        if (substr($custom_permalink, -1) !== '/') {
            $issues[] = 'missing_trailing_slash';
            $suggested_permalink = trailingslashit($suggested_permalink);
        }
        
        // Check if language prefix is missing (ONLY if option is enabled)
        if ($check_language_prefix && !empty($post_language) && $post_language !== 'en') {
            // Remove trailing slash for language prefix check
            $permalink_without_slash = rtrim($custom_permalink, '/');
            
            // Check if permalink starts with language code
            if (strpos($permalink_without_slash, $post_language . '/') !== 0) {
                $issues[] = 'missing_language_prefix';
                
                // Remove language prefix if it exists somewhere else in the path
                $suggested_permalink = preg_replace('#^' . preg_quote($post_language, '#') . '/#', '', rtrim($suggested_permalink, '/'));
                
                // Add language prefix at the beginning
                $suggested_permalink = $post_language . '/' . ltrim($suggested_permalink, '/');
                
                // Ensure trailing slash
                $suggested_permalink = trailingslashit($suggested_permalink);
            }
        }
        
        $needs_fix = count($issues) > 0;
        
        // Log the scan
        if (function_exists('cgt_log')) {
            $issues_text = empty($issues) ? 'NONE' : implode(', ', $issues);
            $prefix_check = $check_language_prefix ? 'ENABLED' : 'DISABLED';
            cgt_log("Scanned permalink for post {$post_id} (lang: {$post_language}, prefix check: {$prefix_check}): {$custom_permalink}, Issues: {$issues_text}");
        }
        
        wp_send_json_success(array(
            'post_id' => $post_id,
            'current_permalink' => $custom_permalink,
            'needs_fix' => $needs_fix,
            'issues' => $issues,
            'language' => $post_language,
            'suggested_permalink' => $suggested_permalink
        ));
    }
    
    /**
     * Handle fix permalink AJAX request
     * Fixes a post's custom permalink by adding a trailing slash and optionally language prefix
     */
    public function handle_fix_permalink() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_fix_permalinks_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        
        // Get post ID
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error('Invalid post ID.');
        }
        
        // Get option to check language prefix
        $check_language_prefix = isset($_POST['check_language_prefix']) && $_POST['check_language_prefix'] === '1';
        
        // Get the current custom permalink
        $meta_field = '_custom_permalink';
        $custom_permalink = get_post_meta($post_id, $meta_field, true);
        
        if (empty($custom_permalink)) {
            $meta_field = 'custom_permalink';
            $custom_permalink = get_post_meta($post_id, $meta_field, true);
        }
        
        if (empty($custom_permalink)) {
            wp_send_json_error('No custom permalink found for this post.');
        }
        
        // Get post language
        $post_language = get_post_meta($post_id, '_cgt_current_language', true);
        if (empty($post_language) && function_exists('pll_get_post_language')) {
            $post_language = pll_get_post_language($post_id);
        }
        
        $new_permalink = $custom_permalink;
        $issues_fixed = array();
        
        // Fix trailing slash if missing
        if (substr($new_permalink, -1) !== '/') {
            $new_permalink = trailingslashit($new_permalink);
            $issues_fixed[] = 'trailing_slash';
        }
        
        // Fix language prefix if missing (ONLY if option is enabled)
        if ($check_language_prefix && !empty($post_language) && $post_language !== 'en') {
            $permalink_without_slash = rtrim($custom_permalink, '/');
            
            // Check if permalink starts with language code
            if (strpos($permalink_without_slash, $post_language . '/') !== 0) {
                // Remove language prefix if it exists somewhere else in the path
                $new_permalink = preg_replace('#^' . preg_quote($post_language, '#') . '/#', '', rtrim($new_permalink, '/'));
                
                // Add language prefix at the beginning
                $new_permalink = $post_language . '/' . ltrim($new_permalink, '/');
                
                // Ensure trailing slash
                $new_permalink = trailingslashit($new_permalink);
                
                $issues_fixed[] = 'language_prefix';
            }
        }
        
        // Check if any changes were made
        if ($new_permalink === $custom_permalink) {
            wp_send_json_error('Permalink is already correct.');
        }
        
        // Update the custom permalink
        $updated = update_post_meta($post_id, $meta_field, $new_permalink);
        
        if ($updated === false) {
            // Check if value was already the same
            $existing_value = get_post_meta($post_id, $meta_field, true);
            if ($existing_value !== $new_permalink) {
                if (function_exists('cgt_log')) {
                    cgt_log("Failed to update permalink for post {$post_id} from '{$custom_permalink}' to '{$new_permalink}'", 'ERROR');
                }
                wp_send_json_error('Failed to update permalink.');
            }
        }
        
        // Log the fix
        if (function_exists('cgt_log')) {
            $issues_text = implode(' + ', $issues_fixed);
            $prefix_check = $check_language_prefix ? 'ENABLED' : 'DISABLED';
            cgt_log("Fixed permalink for post {$post_id} (lang: {$post_language}, prefix check: {$prefix_check}): '{$custom_permalink}' → '{$new_permalink}' [Fixed: {$issues_text}]", 'SUCCESS');
        }
        
        wp_send_json_success(array(
            'post_id' => $post_id,
            'old_permalink' => $custom_permalink,
            'new_permalink' => $new_permalink,
            'meta_field' => $meta_field,
            'language' => $post_language,
            'issues_fixed' => $issues_fixed
        ));
    }
    
    /**
     * Handle batch scan permalink AJAX request
     * Scans multiple posts' custom permalinks at once
     */
    public function handle_scan_permalink_batch() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_fix_permalinks_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        
        // Get post IDs
        $post_ids = isset($_POST['post_ids']) ? $_POST['post_ids'] : array();
        if (!is_array($post_ids) || empty($post_ids)) {
            wp_send_json_error('Invalid post IDs.');
        }
        
        // Get option to check language prefix
        $check_language_prefix = isset($_POST['check_language_prefix']) && $_POST['check_language_prefix'] === '1';
        
        $results = array();
        
        // Process each post
        foreach ($post_ids as $post_id) {
            $post_id = intval($post_id);
            if (!$post_id) {
                $results[] = array(
                    'post_id' => $post_id,
                    'success' => false,
                    'message' => 'Invalid post ID'
                );
                continue;
            }
            
            // Get the current custom permalink
            $custom_permalink = get_post_meta($post_id, '_custom_permalink', true);
            if (empty($custom_permalink)) {
                $custom_permalink = get_post_meta($post_id, 'custom_permalink', true);
            }
            
            if (empty($custom_permalink)) {
                $results[] = array(
                    'post_id' => $post_id,
                    'success' => false,
                    'message' => 'No custom permalink found'
                );
                continue;
            }
            
            // Get post language
            $post_language = get_post_meta($post_id, '_cgt_current_language', true);
            if (empty($post_language) && function_exists('pll_get_post_language')) {
                $post_language = pll_get_post_language($post_id);
            }
            
            $issues = array();
            $suggested_permalink = $custom_permalink;
            
            // Check if it needs a trailing slash
            if (substr($custom_permalink, -1) !== '/') {
                $issues[] = 'missing_trailing_slash';
                $suggested_permalink = trailingslashit($suggested_permalink);
            }
            
            // Check if language prefix is missing (ONLY if option is enabled)
            if ($check_language_prefix && !empty($post_language) && $post_language !== 'en') {
                $permalink_without_slash = rtrim($custom_permalink, '/');
                
                if (strpos($permalink_without_slash, $post_language . '/') !== 0) {
                    $issues[] = 'missing_language_prefix';
                    
                    $suggested_permalink = preg_replace('#^' . preg_quote($post_language, '#') . '/#', '', rtrim($suggested_permalink, '/'));
                    $suggested_permalink = $post_language . '/' . ltrim($suggested_permalink, '/');
                    $suggested_permalink = trailingslashit($suggested_permalink);
                }
            }
            
            $needs_fix = count($issues) > 0;
            
            $results[] = array(
                'post_id' => $post_id,
                'success' => true,
                'data' => array(
                    'post_id' => $post_id,
                    'current_permalink' => $custom_permalink,
                    'needs_fix' => $needs_fix,
                    'issues' => $issues,
                    'language' => $post_language,
                    'suggested_permalink' => $suggested_permalink
                )
            );
        }
        
        // Log the batch scan
        if (function_exists('cgt_log')) {
            $prefix_check = $check_language_prefix ? 'ENABLED' : 'DISABLED';
            cgt_log("Batch scanned " . count($post_ids) . " permalinks (prefix check: {$prefix_check})");
        }
        
        wp_send_json_success(array(
            'results' => $results,
            'total' => count($post_ids),
            'processed' => count($results)
        ));
    }
    
    /**
     * Handle batch fix permalink AJAX request
     * Fixes multiple posts' custom permalinks at once
     */
    public function handle_fix_permalink_batch() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_fix_permalinks_nonce')) {
            wp_send_json_error('Invalid nonce.');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        
        // Get post IDs
        $post_ids = isset($_POST['post_ids']) ? $_POST['post_ids'] : array();
        if (!is_array($post_ids) || empty($post_ids)) {
            wp_send_json_error('Invalid post IDs.');
        }
        
        // Get option to check language prefix
        $check_language_prefix = isset($_POST['check_language_prefix']) && $_POST['check_language_prefix'] === '1';
        
        $results = array();
        
        // Process each post
        foreach ($post_ids as $post_id) {
            $post_id = intval($post_id);
            if (!$post_id) {
                $results[] = array(
                    'post_id' => $post_id,
                    'success' => false,
                    'message' => 'Invalid post ID'
                );
                continue;
            }
            
            // Get the current custom permalink
            $meta_field = '_custom_permalink';
            $custom_permalink = get_post_meta($post_id, $meta_field, true);
            
            if (empty($custom_permalink)) {
                $meta_field = 'custom_permalink';
                $custom_permalink = get_post_meta($post_id, $meta_field, true);
            }
            
            if (empty($custom_permalink)) {
                $results[] = array(
                    'post_id' => $post_id,
                    'success' => false,
                    'message' => 'No custom permalink found'
                );
                continue;
            }
            
            // Get post language
            $post_language = get_post_meta($post_id, '_cgt_current_language', true);
            if (empty($post_language) && function_exists('pll_get_post_language')) {
                $post_language = pll_get_post_language($post_id);
            }
            
            $new_permalink = $custom_permalink;
            $issues_fixed = array();
            
            // Fix trailing slash if missing
            if (substr($new_permalink, -1) !== '/') {
                $new_permalink = trailingslashit($new_permalink);
                $issues_fixed[] = 'trailing_slash';
            }
            
            // Fix language prefix if missing (ONLY if option is enabled)
            if ($check_language_prefix && !empty($post_language) && $post_language !== 'en') {
                $permalink_without_slash = rtrim($custom_permalink, '/');
                
                if (strpos($permalink_without_slash, $post_language . '/') !== 0) {
                    $new_permalink = preg_replace('#^' . preg_quote($post_language, '#') . '/#', '', rtrim($new_permalink, '/'));
                    $new_permalink = $post_language . '/' . ltrim($new_permalink, '/');
                    $new_permalink = trailingslashit($new_permalink);
                    
                    $issues_fixed[] = 'language_prefix';
                }
            }
            
            // Check if any changes were made
            if ($new_permalink === $custom_permalink) {
                $results[] = array(
                    'post_id' => $post_id,
                    'success' => false,
                    'message' => 'Permalink is already correct'
                );
                continue;
            }
            
            // Update the custom permalink
            $updated = update_post_meta($post_id, $meta_field, $new_permalink);
            
            if ($updated === false) {
                $existing_value = get_post_meta($post_id, $meta_field, true);
                if ($existing_value !== $new_permalink) {
                    $results[] = array(
                        'post_id' => $post_id,
                        'success' => false,
                        'message' => 'Failed to update permalink'
                    );
                    continue;
                }
            }
            
            $results[] = array(
                'post_id' => $post_id,
                'success' => true,
                'data' => array(
                    'post_id' => $post_id,
                    'old_permalink' => $custom_permalink,
                    'new_permalink' => $new_permalink,
                    'meta_field' => $meta_field,
                    'language' => $post_language,
                    'issues_fixed' => $issues_fixed
                )
            );
        }
        
        // Log the batch fix
        if (function_exists('cgt_log')) {
            $success_count = count(array_filter($results, function($r) { return $r['success']; }));
            $prefix_check = $check_language_prefix ? 'ENABLED' : 'DISABLED';
            cgt_log("Batch fixed {$success_count} of " . count($post_ids) . " permalinks (prefix check: {$prefix_check})", 'SUCCESS');
        }
        
        wp_send_json_success(array(
            'results' => $results,
            'total' => count($post_ids),
            'processed' => count($results)
        ));
    }
    
    /**
     * Extract JSON from AI response (handles cases where JSON is wrapped in markdown or text)
     * 
     * @param string $response The AI response
     * @return array|null The parsed JSON array or null if parsing failed
     */
    private function extract_json_from_response($response) {
        // First, try direct JSON decode
        $decoded = json_decode($response, true);
        if ($decoded !== null && json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }
        
        // Try to extract JSON from markdown code blocks (```json ... ```)
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $response, $matches)) {
            $decoded = json_decode($matches[1], true);
            if ($decoded !== null && json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        
        // Try to find JSON object directly in the text (look for { ... })
        if (preg_match('/(\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\})/s', $response, $matches)) {
            $decoded = json_decode($matches[1], true);
            if ($decoded !== null && json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        
        // Try to clean common issues
        $cleaned = trim($response);
        $cleaned = preg_replace('/^[^{]*/', '', $cleaned); // Remove text before first {
        $cleaned = preg_replace('/[^}]*$/', '', $cleaned); // Remove text after last }
        
        $decoded = json_decode($cleaned, true);
        if ($decoded !== null && json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }
        
        // Log the failure for debugging
        cgt_log("Failed to extract JSON from response. JSON error: " . json_last_error_msg(), 'ERROR');
        cgt_log("Response preview: " . substr($response, 0, 500), 'DEBUG');
        
        return null;
    }

    // Test translation methods moved to CGT_Test_Translation class

    /**
     * Handle getting post content for JavaScript-based translation
     */
    public function handle_get_post_content_for_translation() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce') || !current_user_can('edit_posts')) {
            wp_send_json_error('Security check failed');
        }

        $post_id = intval($_POST['post_id']);
        if (empty($post_id)) {
            wp_send_json_error('Invalid post ID');
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
        }

        cgt_log("Getting content for JavaScript translation - Post ID: {$post_id}");

        wp_send_json_success(array(
            'content' => $post->post_content,
            'title' => $post->post_title,
            'message' => 'Content retrieved successfully'
        ));
    }

    /**
     * Handle content analysis for JavaScript-based translation
     */
    public function handle_analyze_post_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce') || !current_user_can('edit_posts')) {
            wp_send_json_error('Security check failed');
        }

        $content = wp_kses_post($_POST['content']);
        if (empty($content)) {
            wp_send_json_error('No content provided');
        }

        cgt_log("Analyzing content for JavaScript translation - Content length: " . strlen($content));

        // Use the existing content analyzer
        $content_analyzer = CGT_Content_Analyzer::get_instance();
        $analysis = $content_analyzer->analyze_content($content);

        cgt_log("Content analysis completed: " . json_encode($analysis));

        wp_send_json_success($analysis);
    }

    /**
     * Handle saving translated content from JavaScript translation
     */
    public function handle_save_translated_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_translate_nonce') || !current_user_can('edit_posts')) {
            wp_send_json_error('Security check failed');
        }

        $post_id = intval($_POST['post_id']);
        
        // Use same sanitization approach as block translator to preserve iframes and HTML content
        // wp_kses_post() strips iframes, so we use wp_slash() like the block translator does
        $translated_content = wp_slash($_POST['translated_content']);
        
        $source_lang = sanitize_text_field($_POST['source_lang']);
        $target_lang = sanitize_text_field($_POST['target_lang']);

        if (empty($post_id) || empty($translated_content)) {
            wp_send_json_error('Missing required parameters');
        }

        cgt_log("Saving JavaScript-translated content - Post ID: {$post_id}, Source: {$source_lang}, Target: {$target_lang}");

        // Update the post content
        $update_result = wp_update_post(array(
            'ID' => $post_id,
            'post_content' => $translated_content
        ), true);

        if (is_wp_error($update_result)) {
            cgt_log("Failed to save translated content: " . $update_result->get_error_message(), 'ERROR');
            wp_send_json_error('Failed to save translated content: ' . $update_result->get_error_message());
        }

        cgt_log("Successfully saved JavaScript-translated content for post {$post_id}");

        wp_send_json_success(array(
            'message' => 'Translated content saved successfully'
        ));
    }

    /**
     * Handle clearing the bulk parent cache
     */
    public function handle_clear_bulk_parent_cache() {
        if (!wp_verify_nonce($_POST['nonce'], 'cgt_bulk_translate_nonce') || !current_user_can('edit_posts')) {
            wp_send_json_error('Security check failed');
        }

        // Get cache status before clearing
        $cache_status_before = self::get_bulk_parent_cache_status();
        
        // Clear the cache
        self::clear_bulk_parent_cache();
        
        // Get cache status after clearing  
        $cache_status_after = self::get_bulk_parent_cache_status();

        cgt_log("Bulk parent cache cleared via AJAX. Before: {$cache_status_before['cache_size']} entries, After: {$cache_status_after['cache_size']} entries");

        wp_send_json_success(array(
            'message' => 'Bulk parent cache cleared successfully',
            'before_size' => $cache_status_before['cache_size'],
            'after_size' => $cache_status_after['cache_size']
        ));
    }
}

CGT_AJAX_Handler::get_instance();
