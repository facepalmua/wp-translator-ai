# CLAUDE.md - Clixsy Translate GPT Plugin

WordPress plugin for ChatGPT-powered translation with Gutenberg sidebar and bulk translation admin interfaces.

## Development Commands

- `npm run build` - Build JavaScript assets
- `npm run start` - Development server with webpack analyzer

## Core Architecture

**Main File**: `chatgpt-translate.php` - Plugin initialization, singleton pattern classes
**PHP Classes**: `CGT_Settings`, `CGT_API`, `CGT_Translate`, `CGT_AJAX_Handler`, `CGT_Admin`, `CGT_Meta_Tags`, `CGT_GitHub_Updater`, `CGT_String_Manager`, `CGT_String_Scanner`, `CGT_String_Settings`, `CGT_Theme_Manager`
**JavaScript**: `src/index.js` (Gutenberg), `js/bulk-translate.js`, `js/string-translate.js`
**CSS**: `css/string-translate.css`

## Translation Workflows

1. **Individual Translation** (Gutenberg Sidebar) - Real-time block-by-block translation
2. **Bulk Translation** (Admin Page) - Batch processing with parent page hierarchy support
3. **String Translation System** - Theme/plugin string scanning and translation

### Meta Fields
- `_cgt_translated_page` - Translation flag
- `_cgt_alternative_url` - Original/alternate URL
- `_cgt_current_language` - Page language code
- `_cgt_original_language` - Source language
- `_cgt_original_post_id` - Original post ID
- `_cgt_target_language` - Target language
- `_cgt_translations` - Translated post IDs

### Key Features

**Performance**:
- Parallel processing for blocks (30+ threshold), cURL multi-handle
- Configurable ChatGPT models (gpt-4o-mini, gpt-4) with custom temperature
- Real-time progress tracking with detailed logging

**URL Translation**:
- Custom Permalinks plugin integration
- Hierarchy preservation, comprehensive logging

**Admin Interface**:
- Translation Logs page with system diagnostics
- GitHub Updater for private repositories

## Technical Notes

- Singleton pattern PHP classes, WordPress data API integration
- AJAX with nonce security, real-time progress tracking
- Polylang integration via `pll_set_post_language()`, `pll_save_post_translations()`
- Custom database table `wp_cgt_string_translations` for string management
- Must-use plugin generation for theme translations
- Template-based and URL pattern language detection methods
- Comprehensive logging: `cgt_log()`, `cgt_log_array()`, `cgt_log_polylang_info()`

## Advanced Features

### String Translation System
- **String Scanner**: Detects i18n functions (`__()`, `_e()`, etc.) in theme/plugin files
- **Database Management**: Custom table `wp_cgt_string_translations` with CRUD operations
- **Admin Interface**: Tabbed navigation with inline editing capabilities
- **Theme Manager**: 5-tab interface for setup, patterns, assignments, file generation
- **Language Detection**: URL patterns and template-based methods
- **Must-Use Plugin**: Auto-generated `cgt-theme-locale.php` for locale switching

### Additional Systems
- **Parent Page Hierarchy**: Automatic detection and translation to maintain URL structure
- **Category Translation**: AI-powered term translation with Polylang integration
- **Translation Protection**: Page unload warnings and visual notifications
- **Delete Management**: Individual/bulk delete with relationship cleanup
- **Progress Tracking**: Multi-phase progress system across parent/child translations
- **UI Enhancements**: Post status display, responsive design, loading states

## Security & Testing

**Security**:
- AJAX nonce verification, capability checking, input sanitization
- Granular permission management, data protection via post duplication

**Debugging**:
- Custom logging functions, WordPress notice filtering
- Real-time log viewing, performance diagnostics
- Error handling with retry logic, graceful degradation

## Recent Updates

- Fixed template-based language detection in must-use plugin
- Resolved inline string translation JavaScript errors
- Added localStorage persistence for UI state
- Enhanced must-use plugin with dual detection logic

## Custom Languages System

**Storage**: WordPress options table (`cgt_custom_languages`)
**Format**: Array with `language` and `variant` fields
**Admin Interface**: Dynamic repeater with 70+ languages and regional variants
**Integration**: Throughout plugin via `CGT_Settings`, `CGT_Admin`, `CGT_Theme_Manager`
**Fallback**: Polylang → Custom Languages → Default ['en', 'ru']

## URL Language Prefix System

**Overview**: Adds language codes to translated URLs (e.g., `site.com/es/page/`)

**Configuration**: WordPress options table (`cgt_url_settings`)
- Clean URLs: `site.com/es/page/` vs Directory URLs: `site.com/language/es/page/`
- Hide default language option

**Core Classes**:
- `CGT_URL_Manager`: URL modification, language detection, rewrite rules
- URL Settings tab in Theme Manager with live preview

**Integration**: WordPress rewrite system, post/page link filters, language detection from URLs

**Features**: Automatic URL generation, Polylang compatibility, comprehensive debugging