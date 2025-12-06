<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Language Switcher Widget
 * Provides a widget interface for the enhanced language switcher
 */
class CGT_Language_Switcher_Widget extends WP_Widget {

    /**
     * Constructor
     */
    public function __construct() {
        $widget_options = array(
            'classname' => 'cgt_language_switcher_widget',
            'description' => __('Advanced language switcher with multiple display formats', 'cgt-translate'),
            'customize_selective_refresh' => true,
        );
        
        parent::__construct(
            'cgt_language_switcher',
            __('CGT Language Switcher', 'cgt-translate'),
            $widget_options
        );
    }

    /**
     * Outputs the content of the widget
     *
     * @param array $args     Display arguments
     * @param array $instance The settings for the particular instance of the widget
     */
    public function widget($args, $instance) {
        // Get language switcher instance
        $language_switcher = CGT_Language_Switcher::get_instance();
        
        // Prepare shortcode attributes from widget settings
        $shortcode_atts = $this->prepare_shortcode_attributes($instance);
        
        // Check if we should display the widget
        if (!$this->should_display_widget($instance)) {
            return;
        }

        echo $args['before_widget'];

        // Widget title
        if (!empty($instance['title'])) {
            echo $args['before_title'] . apply_filters('widget_title', $instance['title']) . $args['after_title'];
        }

        // Render language switcher
        echo '<div class="cgt-widget-language-switcher">';
        echo $language_switcher->render_language_switcher_shortcode($shortcode_atts);
        echo '</div>';

        echo $args['after_widget'];
    }

    /**
     * Outputs the settings update form
     *
     * @param array $instance Current settings
     */
    public function form($instance) {
        // Default settings
        $instance = wp_parse_args((array) $instance, $this->get_default_settings());
        ?>
        <div class="cgt-widget-form">
            <!-- Title -->
            <p>
                <label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Title:', 'cgt-translate'); ?></label>
                <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo esc_attr($instance['title']); ?>" />
            </p>

            <!-- Display Format -->
            <p>
                <label for="<?php echo $this->get_field_id('format'); ?>"><?php _e('Display Format:', 'cgt-translate'); ?></label>
                <select class="widefat" id="<?php echo $this->get_field_id('format'); ?>" name="<?php echo $this->get_field_name('format'); ?>">
                    <option value="buttons" <?php selected($instance['format'], 'buttons'); ?>><?php _e('Buttons', 'cgt-translate'); ?></option>
                    <option value="dropdown" <?php selected($instance['format'], 'dropdown'); ?>><?php _e('Dropdown', 'cgt-translate'); ?></option>
                    <option value="flags" <?php selected($instance['format'], 'flags'); ?>><?php _e('Flags', 'cgt-translate'); ?></option>
                    <option value="links" <?php selected($instance['format'], 'links'); ?>><?php _e('Links', 'cgt-translate'); ?></option>
                </select>
            </p>

            <!-- Style -->
            <p>
                <label for="<?php echo $this->get_field_id('style'); ?>"><?php _e('Style:', 'cgt-translate'); ?></label>
                <select class="widefat" id="<?php echo $this->get_field_id('style'); ?>" name="<?php echo $this->get_field_name('style'); ?>">
                    <option value="default" <?php selected($instance['style'], 'default'); ?>><?php _e('Default', 'cgt-translate'); ?></option>
                    <option value="minimal" <?php selected($instance['style'], 'minimal'); ?>><?php _e('Minimal', 'cgt-translate'); ?></option>
                    <option value="compact" <?php selected($instance['style'], 'compact'); ?>><?php _e('Compact', 'cgt-translate'); ?></option>
                </select>
            </p>

            <!-- Position -->
            <p>
                <label for="<?php echo $this->get_field_id('position'); ?>"><?php _e('Position:', 'cgt-translate'); ?></label>
                <select class="widefat" id="<?php echo $this->get_field_id('position'); ?>" name="<?php echo $this->get_field_name('position'); ?>">
                    <option value="horizontal" <?php selected($instance['position'], 'horizontal'); ?>><?php _e('Horizontal', 'cgt-translate'); ?></option>
                    <option value="vertical" <?php selected($instance['position'], 'vertical'); ?>><?php _e('Vertical', 'cgt-translate'); ?></option>
                </select>
            </p>

            <!-- Size -->
            <p>
                <label for="<?php echo $this->get_field_id('size'); ?>"><?php _e('Size:', 'cgt-translate'); ?></label>
                <select class="widefat" id="<?php echo $this->get_field_id('size'); ?>" name="<?php echo $this->get_field_name('size'); ?>">
                    <option value="small" <?php selected($instance['size'], 'small'); ?>><?php _e('Small', 'cgt-translate'); ?></option>
                    <option value="medium" <?php selected($instance['size'], 'medium'); ?>><?php _e('Medium', 'cgt-translate'); ?></option>
                    <option value="large" <?php selected($instance['size'], 'large'); ?>><?php _e('Large', 'cgt-translate'); ?></option>
                </select>
            </p>

            <!-- Show Flags -->
            <p>
                <input class="checkbox" type="checkbox" <?php checked($instance['show_flags'], true); ?> id="<?php echo $this->get_field_id('show_flags'); ?>" name="<?php echo $this->get_field_name('show_flags'); ?>" />
                <label for="<?php echo $this->get_field_id('show_flags'); ?>"><?php _e('Show Flags', 'cgt-translate'); ?></label>
            </p>

            <!-- Show Text -->
            <p>
                <input class="checkbox" type="checkbox" <?php checked($instance['show_text'], true); ?> id="<?php echo $this->get_field_id('show_text'); ?>" name="<?php echo $this->get_field_name('show_text'); ?>" />
                <label for="<?php echo $this->get_field_id('show_text'); ?>"><?php _e('Show Text Labels', 'cgt-translate'); ?></label>
            </p>

            <!-- Include Languages -->
            <p>
                <label for="<?php echo $this->get_field_id('include'); ?>"><?php _e('Include Languages (comma-separated codes):', 'cgt-translate'); ?></label>
                <input class="widefat" id="<?php echo $this->get_field_id('include'); ?>" name="<?php echo $this->get_field_name('include'); ?>" type="text" value="<?php echo esc_attr($instance['include']); ?>" />
                <small class="description"><?php _e('Leave empty to include all available languages. Example: en,es,fr', 'cgt-translate'); ?></small>
            </p>

            <!-- Exclude Languages -->
            <p>
                <label for="<?php echo $this->get_field_id('exclude'); ?>"><?php _e('Exclude Languages (comma-separated codes):', 'cgt-translate'); ?></label>
                <input class="widefat" id="<?php echo $this->get_field_id('exclude'); ?>" name="<?php echo $this->get_field_name('exclude'); ?>" type="text" value="<?php echo esc_attr($instance['exclude']); ?>" />
                <small class="description"><?php _e('Languages to exclude from display. Example: en,fr', 'cgt-translate'); ?></small>
            </p>

            <!-- Custom Labels -->
            <p>
                <label for="<?php echo $this->get_field_id('custom_labels'); ?>"><?php _e('Custom Labels:', 'cgt-translate'); ?></label>
                <textarea class="widefat" rows="3" id="<?php echo $this->get_field_id('custom_labels'); ?>" name="<?php echo $this->get_field_name('custom_labels'); ?>"><?php echo esc_textarea($instance['custom_labels']); ?></textarea>
                <small class="description"><?php _e('Custom language labels. Format: en:English,es:Español or JSON format', 'cgt-translate'); ?></small>
            </p>

            <!-- Redirect Method -->
            <p>
                <label for="<?php echo $this->get_field_id('redirect_method'); ?>"><?php _e('Redirect Method:', 'cgt-translate'); ?></label>
                <select class="widefat" id="<?php echo $this->get_field_id('redirect_method'); ?>" name="<?php echo $this->get_field_name('redirect_method'); ?>">
                    <option value="auto" <?php selected($instance['redirect_method'], 'auto'); ?>><?php _e('Auto (find translated page)', 'cgt-translate'); ?></option>
                    <option value="page" <?php selected($instance['redirect_method'], 'page'); ?>><?php _e('Current page only', 'cgt-translate'); ?></option>
                    <option value="homepage" <?php selected($instance['redirect_method'], 'homepage'); ?>><?php _e('Language homepage', 'cgt-translate'); ?></option>
                </select>
            </p>

            <!-- Display Conditions -->
            <fieldset style="border: 1px solid #ddd; padding: 10px; margin-top: 15px;">
                <legend><strong><?php _e('Display Conditions', 'cgt-translate'); ?></strong></legend>
                
                <p>
                    <input class="checkbox" type="checkbox" <?php checked($instance['show_on_front_page'], true); ?> id="<?php echo $this->get_field_id('show_on_front_page'); ?>" name="<?php echo $this->get_field_name('show_on_front_page'); ?>" />
                    <label for="<?php echo $this->get_field_id('show_on_front_page'); ?>"><?php _e('Show on front page', 'cgt-translate'); ?></label>
                </p>

                <p>
                    <input class="checkbox" type="checkbox" <?php checked($instance['show_on_posts'], true); ?> id="<?php echo $this->get_field_id('show_on_posts'); ?>" name="<?php echo $this->get_field_name('show_on_posts'); ?>" />
                    <label for="<?php echo $this->get_field_id('show_on_posts'); ?>"><?php _e('Show on single posts', 'cgt-translate'); ?></label>
                </p>

                <p>
                    <input class="checkbox" type="checkbox" <?php checked($instance['show_on_pages'], true); ?> id="<?php echo $this->get_field_id('show_on_pages'); ?>" name="<?php echo $this->get_field_name('show_on_pages'); ?>" />
                    <label for="<?php echo $this->get_field_id('show_on_pages'); ?>"><?php _e('Show on pages', 'cgt-translate'); ?></label>
                </p>

                <p>
                    <input class="checkbox" type="checkbox" <?php checked($instance['show_on_archives'], true); ?> id="<?php echo $this->get_field_id('show_on_archives'); ?>" name="<?php echo $this->get_field_name('show_on_archives'); ?>" />
                    <label for="<?php echo $this->get_field_id('show_on_archives'); ?>"><?php _e('Show on archive pages', 'cgt-translate'); ?></label>
                </p>

                <p>
                    <input class="checkbox" type="checkbox" <?php checked($instance['hide_if_no_translations'], true); ?> id="<?php echo $this->get_field_id('hide_if_no_translations'); ?>" name="<?php echo $this->get_field_name('hide_if_no_translations'); ?>" />
                    <label for="<?php echo $this->get_field_id('hide_if_no_translations'); ?>"><?php _e('Hide if no translations available', 'cgt-translate'); ?></label>
                </p>
            </fieldset>

            <!-- Custom CSS Class -->
            <p style="margin-top: 15px;">
                <label for="<?php echo $this->get_field_id('custom_class'); ?>"><?php _e('Custom CSS Class:', 'cgt-translate'); ?></label>
                <input class="widefat" id="<?php echo $this->get_field_id('custom_class'); ?>" name="<?php echo $this->get_field_name('custom_class'); ?>" type="text" value="<?php echo esc_attr($instance['custom_class']); ?>" />
                <small class="description"><?php _e('Additional CSS class for custom styling', 'cgt-translate'); ?></small>
            </p>
        </div>

        <style>
        .cgt-widget-form .description {
            display: block;
            font-style: italic;
            color: #666;
            margin-top: 3px;
        }
        .cgt-widget-form fieldset {
            border-radius: 4px;
        }
        .cgt-widget-form legend {
            padding: 0 5px;
        }
        </style>
        <?php
    }

    /**
     * Sanitize widget form values as they are saved
     *
     * @param array $new_instance Values just sent to be saved
     * @param array $old_instance Previously saved values from database
     *
     * @return array Updated safe values to be saved
     */
    public function update($new_instance, $old_instance) {
        $instance = array();

        // Text fields
        $instance['title'] = sanitize_text_field($new_instance['title']);
        $instance['include'] = sanitize_text_field($new_instance['include']);
        $instance['exclude'] = sanitize_text_field($new_instance['exclude']);
        $instance['custom_labels'] = sanitize_textarea_field($new_instance['custom_labels']);
        $instance['custom_class'] = sanitize_html_class($new_instance['custom_class']);

        // Select fields
        $instance['format'] = in_array($new_instance['format'], array('buttons', 'dropdown', 'flags', 'links')) 
            ? $new_instance['format'] : 'buttons';
        $instance['style'] = in_array($new_instance['style'], array('default', 'minimal', 'compact')) 
            ? $new_instance['style'] : 'default';
        $instance['position'] = in_array($new_instance['position'], array('horizontal', 'vertical')) 
            ? $new_instance['position'] : 'horizontal';
        $instance['size'] = in_array($new_instance['size'], array('small', 'medium', 'large')) 
            ? $new_instance['size'] : 'medium';
        $instance['redirect_method'] = in_array($new_instance['redirect_method'], array('auto', 'page', 'homepage')) 
            ? $new_instance['redirect_method'] : 'auto';

        // Checkboxes
        $instance['show_flags'] = !empty($new_instance['show_flags']);
        $instance['show_text'] = !empty($new_instance['show_text']);
        $instance['show_on_front_page'] = !empty($new_instance['show_on_front_page']);
        $instance['show_on_posts'] = !empty($new_instance['show_on_posts']);
        $instance['show_on_pages'] = !empty($new_instance['show_on_pages']);
        $instance['show_on_archives'] = !empty($new_instance['show_on_archives']);
        $instance['hide_if_no_translations'] = !empty($new_instance['hide_if_no_translations']);

        return $instance;
    }

    /**
     * Get default widget settings
     *
     * @return array Default settings
     */
    private function get_default_settings() {
        return array(
            'title' => __('Languages', 'cgt-translate'),
            'format' => 'buttons',
            'style' => 'default',
            'position' => 'horizontal',
            'size' => 'medium',
            'show_flags' => false,
            'show_text' => true,
            'include' => '',
            'exclude' => '',
            'custom_labels' => '',
            'redirect_method' => 'auto',
            'show_on_front_page' => true,
            'show_on_posts' => true,
            'show_on_pages' => true,
            'show_on_archives' => true,
            'hide_if_no_translations' => false,
            'custom_class' => '',
        );
    }

    /**
     * Prepare shortcode attributes from widget instance
     *
     * @param array $instance Widget instance
     * @return array Shortcode attributes
     */
    private function prepare_shortcode_attributes($instance) {
        $atts = array(
            'format' => $instance['format'],
            'style' => $instance['style'],
            'position' => $instance['position'],
            'size' => $instance['size'],
            'show_flags' => $instance['show_flags'] ? 'true' : 'false',
            'show_text' => $instance['show_text'] ? 'true' : 'false',
            'redirect_method' => $instance['redirect_method'],
        );

        // Optional attributes
        if (!empty($instance['include'])) {
            $atts['include'] = $instance['include'];
        }
        if (!empty($instance['exclude'])) {
            $atts['exclude'] = $instance['exclude'];
        }
        if (!empty($instance['custom_labels'])) {
            $atts['custom_labels'] = $instance['custom_labels'];
        }
        if (!empty($instance['custom_class'])) {
            $atts['class'] = $instance['custom_class'];
        }

        return $atts;
    }

    /**
     * Determine if widget should be displayed based on conditions
     *
     * @param array $instance Widget instance
     * @return bool True if should display, false otherwise
     */
    private function should_display_widget($instance) {
        // Check display conditions
        if (is_front_page() && !$instance['show_on_front_page']) {
            return false;
        }
        if (is_single() && !$instance['show_on_posts']) {
            return false;
        }
        if (is_page() && !is_front_page() && !$instance['show_on_pages']) {
            return false;
        }
        if ((is_archive() || is_home()) && !$instance['show_on_archives']) {
            return false;
        }

        // Check if translations are available
        if ($instance['hide_if_no_translations']) {
            $language_switcher = CGT_Language_Switcher::get_instance();
            $available_languages = $language_switcher->get_available_languages();
            
            // Filter languages based on include/exclude
            if (!empty($instance['include'])) {
                $include_langs = array_map('trim', explode(',', $instance['include']));
                $available_languages = array_intersect_key($available_languages, array_flip($include_langs));
            }
            if (!empty($instance['exclude'])) {
                $exclude_langs = array_map('trim', explode(',', $instance['exclude']));
                $available_languages = array_diff_key($available_languages, array_flip($exclude_langs));
            }

            // Hide if less than 2 languages available (current + at least one other)
            if (count($available_languages) < 2) {
                return false;
            }
        }

        return true;
    }
}

/**
 * Register the widget
 */
function cgt_register_language_switcher_widget() {
    register_widget('CGT_Language_Switcher_Widget');
}
add_action('widgets_init', 'cgt_register_language_switcher_widget');