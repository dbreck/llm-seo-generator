<?php

/**
 * OpenAI API Provider
 * 
 * OpenAI API integration for SEO content generation
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_OpenAI_Provider extends LLM_SEO_Abstract_Provider
{

    /**
     * OpenAI API endpoint
     */
    const API_URL = 'https://api.openai.com/v1/chat/completions';

    /**
     * Default model
     */
    const DEFAULT_MODEL = 'gpt-3.5-turbo';

    /**
     * Initialize provider
     */
    protected function init()
    {
        $this->provider_id = 'openai';
        $this->provider_name = 'OpenAI GPT';
        $this->provider_type = 'api';
    }

    /**
     * Check if provider is available
     * 
     * @return bool True if provider can be used
     */
    public function is_available()
    {
        // Check if we have an API key
        $api_key = $this->get_api_key();
        error_log('LLM SEO Generator: OpenAI availability check - API key present: ' . (!empty($api_key) ? 'YES' : 'NO'));
        if (!empty($api_key)) {
            error_log('LLM SEO Generator: OpenAI API key format: ' . substr($api_key, 0, 10) . '...');
        }
        return !empty($api_key);
    }

    /**
     * Test provider connection
     * 
     * @return bool|WP_Error True if successful, WP_Error if failed
     */
    public function test_connection()
    {
        $api_key = $this->get_api_key();

        if (empty($api_key)) {
            return new WP_Error('no_api_key', __('OpenAI API key not configured', 'llm-seo-generator'));
        }

        try {
            $test_prompt = "Please respond with only this JSON: {\"test\": \"success\"}";

            $headers = array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key
            );

            $body = array(
                'model' => $this->get_model(),
                'messages' => array(
                    array(
                        'role' => 'user',
                        'content' => $test_prompt
                    )
                ),
                'max_tokens' => 100,
                'temperature' => 0.1
            );

            $response = wp_remote_post(self::API_URL, array(
                'headers' => $headers,
                'body' => json_encode($body),
                'timeout' => 15
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $response_code = wp_remote_retrieve_response_code($response);

            if ($response_code === 200) {
                $this->clear_error();
                return true;
            } else {
                $response_body = wp_remote_retrieve_body($response);
                $error_data = json_decode($response_body, true);
                $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';

                return new WP_Error('api_error', __('OpenAI API test failed: ', 'llm-seo-generator') . $error_message);
            }
        } catch (Exception $e) {
            return new WP_Error('api_exception', $e->getMessage());
        }
    }

    /**
     * Generate SEO data
     * 
     * @param int $post_id Post ID
     * @param array $content_data Extracted content data
     * @return array Generated SEO data
     * @throws Exception If generation fails
     */
    public function generate_seo_data($post_id, $content_data)
    {
        if (!$this->is_configured()) {
            throw new Exception(__('OpenAI API key not configured. Please configure your API key in the settings.', 'llm-seo-generator'));
        }

        $api_key = $this->get_api_key();

        // Build prompt based on content
        $prompt = $this->build_seo_prompt($post_id, $content_data);

        // Make API request
        $response = $this->make_api_request($api_key, $prompt);

        // Parse response
        $seo_data = $this->parse_openai_response($response);

        // Track usage
        $this->track_usage(array(
            'post_id' => $post_id,
            'model' => $this->get_model(),
            'prompt_length' => strlen($prompt)
        ));

        return $seo_data;
    }

    /**
     * Get available models for this provider
     * 
     * @return array Array of model identifiers and names
     */
    public function get_available_models()
    {
        $fallback = array(
            'gpt-3.5-turbo' => 'GPT-3.5 Turbo (Fast & Cost-effective)',
            'gpt-4'         => 'GPT-4 (Most Capable)',
            'gpt-4-turbo'   => 'GPT-4 Turbo (Latest)',
            'gpt-4o'        => 'GPT-4o (Optimized)',
            'gpt-4o-mini'   => 'GPT-4o Mini (Efficient)',
        );

        $api_key = $this->get_api_key();
        if (empty($api_key)) {
            return $fallback;
        }

        $cache_key = 'llm_seo_openai_models_' . md5($api_key);
        $cached = get_transient($cache_key);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = wp_remote_get('https://api.openai.com/v1/models', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $api_key,
            ),
            'timeout' => 15,
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return $fallback;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['data']) || !is_array($body['data'])) {
            return $fallback;
        }

        $models = array();
        foreach ($body['data'] as $model) {
            if (empty($model['id'])) {
                continue;
            }
            $id = $model['id'];
            // Filter to chat-completion GPT models (skip embeddings, whisper, tts, dall-e, moderation, audio)
            if (!preg_match('/^(gpt-|chatgpt-|o1|o3|o4)/i', $id)) {
                continue;
            }
            if (preg_match('/(embedding|whisper|tts|dall-e|moderation|audio|realtime|transcribe|image)/i', $id)) {
                continue;
            }
            $models[$id] = $id;
        }

        if (empty($models)) {
            return $fallback;
        }

        ksort($models);
        set_transient($cache_key, $models, 12 * HOUR_IN_SECONDS);
        return $models;
    }

    /**
     * Get provider configuration fields
     * 
     * @return array Configuration field definitions
     */
    public function get_config_fields()
    {
        return array(
            'api_key' => array(
                'label' => __('OpenAI API Key', 'llm-seo-generator'),
                'type' => 'password',
                'description' => __('Your OpenAI API key. Get one at platform.openai.com', 'llm-seo-generator'),
                'required' => true,
                'placeholder' => 'sk-...'
            ),
            'model' => array(
                'label' => __('OpenAI Model', 'llm-seo-generator'),
                'type' => 'select',
                'description' => __('Choose the OpenAI model to use for SEO generation', 'llm-seo-generator'),
                'options' => $this->get_available_models(),
                'default' => self::DEFAULT_MODEL
            ),
            'max_tokens' => array(
                'label' => __('Max Tokens', 'llm-seo-generator'),
                'type' => 'number',
                'description' => __('Maximum tokens for OpenAI response (default: 1000)', 'llm-seo-generator'),
                'default' => 1000,
                'min' => 100,
                'max' => 4000
            ),
            'temperature' => array(
                'label' => __('Temperature', 'llm-seo-generator'),
                'type' => 'number',
                'description' => __('Creativity level (0.0-1.0, default: 0.7)', 'llm-seo-generator'),
                'default' => 0.7,
                'min' => 0.0,
                'max' => 1.0,
                'step' => 0.1
            )
        );
    }

    /**
     * Validate provider configuration
     * 
     * @param array $config Configuration to validate
     * @return bool|WP_Error True if valid, WP_Error if invalid
     */
    public function validate_config($config)
    {
        // Check API key
        if (empty($config['api_key'])) {
            return new WP_Error('missing_api_key', __('OpenAI API key is required', 'llm-seo-generator'));
        }

        if (!preg_match('/^sk-/', $config['api_key'])) {
            return new WP_Error('invalid_api_key', __('OpenAI API key format is invalid', 'llm-seo-generator'));
        }

        // Check model
        $available_models = array_keys($this->get_available_models());
        if (!empty($config['model']) && !in_array($config['model'], $available_models)) {
            return new WP_Error('invalid_model', __('Selected OpenAI model is not available', 'llm-seo-generator'));
        }

        // Check max_tokens
        if (isset($config['max_tokens'])) {
            $max_tokens = intval($config['max_tokens']);
            if ($max_tokens < 100 || $max_tokens > 4000) {
                return new WP_Error('invalid_max_tokens', __('Max tokens must be between 100 and 4000', 'llm-seo-generator'));
            }
        }

        // Check temperature
        if (isset($config['temperature'])) {
            $temperature = floatval($config['temperature']);
            if ($temperature < 0.0 || $temperature > 1.0) {
                return new WP_Error('invalid_temperature', __('Temperature must be between 0.0 and 1.0', 'llm-seo-generator'));
            }
        }

        return true;
    }

    /**
     * Get API key from configuration
     * 
     * @return string API key
     */
    private function get_api_key()
    {
        // Try multiple sources for the API key
        $api_key = '';

        // 1. From constructor config
        if (isset($this->config['api_key']) && !empty($this->config['api_key'])) {
            $api_key = $this->config['api_key'];
            error_log('LLM SEO Generator: OpenAI API key found in config');
        }
        // 2. From WordPress options (direct)
        elseif (!empty(get_option('llm_seo_openai_api_key', ''))) {
            $api_key = get_option('llm_seo_openai_api_key', '');
            error_log('LLM SEO Generator: OpenAI API key found in direct option');
        }
        // 3. From WordPress options (provider-specific format)
        elseif (!empty(get_option('llm_seo_provider_config', array()))) {
            $provider_config = get_option('llm_seo_provider_config', array());
            if (isset($provider_config['api_key'])) {
                $api_key = $provider_config['api_key'];
                error_log('LLM SEO Generator: OpenAI API key found in provider config');
            }
        }

        error_log('LLM SEO Generator: OpenAI API key result: ' . (!empty($api_key) ? 'FOUND' : 'NOT FOUND'));
        return $api_key;
    }

    /**
     * Get model from configuration
     * 
     * @return string Model identifier
     */
    private function get_model()
    {
        return isset($this->config['model']) ? $this->config['model'] : get_option('llm_seo_openai_model', self::DEFAULT_MODEL);
    }

    /**
     * Get max tokens from configuration
     * 
     * @return int Max tokens
     */
    private function get_max_tokens()
    {
        return isset($this->config['max_tokens']) ? intval($this->config['max_tokens']) : get_option('llm_seo_openai_max_tokens', 1000);
    }

    /**
     * Get temperature from configuration
     * 
     * @return float Temperature
     */
    private function get_temperature()
    {
        return isset($this->config['temperature']) ? floatval($this->config['temperature']) : get_option('llm_seo_openai_temperature', 0.7);
    }

    /**
     * Make request to OpenAI API
     * 
     * @param string $api_key API key
     * @param string $prompt Prompt text
     * @return array API response
     * @throws Exception If request fails
     */
    private function make_api_request($api_key, $prompt)
    {
        $headers = array(
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $api_key
        );

        $body = array(
            'model' => $this->get_model(),
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            ),
            'max_tokens' => $this->get_max_tokens(),
            'temperature' => $this->get_temperature()
        );

        $response = wp_remote_post(self::API_URL, array(
            'headers' => $headers,
            'body' => json_encode($body),
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            throw new Exception(__('OpenAI API request failed: ', 'llm-seo-generator') . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        if ($response_code !== 200) {
            $error_data = json_decode($response_body, true);
            $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';
            throw new Exception(__('OpenAI API returned error: ', 'llm-seo-generator') . $response_code . ' - ' . $error_message);
        }

        $data = json_decode($response_body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception(__('Invalid JSON response from OpenAI API', 'llm-seo-generator'));
        }

        return $data;
    }

    /**
     * Parse OpenAI API response to extract SEO data
     * 
     * @param array $response API response
     * @return array Parsed SEO data
     * @throws Exception If parsing fails
     */
    private function parse_openai_response($response)
    {
        if (!isset($response['choices'][0]['message']['content'])) {
            throw new Exception(__('Invalid response format from OpenAI API', 'llm-seo-generator'));
        }

        $content = $response['choices'][0]['message']['content'];

        return $this->parse_seo_response($content);
    }
}
