<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Shortcodes {
    private static $instance = null;

    private function __construct() {
        add_action('init', array($this, 'register_shortcodes'));
        add_action('wp_head', array($this, 'output_frontend_styles'), 20);
        
        // Ensure shortcode strings are added to translation system
        add_action('init', array($this, 'register_shortcode_strings'), 20);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register WordPress shortcodes
     */
    public function register_shortcodes() {
        add_shortcode('cgt_language_toggle', array($this, 'render_language_toggle'));
    }

    /**
     * Register shortcode strings in the translation system
     */
    public function register_shortcode_strings() {
        if (!class_exists('CGT_String_Manager')) {
            return;
        }

        // Get the current default label from settings
        $default_label = get_option('cgt_shortcode_default_label', 'View in [Language]');
        
        $strings_to_register = array(
            $default_label => array(
                'context' => 'shortcode',
                'text_domain' => 'cgt-translate',
                'source_type' => 'plugin',
                'source_name' => 'ChatGPT Translate',
                'source_file' => 'shortcodes'
            )
        );

        $this->add_shortcode_strings_to_database($strings_to_register);
    }

    /**
     * Add shortcode strings directly to the database if they don't exist
     */
    private function add_shortcode_strings_to_database($strings) {
        global $wpdb;
        
        $strings_table = $wpdb->prefix . 'cgt_strings';
        
        // Check if table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$strings_table}'") == $strings_table;
        if (!$table_exists) {
            return;
        }

        foreach ($strings as $original_string => $data) {
            $string_id = md5($original_string . $data['context'] . $data['text_domain']);
            
            // Check if string already exists
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$strings_table} WHERE string_id = %s",
                $string_id
            ));
            
            if (!$exists) {
                $insert_data = array(
                    'string_id' => $string_id,
                    'original_string' => $original_string,
                    'context' => $data['context'],
                    'text_domain' => $data['text_domain'],
                    'source_type' => $data['source_type'],
                    'source_name' => $data['source_name'],
                    'source_file' => $data['source_file'],
                    'first_seen' => current_time('mysql'),
                    'last_seen' => current_time('mysql'),
                    'status' => 'active'
                );
                
                $wpdb->insert($strings_table, $insert_data);
            }
        }
    }

    /**
     * Output frontend CSS directly in wp_head
     */
    public function output_frontend_styles() {
        if ($this->page_has_shortcode() || $this->should_always_load_styles()) {
            echo '<style type="text/css" id="cgt-shortcode-styles">';
            echo $this->get_dynamic_shortcode_css();
            echo $this->get_custom_css();
            echo '</style>';
        }
    }

    /**
     * Check if styles should always be loaded (for testing or global usage)
     */
    private function should_always_load_styles() {
        return get_option('cgt_shortcode_load_globally', true);
    }

    /**
     * Check if current page contains the shortcode
     */
    private function page_has_shortcode() {
        global $post;
        if (is_a($post, 'WP_Post')) {
            return has_shortcode($post->post_content, 'cgt_language_toggle');
        }
        return false;
    }

    /**
     * Get dynamic CSS styles for the language toggle button based on settings
     */
    private function get_dynamic_shortcode_css() {
        // Get button style settings
        $settings = $this->get_button_style_settings();
        
        return "
            .cgt-language-toggle {
                margin: {$settings['container_margin']}px 0;
                text-align: {$settings['container_alignment']};
            }
            .cgt-language-button {
                display: inline-block;
                padding: {$settings['button_padding_vertical']}px {$settings['button_padding_horizontal']}px;
                background: {$settings['english_button_bg']};
                color: {$settings['button_text_color']} !important;
                text-decoration: none !important;
                border-radius: {$settings['button_border_radius']}px;
                font-weight: {$settings['button_font_weight']};
                font-size: {$settings['button_font_size']}px;
                transition: all 0.3s ease;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                border: {$settings['button_border_width']}px solid {$settings['button_border_color']};
                cursor: pointer;
                margin: {$settings['button_margin']}px;
            }
            .cgt-language-button:hover {
                background: {$settings['english_button_bg_hover']} !important;
                color: {$settings['button_text_color']} !important;
                transform: translateY(-2px);
                box-shadow: 0 4px 8px rgba(0,0,0,0.15);
            }
            .cgt-language-button.cgt-to-spanish {
                background: {$settings['spanish_button_bg']};
            }
            .cgt-language-button.cgt-to-spanish:hover {
                background: {$settings['spanish_button_bg_hover']} !important;
            }
            .cgt-language-button.cgt-to-english {
                background: {$settings['english_button_bg']};
            }
            .cgt-language-button.cgt-to-english:hover {
                background: {$settings['english_button_bg_hover']} !important;
            }
            @media (max-width: 768px) {
                .cgt-language-button {
                    padding: {$settings['mobile_padding_vertical']}px {$settings['mobile_padding_horizontal']}px;
                    font-size: {$settings['mobile_font_size']}px;
                    margin: {$settings['mobile_margin']}px;
                }
            }
        ";
    }

    /**
     * Get button style settings with defaults
     */
    private function get_button_style_settings() {
        $defaults = array(
            // Container settings
            'container_margin' => 20,
            'container_alignment' => 'center',
            
            // Button spacing
            'button_padding_vertical' => 14,
            'button_padding_horizontal' => 28,
            'button_margin' => 5,
            
            // Button appearance
            'button_border_radius' => 8,
            'button_font_size' => 16,
            'button_font_weight' => 'bold',
            'button_border_width' => 0,
            'button_border_color' => '#cccccc',
            
            // Colors
            'button_text_color' => '#ffffff',
            'english_button_bg' => '#0073aa',
            'english_button_bg_hover' => '#005a87',
            'spanish_button_bg' => '#d63638',
            'spanish_button_bg_hover' => '#b32629',
            
            // Mobile responsive
            'mobile_padding_vertical' => 12,
            'mobile_padding_horizontal' => 24,
            'mobile_font_size' => 14,
            'mobile_margin' => 3,
        );

        // Get settings from WordPress options
        $stored_settings = get_option('cgt_shortcode_button_styles', array());
        
        return array_merge($defaults, $stored_settings);
    }

    /**
     * Get custom CSS from settings
     */
    private function get_custom_css() {
        $custom_css = get_option('cgt_shortcode_custom_css', '');
        return !empty($custom_css) ? "\n" . $custom_css : '';
    }

    /**
     * Render the language toggle shortcode
     * 
     * @param array $atts Shortcode attributes
     * @return string HTML output
     */
    public function render_language_toggle($atts = array()) {
        // Parse shortcode attributes
        $atts = shortcode_atts(array(
            'class' => '',
        ), $atts);

        // Get custom class from settings
        $settings = $this->get_button_style_settings();
        $custom_class = get_option('cgt_shortcode_custom_class', '');

        global $post;
        
        if (!$post) {
            return '';
        }

        $current_post_id = $post->ID;
        $translated_url = '';
        $button_text = '';
        $button_class = '';

        // Check if this is a translated post (has original_post_id)
        $original_post_id = get_post_meta($current_post_id, '_cgt_original_post_id', true);
        
        if ($original_post_id && get_post($original_post_id)) {
            // This is a translated post - link back to original
            $translated_url = get_permalink($original_post_id);
            $button_text = $this->get_button_text('English');
            $button_class = 'cgt-to-english';
        } else {
            // This is an original post - check for translations
            $translated_posts = get_post_meta($current_post_id, '_cgt_translations', true);
            
            if (is_array($translated_posts) && !empty($translated_posts)) {
                // Get the first translated version
                $translated_post_id = reset($translated_posts);
                if (get_post($translated_post_id)) {
                    $translated_url = get_permalink($translated_post_id);
                    $button_text = $this->get_button_text('Spanish');
                    $button_class = 'cgt-to-spanish';
                }
            }
        }

        // Return empty if no translation found
        if (empty($translated_url) || empty($button_text)) {
            return '';
        }

        // Build the HTML
        $container_classes = 'cgt-language-toggle';
        if (!empty($atts['class'])) {
            $container_classes .= ' ' . esc_attr($atts['class']);
        }

        // Build button classes
        $button_classes = 'cgt-language-button ' . esc_attr($button_class);
        if (!empty($custom_class)) {
            $button_classes .= ' ' . esc_attr($custom_class);
        }

        $output = '<div class="' . $container_classes . '">';
        $output .= '<a href="' . esc_url($translated_url) . '" class="' . $button_classes . '">';
        $output .= esc_html($button_text);
        $output .= '</a>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Get button text with language placeholder replaced
     * Uses string translation system for localization
     * 
     * @param string $target_language The target language name (English, Spanish, etc.)
     * @return string The button text with language placeholder replaced
     */
    private function get_button_text($target_language) {
        // Get the default label from settings
        $default_label = get_option('cgt_shortcode_default_label', 'View in [Language]');
        
        // First try to get translated version via string translation system
        $current_language = $this->get_current_language();
        if ($current_language && $current_language !== 'en') {
            $custom_translation = $this->get_custom_translation($default_label, $current_language, 'cgt-translate');
            if (!empty($custom_translation)) {
                $default_label = $custom_translation;
            }
        }
        
        // Replace [Language] placeholder with target language
        $button_text = str_replace('[Language]', $target_language, $default_label);
        
        return $button_text;
    }

    /**
     * Get translation from custom string translation system
     * 
     * @param string $original_string Original string
     * @param string $language_code Target language code
     * @param string $text_domain Text domain
     * @return string|null Translated string or null if not found
     */
    private function get_custom_translation($original_string, $language_code, $text_domain = 'cgt-translate') {
        global $wpdb;
        
        $strings_table = $wpdb->prefix . 'cgt_strings';
        $translations_table = $wpdb->prefix . 'cgt_string_translations';
        
        // Check if tables exist
        $strings_exists = $wpdb->get_var("SHOW TABLES LIKE '{$strings_table}'") == $strings_table;
        $translations_exists = $wpdb->get_var("SHOW TABLES LIKE '{$translations_table}'") == $translations_table;
        
        if (!$strings_exists || !$translations_exists) {
            return null;
        }
        
        // Generate string ID
        $string_id = md5($original_string . 'shortcode' . $text_domain);
        
        // Get translation
        $translated_string = $wpdb->get_var($wpdb->prepare(
            "SELECT t.translated_string 
             FROM {$translations_table} t 
             WHERE t.string_id = %s AND t.language_code = %s",
            $string_id,
            $language_code
        ));
        
        return $translated_string;
    }

    /**
     * Get current language code
     * 
     * @return string Language code (e.g., 'en', 'es')
     */
    private function get_current_language() {
        global $post;
        
        if (!$post) {
            return 'en';
        }

        // Try to get from meta fields first
        $current_language = get_post_meta($post->ID, '_cgt_current_language', true);
        if (!empty($current_language)) {
            return $current_language;
        }

        // Check if this is a translated post
        $original_post_id = get_post_meta($post->ID, '_cgt_original_post_id', true);
        if ($original_post_id) {
            // This is a translated post, try to get target language
            $target_language = get_post_meta($post->ID, '_cgt_target_language', true);
            if (!empty($target_language)) {
                return $target_language;
            }
            return 'es'; // Default for translated posts
        }

        // Default to English for original posts
        return 'en';
    }
}