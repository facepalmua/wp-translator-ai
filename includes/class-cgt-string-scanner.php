<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CGT String Scanner
 * 
 * Scans WordPress plugins and themes for translatable strings
 * Detects __(), _e(), _x(), _n(), and other translation functions
 */
class CGT_String_Scanner {
    private static $instance = null;
    
    // Translation functions to scan for
    private $translation_functions = [
        '__',
        '_e', 
        '_x',
        '_ex',
        '_n',
        '_nx',
        '_n_noop',
        '_nx_noop',
        'esc_html__',
        'esc_html_e',
        'esc_html_x',
        'esc_attr__',
        'esc_attr_e',
        'esc_attr_x'
    ];
    
    // File extensions to scan
    private $scan_extensions = ['php', 'js', 'jsx', 'ts', 'tsx', 'vue'];
    
    private function __construct() {
        // Private constructor for singleton
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Scan all active plugins for translatable strings
     */
    public function scan_plugins($selected_plugins = [], $options = []) {
        $results = [];
        $active_plugins = get_option('active_plugins', []);
        
        foreach ($active_plugins as $plugin_file) {
            $plugin_path = WP_PLUGIN_DIR . '/' . dirname($plugin_file);
            $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file);
            
            // Skip if specific plugins selected and this isn't one
            if (!empty($selected_plugins) && !in_array($plugin_file, $selected_plugins)) {
                continue;
            }
            
            $strings = $this->scan_directory($plugin_path, $options);
            
            if (!empty($strings)) {
                $results[$plugin_file] = [
                    'name' => $plugin_data['Name'],
                    'text_domain' => $plugin_data['TextDomain'] ?: dirname($plugin_file),
                    'path' => $plugin_path,
                    'strings' => $strings
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Scan active theme for translatable strings
     */
    public function scan_theme($options = []) {
        $theme = wp_get_theme();
        $theme_path = $theme->get_stylesheet_directory();
        
        $strings = $this->scan_directory($theme_path, $options);
        
        return [
            'name' => $theme->get('Name'),
            'text_domain' => $theme->get('TextDomain') ?: $theme->get_stylesheet(),
            'path' => $theme_path,
            'strings' => $strings
        ];
    }
    
    /**
     * Scan a directory for translatable strings
     */
    private function scan_directory($directory, $options = []) {
        $strings = [];
        
        if (!is_dir($directory)) {
            return $strings;
        }
        
        // Determine which file types to scan based on options
        $allowed_extensions = [];
        if (isset($options['include_php']) && $options['include_php']) {
            $allowed_extensions[] = 'php';
        }
        if (isset($options['include_js']) && $options['include_js']) {
            $allowed_extensions = array_merge($allowed_extensions, ['js', 'jsx', 'ts', 'tsx']);
        }
        if (isset($options['include_vue']) && $options['include_vue']) {
            $allowed_extensions[] = 'vue';
        }
        
        // Default to PHP if no options specified
        if (empty($allowed_extensions)) {
            $allowed_extensions = ['php'];
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $extension = strtolower($file->getExtension());
                
                if (in_array($extension, $allowed_extensions)) {
                    $file_strings = $this->scan_file($file->getPathname());
                    
                    if (!empty($file_strings)) {
                        $relative_path = str_replace($directory . '/', '', $file->getPathname());
                        $strings[$relative_path] = $file_strings;
                    }
                }
            }
        }
        
        return $strings;
    }
    
    /**
     * Scan individual file for translatable strings
     */
    private function scan_file($file_path) {
        $content = file_get_contents($file_path);
        if ($content === false) {
            return [];
        }
        
        $strings = [];
        $extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        
        switch ($extension) {
            case 'php':
                $strings = $this->scan_php_content($content, $file_path);
                break;
            case 'js':
            case 'jsx':
            case 'ts':
            case 'tsx':
                $strings = $this->scan_js_content($content, $file_path);
                break;
            case 'vue':
                $strings = $this->scan_vue_content($content, $file_path);
                break;
        }
        
        return $strings;
    }
    
    /**
     * Scan PHP content for translation functions
     */
    private function scan_php_content($content, $file_path) {
        $strings = [];
        $lines = explode("\n", $content);
        
        foreach ($this->translation_functions as $function) {
            // Match translation function calls
            $pattern = '/\b' . preg_quote($function, '/') . '\s*\(\s*[\'"]([^\'"]*)[\'"](?:\s*,\s*[\'"]([^\'"]*)[\'"])?\s*(?:,.*?)?\)/';
            
            preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
            
            foreach ($matches[1] as $index => $match) {
                $string = $match[0];
                $offset = $match[1];
                
                // Get line number
                $line_number = substr_count(substr($content, 0, $offset), "\n") + 1;
                
                // Get context if available
                $context = isset($matches[2][$index]) ? $matches[2][$index][0] : '';
                
                if (!empty($string) && strlen($string) > 1) {
                    $string_id = md5($string . $context . $function);
                    
                    $strings[$string_id] = [
                        'original' => $string,
                        'context' => $context,
                        'function' => $function,
                        'line' => $line_number,
                        'file' => basename($file_path)
                    ];
                }
            }
        }
        
        return $strings;
    }
    
    /**
     * Scan JavaScript content for translation functions
     */
    private function scan_js_content($content, $file_path) {
        $strings = [];
        
        // Common JS translation patterns
        $js_functions = ['__', '_e', 'sprintf', 'i18n.__', 'wp.i18n.__'];
        
        foreach ($js_functions as $function) {
            $pattern = '/\b' . preg_quote(str_replace('.', '\.', $function), '/') . '\s*\(\s*[\'"]([^\'"]*)[\'"](?:\s*,.*?)?\)/';
            
            preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
            
            foreach ($matches[1] as $match) {
                $string = $match[0];
                $offset = $match[1];
                
                $line_number = substr_count(substr($content, 0, $offset), "\n") + 1;
                
                if (!empty($string) && strlen($string) > 1) {
                    $string_id = md5($string . $function);
                    
                    $strings[$string_id] = [
                        'original' => $string,
                        'context' => '',
                        'function' => $function,
                        'line' => $line_number,
                        'file' => basename($file_path)
                    ];
                }
            }
        }
        
        return $strings;
    }
    
    /**
     * Scan Vue component content
     */
    private function scan_vue_content($content, $file_path) {
        $strings = [];
        
        // Extract script section and scan as JS
        if (preg_match('/<script[^>]*>(.*?)<\/script>/s', $content, $script_matches)) {
            $js_strings = $this->scan_js_content($script_matches[1], $file_path);
            $strings = array_merge($strings, $js_strings);
        }
        
        // Extract template section for Vue directives
        if (preg_match('/<template[^>]*>(.*?)<\/template>/s', $content, $template_matches)) {
            // Scan for v-text, {{ }}, and other Vue translation patterns
            $template_content = $template_matches[1];
            
            // Vue interpolation {{ $t('string') }}
            preg_match_all('/\{\{\s*\$t\s*\(\s*[\'"]([^\'"]*)[\'"].*?\)\s*\}\}/', $template_content, $matches, PREG_OFFSET_CAPTURE);
            
            foreach ($matches[1] as $match) {
                $string = $match[0];
                $offset = $match[1];
                
                $line_number = substr_count(substr($content, 0, $offset), "\n") + 1;
                
                if (!empty($string)) {
                    $string_id = md5($string . '$t');
                    
                    $strings[$string_id] = [
                        'original' => $string,
                        'context' => '',
                        'function' => '$t',
                        'line' => $line_number,
                        'file' => basename($file_path)
                    ];
                }
            }
        }
        
        return $strings;
    }
    
    /**
     * Get list of all active plugins for selection
     */
    public function get_available_plugins() {
        $plugins = [];
        $active_plugins = get_option('active_plugins', []);
        
        foreach ($active_plugins as $plugin_file) {
            $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file);
            
            $plugins[$plugin_file] = [
                'name' => $plugin_data['Name'],
                'description' => $plugin_data['Description'],
                'version' => $plugin_data['Version'],
                'text_domain' => $plugin_data['TextDomain'] ?: dirname($plugin_file)
            ];
        }
        
        return $plugins;
    }
    
    /**
     * Get scan statistics
     */
    public function get_scan_stats($scan_results) {
        $stats = [
            'total_files' => 0,
            'total_strings' => 0,
            'plugins_count' => 0,
            'files_by_type' => []
        ];
        
        foreach ($scan_results as $plugin_key => $plugin_data) {
            $stats['plugins_count']++;
            
            if (isset($plugin_data['strings'])) {
                foreach ($plugin_data['strings'] as $file_path => $file_strings) {
                    $stats['total_files']++;
                    $stats['total_strings'] += count($file_strings);
                    
                    $extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
                    $stats['files_by_type'][$extension] = ($stats['files_by_type'][$extension] ?? 0) + 1;
                }
            }
        }
        
        return $stats;
    }
}