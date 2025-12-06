<?php
/*
Plugin Name: ChatGPT Translate
Description: Translation plugin for clixsy.
Version: 2.0.0
Author: bogdamn
Text Domain: cgt-translate
Domain Path: /languages
*/

if (!defined('ABSPATH')) {
    exit;
}

// Autoload classes
spl_autoload_register(function ($class) {
    if (strpos($class, 'CGT_') !== 0) {
        return;
    }

    $class_file = plugin_dir_path(__FILE__) . 'includes/class-' . strtolower(str_replace('_', '-', $class)) . '.php';
    if (file_exists($class_file)) {
        require_once $class_file;
        return;
    }

    // Check in translators subdirectory
    $translator_file = plugin_dir_path(__FILE__) . 'includes/translators/class-' . strtolower(str_replace('_', '-', $class)) . '.php';
    if (file_exists($translator_file)) {
        require_once $translator_file;
    }
});

// Load debug tools (only for development/testing)
// This allows URL-based debugging: ?translate=POST_ID&target_lang=es
require_once plugin_dir_path(__FILE__) . 'debug-content-translation.php';

// Early initialization for timeout manager
function cgt_early_init() {
    // Initialize timeout manager first to handle all timeout settings centrally
    $cgt_timeout_manager = CGT_Timeout_Manager::get_instance();
}

// Initialize the plugin
function cgt_init_plugin() {
    // Load textdomain first
    load_plugin_textdomain('cgt-translate', false, basename(dirname(__FILE__)) . '/languages');

    $cgt_settings = CGT_Settings::get_instance();
    $cgt_api = CGT_API::get_instance();
    $cgt_translate = CGT_Translate::get_instance();
    $cgt_ajax_handler = CGT_AJAX_Handler::get_instance();
    $cgt_admin = CGT_Admin::get_instance();
    $cgt_meta_tags = CGT_Meta_Tags::get_instance();
    $cgt_github_updater = CGT_GitHub_Updater::get_instance();

    // Initialize string translation components
    $cgt_string_scanner = CGT_String_Scanner::get_instance();
    $cgt_string_manager = CGT_String_Manager::get_instance();
    $cgt_string_settings = CGT_String_Settings::get_instance();
    $cgt_theme_manager = CGT_Theme_Manager::get_instance();

    // Initialize shortcodes
    $cgt_shortcodes = CGT_Shortcodes::get_instance();

    // Initialize internal links management components
    $cgt_link_scanner = CGT_Link_Scanner::get_instance();
    $cgt_link_manager = CGT_Link_Manager::get_instance();

    // Initialize menu translation components
    $cgt_menu_scanner = CGT_Menu_Scanner::get_instance();
    $cgt_menu_manager = CGT_Menu_Manager::get_instance();

    // Initialize language switcher components
    $cgt_language_switcher = CGT_Language_Switcher::get_instance();

    // Initialize content analyzer and batch translator
    $cgt_content_analyzer = CGT_Content_Analyzer::get_instance();
    $cgt_batch_translator = CGT_Batch_Translator::get_instance();
    $cgt_test_translation = CGT_Test_Translation::get_instance();

    // String translation submenu will be added by CGT_Settings class

    // $cgt_public = CGT_Public::get_instance(); // If needed

    // Plugin initialization complete (logging removed to reduce log noise)
}

// Initialize timeout manager as early as possible
add_action('muplugins_loaded', 'cgt_early_init', 1);
add_action('init', 'cgt_init_plugin');

// Create database tables on plugin activation
register_activation_hook(__FILE__, 'cgt_create_menu_tables');

function cgt_create_menu_tables() {
    // Initialize the scanner to create tables
    require_once plugin_dir_path(__FILE__) . 'includes/class-cgt-menu-scanner.php';
    $menu_scanner = CGT_Menu_Scanner::get_instance();
    $menu_scanner->create_database_tables();
}

// Add admin function to manually create tables if needed
function cgt_ensure_menu_tables_exist() {
    global $wpdb;

    // Check if tables exist
    $menu_table = $wpdb->prefix . 'cgt_menu_translations';
    $item_table = $wpdb->prefix . 'cgt_menu_item_translations';
    $widget_table = $wpdb->prefix . 'cgt_widget_translations';

    $menu_exists = $wpdb->get_var("SHOW TABLES LIKE '{$menu_table}'") == $menu_table;
    $item_exists = $wpdb->get_var("SHOW TABLES LIKE '{$item_table}'") == $item_table;
    $widget_exists = $wpdb->get_var("SHOW TABLES LIKE '{$widget_table}'") == $widget_table;

    if (!$menu_exists || !$item_exists || !$widget_exists) {
        cgt_log('Menu translation tables missing, creating them now...');
        cgt_create_menu_tables();
    }
}

// Hook to check tables on admin init
add_action('admin_init', 'cgt_ensure_menu_tables_exist');

// Prevent WordPress canonical redirects for translated posts that might interfere with Polylang URLs
function cgt_prevent_canonical_redirect_for_translations($redirect_url, $requested_url) {
    // If this is a translated page (has /es/ in the URL), don't redirect
    if (strpos($requested_url, '/es/') !== false && function_exists('pll_current_language')) {
        $current_lang = pll_current_language();
        if ($current_lang === 'es') {
            cgt_log("CGT-FORCE: Preventing canonical redirect for Spanish URL: {$requested_url}");
            return false; // Prevent redirect
        }
    }

    return $redirect_url;
}

add_filter('redirect_canonical', 'cgt_prevent_canonical_redirect_for_translations', 10, 2);

// Logging functions for debugging
if (!function_exists('cgt_log')) {
    function cgt_log($message, $level = 'INFO') {
        // Skip common WordPress notices that aren't relevant to CGT functionality
        if (
            strpos($message, '_load_textdomain_just_in_time') !== false ||
            strpos($message, 'cgt-translate domain was triggered too early') !== false ||
            strpos($message, 'Translation loading for the') !== false
        ) {
            return; // Skip logging these notices
        }

        // Create plugin-specific log file
        $log_dir = plugin_dir_path(__FILE__) . 'logs';

        // Create directory using both WordPress and PHP methods for better compatibility
        if (!file_exists($log_dir)) {
            // Try WordPress method first
            if (function_exists('wp_mkdir_p')) {
                $wp_result = wp_mkdir_p($log_dir);
                if (!$wp_result) {
                    // Fallback to PHP method
                    mkdir($log_dir, 0755, true);
                }
            } else {
                // Fallback to PHP method if wp_mkdir_p not available
                mkdir($log_dir, 0755, true);
            }
        }

        $log_file = $log_dir . '/cgt-translation.log';
        $timestamp = date('Y-m-d H:i:s');
        $log_message = "[{$timestamp}] CGT-{$level}: {$message}" . PHP_EOL;

        try {
            // Write to plugin-specific log file with error handling
            $result = file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);

            // If writing failed, try to create the file first
            if ($result === false && !file_exists($log_file)) {
                touch($log_file);
                chmod($log_file, 0644);
                file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
            }
        } catch (Exception $e) {
            // If all else fails, only log to WordPress error log
            error_log("[{$timestamp}] CGT-{$level}: [LOG FILE ERROR] {$message}");
            error_log("[{$timestamp}] CGT-ERROR: Failed to write to plugin log: " . $e->getMessage());
            return;
        }

        // Also log to WordPress error log for backward compatibility
        error_log("[{$timestamp}] CGT-{$level}: {$message}");
    }
}

if (!function_exists('cgt_log_array')) {
    function cgt_log_array($label, $array, $level = 'DEBUG') {
        // Always log CGT arrays for debugging purposes
        cgt_log("{$label}: " . print_r($array, true), $level);
    }
}

if (!function_exists('cgt_log_polylang_info')) {
    function cgt_log_polylang_info($post_id, $context = '') {
        // Always log CGT Polylang info for debugging purposes
        cgt_log("=== POLYLANG INFO {$context} ===", 'DEBUG');
        cgt_log("Post ID: {$post_id}", 'DEBUG');

        if (function_exists('pll_get_post_language')) {
            $lang = pll_get_post_language($post_id);
            cgt_log("Current Polylang language: " . ($lang ?: 'NULL'), 'DEBUG');
        } else {
            cgt_log("pll_get_post_language function not available", 'WARNING');
        }

        if (function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($post_id);
            cgt_log_array("Current translations", $translations, 'DEBUG');
        } else {
            cgt_log("pll_get_post_translations function not available", 'WARNING');
        }

        if (function_exists('pll_languages_list')) {
            $available_langs = pll_languages_list();
            cgt_log_array("Available Polylang languages", $available_langs, 'DEBUG');
        }

        cgt_log("=== END POLYLANG INFO ===", 'DEBUG');
    }
}

// $translator = CGT_Translate::get_instance();
// $debug_info = $translator->debug_log_blocks_content(16824);

// Debug code - testing the fix for empty blocks
// $translator = CGT_Translate::get_instance();
// $results = $translator->debug_translation_with_full_logs(18947, 'en', 'es');
