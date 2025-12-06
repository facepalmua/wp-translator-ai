<?php
/**
 * Simple test script to verify content analyzer functionality
 * Run this from WordPress admin to test the analyzer
 */

// Ensure WordPress is loaded
if (!defined('ABSPATH')) {
    die('WordPress not loaded');
}

// Test content with Gutenberg blocks
$test_content = '<!-- wp:heading -->
<h2>Welcome to Our Website</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>This is a sample paragraph with some text that needs to be translated.</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul>
<li>First item in the list</li>
<li>Second item with more details</li>
</ul>
<!-- /wp:list -->

<!-- wp:quote -->
<blockquote class="wp-block-quote">
<p>"Quality is not an act, it is a habit."</p>
<cite>Aristotle</cite>
</blockquote>
<!-- /wp:quote -->';

echo "<h2>Content Analyzer Test</h2>";

// Test if WordPress block functions are available
if (function_exists('has_blocks')) {
    echo "<p><strong>✓ WordPress block functions available</strong></p>";
    echo "<p>has_blocks() result: " . (has_blocks($test_content) ? 'TRUE' : 'FALSE') . "</p>";
} else {
    echo "<p><strong>✗ WordPress block functions NOT available</strong></p>";
    return;
}

if (function_exists('parse_blocks')) {
    $blocks = parse_blocks($test_content);
    echo "<p>parse_blocks() found " . count($blocks) . " blocks</p>";
    
    echo "<h3>Block Details:</h3>";
    foreach ($blocks as $i => $block) {
        echo "<p>Block {$i}: " . ($block['blockName'] ?? 'No name') . "</p>";
    }
} else {
    echo "<p><strong>✗ parse_blocks function NOT available</strong></p>";
}

// Test the actual analyzer
if (class_exists('CGT_Content_Analyzer')) {
    echo "<h3>CGT Content Analyzer Test:</h3>";
    $analyzer = CGT_Content_Analyzer::get_instance();
    $analysis = $analyzer->analyze_content($test_content);
    
    echo "<pre>";
    print_r($analysis);
    echo "</pre>";
    
    echo "<p><strong>Summary:</strong> " . $analyzer->get_analysis_summary($analysis) . "</p>";
    
    // Test expected result
    if ($analysis['recommendation'] === 'batch' && $analysis['core_gutenberg_blocks'] >= 3) {
        echo "<p><strong>✓ PASS: Content correctly identified as suitable for batch translation</strong></p>";
    } else {
        echo "<p><strong>✗ FAIL: Content not correctly analyzed</strong></p>";
        echo "<p>Expected: recommendation='batch' and core_gutenberg_blocks >= 3</p>";
        echo "<p>Got: recommendation='{$analysis['recommendation']}' and core_gutenberg_blocks={$analysis['core_gutenberg_blocks']}</p>";
    }
} else {
    echo "<p><strong>✗ CGT_Content_Analyzer class NOT available</strong></p>";
}
?>