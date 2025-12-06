<?php
/**
 * Direct cURL test to bypass WordPress HTTP API completely
 * This will help identify if the 30s timeout is from WordPress or system level
 */

// Test direct cURL without WordPress
function test_direct_curl() {
    echo "<h2>Direct cURL Test (No WordPress HTTP API)</h2>";
    
    $start_time = microtime(true);
    
    // Initialize cURL
    $ch = curl_init();
    
    // Set cURL options directly
    curl_setopt_array($ch, array(
        CURLOPT_URL => 'https://httpbin.org/delay/10', // 10 second delay to test timeout
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 600,           // 10 minutes
        CURLOPT_CONNECTTIMEOUT => 60,     // 1 minute to connect
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_USERAGENT => 'Direct-cURL-Test/1.0',
        CURLOPT_VERBOSE => false,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => array(
            'Accept: application/json',
            'Cache-Control: no-cache'
        )
    ));
    
    echo "<p><strong>Starting direct cURL request at:</strong> " . date('H:i:s') . "</p>";
    echo "<p><strong>Target URL:</strong> https://httpbin.org/delay/10</p>";
    echo "<p><strong>Configured timeout:</strong> 600 seconds</p>";
    echo "<p>This should take about 10 seconds if working correctly...</p>";
    
    // Execute request
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $total_time = curl_getinfo($ch, CURLINFO_TOTAL_TIME);
    
    curl_close($ch);
    
    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);
    
    echo "<h3>Results:</h3>";
    echo "<p><strong>Duration:</strong> {$duration} seconds</p>";
    echo "<p><strong>Total time (cURL):</strong> {$total_time} seconds</p>";
    echo "<p><strong>HTTP Code:</strong> {$http_code}</p>";
    
    if ($error) {
        echo "<p style='color: red;'><strong>cURL Error:</strong> {$error}</p>";
        
        // Check if it's the same 30-second timeout
        if ($duration >= 29 && $duration <= 31) {
            echo "<p style='color: red;'><strong>CONFIRMED:</strong> Same 30-second timeout occurs with direct cURL!</p>";
            echo "<p>This indicates a <strong>system-level timeout</strong> in Local by Flywheel.</p>";
        }
    } else {
        echo "<p style='color: green;'><strong>Success!</strong> Response received.</p>";
        echo "<p>First 500 chars of response:</p>";
        echo "<pre>" . htmlspecialchars(substr($response, 0, 500)) . "</pre>";
    }
    
    echo "<hr>";
}

// Test WordPress HTTP API
function test_wordpress_http() {
    echo "<h2>WordPress HTTP API Test</h2>";
    
    $start_time = microtime(true);
    
    echo "<p><strong>Starting WordPress HTTP request at:</strong> " . date('H:i:s') . "</p>";
    echo "<p><strong>Target URL:</strong> https://httpbin.org/delay/10</p>";
    
    $args = array(
        'timeout' => 600,
        'sslverify' => true,
        'user-agent' => 'WordPress-HTTP-Test/1.0'
    );
    
    $response = wp_remote_get('https://httpbin.org/delay/10', $args);
    
    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);
    
    echo "<h3>Results:</h3>";
    echo "<p><strong>Duration:</strong> {$duration} seconds</p>";
    
    if (is_wp_error($response)) {
        $error = $response->get_error_message();
        echo "<p style='color: red;'><strong>WordPress HTTP Error:</strong> {$error}</p>";
    } else {
        $code = wp_remote_retrieve_response_code($response);
        echo "<p><strong>HTTP Code:</strong> {$code}</p>";
        echo "<p style='color: green;'><strong>Success!</strong> WordPress HTTP API worked.</p>";
    }
    
    echo "<hr>";
}

// Run tests if this is accessed directly
if (basename($_SERVER['PHP_SELF']) === 'test-direct-curl.php') {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>cURL vs WordPress HTTP Timeout Test</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 40px; }
            pre { background: #f5f5f5; padding: 10px; }
            hr { margin: 40px 0; }
        </style>
    </head>
    <body>
        <h1>Timeout Test: Direct cURL vs WordPress HTTP API</h1>
        <p>This test will help identify whether the 30-second timeout is from WordPress or system-level.</p>
        
        <?php
        test_direct_curl();
        
        if (function_exists('wp_remote_get')) {
            test_wordpress_http();
        } else {
            echo "<p><em>WordPress functions not available in this context.</em></p>";
        }
        ?>
        
        <h2>Conclusion</h2>
        <p>If both tests fail with ~30 seconds, it's a <strong>Local by Flywheel system limitation</strong>.</p>
        <p>If only WordPress HTTP fails, it's a <strong>WordPress configuration issue</strong>.</p>
        
    </body>
    </html>
    <?php
}
?>