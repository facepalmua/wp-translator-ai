<?php
/**
 * Debug tool for testing content translation
 * 
 * This tool mimics the bulk translate workflow:
 * 1. Creates a copy of the original post
 * 2. Translates content and URL only
 * 3. Sets up translation meta fields
 * 4. Sets up Polylang relationships
 * 
 * Usage: http://your-site.com/?debug_translate=POST_ID&target_lang=es[&source_lang=en]
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main debug translation function
 * Creates a translation copy of the post (does NOT modify original)
 */
function cgt_debug_create_translation($original_post_id, $source_lang = 'en', $target_lang = 'es') {
    if (!current_user_can('manage_options')) {
        wp_die('You do not have sufficient permissions to access this page.');
    }
    
    $start_time = microtime(true);
    
    // Verify original post exists
    $original_post = get_post($original_post_id);
    if (!$original_post) {
        echo "<div class='error'>Error: Post with ID {$original_post_id} not found.</div>";
        return;
    }
    
    // Start output
    ?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>CGT Debug Translation Tool</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #e0e0e0; background-color: #1e1e1e; margin: 0; padding: 20px; }
            .container { max-width: 1200px; margin: 0 auto; background-color: #252526; border-radius: 8px; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2); overflow: hidden; }
            .header { background-color: #333; color: #fff; padding: 20px; border-bottom: 1px solid #444; }
            .header h1 { margin: 0; font-size: 2em; }
            .step { padding: 20px; border-bottom: 1px solid #3c3c3c; }
            .step:last-child { border-bottom: none; }
            .step-title { font-size: 1.3em; font-weight: bold; color: #4ec9b0; margin-bottom: 10px; }
            .info { margin: 10px 0; padding: 10px; background-color: #2d2d30; border-left: 4px solid #4ec9b0; }
            .success { color: #4CAF50; }
            .error { color: #f44336; }
            .warning { color: #ffeb3b; }
            .progress { color: #2196F3; }
            .meta { color: #888; font-size: 0.9em; }
            .label { font-weight: bold; color: #569cd6; }
            .value { color: #ce9178; }
            pre { background-color: #1a1a1a; color: #d4d4d4; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 0.9em; white-space: pre-wrap; word-break: break-all; max-height: 400px; overflow-y: auto; }
            .button { display: inline-block; padding: 10px 20px; background-color: #007acc; color: #fff; text-decoration: none; border-radius: 4px; transition: background-color 0.3s ease; margin: 5px; }
            .button:hover { background-color: #005f99; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>🚀 Clixsy Translate GPT - Debug Translation Tool</h1>
                <p>Creates a translation copy (does NOT modify original)</p>
            </div>
    <?php
    
    echo "<div class='step'>";
    echo "<div class='step-title'>📋 Original Post Information</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>Post ID:</span> <span class='value'>{$original_post_id}</span></div>";
    echo "<div><span class='label'>Title:</span> <span class='value'>" . esc_html($original_post->post_title) . "</span></div>";
    echo "<div><span class='label'>Post Type:</span> <span class='value'>" . esc_html($original_post->post_type) . "</span></div>";
    echo "<div><span class='label'>Post Status:</span> <span class='value'>" . esc_html($original_post->post_status) . "</span></div>";
    echo "<div><span class='label'>Source Language:</span> <span class='value'>{$source_lang}</span></div>";
    echo "<div><span class='label'>Target Language:</span> <span class='value'>{$target_lang}</span></div>";
    echo "<div><span class='label'>Original URL:</span> <span class='value'><a href='" . get_permalink($original_post_id) . "' target='_blank'>" . get_permalink($original_post_id) . "</a></span></div>";
    echo "</div>";
    echo "</div>";
    
    // STEP 1: Create post copy
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 1: Creating Translation Copy</div>";
    echo "<div class='meta'>Creating a duplicate post for translation...</div>";
    echo "</div>";
    flush();
    
    $step1_start = microtime(true);
    $new_post_id = cgt_debug_create_post_copy($original_post_id, $target_lang);
    $step1_duration = round(microtime(true) - $step1_start, 2);
    
    if (is_wp_error($new_post_id)) {
        echo "<div class='step'>";
        echo "<div class='error'>❌ Failed to create post copy: " . esc_html($new_post_id->get_error_message()) . "</div>";
        echo "</div>";
        echo "</div></body></html>";
        return;
    }
    
    echo "<div class='step'>";
    echo "<div class='success'>✅ Post copy created successfully!</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>New Post ID:</span> <span class='value'>{$new_post_id}</span></div>";
    echo "<div><span class='label'>Duration:</span> <span class='value'>{$step1_duration}s</span></div>";
    echo "<div><span class='label'>New Post URL:</span> <span class='value'><a href='" . get_permalink($new_post_id) . "' target='_blank'>" . get_permalink($new_post_id) . "</a></span></div>";
    echo "</div>";
    echo "</div>";
    
    // STEP 2: Translate Content
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 2: Translating Content</div>";
    echo "<div class='meta'>Calling CGT_Content_Translator::translate_post_content()...</div>";
    echo "</div>";
    flush();
    
    $step2_start = microtime(true);
    $content_translator = CGT_Content_Translator::get_instance();
    $translated_content = $content_translator->translate_post_content($new_post_id, $source_lang, $target_lang, true);
    $step2_duration = round(microtime(true) - $step2_start, 2);
    
    if (is_wp_error($translated_content)) {
        echo "<div class='step'>";
        echo "<div class='error'>❌ Content translation failed: " . esc_html($translated_content->get_error_message()) . "</div>";
        echo "</div>";
        echo "</div></body></html>";
        return;
    }
    
    echo "<div class='step'>";
    echo "<div class='success'>✅ Content translated successfully!</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>Original Content Length:</span> <span class='value'>" . strlen($original_post->post_content) . " characters</span></div>";
    echo "<div><span class='label'>Translated Content Length:</span> <span class='value'>" . strlen($translated_content) . " characters</span></div>";
    echo "<div><span class='label'>Duration:</span> <span class='value'>{$step2_duration}s</span></div>";
    echo "</div>";
    echo "<details style='margin-top: 10px;'>";
    echo "<summary style='cursor: pointer; color: #4ec9b0;'>Show Translated Content</summary>";
    echo "<pre>" . esc_html($translated_content) . "</pre>";
    echo "</details>";
    echo "</div>";
    
    // STEP 3: Update post content
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 3: Saving Translated Content</div>";
    echo "<div class='meta'>Calling CGT_Content_Translator::update_post_content()...</div>";
    echo "</div>";
    flush();
    
    $step3_start = microtime(true);
    $update_result = $content_translator->update_post_content($new_post_id, $translated_content);
    $step3_duration = round(microtime(true) - $step3_start, 2);
    
    if (is_wp_error($update_result)) {
        echo "<div class='step'>";
        echo "<div class='error'>❌ Failed to save content: " . esc_html($update_result->get_error_message()) . "</div>";
        echo "</div>";
        echo "</div></body></html>";
        return;
    }
    
    echo "<div class='step'>";
    echo "<div class='success'>✅ Content saved successfully!</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>Duration:</span> <span class='value'>{$step3_duration}s</span></div>";
    echo "</div>";
    echo "</div>";
    
    // STEP 4: Translate URL
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 4: Translating URL</div>";
    echo "<div class='meta'>Calling CGT_Translate::translate_url()...</div>";
    echo "</div>";
    flush();
    
    $step4_start = microtime(true);
    $translator = CGT_Translate::get_instance();
    $translated_url_result = $translator->translate_url($new_post_id, $source_lang, $target_lang);
    $step4_duration = round(microtime(true) - $step4_start, 2);
    
    if (is_wp_error($translated_url_result)) {
        echo "<div class='step'>";
        echo "<div class='warning'>⚠️ URL translation failed: " . esc_html($translated_url_result->get_error_message()) . "</div>";
        echo "<div class='meta'>Continuing without URL translation...</div>";
        echo "</div>";
    } else {
        echo "<div class='step'>";
        echo "<div class='success'>✅ URL translated successfully!</div>";
        echo "<div class='info'>";
        echo "<div><span class='label'>Duration:</span> <span class='value'>{$step4_duration}s</span></div>";
        echo "<div><span class='label'>New URL:</span> <span class='value'><a href='" . get_permalink($new_post_id) . "' target='_blank'>" . get_permalink($new_post_id) . "</a></span></div>";
        echo "</div>";
        echo "</div>";
    }
    
    // STEP 5: Publish post
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 5: Publishing Translation</div>";
    echo "<div class='meta'>Setting post status to 'publish'...</div>";
    echo "</div>";
    flush();
    
    $publish_result = wp_update_post(array(
        'ID' => $new_post_id,
        'post_status' => 'publish'
    ));
    
    if (is_wp_error($publish_result)) {
        echo "<div class='step'>";
        echo "<div class='warning'>⚠️ Failed to publish: " . esc_html($publish_result->get_error_message()) . "</div>";
        echo "</div>";
    } else {
        echo "<div class='step'>";
        echo "<div class='success'>✅ Translation published successfully!</div>";
        echo "</div>";
    }
    
    // STEP 6: Set translation meta fields
    echo "<div class='step'>";
    echo "<div class='step-title'>STEP 6: Setting Translation Meta Fields</div>";
    echo "<div class='meta'>Setting up translation metadata...</div>";
    echo "</div>";
    flush();
    
    update_post_meta($new_post_id, '_cgt_translated_page', true);
    update_post_meta($new_post_id, '_cgt_current_language', $target_lang);
    update_post_meta($new_post_id, '_cgt_original_language', $source_lang);
    update_post_meta($new_post_id, '_cgt_target_language', $target_lang);
    update_post_meta($new_post_id, '_cgt_original_post_id', $original_post_id);
    update_post_meta($new_post_id, '_cgt_alternative_url', get_permalink($original_post_id));
    
    // Update original post's translations list
    $existing_translations = get_post_meta($original_post_id, '_cgt_translations', true) ?: array();
    if (!in_array($new_post_id, $existing_translations)) {
        $existing_translations[] = $new_post_id;
        update_post_meta($original_post_id, '_cgt_translations', $existing_translations);
    }
    
    // Set original post meta if not set
    if (!get_post_meta($original_post_id, '_cgt_current_language', true)) {
        update_post_meta($original_post_id, '_cgt_current_language', $source_lang);
    }
    
    echo "<div class='step'>";
    echo "<div class='success'>✅ Translation meta fields set successfully!</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>_cgt_translated_page:</span> <span class='value'>true</span></div>";
    echo "<div><span class='label'>_cgt_current_language:</span> <span class='value'>{$target_lang}</span></div>";
    echo "<div><span class='label'>_cgt_original_post_id:</span> <span class='value'>{$original_post_id}</span></div>";
    echo "</div>";
    echo "</div>";
    
    // STEP 7: Setup Polylang integration
    if (function_exists('pll_set_post_language') && function_exists('pll_save_post_translations')) {
        echo "<div class='step'>";
        echo "<div class='step-title'>STEP 7: Setting Up Polylang Integration</div>";
        echo "</div>";
        flush();
        
        pll_set_post_language($new_post_id, $target_lang);
        pll_set_post_language($original_post_id, $source_lang);
        
        $translations_map = pll_get_post_translations($original_post_id);
        $translations_map[$target_lang] = $new_post_id;
        $translations_map[$source_lang] = $original_post_id;
        pll_save_post_translations($translations_map);
        
        echo "<div class='step'>";
        echo "<div class='success'>✅ Polylang integration configured!</div>";
        echo "</div>";
    } else {
        echo "<div class='step'>";
        echo "<div class='warning'>⚠️ Polylang not active - skipping integration</div>";
        echo "</div>";
    }
    
    // Summary
    $total_duration = round(microtime(true) - $start_time, 2);
    $post_type = get_post_type($new_post_id);
    $translated_url = admin_url("admin.php?page=cgt-bulk-translate&tab=translated&post_type_filter={$post_type}");
    
    echo "<div class='step'>";
    echo "<div class='step-title'>📊 Translation Summary</div>";
    echo "<div class='info'>";
    echo "<div><span class='label'>Original Post ID:</span> <span class='value'>{$original_post_id}</span></div>";
    echo "<div><span class='label'>Translation Post ID:</span> <span class='value'>{$new_post_id}</span></div>";
    echo "<div><span class='label'>Post Type:</span> <span class='value'>{$post_type}</span></div>";
    echo "<div><span class='label'>Language:</span> <span class='value'>{$source_lang} → {$target_lang}</span></div>";
    echo "<div><span class='label'>Total Duration:</span> <span class='value'>{$total_duration}s</span></div>";
    echo "<div><span class='label'>Status:</span> <span class='value success'>✅ Complete</span></div>";
    echo "</div>";
    echo "<div style='margin-top: 20px;'>";
    echo "<a href='" . get_permalink($new_post_id) . "' target='_blank' class='button'>🌐 View Translated Post</a>";
    echo "<a href='" . get_edit_post_link($new_post_id) . "' target='_blank' class='button'>✏️ Edit Translation</a>";
    echo "<a href='" . esc_url($translated_url) . "' class='button'>📋 View All Translated Posts</a>";
    echo "</div>";
    echo "</div>";
    
    // Show recent logs
    echo "<div class='step'>";
    echo "<div class='step-title'>📝 Recent CGT Logs</div>";
    echo "<pre>" . esc_html(cgt_get_recent_logs(100)) . "</pre>";
    echo "</div>";
    
    echo "</div></body></html>";
}

/**
 * Create a copy of a post for translation
 */
function cgt_debug_create_post_copy($original_post_id, $target_lang) {
    $original_post = get_post($original_post_id);
    if (!$original_post) {
        return new WP_Error('post_not_found', 'Original post not found');
    }
    
    cgt_log("DEBUG: Creating post copy for post {$original_post_id}");
    
    // Create new post with same data
    $new_post_data = array(
        'post_title'    => $original_post->post_title, // Will be kept as-is (no title translation)
        'post_content'  => $original_post->post_content, // Will be translated later
        'post_status'   => 'draft', // Start as draft
        'post_type'     => $original_post->post_type,
        'post_author'   => $original_post->post_author,
        'post_parent'   => $original_post->post_parent,
        'menu_order'    => $original_post->post_order,
        'comment_status'=> $original_post->comment_status,
        'ping_status'   => $original_post->ping_status,
    );
    
    $new_post_id = wp_insert_post($new_post_data);
    
    if (is_wp_error($new_post_id)) {
        return $new_post_id;
    }
    
    cgt_log("DEBUG: Created new post {$new_post_id}");
    
    // Copy featured image
    $thumbnail_id = get_post_thumbnail_id($original_post_id);
    if ($thumbnail_id) {
        set_post_thumbnail($new_post_id, $thumbnail_id);
        cgt_log("DEBUG: Copied featured image");
    }
    
    // Copy taxonomies (categories, tags, etc.)
    $taxonomies = get_object_taxonomies($original_post->post_type);
    foreach ($taxonomies as $taxonomy) {
        // Skip Polylang language taxonomies
        if (strpos($taxonomy, 'language') !== false || strpos($taxonomy, 'post_translations') !== false) {
            continue;
        }
        
        $terms = wp_get_object_terms($original_post_id, $taxonomy, array('fields' => 'ids'));
        if (!is_wp_error($terms) && !empty($terms)) {
            wp_set_object_terms($new_post_id, $terms, $taxonomy);
            cgt_log("DEBUG: Copied taxonomy '{$taxonomy}' terms");
        }
    }
    
    // Copy post meta (excluding CGT meta)
    $meta_fields = get_post_meta($original_post_id);
    foreach ($meta_fields as $meta_key => $meta_values) {
        // Skip internal and protected meta
        if (strpos($meta_key, '_cgt_') === 0 || strpos($meta_key, '_pll_') === 0) {
            continue;
        }
        
        foreach ($meta_values as $meta_value) {
            add_post_meta($new_post_id, $meta_key, maybe_unserialize($meta_value));
        }
    }
    
    cgt_log("DEBUG: Post copy creation complete");
    
    return $new_post_id;
}

/**
 * Get recent log entries
 */
function cgt_get_recent_logs($lines = 50) {
    $log_file = plugin_dir_path(__FILE__) . 'logs/cgt-translation.log';
    if (file_exists($log_file)) {
        $content = file_get_contents($log_file);
        $lines_array = explode("\n", $content);
        $recent_lines = array_slice($lines_array, -$lines);
        return implode("\n", $recent_lines);
    }
    return "No log file found.";
}

// Hook into WordPress init
add_action('init', function() {
    if (isset($_GET['debug_translate']) && !empty($_GET['debug_translate'])) {
        $post_id = absint($_GET['debug_translate']);
        $target_lang = isset($_GET['target_lang']) ? sanitize_text_field($_GET['target_lang']) : 'es';
        $source_lang = isset($_GET['source_lang']) ? sanitize_text_field($_GET['source_lang']) : 'en';
        
        // Ensure classes are loaded
        if (!class_exists('CGT_Content_Translator')) {
            require_once plugin_dir_path(__FILE__) . 'includes/translators/class-cgt-content-translator.php';
        }
        if (!class_exists('CGT_Translate')) {
            require_once plugin_dir_path(__FILE__) . 'includes/class-cgt-translate.php';
        }
        
        cgt_debug_create_translation($post_id, $source_lang, $target_lang);
        exit;
    }
});
