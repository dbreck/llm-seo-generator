<?php

/**
 * Ollama Local LLM Provider
 * 
 * Local Ollama integration for SEO content generation
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Ollama_Provider extends LLM_SEO_Abstract_Provider
{

    /**
     * Default Ollama endpoint
     */
    const DEFAULT_ENDPOINT = 'http://localhost:11434';

    /**
     * Default model
     */
    const DEFAULT_MODEL = 'llama3.2';

    /**
     * Initialize provider
     */
    protected function init()
    {
        $this->provider_id = 'ollama';
        $this->provider_name = 'Ollama (Local)';
        $this->provider_type = 'local';
    }

    /**
     * Check if provider is available
     * 
     * @return bool True if provider can be used
     */
    public function is_available()
    {
        // Check if Ollama is running
        $endpoint = $this->get_endpoint();

        $response = wp_remote_get($endpoint . '/api/tags', array(
            'timeout' => 5
        ));

        return !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200;
    }

    /**
     * Test provider connection
     * 
     * @return bool|WP_Error True if successful, WP_Error if failed
     */
    public function test_connection()
    {
        $endpoint = $this->get_endpoint();

        // Test if Ollama is running
        $response = wp_remote_get($endpoint . '/api/tags', array(
            'timeout' => 10
        ));

        if (is_wp_error($response)) {
            return new WP_Error('connection_failed', __('Cannot connect to Ollama: ', 'llm-seo-generator') . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return new WP_Error('ollama_error', __('Ollama returned error code: ', 'llm-seo-generator') . $response_code);
        }

        // Check if selected model is available
        $model = $this->get_model();
        $available_models = $this->get_installed_models();

        if (!in_array($model, array_keys($available_models))) {
            return new WP_Error('model_not_found', __('Selected model not found in Ollama: ', 'llm-seo-generator') . $model);
        }

        // Test generation with simple prompt
        try {
            $test_response = $this->make_ollama_request('Test prompt', true);
            $this->clear_error();
            return true;
        } catch (Exception $e) {
            return new WP_Error('generation_test_failed', __('Ollama generation test failed: ', 'llm-seo-generator') . $e->getMessage());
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
        if (!$this->is_available()) {
            throw new Exception(__('Ollama is not available', 'llm-seo-generator'));
        }

        // Build prompt based on content
        $prompt = $this->build_seo_prompt($post_id, $content_data);

        // Make Ollama request
        $response = $this->make_ollama_request($prompt);

        // Parse response
        $seo_data = $this->parse_seo_response($response);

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
        // Get installed models from Ollama
        $installed_models = $this->get_installed_models();

        if (!empty($installed_models)) {
            return $installed_models;
        }

        // Fallback to common models
        return array(
            'llama3.2' => 'Llama 3.2 (Recommended)',
            'llama3.1' => 'Llama 3.1',
            'llama3' => 'Llama 3',
            'mistral' => 'Mistral',
            'codellama' => 'Code Llama',
            'phi3' => 'Phi-3',
            'gemma2' => 'Gemma 2'
        );
    }

    /**
     * Get provider configuration fields
     * 
     * @return array Configuration field definitions
     */
    public function get_config_fields()
    {
        return array(
            'endpoint' => array(
                'label' => __('Ollama Endpoint', 'llm-seo-generator'),
                'type' => 'url',
                'description' => __('Ollama server endpoint (default: http://localhost:11434)', 'llm-seo-generator'),
                'default' => self::DEFAULT_ENDPOINT,
                'placeholder' => 'http://localhost:11434'
            ),
            'model' => array(
                'label' => __('Ollama Model', 'llm-seo-generator'),
                'type' => 'select',
                'description' => __('Choose the Ollama model to use for SEO generation', 'llm-seo-generator'),
                'options' => $this->get_available_models(),
                'default' => self::DEFAULT_MODEL
            ),
            'temperature' => array(
                'label' => __('Temperature', 'llm-seo-generator'),
                'type' => 'number',
                'description' => __('Creativity level (0.0-1.0, default: 0.7)', 'llm-seo-generator'),
                'default' => 0.7,
                'min' => 0.0,
                'max' => 1.0,
                'step' => 0.1
            ),
            'timeout' => array(
                'label' => __('Timeout (seconds)', 'llm-seo-generator'),
                'type' => 'number',
                'description' => __('Request timeout in seconds (default: 60)', 'llm-seo-generator'),
                'default' => 60,
                'min' => 10,
                'max' => 300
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
        // Check endpoint
        if (!empty($config['endpoint'])) {
            if (!filter_var($config['endpoint'], FILTER_VALIDATE_URL)) {
                return new WP_Error('invalid_endpoint', __('Ollama endpoint must be a valid URL', 'llm-seo-generator'));
            }
        }

        // Check temperature
        if (isset($config['temperature'])) {
            $temperature = floatval($config['temperature']);
            if ($temperature < 0.0 || $temperature > 1.0) {
                return new WP_Error('invalid_temperature', __('Temperature must be between 0.0 and 1.0', 'llm-seo-generator'));
            }
        }

        // Check timeout
        if (isset($config['timeout'])) {
            $timeout = intval($config['timeout']);
            if ($timeout < 10 || $timeout > 300) {
                return new WP_Error('invalid_timeout', __('Timeout must be between 10 and 300 seconds', 'llm-seo-generator'));
            }
        }

        return true;
    }

    /**
     * Get endpoint from configuration
     * 
     * @return string Endpoint URL
     */
    private function get_endpoint()
    {
        return isset($this->config['endpoint']) ? $this->config['endpoint'] : get_option('llm_seo_ollama_endpoint', self::DEFAULT_ENDPOINT);
    }

    /**
     * Get model from configuration
     * 
     * @return string Model identifier
     */
    private function get_model()
    {
        return isset($this->config['model']) ? $this->config['model'] : get_option('llm_seo_ollama_model', self::DEFAULT_MODEL);
    }

    /**
     * Get temperature from configuration
     * 
     * @return float Temperature
     */
    private function get_temperature()
    {
        return isset($this->config['temperature']) ? floatval($this->config['temperature']) : get_option('llm_seo_ollama_temperature', 0.7);
    }

    /**
     * Get timeout from configuration
     * 
     * @return int Timeout in seconds
     */
    private function get_timeout()
    {
        return isset($this->config['timeout']) ? intval($this->config['timeout']) : get_option('llm_seo_ollama_timeout', 60);
    }

    /**
     * Get installed models from Ollama
     * 
     * @return array Installed models
     */
    private function get_installed_models()
    {
        $endpoint = $this->get_endpoint();

        $response = wp_remote_get($endpoint . '/api/tags', array(
            'timeout' => 10
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!isset($data['models']) || !is_array($data['models'])) {
            return array();
        }

        $models = array();
        foreach ($data['models'] as $model) {
            if (isset($model['name'])) {
                $name = $model['name'];
                $display_name = $name;

                // Add size info if available
                if (isset($model['size'])) {
                    $size_gb = round($model['size'] / (1024 * 1024 * 1024), 1);
                    $display_name .= " ({$size_gb}GB)";
                }

                $models[$name] = $display_name;
            }
        }

        return $models;
    }

    /**
     * Make request to Ollama
     * 
     * @param string $prompt Prompt text
     * @param bool $stream Whether to stream response
     * @return string Response text
     * @throws Exception If request fails
     */
    private function make_ollama_request($prompt, $stream = false)
    {
        $endpoint = $this->get_endpoint();
        $model = $this->get_model();

        error_log('LLM SEO Generator: Making Ollama request to ' . $endpoint . '/api/generate');
        error_log('LLM SEO Generator: Using model: ' . $model);
        error_log('LLM SEO Generator: Prompt length: ' . strlen($prompt));

        $body = array(
            'model' => $model,
            'prompt' => $prompt,
            'stream' => $stream,
            'options' => array(
                'temperature' => (float) $this->get_temperature()
            )
        );

        error_log('LLM SEO Generator: Request body: ' . json_encode($body));

        $response = wp_remote_post($endpoint . '/api/generate', array(
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body),
            'timeout' => $this->get_timeout()
        ));

        if (is_wp_error($response)) {
            error_log('LLM SEO Generator: Ollama request failed with WP_Error: ' . $response->get_error_message());
            throw new Exception(__('Ollama request failed: ', 'llm-seo-generator') . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        error_log('LLM SEO Generator: Ollama response code: ' . $response_code);
        error_log('LLM SEO Generator: Ollama response body: ' . substr($response_body, 0, 500));

        if ($response_code !== 200) {
            error_log('LLM SEO Generator: Ollama error - Code: ' . $response_code . ', Body: ' . $response_body);
            throw new Exception(__('Ollama returned error code: ', 'llm-seo-generator') . $response_code . ' - Response: ' . $response_body);
        }

        $response_body = wp_remote_retrieve_body($response);

        if ($stream) {
            // For streaming responses, we get multiple JSON objects
            $lines = explode("\n", trim($response_body));
            $full_response = '';

            foreach ($lines as $line) {
                if (empty($line)) continue;

                $data = json_decode($line, true);
                if (isset($data['response'])) {
                    $full_response .= $data['response'];
                }

                if (isset($data['done']) && $data['done']) {
                    break;
                }
            }

            return $full_response;
        } else {
            // For non-streaming responses
            $data = json_decode($response_body, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception(__('Invalid JSON response from Ollama', 'llm-seo-generator'));
            }

            if (!isset($data['response'])) {
                throw new Exception(__('Invalid response format from Ollama', 'llm-seo-generator'));
            }

            return $data['response'];
        }
    }
}
