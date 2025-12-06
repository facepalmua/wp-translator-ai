<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Language_Switcher {
    private static $instance = null;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Hook into WordPress initialization
        add_action('init', array($this, 'init_language_switcher'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        
        // Custom menu item type integration
        add_filter('wp_setup_nav_menu_item', array($this, 'setup_language_switcher_menu_item'));
        add_action('wp_nav_menu_item_custom_fields', array($this, 'add_language_switcher_fields'), 10, 4);
        add_action('wp_update_nav_menu_item', array($this, 'save_language_switcher_fields'), 10, 3);
        
        // Add language switcher to available menu items
        add_filter('wp_nav_menu_item_type_taxonomy', array($this, 'add_language_switcher_meta_box'));
        
        // Process language switcher menu items
        add_filter('wp_nav_menu_objects', array($this, 'process_language_switcher_menu_items'), 10, 2);
    }

    /**
     * Initialize language switcher functionality
     */
    public function init_language_switcher() {
        // Register enhanced shortcodes
        add_shortcode('cgt_language_switcher', array($this, 'render_language_switcher_shortcode'));
        
        // Backward compatibility with existing shortcode
        add_shortcode('cgt_language_toggle', array($this, 'render_legacy_toggle_shortcode'));
    }

    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets() {
        // Only enqueue if language switcher is present on the page
        if ($this->page_has_language_switcher() || $this->should_always_load_assets()) {
            wp_enqueue_style(
                'cgt-language-switcher',
                plugin_dir_url(__FILE__) . '../css/language-switcher.css',
                array(),
                '1.0'
            );
            
            wp_enqueue_script(
                'cgt-language-switcher',
                plugin_dir_url(__FILE__) . '../js/language-switcher.js',
                array('jquery'),
                '1.0',
                true
            );
            
            // Localize script with language data
            wp_localize_script('cgt-language-switcher', 'cgt_language_switcher', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cgt_language_switcher_nonce'),
                'current_language' => $this->get_current_language(),
                'available_languages' => $this->get_available_languages(),
                'strings' => array(
                    'loading' => __('Loading...', 'cgt-translate'),
                    'error' => __('Error switching language', 'cgt-translate'),
                    'unavailable' => __('Translation not available', 'cgt-translate'),
                )
            ));
        }
    }

    /**
     * Check if current page has language switcher
     */
    private function page_has_language_switcher() {
        global $post;
        
        // Check for shortcodes
        if (is_a($post, 'WP_Post')) {
            if (has_shortcode($post->post_content, 'cgt_language_switcher') ||
                has_shortcode($post->post_content, 'cgt_language_toggle')) {
                return true;
            }
        }
        
        // Check for menu items (simplified check)
        $menu_locations = get_nav_menu_locations();
        foreach ($menu_locations as $location => $menu_id) {
            if ($menu_id) {
                $menu_items = wp_get_nav_menu_items($menu_id);
                if ($menu_items) {
                    foreach ($menu_items as $item) {
                        if ($item->type === 'custom' && strpos($item->url, '#cgt-language-switcher') === 0) {
                            return true;
                        }
                    }
                }
            }
        }
        
        return false;
    }

    /**
     * Should assets always be loaded
     */
    private function should_always_load_assets() {
        return get_option('cgt_language_switcher_load_globally', false);
    }

    /**
     * Render enhanced language switcher shortcode
     */
    public function render_language_switcher_shortcode($atts = array()) {
        // Parse shortcode attributes
        $atts = shortcode_atts(array(
            'format' => 'buttons',           // buttons, dropdown, flags, links
            'style' => 'default',            // default, minimal, compact
            'show_flags' => 'false',         // true, false
            'show_text' => 'true',           // true, false
            'exclude' => '',                 // comma-separated language codes
            'include' => '',                 // comma-separated language codes
            'custom_labels' => '',           // JSON string or comma-separated
            'position' => 'horizontal',      // horizontal, vertical
            'size' => 'medium',              // small, medium, large
            'class' => '',                   // custom CSS classes
            'redirect_method' => 'auto',     // auto, page, homepage
        ), $atts);

        // Get available languages
        $available_languages = $this->get_filtered_languages($atts['include'], $atts['exclude']);
        $current_language = $this->get_current_language();

        if (empty($available_languages)) {
            return '';
        }

        // Parse custom labels
        $custom_labels = $this->parse_custom_labels($atts['custom_labels']);

        // Generate switcher HTML based on format
        switch ($atts['format']) {
            case 'dropdown':
                return $this->render_dropdown_switcher($available_languages, $current_language, $atts, $custom_labels);
            case 'flags':
                return $this->render_flags_switcher($available_languages, $current_language, $atts, $custom_labels);
            case 'links':
                return $this->render_links_switcher($available_languages, $current_language, $atts, $custom_labels);
            case 'buttons':
            default:
                return $this->render_buttons_switcher($available_languages, $current_language, $atts, $custom_labels);
        }
    }

    /**
     * Render legacy toggle shortcode for backward compatibility
     */
    public function render_legacy_toggle_shortcode($atts = array()) {
        // Convert legacy attributes to new format
        $new_atts = array(
            'format' => 'buttons',
            'style' => 'default',
            'class' => isset($atts['class']) ? $atts['class'] : '',
        );

        return $this->render_language_switcher_shortcode($new_atts);
    }

    /**
     * Render buttons format switcher
     */
    private function render_buttons_switcher($languages, $current_language, $atts, $custom_labels) {
        $container_classes = $this->get_container_classes('buttons', $atts);
        $output = '<div class="' . esc_attr($container_classes) . '">';

        foreach ($languages as $lang_code => $lang_data) {
            if ($lang_code === $current_language) {
                continue; // Skip current language
            }

            $url = $this->get_translated_url($lang_code, $atts['redirect_method']);
            $label = $this->get_language_label($lang_code, $lang_data, $custom_labels, $atts);
            $button_classes = $this->get_button_classes($lang_code, $atts);

            $output .= '<a href="' . esc_url($url) . '" class="' . esc_attr($button_classes) . '" data-language="' . esc_attr($lang_code) . '">';
            
            if ($atts['show_flags'] === 'true') {
                $output .= $this->get_flag_html($lang_code, $atts['size']);
            }
            
            if ($atts['show_text'] === 'true') {
                $output .= '<span class="cgt-lang-text">' . esc_html($label) . '</span>';
            }
            
            $output .= '</a>';
        }

        $output .= '</div>';
        return $output;
    }

    /**
     * Render dropdown format switcher
     */
    private function render_dropdown_switcher($languages, $current_language, $atts, $custom_labels) {
        $container_classes = $this->get_container_classes('dropdown', $atts);
        $current_label = $this->get_language_label($current_language, $languages[$current_language] ?? array(), $custom_labels, $atts);

        $output = '<div class="' . esc_attr($container_classes) . '">';
        $output .= '<div class="cgt-dropdown-trigger" tabindex="0">';
        
        if ($atts['show_flags'] === 'true') {
            $output .= $this->get_flag_html($current_language, $atts['size']);
        }
        
        if ($atts['show_text'] === 'true') {
            $output .= '<span class="cgt-current-lang">' . esc_html($current_label) . '</span>';
        }
        
        $output .= '<span class="cgt-dropdown-arrow">▼</span>';
        $output .= '</div>';

        $output .= '<div class="cgt-dropdown-menu">';
        foreach ($languages as $lang_code => $lang_data) {
            if ($lang_code === $current_language) {
                continue;
            }

            $url = $this->get_translated_url($lang_code, $atts['redirect_method']);
            $label = $this->get_language_label($lang_code, $lang_data, $custom_labels, $atts);

            $output .= '<a href="' . esc_url($url) . '" class="cgt-dropdown-item" data-language="' . esc_attr($lang_code) . '">';
            
            if ($atts['show_flags'] === 'true') {
                $output .= $this->get_flag_html($lang_code, $atts['size']);
            }
            
            if ($atts['show_text'] === 'true') {
                $output .= '<span class="cgt-lang-text">' . esc_html($label) . '</span>';
            }
            
            $output .= '</a>';
        }
        $output .= '</div>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Render flags format switcher
     */
    private function render_flags_switcher($languages, $current_language, $atts, $custom_labels) {
        $container_classes = $this->get_container_classes('flags', $atts);
        $output = '<div class="' . esc_attr($container_classes) . '">';

        foreach ($languages as $lang_code => $lang_data) {
            if ($lang_code === $current_language) {
                continue;
            }

            $url = $this->get_translated_url($lang_code, $atts['redirect_method']);
            $label = $this->get_language_label($lang_code, $lang_data, $custom_labels, $atts);
            $flag_classes = $this->get_flag_classes($lang_code, $atts);

            $output .= '<a href="' . esc_url($url) . '" class="' . esc_attr($flag_classes) . '" data-language="' . esc_attr($lang_code) . '" title="' . esc_attr($label) . '">';
            $output .= $this->get_flag_html($lang_code, $atts['size']);
            
            if ($atts['show_text'] === 'true') {
                $output .= '<span class="cgt-flag-label">' . esc_html($label) . '</span>';
            }
            
            $output .= '</a>';
        }

        $output .= '</div>';
        return $output;
    }

    /**
     * Render links format switcher
     */
    private function render_links_switcher($languages, $current_language, $atts, $custom_labels) {
        $container_classes = $this->get_container_classes('links', $atts);
        $output = '<div class="' . esc_attr($container_classes) . '">';

        $links = array();
        foreach ($languages as $lang_code => $lang_data) {
            if ($lang_code === $current_language) {
                continue;
            }

            $url = $this->get_translated_url($lang_code, $atts['redirect_method']);
            $label = $this->get_language_label($lang_code, $lang_data, $custom_labels, $atts);
            $link_classes = $this->get_link_classes($lang_code, $atts);

            $links[] = '<a href="' . esc_url($url) . '" class="' . esc_attr($link_classes) . '" data-language="' . esc_attr($lang_code) . '">' . esc_html($label) . '</a>';
        }

        $output .= implode(' | ', $links);
        $output .= '</div>';
        return $output;
    }

    /**
     * Get filtered languages based on include/exclude parameters
     */
    private function get_filtered_languages($include, $exclude) {
        $all_languages = $this->get_available_languages();
        
        // Apply include filter
        if (!empty($include)) {
            $include_langs = array_map('trim', explode(',', $include));
            $all_languages = array_intersect_key($all_languages, array_flip($include_langs));
        }
        
        // Apply exclude filter
        if (!empty($exclude)) {
            $exclude_langs = array_map('trim', explode(',', $exclude));
            $all_languages = array_diff_key($all_languages, array_flip($exclude_langs));
        }
        
        return $all_languages;
    }

    /**
     * Parse custom labels from various formats
     */
    private function parse_custom_labels($custom_labels_str) {
        if (empty($custom_labels_str)) {
            return array();
        }

        // Try to parse as JSON first
        $json_labels = json_decode($custom_labels_str, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($json_labels)) {
            return $json_labels;
        }

        // Parse as comma-separated key:value pairs
        $labels = array();
        $pairs = explode(',', $custom_labels_str);
        foreach ($pairs as $pair) {
            if (strpos($pair, ':') !== false) {
                list($key, $value) = explode(':', $pair, 2);
                $labels[trim($key)] = trim($value);
            }
        }

        return $labels;
    }

    /**
     * Get translated URL for target language
     */
    private function get_translated_url($target_language, $redirect_method = 'auto') {
        global $post;

        // If we're on a specific post/page, try to find its translation
        if ($post && $redirect_method === 'auto') {
            $translated_url = $this->find_translated_page_url($post->ID, $target_language);
            if ($translated_url) {
                return $translated_url;
            }

            // Try to find parent page translation
            if ($post->post_parent) {
                $parent_translated_url = $this->find_translated_page_url($post->post_parent, $target_language);
                if ($parent_translated_url) {
                    return $parent_translated_url;
                }
            }
        }

        // Fallback to language homepage
        return $this->get_language_homepage($target_language);
    }

    /**
     * Find translated page URL
     */
    private function find_translated_page_url($post_id, $target_language) {
        // Check if this post has translations
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        
        if (!is_array($translations) || empty($translations)) {
            return null;
        }

        // Find translation for target language
        foreach ($translations as $translated_post_id) {
            $post_language = get_post_meta($translated_post_id, '_cgt_current_language', true);
            if ($post_language === $target_language) {
                return get_permalink($translated_post_id);
            }
        }

        return null;
    }

    /**
     * Get language homepage URL
     */
    private function get_language_homepage($language_code) {
        if ($language_code === 'en') {
            return home_url('/');
        }

        // For non-English languages, try to construct language-specific URL
        $base_url = home_url('/');
        
        // Try different URL patterns based on site configuration
        $patterns = array(
            $base_url . $language_code . '/',
            $base_url . '?lang=' . $language_code,
        );

        // Return the first pattern for now
        // This can be enhanced based on site-specific URL structure
        return $patterns[0];
    }

    /**
     * Get current language code
     */
    private function get_current_language() {
        global $post;
        
        // Try to get from current post
        if ($post) {
            $current_language = get_post_meta($post->ID, '_cgt_current_language', true);
            if ($current_language) {
                return $current_language;
            }
            
            // Check if this is a translated post
            $original_post_id = get_post_meta($post->ID, '_cgt_original_post_id', true);
            if ($original_post_id) {
                $target_language = get_post_meta($post->ID, '_cgt_target_language', true);
                if ($target_language) {
                    return $target_language;
                }
                return 'es'; // Default for translated posts
            }
        }

        // Try URL-based language detection (simplified)
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($request_uri, '/es/') !== false || strpos($request_uri, '/spanish/') !== false) {
            return 'es';
        }

        // Default to English
        return 'en';
    }

    /**
     * Get available languages
     */
    private function get_available_languages() {
        // Try to get from menu manager if available
        if (class_exists('CGT_Menu_Manager')) {
            $menu_manager = CGT_Menu_Manager::get_instance();
            $languages = $menu_manager->get_available_languages();
            
            if (!empty($languages)) {
                $formatted_languages = array();
                foreach ($languages as $lang_code) {
                    $formatted_languages[$lang_code] = array(
                        'code' => $lang_code,
                        'name' => $this->get_language_name($lang_code),
                        'native_name' => $this->get_native_language_name($lang_code),
                    );
                }
                return $formatted_languages;
            }
        }

        // Fallback to default languages
        return array(
            'en' => array(
                'code' => 'en',
                'name' => 'English',
                'native_name' => 'English',
            ),
            'es' => array(
                'code' => 'es',
                'name' => 'Spanish',
                'native_name' => 'Español',
            ),
        );
    }

    /**
     * Get language name in English
     */
    private function get_language_name($lang_code) {
        $language_names = array(
            'en' => 'English',
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese',
            'ru' => 'Russian',
            'zh' => 'Chinese',
            'ja' => 'Japanese',
            'ko' => 'Korean',
        );

        return isset($language_names[$lang_code]) ? $language_names[$lang_code] : strtoupper($lang_code);
    }

    /**
     * Get language name in native language
     */
    private function get_native_language_name($lang_code) {
        $native_names = array(
            'en' => 'English',
            'es' => 'Español',
            'fr' => 'Français',
            'de' => 'Deutsch',
            'it' => 'Italiano',
            'pt' => 'Português',
            'ru' => 'Русский',
            'zh' => '中文',
            'ja' => '日本語',
            'ko' => '한국어',
        );

        return isset($native_names[$lang_code]) ? $native_names[$lang_code] : strtoupper($lang_code);
    }

    /**
     * Get language label for display
     */
    private function get_language_label($lang_code, $lang_data, $custom_labels, $atts) {
        // Use custom label if provided
        if (isset($custom_labels[$lang_code])) {
            return $custom_labels[$lang_code];
        }

        // Use native name if available
        if (isset($lang_data['native_name'])) {
            return $lang_data['native_name'];
        }

        // Fallback to English name
        if (isset($lang_data['name'])) {
            return $lang_data['name'];
        }

        // Final fallback
        return $this->get_language_name($lang_code);
    }

    /**
     * Get container CSS classes
     */
    private function get_container_classes($format, $atts) {
        $classes = array(
            'cgt-language-switcher',
            'cgt-format-' . $format,
            'cgt-style-' . $atts['style'],
            'cgt-position-' . $atts['position'],
            'cgt-size-' . $atts['size'],
        );

        if ($atts['show_flags'] === 'true') {
            $classes[] = 'cgt-with-flags';
        }

        if ($atts['show_text'] === 'false') {
            $classes[] = 'cgt-no-text';
        }

        if (!empty($atts['class'])) {
            $classes[] = $atts['class'];
        }

        return implode(' ', $classes);
    }

    /**
     * Get button CSS classes
     */
    private function get_button_classes($lang_code, $atts) {
        $classes = array(
            'cgt-lang-button',
            'cgt-lang-' . $lang_code,
        );

        return implode(' ', $classes);
    }

    /**
     * Get flag CSS classes
     */
    private function get_flag_classes($lang_code, $atts) {
        $classes = array(
            'cgt-flag-link',
            'cgt-lang-' . $lang_code,
        );

        return implode(' ', $classes);
    }

    /**
     * Get link CSS classes
     */
    private function get_link_classes($lang_code, $atts) {
        $classes = array(
            'cgt-lang-link',
            'cgt-lang-' . $lang_code,
        );

        return implode(' ', $classes);
    }

    /**
     * Get flag HTML
     */
    private function get_flag_html($lang_code, $size = 'medium') {
        $flag_classes = array(
            'cgt-flag',
            'cgt-flag-' . $lang_code,
            'cgt-flag-' . $size,
        );

        // For now, use CSS-based flags or Unicode flags
        // This can be enhanced with actual flag images
        $flag_emoji = $this->get_flag_emoji($lang_code);
        
        return '<span class="' . implode(' ', $flag_classes) . '">' . $flag_emoji . '</span>';
    }

    /**
     * Get flag emoji for language
     */
    private function get_flag_emoji($lang_code) {
        $flag_emojis = array(
            'en' => '🇺🇸',
            'es' => '🇪🇸',
            'fr' => '🇫🇷',
            'de' => '🇩🇪',
            'it' => '🇮🇹',
            'pt' => '🇵🇹',
            'ru' => '🇷🇺',
            'zh' => '🇨🇳',
            'ja' => '🇯🇵',
            'ko' => '🇰🇷',
        );

        return isset($flag_emojis[$lang_code]) ? $flag_emojis[$lang_code] : '🌐';
    }

    // Menu item integration methods will be implemented in the next part...
    
    /**
     * Setup language switcher menu item
     */
    public function setup_language_switcher_menu_item($menu_item) {
        if ($menu_item->type === 'custom' && strpos($menu_item->url, '#cgt-language-switcher') === 0) {
            $menu_item->type_label = __('Language Switcher', 'cgt-translate');
            $menu_item->object = 'cgt_language_switcher';
        }
        return $menu_item;
    }

    /**
     * Add language switcher fields to menu item
     */
    public function add_language_switcher_fields($item_id, $item, $depth, $args) {
        if ($item->object === 'cgt_language_switcher') {
            $format = get_post_meta($item_id, '_cgt_switcher_format', true) ?: 'dropdown';
            $show_flags = get_post_meta($item_id, '_cgt_switcher_show_flags', true) ?: 'false';
            
            echo '<p class="field-cgt-switcher-format description description-wide">';
            echo '<label for="edit-menu-item-cgt-switcher-format-' . $item_id . '">';
            echo __('Display Format', 'cgt-translate') . '<br />';
            echo '<select id="edit-menu-item-cgt-switcher-format-' . $item_id . '" class="widefat" name="menu-item-cgt-switcher-format[' . $item_id . ']">';
            echo '<option value="dropdown"' . selected($format, 'dropdown', false) . '>Dropdown</option>';
            echo '<option value="buttons"' . selected($format, 'buttons', false) . '>Buttons</option>';
            echo '<option value="flags"' . selected($format, 'flags', false) . '>Flags</option>';
            echo '<option value="links"' . selected($format, 'links', false) . '>Links</option>';
            echo '</select>';
            echo '</label>';
            echo '</p>';
            
            echo '<p class="field-cgt-switcher-flags description description-wide">';
            echo '<label for="edit-menu-item-cgt-switcher-flags-' . $item_id . '">';
            echo '<input type="checkbox" id="edit-menu-item-cgt-switcher-flags-' . $item_id . '" name="menu-item-cgt-switcher-flags[' . $item_id . ']" value="true"' . checked($show_flags, 'true', false) . ' />';
            echo __('Show Flags', 'cgt-translate');
            echo '</label>';
            echo '</p>';
        }
    }

    /**
     * Save language switcher fields
     */
    public function save_language_switcher_fields($menu_id, $menu_item_db_id, $args) {
        if (isset($_POST['menu-item-cgt-switcher-format'][$menu_item_db_id])) {
            update_post_meta($menu_item_db_id, '_cgt_switcher_format', sanitize_text_field($_POST['menu-item-cgt-switcher-format'][$menu_item_db_id]));
        }
        
        $show_flags = isset($_POST['menu-item-cgt-switcher-flags'][$menu_item_db_id]) ? 'true' : 'false';
        update_post_meta($menu_item_db_id, '_cgt_switcher_show_flags', $show_flags);
    }

    /**
     * Process language switcher menu items
     */
    public function process_language_switcher_menu_items($items, $args) {
        foreach ($items as &$item) {
            if ($item->object === 'cgt_language_switcher') {
                // Replace menu item content with language switcher
                $format = get_post_meta($item->ID, '_cgt_switcher_format', true) ?: 'dropdown';
                $show_flags = get_post_meta($item->ID, '_cgt_switcher_show_flags', true) ?: 'false';
                
                $switcher_atts = array(
                    'format' => $format,
                    'show_flags' => $show_flags,
                    'class' => 'menu-language-switcher',
                );
                
                $item->title = $this->render_language_switcher_shortcode($switcher_atts);
                $item->url = '#';
                $item->classes[] = 'menu-item-language-switcher';
            }
        }
        
        return $items;
    }

    /**
     * Add language switcher meta box to menu admin
     */
    public function add_language_switcher_meta_box($object) {
        add_meta_box(
            'add-language-switcher',
            __('Language Switcher', 'cgt-translate'),
            array($this, 'language_switcher_meta_box'),
            'nav-menus',
            'side',
            'default'
        );
        return $object;
    }

    /**
     * Language switcher meta box content
     */
    public function language_switcher_meta_box() {
        global $_nav_menu_placeholder, $nav_menu_selected_id;
        $_nav_menu_placeholder = 0 > $_nav_menu_placeholder ? $_nav_menu_placeholder - 1 : -1;
        
        ?>
        <div id="language-switcher-div">
            <div id="tabs-panel-language-switcher" class="tabs-panel tabs-panel-active">
                <ul id="language-switcher-checklist" class="categorychecklist form-no-clear">
                    <li>
                        <label class="menu-item-title">
                            <input type="checkbox" class="menu-item-checkbox" name="menu-item[<?php echo $_nav_menu_placeholder; ?>][menu-item-object-id]" value="0" />
                            <?php _e('Language Switcher', 'cgt-translate'); ?>
                        </label>
                        <input type="hidden" class="menu-item-type" name="menu-item[<?php echo $_nav_menu_placeholder; ?>][menu-item-type]" value="custom" />
                        <input type="hidden" class="menu-item-title" name="menu-item[<?php echo $_nav_menu_placeholder; ?>][menu-item-title]" value="<?php _e('Language Switcher', 'cgt-translate'); ?>" />
                        <input type="hidden" class="menu-item-url" name="menu-item[<?php echo $_nav_menu_placeholder; ?>][menu-item-url]" value="#cgt-language-switcher" />
                    </li>
                </ul>
            </div>
            
            <p class="button-controls wp-clearfix">
                <span class="add-to-menu">
                    <input type="submit" class="button-secondary submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu', 'cgt-translate'); ?>" name="add-language-switcher-menu-item" id="submit-language-switcher" />
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }
}