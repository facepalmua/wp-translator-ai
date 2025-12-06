<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CGT String Manager
 * 
 * Manages string translations in custom database tables
 * Handles CRUD operations for translatable strings and their translations
 */
class CGT_String_Manager {
    private static $instance = null;
    
    // Database table names
    private $strings_table;
    private $translations_table;
    
    private function __construct() {
        global $wpdb;
        $this->strings_table = $wpdb->prefix . 'cgt_strings';
        $this->translations_table = $wpdb->prefix . 'cgt_string_translations';
        
        // Create tables on initialization
        $this->create_tables();
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Create database tables for string management
     */
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Strings table
        $strings_sql = "CREATE TABLE IF NOT EXISTS {$this->strings_table} (
            id int(11) NOT NULL AUTO_INCREMENT,
            string_id varchar(32) NOT NULL,
            original_string text NOT NULL,
            context varchar(255) DEFAULT '',
            text_domain varchar(100) DEFAULT '',
            source_type enum('plugin', 'theme') DEFAULT 'plugin',
            source_name varchar(255) DEFAULT '',
            source_file varchar(500) DEFAULT '',
            line_number int(11) DEFAULT 0,
            function_name varchar(50) DEFAULT '',
            first_seen datetime DEFAULT CURRENT_TIMESTAMP,
            last_seen datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            translation_count int(11) DEFAULT 0,
            status enum('active', 'inactive', 'deprecated') DEFAULT 'active',
            priority int(11) DEFAULT 0,
            notes text DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY unique_string (string_id),
            KEY idx_text_domain (text_domain),
            KEY idx_source_type (source_type),
            KEY idx_status (status),
            KEY idx_original_string (original_string(100))
        ) $charset_collate;";
        
        // String translations table
        $translations_sql = "CREATE TABLE IF NOT EXISTS {$this->translations_table} (
            id int(11) NOT NULL AUTO_INCREMENT,
            string_id varchar(32) NOT NULL,
            language_code varchar(10) NOT NULL,
            translated_string text NOT NULL,
            translation_method enum('manual', 'gpt', 'imported') DEFAULT 'manual',
            translator_id int(11) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            status enum('active', 'pending', 'review') DEFAULT 'active',
            confidence_score decimal(3,2) DEFAULT NULL,
            notes text DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY unique_translation (string_id, language_code),
            KEY idx_language (language_code),
            KEY idx_method (translation_method),
            KEY idx_status (status),
            FOREIGN KEY (string_id) REFERENCES {$this->strings_table}(string_id) ON DELETE CASCADE
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($strings_sql);
        dbDelta($translations_sql);
    }
    
    /**
     * Save scanned strings to database
     */
    public function save_scanned_strings($scan_results) {
        global $wpdb;
        
        $saved_count = 0;
        $updated_count = 0;
        
        foreach ($scan_results as $source_key => $source_data) {
            $source_type = ($source_key === 'theme') ? 'theme' : 'plugin';
            $source_name = $source_data['name'];
            $text_domain = $source_data['text_domain'];
            
            if (empty($source_data['strings'])) {
                continue;
            }
            
            foreach ($source_data['strings'] as $file_path => $file_strings) {
                foreach ($file_strings as $string_id => $string_data) {
                    $existing = $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$this->strings_table} WHERE string_id = %s",
                        $string_id
                    ));
                    
                    $data = [
                        'string_id' => $string_id,
                        'original_string' => $string_data['original'],
                        'context' => $string_data['context'],
                        'text_domain' => $text_domain,
                        'source_type' => $source_type,
                        'source_name' => $source_name,
                        'source_file' => $file_path,
                        'line_number' => $string_data['line'],
                        'function_name' => $string_data['function']
                    ];
                    
                    if ($existing) {
                        // Update last_seen
                        $wpdb->update(
                            $this->strings_table,
                            ['last_seen' => current_time('mysql')],
                            ['string_id' => $string_id]
                        );
                        $updated_count++;
                    } else {
                        // Insert new string
                        $wpdb->insert($this->strings_table, $data);
                        $saved_count++;
                    }
                }
            }
        }
        
        return [
            'saved' => $saved_count,
            'updated' => $updated_count
        ];
    }
    
    /**
     * Get paginated strings with filters
     */
    public function get_strings($args = []) {
        global $wpdb;
        
        $defaults = [
            'page' => 1,
            'per_page' => 20,
            'search' => '',
            'text_domain' => '',
            'source_type' => '',
            'status' => '',
            'has_translation' => '',
            'language' => '',
            'orderby' => 'last_seen',
            'order' => 'DESC'
        ];
        
        $args = array_merge($defaults, $args);
        
        // Build WHERE clause
        $where_conditions = ['1=1'];
        $where_values = [];
        
        if (!empty($args['search'])) {
            $where_conditions[] = "(original_string LIKE %s OR context LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($args['search']) . '%';
            $where_values[] = $search_term;
            $where_values[] = $search_term;
        }
        
        if (!empty($args['text_domain'])) {
            $where_conditions[] = "text_domain = %s";
            $where_values[] = $args['text_domain'];
        }
        
        if (!empty($args['source_type'])) {
            $where_conditions[] = "source_type = %s";
            $where_values[] = $args['source_type'];
        }
        
        if (!empty($args['status'])) {
            $where_conditions[] = "status = %s";
            $where_values[] = $args['status'];
        }
        
        // Handle translation filter
        if ($args['has_translation'] === 'yes') {
            $translation_join = "INNER JOIN {$this->translations_table} st ON s.string_id = st.string_id";
            if (!empty($args['language'])) {
                $translation_join .= $wpdb->prepare(" AND st.language_code = %s", $args['language']);
            }
        } elseif ($args['has_translation'] === 'no') {
            $translation_join = "LEFT JOIN {$this->translations_table} st ON s.string_id = st.string_id";
            $where_conditions[] = "st.string_id IS NULL";
        } else {
            $translation_join = "";
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Build ORDER BY clause
        $allowed_orderby = ['id', 'original_string', 'text_domain', 'source_type', 'last_seen', 'translation_count'];
        $orderby = in_array($args['orderby'], $allowed_orderby) ? $args['orderby'] : 'last_seen';
        $order = strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
        
        // Get total count
        $count_query = "SELECT COUNT(DISTINCT s.id) FROM {$this->strings_table} s {$translation_join} WHERE {$where_clause}";
        if (!empty($where_values)) {
            $count_query = $wpdb->prepare($count_query, $where_values);
        }
        $total_items = $wpdb->get_var($count_query);
        
        // Get paginated results
        $offset = ($args['page'] - 1) * $args['per_page'];
        $limit = $args['per_page'];
        
        $query = "SELECT DISTINCT s.* FROM {$this->strings_table} s {$translation_join} 
                  WHERE {$where_clause} 
                  ORDER BY s.{$orderby} {$order} 
                  LIMIT %d OFFSET %d";
        
        $query_values = array_merge($where_values, [$limit, $offset]);
        $prepared_query = $wpdb->prepare($query, $query_values);
        
        $strings = $wpdb->get_results($prepared_query);
        
        // Get translations for each string
        foreach ($strings as &$string) {
            $string->translations = $this->get_string_translations($string->string_id);
        }
        
        return [
            'strings' => $strings,
            'total_items' => $total_items,
            'total_pages' => ceil($total_items / $args['per_page']),
            'current_page' => $args['page']
        ];
    }
    
    /**
     * Get translations for a specific string
     */
    public function get_string_translations($string_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->translations_table} WHERE string_id = %s ORDER BY language_code",
            $string_id
        ));
    }
    
    /**
     * Save or update a string translation
     */
    public function save_translation($string_id, $language_code, $translated_string, $method = 'manual', $confidence_score = null) {
        global $wpdb;
        
        $data = [
            'string_id' => $string_id,
            'language_code' => $language_code,
            'translated_string' => $translated_string,
            'translation_method' => $method,
            'translator_id' => get_current_user_id(),
            'confidence_score' => $confidence_score
        ];
        
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->translations_table} WHERE string_id = %s AND language_code = %s",
            $string_id,
            $language_code
        ));
        
        if ($existing) {
            $result = $wpdb->update(
                $this->translations_table,
                $data,
                ['string_id' => $string_id, 'language_code' => $language_code]
            );
        } else {
            $result = $wpdb->insert($this->translations_table, $data);
        }
        
        if ($result !== false) {
            // Update translation count
            $this->update_translation_count($string_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete a translation
     */
    public function delete_translation($string_id, $language_code) {
        global $wpdb;
        
        $result = $wpdb->delete(
            $this->translations_table,
            ['string_id' => $string_id, 'language_code' => $language_code]
        );
        
        if ($result !== false) {
            $this->update_translation_count($string_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete translation by translation ID
     */
    public function delete_translation_by_id($translation_id) {
        global $wpdb;
        
        // First get the string_id to update the count later
        $translation = $wpdb->get_row($wpdb->prepare(
            "SELECT string_id FROM {$this->translations_table} WHERE id = %d",
            $translation_id
        ));
        
        if (!$translation) {
            return false;
        }
        
        $result = $wpdb->delete(
            $this->translations_table,
            ['id' => $translation_id]
        );
        
        if ($result !== false) {
            $this->update_translation_count($translation->string_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Delete entire string and all its translations
     */
    public function delete_string($string_id) {
        global $wpdb;
        
        // First delete all translations for this string
        $translations_deleted = $wpdb->delete(
            $this->translations_table,
            ['string_id' => $string_id]
        );
        
        // Then delete the string itself
        $string_deleted = $wpdb->delete(
            $this->strings_table,
            ['string_id' => $string_id]
        );
        
        if ($string_deleted !== false) {
            cgt_log("String deleted: {$string_id} with {$translations_deleted} translations");
            return true;
        }
        
        return false;
    }
    
    /**
     * Update translation count for a string
     */
    private function update_translation_count($string_id) {
        global $wpdb;
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->translations_table} WHERE string_id = %s AND status = 'active'",
            $string_id
        ));
        
        $wpdb->update(
            $this->strings_table,
            ['translation_count' => $count],
            ['string_id' => $string_id]
        );
    }
    
    /**
     * Get available text domains
     */
    public function get_text_domains() {
        global $wpdb;
        
        return $wpdb->get_col(
            "SELECT DISTINCT text_domain FROM {$this->strings_table} WHERE text_domain != '' ORDER BY text_domain"
        );
    }
    
    /**
     * Get translation statistics
     */
    public function get_translation_stats($language_code = null) {
        global $wpdb;
        
        $stats = [
            'total_strings' => 0,
            'translated_strings' => 0,
            'untranslated_strings' => 0,
            'by_source_type' => [],
            'by_text_domain' => [],
            'by_method' => []
        ];
        
        // Total strings
        $stats['total_strings'] = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->strings_table} WHERE status = 'active'"
        );
        
        if ($language_code) {
            // Translated strings for specific language
            $stats['translated_strings'] = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT s.string_id) FROM {$this->strings_table} s 
                 INNER JOIN {$this->translations_table} st ON s.string_id = st.string_id 
                 WHERE s.status = 'active' AND st.language_code = %s AND st.status = 'active'",
                $language_code
            ));
            
            // By translation method
            $methods = $wpdb->get_results($wpdb->prepare(
                "SELECT translation_method, COUNT(*) as count FROM {$this->translations_table} 
                 WHERE language_code = %s AND status = 'active' 
                 GROUP BY translation_method",
                $language_code
            ));
            
            foreach ($methods as $method) {
                $stats['by_method'][$method->translation_method] = $method->count;
            }
        } else {
            // Overall translated strings
            $stats['translated_strings'] = $wpdb->get_var(
                "SELECT COUNT(DISTINCT string_id) FROM {$this->translations_table} WHERE status = 'active'"
            );
        }
        
        $stats['untranslated_strings'] = $stats['total_strings'] - $stats['translated_strings'];
        
        // By source type
        $source_types = $wpdb->get_results(
            "SELECT source_type, COUNT(*) as count FROM {$this->strings_table} 
             WHERE status = 'active' GROUP BY source_type"
        );
        
        foreach ($source_types as $type) {
            $stats['by_source_type'][$type->source_type] = $type->count;
        }
        
        // By text domain
        $text_domains = $wpdb->get_results(
            "SELECT text_domain, COUNT(*) as count FROM {$this->strings_table} 
             WHERE status = 'active' AND text_domain != '' 
             GROUP BY text_domain ORDER BY count DESC LIMIT 10"
        );
        
        foreach ($text_domains as $domain) {
            $stats['by_text_domain'][$domain->text_domain] = $domain->count;
        }
        
        return $stats;
    }
    
    /**
     * Export strings to PO format
     */
    public function export_to_po($language_code, $text_domain = '') {
        global $wpdb;
        
        $where_clause = "s.status = 'active'";
        $where_values = [];
        
        if (!empty($text_domain)) {
            $where_clause .= " AND s.text_domain = %s";
            $where_values[] = $text_domain;
        }
        
        $query = "SELECT s.*, st.translated_string 
                  FROM {$this->strings_table} s 
                  LEFT JOIN {$this->translations_table} st ON s.string_id = st.string_id AND st.language_code = %s
                  WHERE {$where_clause} 
                  ORDER BY s.text_domain, s.source_file, s.line_number";
        
        $query_values = array_merge([$language_code], $where_values);
        $prepared_query = $wpdb->prepare($query, $query_values);
        
        $strings = $wpdb->get_results($prepared_query);
        
        // Generate PO content
        $po_content = $this->generate_po_content($strings, $language_code, $text_domain);
        
        return $po_content;
    }
    
    /**
     * Generate PO file content
     */
    private function generate_po_content($strings, $language_code, $text_domain) {
        $po_content = '';
        
        // PO header
        $po_content .= "# Translation file for " . ($text_domain ?: 'WordPress') . "\n";
        $po_content .= "# Language: {$language_code}\n";
        $po_content .= "# Generated: " . date('Y-m-d H:i:s') . "\n";
        $po_content .= "\n";
        
        $po_content .= "msgid \"\"\n";
        $po_content .= "msgstr \"\"\n";
        $po_content .= "\"Language: {$language_code}\\n\"\n";
        $po_content .= "\"MIME-Version: 1.0\\n\"\n";
        $po_content .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
        $po_content .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
        $po_content .= "\n";
        
        foreach ($strings as $string) {
            // Reference
            $po_content .= "#: {$string->source_file}:{$string->line_number}\n";
            
            // Context
            if (!empty($string->context)) {
                $po_content .= "msgctxt \"" . addslashes($string->context) . "\"\n";
            }
            
            // Original string
            $po_content .= "msgid \"" . addslashes($string->original_string) . "\"\n";
            
            // Translation
            $translation = $string->translated_string ?: '';
            $po_content .= "msgstr \"" . addslashes($translation) . "\"\n";
            $po_content .= "\n";
        }
        
        return $po_content;
    }
    
    /**
     * Clean up deprecated strings
     */
    public function cleanup_deprecated_strings($days_old = 30) {
        global $wpdb;
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days_old} days"));
        
        // Mark strings as deprecated if not seen recently
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$this->strings_table} SET status = 'deprecated' 
             WHERE last_seen < %s AND status = 'active'",
            $cutoff_date
        ));
        
        return $updated;
    }
}