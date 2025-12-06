<?php
/**
 * Generate MO files from CGT string translations
 * Run this script to create theme translation files
 */

// WordPress Bootstrap - try multiple paths
$wp_config_paths = [
    dirname(__FILE__) . '/../../../wp-config.php',
    dirname(__FILE__) . '/../../../../wp-config.php',
    '/Users/bogdanzaharchyshyn/Local Sites/clixsy/andrewpickettlaw.local/app/public/wp-config.php'
];

$wp_config_loaded = false;
foreach ($wp_config_paths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $wp_config_loaded = true;
        break;
    }
}

if (!$wp_config_loaded) {
    die("Could not find wp-config.php\n");
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

echo "=== CGT Translation File Generator ===\n\n";

global $wpdb;

// Get the string manager
require_once dirname(__FILE__) . '/includes/class-cgt-string-manager.php';
$manager = CGT_String_Manager::get_instance();

// Text domain to process
$text_domain = 'hd-genesis-childtheme';
$target_language = 'es'; // Spanish

echo "Processing text domain: {$text_domain}\n";
echo "Target language: {$target_language}\n\n";

// Get strings and translations
$strings_table = $wpdb->prefix . 'cgt_strings';
$translations_table = $wpdb->prefix . 'cgt_string_translations';

$query = "SELECT s.original_string, s.context, st.translated_string 
          FROM {$strings_table} s 
          JOIN {$translations_table} st ON s.string_id = st.string_id 
          WHERE s.text_domain = %s AND st.language_code = %s AND st.status = 'active'
          ORDER BY s.original_string";

$results = $wpdb->get_results($wpdb->prepare($query, $text_domain, $target_language));

if (empty($results)) {
    echo "❌ No translations found for text domain '{$text_domain}' in language '{$target_language}'\n";
    echo "Make sure you have:\n";
    echo "1. Scanned the theme for strings\n";
    echo "2. Translated the strings to Spanish\n";
    exit;
}

echo "✅ Found " . count($results) . " translations\n\n";

// Generate PO content
$po_content = '';

// PO header
$po_content .= "# Translation file for {$text_domain}\n";
$po_content .= "# Language: {$target_language}\n";
$po_content .= "# Generated: " . date('Y-m-d H:i:s') . "\n";
$po_content .= "# Generator: CGT String Translation Plugin\n";
$po_content .= "\n";

$po_content .= "msgid \"\"\n";
$po_content .= "msgstr \"\"\n";
$po_content .= "\"Language: {$target_language}\\n\"\n";
$po_content .= "\"MIME-Version: 1.0\\n\"\n";
$po_content .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$po_content .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$po_content .= "\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n";
$po_content .= "\n";

// Add translations
foreach ($results as $result) {
    // Context
    if (!empty($result->context)) {
        $po_content .= "msgctxt \"" . addslashes($result->context) . "\"\n";
    }
    
    // Original string
    $po_content .= "msgid \"" . addslashes($result->original_string) . "\"\n";
    
    // Translation
    $po_content .= "msgstr \"" . addslashes($result->translated_string) . "\"\n";
    $po_content .= "\n";
}

// Theme languages directory
$theme_dir = get_stylesheet_directory();
$languages_dir = $theme_dir . '/languages';

// Create languages directory if it doesn't exist
if (!is_dir($languages_dir)) {
    mkdir($languages_dir, 0755, true);
    echo "📁 Created languages directory: {$languages_dir}\n";
}

// Write PO file
$po_file = $languages_dir . "/{$text_domain}-{$target_language}.po";
$po_written = file_put_contents($po_file, $po_content);

if ($po_written === false) {
    echo "❌ Failed to write PO file: {$po_file}\n";
    exit;
}

echo "✅ Generated PO file: {$po_file}\n";

// Generate MO file using msgfmt if available
$mo_file = $languages_dir . "/{$text_domain}-{$target_language}.mo";

// Check if msgfmt is available
$msgfmt_available = false;
exec('which msgfmt', $output, $return_var);
if ($return_var === 0) {
    $msgfmt_available = true;
    
    // Generate MO file
    $command = "msgfmt -o " . escapeshellarg($mo_file) . " " . escapeshellarg($po_file);
    exec($command, $output, $return_var);
    
    if ($return_var === 0 && file_exists($mo_file)) {
        echo "✅ Generated MO file: {$mo_file}\n";
    } else {
        echo "⚠️  Failed to generate MO file with msgfmt\n";
        $msgfmt_available = false;
    }
}

// Fallback: Generate MO file manually (basic implementation)
if (!$msgfmt_available) {
    echo "📝 Generating MO file manually...\n";
    
    // Simple MO file generation
    $mo_content = '';
    
    // MO file header
    $mo_content .= pack('V', 0x950412de); // Magic number
    $mo_content .= pack('V', 0); // Version
    $mo_content .= pack('V', count($results)); // Number of strings
    $mo_content .= pack('V', 28); // Offset of table with original strings
    $mo_content .= pack('V', 28 + 8 * count($results)); // Offset of table with translation strings
    $mo_content .= pack('V', 0); // Size of hashing table
    $mo_content .= pack('V', 0); // Offset of hashing table
    
    // Build string tables
    $originals = '';
    $translations = '';
    $original_offsets = array();
    $translation_offsets = array();
    
    $current_offset = 0;
    foreach ($results as $result) {
        $original_offsets[] = array(strlen($result->original_string), $current_offset);
        $originals .= $result->original_string . "\0";
        $current_offset += strlen($result->original_string) + 1;
    }
    
    $current_offset = 0;
    foreach ($results as $result) {
        $translation_offsets[] = array(strlen($result->translated_string), $current_offset);
        $translations .= $result->translated_string . "\0";
        $current_offset += strlen($result->translated_string) + 1;
    }
    
    // Calculate offsets
    $strings_offset = 28 + 16 * count($results);
    
    // Add offset tables
    $original_table_offset = $strings_offset;
    foreach ($original_offsets as $offset) {
        $mo_content .= pack('V', $offset[0]); // Length
        $mo_content .= pack('V', $original_table_offset + $offset[1]); // Offset
    }
    
    $translation_table_offset = $original_table_offset + strlen($originals);
    foreach ($translation_offsets as $offset) {
        $mo_content .= pack('V', $offset[0]); // Length
        $mo_content .= pack('V', $translation_table_offset + $offset[1]); // Offset
    }
    
    // Add strings
    $mo_content .= $originals;
    $mo_content .= $translations;
    
    $mo_written = file_put_contents($mo_file, $mo_content);
    
    if ($mo_written !== false) {
        echo "✅ Generated MO file manually: {$mo_file}\n";
    } else {
        echo "❌ Failed to generate MO file\n";
    }
}

echo "\n=== Summary ===\n";
echo "Text Domain: {$text_domain}\n";
echo "Language: {$target_language}\n";
echo "Translations: " . count($results) . "\n";
echo "PO File: {$po_file}\n";
echo "MO File: {$mo_file}\n";

echo "\n=== Next Steps ===\n";
echo "1. The theme now loads text domain 'hd-genesis-childtheme'\n";
echo "2. Translation files are in: {$languages_dir}\n";
echo "3. Remove header-es.php (not needed with proper i18n)\n";
echo "4. Use only header.php with _e('example string', 'hd-genesis-childtheme')\n";
echo "5. WordPress will automatically load the correct translation\n";

echo "\n=== Test Translation ===\n";
echo "Visit your site and switch to Spanish with Polylang.\n";
echo "The string should now show: 'cadena de ejemplo'\n";

// Show sample translations found
echo "\n=== Sample Translations ===\n";
foreach (array_slice($results, 0, 5) as $result) {
    echo "'{$result->original_string}' → '{$result->translated_string}'\n";
}

if (count($results) > 5) {
    echo "... and " . (count($results) - 5) . " more\n";
}

echo "\n✅ Translation files generated successfully!\n";
?>