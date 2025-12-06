<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Menu_Manager {
    private static $instance = null;
    private $menu_scanner;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->menu_scanner = CGT_Menu_Scanner::get_instance();
        
        // Hook into WordPress menu system
        add_filter('wp_nav_menu_objects', array($this, 'translate_menu_items'), 10, 2);
        add_action('wp_nav_menu_item_custom_fields', array($this, 'add_menu_translation_fields'), 10, 4);
        
        // AJAX handler for saving title translation method
        add_action('wp_ajax_cgt_save_menu_title_method', array($this, 'handle_save_title_method'));
    }
    
    /**
     * AJAX handler to save menu title translation method
     */
    public function handle_save_title_method() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'cgt_menu_translations_nonce')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $method = isset($_POST['method']) ? sanitize_text_field($_POST['method']) : 'page_title';
        
        // Validate method
        $allowed_methods = array('page_title', 'ai_translate', 'both', 'keep_original');
        if (!in_array($method, $allowed_methods)) {
            $method = 'page_title';
        }
        
        // Save option
        update_option('cgt_menu_title_translation_method', $method);
        
        cgt_log("Menu title translation method saved: {$method}");
        
        wp_send_json_success(array(
            'method' => $method,
            'message' => 'Settings saved successfully'
        ));
    }

    /**
     * Get menus available for translation
     *
     * @param array $args Query arguments
     * @return array Array with menus and pagination info
     */
    public function get_available_menus($args = array()) {
        $defaults = array(
            'search' => '',
            'page' => 1,
            'menus_per_page' => 20,
            'orderby' => 'name',
            'order' => 'ASC'
        );

        $args = wp_parse_args($args, $defaults);
        $all_menus = wp_get_nav_menus();
        $filtered_menus = array();

        // Apply search filter
        foreach ($all_menus as $menu) {
            if (empty($args['search']) || 
                stripos($menu->name, $args['search']) !== false ||
                stripos($menu->slug, $args['search']) !== false) {
                $filtered_menus[] = $menu;
            }
        }

        // Apply sorting
        if ($args['orderby'] === 'name') {
            usort($filtered_menus, function($a, $b) use ($args) {
                $result = strcmp($a->name, $b->name);
                return $args['order'] === 'DESC' ? -$result : $result;
            });
        }

        // Apply pagination
        $total_menus = count($filtered_menus);
        $offset = ($args['page'] - 1) * $args['menus_per_page'];
        $menus = array_slice($filtered_menus, $offset, $args['menus_per_page']);

        return array(
            'menus' => $menus,
            'total_menus' => $total_menus,
            'total_pages' => ceil($total_menus / $args['menus_per_page']),
            'current_page' => $args['page']
        );
    }

    /**
     * Create a translated version of a menu
     *
     * @param int $original_menu_id Original menu ID
     * @param string $target_language Target language code
     * @param string $new_menu_name Optional custom name for translated menu
     * @return array Result array with success status and details
     */
    public function create_translated_menu($original_menu_id, $target_language, $new_menu_name = '') {
        $original_menu = wp_get_nav_menu_object($original_menu_id);
        
        if (!$original_menu || is_wp_error($original_menu)) {
            return array(
                'success' => false,
                'error' => 'Original menu not found'
            );
        }

        // Check if translation already exists
 

        // Generate translated menu name
        if (empty($new_menu_name)) {
            $language_suffix = strtoupper($target_language);
            $new_menu_name = $original_menu->name . ' (' . $language_suffix . ')';
        }

        // Create new menu
        $new_menu_id = wp_create_nav_menu($new_menu_name);
        
        if (is_wp_error($new_menu_id)) {
            return array(
                'success' => false,
                'error' => 'Failed to create menu: ' . $new_menu_id->get_error_message()
            );
        }

        // Get original menu items
        $original_items = wp_get_nav_menu_items($original_menu_id);
        
        if (!$original_items) {
            // Delete the empty menu we just created
            wp_delete_nav_menu($new_menu_id);
            return array(
                'success' => false,
                'error' => 'Original menu has no items'
            );
        }

        // Process menu items
        $translation_results = $this->process_menu_items_translation($original_items, $new_menu_id, $target_language);

        // Save menu translation relationship
        $this->save_menu_translation_relationship($original_menu_id, $new_menu_id, $target_language);

        // Log the operation
        cgt_log("Created translated menu '{$new_menu_name}' (ID: {$new_menu_id}) for language '{$target_language}'");

        return array(
            'success' => true,
            'translated_menu_id' => $new_menu_id,
            'translated_menu_name' => $new_menu_name,
            'target_language' => $target_language,
            'items_processed' => $translation_results['total_items'],
            'items_translated' => $translation_results['translated_items'],
            'items_with_errors' => $translation_results['error_items'],
            'details' => $translation_results['details']
        );
    }

    /**
     * Process translation of menu items
     *
     * @param array $original_items Original menu items
     * @param int $new_menu_id New menu ID
     * @param string $target_language Target language
     * @return array Processing results
     */
    private function process_menu_items_translation($original_items, $new_menu_id, $target_language) {
        $results = array(
            'total_items' => count($original_items),
            'translated_items' => 0,
            'error_items' => 0,
            'details' => array()
        );

        // Create a mapping of original item IDs to new item IDs for parent relationships
        $item_id_mapping = array();

        // Sort items by menu order to maintain hierarchy
        usort($original_items, function($a, $b) {
            return $a->menu_order - $b->menu_order;
        });

        foreach ($original_items as $original_item) {
            $translation_result = $this->translate_single_menu_item($original_item, $new_menu_id, $target_language, $item_id_mapping);
            
            $results['details'][] = $translation_result;
            
            if ($translation_result['success']) {
                $results['translated_items']++;
                // Update the mapping for parent relationships
                $item_id_mapping[$original_item->ID] = $translation_result['new_item_id'];
            } else {
                $results['error_items']++;
            }
        }

        return $results;
    }

    /**
     * Translate a single menu item
     *
     * @param object $original_item Original menu item
     * @param int $new_menu_id Target menu ID
     * @param string $target_language Target language
     * @param array $item_id_mapping Mapping of original to new item IDs
     * @return array Translation result
     */
    private function translate_single_menu_item($original_item, $new_menu_id, $target_language, $item_id_mapping) {
        $result = array(
            'original_item_id' => $original_item->ID,
            'original_title' => $original_item->title,
            'original_url' => $original_item->url,
            'success' => false,
            'new_item_id' => null,
            'translated_url' => null,
            'translated_title' => null,
            'translation_type' => null,
            'error' => null
        );

        // Get translation information
        $translation_info = $this->menu_scanner->find_translated_menu_item($original_item, $target_language);

        // Prepare menu item data
        $menu_item_data = array(
            'menu-item-object-id' => $original_item->object_id,
            'menu-item-object' => $original_item->object,
            'menu-item-parent-id' => 0, // Will be set later if needed
            'menu-item-position' => $original_item->menu_order,
            'menu-item-type' => $original_item->type,
            'menu-item-title' => $original_item->title,
            'menu-item-url' => $original_item->url,
            'menu-item-description' => $original_item->description,
            'menu-item-attr-title' => $original_item->attr_title,
            'menu-item-target' => $original_item->target,
            'menu-item-classes' => implode(' ', $original_item->classes),
            'menu-item-xfn' => $original_item->xfn,
            'menu-item-status' => 'publish'
        );

        // Handle parent relationship
        if ($original_item->menu_item_parent && isset($item_id_mapping[$original_item->menu_item_parent])) {
            $menu_item_data['menu-item-parent-id'] = $item_id_mapping[$original_item->menu_item_parent];
        }

        // Apply translations
        if ($translation_info['translation_found']) {
            $menu_item_data['menu-item-url'] = $translation_info['translated_url'];
            $result['translated_url'] = $translation_info['translated_url'];
            $result['translation_type'] = $translation_info['translation_type'];
        }

        if ($translation_info['translated_title']) {
            $menu_item_data['menu-item-title'] = $translation_info['translated_title'];
            $result['translated_title'] = $translation_info['translated_title'];
        }

        // Create the menu item
        $new_item_id = wp_update_nav_menu_item($new_menu_id, 0, $menu_item_data);

        if (is_wp_error($new_item_id)) {
            $result['error'] = $new_item_id->get_error_message();
            return $result;
        }

        // Save item translation relationship
        $this->save_menu_item_translation_relationship(
            $original_item->ID, 
            $new_item_id, 
            $target_language, 
            $result['translation_type'] ?: 'custom'
        );

        $result['success'] = true;
        $result['new_item_id'] = $new_item_id;

        return $result;
    }

    /**
     * Save menu translation relationship to database
     *
     * @param int $original_menu_id Original menu ID
     * @param int $translated_menu_id Translated menu ID
     * @param string $language_code Language code
     * @return bool Success status
     */
    private function save_menu_translation_relationship($original_menu_id, $translated_menu_id, $language_code) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'cgt_menu_translations';

        $result = $wpdb->insert(
            $table_name,
            array(
                'original_menu_id' => $original_menu_id,
                'translated_menu_id' => $translated_menu_id,
                'language_code' => $language_code,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%d', '%s', '%s')
        );

        return $result !== false;
    }

    /**
     * Save menu item translation relationship to database
     *
     * @param int $original_item_id Original item ID
     * @param int $translated_item_id Translated item ID
     * @param string $language_code Language code
     * @param string $item_type Item type
     * @return bool Success status
     */
    private function save_menu_item_translation_relationship($original_item_id, $translated_item_id, $language_code, $item_type) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'cgt_menu_item_translations';

        $result = $wpdb->insert(
            $table_name,
            array(
                'original_item_id' => $original_item_id,
                'translated_item_id' => $translated_item_id,
                'language_code' => $language_code,
                'item_type' => $item_type,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%d', '%s', '%s', '%s')
        );

        return $result !== false;
    }

    /**
     * Get translated menu ID for a specific language
     *
     * @param int $original_menu_id Original menu ID
     * @param string $language_code Language code
     * @return int|null Translated menu ID or null if not found
     */
    public function get_translated_menu_id($original_menu_id, $language_code) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'cgt_menu_translations';

        $translated_menu_id = $wpdb->get_var($wpdb->prepare(
            "SELECT translated_menu_id 
             FROM {$table_name} 
             WHERE original_menu_id = %d AND language_code = %s",
            $original_menu_id,
            $language_code
        ));

        return $translated_menu_id ? intval($translated_menu_id) : null;
    }

    /**
     * Get menu by language for a specific location
     *
     * @param string $location Menu location
     * @param string $language_code Language code
     * @return object|null Menu object or null if not found
     */
    public function get_menu_by_language($location, $language_code) {
        $menu_locations = get_nav_menu_locations();
        
        if (!isset($menu_locations[$location])) {
            return null;
        }

        $original_menu_id = $menu_locations[$location];
        
        // If requesting default language, return original menu
        if ($language_code === 'en') {
            return wp_get_nav_menu_object($original_menu_id);
        }

        // Look for translated menu
        $translated_menu_id = $this->get_translated_menu_id($original_menu_id, $language_code);
        
        if ($translated_menu_id) {
            return wp_get_nav_menu_object($translated_menu_id);
        }

        // Fallback to original menu
        return wp_get_nav_menu_object($original_menu_id);
    }

    /**
     * Assign menu to language (for theme location)
     *
     * @param string $location Menu location
     * @param int $menu_id Menu ID
     * @param string $language_code Language code
     * @return bool Success status
     */
    public function assign_menu_to_language($location, $menu_id, $language_code) {
        // Store language-specific menu assignments
        $language_menus = get_option('cgt_language_menus', array());
        
        if (!isset($language_menus[$language_code])) {
            $language_menus[$language_code] = array();
        }
        
        $language_menus[$language_code][$location] = $menu_id;
        
        return update_option('cgt_language_menus', $language_menus);
    }

    /**
     * Filter menu objects for language-specific display
     *
     * @param array $items Menu items
     * @param object $args Menu arguments
     * @return array Filtered menu items
     */
    public function translate_menu_items($items, $args) {
        // Get current language
        $current_language = $this->get_current_language();
        
        // If default language, return items as-is
        if ($current_language === 'en') {
            return $items;
        }

        // Check if we have language-specific menu assignments
        $language_menus = get_option('cgt_language_menus', array());
        
        if (isset($language_menus[$current_language][$args->theme_location])) {
            // Language-specific menu is assigned, WordPress will handle it
            return $items;
        }

        // No language-specific menu, try to translate items on-the-fly
        foreach ($items as &$item) {
            $translation_info = $this->menu_scanner->find_translated_menu_item($item, $current_language);
            
            if ($translation_info['translation_found']) {
                $item->url = $translation_info['translated_url'];
            }
            
            if ($translation_info['translated_title']) {
                $item->title = $translation_info['translated_title'];
            }
        }

        return $items;
    }

    /**
     * Add translation fields to menu item edit interface
     *
     * @param int $item_id Menu item ID
     * @param object $item Menu item object
     * @param int $depth Item depth
     * @param object $args Menu arguments
     */
    public function add_menu_translation_fields($item_id, $item, $depth, $args) {
        // Get translation status for this item
        $translation_status = $this->get_menu_item_translation_status($item_id);
        
        echo '<p class="field-cgt-translation description description-wide">';
        echo '<label for="edit-menu-item-cgt-translation-' . $item_id . '">';
        echo __('Translation Status', 'cgt-translate') . '<br />';
        
        if (!empty($translation_status)) {
            echo '<span style="color: #46b450;">✓ Translated to: ' . implode(', ', array_keys($translation_status)) . '</span>';
        } else {
            echo '<span style="color: #dc3232;">○ No translations</span>';
        }
        
        echo '</label>';
        echo '</p>';
    }


    /**
     * Delete a translated menu and its relationships
     *
     * @param int $translated_menu_id Translated menu ID
     * @return array Result array
     */
    public function delete_translated_menu($translated_menu_id) {
        global $wpdb;

        // Get menu info
        $menu = wp_get_nav_menu_object($translated_menu_id);
        if (!$menu) {
            return array(
                'success' => false,
                'error' => 'Menu not found'
            );
        }

        // Delete menu items translation relationships
        $table_items = $wpdb->prefix . 'cgt_menu_item_translations';
        $menu_items = wp_get_nav_menu_items($translated_menu_id);
        
        if ($menu_items) {
            foreach ($menu_items as $item) {
                $wpdb->delete($table_items, array('translated_item_id' => $item->ID), array('%d'));
            }
        }

        // Delete menu translation relationship
        $table_menus = $wpdb->prefix . 'cgt_menu_translations';
        $wpdb->delete($table_menus, array('translated_menu_id' => $translated_menu_id), array('%d'));

        // Delete the actual menu
        $result = wp_delete_nav_menu($translated_menu_id);

        if (is_wp_error($result)) {
            return array(
                'success' => false,
                'error' => $result->get_error_message()
            );
        }

        return array(
            'success' => true,
            'message' => 'Translated menu deleted successfully'
        );
    }

    /**
     * Get current language code
     *
     * @return string Language code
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
     * Get available languages from translated posts
     *
     * @return array Array of language codes
     */
    public function get_available_languages() {
        global $wpdb;

        $languages = $wpdb->get_col("
            SELECT DISTINCT meta_value 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_cgt_current_language' 
            AND meta_value != ''
            ORDER BY meta_value
        ");

        return $languages ? $languages : array('en', 'es');
    }

    /**
     * Get menu translation statistics
     *
     * @param array $results Array of menu scan results
     * @return array Statistics array
     */
    public function get_menu_statistics($results) {
        return $this->menu_scanner->generate_scan_summary($results);
    }

    /**
     * Get translation status for a menu item
     *
     * @param int $item_id Menu item ID
     * @return array Translation status by language
     */
    private function get_menu_item_translation_status($item_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'cgt_menu_item_translations';
        
        // Check if table exists before querying
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_name}'") == $table_name;
        if (!$table_exists) {
            cgt_log("Menu item translations table does not exist: {$table_name}");
            return array(); // Return empty array if table doesn't exist
        }
        
        $translations = $wpdb->get_results($wpdb->prepare(
            "SELECT language_code, translated_item_id, item_type 
             FROM {$table_name} 
             WHERE original_item_id = %d",
            $item_id
        ));

        $status = array();
        foreach ($translations as $translation) {
            $status[$translation->language_code] = array(
                'translated_item_id' => $translation->translated_item_id,
                'item_type' => $translation->item_type
            );
        }

        return $status;
    }
}