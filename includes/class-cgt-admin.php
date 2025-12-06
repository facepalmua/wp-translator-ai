<?php
// File: class-cgt-admin.php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Admin {
    private static $instance = null;

    private function __construct() {
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
        add_action('init', array($this, 'register_meta_fields'));
        add_action('wp_ajax_cgt_update_meta_fields', array($this, 'handle_update_meta_fields'));
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function enqueue_block_editor_assets() {
        wp_enqueue_script(
            'chatgpt-translate-editor',
            plugin_dir_url(__FILE__) . '../build/index.js', // Ensure the path is correct
            array('wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data'),
            '1.0',
            true
        );

        // Retrieve available languages using the same logic as settings page
        $languages = $this->get_available_languages();

        wp_localize_script('chatgpt-translate-editor', 'cgt_ajax_object', array(
            'ajax_url'   => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('cgt_translate_nonce'),
            'languages'  => $languages,
        ));
    }

    public function register_meta_fields() {
        // Define the post types you want to support
        $post_types = array('post', 'page', 'attorneys'); // Add any custom post types if needed

        foreach ($post_types as $post_type) {
            register_post_meta($post_type, '_cgt_translated_page', array(
                'type'              => 'boolean',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            register_post_meta($post_type, '_cgt_alternative_url', array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'esc_url_raw',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            register_post_meta($post_type, '_cgt_current_language', array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'sanitize_text_field',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            // Register additional meta fields
            register_post_meta($post_type, '_cgt_original_post_id', array(
                'type'              => 'integer',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'absint',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            register_post_meta($post_type, '_cgt_original_language', array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'sanitize_text_field',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            register_post_meta($post_type, '_cgt_target_language', array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'sanitize_text_field',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));

            register_post_meta($post_type, '_cgt_translations', array(
                'type'              => 'array',
                'single'            => true,
                'show_in_rest'      => array(
                    'schema' => array(
                        'type'  => 'array',
                        'items' => array(
                            'type' => 'integer'
                        )
                    )
                ),
                'sanitize_callback' => 'rest_sanitize_array',
                'auth_callback'     => function () {
                    return current_user_can('edit_posts');
                },
            ));
        }
    }

    private function get_available_languages() {
        // Try to get languages from Polylang first
        if (function_exists('pll_languages_list') && function_exists('PLL')) {
            $pll_languages = pll_languages_list();
            $pll_names = array();
            
            foreach ($pll_languages as $lang_code) {
                $lang_obj = PLL()->model->get_language($lang_code);
                if ($lang_obj) {
                    $pll_names[$lang_code] = $lang_obj->name;
                }
            }
            
            if (!empty($pll_names)) {
                // Return array of language codes for the sidebar widget
                return array_keys($pll_names);
            }
        }

        // Try to get custom languages from settings
        $custom_languages = get_option('cgt_custom_languages', '');
        if (!empty($custom_languages)) {
            $custom_lang_codes = array();
            
            // Handle both old format (string) and new format (array)
            if (is_string($custom_languages)) {
                $lines = explode("\n", $custom_languages);
                
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    
                    if (strpos($line, ':') !== false) {
                        list($code, $name) = explode(':', $line, 2);
                        $code = trim($code);
                        $name = trim($name);
                        
                        if (!empty($code) && !empty($name)) {
                            $custom_lang_codes[] = $code;
                        }
                    }
                }
            } else if (is_array($custom_languages)) {
                // Handle new array format
                foreach ($custom_languages as $language_config) {
                    if (isset($language_config['language']) && !empty($language_config['language'])) {
                        $code = $language_config['language'];
                        $variant = isset($language_config['variant']) ? $language_config['variant'] : '';
                        
                        // Use variant if specified, otherwise use base language
                        $final_code = !empty($variant) ? $variant : $code;
                        $custom_lang_codes[] = $final_code;
                    }
                }
            }
            
            if (!empty($custom_lang_codes)) {
                return $custom_lang_codes;
            }
        }

        // Fallback to default language codes
        return array('en', 'ru');
    }


}

CGT_Admin::get_instance();
