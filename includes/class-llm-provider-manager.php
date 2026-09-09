<?php

/**
 * LLM Provider Manager Class
 * 
 * Manages registration, configuration, and selection of LLM providers
 * Handles provider discovery and instantiation
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Provider_Manager
{

    /**
     * Registered providers
     */
    private $providers = array();

    /**
     * Active provider instance
     */
    private $active_provider = null;

    /**
     * Single instance
     */
    private static $instance = null;

    /**
     * Get single instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->load_providers();
        $this->init_active_provider();
    }

    /**
     * Load all available providers
     */
    private function load_providers()
    {
        llm_seo_log('Loading providers');

        // Load provider classes
        require_once LLM_SEO_PLUGIN_DIR . 'includes/abstract-class-llm-provider.php';
        require_once LLM_SEO_PLUGIN_DIR . 'includes/providers/class-claude-provider.php';
        require_once LLM_SEO_PLUGIN_DIR . 'includes/providers/class-ollama-provider.php';
        require_once LLM_SEO_PLUGIN_DIR . 'includes/providers/class-openai-provider.php';

        // Register providers
        $this->register_provider('claude', 'LLM_SEO_Claude_Provider');
        $this->register_provider('ollama', 'LLM_SEO_Ollama_Provider');
        $this->register_provider('openai', 'LLM_SEO_OpenAI_Provider');

        llm_seo_log('Registered providers: ' . implode(', ', array_keys($this->providers)));

        // Allow other plugins to register providers
        do_action('llm_seo_register_providers', $this);
    }

    /**
     * Register a provider
     * 
     * @param string $provider_id Provider unique identifier
     * @param string $provider_class Provider class name
     */
    public function register_provider($provider_id, $provider_class)
    {
        if (!class_exists($provider_class)) {
            llm_seo_log('Failed to register provider ' . $provider_id . ' - class ' . $provider_class . ' not found', true);
            return false;
        }

        $this->providers[$provider_id] = $provider_class;
        llm_seo_log('Successfully registered provider: ' . $provider_id);
        return true;
    }

    /**
     * Get all registered providers
     * 
     * @return array Provider information
     */
    public function get_providers()
    {
        $provider_info = array();

        foreach ($this->providers as $provider_id => $provider_class) {
            try {
                $provider = new $provider_class();
                $provider_info[$provider_id] = array(
                    'id' => $provider->get_provider_id(),
                    'name' => $provider->get_provider_name(),
                    'type' => $provider->get_provider_type(),
                    'available' => $provider->is_available(),
                    'class' => $provider_class
                );
            } catch (Exception $e) {
                // Provider failed to initialize
                $provider_info[$provider_id] = array(
                    'id' => $provider_id,
                    'name' => $provider_id,
                    'type' => 'unknown',
                    'available' => false,
                    'error' => $e->getMessage(),
                    'class' => $provider_class
                );
            }
        }

        return $provider_info;
    }

    /**
     * Get available providers only
     * 
     * @return array Available provider information
     */
    public function get_available_providers()
    {
        $providers = $this->get_providers();
        return array_filter($providers, function ($provider) {
            return $provider['available'];
        });
    }

    /**
     * Get provider instance
     * 
     * @param string $provider_id Provider ID
     * @param array $config Provider configuration
     * @return LLM_SEO_Abstract_Provider|null Provider instance or null
     */
    public function get_provider($provider_id, $config = array())
    {
        if (!isset($this->providers[$provider_id])) {
            return null;
        }

        $provider_class = $this->providers[$provider_id];

        try {
            return new $provider_class($config);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Initialize active provider based on settings
     */
    private function init_active_provider()
    {
        $active_provider_id = get_option('llm_seo_active_provider', 'claude');

        // Build config array from individual options
        $provider_config = $this->load_provider_config($active_provider_id);

        llm_seo_log('Active provider: ' . $active_provider_id);
        // SECURITY: never print_r the full config — it contains the API key.
        // Log only the set of keys present so we can still debug missing fields.
        if (is_array($provider_config)) {
            llm_seo_log('Provider config keys: ' . implode(', ', array_keys($provider_config)));
        }

        $this->active_provider = $this->get_provider($active_provider_id, $provider_config);
    }

    /**
     * Load provider configuration from individual WordPress options
     *
     * @param string $provider_id Provider ID
     * @return array Provider configuration
     */
    private function load_provider_config($provider_id)
    {
        $config = array();

        // Get config fields for this provider (using empty config to get field definitions)
        $temp_provider = $this->get_provider($provider_id, array());
        if (!$temp_provider) {
            return $config;
        }

        $config_fields = $temp_provider->get_config_fields();
        if (empty($config_fields)) {
            return $config;
        }

        // Load each config field from WordPress options
        foreach ($config_fields as $field_name => $field_config) {
            $option_name = 'llm_seo_' . $provider_id . '_' . $field_name;
            $value = get_option($option_name);

            // If option doesn't exist, use default value if available
            if ($value === false && isset($field_config['default'])) {
                $value = $field_config['default'];
            }

            // Only add to config if we have a value
            if ($value !== false && $value !== '') {
                $config[$field_name] = $value;
            }
        }

        return $config;
    }

    /**
     * Get active provider
     * 
     * @return LLM_SEO_Abstract_Provider|null Active provider instance
     */
    public function get_active_provider()
    {
        return $this->active_provider;
    }

    /**
     * Set active provider
     * 
     * @param string $provider_id Provider ID
     * @param array $config Provider configuration
     * @return bool Success status
     */
    public function set_active_provider($provider_id, $config = array())
    {
        $provider = $this->get_provider($provider_id, $config);

        if (!$provider || !$provider->is_available()) {
            return false;
        }

        // Test connection before setting as active
        $test_result = $provider->test_connection();
        if (is_wp_error($test_result)) {
            return false;
        }

        $this->active_provider = $provider;

        // Save settings
        update_option('llm_seo_active_provider', $provider_id);
        update_option('llm_seo_provider_config', $config);

        return true;
    }

    /**
     * Generate SEO data using active provider
     * 
     * @param int $post_id Post ID
     * @param array $content_data Content data
     * @return array Generated SEO data
     * @throws Exception If no active provider or generation fails
     */
    public function generate_seo_data($post_id, $content_data)
    {
        if (!$this->active_provider) {
            throw new Exception(__('No active LLM provider configured', 'llm-seo-generator'));
        }

        if (!$this->active_provider->is_available()) {
            throw new Exception(__('Active LLM provider is not available', 'llm-seo-generator'));
        }

        return $this->active_provider->generate_seo_data($post_id, $content_data);
    }

    /**
     * Test provider connection
     * 
     * @param string $provider_id Provider ID
     * @param array $config Provider configuration
     * @return bool|WP_Error Test result
     */
    public function test_provider($provider_id, $config = array())
    {
        $provider = $this->get_provider($provider_id, $config);

        if (!$provider) {
            return new WP_Error('provider_not_found', __('Provider not found', 'llm-seo-generator'));
        }

        if (!$provider->is_available()) {
            return new WP_Error('provider_unavailable', __('Provider is not available', 'llm-seo-generator'));
        }

        return $provider->test_connection();
    }

    /**
     * Get provider configuration fields
     * 
     * @param string $provider_id Provider ID
     * @return array Configuration fields
     */
    public function get_provider_config_fields($provider_id)
    {
        $provider = $this->get_provider($provider_id);

        if (!$provider) {
            return array();
        }

        return $provider->get_config_fields();
    }

    /**
     * Validate provider configuration
     * 
     * @param string $provider_id Provider ID
     * @param array $config Configuration to validate
     * @return bool|WP_Error Validation result
     */
    public function validate_provider_config($provider_id, $config)
    {
        $provider = $this->get_provider($provider_id, $config);

        if (!$provider) {
            return new WP_Error('provider_not_found', __('Provider not found', 'llm-seo-generator'));
        }

        return $provider->validate_config($config);
    }

    /**
     * Get usage statistics for all providers
     * 
     * @return array Usage statistics
     */
    public function get_usage_statistics()
    {
        $stats = array();

        foreach ($this->providers as $provider_id => $provider_class) {
            $provider = $this->get_provider($provider_id);
            if ($provider) {
                $stats[$provider_id] = $provider->get_usage_stats();
            }
        }

        return $stats;
    }

    /**
     * Auto-detect available providers
     * 
     * @return array Detection results
     */
    public function auto_detect_providers()
    {
        $detection_results = array();

        foreach ($this->providers as $provider_id => $provider_class) {
            $provider = $this->get_provider($provider_id);

            if ($provider) {
                $detection_results[$provider_id] = array(
                    'available' => $provider->is_available(),
                    'name' => $provider->get_provider_name(),
                    'type' => $provider->get_provider_type()
                );

                if ($provider->is_available()) {
                    $test_result = $provider->test_connection();
                    $detection_results[$provider_id]['connection_test'] = !is_wp_error($test_result);
                    if (is_wp_error($test_result)) {
                        $detection_results[$provider_id]['connection_error'] = $test_result->get_error_message();
                    }
                }
            } else {
                $detection_results[$provider_id] = array(
                    'available' => false,
                    'name' => $provider_id,
                    'type' => 'unknown',
                    'error' => 'Failed to instantiate provider'
                );
            }
        }

        return $detection_results;
    }
}
