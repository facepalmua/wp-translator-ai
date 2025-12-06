<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_API {
    private static $instance = null;
    private $api_key;
    private $timeout_manager;

    private function __construct() {
        $this->api_key = CGT_Settings::get_instance()->get_openai_api_key();
        $this->timeout_manager = CGT_Timeout_Manager::get_instance();
        
        // Only add SSL verification filter - timeout is handled by timeout manager
        add_filter('https_ssl_verify', array($this, 'maybe_disable_ssl_verify'), 10, 2);
    }


    /**
     * Allow disabling SSL verification if needed for local development
     */
    public function maybe_disable_ssl_verify($verify, $url) {
        if (strpos($url, 'api.openai.com') !== false && defined('WP_DEBUG') && WP_DEBUG) {
            // Only disable in debug mode if needed
            return $verify;
        }
        return $verify;
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get the OpenAI API key
     */
    public function get_api_key() {
        return $this->api_key;
    }

    public function translate_content($prompt, $max_retries = 3) {
        return $this->timeout_manager->execute_with_timeout(function() use ($prompt, $max_retries) {
            $endpoint = 'https://api.openai.com/v1/chat/completions';
            
            // Get model and temperature from settings
            $model = get_option('cgt_api_model', 'gpt-4o-mini');
            $temperature = floatval(get_option('cgt_api_temperature', 0.2));
            
            $body = json_encode(array(
                'model'       => $model,
                'messages'    => array(
                    array(
                        'role'    => 'user',
                        'content' => $prompt,
                    ),
                ),
                'temperature' => $temperature,
            ));

            $attempt = 1;
            $last_error = null;

            while ($attempt <= $max_retries) {
                cgt_log("CGT API: Attempt {$attempt} of {$max_retries} for translation request");
                
                // Create request args using timeout manager
                $request_args = $this->timeout_manager->create_request_args('openai_api', array(
                    'headers' => array(
                        'Content-Type'  => 'application/json',
                        'Authorization' => 'Bearer ' . $this->api_key,
                        'Accept' => 'application/json',
                        'Cache-Control' => 'no-cache',
                    ),
                    'body' => $body,
                ));
                
                // Log the request details
                cgt_log("CGT API: Request URL: {$endpoint}");
                cgt_log("CGT API: Request body length: " . strlen($body));
                
                $response = wp_remote_post($endpoint, $request_args);

            if (is_wp_error($response)) {
                $error_message = $response->get_error_message();
                cgt_log("CGT API: Attempt {$attempt} failed - {$error_message}");
                
                // Check if it's a timeout error
                if (strpos($error_message, 'timeout') !== false || strpos($error_message, 'cURL error 28') !== false) {
                    $timeout = $this->timeout_manager->get_timeout('openai_api');
                    $last_error = new WP_Error('api_timeout_error', "Request timed out after {$timeout} seconds (attempt {$attempt}/{$max_retries})");
                } else {
                    $last_error = new WP_Error('api_request_error', $error_message);
                }
                
                // If this was the last attempt or it's not a timeout error, return the error
                if ($attempt >= $max_retries || strpos($error_message, 'timeout') === false) {
                    return $last_error;
                }
                
                // Wait before retrying (exponential backoff)
                $wait_time = min(30, 5 * $attempt); // 5s, 10s, 15s (max 30s)
                cgt_log("CGT API: Waiting {$wait_time} seconds before retry");
                sleep($wait_time);
                
                $attempt++;
                continue;
            }

            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
            $response_headers = wp_remote_retrieve_headers($response);
            
            cgt_log("CGT API: Received response code {$response_code}");
            // cgt_log("CGT API: Response headers: " . print_r($response_headers, true));
            cgt_log("CGT API: Response body preview: " . substr($response_body, 0, 2000));
            
            // Check for HTML error pages (common with proxies, firewalls, CDNs, etc.)
            if (stripos($response_body, '<!DOCTYPE') === 0 || stripos($response_body, '<html') !== false) {
                cgt_log("CGT API: Received HTML response instead of JSON - analyzing error type");
                
                // Extract useful info from HTML if possible
                $html_title = '';
                if (preg_match('/<title[^>]*>(.*?)<\/title>/i', $response_body, $matches)) {
                    $html_title = strip_tags($matches[1]);
                }
                
                // Detect specific error types
                $error_type = $this->detect_html_error_type($response_body, $html_title, $response_code);
                $error_message = $error_type['message'];
                $should_retry = $error_type['should_retry'];
                
                cgt_log("CGT API: Detected error type: {$error_type['type']} - Should retry: " . ($should_retry ? 'YES' : 'NO'));
                
                // If this might be a temporary issue, try with different request settings
                if ($should_retry && $attempt < $max_retries) {
                    $wait_time = $error_type['wait_time'];
                    cgt_log("CGT API: {$error_type['type']} detected, retrying after {$wait_time} seconds");
                    sleep($wait_time);
                    
                    // CDN/timeout issues detected - timeout manager handles timeouts automatically
                    
                    // Try with alternative settings on retry
                    if ($attempt == 2) {
                        $request_args['headers'] = array(
                            'Content-Type' => 'application/json',
                            'Authorization' => 'Bearer ' . $this->api_key,
                            'CF-Connecting-IP' => $_SERVER['SERVER_ADDR'] ?? '127.0.0.1',
                        );
                        $request_args['httpversion'] = '1.0';
                        cgt_log("CGT API: Retry with enhanced headers for CDN bypass");
                    }
                    
                    $attempt++;
                    continue;
                }
                
                return new WP_Error('html_response_error', $error_message);
            }
            
            if ($response_code !== 200) {
                cgt_log("CGT API: Error response - {$response_body}");
                
                // Check for rate limiting or server errors that might benefit from retry
                if (($response_code === 429 || $response_code >= 500) && $attempt < $max_retries) {
                    $wait_time = min(60, 10 * $attempt); // 10s, 20s, 30s (max 60s)
                    cgt_log("CGT API: Rate limited or server error, waiting {$wait_time} seconds before retry");
                    sleep($wait_time);
                    $attempt++;
                    continue;
                }
                
                return new WP_Error('api_response_error', "HTTP {$response_code}: {$response_body}");
            }

            // Validate JSON response before parsing
            if (empty($response_body)) {
                cgt_log("CGT API: Empty response body");
                return new WP_Error('empty_response', 'Empty response from OpenAI API');
            }
            
            // Check if response looks like JSON
            $response_body = trim($response_body);
            if (!in_array($response_body[0], ['{', '['])) {
                cgt_log("CGT API: Response doesn't start with JSON characters: " . substr($response_body, 0, 100));
                return new WP_Error('invalid_json_format', 'Response does not appear to be valid JSON: ' . substr($response_body, 0, 200));
            }

            $response_data = json_decode($response_body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $json_error = json_last_error_msg();
                cgt_log("CGT API: JSON decode error - {$json_error}");
                cgt_log("CGT API: Raw response body: " . $response_body);
                return new WP_Error('json_decode_error', "JSON decode error: {$json_error}. Raw response: " . substr($response_body, 0, 500));
            }

            if (!isset($response_data['choices'][0]['message']['content'])) {
                cgt_log("CGT API: Invalid response structure");
                return new WP_Error('invalid_api_response', 'Invalid response from OpenAI API.');
            }

            cgt_log("CGT API: Translation successful on attempt {$attempt}");
            return $response_data['choices'][0]['message']['content'];
            }

            // This shouldn't be reached, but just in case
            return $last_error ?: new WP_Error('api_max_retries', "Maximum retries ({$max_retries}) exceeded");
        }, 'openai_api');
    }

    /**
     * Translate content with automatic chunking for large texts
     */
    public function translate_content_chunked($prompt, $max_retries = 3, $max_chunk_size = 3000) {
        // Check if the prompt is too large and needs chunking
        if (strlen($prompt) <= $max_chunk_size) {
            return $this->translate_content($prompt, $max_retries);
        }

        cgt_log("CGT API: Large content detected (" . strlen($prompt) . " chars), chunking translation");

        // Extract the translation instruction and content
        $parts = explode(':', $prompt, 2);
        if (count($parts) < 2) {
            // Fallback if prompt format is unexpected
            return $this->translate_content($prompt, $max_retries);
        }

        $instruction = trim($parts[0]) . ':';
        $content = trim($parts[1]);

        // Split content into manageable chunks
        $chunks = $this->split_content_into_chunks($content, $max_chunk_size - strlen($instruction) - 50);
        $translated_chunks = array();

        foreach ($chunks as $index => $chunk) {
            $chunk_prompt = $instruction . ' ' . $chunk;
            
            cgt_log("CGT API: Translating chunk " . ($index + 1) . " of " . count($chunks));
            
            $translated_chunk = $this->translate_content($chunk_prompt, $max_retries);
            
            if (is_wp_error($translated_chunk)) {
                cgt_log("CGT API: Failed to translate chunk " . ($index + 1));
                return $translated_chunk;
            }
            
            $translated_chunks[] = $translated_chunk;
            
            // Small delay between chunks to be nice to the API
            if ($index < count($chunks) - 1) {
                sleep(1);
            }
        }

        $result = implode(' ', $translated_chunks);
        cgt_log("CGT API: Successfully translated " . count($chunks) . " chunks");
        return $result;
    }

    /**
     * Split content into chunks at logical breakpoints
     */
    private function split_content_into_chunks($content, $max_size) {
        if (strlen($content) <= $max_size) {
            return array($content);
        }

        $chunks = array();
        $current_chunk = '';
        
        // Split by paragraphs first
        $paragraphs = preg_split('/\n\s*\n/', $content);
        
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if (empty($paragraph)) continue;
            
            // If adding this paragraph would exceed the limit
            if (strlen($current_chunk . "\n\n" . $paragraph) > $max_size) {
                if (!empty($current_chunk)) {
                    $chunks[] = trim($current_chunk);
                    $current_chunk = '';
                }
                
                // If paragraph itself is too large, split by sentences
                if (strlen($paragraph) > $max_size) {
                    $sentences = $this->split_by_sentences($paragraph, $max_size);
                    foreach ($sentences as $sentence) {
                        if (strlen($current_chunk . ' ' . $sentence) > $max_size) {
                            if (!empty($current_chunk)) {
                                $chunks[] = trim($current_chunk);
                                $current_chunk = '';
                            }
                        }
                        $current_chunk .= ($current_chunk ? ' ' : '') . $sentence;
                    }
                } else {
                    $current_chunk = $paragraph;
                }
            } else {
                $current_chunk .= ($current_chunk ? "\n\n" : '') . $paragraph;
            }
        }
        
        if (!empty($current_chunk)) {
            $chunks[] = trim($current_chunk);
        }
        
        return $chunks;
    }

    /**
     * Split paragraph by sentences if it's too large
     */
    private function split_by_sentences($text, $max_size) {
        if (strlen($text) <= $max_size) {
            return array($text);
        }

        $sentences = preg_split('/(?<=[.!?])\s+/', $text);
        $chunks = array();
        $current_chunk = '';
        
        foreach ($sentences as $sentence) {
            if (strlen($current_chunk . ' ' . $sentence) > $max_size) {
                if (!empty($current_chunk)) {
                    $chunks[] = trim($current_chunk);
                    $current_chunk = '';
                }
                
                // If single sentence is still too large, force split
                if (strlen($sentence) > $max_size) {
                    $chunks[] = substr($sentence, 0, $max_size - 3) . '...';
                    $current_chunk = '...' . substr($sentence, $max_size - 3);
                } else {
                    $current_chunk = $sentence;
                }
            } else {
                $current_chunk .= ($current_chunk ? ' ' : '') . $sentence;
            }
        }
        
        if (!empty($current_chunk)) {
            $chunks[] = trim($current_chunk);
        }
        
        return $chunks;
    }

    /**
     * Detect HTML error type and determine retry strategy
     */
    private function detect_html_error_type($response_body, $html_title, $response_code) {
        $title_lower = strtolower($html_title);
        $body_lower = strtolower($response_body);
        
        // Cloudflare-specific errors
        if (strpos($title_lower, '524') !== false || strpos($title_lower, 'timeout occurred') !== false) {
            return array(
                'type' => 'cloudflare_timeout',
                'message' => "Cloudflare 524 timeout error. The origin server didn't respond within Cloudflare's timeout window.\n\nThis typically means:\n- Server is overloaded\n- API request taking too long\n- Origin server timeout configuration too low\n\nTitle: {$html_title}",
                'should_retry' => true,
                'wait_time' => 30 // Longer wait for server recovery
            );
        }
        
        if (strpos($title_lower, '522') !== false || strpos($title_lower, 'connection timed out') !== false) {
            return array(
                'type' => 'cloudflare_connection_timeout',
                'message' => "Cloudflare 522 connection timeout. Cloudflare couldn't connect to the origin server.\n\nTitle: {$html_title}",
                'should_retry' => true,
                'wait_time' => 25
            );
        }
        
        if (strpos($title_lower, '523') !== false || strpos($title_lower, 'origin is unreachable') !== false) {
            return array(
                'type' => 'cloudflare_unreachable',
                'message' => "Cloudflare 523 error. Origin server is unreachable.\n\nTitle: {$html_title}",
                'should_retry' => true,
                'wait_time' => 20
            );
        }
        
        if (strpos($body_lower, 'cloudflare') !== false || strpos($title_lower, 'cloudflare') !== false) {
            return array(
                'type' => 'cloudflare_other',
                'message' => "Cloudflare error detected.\n\nTitle: {$html_title}\n\nHTTP Code: {$response_code}",
                'should_retry' => true,
                'wait_time' => 15
            );
        }
        
        // Other timeout/server errors
        if (strpos($title_lower, 'timeout') !== false || strpos($body_lower, 'timeout') !== false) {
            return array(
                'type' => 'server_timeout',
                'message' => "Server timeout error detected.\n\nTitle: {$html_title}\n\nHTTP Code: {$response_code}",
                'should_retry' => true,
                'wait_time' => 20
            );
        }
        
        // Gateway/proxy errors
        if ($response_code >= 502 && $response_code <= 504) {
            return array(
                'type' => 'gateway_error',
                'message' => "Gateway/Proxy error (HTTP {$response_code}).\n\nTitle: {$html_title}",
                'should_retry' => true,
                'wait_time' => 15
            );
        }
        
        // Rate limiting
        if ($response_code === 429 || strpos($title_lower, 'rate limit') !== false) {
            return array(
                'type' => 'rate_limit',
                'message' => "Rate limiting detected.\n\nTitle: {$html_title}",
                'should_retry' => true,
                'wait_time' => 60 // Longer wait for rate limits
            );
        }
        
        // Authentication/access errors (shouldn't retry)
        if ($response_code === 401 || $response_code === 403 || strpos($title_lower, 'access denied') !== false) {
            return array(
                'type' => 'access_denied',
                'message' => "Access denied or authentication error.\n\nTitle: {$html_title}\n\nHTTP Code: {$response_code}",
                'should_retry' => false,
                'wait_time' => 0
            );
        }
        
        // Generic HTML error
        return array(
            'type' => 'generic_html',
            'message' => "Received HTML response instead of JSON.\n\nTitle: {$html_title}\n\nHTTP Code: {$response_code}\n\nThis often indicates proxy/firewall interference or server-side redirect.",
            'should_retry' => true,
            'wait_time' => 15
        );
    }

    /**
     * Detect if this is a staging environment
     */
    private function is_staging_environment() {
        $site_url = site_url();
        $server_name = $_SERVER['SERVER_NAME'] ?? '';
        
        // Common staging indicators
        $staging_indicators = array(
            'staging', 'dev', 'test', 'demo', 'preview', 'beta', 'alpha',
            'clixsysites.com', 'wpengine', 'pantheon', 'kinsta', 'local'
        );
        
        foreach ($staging_indicators as $indicator) {
            if (strpos(strtolower($site_url), $indicator) !== false ||
                strpos(strtolower($server_name), $indicator) !== false) {
                return true;
            }
        }
        
        // Check environment constants
        if (defined('WP_ENV') && in_array(WP_ENV, array('staging', 'development', 'dev', 'test'))) {
            return true;
        }
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            return true;
        }
        
        return false;
    }

    /**
     * Diagnose common staging environment issues
     */
    public function diagnose_staging_issues() {
        $issues = array();
        
        // Check if we can reach the OpenAI API at all
        $test_response = wp_remote_get('https://api.openai.com/v1/models', array(
            'timeout' => 30,
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->api_key,
                'User-Agent' => 'WordPress/CGT-Plugin-Diagnostics'
            )
        ));
        
        if (is_wp_error($test_response)) {
            $issues[] = "Cannot reach OpenAI API: " . $test_response->get_error_message();
        } else {
            $test_body = wp_remote_retrieve_body($test_response);
            $test_code = wp_remote_retrieve_response_code($test_response);
            
            if ($test_code !== 200) {
                $issues[] = "OpenAI API returned HTTP {$test_code}: {$test_body}";
            } elseif (stripos($test_body, '<!DOCTYPE') === 0) {
                $issues[] = "OpenAI API returning HTML instead of JSON - proxy/firewall interference detected";
            } else {
                $issues[] = "OpenAI API is reachable and returning JSON responses";
            }
        }
        
        // Check WordPress HTTP configuration
        $wp_config_issues = array();
        
        if (!function_exists('curl_init')) {
            $wp_config_issues[] = "cURL is not available";
        }
        
        if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL) {
            $wp_config_issues[] = "WP_HTTP_BLOCK_EXTERNAL is enabled - external requests blocked";
        }
        
        if (defined('WP_ACCESSIBLE_HOSTS')) {
            $accessible_hosts = WP_ACCESSIBLE_HOSTS;
            if (strpos($accessible_hosts, 'api.openai.com') === false) {
                $wp_config_issues[] = "api.openai.com not in WP_ACCESSIBLE_HOSTS";
            }
        }
        
        if (!empty($wp_config_issues)) {
            $issues[] = "WordPress HTTP configuration issues: " . implode(', ', $wp_config_issues);
        }
        
        // Check server environment
        $server_info = array(
            'PHP Version' => PHP_VERSION,
            'WordPress Version' => get_bloginfo('version'),
            'User Agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            'Server Software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'HTTPS' => is_ssl() ? 'Yes' : 'No',
        );
        
        cgt_log("CGT API Diagnostics: " . print_r(array(
            'issues' => $issues,
            'server_info' => $server_info
        ), true));
        
        return array(
            'issues' => $issues,
            'server_info' => $server_info
        );
    }
}