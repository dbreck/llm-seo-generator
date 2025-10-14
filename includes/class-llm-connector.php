<?php
/**
 * LLM Connector Class
 * 
 * Handles Claude API integration for SEO content generation
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_LLM_Connector {
    
    /**
     * Claude API endpoint
     */
    const CLAUDE_API_URL = 'https://api.anthropic.com/v1/messages';
    
    /**
     * Default model
     */
    const DEFAULT_MODEL = 'claude-3-haiku-20240307';
    
    /**
     * Generate SEO data using Claude API
     * 
     * @param int $post_id Post ID
     * @param array $content_data Extracted content data
     * @return array Generated SEO data
     * @throws Exception If API call fails
     */
    public function generate_seo_data($post_id, $content_data) {
        $api_key = get_option('llm_seo_claude_api_key');
        
        if (empty($api_key)) {
            throw new Exception(__('Claude API key not configured', 'llm-seo-generator'));
        }
        
        // Build prompt based on content
        $prompt = $this->build_seo_prompt($post_id, $content_data);
        
        // Make API request
        $response = $this->make_claude_request($api_key, $prompt);
        
        // Parse response
        return $this->parse_seo_response($response);
    }
    
    /**
     * Build SEO generation prompt
     * 
     * @param int $post_id Post ID
     * @param array $content_data Content data
     * @return string Formatted prompt
     */
    private function build_seo_prompt($post_id, $content_data) {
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
    private function get_site_context() {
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
     * Make request to Claude API
     * 
     * @param string $api_key API key
     * @param string $prompt Prompt text
     * @return array API response
     * @throws Exception If request fails
     */
    private function make_claude_request($api_key, $prompt) {
        $headers = array(
            'Content-Type' => 'application/json',
            'x-api-key' => $api_key,
            'anthropic-version' => '2023-06-01'
        );
        
        $body = array(
            'model' => self::DEFAULT_MODEL,
            'max_tokens' => 1000,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            )
        );
        
        $response = wp_remote_post(self::CLAUDE_API_URL, array(
            'headers' => $headers,
            'body' => json_encode($body),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            throw new Exception(__('API request failed: ', 'llm-seo-generator') . $response->get_error_message());
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code !== 200) {
            throw new Exception(__('API returned error: ', 'llm-seo-generator') . $response_code . ' - ' . $response_body);
        }
        
        $data = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception(__('Invalid JSON response from API', 'llm-seo-generator'));
        }
        
        return $data;
    }
    
    /**
     * Parse Claude API response to extract SEO data
     * 
     * @param array $response API response
     * @return array Parsed SEO data
     * @throws Exception If parsing fails
     */
    private function parse_seo_response($response) {
        if (!isset($response['content'][0]['text'])) {
            throw new Exception(__('Invalid response format from Claude API', 'llm-seo-generator'));
        }
        
        $content = $response['content'][0]['text'];
        
        // Try to extract JSON from the response
        if (preg_match('/\{[^}]+\}/', $content, $matches)) {
            $json_str = $matches[0];
        } else {
            $json_str = $content;
        }
        
        $seo_data = json_decode($json_str, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception(__('Could not parse SEO data from API response', 'llm-seo-generator'));
        }
        
        // Validate required fields
        $required_fields = array('focus-keyphrase', 'title', 'description');
        foreach ($required_fields as $field) {
            if (!isset($seo_data[$field])) {
                throw new Exception(__('Missing required field in API response: ', 'llm-seo-generator') . $field);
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
     * Test API connection
     * 
     * @param string $api_key API key to test
     * @return bool|WP_Error True if successful, WP_Error if failed
     */
    public function test_api_connection($api_key) {
        try {
            $test_prompt = "Please respond with only this JSON: {\"test\": \"success\"}";
            
            $headers = array(
                'Content-Type' => 'application/json',
                'x-api-key' => $api_key,
                'anthropic-version' => '2023-06-01'
            );
            
            $body = array(
                'model' => self::DEFAULT_MODEL,
                'max_tokens' => 100,
                'messages' => array(
                    array(
                        'role' => 'user',
                        'content' => $test_prompt
                    )
                )
            );
            
            $response = wp_remote_post(self::CLAUDE_API_URL, array(
                'headers' => $headers,
                'body' => json_encode($body),
                'timeout' => 15
            ));
            
            if (is_wp_error($response)) {
                return $response;
            }
            
            $response_code = wp_remote_retrieve_response_code($response);
            
            if ($response_code === 200) {
                return true;
            } else {
                return new WP_Error('api_error', __('API test failed with code: ', 'llm-seo-generator') . $response_code);
            }
            
        } catch (Exception $e) {
            return new WP_Error('api_exception', $e->getMessage());
        }
    }
    
    /**
     * Get usage statistics (if available from API)
     * 
     * @return array Usage stats
     */
    public function get_usage_stats() {
        // This would require additional API calls to get usage data
        // For now, return local tracking data
        return array(
            'requests_today' => get_option('llm_seo_requests_today', 0),
            'requests_total' => get_option('llm_seo_requests_total', 0),
            'last_request' => get_option('llm_seo_last_request', '')
        );
    }
    
    /**
     * Track API usage
     * 
     * @param array $request_data Request data for tracking
     */
    private function track_usage($request_data = array()) {
        $today = date('Y-m-d');
        $last_date = get_option('llm_seo_last_request_date', '');
        
        if ($last_date !== $today) {
            // Reset daily counter
            update_option('llm_seo_requests_today', 1);
            update_option('llm_seo_last_request_date', $today);
        } else {
            // Increment daily counter
            $current = get_option('llm_seo_requests_today', 0);
            update_option('llm_seo_requests_today', $current + 1);
        }
        
        // Increment total counter
        $total = get_option('llm_seo_requests_total', 0);
        update_option('llm_seo_requests_total', $total + 1);
        
        // Update last request time
        update_option('llm_seo_last_request', current_time('mysql'));
    }
}