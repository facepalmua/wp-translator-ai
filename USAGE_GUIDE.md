# CGT Translate Plugin - Menu & Language Switcher Usage Guide

This comprehensive guide covers how to use the new menu translation and enhanced language switcher features in the CGT Translate plugin.

## Table of Contents

1. [Overview](#overview)
2. [Menu Translation System](#menu-translation-system)
3. [Enhanced Language Switcher](#enhanced-language-switcher)
4. [Language Switcher Widget](#language-switcher-widget)
5. [Best Practices](#best-practices)
6. [Troubleshooting](#troubleshooting)

---

## Overview

The CGT Translate plugin now includes two major new features:

- **Menu Translation System**: Automatically translate WordPress navigation menus and replace internal links with their translated versions
- **Enhanced Language Switcher**: Advanced language switching functionality with multiple display formats, shortcode support, and widget integration

---

## Menu Translation System

### Accessing Menu Translations

1. Navigate to **WordPress Admin → ChatGPT Translate → Menu Translations**
2. You'll see a list of all available menus on your site

### Scanning Menus for Translation Opportunities

#### Individual Menu Scanning
1. Click the **"Scan"** button next to any menu
2. The system will analyze all menu items for:
   - Internal links to pages/posts
   - Available translations for linked content
   - Custom menu titles that may need translation
   - Menu hierarchy and structure

#### Bulk Menu Scanning
1. Select multiple menus using checkboxes
2. Choose **"Scan Selected Menus"** from the bulk actions dropdown
3. Click **"Apply"** to scan all selected menus simultaneously

### Creating Translated Menus

#### From Scan Results
1. After scanning, click **"Create Translations"** for any menu
2. Select target languages from the modal dialog
3. Choose which menus to create translations for
4. Click **"Create Translated Menus"** to begin the process

#### Manual Translation Creation
1. Use the **"Create Translations"** button without scanning first
2. The system will scan automatically before creating translations

### Translation Process

The menu translation system will:

1. **Analyze Menu Structure**: Identify menu items, hierarchy, and relationships
2. **Find Page Translations**: Locate translated versions of linked pages/posts
3. **Update Internal Links**: Replace original page links with translated page links
4. **Translate Custom Titles**: Use the string translation system for custom menu titles
5. **Preserve Hierarchy**: Maintain parent-child relationships in translated menus
6. **Assign to Languages**: Automatically assign translated menus to appropriate languages

### Managing Translated Menus

#### Viewing Translation Status
- The main menu list shows translation status for each menu
- Green checkmarks indicate completed translations
- Red X marks show menus without translations

#### Menu Assignment
- Translated menus are automatically assigned to their respective languages
- You can manually assign menus in **Appearance → Menus**
- Use theme customizer to set language-specific menu locations

---

## Enhanced Language Switcher

### Using the Shortcode

The enhanced language switcher provides a powerful shortcode with multiple customization options:

```php
[cgt_language_switcher]
```

#### Basic Examples

**Simple button switcher:**
```php
[cgt_language_switcher format="buttons"]
```

**Dropdown with flags:**
```php
[cgt_language_switcher format="dropdown" show_flags="true"]
```

**Flag-only switcher:**
```php
[cgt_language_switcher format="flags" show_text="false"]
```

**Vertical links:**
```php
[cgt_language_switcher format="links" position="vertical"]
```

#### Complete Parameter Reference

| Parameter | Options | Default | Description |
|-----------|---------|---------|-------------|
| `format` | `buttons`, `dropdown`, `flags`, `links` | `buttons` | Display format |
| `style` | `default`, `minimal`, `compact` | `default` | Visual style |
| `show_flags` | `true`, `false` | `false` | Display country flags |
| `show_text` | `true`, `false` | `true` | Display language names |
| `exclude` | comma-separated codes | - | Languages to exclude |
| `include` | comma-separated codes | - | Languages to include only |
| `custom_labels` | JSON or key:value pairs | - | Custom language labels |
| `position` | `horizontal`, `vertical` | `horizontal` | Layout direction |
| `size` | `small`, `medium`, `large` | `medium` | Size variation |
| `class` | CSS class names | - | Custom CSS classes |
| `redirect_method` | `auto`, `page`, `homepage` | `auto` | How to handle redirects |

#### Advanced Examples

**Custom labels with JSON:**
```php
[cgt_language_switcher custom_labels='{"en":"English","es":"Español","fr":"Français"}']
```

**Custom labels with key:value pairs:**
```php
[cgt_language_switcher custom_labels="en:ENG,es:ESP,fr:FRA"]
```

**Specific languages only:**
```php
[cgt_language_switcher include="en,es" exclude="fr,de"]
```

**Compact flag switcher:**
```php
[cgt_language_switcher format="flags" style="compact" show_text="false" size="small"]
```

### Adding to Navigation Menus

#### Method 1: Using the Menu Admin Interface

1. Go to **Appearance → Menus**
2. Look for the **"Language Switcher"** box in the left sidebar
3. Check the **"Language Switcher"** option
4. Click **"Add to Menu"**
5. Configure the format and options in the menu item settings
6. Save the menu

#### Method 2: Custom Menu Item

1. In **Appearance → Menus**, expand **"Custom Links"**
2. Set URL to: `#cgt-language-switcher`
3. Set Link Text to: `Language Switcher`
4. Add to menu and configure as needed

### Menu Integration Features

When added to menus, the language switcher:

- Inherits menu styling automatically
- Supports dropdown functionality
- Maintains accessibility standards
- Works with most WordPress themes
- Adapts to mobile menu systems

---

## Language Switcher Widget

### Adding the Widget

1. Go to **Appearance → Widgets**
2. Find **"CGT Language Switcher"** in the available widgets
3. Drag it to your desired sidebar or widget area
4. Configure the settings (see below)

### Widget Configuration Options

#### Basic Settings
- **Title**: Widget title (optional)
- **Display Format**: Choose between buttons, dropdown, flags, or links
- **Style**: Select default, minimal, or compact styling
- **Position**: Horizontal or vertical layout
- **Size**: Small, medium, or large sizing

#### Display Options
- **Show Flags**: Enable/disable country flag display
- **Show Text Labels**: Enable/disable language name text
- **Include Languages**: Specify which languages to include
- **Exclude Languages**: Specify which languages to exclude
- **Custom Labels**: Set custom names for languages

#### Advanced Options
- **Redirect Method**: How language switching works
- **Custom CSS Class**: Additional CSS classes for styling

#### Display Conditions
- **Show on front page**: Control homepage visibility
- **Show on single posts**: Control post page visibility
- **Show on pages**: Control static page visibility
- **Show on archive pages**: Control archive/category page visibility
- **Hide if no translations available**: Automatically hide when no translations exist

### Widget Examples

#### Sidebar Language Selector
- Format: Dropdown
- Show Flags: Yes
- Show Text: Yes
- Position: Horizontal

#### Footer Language Links
- Format: Links
- Show Flags: No
- Show Text: Yes
- Position: Horizontal
- Style: Minimal

#### Mobile-Optimized Widget
- Format: Buttons
- Show Flags: Yes
- Show Text: Yes
- Position: Vertical
- Size: Small

---

## Best Practices

### Menu Translation Best Practices

1. **Translate Content First**: Ensure your pages and posts are translated before creating menu translations
2. **Use Consistent Naming**: Keep menu names consistent across languages (e.g., "Main Menu EN", "Main Menu ES")
3. **Check Menu Assignments**: Verify translated menus are assigned to correct theme locations
4. **Test Navigation**: Always test translated menus on the frontend
5. **Regular Updates**: Re-scan menus after adding new content or translations

### Language Switcher Best Practices

1. **Strategic Placement**: Place language switchers in easily accessible locations (header, footer, sidebar)
2. **Consistent Design**: Use consistent styling across all language switchers on your site
3. **Mobile Optimization**: Test language switchers on mobile devices
4. **User Experience**: Consider using flags for visual recognition but include text labels for clarity
5. **Performance**: Use widgets instead of shortcodes in sidebars for better caching

### SEO Considerations

1. **hreflang Tags**: The plugin handles hreflang tags automatically for translated content
2. **URL Structure**: Maintain consistent URL patterns across language versions
3. **Menu Structure**: Keep menu structures similar across languages for better user experience
4. **Internal Linking**: Translated menus automatically handle internal link corrections

---

## Troubleshooting

### Common Issues and Solutions

#### Database Errors
**Issue**: "Table doesn't exist" errors
**Solution**: 
1. Deactivate and reactivate the plugin to trigger table creation
2. Check the **Translation Logs** page for database creation status
3. Contact support if tables aren't created automatically

#### Menu Translation Not Working
**Issue**: Menu items not being translated
**Solution**:
1. Ensure the pages/posts have translations with proper meta fields
2. Check that `_cgt_translations` meta field contains translated post IDs
3. Verify menu item URLs point to internal content
4. Re-scan the menu to refresh translation detection

#### Language Switcher Not Appearing
**Issue**: Shortcode or widget not displaying
**Solution**:
1. Check that multiple languages are available on your site
2. Verify include/exclude parameters aren't filtering out all languages
3. Ensure the current page has language context (meta fields set)
4. Check for JavaScript errors in browser console

#### Translation Links Not Working
**Issue**: Language switcher links don't work correctly
**Solution**:
1. Verify translated pages exist and are published
2. Check that translated pages have proper language meta fields
3. Ensure URLs are accessible and not returning 404 errors
4. Test redirect method settings (auto vs. homepage)

#### Styling Issues
**Issue**: Language switcher doesn't match theme styling
**Solution**:
1. Use custom CSS classes to override plugin styles
2. Check theme compatibility with dropdown functionality
3. Test different style options (minimal, compact)
4. Use browser developer tools to identify conflicting CSS

### Debug Information

#### Checking Language Detection
```php
// Add this to functions.php temporarily to debug current language detection
add_action('wp_footer', function() {
    if (current_user_can('manage_options')) {
        $switcher = CGT_Language_Switcher::get_instance();
        echo '<div style="background: #fff; border: 1px solid #000; padding: 10px; position: fixed; bottom: 0; right: 0; z-index: 9999;">';
        echo 'Current Language: ' . $switcher->get_current_language();
        echo '<br>Available Languages: ' . implode(', ', array_keys($switcher->get_available_languages()));
        echo '</div>';
    }
});
```

#### Checking Menu Translation Status
1. Go to **ChatGPT Translate → Translation Logs**
2. Look for menu-related log entries
3. Check for any error messages during menu scanning or translation

#### Verifying Database Tables
The plugin requires these database tables:
- `wp_cgt_menu_translations`
- `wp_cgt_menu_item_translations`
- `wp_cgt_widget_translations`

### Getting Help

#### Log Files
Check these locations for detailed error information:
- **WordPress Debug Log**: `/wp-content/debug.log`
- **Plugin Log**: `/wp-content/plugins/clixsy-translate-gpt/logs/cgt-translation.log`
- **Translation Logs Page**: WordPress Admin → ChatGPT Translate → Translation Logs

#### Support Information
When requesting support, please provide:
1. WordPress version
2. Plugin version
3. Active theme name
4. Any error messages from logs
5. Steps to reproduce the issue
6. Screenshots of the problem

---

## Advanced Usage

### Custom Development

#### Hooking into Menu Translation
```php
// Filter translated menu items before display
add_filter('cgt_translated_menu_items', function($items, $menu_id, $language) {
    // Custom logic to modify translated menu items
    return $items;
}, 10, 3);
```

#### Custom Language Switcher Rendering
```php
// Override language switcher output
add_filter('cgt_language_switcher_output', function($output, $atts, $languages) {
    // Custom HTML generation
    return $custom_output;
}, 10, 3);
```

#### Theme Integration
```php
// Add language switcher to theme templates
function my_theme_language_switcher() {
    if (function_exists('CGT_Language_Switcher')) {
        $switcher = CGT_Language_Switcher::get_instance();
        echo $switcher->render_language_switcher_shortcode(array(
            'format' => 'dropdown',
            'show_flags' => 'true',
            'style' => 'minimal'
        ));
    }
}

// Use in theme templates
my_theme_language_switcher();
```

This completes the comprehensive usage guide for the new menu translation and language switcher features. The system is designed to be user-friendly while offering advanced customization options for developers and power users.