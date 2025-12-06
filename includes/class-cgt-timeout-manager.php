<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Timeout_Manager {
    private static $instance = null;
    private $is_initialized = false;
    private $timeout_config = array();

    private function __construct() {
        // Default timeout configuration
        $this->timeout_config = array(
            'openai_api' => 600,        // 10 minutes for OpenAI API calls
            'http_default' => 60,       // 1 minute for regular HTTP requests
            'ajax_frontend' => 900,     // 15 minutes for frontend AJAX requests
            'php_execution' => 720,     // 12 minutes for PHP execution
            'curl_connect' => 30,       // 30 seconds for connection timeout
            'string_scan' => 300,       // 5 minutes for string scanning
            'github_update' => 30,      // 30 seconds for GitHub updates
        );

        // Initialize timeout handling
        $this->initialize();
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize timeout handling - should only be called once
     */
    private function initialize() {
        if ($this->is_initialized) {
            return;
        }

        // Remove any existing CGT timeout filters to avoid conflicts
        $this->remove_existing_filters();

        // Set up the main HTTP timeout filter with highest priority
        add_filter('http_request_timeout', array($this, 'handle_http_timeout'), 9999, 2);
        
        // Set up pre-request filter for debugging and additional timeout control with high priority
        add_filter('http_request_args', array($this, 'log_request_args'), 9999, 2);
        
        // Also try to catch timeout via pre_http_request for troubleshooting
        add_filter('pre_http_request', array($this, 'debug_pre_request'), 10, 3);

        $this->is_initialized = true;
        cgt_log("Timeout Manager: Initialized with centralized timeout handling");
    }

    /**
     * Remove existing timeout filters to prevent conflicts
     */
    private function remove_existing_filters() {
        // Remove the old CGT_API timeout filter if it exists
        global $wp_filter;
        
        if (isset($wp_filter['http_request_timeout'])) {
            foreach ($wp_filter['http_request_timeout']->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    if (is_array($callback['function']) && 
                        is_object($callback['function'][0]) && 
                        get_class($callback['function'][0]) === 'CGT_API') {
                        remove_filter('http_request_timeout', $callback['function'], $priority);
                        cgt_log("Timeout Manager: Removed old CGT_API timeout filter");
                    }
                }
            }
        }
    }

    /**
     * Handle HTTP timeout based on URL and request type
     */
    public function handle_http_timeout($timeout, $url = '') {
        cgt_log("Timeout Manager: Filter called with timeout={$timeout}, url={$url}");
        
        // OpenAI API requests
        if (strpos($url, 'api.openai.com') !== false) {
            $openai_timeout = $this->get_timeout('openai_api');
            cgt_log("Timeout Manager: Applied {$openai_timeout}s timeout for OpenAI API request");
            return $openai_timeout;
        }

        // GitHub API requests
        if (strpos($url, 'api.github.com') !== false) {
            $github_timeout = $this->get_timeout('github_update');
            cgt_log("Timeout Manager: Applied {$github_timeout}s timeout for GitHub API request");
            return $github_timeout;
        }

        // httpbin.org (for testing)
        if (strpos($url, 'httpbin.org') !== false) {
            $test_timeout = max($timeout, 15); // At least 15 seconds for test requests
            cgt_log("Timeout Manager: Applied {$test_timeout}s timeout for test request");
            return $test_timeout;
        }

        // Default for other requests - use our configured default
        $default_timeout = $this->get_timeout('http_default');
        $applied_timeout = max($timeout, $default_timeout);
        cgt_log("Timeout Manager: Applied {$applied_timeout}s timeout for general HTTP request (default: {$default_timeout}s)");
        return $applied_timeout;
    }

    /**
     * Log request arguments for debugging and ensure timeout is properly set
     */
    public function log_request_args($args, $url) {
        // Apply our timeout to request args as a backup
        if (strpos($url, 'api.openai.com') !== false) {
            $openai_timeout = $this->get_timeout('openai_api');
            $args['timeout'] = $openai_timeout;
            cgt_log("Timeout Manager: Final OpenAI request timeout set to: {$openai_timeout}s");
        } elseif (strpos($url, 'api.github.com') !== false) {
            $github_timeout = $this->get_timeout('github_update');
            $args['timeout'] = $github_timeout;
            cgt_log("Timeout Manager: Final GitHub request timeout set to: {$github_timeout}s");
        } elseif (strpos($url, 'httpbin.org') !== false) {
            $args['timeout'] = max($args['timeout'] ?? 5, 15);
            cgt_log("Timeout Manager: Final test request timeout set to: {$args['timeout']}s");
        } else {
            // For other requests, ensure we use at least our default
            $default_timeout = $this->get_timeout('http_default');
            $args['timeout'] = max($args['timeout'] ?? 5, $default_timeout);
        }
        
        // Also ensure cURL options are set correctly
        if (!isset($args['curl'])) {
            $args['curl'] = array();
        }
        
        // Set cURL timeout to match the WordPress timeout
        if (isset($args['timeout'])) {
            $args['curl'][CURLOPT_TIMEOUT] = $args['timeout'];
            $args['curl'][CURLOPT_CONNECTTIMEOUT] = min($args['timeout'], $this->get_timeout('curl_connect'));
            cgt_log("Timeout Manager: Set cURL timeout to {$args['timeout']}s");
        }
        
        return $args;
    }

    /**
     * Debug pre-request to see what's happening with HTTP requests
     */
    public function debug_pre_request($result, $args, $url) {
        // Don't interfere with the actual request, just log for debugging
        if (strpos($url, 'api.openai.com') !== false || strpos($url, 'httpbin.org') !== false) {
            cgt_log("Timeout Manager: Pre-request debug - URL: {$url}, timeout: " . ($args['timeout'] ?? 'not set'));
        }
        return $result; // Return false to let WordPress handle the request normally
    }

    /**
     * Set up environment for long-running operations
     */
    public function setup_long_running_operation($operation_type = 'openai_api') {
        $timeout = $this->get_timeout($operation_type);
        $php_timeout = $this->get_timeout('php_execution');

        // Set PHP execution timeout
        if (function_exists('set_time_limit')) {
            set_time_limit($php_timeout);
            cgt_log("Timeout Manager: Set PHP execution limit to {$php_timeout}s for {$operation_type}");
        }

        // Set PHP ini settings
        if (function_exists('ini_set')) {
            ini_set('max_execution_time', $php_timeout);
            ini_set('default_socket_timeout', $timeout);
            cgt_log("Timeout Manager: Set PHP socket timeout to {$timeout}s");
        }

        // Increase memory limit if needed
        if (function_exists('ini_set')) {
            $current_limit = ini_get('memory_limit');
            if ($current_limit !== '-1' && $this->convert_to_bytes($current_limit) < $this->convert_to_bytes('512M')) {
                ini_set('memory_limit', '512M');
                cgt_log("Timeout Manager: Increased memory limit to 512M");
            }
        }
    }

    /**
     * Get enhanced cURL options for requests
     */
    public function get_curl_options($operation_type = 'openai_api') {
        $timeout = $this->get_timeout($operation_type);
        $connect_timeout = $this->get_timeout('curl_connect');

        return array(
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connect_timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'WordPress/CGT-Plugin/2.0',
            CURLOPT_VERBOSE => false,
        );
    }

    /**
     * Get timeout value for a specific operation type
     */
    public function get_timeout($type) {
        return $this->timeout_config[$type] ?? $this->timeout_config['http_default'];
    }

    /**
     * Get frontend AJAX timeout (in milliseconds)
     */
    public function get_frontend_timeout($operation_type = 'ajax_frontend') {
        return $this->get_timeout($operation_type) * 1000; // Convert to milliseconds
    }

    /**
     * Update timeout configuration
     */
    public function set_timeout($type, $seconds) {
        if ($seconds > 0) {
            $this->timeout_config[$type] = $seconds;
            cgt_log("Timeout Manager: Updated {$type} timeout to {$seconds}s");
        }
    }

    /**
     * Get all timeout configuration for debugging
     */
    public function get_all_timeouts() {
        return $this->timeout_config;
    }

    /**
     * Convert PHP memory notation to bytes
     */
    private function convert_to_bytes($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value)-1]);
        $value = (int) $value;

        switch($last) {
            case 'g': $value *= 1024;
            case 'm': $value *= 1024;
            case 'k': $value *= 1024;
        }

        return $value;
    }

    /**
     * Create enhanced HTTP request args with proper timeout settings
     */
    public function create_request_args($operation_type = 'openai_api', $additional_args = array()) {
        $timeout = $this->get_timeout($operation_type);
        
        $default_args = array(
            'timeout' => $timeout,
            'httpversion' => '1.1',
            'blocking' => true,
            'sslverify' => true,
            'redirection' => 0,
            'compress' => false,
            'decompress' => true,
            'cookies' => array(),
            'curl' => $this->get_curl_options($operation_type),
        );

        // Merge with additional arguments
        $args = array_merge($default_args, $additional_args);
        
        cgt_log("Timeout Manager: Created request args with {$timeout}s timeout for {$operation_type}");
        
        return $args;
    }

    /**
     * Execute a function with timeout protection
     */
    public function execute_with_timeout($callback, $operation_type = 'openai_api') {
        $this->setup_long_running_operation($operation_type);
        
        $start_time = microtime(true);
        $result = call_user_func($callback);
        $duration = round(microtime(true) - $start_time, 2);
        
        cgt_log("Timeout Manager: Operation completed in {$duration}s");
        
        return $result;
    }

    /**
     * Get diagnostic information about current timeout settings
     */
    public function get_diagnostic_info() {
        // Test our filter with different URLs
        $general_timeout = apply_filters('http_request_timeout', 5);
        $openai_timeout = apply_filters('http_request_timeout', 5, 'https://api.openai.com/v1/chat/completions');
        $github_timeout = apply_filters('http_request_timeout', 5, 'https://api.github.com/repos/test');
        $test_timeout = apply_filters('http_request_timeout', 5, 'https://httpbin.org/delay/5');
        
        return array(
            'cgt_timeouts' => $this->timeout_config,
            'php_max_execution_time' => ini_get('max_execution_time'),
            'php_default_socket_timeout' => ini_get('default_socket_timeout'),
            'php_memory_limit' => ini_get('memory_limit'),
            'wordpress_default_timeout' => $general_timeout,
            'openai_applied_timeout' => $openai_timeout,
            'github_applied_timeout' => $github_timeout,
            'test_applied_timeout' => $test_timeout,
            'curl_version' => function_exists('curl_version') ? curl_version()['version'] : 'Not available',
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'php_version' => PHP_VERSION,
            'initialized' => $this->is_initialized,
            'filter_priority' => 9999,
        );
    }
}

CGT_Timeout_Manager::get_instance();