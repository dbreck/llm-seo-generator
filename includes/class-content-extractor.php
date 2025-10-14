<?php
/**
 * Content Extractor Class
 * 
 * Extracts meaningful content from WPBakery shortcodes for SEO analysis
 * Based on the patterns from js_composer_salient/assets/js/vendors/seo.js
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Content_Extractor {
    
    /**
     * Extract content from a post for SEO analysis
     * 
     * @param int $post_id Post ID
     * @return array Extracted content data
     */
    public function extract_content($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            throw new Exception(__('Post not found', 'llm-seo-generator'));
        }
        
        $content_data = array(
            'post_title' => $post->post_title,
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'extracted_text' => '',
            'headings' => array(),
            'links' => array(),
            'images' => array(),
            'is_wpbakery' => false
        );
        
        // Check if this is a WPBakery page
        if (strpos($post->post_content, '[vc_row') !== false) {
            $content_data['is_wpbakery'] = true;
            $content_data['extracted_text'] = $this->extract_text_from_shortcodes($post->post_content);
            $content_data['headings'] = $this->extract_headings_from_shortcodes($post->post_content);
            $content_data['links'] = $this->extract_links_from_shortcodes($post->post_content);
            $content_data['images'] = $this->extract_images_from_shortcodes($post->post_content);
        } else {
            // Regular content (Gutenberg or Classic Editor)
            $content_data['extracted_text'] = wp_strip_all_tags($post->post_content);
        }
        
        return $content_data;
    }
    
    /**
     * Extract text content from WPBakery shortcodes
     * Based on the JavaScript function extractTextFromShortcodes()
     * 
     * @param string $content Post content with shortcodes
     * @return string Extracted text
     */
    private function extract_text_from_shortcodes($content) {
        $extracted_texts = array();
        
        // Pattern to match shortcodes and their attributes
        $shortcode_pattern = '/\[([a-zA-Z_]+)([^\]]*)\]|\[\/([a-zA-Z_]+)\]|([^\[]+)/';
        
        // Pattern to extract text from specific attributes
        $text_attr_pattern = '/(?:text|text_content|quote)\s*=\s*"([^"]*)"/';
        
        // Ensure this is a WPBakery page
        if (!preg_match('/\[vc_row\b/', $content)) {
            return wp_strip_all_tags($content);
        }
        
        $stack = array();
        
        preg_match_all($shortcode_pattern, $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            if (!empty($match[1])) {
                // Opening shortcode tag
                $attrs = $match[2];
                
                // Extract text from attributes that begin with "text"
                preg_match_all($text_attr_pattern, $attrs, $attr_matches);
                foreach ($attr_matches[1] as $text_content) {
                    $text_content = trim($text_content);
                    if ($text_content !== 'true' && !empty($text_content)) {
                        $extracted_texts[] = $text_content;
                    }
                }
                
                $stack[] = array('tag' => $match[1], 'text' => '');
                
            } elseif (!empty($match[3])) {
                // Closing shortcode tag
                $nested_content = '';
                while (!empty($stack)) {
                    $top = array_pop($stack);
                    if ($top['tag'] === $match[3]) {
                        if (!empty(trim($top['text']))) {
                            $extracted_texts[] = trim($top['text']);
                        }
                        break;
                    } else {
                        $nested_content = $top['text'] . $nested_content;
                    }
                }
                if (!empty($stack)) {
                    $stack[count($stack) - 1]['text'] .= $nested_content;
                }
                
            } elseif (!empty($match[4])) {
                // Text content
                if (!empty($stack)) {
                    $stack[count($stack) - 1]['text'] .= $match[4];
                }
            }
        }
        
        return implode(' ', $extracted_texts);
    }
    
    /**
     * Extract headings from WPBakery shortcodes
     * 
     * @param string $content Post content
     * @return array Array of headings with their levels
     */
    private function extract_headings_from_shortcodes($content) {
        $headings = array();
        
        // Extract from vc_custom_heading shortcode
        preg_match_all('/\[vc_custom_heading([^\]]*)\]/i', $content, $matches);
        foreach ($matches[1] as $attrs) {
            $text = $this->extract_attribute_value($attrs, 'text');
            $tag = $this->extract_attribute_value($attrs, 'font_container');
            
            if ($text) {
                // Parse font_container to get heading level
                $level = 'h2'; // default
                if (preg_match('/tag:([^|]+)/', $tag, $tag_matches)) {
                    $level = trim($tag_matches[1]);
                }
                
                $headings[] = array(
                    'text' => $text,
                    'level' => $level
                );
            }
        }
        
        // Extract from split_line_heading shortcode (Salient specific)
        preg_match_all('/\[split_line_heading([^\]]*)\]/i', $content, $matches);
        foreach ($matches[1] as $attrs) {
            $text = $this->extract_attribute_value($attrs, 'text_content');
            $font_style = $this->extract_attribute_value($attrs, 'font_style');
            
            if ($text && in_array($font_style, array('h1', 'h2', 'h3', 'h4', 'h5', 'h6'))) {
                $headings[] = array(
                    'text' => $text,
                    'level' => $font_style
                );
            }
        }
        
        return $headings;
    }
    
    /**
     * Extract links from WPBakery shortcodes
     * 
     * @param string $content Post content
     * @return array Array of links
     */
    private function extract_links_from_shortcodes($content) {
        $links = array();
        
        // Extract from nectar_btn shortcode
        preg_match_all('/\[nectar_btn([^\]]*)\]/i', $content, $matches);
        foreach ($matches[1] as $attrs) {
            $url = $this->extract_attribute_value($attrs, 'url');
            $text = $this->extract_attribute_value($attrs, 'text');
            
            if ($url && $text) {
                $links[] = array(
                    'url' => $url,
                    'text' => $text,
                    'type' => 'button'
                );
            }
        }
        
        // Extract from nectar_cta shortcode
        preg_match_all('/\[nectar_cta([^\]]*)\]/i', $content, $matches);
        foreach ($matches[1] as $attrs) {
            $url = $this->extract_attribute_value($attrs, 'url');
            $text = $this->extract_attribute_value($attrs, 'link_text');
            
            if ($url && $text) {
                $links[] = array(
                    'url' => $url,
                    'text' => $text,
                    'type' => 'cta'
                );
            }
        }
        
        // Extract from fancy_box shortcode
        preg_match_all('/\[fancy_box([^\]]*)\]/i', $content, $matches);
        foreach ($matches[1] as $attrs) {
            $url = $this->extract_attribute_value($attrs, 'link_url');
            
            if ($url) {
                $links[] = array(
                    'url' => $url,
                    'text' => '',
                    'type' => 'fancy_box'
                );
            }
        }
        
        return $links;
    }
    
    /**
     * Extract images from WPBakery shortcodes
     * 
     * @param string $content Post content
     * @return array Array of image data
     */
    private function extract_images_from_shortcodes($content) {
        $images = array();
        
        // Extract image IDs from various shortcodes
        $image_patterns = array(
            'image' => '/image="([^"]+)"/',
            'image_url' => '/image_url="([^"]+)"/',
            'image_1_url' => '/image_1_url="([^"]+)"/',
            'image_2_url' => '/image_2_url="([^"]+)"/',
            'fws_image' => '/fws_image="([^"]+)"/'
        );
        
        foreach ($image_patterns as $type => $pattern) {
            preg_match_all($pattern, $content, $matches);
            foreach ($matches[1] as $image_value) {
                if (is_numeric($image_value)) {
                    // It's an attachment ID
                    $image_data = wp_get_attachment_image_src($image_value, 'full');
                    if ($image_data) {
                        $images[] = array(
                            'id' => $image_value,
                            'url' => $image_data[0],
                            'alt' => get_post_meta($image_value, '_wp_attachment_image_alt', true),
                            'type' => $type
                        );
                    }
                } else {
                    // It's a URL
                    $images[] = array(
                        'id' => null,
                        'url' => $image_value,
                        'alt' => '',
                        'type' => $type
                    );
                }
            }
        }
        
        return $images;
    }
    
    /**
     * Extract attribute value from shortcode attributes string
     * 
     * @param string $attrs Attributes string
     * @param string $attr_name Attribute name to extract
     * @return string|null Attribute value or null if not found
     */
    private function extract_attribute_value($attrs, $attr_name) {
        $pattern = '/' . preg_quote($attr_name) . '\s*=\s*"([^"]*)"/';
        if (preg_match($pattern, $attrs, $matches)) {
            return $matches[1];
        }
        return null;
    }
    
    /**
     * Get content summary for LLM analysis
     * 
     * @param int $post_id Post ID
     * @return string Formatted content summary
     */
    public function get_content_summary($post_id) {
        $content_data = $this->extract_content($post_id);
        
        $summary = array();
        
        // Add post title
        $summary[] = "Page Title: " . $content_data['post_title'];
        
        // Add main content
        if (!empty($content_data['extracted_text'])) {
            $summary[] = "Main Content: " . substr($content_data['extracted_text'], 0, 1000);
        }
        
        // Add headings
        if (!empty($content_data['headings'])) {
            $heading_texts = array_map(function($h) { return $h['text']; }, $content_data['headings']);
            $summary[] = "Headings: " . implode(', ', $heading_texts);
        }
        
        // Add link texts
        if (!empty($content_data['links'])) {
            $link_texts = array_filter(array_map(function($l) { return $l['text']; }, $content_data['links']));
            if (!empty($link_texts)) {
                $summary[] = "Call-to-Action Text: " . implode(', ', $link_texts);
            }
        }
        
        return implode("\n\n", $summary);
    }
}