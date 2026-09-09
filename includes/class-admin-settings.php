<?php

/**
 * Admin Settings Class
 * 
 * Handles the settings page for LLM provider configuration
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Admin_Settings
{

    /**
     * Provider manager instance
     */
    private $provider_manager;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->provider_manager = LLM_SEO_Provider_Manager::get_instance();
        $this->init_hooks();
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_ajax_llm_seo_test_provider', array($this, 'ajax_test_provider'));
        add_action('wp_ajax_llm_seo_detect_providers', array($this, 'ajax_detect_providers'));

        // Clear cached model lists when API keys change
        add_action('update_option_llm_seo_claude_api_key', array($this, 'clear_model_cache'));
        add_action('add_option_llm_seo_claude_api_key', array($this, 'clear_model_cache'));
        add_action('update_option_llm_seo_openai_api_key', array($this, 'clear_model_cache'));
        add_action('add_option_llm_seo_openai_api_key', array($this, 'clear_model_cache'));
    }

    /**
     * Clear cached model lists so next page load fetches fresh models from the API.
     */
    public function clear_model_cache()
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_llm_seo_claude_models_%' OR option_name LIKE '_transient_timeout_llm_seo_claude_models_%' OR option_name LIKE '_transient_llm_seo_openai_models_%' OR option_name LIKE '_transient_timeout_llm_seo_openai_models_%'");
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu()
    {
        // Add top-level menu with custom icon
        add_menu_page(
            __('LLM SEO Generator', 'llm-seo-generator'),           // Page title
            __('LLM SEO Generator', 'llm-seo-generator'),           // Menu title
            'manage_options',                                        // Capability
            'llm-seo-generator',                                    // Menu slug
            array($this, 'render_settings_page'),                   // Callback
            $this->get_menu_icon(),                                 // Icon
            30                                                      // Position (after Dashboard)
        );

        // Add submenu for settings (this will rename the first submenu item)
        add_submenu_page(
            'llm-seo-generator',                                    // Parent slug
            __('Settings', 'llm-seo-generator'),                    // Page title
            __('Settings', 'llm-seo-generator'),                    // Menu title
            'manage_options',                                        // Capability
            'llm-seo-generator',                                    // Menu slug (same as parent)
            array($this, 'render_settings_page')                   // Callback
        );

        // Add submenu for Media Generator
        add_submenu_page(
            'llm-seo-generator',                                    // Parent slug
            __('Media Generator', 'llm-seo-generator'),             // Page title
            __('Media Generator', 'llm-seo-generator'),             // Menu title
            'manage_options',                                        // Capability
            'llm-seo-media-generator',                              // Menu slug
            array($this, 'render_media_generator_page')            // Callback
        );
    }

    /**
     * Get menu icon (SVG or dashicon)
     *
     * @return string Menu icon
     */
    private function get_menu_icon()
    {
        // Custom SVG icon for AI/SEO
        return 'data:image/svg+xml;base64,' . base64_encode('
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.94-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/>
                <circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1"/>
                <path d="M12 9v6M9 12h6" stroke="currentColor" stroke-width="1"/>
            </svg>
        ');
    }

    /**
     * Register settings
     */
    public function register_settings()
    {
        // General settings
        register_setting('llm_seo_settings', 'llm_seo_active_provider');
        register_setting('llm_seo_settings', 'llm_seo_provider_config');
        register_setting('llm_seo_settings', 'llm_seo_business_type');
        register_setting('llm_seo_settings', 'llm_seo_location');
        register_setting('llm_seo_settings', 'llm_seo_target_audience');

        // Claude settings
        register_setting('llm_seo_settings', 'llm_seo_claude_api_key');
        register_setting('llm_seo_settings', 'llm_seo_claude_model');
        register_setting('llm_seo_settings', 'llm_seo_claude_max_tokens');
        register_setting('llm_seo_settings', 'llm_seo_claude_temperature');

        // OpenAI settings
        register_setting('llm_seo_settings', 'llm_seo_openai_api_key');
        register_setting('llm_seo_settings', 'llm_seo_openai_model');
        register_setting('llm_seo_settings', 'llm_seo_openai_max_tokens');
        register_setting('llm_seo_settings', 'llm_seo_openai_temperature');

        // Ollama settings
        register_setting('llm_seo_settings', 'llm_seo_ollama_endpoint');
        register_setting('llm_seo_settings', 'llm_seo_ollama_model');
        register_setting('llm_seo_settings', 'llm_seo_ollama_temperature');
        register_setting('llm_seo_settings', 'llm_seo_ollama_timeout');

        // Media generation defaults
        register_setting('llm_seo_settings', 'llm_seo_default_media_keywords');
        register_setting('llm_seo_settings', 'llm_seo_default_media_prompt');
    }

    /**
     * Render settings page
     */
    public function render_settings_page()
    {
        $active_provider = get_option('llm_seo_active_provider', 'claude');
        $providers = $this->provider_manager->get_providers();
        $usage_stats = $this->provider_manager->get_usage_statistics();

?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <div class="llm-seo-settings-container">
                <form method="post" action="options.php">
                    <?php settings_fields('llm_seo_settings'); ?>

                    <!-- Provider Selection -->
                    <div class="llm-seo-settings-section">
                        <h2><?php _e('LLM Provider Selection', 'llm-seo-generator'); ?></h2>
                        <p><?php _e('Choose your preferred LLM provider for SEO content generation.', 'llm-seo-generator'); ?></p>

                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Active Provider', 'llm-seo-generator'); ?></th>
                                <td>
                                    <fieldset>
                                        <?php foreach ($providers as $provider_id => $provider_info): ?>
                                            <label>
                                                <input type="radio"
                                                    name="llm_seo_active_provider"
                                                    value="<?php echo esc_attr($provider_id); ?>"
                                                    <?php checked($active_provider, $provider_id); ?>>
                                                <?php echo esc_html($provider_info['name']); ?>
                                                <span class="provider-type">(<?php echo esc_html($provider_info['type']); ?>)</span>
                                                <?php if (!$provider_info['available']): ?>
                                                    <span class="provider-unavailable"><?php _e('- Not Available', 'llm-seo-generator'); ?></span>
                                                <?php endif; ?>
                                            </label><br>
                                        <?php endforeach; ?>
                                    </fieldset>
                                    <p class="description">
                                        <?php _e('API providers require configuration. Local providers need to be running.', 'llm-seo-generator'); ?>
                                        <button type="button" id="detect-providers" class="button button-secondary">
                                            <?php _e('Detect Available Providers', 'llm-seo-generator'); ?>
                                        </button>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <!-- Provider Configuration Tabs -->
                    <div class="llm-seo-settings-section">
                        <h2><?php _e('Provider Configuration', 'llm-seo-generator'); ?></h2>

                        <div class="provider-tabs">
                            <?php foreach ($providers as $provider_id => $provider_info): ?>
                                <div class="provider-tab" data-provider="<?php echo esc_attr($provider_id); ?>"
                                    style="<?php echo $provider_id === $active_provider ? '' : 'display:none;'; ?>">

                                    <h3><?php echo esc_html($provider_info['name']); ?> Configuration</h3>

                                    <?php $this->render_provider_config($provider_id); ?>

                                    <p>
                                        <button type="button"
                                            class="button button-secondary test-provider-btn"
                                            data-provider="<?php echo esc_attr($provider_id); ?>">
                                            <?php _e('Test Connection', 'llm-seo-generator'); ?>
                                        </button>
                                        <span class="test-result" id="test-result-<?php echo esc_attr($provider_id); ?>"></span>
                                    </p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Site Context -->
                    <div class="llm-seo-settings-section">
                        <h2><?php _e('Site Context', 'llm-seo-generator'); ?></h2>
                        <p><?php _e('Help the LLM understand your business for better SEO generation.', 'llm-seo-generator'); ?></p>

                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Business Type', 'llm-seo-generator'); ?></th>
                                <td>
                                    <select name="llm_seo_business_type">
                                        <option value=""><?php _e('Auto-detect', 'llm-seo-generator'); ?></option>
                                        <option value="real estate" <?php selected(get_option('llm_seo_business_type'), 'real estate'); ?>><?php _e('Real Estate', 'llm-seo-generator'); ?></option>
                                        <option value="luxury condominium sales" <?php selected(get_option('llm_seo_business_type'), 'luxury condominium sales'); ?>><?php _e('Luxury Condominium Sales', 'llm-seo-generator'); ?></option>
                                        <option value="apartments and rentals" <?php selected(get_option('llm_seo_business_type'), 'apartments and rentals'); ?>><?php _e('Apartments & Rentals', 'llm-seo-generator'); ?></option>
                                        <option value="construction" <?php selected(get_option('llm_seo_business_type'), 'construction'); ?>><?php _e('Construction', 'llm-seo-generator'); ?></option>
                                        <option value="home builder" <?php selected(get_option('llm_seo_business_type'), 'home builder'); ?>><?php _e('Home Builder', 'llm-seo-generator'); ?></option>
                                        <option value="architecture and design" <?php selected(get_option('llm_seo_business_type'), 'architecture and design'); ?>><?php _e('Architecture & Design', 'llm-seo-generator'); ?></option>
                                        <option value="restaurant" <?php selected(get_option('llm_seo_business_type'), 'restaurant'); ?>><?php _e('Restaurant', 'llm-seo-generator'); ?></option>
                                        <option value="hospitality" <?php selected(get_option('llm_seo_business_type'), 'hospitality'); ?>><?php _e('Hospitality', 'llm-seo-generator'); ?></option>
                                        <option value="private club" <?php selected(get_option('llm_seo_business_type'), 'private club'); ?>><?php _e('Private Club (Country / Golf / Racquet / Social)', 'llm-seo-generator'); ?></option>
                                        <option value="retail" <?php selected(get_option('llm_seo_business_type'), 'retail'); ?>><?php _e('Retail', 'llm-seo-generator'); ?></option>
                                        <option value="services" <?php selected(get_option('llm_seo_business_type'), 'services'); ?>><?php _e('Professional Services', 'llm-seo-generator'); ?></option>
                                        <option value="marketing agency" <?php selected(get_option('llm_seo_business_type'), 'marketing agency'); ?>><?php _e('Marketing Agency', 'llm-seo-generator'); ?></option>
                                        <option value="healthcare" <?php selected(get_option('llm_seo_business_type'), 'healthcare'); ?>><?php _e('Healthcare', 'llm-seo-generator'); ?></option>
                                        <option value="wellness" <?php selected(get_option('llm_seo_business_type'), 'wellness'); ?>><?php _e('Wellness', 'llm-seo-generator'); ?></option>
                                        <option value="education" <?php selected(get_option('llm_seo_business_type'), 'education'); ?>><?php _e('Education', 'llm-seo-generator'); ?></option>
                                        <option value="nonprofit" <?php selected(get_option('llm_seo_business_type'), 'nonprofit'); ?>><?php _e('Non-profit', 'llm-seo-generator'); ?></option>
                                        <option value="other" <?php selected(get_option('llm_seo_business_type'), 'other'); ?>><?php _e('Other', 'llm-seo-generator'); ?></option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Primary Location', 'llm-seo-generator'); ?></th>
                                <td>
                                    <input type="text"
                                        name="llm_seo_location"
                                        value="<?php echo esc_attr(get_option('llm_seo_location')); ?>"
                                        placeholder="<?php _e('e.g., New York, NY', 'llm-seo-generator'); ?>"
                                        class="regular-text">
                                    <p class="description"><?php _e('Primary location for local SEO optimization', 'llm-seo-generator'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Target Audience', 'llm-seo-generator'); ?></th>
                                <td>
                                    <input type="text"
                                        name="llm_seo_target_audience"
                                        value="<?php echo esc_attr(get_option('llm_seo_target_audience')); ?>"
                                        placeholder="<?php _e('e.g., luxury home buyers, young professionals', 'llm-seo-generator'); ?>"
                                        class="regular-text">
                                    <p class="description"><?php _e('Who is your primary target audience?', 'llm-seo-generator'); ?></p>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <!-- Media Generation Defaults -->
                    <div class="llm-seo-settings-section">
                        <h2><?php _e('Media Generation Defaults', 'llm-seo-generator'); ?></h2>
                        <p><?php _e('Set default values for media metadata generation. These can be overridden per-generation.', 'llm-seo-generator'); ?></p>

                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Default SEO Keywords', 'llm-seo-generator'); ?></th>
                                <td>
                                    <input type="text"
                                        name="llm_seo_default_media_keywords"
                                        value="<?php echo esc_attr(get_option('llm_seo_default_media_keywords', '')); ?>"
                                        placeholder="<?php _e('e.g., luxury waterfront condos St Petersburg', 'llm-seo-generator'); ?>"
                                        class="large-text">
                                    <p class="description">
                                        <?php _e('Keywords to incorporate into alt text by default. Can be overridden when generating individual images.', 'llm-seo-generator'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Default Custom Prompt', 'llm-seo-generator'); ?></th>
                                <td>
                                    <textarea
                                        name="llm_seo_default_media_prompt"
                                        rows="3"
                                        class="large-text"
                                        placeholder="<?php _e('e.g., Emphasize professional tone and architectural details', 'llm-seo-generator'); ?>"><?php echo esc_textarea(get_option('llm_seo_default_media_prompt', '')); ?></textarea>
                                    <p class="description">
                                        <?php _e('Default context/instructions for metadata generation. Can be overridden when generating individual images.', 'llm-seo-generator'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <!-- Usage Statistics -->
                    <?php if (!empty($usage_stats)): ?>
                        <div class="llm-seo-settings-section">
                            <h2><?php _e('Usage Statistics', 'llm-seo-generator'); ?></h2>

                            <div class="llm-seo-stats-grid">
                                <?php foreach ($usage_stats as $provider_id => $stats): ?>
                                    <div class="llm-seo-stat-card">
                                        <span class="llm-seo-stat-number"><?php echo esc_html($stats['requests_total']); ?></span>
                                        <span class="llm-seo-stat-label"><?php echo esc_html($providers[$provider_id]['name']); ?> Total</span>
                                    </div>
                                    <div class="llm-seo-stat-card">
                                        <span class="llm-seo-stat-number"><?php echo esc_html($stats['requests_today']); ?></span>
                                        <span class="llm-seo-stat-label"><?php echo esc_html($providers[$provider_id]['name']); ?> Today</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php submit_button(); ?>
                </form>
            </div>
        </div>

        <script>
            jQuery(document).ready(function($) {
                // Provider tab switching
                $('input[name="llm_seo_active_provider"]').change(function() {
                    $('.provider-tab').hide();
                    $('.provider-tab[data-provider="' + $(this).val() + '"]').show();
                });

                // Test provider connection
                $('.test-provider-btn').click(function() {
                    var $btn = $(this);
                    var provider = $btn.data('provider');
                    var $result = $('#test-result-' + provider);

                    $btn.prop('disabled', true).text('<?php _e('Testing...', 'llm-seo-generator'); ?>');
                    $result.html('');

                    // Collect provider config
                    var config = {};
                    $('.provider-tab[data-provider="' + provider + '"] input, .provider-tab[data-provider="' + provider + '"] select').each(function() {
                        if ($(this).attr('name')) {
                            var name = $(this).attr('name').replace('llm_seo_' + provider + '_', '');
                            config[name] = $(this).val();
                        }
                    });

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'llm_seo_test_provider',
                            provider: provider,
                            config: config,
                            nonce: '<?php echo wp_create_nonce('llm_seo_test_provider'); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                $result.html('<span style="color: green;">✓ ' + response.data.message + '</span>');
                            } else {
                                $result.html('<span style="color: red;">✗ ' + response.data.message + '</span>');
                            }
                        },
                        error: function() {
                            $result.html('<span style="color: red;">✗ <?php _e('Connection test failed', 'llm-seo-generator'); ?></span>');
                        },
                        complete: function() {
                            $btn.prop('disabled', false).text('<?php _e('Test Connection', 'llm-seo-generator'); ?>');
                        }
                    });
                });

                // Detect providers
                $('#detect-providers').click(function() {
                    var $btn = $(this);
                    $btn.prop('disabled', true).text('<?php _e('Detecting...', 'llm-seo-generator'); ?>');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'llm_seo_detect_providers',
                            nonce: '<?php echo wp_create_nonce('llm_seo_detect_providers'); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                location.reload(); // Refresh to show updated provider status
                            }
                        },
                        complete: function() {
                            $btn.prop('disabled', false).text('<?php _e('Detect Available Providers', 'llm-seo-generator'); ?>');
                        }
                    });
                });
            });
        </script>
<?php
    }

    /**
     * Render provider configuration fields
     * 
     * @param string $provider_id Provider ID
     */
    private function render_provider_config($provider_id)
    {
        $config_fields = $this->provider_manager->get_provider_config_fields($provider_id);

        if (empty($config_fields)) {
            echo '<p>' . __('No configuration required for this provider.', 'llm-seo-generator') . '</p>';
            return;
        }

        echo '<table class="form-table">';

        foreach ($config_fields as $field_name => $field_config) {
            $option_name = 'llm_seo_' . $provider_id . '_' . $field_name;
            $value = get_option($option_name, $field_config['default'] ?? '');

            echo '<tr>';
            echo '<th scope="row">' . esc_html($field_config['label']) . '</th>';
            echo '<td>';

            switch ($field_config['type']) {
                case 'password':
                    echo '<input type="password" name="' . esc_attr($option_name) . '" value="' . esc_attr($value) . '" class="regular-text"';
                    if (isset($field_config['placeholder'])) {
                        echo ' placeholder="' . esc_attr($field_config['placeholder']) . '"';
                    }
                    echo '>';
                    break;

                case 'select':
                    echo '<select name="' . esc_attr($option_name) . '">';
                    foreach ($field_config['options'] as $option_value => $option_label) {
                        echo '<option value="' . esc_attr($option_value) . '"' . selected($value, $option_value, false) . '>' . esc_html($option_label) . '</option>';
                    }
                    echo '</select>';
                    break;

                case 'number':
                    echo '<input type="number" name="' . esc_attr($option_name) . '" value="' . esc_attr($value) . '"';
                    if (isset($field_config['min'])) echo ' min="' . esc_attr($field_config['min']) . '"';
                    if (isset($field_config['max'])) echo ' max="' . esc_attr($field_config['max']) . '"';
                    if (isset($field_config['step'])) echo ' step="' . esc_attr($field_config['step']) . '"';
                    echo '>';
                    break;

                case 'url':
                    echo '<input type="url" name="' . esc_attr($option_name) . '" value="' . esc_attr($value) . '" class="regular-text"';
                    if (isset($field_config['placeholder'])) {
                        echo ' placeholder="' . esc_attr($field_config['placeholder']) . '"';
                    }
                    echo '>';
                    break;

                default:
                    echo '<input type="text" name="' . esc_attr($option_name) . '" value="' . esc_attr($value) . '" class="regular-text"';
                    if (isset($field_config['placeholder'])) {
                        echo ' placeholder="' . esc_attr($field_config['placeholder']) . '"';
                    }
                    echo '>';
                    break;
            }

            if (isset($field_config['description'])) {
                echo '<p class="description">' . esc_html($field_config['description']) . '</p>';
            }

            echo '</td>';
            echo '</tr>';
        }

        echo '</table>';
    }

    /**
     * AJAX handler for testing provider connection
     */
    public function ajax_test_provider()
    {
        check_ajax_referer('llm_seo_test_provider', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'llm-seo-generator'));
        }

        $provider_id = sanitize_text_field($_POST['provider']);
        $config = isset($_POST['config']) ? $_POST['config'] : array();

        // Sanitize config
        $config = array_map('sanitize_text_field', $config);

        $test_result = $this->provider_manager->test_provider($provider_id, $config);

        if (is_wp_error($test_result)) {
            wp_send_json_error(array(
                'message' => $test_result->get_error_message()
            ));
        } else {
            wp_send_json_success(array(
                'message' => __('Connection successful!', 'llm-seo-generator')
            ));
        }
    }

    /**
     * AJAX handler for detecting available providers
     */
    public function ajax_detect_providers()
    {
        check_ajax_referer('llm_seo_detect_providers', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'llm-seo-generator'));
        }

        $detection_results = $this->provider_manager->auto_detect_providers();

        wp_send_json_success(array(
            'providers' => $detection_results
        ));
    }

    /**
     * Render Media Generator page
     */
    public function render_media_generator_page()
    {
        // Get active provider information
        $active_provider = get_option('llm_seo_active_provider', 'claude');
        $providers = $this->provider_manager->get_providers();
        $provider_info = isset($providers[$active_provider]) ? $providers[$active_provider] : null;

?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <!-- Active Provider Indicator -->
            <div class="llm-seo-provider-indicator">
                <?php if ($provider_info): ?>
                    <p>
                        <strong><?php _e('Active Provider:', 'llm-seo-generator'); ?></strong>
                        <?php echo esc_html($provider_info['name']); ?>
                        <span class="provider-type">(<?php echo esc_html($provider_info['type']); ?>)</span>
                        <?php if ($provider_info['available']): ?>
                            <span class="provider-status provider-available">✓ <?php _e('Available', 'llm-seo-generator'); ?></span>
                        <?php else: ?>
                            <span class="provider-status provider-unavailable">✗ <?php _e('Not Available', 'llm-seo-generator'); ?></span>
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <p class="llm-seo-notice notice-warning">
                        <?php _e('No active provider configured. Please configure a provider in Settings.', 'llm-seo-generator'); ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Tab Navigation -->
            <div class="llm-seo-media-tabs">
                <nav class="nav-tab-wrapper">
                    <a href="#" class="nav-tab nav-tab-active" data-tab="single-image">
                        <?php _e('Single Image', 'llm-seo-generator'); ?>
                    </a>
                    <a href="#" class="nav-tab" data-tab="bulk-process">
                        <?php _e('Bulk Process', 'llm-seo-generator'); ?>
                    </a>
                </nav>

                <!-- Single Image Tab Content -->
                <div class="tab-content" id="tab-single-image" style="display: block;">

                    <!-- Browse Missing Metadata -->
                    <div class="llm-media-section llm-image-browser" id="single-image-browser">
                        <div class="llm-browser-header">
                            <h3><?php _e('Browse Images Missing Metadata', 'llm-seo-generator'); ?></h3>
                            <div class="llm-browser-filters">
                                <span class="llm-filter-label"><?php _e('Show images missing:', 'llm-seo-generator'); ?></span>
                                <label><input type="checkbox" name="browse_single_fields[]" value="alt_text" checked> <?php _e('Alt Text', 'llm-seo-generator'); ?></label>
                                <label><input type="checkbox" name="browse_single_fields[]" value="caption" checked> <?php _e('Caption', 'llm-seo-generator'); ?></label>
                                <label><input type="checkbox" name="browse_single_fields[]" value="description" checked> <?php _e('Description', 'llm-seo-generator'); ?></label>
                                <button type="button" class="button" id="single-browse-btn">
                                    <span class="dashicons dashicons-search"></span>
                                    <?php _e('Browse', 'llm-seo-generator'); ?>
                                </button>
                            </div>
                        </div>
                        <div id="single-browser-results" style="display:none;">
                            <div class="llm-browser-status">
                                <span id="single-browser-count"></span>
                            </div>
                            <div class="llm-browser-grid" id="single-browser-grid">
                                <!-- Images inserted by JS -->
                            </div>
                            <div class="llm-browser-pagination" id="single-browser-pagination"></div>
                        </div>
                        <div id="single-browser-empty" style="display:none;">
                            <p class="llm-browser-empty-msg"><?php _e('No images found missing the selected metadata fields.', 'llm-seo-generator'); ?></p>
                        </div>
                        <div id="single-browser-loading" style="display:none;">
                            <span class="spinner is-active"></span> <?php _e('Searching...', 'llm-seo-generator'); ?>
                        </div>
                    </div>

                    <!-- Image Selection Section -->
                    <div class="llm-media-section" id="image-selection-section">
                        <div class="llm-media-grid">
                            <!-- Image Preview Column -->
                            <div class="llm-media-preview-column">
                                <div class="llm-media-preview" id="image-preview-container">
                                    <div class="llm-media-preview-empty" id="preview-empty">
                                        <span class="dashicons dashicons-format-image"></span>
                                        <p><?php _e('No image selected', 'llm-seo-generator'); ?></p>
                                        <button type="button" class="button button-primary button-large" id="select-image-btn">
                                            <?php _e('Select Image', 'llm-seo-generator'); ?>
                                        </button>
                                    </div>
                                    <div class="llm-media-preview-loaded" id="preview-loaded" style="display: none;">
                                        <img id="preview-image" src="" alt="">
                                        <div class="llm-media-preview-info">
                                            <span id="preview-dimensions"></span>
                                            <span id="preview-size"></span>
                                        </div>
                                        <button type="button" class="button" id="change-image-btn">
                                            <?php _e('Select Different Image', 'llm-seo-generator'); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Current Metadata Column -->
                            <div class="llm-media-metadata-column">
                                <div class="llm-media-metadata-box" id="current-metadata-box" style="display: none;">
                                    <h3><?php _e('Current Image Metadata', 'llm-seo-generator'); ?></h3>

                                    <div class="llm-metadata-field">
                                        <strong><?php _e('Filename:', 'llm-seo-generator'); ?></strong>
                                        <span id="meta-filename">-</span>
                                    </div>

                                    <div class="llm-metadata-field">
                                        <strong><?php _e('Title:', 'llm-seo-generator'); ?></strong>
                                        <span id="meta-title" class="meta-empty"><?php _e('[Empty]', 'llm-seo-generator'); ?></span>
                                    </div>

                                    <div class="llm-metadata-field">
                                        <strong><?php _e('Alt Text:', 'llm-seo-generator'); ?></strong>
                                        <span id="meta-alt-text" class="meta-empty"><?php _e('[Empty - needs generation]', 'llm-seo-generator'); ?></span>
                                    </div>

                                    <div class="llm-metadata-field">
                                        <strong><?php _e('Caption:', 'llm-seo-generator'); ?></strong>
                                        <span id="meta-caption" class="meta-empty"><?php _e('[Empty]', 'llm-seo-generator'); ?></span>
                                    </div>

                                    <div class="llm-metadata-field">
                                        <strong><?php _e('Description:', 'llm-seo-generator'); ?></strong>
                                        <span id="meta-description" class="meta-empty"><?php _e('[Empty]', 'llm-seo-generator'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Generation Settings Section -->
                    <div class="llm-media-section" id="generation-settings-section" style="display: none;">
                        <div class="llm-seo-settings-section">
                            <h3><?php _e('Generation Settings', 'llm-seo-generator'); ?></h3>

                            <div class="llm-generation-options">
                                <label class="llm-field-label"><?php _e('Generate:', 'llm-seo-generator'); ?></label>
                                <div class="llm-checkbox-group">
                                    <label>
                                        <input type="checkbox" name="fields[]" value="title">
                                        <?php _e('Title', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="fields[]" value="alt_text" checked>
                                        <?php _e('Alt Text', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="fields[]" value="caption" checked>
                                        <?php _e('Caption', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="fields[]" value="description">
                                        <?php _e('Description', 'llm-seo-generator'); ?>
                                    </label>
                                </div>
                            </div>

                            <div class="llm-seo-keywords">
                                <label for="seo-keywords" class="llm-field-label">
                                    <?php _e('SEO Keywords (for alt text):', 'llm-seo-generator'); ?>
                                </label>
                                <input
                                    type="text"
                                    id="seo-keywords"
                                    name="seo_keywords"
                                    class="regular-text"
                                    value="<?php echo esc_attr(get_option('llm_seo_default_media_keywords', '')); ?>"
                                    placeholder="<?php esc_attr_e('e.g., luxury waterfront condo St Petersburg', 'llm-seo-generator'); ?>">
                                <p class="description">
                                    <span class="dashicons dashicons-search"></span>
                                    <?php
                                    $default_keywords = get_option('llm_seo_default_media_keywords', '');
                                    if (!empty($default_keywords)) {
                                        printf(__('Using default: "%s" (can be edited)', 'llm-seo-generator'), esc_html($default_keywords));
                                    } else {
                                        _e('Specific keywords to naturally incorporate into alt text for SEO', 'llm-seo-generator');
                                    }
                                    ?>
                                </p>
                            </div>

                            <div class="llm-generation-prompt">
                                <label for="custom-prompt" class="llm-field-label">
                                    <?php _e('Custom Prompt (optional):', 'llm-seo-generator'); ?>
                                </label>
                                <textarea
                                    id="custom-prompt"
                                    name="custom_prompt"
                                    rows="4"
                                    class="large-text"
                                    placeholder="<?php esc_attr_e('Add custom instructions for the AI...', 'llm-seo-generator'); ?>"><?php echo esc_textarea(get_option('llm_seo_default_media_prompt', '')); ?></textarea>
                                <p class="description">
                                    <span class="dashicons dashicons-info"></span>
                                    <?php
                                    $default_prompt = get_option('llm_seo_default_media_prompt', '');
                                    if (!empty($default_prompt)) {
                                        _e('Using default from Settings (can be edited)', 'llm-seo-generator');
                                    } else {
                                        _e('Leave empty to use defaults, or add specific instructions for this generation', 'llm-seo-generator');
                                    }
                                    ?>
                                </p>
                            </div>

                            <div class="llm-generate-actions">
                                <button type="button" class="button button-primary button-hero" id="generate-metadata-btn" disabled>
                                    <span class="dashicons dashicons-lightbulb"></span>
                                    <?php _e('Generate Metadata', 'llm-seo-generator'); ?>
                                </button>
                                <span class="llm-generate-status" id="generate-status"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Results Section -->
                    <div class="llm-media-section" id="results-section" style="display: none;">
                        <div class="llm-seo-settings-section">
                            <h3><?php _e('Generated Results', 'llm-seo-generator'); ?></h3>

                            <div class="llm-generation-status" id="generation-status">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <span id="status-message"><?php _e('Generated successfully', 'llm-seo-generator'); ?></span>
                                <span id="generation-time"></span>
                            </div>

                            <div id="generated-fields">
                                <!-- Generated fields will be inserted here by JavaScript -->
                            </div>

                            <div class="llm-results-actions">
                                <button type="button" class="button button-primary" id="save-metadata-btn">
                                    <span class="dashicons dashicons-saved"></span>
                                    <?php _e('Save to Image', 'llm-seo-generator'); ?>
                                </button>
                                <button type="button" class="button" id="regenerate-btn">
                                    <span class="dashicons dashicons-update"></span>
                                    <?php _e('Regenerate', 'llm-seo-generator'); ?>
                                </button>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Bulk Process Tab Content -->
                <div class="tab-content" id="tab-bulk-process" style="display: none;">
                    <div class="llm-seo-settings-section">
                        <h2><?php _e('Bulk Processing', 'llm-seo-generator'); ?></h2>
                        <p><?php _e('Generate metadata for multiple images in your media library.', 'llm-seo-generator'); ?></p>

                        <!-- Processing Mode Selection -->
                        <div class="llm-processing-mode">
                            <h3><?php _e('Processing Mode:', 'llm-seo-generator'); ?></h3>
                            <div class="llm-mode-options">
                                <label class="llm-mode-option llm-mode-recommended">
                                    <input type="radio" name="processing_mode" value="missing" checked>
                                    <div class="llm-mode-content">
                                        <strong><?php _e('Only add missing metadata', 'llm-seo-generator'); ?></strong>
                                        <span class="llm-mode-badge"><?php _e('Safe, Recommended', 'llm-seo-generator'); ?></span>
                                        <p class="description">
                                            <?php _e('Only processes images that are missing the selected Alt Text, Caption, or Description. Existing values for those fields are preserved. Title is a tag-along: if checked, it\'s regenerated on every image that gets picked up (and on every image in the library if Title is the only field selected).', 'llm-seo-generator'); ?>
                                        </p>
                                    </div>
                                </label>
                                <label class="llm-mode-option llm-mode-regenerate">
                                    <input type="radio" name="processing_mode" value="regenerate">
                                    <div class="llm-mode-content">
                                        <strong><?php _e('Regenerate all', 'llm-seo-generator'); ?></strong>
                                        <span class="llm-mode-badge llm-mode-badge-warning"><?php _e('Overwrite Existing', 'llm-seo-generator'); ?></span>
                                        <p class="description">
                                            <?php _e('Processes ALL images, replacing existing metadata with fresh AI-generated content.', 'llm-seo-generator'); ?>
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Image Selection Method -->
                        <div class="llm-selection-method">
                            <h3><?php _e('Image Selection Method:', 'llm-seo-generator'); ?></h3>
                            <div class="llm-method-tabs">
                                <label class="llm-method-tab llm-method-tab-active">
                                    <input type="radio" name="selection_method" value="filter" checked>
                                    <span><?php _e('Filter Images', 'llm-seo-generator'); ?></span>
                                </label>
                                <label class="llm-method-tab">
                                    <input type="radio" name="selection_method" value="manual">
                                    <span><?php _e('Select Manually', 'llm-seo-generator'); ?></span>
                                </label>
                            </div>
                        </div>

                        <!-- Filter-based Selection (default, visible) -->
                        <div id="filter-selection-section">
                            <div class="llm-bulk-filters">
                                <h3><?php _e('Select Metadata Fields:', 'llm-seo-generator'); ?></h3>
                                <p class="description" style="margin-bottom: 15px;">
                                    <?php _e('Choose which metadata fields to generate.', 'llm-seo-generator'); ?>
                                </p>
                                <div class="llm-checkbox-group">
                                    <label>
                                        <input type="checkbox" name="bulk_fields[]" value="title">
                                        <?php _e('Title', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="bulk_fields[]" value="alt_text" checked>
                                        <?php _e('Alt Text', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="bulk_fields[]" value="caption" checked>
                                        <?php _e('Caption', 'llm-seo-generator'); ?>
                                    </label>
                                    <label>
                                        <input type="checkbox" name="bulk_fields[]" value="description">
                                        <?php _e('Description', 'llm-seo-generator'); ?>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Manual Selection Interface (hidden by default) -->
                        <div id="manual-selection-section" style="display: none;">
                            <div class="llm-manual-selection">
                                <button type="button" class="button button-large" id="select-images-btn">
                                    <span class="dashicons dashicons-images-alt2"></span>
                                    <?php _e('Select Images from Library', 'llm-seo-generator'); ?>
                                </button>

                                <div id="manual-selection-display" style="display: none;">
                                    <div class="llm-selection-header">
                                        <span class="llm-selection-count">
                                            <strong id="manual-image-count">0</strong> <?php _e('images selected', 'llm-seo-generator'); ?>
                                        </span>
                                        <button type="button" class="button button-secondary button-small" id="clear-selection-btn">
                                            <?php _e('Clear Selection', 'llm-seo-generator'); ?>
                                        </button>
                                    </div>

                                    <div class="llm-thumbnails-grid" id="manual-thumbnails-grid">
                                        <!-- Thumbnails will be inserted here by JavaScript -->
                                    </div>

                                    <div id="manual-more-count" class="llm-more-count" style="display: none;">
                                        <?php _e('and', 'llm-seo-generator'); ?> <strong id="manual-more-number">0</strong> <?php _e('more...', 'llm-seo-generator'); ?>
                                    </div>
                                </div>

                                <div class="llm-bulk-filters" style="margin-top: 20px;">
                                    <h3><?php _e('Select Metadata Fields:', 'llm-seo-generator'); ?></h3>
                                    <p class="description" style="margin-bottom: 15px;">
                                        <?php _e('Choose which metadata fields to generate for selected images.', 'llm-seo-generator'); ?>
                                    </p>
                                    <div class="llm-checkbox-group">
                                        <label>
                                            <input type="checkbox" name="manual_fields[]" value="alt_text" checked>
                                            <?php _e('Alt Text', 'llm-seo-generator'); ?>
                                        </label>
                                        <label>
                                            <input type="checkbox" name="manual_fields[]" value="caption" checked>
                                            <?php _e('Caption', 'llm-seo-generator'); ?>
                                        </label>
                                        <label>
                                            <input type="checkbox" name="manual_fields[]" value="description">
                                            <?php _e('Description', 'llm-seo-generator'); ?>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Browse Images Missing Metadata (Bulk) -->
                        <div class="llm-image-browser" id="bulk-image-browser">
                            <div class="llm-browser-header">
                                <h3><?php _e('Browse Images Missing Metadata', 'llm-seo-generator'); ?></h3>
                                <div class="llm-browser-filters">
                                    <span class="llm-filter-label"><?php _e('Show images missing:', 'llm-seo-generator'); ?></span>
                                    <label><input type="checkbox" name="browse_bulk_fields[]" value="alt_text" checked> <?php _e('Alt Text', 'llm-seo-generator'); ?></label>
                                    <label><input type="checkbox" name="browse_bulk_fields[]" value="caption" checked> <?php _e('Caption', 'llm-seo-generator'); ?></label>
                                    <label><input type="checkbox" name="browse_bulk_fields[]" value="description" checked> <?php _e('Description', 'llm-seo-generator'); ?></label>
                                    <button type="button" class="button" id="bulk-browse-btn">
                                        <span class="dashicons dashicons-search"></span>
                                        <?php _e('Browse', 'llm-seo-generator'); ?>
                                    </button>
                                </div>
                            </div>
                            <div id="bulk-browser-results" style="display:none;">
                                <div class="llm-browser-status">
                                    <span id="bulk-browser-count"></span>
                                    <div class="llm-browser-bulk-actions">
                                        <button type="button" class="button button-small" id="bulk-browser-select-all"><?php _e('Select All on Page', 'llm-seo-generator'); ?></button>
                                        <button type="button" class="button button-small" id="bulk-browser-select-none"><?php _e('Deselect All', 'llm-seo-generator'); ?></button>
                                        <button type="button" class="button button-primary button-small" id="bulk-browser-use-selected" disabled>
                                            <?php _e('Use Selected for Bulk Processing', 'llm-seo-generator'); ?>
                                        </button>
                                        <span id="bulk-browser-selected-count" class="llm-selected-count"></span>
                                    </div>
                                </div>
                                <div class="llm-browser-grid" id="bulk-browser-grid">
                                    <!-- Images inserted by JS -->
                                </div>
                                <div class="llm-browser-pagination" id="bulk-browser-pagination"></div>
                            </div>
                            <div id="bulk-browser-empty" style="display:none;">
                                <p class="llm-browser-empty-msg"><?php _e('No images found missing the selected metadata fields.', 'llm-seo-generator'); ?></p>
                            </div>
                            <div id="bulk-browser-loading" style="display:none;">
                                <span class="spinner is-active"></span> <?php _e('Searching...', 'llm-seo-generator'); ?>
                            </div>
                        </div>

                        <!-- Generation Settings -->
                        <div class="llm-bulk-settings">
                            <h3><?php _e('Generation Settings', 'llm-seo-generator'); ?></h3>

                            <div class="llm-seo-keywords">
                                <label for="bulk-seo-keywords" class="llm-field-label">
                                    <?php _e('SEO Keywords (for alt text):', 'llm-seo-generator'); ?>
                                </label>
                                <input
                                    type="text"
                                    id="bulk-seo-keywords"
                                    name="bulk_seo_keywords"
                                    class="regular-text"
                                    value="<?php echo esc_attr(get_option('llm_seo_default_media_keywords', '')); ?>"
                                    placeholder="<?php esc_attr_e('e.g., luxury waterfront condo St Petersburg', 'llm-seo-generator'); ?>">
                                <p class="description">
                                    <span class="dashicons dashicons-search"></span>
                                    <?php
                                    $default_keywords = get_option('llm_seo_default_media_keywords', '');
                                    if (!empty($default_keywords)) {
                                        printf(__('Using default: "%s" (can be edited)', 'llm-seo-generator'), esc_html($default_keywords));
                                    } else {
                                        _e('Keywords to naturally incorporate into alt text for SEO', 'llm-seo-generator');
                                    }
                                    ?>
                                </p>
                            </div>

                            <div class="llm-generation-prompt">
                                <label for="bulk-custom-prompt" class="llm-field-label">
                                    <?php _e('Custom Prompt (optional):', 'llm-seo-generator'); ?>
                                </label>
                                <textarea
                                    id="bulk-custom-prompt"
                                    name="bulk_custom_prompt"
                                    rows="4"
                                    class="large-text"
                                    placeholder="<?php esc_attr_e('Add custom instructions for the AI...', 'llm-seo-generator'); ?>"><?php echo esc_textarea(get_option('llm_seo_default_media_prompt', '')); ?></textarea>
                                <p class="description">
                                    <span class="dashicons dashicons-info"></span>
                                    <?php
                                    $default_prompt = get_option('llm_seo_default_media_prompt', '');
                                    if (!empty($default_prompt)) {
                                        _e('Using default from Settings (can be edited)', 'llm-seo-generator');
                                    } else {
                                        _e('Leave empty to use defaults', 'llm-seo-generator');
                                    }
                                    ?>
                                </p>
                            </div>
                        </div>

                        <!-- Find Images Button -->
                        <div class="llm-bulk-actions">
                            <button type="button" class="button button-secondary button-large" id="find-images-btn">
                                <span class="dashicons dashicons-search"></span>
                                <?php _e('Find Images', 'llm-seo-generator'); ?>
                            </button>
                            <span id="found-count" class="llm-found-count"></span>
                        </div>

                        <!-- Progress Section (hidden initially) -->
                        <div id="bulk-progress-section" style="display: none;">
                            <h3><?php _e('Processing Progress', 'llm-seo-generator'); ?></h3>

                            <div class="llm-progress-container">
                                <div class="llm-progress-bar">
                                    <div class="llm-progress-fill" id="bulk-progress-fill" style="width: 0%">
                                        <span class="llm-progress-text" id="bulk-progress-text">0%</span>
                                    </div>
                                </div>
                            </div>

                            <div class="llm-progress-stats">
                                <div class="llm-stat-item">
                                    <span class="llm-stat-label"><?php _e('Processed:', 'llm-seo-generator'); ?></span>
                                    <span class="llm-stat-value" id="bulk-processed-count">0</span> / <span id="bulk-total-count">0</span>
                                </div>
                                <div class="llm-stat-item">
                                    <span class="llm-stat-label"><?php _e('Success:', 'llm-seo-generator'); ?></span>
                                    <span class="llm-stat-value llm-stat-success" id="bulk-success-count">0</span>
                                </div>
                                <div class="llm-stat-item">
                                    <span class="llm-stat-label"><?php _e('Failed:', 'llm-seo-generator'); ?></span>
                                    <span class="llm-stat-value llm-stat-error" id="bulk-failed-count">0</span>
                                </div>
                            </div>

                            <div class="llm-bulk-control-actions">
                                <button type="button" class="button button-primary button-large" id="bulk-start-btn">
                                    <span class="dashicons dashicons-controls-play"></span>
                                    <?php _e('Start Processing', 'llm-seo-generator'); ?>
                                </button>
                                <button type="button" class="button button-secondary" id="bulk-pause-btn" style="display: none;">
                                    <span class="dashicons dashicons-controls-pause"></span>
                                    <?php _e('Pause', 'llm-seo-generator'); ?>
                                </button>
                                <button type="button" class="button button-secondary" id="bulk-resume-btn" style="display: none;">
                                    <span class="dashicons dashicons-controls-play"></span>
                                    <?php _e('Resume', 'llm-seo-generator'); ?>
                                </button>
                                <button type="button" class="button button-secondary" id="bulk-stop-btn" style="display: none;">
                                    <span class="dashicons dashicons-controls-pause"></span>
                                    <?php _e('Stop', 'llm-seo-generator'); ?>
                                </button>
                            </div>

                            <div id="bulk-status-message" class="llm-bulk-status"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Tab switching functionality
                const tabs = document.querySelectorAll('.nav-tab');
                const tabContents = document.querySelectorAll('.tab-content');

                tabs.forEach(function(tab) {
                    tab.addEventListener('click', function(e) {
                        e.preventDefault();

                        // Remove active class from all tabs
                        tabs.forEach(function(t) {
                            t.classList.remove('nav-tab-active');
                        });

                        // Add active class to clicked tab
                        this.classList.add('nav-tab-active');

                        // Hide all tab contents
                        tabContents.forEach(function(content) {
                            content.style.display = 'none';
                        });

                        // Show selected tab content
                        const tabId = this.getAttribute('data-tab');
                        const targetContent = document.getElementById('tab-' + tabId);
                        if (targetContent) {
                            targetContent.style.display = 'block';
                        }
                    });
                });
            });
        </script>
<?php
    }
}
