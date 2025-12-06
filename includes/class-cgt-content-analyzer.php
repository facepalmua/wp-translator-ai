<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_Content_Analyzer {
    private static $instance = null;

    private function __construct() {
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Analyze content and determine the best translation strategy
     *
     * @param string $content The content to analyze
     * @return array Analysis results
     */
    public function analyze_content($content) {
        $analysis = array(
            'has_blocks' => false,
            'block_count' => 0,
            'core_gutenberg_blocks' => 0,
            'custom_blocks' => 0,
            'acf_blocks' => 0,
            'block_types' => array(),
            'recommendation' => 'legacy', // legacy, individual, batch
            'reason' => ''
        );

        // Check if content has blocks
        if (!has_blocks($content)) {
            $analysis['recommendation'] = 'legacy';
            $analysis['reason'] = 'Content has no Gutenberg blocks';
            return $analysis;
        }

        $analysis['has_blocks'] = true;
        $blocks = parse_blocks($content);
        $analysis['block_count'] = count($blocks);

        // Define core Gutenberg block types
        $core_block_types = array(
            'core/paragraph',
            'core/heading',
            'core/list',
            'core/quote',
            'core/image',
            'core/gallery',
            'core/audio',
            'core/video',
            'core/file',
            'core/cover',
            'core/group',
            'core/columns',
            'core/separator',
            'core/spacer',
            'core/button',
            'core/buttons',
            'core/table',
            'core/code',
            'core/preformatted',
            'core/pullquote',
            'core/verse',
            'core/shortcode',
            'core/html',
            'core/classic'
        );

        // Analyze each block
        foreach ($blocks as $block) {
            // Skip empty blocks
            if ($this->is_empty_block(serialize_block($block))) {
                continue;
            }

            $block_name = $block['blockName'];
            if (!$block_name) {
                continue;
            }

            // Track block types
            if (!isset($analysis['block_types'][$block_name])) {
                $analysis['block_types'][$block_name] = 0;
            }
            $analysis['block_types'][$block_name]++;

            // Categorize blocks
            if (in_array($block_name, $core_block_types)) {
                $analysis['core_gutenberg_blocks']++;
            } elseif (strpos($block_name, 'acf/') === 0) {
                $analysis['acf_blocks']++;
            } else {
                $analysis['custom_blocks']++;
            }
        }

        // Determine recommendation
        $total_translatable_blocks = $analysis['core_gutenberg_blocks'] + $analysis['custom_blocks'] + $analysis['acf_blocks'];
        
        if ($total_translatable_blocks === 0) {
            $analysis['recommendation'] = 'legacy';
            $analysis['reason'] = 'No translatable blocks found';
        } elseif ($analysis['custom_blocks'] > 0 || $analysis['acf_blocks'] > 0) {
            $analysis['recommendation'] = 'individual';
            $analysis['reason'] = 'Contains custom or ACF blocks requiring individual translation';
        } elseif ($analysis['core_gutenberg_blocks'] >= 3) {
            // Only core Gutenberg blocks and enough of them - recommend batch translation
            $analysis['recommendation'] = 'batch';
            $analysis['reason'] = 'Pure Gutenberg content suitable for batch translation';
        } else {
            $analysis['recommendation'] = 'individual';
            $analysis['reason'] = 'Small number of blocks, individual translation is safer';
        }

        return $analysis;
    }

    /**
     * Analyze content from post ID
     *
     * @param int $post_id The post ID
     * @return array Analysis results
     */
    public function analyze_post_content($post_id) {
        $content = get_post_field('post_content', $post_id);
        if (!$content) {
            return array(
                'has_blocks' => false,
                'block_count' => 0,
                'core_gutenberg_blocks' => 0,
                'custom_blocks' => 0,
                'acf_blocks' => 0,
                'block_types' => array(),
                'recommendation' => 'legacy',
                'reason' => 'No content found'
            );
        }

        $analysis = $this->analyze_content($content);
        
        // Add post-specific information
        $analysis['post_id'] = $post_id;
        $analysis['post_type'] = get_post_type($post_id);
        $analysis['content_length'] = strlen($content);

        cgt_log("Content analysis for post {$post_id}: " . json_encode($analysis));

        return $analysis;
    }

    /**
     * Check if a block is empty or only contains whitespace
     *
     * @param string $serialized_block The serialized block content
     * @return bool True if empty
     */
    private function is_empty_block($serialized_block) {
        // Remove HTML comments (block delimiters)
        $content_without_comments = preg_replace('/<!--.*?-->/s', '', $serialized_block);
        
        // Remove HTML tags and check if there's meaningful content
        $text_content = strip_tags($content_without_comments);
        $text_content = trim($text_content);
        
        // Also check for blocks that only contain images or other non-text content
        // by looking for specific patterns that indicate meaningful content
        $has_meaningful_content = !empty($text_content) || 
                                 strpos($serialized_block, 'wp-image-') !== false ||
                                 strpos($serialized_block, 'wp-video-') !== false ||
                                 strpos($serialized_block, 'wp-audio-') !== false;
        
        return !$has_meaningful_content;
    }

    /**
     * Get a detailed summary of the content analysis
     *
     * @param array $analysis The analysis array
     * @return string Human-readable summary
     */
    public function get_analysis_summary($analysis) {
        $summary = array();
        
        if (!$analysis['has_blocks']) {
            return "Legacy HTML/text content without Gutenberg blocks";
        }

        $summary[] = "Total blocks: " . $analysis['block_count'];
        
        if ($analysis['core_gutenberg_blocks'] > 0) {
            $summary[] = "Core Gutenberg blocks: " . $analysis['core_gutenberg_blocks'];
        }
        
        if ($analysis['custom_blocks'] > 0) {
            $summary[] = "Custom blocks: " . $analysis['custom_blocks'];
        }
        
        if ($analysis['acf_blocks'] > 0) {
            $summary[] = "ACF blocks: " . $analysis['acf_blocks'];
        }

        if (!empty($analysis['block_types'])) {
            $block_type_summary = array();
            foreach ($analysis['block_types'] as $type => $count) {
                $block_type_summary[] = "{$type} ({$count})";
            }
            $summary[] = "Block types: " . implode(', ', $block_type_summary);
        }

        $summary[] = "Recommendation: " . strtoupper($analysis['recommendation']);
        $summary[] = "Reason: " . $analysis['reason'];

        return implode("\n", $summary);
    }
}

CGT_Content_Analyzer::get_instance();