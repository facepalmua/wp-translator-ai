<?php
/**
 * Debug script to check if hierarchical URL detection is working
 * Add this to wp-admin/admin.php?page=debug-hierarchy to test
 */

// Only run in WordPress admin and if user can manage options
if (!is_admin() || !current_user_can('manage_options')) {
    wp_die('Unauthorized');
}

echo "<h1>CGT Hierarchical URL Debug</h1>";

// Test the URL: areas-we-serve/rockledge-fl/truck-accident-lawyer/18-wheeler
$test_url = "areas-we-serve/rockledge-fl/truck-accident-lawyer/18-wheeler";
echo "<h2>Testing URL: {$test_url}</h2>";

// Test each segment
$segments = explode('/', $test_url);
echo "<h3>Path Segments Analysis:</h3>";

$current_path = '';
foreach ($segments as $index => $segment) {
    $current_path .= ($current_path ? '/' : '') . $segment;
    echo "<p><strong>Segment {$index}:</strong> '{$segment}' | <strong>Path:</strong> '{$current_path}'</p>";
    
    // Check if page exists for this path
    global $wpdb;
    $post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} pm 
         INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID 
         WHERE pm.meta_key IN ('_custom_permalink', 'custom_permalink')
         AND pm.meta_value = %s 
         AND p.post_status = 'publish'",
        $current_path
    ));
    
    if ($post_id) {
        $post = get_post($post_id);
        echo "<div style='margin-left: 20px; color: green;'>✅ Found page: <strong>{$post->post_title}</strong> (ID: {$post_id})</div>";
        
        // Check if translated
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        if ($translations) {
            echo "<div style='margin-left: 40px; color: blue;'>🌐 Has translations: " . implode(', ', (array)$translations) . "</div>";
        } else {
            echo "<div style='margin-left: 40px; color: orange;'>⚠️ No translations found</div>";
        }
    } else {
        echo "<div style='margin-left: 20px; color: red;'>❌ No page found for this path</div>";
    }
    echo "<br>";
}

echo "<h3>Function Availability Check:</h3>";
if (class_exists('CGT_Ajax_Handler')) {
    echo "<p>✅ CGT_Ajax_Handler class exists</p>";
    
    $ajax_handler = new CGT_Ajax_Handler();
    
    if (method_exists($ajax_handler, 'get_custom_permalink_parent_chain')) {
        echo "<p>✅ get_custom_permalink_parent_chain method exists</p>";
    } else {
        echo "<p>❌ get_custom_permalink_parent_chain method NOT found</p>";
    }
    
    if (method_exists($ajax_handler, 'find_page_by_custom_permalink')) {
        echo "<p>✅ find_page_by_custom_permalink method exists</p>";
    } else {
        echo "<p>❌ find_page_by_custom_permalink method NOT found</p>";
    }
} else {
    echo "<p>❌ CGT_Ajax_Handler class NOT found</p>";
}

// Check file modification times
$ajax_file = plugin_dir_path(__FILE__) . 'includes/class-cgt-ajax-handler.php';
$translate_file = plugin_dir_path(__FILE__) . 'includes/class-cgt-translate.php';

echo "<h3>File Modification Times:</h3>";
echo "<p>AJAX Handler: " . date('Y-m-d H:i:s', filemtime($ajax_file)) . "</p>";
echo "<p>Translate Class: " . date('Y-m-d H:i:s', filemtime($translate_file)) . "</p>";
echo "<p>Current Time: " . date('Y-m-d H:i:s') . "</p>";
?>