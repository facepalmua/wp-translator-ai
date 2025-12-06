<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Link_Scanner {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Constructor
    }

    /**
     * Scan a post for internal links in content and ACF fields
     *
     * @param int $post_id The post ID to scan
     * @return array Array of found links with their details
     */
    public function scan_post_links($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return array('error' => 'Post not found');
        }

        $results = array(
            'post_id' => $post_id,
            'post_title' => $post->post_title,
            'post_language' => $this->get_post_language($post_id),
            'content_links' => array(),
            'acf_links' => array(),
            'total_links' => 0,
            'replaceable_links' => 0
        );

        // Scan post content
        $content_links = $this->extract_internal_links($post->post_content, 'content');
        $results['content_links'] = $content_links;

        // Scan ACF fields if ACF is active
        $acf_links = array();
        if (function_exists('get_fields')) {
            $acf_links = $this->scan_acf_fields($post_id);
        }
        $results['acf_links'] = $acf_links;

        // Process links to find translated versions
        $all_links = array_merge($content_links, $acf_links);
        $target_language = $results['post_language'];
        
        foreach ($all_links as &$link) {
            $translated_url = $this->find_translated_page_url($link['url'], $target_language);
            if ($translated_url && $translated_url !== $link['url']) {
                $link['translated_url'] = $translated_url;
                $link['has_translation'] = true;
                $results['replaceable_links']++;
            } else {
                $link['has_translation'] = false;
            }
        }

        $results['content_links'] = array_slice($all_links, 0, count($content_links));
        $results['acf_links'] = array_slice($all_links, count($content_links));
        $results['total_links'] = count($all_links);

        return $results;
    }

    /**
     * Extract internal links from content
     *
     * @param string $content The content to scan
     * @param string $source The source type (content, acf_field_name)
     * @return array Array of found links
     */
    public function extract_internal_links($content, $source = 'content') {
        $links = array();
        
        if (empty($content) || !is_string($content)) {
            return $links;
        }

        // Extract all <a> tags with href attributes
        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/i', $content, $matches, PREG_SET_ORDER);

        $site_url = home_url();
        $site_domain = parse_url($site_url, PHP_URL_HOST);

        foreach ($matches as $match) {
            $url = $match[1];
            $link_text = strip_tags($match[2]);
            $original_html = $match[0];

            // Check if this is an internal link
            if ($this->is_internal_link($url, $site_url, $site_domain)) {
                $normalized_url = $this->normalize_url($url, $site_url);
                
                $links[] = array(
                    'url' => $normalized_url,
                    'link_text' => $link_text,
                    'original_html' => $original_html,
                    'source' => $source,
                    'post_id' => $this->url_to_post_id($normalized_url)
                );
            }
        }

        return $links;
    }

    /**
     * Scan ACF fields for links
     *
     * @param int $post_id The post ID
     * @return array Array of found links
     */
    public function scan_acf_fields($post_id) {
        $links = array();
        
        if (!function_exists('get_fields')) {
            return $links;
        }

        $fields = get_fields($post_id);
        if (!$fields) {
            return $links;
        }

        foreach ($fields as $field_name => $field_value) {
            $field_links = $this->scan_acf_value_recursive($field_value, $field_name);
            $links = array_merge($links, $field_links);
        }

        return $links;
    }

    /**
     * Recursively scan ACF field values for links
     *
     * @param mixed $value The field value
     * @param string $field_name The field name
     * @return array Array of found links
     */
    private function scan_acf_value_recursive($value, $field_name) {
        $links = array();

        if (is_string($value)) {
            // Scan string values for links
            $links = $this->extract_internal_links($value, 'acf_' . $field_name);
        } elseif (is_array($value)) {
            // Handle repeater fields, flexible content, etc.
            foreach ($value as $key => $sub_value) {
                $sub_field_name = $field_name . '[' . $key . ']';
                $sub_links = $this->scan_acf_value_recursive($sub_value, $sub_field_name);
                $links = array_merge($links, $sub_links);
            }
        }

        return $links;
    }

    /**
     * Find translated URL for a given URL and target language
     *
     * @param string $original_url The original URL
     * @param string $target_language The target language code
     * @return string|false The translated URL or false if not found
     */
    public function find_translated_page_url($original_url, $target_language) {
        $post_id = $this->url_to_post_id($original_url);
        
        if (!$post_id) {
            return false;
        }

        // Get the original post's translations
        $translations = get_post_meta($post_id, '_cgt_translations', true);
        if (!$translations || !is_array($translations)) {
            // This might be a translated page, check for original post
            $original_post_id = get_post_meta($post_id, '_cgt_original_post_id', true);
            if ($original_post_id) {
                $translations = get_post_meta($original_post_id, '_cgt_translations', true);
                if ($translations && is_array($translations)) {
                    // Add the original post to the translations array
                    $translations[] = $original_post_id;
                }
            }
        }

        if (!$translations || !is_array($translations)) {
            return false;
        }

        // Find translation in target language
        foreach ($translations as $translated_id) {
            $translated_language = get_post_meta($translated_id, '_cgt_current_language', true);
            
            // Also check Polylang if available
            if (function_exists('pll_get_post_language')) {
                $pll_language = pll_get_post_language($translated_id);
                if ($pll_language) {
                    $translated_language = $pll_language;
                }
            }

            if ($translated_language === $target_language) {
                return $this->get_post_url($translated_id);
            }
        }

        return false;
    }

    /**
     * Replace links in content with new URLs (ensures trailing slashes to avoid 301 redirects)
     *
     * @param string $content The original content
     * @param array $link_mappings Array of original_url => new_url mappings
     * @return string The updated content
     */
    public function replace_links_in_content($content, $link_mappings) {
        if (empty($content) || empty($link_mappings)) {
            if (function_exists('cgt_log')) {
                cgt_log("LINK REPLACEMENT: Empty content or mappings - content empty: " . (empty($content) ? 'YES' : 'NO') . ", mappings empty: " . (empty($link_mappings) ? 'YES' : 'NO'));
            }
            return $content;
        }

        $original_content = $content;
        $replacements_made = 0;

        if (function_exists('cgt_log')) {
            cgt_log("LINK REPLACEMENT: Starting with " . count($link_mappings) . " mappings");
            cgt_log("LINK REPLACEMENT: Content length: " . strlen($content));
        }

        foreach ($link_mappings as $original_url => $new_url) {
            // CRITICAL: Ensure new URL has trailing slash to prevent 301 redirects
            $new_url = trailingslashit($new_url);
            
            if (function_exists('cgt_log')) {
                cgt_log("LINK REPLACEMENT: Attempting to replace '{$original_url}' with '{$new_url}' (trailing slash enforced)");
            }

            // Use multiple replacement strategies for better success rate
            $before_replacement = $content;
            
            // Strategy 1: Basic string replacement for exact matches
            $content = str_replace(
                'href="' . $original_url . '"',
                'href="' . $new_url . '"',
                $content
            );
            
            $content = str_replace(
                "href='" . $original_url . "'",
                "href='" . $new_url . "'",
                $content
            );
            
            // Strategy 2: Regex replacement for more flexible matching
            $escaped_url = preg_quote($original_url, '/');
            $content = preg_replace(
                '/(<a[^>]+href=["\'])' . $escaped_url . '(["\'][^>]*>)/i',
                '${1}' . $new_url . '${2}',
                $content
            );
            
            // Strategy 3: Handle URLs with trailing slashes variations
            // This catches links in content that might or might not have trailing slashes
            $original_without_slash = rtrim($original_url, '/');
            $original_with_slash = rtrim($original_url, '/') . '/';
            
            if ($original_without_slash !== $original_url) {
                $content = str_replace(
                    'href="' . $original_without_slash . '"',
                    'href="' . $new_url . '"',
                    $content
                );
                $content = str_replace(
                    "href='" . $original_without_slash . "'",
                    "href='" . $new_url . "'",
                    $content
                );
            }
            
            if ($original_with_slash !== $original_url) {
                $content = str_replace(
                    'href="' . $original_with_slash . '"',
                    'href="' . $new_url . '"',
                    $content
                );
                $content = str_replace(
                    "href='" . $original_with_slash . "'",
                    "href='" . $new_url . "'",
                    $content
                );
            }

            if ($before_replacement !== $content) {
                $replacements_made++;
                if (function_exists('cgt_log')) {
                    cgt_log("LINK REPLACEMENT: ✓ Successfully replaced '{$original_url}' with '{$new_url}'");
                }
            } else {
                if (function_exists('cgt_log')) {
                    cgt_log("LINK REPLACEMENT: ✗ Failed to replace '{$original_url}' - no matches found in content");
                }
            }
        }

        if (function_exists('cgt_log')) {
            $content_changed = $original_content !== $content;
            cgt_log("LINK REPLACEMENT: Completed - Made {$replacements_made} replacements, content changed: " . ($content_changed ? 'YES' : 'NO'));
            if ($content_changed) {
                cgt_log("LINK REPLACEMENT: Content length changed from " . strlen($original_content) . " to " . strlen($content));
            }
        }

        return $content;
    }

    /**
     * Check if a URL is an internal link
     *
     * @param string $url The URL to check
     * @param string $site_url The site URL
     * @param string $site_domain The site domain
     * @return bool True if internal link
     */
    private function is_internal_link($url, $site_url, $site_domain) {
        // Relative URLs starting with /
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return true;
        }

        // Full URLs with same domain
        if (strpos($url, $site_url) === 0) {
            return true;
        }

        // Check if URL contains the site domain
        $url_domain = parse_url($url, PHP_URL_HOST);
        if ($url_domain && $url_domain === $site_domain) {
            return true;
        }

        return false;
    }

    /**
     * Normalize URL to full URL format with trailing slash (WordPress standard)
     *
     * @param string $url The URL to normalize
     * @param string $site_url The site URL
     * @return string The normalized URL with trailing slash
     */
    private function normalize_url($url, $site_url) {
        // If it's already a full URL, ensure consistent format with trailing slash
        if (strpos($url, 'http') === 0) {
            // Ensure trailing slash (WordPress standard)
            return trailingslashit($url);
        }

        // If it starts with /, make it a full URL
        if (strpos($url, '/') === 0) {
            $full_url = rtrim($site_url, '/') . $url;
            return trailingslashit($full_url);
        }

        // Handle relative URLs (rare case)
        $full_url = rtrim($site_url, '/') . '/' . ltrim($url, '/');
        return trailingslashit($full_url);
    }

    /**
     * Convert URL to post ID with Custom Permalinks prioritization
     *
     * @param string $url The URL
     * @return int|false The post ID or false if not found
     */
    private function url_to_post_id($url) {
        // PRIORITIZE CUSTOM PERMALINKS FIRST for better accuracy
        $post_id = $this->find_post_by_custom_permalink($url);
        if ($post_id) {
            return $post_id;
        }

        // Try Custom Permalinks plugin function if available
        if (function_exists('custom_permalinks_post_id_from_url')) {
            $post_id = custom_permalinks_post_id_from_url($url);
            if ($post_id) {
                return $post_id;
            }
        }

        // Fallback to WordPress built-in function
        $post_id = url_to_postid($url);
        if ($post_id) {
            return $post_id;
        }

        return false;
    }

    /**
     * Find post by custom permalink with comprehensive pattern matching
     *
     * @param string $url The URL to search for
     * @return int|false The post ID or false if not found
     */
    private function find_post_by_custom_permalink($url) {
        global $wpdb;
        
        // Extract path from URL
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) {
            return false;
        }
        
        // Normalize path (remove leading slash)
        $path = ltrim($path, '/');
        $path_with_slash = rtrim($path, '/') . '/';
        $path_without_slash = rtrim($path, '/');
        
        // Debug logging for custom permalinks
        if (function_exists('cgt_log')) {
            cgt_log("CUSTOM PERMALINK SEARCH: URL={$url}, Path={$path}");
        }
        
        // Try multiple variations of the path
        $search_paths = array(
            $path,                    // Original path
            $path_with_slash,         // Path with trailing slash
            $path_without_slash,      // Path without trailing slash
        );
        
        foreach ($search_paths as $search_path) {
            // Query for posts with custom permalink matching this path
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} 
                WHERE meta_key IN ('_custom_permalink', 'custom_permalink') 
                AND meta_value = %s 
                LIMIT 1",
                $search_path
            ));
            
            if ($post_id) {
                if (function_exists('cgt_log')) {
                    cgt_log("CUSTOM PERMALINK FOUND: Post ID {$post_id} for path '{$search_path}'");
                }
                return intval($post_id);
            }
        }
        
        // Try partial matching for hierarchical custom permalinks
        if (strpos($path, '/') !== false) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} 
                WHERE meta_key IN ('_custom_permalink', 'custom_permalink') 
                AND (meta_value = %s OR meta_value = %s)
                ORDER BY CHAR_LENGTH(meta_value) DESC
                LIMIT 1",
                $path_with_slash,
                $path_without_slash
            ));
            
            if ($post_id) {
                if (function_exists('cgt_log')) {
                    cgt_log("CUSTOM PERMALINK FOUND (partial): Post ID {$post_id} for hierarchical path '{$path}'");
                }
                return intval($post_id);
            }
        }
        
        if (function_exists('cgt_log')) {
            cgt_log("CUSTOM PERMALINK NOT FOUND: No match for path '{$path}'");
        }
        
        return false;
    }

    /**
     * Get post URL with Custom Permalinks prioritization and language prefix verification
     *
     * @param int $post_id The post ID
     * @return string The post URL with proper language prefix and trailing slash
     */
    private function get_post_url($post_id) {
        // Debug logging
        if (function_exists('cgt_log')) {
            cgt_log("GETTING URL for Post ID {$post_id}");
        }

        $url = null;

        // PRIORITIZE CUSTOM PERMALINKS
        $custom_permalink = $this->get_custom_permalink($post_id);
        if ($custom_permalink) {
            // Ensure proper URL construction
            $custom_url = $this->build_custom_url($custom_permalink);
            if ($custom_url) {
                if (function_exists('cgt_log')) {
                    cgt_log("CUSTOM URL FOUND: Post {$post_id} -> {$custom_url} (from {$custom_permalink})");
                }
                $url = $custom_url;
            }
        }

        // Try Custom Permalinks plugin function if available
        if (!$url && function_exists('get_custom_permalink')) {
            $custom_url = get_custom_permalink($post_id);
            if ($custom_url && $custom_url !== get_permalink($post_id)) {
                if (function_exists('cgt_log')) {
                    cgt_log("PLUGIN CUSTOM URL: Post {$post_id} -> {$custom_url}");
                }
                $url = $custom_url;
            }
        }

        // Fallback to WordPress default
        if (!$url) {
            $url = get_permalink($post_id);
            if (function_exists('cgt_log')) {
                cgt_log("DEFAULT URL: Post {$post_id} -> {$url}");
            }
        }

        // CRITICAL: Verify and fix language prefix if needed
        $url = $this->ensure_proper_language_prefix($url, $post_id);

        return $url;
    }

    /**
     * Ensure URL has proper language prefix for translated pages
     *
     * @param string $url The URL to check
     * @param int $post_id The post ID
     * @return string The URL with proper language prefix and trailing slash
     */
    private function ensure_proper_language_prefix($url, $post_id) {
        // Get post language
        $post_language = $this->get_post_language($post_id);
        
        // English pages don't need language prefix
        if (empty($post_language) || $post_language === 'en') {
            // Just ensure trailing slash
            return trailingslashit($url);
        }

        // Parse the URL to get the path
        $parsed_url = parse_url($url);
        if (!isset($parsed_url['path'])) {
            return trailingslashit($url);
        }

        $path = trim($parsed_url['path'], '/');
        
        // Check if path already starts with language code
        // This covers both: /es/page-name and /es (home page)
        if ($path === $post_language || strpos($path, $post_language . '/') === 0) {
            // Already has language prefix, just ensure trailing slash
            if (function_exists('cgt_log')) {
                cgt_log("URL ALREADY HAS LANGUAGE PREFIX: {$url} (path: {$path})");
            }
            return trailingslashit($url);
        }

        // Language prefix is missing or misplaced, fix it
        if (function_exists('cgt_log')) {
            cgt_log("FIXING LANGUAGE PREFIX: Adding '{$post_language}/' to URL for Post {$post_id}");
        }

        // Remove language prefix if it exists elsewhere in the path
        $path = preg_replace('#(^|/)' . preg_quote($post_language, '#') . '/#', '/', $path);
        $path = trim($path, '/');

        // Build new path with language prefix at the beginning
        // Handle home page case: if path is empty after cleaning, it's the home page
        if (empty($path)) {
            $new_path = $post_language;
        } else {
            $new_path = $post_language . '/' . $path;
        }

        // Reconstruct the URL
        $scheme = isset($parsed_url['scheme']) ? $parsed_url['scheme'] : 'http';
        $host = isset($parsed_url['host']) ? $parsed_url['host'] : parse_url(home_url(), PHP_URL_HOST);
        $port = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
        
        $new_url = $scheme . '://' . $host . $port . '/' . $new_path;
        $new_url = trailingslashit($new_url);

        if (function_exists('cgt_log')) {
            cgt_log("LANGUAGE PREFIX FIXED: '{$url}' → '{$new_url}'");
        }

        return $new_url;
    }

    /**
     * Get custom permalink from post meta with multiple fallbacks
     *
     * @param int $post_id The post ID
     * @return string|false The custom permalink path or false if none found
     */
    private function get_custom_permalink($post_id) {
        // Try different meta keys used by Custom Permalinks plugins
        $meta_keys = array(
            '_custom_permalink',
            'custom_permalink',
            '_yaost_wpseo_canonical',
            '_wp_page_template'
        );

        foreach ($meta_keys as $meta_key) {
            $permalink = get_post_meta($post_id, $meta_key, true);
            if ($permalink && $meta_key !== '_wp_page_template') {
                return $permalink;
            }
        }

        return false;
    }

    /**
     * Build proper custom URL from permalink path with trailing slash
     *
     * @param string $permalink The custom permalink path
     * @return string|false The full custom URL with trailing slash or false if invalid
     */
    private function build_custom_url($permalink) {
        if (empty($permalink)) {
            return false;
        }

        // Handle different permalink formats
        if (strpos($permalink, 'http') === 0) {
            // Already a full URL - ensure trailing slash
            return trailingslashit($permalink);
        }

        // Ensure proper leading slash
        if (strpos($permalink, '/') !== 0) {
            $permalink = '/' . $permalink;
        }

        // Build full URL with trailing slash
        $site_url = home_url();
        $full_url = rtrim($site_url, '/') . $permalink;
        return trailingslashit($full_url);
    }

    /**
     * Get post language
     *
     * @param int $post_id The post ID
     * @return string The language code
     */
    private function get_post_language($post_id) {
        // Try Polylang first
        if (function_exists('pll_get_post_language')) {
            $language = pll_get_post_language($post_id);
            if ($language) {
                return $language;
            }
        }

        // Fallback to meta field
        $language = get_post_meta($post_id, '_cgt_current_language', true);
        return $language ? $language : 'en';
    }

    /**
     * Generate a summary report of link scanning results
     *
     * @param array $results Array of scan results from multiple posts
     * @return array Summary statistics
     */
    public function generate_scan_summary($results) {
        $summary = array(
            'total_posts' => count($results),
            'total_links' => 0,
            'replaceable_links' => 0,
            'posts_with_links' => 0,
            'posts_with_replaceable_links' => 0,
            'languages' => array()
        );

        foreach ($results as $result) {
            if (isset($result['error'])) {
                continue;
            }

            $summary['total_links'] += $result['total_links'];
            $summary['replaceable_links'] += $result['replaceable_links'];

            if ($result['total_links'] > 0) {
                $summary['posts_with_links']++;
            }

            if ($result['replaceable_links'] > 0) {
                $summary['posts_with_replaceable_links']++;
            }

            $language = $result['post_language'];
            if (!isset($summary['languages'][$language])) {
                $summary['languages'][$language] = array(
                    'posts' => 0,
                    'links' => 0,
                    'replaceable' => 0
                );
            }

            $summary['languages'][$language]['posts']++;
            $summary['languages'][$language]['links'] += $result['total_links'];
            $summary['languages'][$language]['replaceable'] += $result['replaceable_links'];
        }

        return $summary;
    }
}