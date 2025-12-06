<?php
// File: class-cgt-meta-tags.php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('CGT_Meta_Tags')) {

    class CGT_Meta_Tags {

        private static $instance = null;

        private function __construct() {
            // Modify the <html> lang attribute early (priority 5)
            add_filter('language_attributes', array($this, 'modify_html_lang_attribute'), 5);

            // Add custom translation meta tags to the <head>
            add_action('wp_head', array($this, 'add_translation_meta_tags'));

            // Remove Yoast SEO's default og:locale Presenter
            add_filter('wpseo_frontend_presenters', array($this, 'remove_default_locale_presenter'), 20);
        }

        /**
         * Singleton instance
         *
         * @return CGT_Meta_Tags
         */
        public static function get_instance() {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Modify the <html> tag's lang attribute based on translation
         *
         * @param string $output The existing language attributes.
         * @return string Modified language attributes.
         */
        public function modify_html_lang_attribute($output) {
            if (is_singular()) {
                $post_id = get_queried_object_id();
                $current_lang = get_post_meta($post_id, '_cgt_current_language', true);

                if ($current_lang) {
                    // Convert language code to locale format, e.g., 'en' to 'en-US'
                    $locale = $this->get_locale_from_lang($current_lang);

                    if ($locale) {
                        // Remove existing lang attribute
                        $output = preg_replace('/lang="[^"]+"/', '', $output);

                        // Add new lang attribute
                        $output .= ' lang="' . esc_attr($locale) . '"';
                    }
                }
            }
            return $output;
        }

        /**
         * Add translation meta tags to the <head> section
         */
        public function add_translation_meta_tags() {
            if (is_singular()) {
                $post_id = get_queried_object_id();
                $translated_page = get_post_meta($post_id, '_cgt_translated_page', true);
                $alternative_page_id = get_post_meta($post_id, '_cgt_original_post_id', true);
                $current_lang = get_post_meta($post_id, '_cgt_current_language', true);
                $original_lang = get_post_meta($post_id, '_cgt_original_language', true);

                if ($translated_page && $current_lang) {
                    // Get original post ID and target language
                    $original_post_id = get_post_meta($post_id, '_cgt_original_post_id', true);
                    $target_lang = $current_lang;

                    if ($original_post_id && $target_lang) {
                        $source_lang = get_post_meta($original_post_id, '_cgt_current_language', true);
                        $source_locale = $this->get_locale_from_lang($original_lang);
                        $target_locale = $this->get_locale_from_lang($target_lang);

                        // Current page URL
                        $current_url = get_permalink($post_id);

                        // Get all translations
                        $translations = get_post_meta($original_post_id, '_cgt_translations', true);

                        if (!is_array($translations)) {
                            $translations = array();
                        }

                        // Add <link rel="alternate"> for the original page
                        if ($alternative_page_id && $original_lang) {
                            echo '<link rel="alternate" href="' . esc_url(get_permalink($alternative_page_id)) . '" hreflang="' . esc_attr($original_lang) . '" />' . "\n";
                            echo '<meta property="og:locale:alternate" content="' . esc_attr(str_replace('-', '_', $source_locale)) . '" />' . "\n";
                        }

                        // Add <link rel="alternate"> for the current translated page
                        if ($current_url && $target_lang) {
                            echo '<link rel="alternate" href="' . esc_url($current_url) . '" hreflang="' . esc_attr($target_lang) . '" />' . "\n";
                            echo '<meta property="og:locale" content="' . esc_attr(str_replace('-', '_', $target_locale)) . '" />' . "\n";
                        }

                        // Add <link rel="alternate"> for each additional translation
                        foreach ($translations as $translated_post_id) {
                            if ($translated_post_id != $post_id) {
                                $translated_lang = get_post_meta($translated_post_id, '_cgt_target_language', true);
                                $translated_locale = $this->get_locale_from_lang($translated_lang);
                                $translated_url = get_permalink($translated_post_id);

                                if ($translated_lang && $translated_url) {
                                    echo '<link rel="alternate" href="' . esc_url($translated_url) . '" hreflang="' . esc_attr($translated_lang) . '" />' . "\n";
                                    echo '<meta property="og:locale:alternate" content="' . esc_attr(str_replace('-', '_', $translated_locale)) . '" />' . "\n";
                                }
                            }
                        }

                        // Add <link rel="shortlink">
                        $shortlink = wp_get_shortlink($post_id);
                        if ($shortlink) {
                            echo '<link rel="shortlink" href="' . esc_url($shortlink) . '" />' . "\n";
                        }
                    }
                }
            }
        }

        /**
         * Remove Yoast SEO's default og:locale Presenter
         *
         * @param array $presenters Existing presenters.
         * @return array Modified presenters.
         */
        public function remove_default_locale_presenter($presenters) {
            return array_filter($presenters, function($presenter) {
                return ! ($presenter instanceof Yoast\WP\SEO\Presenters\Open_Graph\Locale_Presenter);
            });
        }

        /**
         * Map language codes to locale codes.
         *
         * @param string $lang_code The language code (e.g., 'en', 'es').
         * @return string|null The corresponding locale code or null if not mapped.
         */
        private function get_locale_from_lang($lang_code) {
            $locale_map = array(
                'en' => 'en-US',
                'es' => 'es-ES',
                'fr' => 'fr-FR',
                'de' => 'de-DE',
                // Add more mappings as needed
            );

            return isset($locale_map[$lang_code]) ? $locale_map[$lang_code] : 'en-US'; // Default to 'en-US'
        }
    }

    // Initialize the meta tags class
    CGT_Meta_Tags::get_instance();
}