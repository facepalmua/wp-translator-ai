<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Menu_Scanner {
    private static $instance = null;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Constructor - database tables are created via activation hook in main plugin file
    }

    /**
     * Create database tables for menu translations
     */
    public function create_database_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Menu translations table
        $table_name = $wpdb->prefix . 'cgt_menu_translations';
        $sql = "CREATE TABLE $table_name (
            id int(11) NOT NULL AUTO_INCREMENT,
            original_menu_id int(11) NOT NULL,
            translated_menu_id int(11) NOT NULL,
            language_code varchar(10) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_translation (original_menu_id, language_code),
            KEY idx_language (language_code),
            KEY idx_original_menu (original_menu_id)
        ) $charset_collate;";

        // Menu item translations table
        $table_name_items = $wpdb->prefix . 'cgt_menu_item_translations';
        $sql_items = "CREATE TABLE $table_name_items (
            id int(11) NOT NULL AUTO_INCREMENT,
            original_item_id int(11) NOT NULL,
            translated_item_id int(11) NOT NULL,
            language_code varchar(10) NOT NULL,
            item_type enum('page', 'post', 'custom', 'category', 'tag') DEFAULT 'custom',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_item_translation (original_item_id, language_code),
            KEY idx_item_language (language_code)
        ) $charset_collate;";

        // Widget translations table
        $table_name_widgets = $wpdb->prefix . 'cgt_widget_translations';
        $sql_widgets = "CREATE TABLE $table_name_widgets (
            id int(11) NOT NULL AUTO_INCREMENT,
            widget_id varchar(100) NOT NULL,
            sidebar_id varchar(100) NOT NULL,
            language_code varchar(10) NOT NULL,
            widget_data longtext NOT NULL,
            original_widget_id varchar(100),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_widget_lang (widget_id, language_code),
            KEY idx_sidebar_lang (sidebar_id, language_code)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        dbDelta($sql_items);
        dbDelta($sql_widgets);

        // Log table creation
        cgt_log('Menu and widget translation tables created successfully');
    }

    /**
     * Scan a menu for translatable content
     *
     * @param int $menu_id The menu ID to scan
     * @return array Array of scan results
     */
    public function scan_menu_for_translations($menu_id) {
        $menu_items = wp_get_nav_menu_items($menu_id);
        
        if (!$menu_items || is_wp_error($menu_items)) {
            return array(
                'error' => 'Menu not found or has no items',
                'menu_id' => $menu_id
            );
        }

        $scan_results = array(
            'menu_id' => $menu_id,
            'menu_name' => wp_get_nav_menu_object($menu_id)->name ?? 'Unknown Menu',
            'total_items' => count($menu_items),
            'translatable_items' => 0,
            'items' => array(),
            'summary' => array(
                'page_links' => 0,
                'post_links' => 0,
                'custom_links' => 0,
                'translatable_titles' => 0,
                'total_internal_links' => 0
            )
        );

        foreach ($menu_items as $menu_item) {
            $item_analysis = $this->analyze_menu_item($menu_item);
            $scan_results['items'][] = $item_analysis;

            if ($item_analysis['is_translatable']) {
                $scan_results['translatable_items']++;
            }

            // Update summary
            if ($item_analysis['item_type'] === 'page') {
                $scan_results['summary']['page_links']++;
            } elseif ($item_analysis['item_type'] === 'post') {
                $scan_results['summary']['post_links']++;
            } elseif ($item_analysis['item_type'] === 'custom') {
                $scan_results['summary']['custom_links']++;
            }

            if ($item_analysis['has_translatable_title']) {
                $scan_results['summary']['translatable_titles']++;
            }

            if ($item_analysis['is_internal_link']) {
                $scan_results['summary']['total_internal_links']++;
            }
        }

        return $scan_results;
    }

    /**
     * Analyze a single menu item for translation potential
     *
     * @param object $menu_item WordPress menu item object
     * @return array Analysis results
     */
    public function analyze_menu_item($menu_item) {
        $analysis = array(
            'item_id' => $menu_item->ID,
            'title' => $menu_item->title,
            'url' => $menu_item->url,
            'type' => $menu_item->type,
            'object' => $menu_item->object,
            'object_id' => $menu_item->object_id,
            'parent_id' => $menu_item->menu_item_parent,
            'item_type' => $this->determine_item_type($menu_item),
            'is_internal_link' => false,
            'is_translatable' => false,
            'has_translatable_title' => false,
            'translation_info' => array(),
            'errors' => array()
        );

        // Check if this is an internal link
        $analysis['is_internal_link'] = $this->is_internal_link($menu_item->url);

        // Determine if the item is translatable
        if ($menu_item->type === 'post_type' && in_array($menu_item->object, array('page', 'post'))) {
            $translation_info = $this->get_page_translation_info($menu_item->object_id);
            $analysis['translation_info'] = $translation_info;
            $analysis['is_translatable'] = !empty($translation_info['has_translations']);
        } elseif ($menu_item->type === 'custom') {
            // Check if custom link points to an internal page
            $post_id = $this->url_to_post_id($menu_item->url);
            if ($post_id) {
                $translation_info = $this->get_page_translation_info($post_id);
                $analysis['translation_info'] = $translation_info;
                $analysis['is_translatable'] = !empty($translation_info['has_translations']);
            }
        }

        // Check if title is custom and might need translation
        if ($menu_item->type !== 'post_type' || $menu_item->title !== get_the_title($menu_item->object_id)) {
            $analysis['has_translatable_title'] = true;
        }

        return $analysis;
    }

    /**
     * Determine the type of menu item for classification
     *
     * @param object $menu_item WordPress menu item object
     * @return string Item type (page, post, custom, category, tag)
     */
    private function determine_item_type($menu_item) {
        if ($menu_item->type === 'post_type') {
            return $menu_item->object; // page, post, etc.
        } elseif ($menu_item->type === 'taxonomy') {
            return $menu_item->object; // category, tag, etc.
        } else {
            return 'custom';
        }
    }

    /**
     * Check if a URL is an internal link
     *
     * @param string $url The URL to check
     * @return bool True if internal, false if external
     */
    private function is_internal_link($url) {
        $home_url = home_url();
        
        // Check for relative URLs
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return true;
        }
        
        // Check for full URLs matching site domain
        if (strpos($url, $home_url) === 0) {
            return true;
        }
        
        return false;
    }

    /**
     * Convert URL to post ID, supporting Custom Permalinks
     *
     * @param string $url The URL to resolve
     * @return int|false Post ID if found, false otherwise
     */
    private function url_to_post_id($url) {
        // Remove domain from full URLs
        $home_url = home_url();
        if (strpos($url, $home_url) === 0) {
            $url = substr($url, strlen($home_url));
        }
        
        // Remove leading slash
        $url = ltrim($url, '/');
        
        // Try WordPress native resolution first
        $post_id = url_to_postid($url);
        
        if (!$post_id) {
            // Try Custom Permalinks plugin if available
            // @phpstan-ignore-next-line - Function provided by Custom Permalinks plugin
            if (function_exists('custom_permalinks_post_id_from_url')) {
                $post_id = custom_permalinks_post_id_from_url($url);
            }
            
            // Try direct database lookup for custom permalinks
            if (!$post_id) {
                global $wpdb;
                $post_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} 
                     WHERE meta_key = '_custom_permalink' 
                     AND meta_value = %s",
                    $url
                ));
            }
        }
        
        return $post_id ? intval($post_id) : false;
    }

    /**
     * Get translation information for a specific page/post
     *
     * @param int $post_id The post ID to check
     * @return array Translation information
     */
    private function get_page_translation_info($post_id) {
        $info = array(
            'post_id' => $post_id,
            'has_translations' => false,
            'is_translated' => false,
            'original_post_id' => null,
            'translations' => array(),
            'current_language' => 'en'
        );

        // Check if this is a translated post
        $original_post_id = get_post_meta($post_id, '_cgt_original_post_id', true);
        if ($original_post_id) {
            $info['is_translated'] = true;
            $info['original_post_id'] = intval($original_post_id);
        }

        // Get translation relationships
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        if (is_array($translations) && !empty($translations)) {
            $info['has_translations'] = true;
            $info['translations'] = $translations;
        }

        // Get current language
        $current_language = get_post_meta($post_id, '_cgt_current_language', true);
        if ($current_language) {
            $info['current_language'] = $current_language;
        }

        return $info;
    }

    /**
     * Find translated menu item URL for a specific language
     *
     * @param object $menu_item Original menu item
     * @param string $target_language Target language code
     * @return array Translation result with new URL and item info
     */
    public function find_translated_menu_item($menu_item, $target_language) {
        $result = array(
            'original_item_id' => $menu_item->ID,
            'original_url' => $menu_item->url,
            'original_title' => $menu_item->title,
            'target_language' => $target_language,
            'translated_url' => null,
            'translated_title' => null,
            'translation_found' => false,
            'translation_type' => null
        );

        $post_id_for_title = null;

        // Handle different menu item types
        if ($menu_item->type === 'post_type' && in_array($menu_item->object, array('page', 'post'))) {
            // Direct page/post link
            $translated_url = $this->get_translated_post_url($menu_item->object_id, $target_language);
            if ($translated_url) {
                $result['translated_url'] = $translated_url;
                $result['translation_found'] = true;
                $result['translation_type'] = 'post_type';
            }
            $post_id_for_title = $menu_item->object_id;
        } elseif ($menu_item->type === 'custom') {
            // Custom link - try to resolve to internal post
            $post_id = $this->url_to_post_id($menu_item->url);
            if ($post_id) {
                $translated_url = $this->get_translated_post_url($post_id, $target_language);
                if ($translated_url) {
                    $result['translated_url'] = $translated_url;
                    $result['translation_found'] = true;
                    $result['translation_type'] = 'custom_internal';
                }
                $post_id_for_title = $post_id;
            }
        }

        // Handle title translation
        // Check if title is custom (different from page title) or needs translation
        $needs_title_translation = false;
        if ($menu_item->type === 'post_type' && $menu_item->object_id) {
            $original_page_title = get_the_title($menu_item->object_id);
            $needs_title_translation = ($menu_item->title !== $original_page_title);
        } else {
            // For custom links and other types, always try to translate
            $needs_title_translation = true;
        }
        
        if ($needs_title_translation || $post_id_for_title) {
            $translated_title = $this->translate_menu_title($menu_item->title, $target_language, $post_id_for_title);
            if ($translated_title && $translated_title !== $menu_item->title) {
                $result['translated_title'] = $translated_title;
            }
        }

        return $result;
    }

    /**
     * Get translated URL for a specific post and language
     *
     * @param int $post_id Original post ID
     * @param string $target_language Target language code
     * @return string|null Translated URL or null if not found
     */
    private function get_translated_post_url($post_id, $target_language) {
        // Check if this post has translations
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        
        if (!is_array($translations) || empty($translations)) {
            return null;
        }

        // Find translation for target language
        foreach ($translations as $translated_post_id) {
            $post_language = get_post_meta($translated_post_id, '_cgt_current_language', true);
            if ($post_language === $target_language) {
                // Check for custom permalinks (multiple possible meta keys)
                $custom_permalink = $this->get_custom_permalink($translated_post_id);
                if ($custom_permalink) {
                    // Add language prefix if URL Manager is active
                    $url = home_url($custom_permalink);
                    if (class_exists('CGT_URL_Manager')) {
                        $url_manager = CGT_URL_Manager::get_instance();
                        $url = $url_manager->add_language_to_link($url, $target_language);
                    }
                    return $url;
                }
                
                // Use standard permalink
                return get_permalink($translated_post_id);
            }
        }

        return null;
    }

    /**
     * Get custom permalink for a post (supports multiple custom permalink plugins)
     *
     * @param int $post_id Post ID
     * @return string|false Custom permalink or false if none found
     */
    private function get_custom_permalink($post_id) {
        // Try different meta field names used by Custom Permalinks plugins
        $custom_permalink_fields = array(
            'custom_permalink',      // Custom Permalinks (without underscore)
            '_custom_permalink',     // Custom Permalinks (with underscore)
            '_custom_permalink_old'  // Legacy field
        );
        
        foreach ($custom_permalink_fields as $field) {
            $custom_permalink = get_post_meta($post_id, $field, true);
            if (!empty($custom_permalink)) {
                cgt_log("Menu Scanner: Found custom permalink in '{$field}' for post {$post_id}: {$custom_permalink}");
                return $custom_permalink;
            }
        }
        
        return false;
    }

    /**
     * Translate menu title using GPT, string translation system, or page title
     *
     * @param string $title Original title
     * @param string $target_language Target language
     * @param int|null $post_id Optional post ID to get translated page title
     * @return string|null Translated title or null if translation fails
     */
    private function translate_menu_title($title, $target_language, $post_id = null) {
        // Check user preference for menu title translation method
        $translation_method = get_option('cgt_menu_title_translation_method', 'page_title');
        
        // If set to keep original titles, return null (no translation)
        if ($translation_method === 'keep_original') {
            cgt_log("Menu Scanner: Keeping original menu title (user preference)");
            return null;
        }
        
        // Method 1: Use translated page title if available
        if (($translation_method === 'page_title' || $translation_method === 'both') && $post_id) {
            $translated_post_id = $this->get_translated_post_id($post_id, $target_language);
            if ($translated_post_id) {
                $translated_title = get_the_title($translated_post_id);
                if ($translated_title) {
                    cgt_log("Menu Scanner: Using translated page title for menu: '{$translated_title}'");
                    return $translated_title;
                }
            }
        }
        
        // Method 2: Try string translation system (always check this)
        $string_translation = $this->get_string_translation($title, $target_language);
        if ($string_translation) {
            cgt_log("Menu Scanner: Using string translation for menu title: '{$string_translation}'");
            return $string_translation;
        }

        // Method 3: Translate custom label using AI (if enabled)
        if ($translation_method === 'ai_translate' || $translation_method === 'both') {
            $ai_translation = $this->translate_title_with_ai($title, $target_language);
            if ($ai_translation && $ai_translation !== $title) {
                cgt_log("Menu Scanner: Using AI translation for menu title: '{$ai_translation}'");
                return $ai_translation;
            }
        }

        // No translation available
        return null;
    }
    
    /**
     * Get translated post ID for a specific language
     *
     * @param int $post_id Original post ID
     * @param string $target_language Target language
     * @return int|null Translated post ID or null
     */
    private function get_translated_post_id($post_id, $target_language) {
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        
        if (!is_array($translations) || empty($translations)) {
            return null;
        }

        foreach ($translations as $translated_post_id) {
            $post_language = get_post_meta($translated_post_id, '_cgt_current_language', true);
            if ($post_language === $target_language) {
                return intval($translated_post_id);
            }
        }

        return null;
    }
    
    /**
     * Translate menu title using AI
     *
     * @param string $title Original title
     * @param string $target_language Target language
     * @return string|null Translated title or null
     */
    private function translate_title_with_ai($title, $target_language) {
        // Only translate if AI API is available
        if (!class_exists('CGT_API')) {
            return null;
        }
        
        $api = CGT_API::get_instance();
        
        // Create simple translation prompt
        $prompt = "Translate the following menu item text from English to {$target_language}. Return ONLY the translated text, nothing else.

Menu text: {$title}";

        cgt_log("Menu Scanner: Translating menu title with AI: '{$title}'");
        
        $translated_content = $api->translate_content($prompt);
        
        if (is_wp_error($translated_content)) {
            cgt_log("Menu Scanner: AI translation failed: " . $translated_content->get_error_message(), 'ERROR');
            return null;
        }
        
        // Clean up the response
        $translated_title = trim($translated_content);
        $translated_title = strip_tags($translated_title);
        
        return $translated_title;
    }

    /**
     * Get string translation from the plugin's string translation system
     *
     * @param string $original_string Original string
     * @param string $language_code Target language code
     * @return string|null Translated string or null if not found
     */
    private function get_string_translation($original_string, $language_code) {
        global $wpdb;
        
        $strings_table = $wpdb->prefix . 'cgt_strings';
        $translations_table = $wpdb->prefix . 'cgt_string_translations';
        
        // Check if tables exist
        $strings_exists = $wpdb->get_var("SHOW TABLES LIKE '{$strings_table}'") == $strings_table;
        $translations_exists = $wpdb->get_var("SHOW TABLES LIKE '{$translations_table}'") == $translations_table;
        
        if (!$strings_exists || !$translations_exists) {
            return null;
        }
        
        // Generate string ID for menu context
        $string_id = md5($original_string . 'menu' . 'cgt-translate');
        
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
     * Get available menu locations for the current theme
     *
     * @return array Array of menu locations
     */
    public function get_menu_locations() {
        return get_registered_nav_menus();
    }

    /**
     * Get all available menus
     *
     * @return array Array of menu objects
     */
    public function get_all_menus() {
        return wp_get_nav_menus();
    }

    /**
     * Generate scan summary for multiple menus
     *
     * @param array $scan_results Array of menu scan results
     * @return array Summary statistics
     */
    public function generate_scan_summary($scan_results) {
        $summary = array(
            'total_menus' => count($scan_results),
            'total_items' => 0,
            'translatable_items' => 0,
            'internal_links' => 0,
            'translatable_titles' => 0,
            'by_type' => array(
                'page' => 0,
                'post' => 0,
                'custom' => 0,
                'category' => 0,
                'tag' => 0
            ),
            'menus_with_translations' => 0
        );

        foreach ($scan_results as $result) {
            if (isset($result['error'])) {
                continue;
            }

            $summary['total_items'] += $result['total_items'] ?? 0;
            $summary['translatable_items'] += $result['translatable_items'] ?? 0;
            
            if (!empty($result['summary'])) {
                $summary['internal_links'] += $result['summary']['total_internal_links'] ?? 0;
                $summary['translatable_titles'] += $result['summary']['translatable_titles'] ?? 0;
                $summary['by_type']['page'] += $result['summary']['page_links'] ?? 0;
                $summary['by_type']['post'] += $result['summary']['post_links'] ?? 0;
                $summary['by_type']['custom'] += $result['summary']['custom_links'] ?? 0;
            }

            if (($result['translatable_items'] ?? 0) > 0) {
                $summary['menus_with_translations']++;
            }
        }

        return $summary;
    }
}