<?php
/**
 * CGT URL Manager
 * Handles URL modifications for language prefixes based on Polylang patterns
 */

if (!defined('ABSPATH')) {
    exit;
}

class CGT_URL_Manager {
    
    private static $instance = null;
    private $options;
    private $home;
    private $home_relative;
    private $root;
    private $use_trailing_slashes;
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->options = get_option('cgt_url_settings', array(
            'enabled' => false,
            'rewrite' => true,
            'hide_default' => true,
            'default_language' => 'en'
        ));
        
        if ($this->options['enabled']) {
            $this->init_url_properties();
            $this->init_hooks();
        }
    }
    
    /**
     * Initialize URL properties based on WordPress settings
     */
    private function init_url_properties() {
        $this->home = rtrim(home_url(), '/');
        $this->home_relative = wp_parse_url($this->home, PHP_URL_PATH);
        
        $permalink_structure = get_option('permalink_structure');
        $this->root = preg_match('#^/*index\.php#', $permalink_structure) ? 'index.php/' : '';
        $this->use_trailing_slashes = ('/' === substr($permalink_structure, -1));
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        add_action('init', array($this, 'add_rewrite_rules'), 5);
        add_filter('home_url', array($this, 'filter_home_url'), 10, 2);
        add_filter('post_link', array($this, 'filter_post_link'), 10, 2);
        add_filter('page_link', array($this, 'filter_page_link'), 10, 2);
        add_action('template_redirect', array($this, 'language_redirect'));
    }
    
    /**
     * Get available languages from custom languages settings
     */
    private function get_available_languages() {
        $custom_languages = get_option('cgt_custom_languages', array());
        $languages = array();
        
        if (!empty($custom_languages) && is_array($custom_languages)) {
            foreach ($custom_languages as $language_config) {
                if (isset($language_config['language'])) {
                    $languages[] = $language_config['language'];
                }
            }
        } else {
            $languages = array('en', 'es');
        }
        
        return $languages;
    }
    
    /**
     * Add language to URL
     */
    public function add_language_to_link($url, $language) {
        if (empty($language) || !$this->options['enabled']) {
            return $url;
        }
        
        // Base path for language code
        $base = $this->options['rewrite'] ? '' : 'language/';
        
        // Hide default language if option is enabled
        $slug = ($this->options['default_language'] === $language && $this->options['hide_default']) 
                ? '' 
                : $base . $language . '/';
        
        // Determine root path
        $root = (false === strpos($url, '://')) 
                ? $this->home_relative . $this->root 
                : preg_replace('#^https?://#', '://', $this->home . '/' . $this->root);
        
        // Only modify if language code not already present
        if (false === strpos($url, $new = $root . $slug)) {
            $pattern = preg_quote($root, '#');
            $pattern = '#' . $pattern . '#';
            return preg_replace($pattern, $new, $url, 1);
        }
        
        return $url;
    }
    
    /**
     * Remove language from URL
     */
    public function remove_language_from_link($url) {
        if (!$this->options['enabled']) {
            return $url;
        }
        
        $languages = $this->get_available_languages();
        
        if ($this->options['hide_default']) {
            $languages = array_diff($languages, array($this->options['default_language']));
        }
        
        if (!empty($languages)) {
            $root = (false === strpos($url, '://')) 
                    ? $this->home_relative . $this->root 
                    : preg_replace('#^https?://#', '://', $this->home . '/' . $this->root);
            
            $pattern = preg_quote($root, '@');
            $pattern = '@' . $pattern . ($this->options['rewrite'] ? '' : 'language/') . '(' . implode('|', $languages) . ')(([?#])|(/|$))@';
            $url = preg_replace($pattern, $root . '$3', $url);
        }
        
        return $url;
    }
    
    /**
     * Get language from URL
     */
    public function get_language_from_url($url = '') {
        if (!$this->options['enabled']) {
            return '';
        }
        
        if (empty($url)) {
            $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        }
        
        $path = wp_parse_url($url, PHP_URL_PATH);
        $root = (false === strpos($url, '://')) 
                ? $this->home_relative . $this->root 
                : $this->home . '/' . $this->root;
        
        $pattern = wp_parse_url($root . ($this->options['rewrite'] ? '' : 'language/'), PHP_URL_PATH);
        $pattern = preg_quote($pattern, '#');
        $pattern = '#^' . $pattern . '(' . implode('|', $this->get_available_languages()) . ')(/|$)#';
        
        return preg_match($pattern, trailingslashit($path), $matches) ? $matches[1] : '';
    }
    
    /**
     * Generate language-specific home URL
     */
    public function home_url($language) {
        if (!$this->options['enabled']) {
            return home_url();
        }
        
        $base = $this->options['rewrite'] ? '' : 'language/';
        $slug = ($this->options['default_language'] === $language && $this->options['hide_default']) 
                ? '' 
                : '/' . $this->root . $base . $language;
        
        return trailingslashit($this->home . $slug);
    }
    
    /**
     * Add rewrite rules for language URLs
     */
    public function add_rewrite_rules() {
        if (!$this->options['enabled']) {
            return;
        }
        
        global $wp_rewrite;
        
        $languages = $this->get_available_languages();
        if ($this->options['hide_default']) {
            $languages = array_diff($languages, array($this->options['default_language']));
        }
        
        if (!empty($languages)) {
            $slug = $wp_rewrite->root . ($this->options['rewrite'] ? '' : 'language/') . '(' . implode('|', $languages) . ')/';
            
            // Add language parameter to page rules
            add_rewrite_rule(
                $slug . '([^/]+)/?$',
                'index.php?pagename=$matches[2]&lang=$matches[1]',
                'top'
            );
            
            // Add language parameter to post rules
            add_rewrite_rule(
                $slug . '([^/]+)/([^/]+)/?$',
                'index.php?category_name=$matches[2]&name=$matches[3]&lang=$matches[1]',
                'top'
            );
            
            // Add general language rule
            add_rewrite_rule(
                $slug . '(.*)$',
                'index.php?cgt_request=$matches[2]&lang=$matches[1]',
                'top'
            );
        }
        
        // Handle default language when hide_default is enabled
        if ($this->options['hide_default']) {
            add_rewrite_rule(
                '([^/]+)/?$',
                'index.php?pagename=$matches[1]&lang=' . $this->options['default_language'],
                'bottom'
            );
        }
    }
    
    /**
     * Filter home URL to add language
     */
    public function filter_home_url($url, $path) {
        if (!$this->options['enabled'] || !empty($path)) {
            return $url;
        }
        
        $current_language = $this->get_current_language();
        if (!empty($current_language)) {
            return $this->home_url($current_language);
        }
        
        return $url;
    }
    
    /**
     * Filter post links to add language
     */
    public function filter_post_link($permalink, $post) {
        if (!$this->options['enabled']) {
            return $permalink;
        }
        
        $language = get_post_meta($post->ID, '_cgt_current_language', true);
        if (!empty($language)) {
            return $this->add_language_to_link($permalink, $language);
        }
        
        return $permalink;
    }
    
    /**
     * Filter page links to add language
     */
    public function filter_page_link($permalink, $post_id) {
        if (!$this->options['enabled']) {
            return $permalink;
        }
        
        $language = get_post_meta($post_id, '_cgt_current_language', true);
        if (!empty($language)) {
            return $this->add_language_to_link($permalink, $language);
        }
        
        return $permalink;
    }
    
    /**
     * Get current language from various sources
     */
    private function get_current_language() {
        // Check URL first
        $lang_from_url = $this->get_language_from_url();
        if (!empty($lang_from_url)) {
            return $lang_from_url;
        }
        
        // Check query var
        $lang_from_query = get_query_var('lang');
        if (!empty($lang_from_query)) {
            return $lang_from_query;
        }
        
        // Check current post
        if (is_singular()) {
            $post_id = get_queried_object_id();
            $lang_from_post = get_post_meta($post_id, '_cgt_current_language', true);
            if (!empty($lang_from_post)) {
                return $lang_from_post;
            }
        }
        
        // Default to default language
        return $this->options['default_language'];
    }
    
    /**
     * Handle language redirects
     */
    public function language_redirect() {
        if (!$this->options['enabled']) {
            return;
        }
        
        $current_language = $this->get_current_language();
        
        // Set language for WordPress
        if (!empty($current_language)) {
            // Store current language for use in other parts of the plugin
            $GLOBALS['cgt_current_language'] = $current_language;
            
            // Set query var for other plugins to use
            set_query_var('lang', $current_language);
        }
    }
    
    /**
     * Get URL for translated post
     */
    public function get_translation_url($post_id, $target_language) {
        if (!$this->options['enabled']) {
            return get_permalink($post_id);
        }
        
        $permalink = get_permalink($post_id);
        return $this->add_language_to_link($permalink, $target_language);
    }
    
    /**
     * Generate URL for new translated content
     */
    public function generate_translated_url($original_url, $target_language, $translated_slug = '') {
        if (!$this->options['enabled']) {
            return $original_url;
        }
        
        // Remove any existing language from the URL
        $clean_url = $this->remove_language_from_link($original_url);
        
        // If we have a translated slug, replace the original slug
        if (!empty($translated_slug)) {
            $url_parts = wp_parse_url($clean_url);
            $path_parts = explode('/', trim($url_parts['path'], '/'));
            
            // Replace the last segment (slug) with translated version
            if (!empty($path_parts)) {
                $path_parts[count($path_parts) - 1] = $translated_slug;
                // Always use trailing slash (WordPress best practice)
                $clean_url = $url_parts['scheme'] . '://' . $url_parts['host'] . '/' . implode('/', $path_parts) . '/';
            }
        } else {
            // No translated slug, but ensure trailing slash on clean URL
            $clean_url = trailingslashit($clean_url);
        }
        
        // Add the target language
        return $this->add_language_to_link($clean_url, $target_language);
    }
}

// Initialize the URL Manager
add_action('plugins_loaded', function() {
    CGT_URL_Manager::get_instance();
});