<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Link_Manager {
    
    private static $instance = null;
    private $link_scanner;
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->link_scanner = CGT_Link_Scanner::get_instance();
    }

    /**
     * Get translated pages with filtering options (Performance Optimized)
     *
     * @param array $args Query arguments
     * @return array Array with posts and pagination info
     */
    public function get_translated_pages($args = array()) {
        $defaults = array(
            'language' => '',
            'post_type' => '',
            'search' => '',
            'page' => 1,
            'posts_per_page' => 20,
            'orderby' => 'date',
            'order' => 'DESC'
        );

        $args = wp_parse_args($args, $defaults);

        // Use optimized custom SQL query for better performance
        $posts_data = $this->get_translated_pages_optimized($args);
        
        // Create mock WP_Query object for compatibility
        $query = new WP_Query();
        $query->posts = $posts_data['posts'];
        $query->found_posts = $posts_data['total'];
        $query->max_num_pages = ceil($posts_data['total'] / $args['posts_per_page']);
        $query->post_count = count($posts_data['posts']);

        return array(
            'posts' => $query->posts,
            'total_posts' => $query->found_posts,
            'total_pages' => $query->max_num_pages,
            'current_page' => $args['page']
        );
    }

    /**
     * Optimized SQL query for translated pages (Performance Improvement)
     */
    private function get_translated_pages_optimized($args) {
        global $wpdb;
        
        // Cache key for results
        $cache_key = 'cgt_translated_pages_' . md5(serialize($args));
        $cached_result = get_transient($cache_key);
        
        if ($cached_result !== false) {
            return $cached_result;
        }
        
        // Build post type filter
        $post_types = array('page', 'post');
        if (!empty($args['post_type'])) {
            $post_types = array($args['post_type']);
        }
        $post_types_sql = "'" . implode("','", array_map('esc_sql', $post_types)) . "'";
        
        // Build where conditions
        $where_conditions = array();
        $where_conditions[] = "p.post_status IN ('publish', 'draft', 'private')";
        $where_conditions[] = "p.post_type IN ({$post_types_sql})";
        
        // Language filter
        if (!empty($args['language'])) {
            $language = esc_sql($args['language']);
            $where_conditions[] = "EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} pm_lang 
                WHERE pm_lang.post_id = p.ID 
                AND pm_lang.meta_key = '_cgt_current_language' 
                AND pm_lang.meta_value = '{$language}'
            )";
        }
        
        // Search filter
        if (!empty($args['search'])) {
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $where_conditions[] = $wpdb->prepare("p.post_title LIKE %s", $search);
        }
        
        // Main query with JOIN optimization
        $where_sql = implode(' AND ', $where_conditions);
        $order = strtoupper($args['order']) === 'DESC' ? 'DESC' : 'ASC';
        $orderby = $args['orderby'] === 'date' ? 'p.post_date' : 'p.post_title';
        
        $limit = intval($args['posts_per_page']);
        $offset = ($args['page'] - 1) * $limit;
        
        // Optimized query using single JOIN instead of multiple meta_queries
        $sql = "
            SELECT DISTINCT p.*
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE {$where_sql}
            AND (
                (pm.meta_key = '_cgt_translated_page' AND pm.meta_value = '1')
                OR (pm.meta_key = '_cgt_translations' AND pm.meta_value != '' AND pm.meta_value IS NOT NULL)
            )
            ORDER BY {$orderby} {$order}
            LIMIT {$limit} OFFSET {$offset}
        ";
        
        // Count query for pagination
        $count_sql = "
            SELECT COUNT(DISTINCT p.ID)
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE {$where_sql}
            AND (
                (pm.meta_key = '_cgt_translated_page' AND pm.meta_value = '1')
                OR (pm.meta_key = '_cgt_translations' AND pm.meta_value != '' AND pm.meta_value IS NOT NULL)
            )
        ";
        
        $posts = $wpdb->get_results($sql);
        $total = $wpdb->get_var($count_sql);
        
        $result = array(
            'posts' => $posts,
            'total' => intval($total)
        );
        
        // Cache results for 5 minutes
        set_transient($cache_key, $result, 300);
        
        return $result;
    }

    /**
     * Process selected pages for link scanning
     *
     * @param array $post_ids Array of post IDs to process
     * @return array Results array
     */
    public function process_selected_pages($post_ids) {
        $results = array();
        
        if (empty($post_ids) || !is_array($post_ids)) {
            return array('error' => 'No posts selected');
        }

        foreach ($post_ids as $post_id) {
            $post_id = intval($post_id);
            
            // Verify post exists and user can edit it
            if (!$this->can_edit_post($post_id)) {
                $results[] = array(
                    'post_id' => $post_id,
                    'error' => 'Insufficient permissions or post not found'
                );
                continue;
            }

            // Scan post for links
            $scan_result = $this->link_scanner->scan_post_links($post_id);
            $results[] = $scan_result;
        }

        return $results;
    }

    /**
     * Get link replacement preview for a specific post
     *
     * @param int $post_id The post ID
     * @return array Preview data
     */
    public function get_link_replacement_preview($post_id) {
        if (!$this->can_edit_post($post_id)) {
            return array('error' => 'Insufficient permissions');
        }

        return $this->link_scanner->scan_post_links($post_id);
    }

    /**
     * Apply link replacements to a post
     *
     * @param int $post_id The post ID
     * @param array $replacements Array of link replacements to apply
     * @return array Result array
     */
    public function apply_link_replacements($post_id, $replacements) {
        if (!$this->can_edit_post($post_id)) {
            return array('error' => 'Insufficient permissions');
        }

        $post = get_post($post_id);
        if (!$post) {
            return array('error' => 'Post not found');
        }

        $result = array(
            'post_id' => $post_id,
            'content_updated' => false,
            'acf_fields_updated' => array(),
            'total_replacements' => 0
        );

        // Prepare link mappings
        $link_mappings = array();
        foreach ($replacements as $replacement) {
            if (isset($replacement['apply']) && $replacement['apply'] === true) {
                $link_mappings[$replacement['original_url']] = $replacement['new_url'];
            }
        }

        if (empty($link_mappings)) {
            return array('error' => 'No replacements selected');
        }

        // Update post content
        $updated_content = $this->link_scanner->replace_links_in_content($post->post_content, $link_mappings);
        if ($updated_content !== $post->post_content) {
            $update_result = wp_update_post(array(
                'ID' => $post_id,
                'post_content' => $updated_content
            ));

            if (!is_wp_error($update_result)) {
                $result['content_updated'] = true;
                $result['total_replacements'] += count($link_mappings);
            }
        }

        // Update ACF fields if ACF is active
        if (function_exists('get_fields')) {
            $acf_updates = $this->update_acf_fields($post_id, $link_mappings);
            $result['acf_fields_updated'] = $acf_updates;
            $result['total_replacements'] += count($acf_updates);
        }

        return $result;
    }

    /**
     * Update ACF fields with link replacements
     *
     * @param int $post_id The post ID
     * @param array $link_mappings Array of URL mappings
     * @return array Updated field names
     */
    private function update_acf_fields($post_id, $link_mappings) {
        $updated_fields = array();
        
        if (!function_exists('get_fields') || !function_exists('update_field')) {
            return $updated_fields;
        }

        $fields = get_fields($post_id);
        if (!$fields) {
            return $updated_fields;
        }

        foreach ($fields as $field_name => $field_value) {
            $updated_value = $this->update_acf_value_recursive($field_value, $link_mappings);
            
            if ($updated_value !== $field_value) {
                update_field($field_name, $updated_value, $post_id);
                $updated_fields[] = $field_name;
            }
        }

        return $updated_fields;
    }

    /**
     * Recursively update ACF field values
     *
     * @param mixed $value The field value
     * @param array $link_mappings Array of URL mappings
     * @return mixed Updated value
     */
    private function update_acf_value_recursive($value, $link_mappings) {
        if (is_string($value)) {
            return $this->link_scanner->replace_links_in_content($value, $link_mappings);
        } elseif (is_array($value)) {
            foreach ($value as $key => $sub_value) {
                $value[$key] = $this->update_acf_value_recursive($sub_value, $link_mappings);
            }
        }

        return $value;
    }

    /**
     * Generate CSV report of scanning results
     *
     * @param array $results Array of scan results
     * @return string CSV content
     */
    public function generate_csv_report($results) {
        $csv_data = array();
        
        // CSV Headers
        $csv_data[] = array(
            'Post ID',
            'Post Title',
            'Post Language',
            'Source',
            'Link Text',
            'Original URL',
            'Translated URL',
            'Has Translation',
            'Target Post ID'
        );

        foreach ($results as $result) {
            if (isset($result['error'])) {
                $csv_data[] = array(
                    $result['post_id'] ?? 'N/A',
                    'ERROR: ' . $result['error'],
                    '', '', '', '', '', '', ''
                );
                continue;
            }

            $all_links = array_merge(
                $result['content_links'] ?? array(),
                $result['acf_links'] ?? array()
            );

            if (empty($all_links)) {
                $csv_data[] = array(
                    $result['post_id'],
                    $result['post_title'],
                    $result['post_language'],
                    'No links found',
                    '', '', '', '', ''
                );
                continue;
            }

            foreach ($all_links as $link) {
                $csv_data[] = array(
                    $result['post_id'],
                    $result['post_title'],
                    $result['post_language'],
                    $link['source'],
                    $link['link_text'],
                    $link['url'],
                    $link['translated_url'] ?? '',
                    $link['has_translation'] ? 'Yes' : 'No',
                    $link['post_id'] ?? ''
                );
            }
        }

        return $this->array_to_csv($csv_data);
    }

    /**
     * Convert array to CSV string
     *
     * @param array $data The data array
     * @return string CSV string
     */
    private function array_to_csv($data) {
        $output = '';
        
        foreach ($data as $row) {
            $escaped_row = array();
            foreach ($row as $field) {
                // Escape fields containing commas, quotes, or newlines
                if (strpos($field, ',') !== false || strpos($field, '"') !== false || strpos($field, "\n") !== false) {
                    $field = '"' . str_replace('"', '""', $field) . '"';
                }
                $escaped_row[] = $field;
            }
            $output .= implode(',', $escaped_row) . "\n";
        }

        return $output;
    }

    /**
     * Get available languages from translated posts (Cached)
     *
     * @return array Array of language codes
     */
    public function get_available_languages() {
        // Use transient cache for 30 minutes
        $cache_key = 'cgt_available_languages';
        $languages = get_transient($cache_key);
        
        if ($languages === false) {
            global $wpdb;

            $languages = $wpdb->get_col("
                SELECT DISTINCT meta_value 
                FROM {$wpdb->postmeta} 
                WHERE meta_key = '_cgt_current_language' 
                AND meta_value != ''
                ORDER BY meta_value
            ");

            $languages = $languages ? $languages : array();
            
            // Cache for 30 minutes
            set_transient($cache_key, $languages, 1800);
        }

        return $languages;
    }

    /**
     * Get available post types with translated posts (Cached)
     *
     * @return array Array of post types
     */
    public function get_available_post_types() {
        // Use transient cache for 30 minutes
        $cache_key = 'cgt_available_post_types';
        $post_types = get_transient($cache_key);
        
        if ($post_types === false) {
            global $wpdb;

            $post_types = $wpdb->get_col("
                SELECT DISTINCT p.post_type 
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                WHERE pm.meta_key = '_cgt_translated_page'
                AND pm.meta_value = '1'
                AND p.post_status IN ('publish', 'draft', 'private')
                ORDER BY p.post_type
            ");

            $post_types = $post_types ? $post_types : array();
            
            // Cache for 30 minutes
            set_transient($cache_key, $post_types, 1800);
        }

        return $post_types;
    }

    /**
     * Clear all cached data (should be called when new translations are created)
     */
    public static function clear_cache() {
        delete_transient('cgt_available_languages');
        delete_transient('cgt_available_post_types');
        
        // Clear all page caches
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cgt_translated_pages_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_cgt_translated_pages_%'");
    }

    /**
     * Check if user can edit a specific post
     *
     * @param int $post_id The post ID
     * @return bool True if user can edit
     */
    private function can_edit_post($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return false;
        }

        return current_user_can('edit_post', $post_id);
    }

    /**
     * Get link scanning statistics
     *
     * @param array $results Array of scan results
     * @return array Statistics array
     */
    public function get_scanning_statistics($results) {
        return $this->link_scanner->generate_scan_summary($results);
    }

    /**
     * Batch process multiple posts with progress tracking
     *
     * @param array $post_ids Array of post IDs
     * @param callable $progress_callback Callback function for progress updates
     * @return array Results array
     */
    public function batch_process_posts($post_ids, $progress_callback = null) {
        $results = array();
        $total = count($post_ids);
        
        foreach ($post_ids as $index => $post_id) {
            $result = $this->link_scanner->scan_post_links($post_id);
            $results[] = $result;
            
            if ($progress_callback && is_callable($progress_callback)) {
                call_user_func($progress_callback, $index + 1, $total, $result);
            }
        }

        return $results;
    }

    /**
     * Validate and sanitize replacement data
     *
     * @param array $replacements Raw replacement data
     * @return array Sanitized replacement data
     */
    public function validate_replacements($replacements) {
        $validated = array();
        
        if (!is_array($replacements)) {
            return $validated;
        }

        foreach ($replacements as $replacement) {
            if (!isset($replacement['original_url']) || !isset($replacement['new_url'])) {
                continue;
            }

            $validated[] = array(
                'original_url' => esc_url_raw($replacement['original_url']),
                'new_url' => esc_url_raw($replacement['new_url']),
                'apply' => !empty($replacement['apply'])
            );
        }

        return $validated;
    }
}