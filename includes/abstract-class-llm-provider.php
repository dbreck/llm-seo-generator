<?php
/**
 * Abstract LLM Provider Base Class
 * 
 * Defines the standard interface for all LLM providers (API and local)
 * Ensures consistent implementation across Claude, OpenAI, Ollama, etc.
 */

if (!defined('ABSPATH')) {
    exit;
}

abstract class LLM_SEO_Abstract_Provider {
    
    /**
     * Provider unique identifier
     */
    protected $provider_id;
    
    /**
     * Provider display name
     */
    protected $provider_name;
    
    /**
     * Provider type (api, local)
     */
    protected $provider_type;
    
    /**
     * Provider configuration
     */
    protected $config;
    
    /**
     * Last error message
     */
    protected $last_error;
    
    /**
     * Constructor
     * 
     * @param array $config Provider configuration
     */
    public function __construct($config = array()) {
        $this->config = $config;
        $this->init();
    }
    
    /**
     * Initialize provider
     * Override in child classes for provider-specific setup
     */
    protected function init() {
        // Override in child classes
    }
    
    /**
     * Get provider ID
     * 
     * @return string Provider unique identifier
     */
    public function get_provider_id() {
        return $this->provider_id;
    }
    
    /**
     * Get provider name
     * 
     * @return string Provider display name
     */
    public function get_provider_name() {
        return $this->provider_name;
    }
    
    /**
     * Get provider type
     * 
     * @return string Provider type (api, local)
     */
    public function get_provider_type() {
        return $this->provider_type;
    }
    
    /**
     * Check if provider is available
     * 
     * @return bool True if provider can be used
     */
    abstract public function is_available();
    
    /**
     * Test provider connection
     * 
     * @return bool|WP_Error True if successful, WP_Error if failed
     */
    abstract public function test_connection();
    
    /**
     * Generate SEO data
     * 
     * @param int $post_id Post ID
     * @param array $content_data Extracted content data
     * @return array Generated SEO data
     * @throws Exception If generation fails
     */
    abstract public function generate_seo_data($post_id, $content_data);
    
    /**
     * Get available models for this provider
     * 
     * @return array Array of model identifiers and names
     */
    abstract public function get_available_models();
    
    /**
     * Get provider configuration fields
     * 
     * @return array Configuration field definitions
     */
    abstract public function get_config_fields();
    
    /**
     * Validate provider configuration
     * 
     * @param array $config Configuration to validate
     * @return bool|WP_Error True if valid, WP_Error if invalid
     */
    abstract public function validate_config($config);
    
    /**
     * Get last error message
     * 
     * @return string|null Last error message or null
     */
    public function get_last_error() {
        return $this->last_error;
    }
    
    /**
     * Set error message
     * 
     * @param string $error Error message
     */
    protected function set_error($error) {
        $this->last_error = $error;
    }
    
    /**
     * Clear error message
     */
    protected function clear_error() {
        $this->last_error = null;
    }
    
    /**
     * Build SEO prompt based on content
     * 
     * @param int $post_id Post ID
     * @param array $content_data Content data
     * @return string Formatted prompt
     */
    protected function build_seo_prompt($post_id, $content_data) {
        $post = get_post($post_id);
        $site_name = get_bloginfo('name');
        $site_description = get_bloginfo('description');
        
        // Get site context
        $site_context = $this->get_site_context();
        
        $prompt = "You are an SEO expert helping to optimize a WordPress page. Generate SEO fields based on the following content:\n\n";
        
        // Site context
        $prompt .= "SITE CONTEXT:\n";
        $prompt .= "Site Name: {$site_name}\n";
        $prompt .= "Site Description: {$site_description}\n";
        $prompt .= "Business Type: {$site_context['business_type']}\n";
        $prompt .= "Target Location: {$site_context['location']}\n\n";
        
        // Page content
        $prompt .= "PAGE CONTENT:\n";
        $prompt .= "Page Title: {$content_data['post_title']}\n";
        $prompt .= "Page Type: " . get_post_type($post_id) . "\n";
        
        if (!empty($content_data['extracted_text'])) {
            $prompt .= "Main Content: " . substr($content_data['extracted_text'], 0, 1500) . "\n";
        }
        
        if (!empty($content_data['headings'])) {
            $prompt .= "Key Headings: ";
            foreach ($content_data['headings'] as $heading) {
                $prompt .= $heading['text'] . " (" . $heading['level'] . "), ";
            }
            $prompt = rtrim($prompt, ', ') . "\n";
        }
        
        if (!empty($content_data['links'])) {
            $link_texts = array_filter(array_map(function($l) { return $l['text']; }, $content_data['links']));
            if (!empty($link_texts)) {
                $prompt .= "Call-to-Action Text: " . implode(', ', $link_texts) . "\n";
            }
        }
        
        $prompt .= "\nSEO REQUIREMENTS:\n";
        $prompt .= "- Focus Keyphrase: 1-4 words, natural language, highly relevant to content\n";
        $prompt .= "- SEO Title: 50-60 characters, compelling and descriptive, include focus keyphrase\n";
        $prompt .= "- Meta Description: 150-160 characters, action-oriented, include focus keyphrase\n\n";
        
        $prompt .= "Please respond with ONLY a JSON object in this exact format:\n";
        $prompt .= '{"focus-keyphrase": "example phrase", "title": "Example SEO Title", "description": "Example meta description that encourages clicks."}';
        
        return $prompt;
    }
    
    /**
     * Get site context for better SEO generation
     * 
     * @return array Site context data
     */
    protected function get_site_context() {
        // Try to determine business type and location from site content
        $context = array(
            'business_type' => get_option('llm_seo_business_type', 'business'),
            'location' => get_option('llm_seo_location', ''),
            'target_audience' => get_option('llm_seo_target_audience', '')
        );
        
        // Auto-detect from site name/description if not set
        if (empty($context['business_type'])) {
            $site_name = strtolower(get_bloginfo('name'));
            $site_desc = strtolower(get_bloginfo('description'));
            
            if (strpos($site_name . ' ' . $site_desc, 'real estate') !== false) {
                $context['business_type'] = 'real estate';
            } elseif (strpos($site_name . ' ' . $site_desc, 'restaurant') !== false) {
                $context['business_type'] = 'restaurant';
            } elseif (strpos($site_name . ' ' . $site_desc, 'hotel') !== false) {
                $context['business_type'] = 'hospitality';
            }
        }
        
        return $context;
    }
    
    /**
     * Parse SEO response from LLM
     * 
     * @param string $response Raw response from LLM
     * @return array Parsed SEO data
     * @throws Exception If parsing fails
     */
    protected function parse_seo_response($response) {
        // Try to extract JSON from the response
        if (preg_match('/\{[^}]+\}/', $response, $matches)) {
            $json_str = $matches[0];
        } else {
            $json_str = $response;
        }
        
        $seo_data = json_decode($json_str, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception(__('Could not parse SEO data from LLM response', 'llm-seo-generator'));
        }
        
        // Validate required fields
        $required_fields = array('focus-keyphrase', 'title', 'description');
        foreach ($required_fields as $field) {
            if (!isset($seo_data[$field])) {
                throw new Exception(__('Missing required field in LLM response: ', 'llm-seo-generator') . $field);
            }
        }
        
        // Clean and validate the data
        $seo_data['focus-keyphrase'] = sanitize_text_field($seo_data['focus-keyphrase']);
        $seo_data['title'] = sanitize_text_field($seo_data['title']);
        $seo_data['description'] = sanitize_textarea_field($seo_data['description']);
        
        // Trim to appropriate lengths
        if (strlen($seo_data['title']) > 60) {
            $seo_data['title'] = substr($seo_data['title'], 0, 57) . '...';
        }
        
        if (strlen($seo_data['description']) > 160) {
            $seo_data['description'] = substr($seo_data['description'], 0, 157) . '...';
        }
        
        return $seo_data;
    }
    
    /**
     * Track usage for this provider
     * 
     * @param array $request_data Request data for tracking
     */
    protected function track_usage($request_data = array()) {
        $provider_key = 'llm_seo_usage_' . $this->provider_id;
        $today = date('Y-m-d');
        $last_date = get_option($provider_key . '_last_date', '');
        
        if ($last_date !== $today) {
            // Reset daily counter
            update_option($provider_key . '_today', 1);
            update_option($provider_key . '_last_date', $today);
        } else {
            // Increment daily counter
            $current = get_option($provider_key . '_today', 0);
            update_option($provider_key . '_today', $current + 1);
        }
        
        // Increment total counter
        $total = get_option($provider_key . '_total', 0);
        update_option($provider_key . '_total', $total + 1);
        
        // Update last request time
        update_option($provider_key . '_last_request', current_time('mysql'));
    }
    
    /**
     * Get usage statistics for this provider
     * 
     * @return array Usage stats
     */
    public function get_usage_stats() {
        $provider_key = 'llm_seo_usage_' . $this->provider_id;
        
        return array(
            'requests_today' => get_option($provider_key . '_today', 0),
            'requests_total' => get_option($provider_key . '_total', 0),
            'last_request' => get_option($provider_key . '_last_request', '')
        );
    }
}