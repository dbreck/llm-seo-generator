<?php

/**
 * Plugin Name: LLM SEO Generator
 * Description: AI-powered SEO metadata generation for images using local (Ollama) or API-based LLMs (Claude, OpenAI). Generate alt text, captions, and descriptions with vision support.
 * Version: 1.2.0
 * Author: Danny Breckenridge
 * Author URI: https://dannybreckenridge.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: llm-seo-generator
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.7
 * Requires PHP: 7.4
 * Network: false
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('LLM_SEO_VERSION', '1.2.0');
define('LLM_SEO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LLM_SEO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('LLM_SEO_PLUGIN_FILE', __FILE__);

/**
 * Main LLM SEO Generator Class
 */
class LLM_SEO_Generator
{

    /**
     * Declare class properties to avoid PHP 8.2+ dynamic property deprecation warnings
     */
    private $seo_data_handler;
    private $media_data_handler;
    private $content_extractor;
    private $provider_manager;
    private $admin_settings;
    private $ajax_handlers;

    /**
     * Single instance of the class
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
        $this->init_hooks();
        $this->load_dependencies();
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks()
    {
        add_action('init', array($this, 'init'));
        add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'frontend_scripts'));

        // Add generate button to attachment details modal
        add_filter('attachment_fields_to_edit', array($this, 'add_generate_button_to_attachment'), 10, 2);

        // Plugin activation/deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    /**
     * Load plugin dependencies
     */
    private function load_dependencies()
    {
        // Add diagnostic logging
        error_log('LLM SEO Generator: Starting to load dependencies');

        // Core classes
        $required_files = array(
            'includes/class-seo-data-handler.php',
            'includes/class-media-data-handler.php',
            'includes/class-content-extractor.php',
            'includes/class-llm-provider-manager.php',
            'includes/class-admin-settings.php',
            'includes/class-ajax-handlers.php'
        );

        foreach ($required_files as $file) {
            $file_path = LLM_SEO_PLUGIN_DIR . $file;
            if (file_exists($file_path)) {
                require_once $file_path;
                error_log('LLM SEO Generator: Successfully loaded ' . $file);
            } else {
                error_log('LLM SEO Generator: ERROR - Missing file: ' . $file_path);
                return false;
            }
        }

        // Initialize core components with error handling
        try {
            error_log('LLM SEO Generator: Initializing core components');

            if (class_exists('LLM_SEO_Data_Handler')) {
                $this->seo_data_handler = new LLM_SEO_Data_Handler();
                error_log('LLM SEO Generator: SEO Data Handler initialized');
            } else {
                error_log('LLM SEO Generator: ERROR - LLM_SEO_Data_Handler class not found');
            }

            if (class_exists('LLM_SEO_Media_Data_Handler')) {
                $this->media_data_handler = new LLM_SEO_Media_Data_Handler();
                error_log('LLM SEO Generator: Media Data Handler initialized');
            } else {
                error_log('LLM SEO Generator: ERROR - LLM_SEO_Media_Data_Handler class not found');
            }

            if (class_exists('LLM_SEO_Content_Extractor')) {
                $this->content_extractor = new LLM_SEO_Content_Extractor();
                error_log('LLM SEO Generator: Content Extractor initialized');
            } else {
                error_log('LLM SEO Generator: ERROR - LLM_SEO_Content_Extractor class not found');
            }

            if (class_exists('LLM_SEO_Provider_Manager')) {
                $this->provider_manager = LLM_SEO_Provider_Manager::get_instance();
                error_log('LLM SEO Generator: Provider Manager initialized');
            } else {
                error_log('LLM SEO Generator: ERROR - LLM_SEO_Provider_Manager class not found');
            }

            // Initialize admin settings if in admin
            if (is_admin()) {
                if (class_exists('LLM_SEO_Admin_Settings')) {
                    $this->admin_settings = new LLM_SEO_Admin_Settings();
                    error_log('LLM SEO Generator: Admin Settings initialized');
                } else {
                    error_log('LLM SEO Generator: ERROR - LLM_SEO_Admin_Settings class not found');
                }

                // Initialize AJAX handlers with dependencies
                if (class_exists('LLM_SEO_Ajax_Handlers')) {
                    $this->ajax_handlers = new LLM_SEO_Ajax_Handlers(
                        $this->media_data_handler,
                        $this->provider_manager
                    );
                    error_log('LLM SEO Generator: AJAX Handlers initialized');
                } else {
                    error_log('LLM SEO Generator: ERROR - LLM_SEO_Ajax_Handlers class not found');
                }
            }
        } catch (Exception $e) {
            error_log('LLM SEO Generator: Exception during initialization: ' . $e->getMessage());
            return false;
        }

        error_log('LLM SEO Generator: Dependencies loaded successfully');
        return true;
    }

    /**
     * Initialize plugin
     */
    public function init()
    {
        // Load text domain for translations
        load_plugin_textdomain('llm-seo-generator', false, dirname(plugin_basename(__FILE__)) . '/languages');

        // Initialize admin interface if in admin
        if (is_admin()) {
            $this->init_admin();
        }
    }

    /**
     * Initialize admin interface
     */
    private function init_admin()
    {
        error_log('LLM SEO Generator: Initializing admin interface');

        // Add meta box to posts/pages
        add_action('add_meta_boxes', array($this, 'add_seo_meta_box'));

        // Handle AJAX requests
        add_action('wp_ajax_llm_seo_generate', array($this, 'ajax_generate_seo'));
        add_action('wp_ajax_llm_seo_bulk_process', array($this, 'ajax_bulk_process'));

        error_log('LLM SEO Generator: Admin hooks registered (menu handled by admin settings class)');
    }

    /**
     * Add SEO meta box to post edit screens
     */
    public function add_seo_meta_box()
    {
        $post_types = array('post', 'page');

        foreach ($post_types as $post_type) {
            add_meta_box(
                'llm-seo-generator',
                __('LLM SEO Generator', 'llm-seo-generator'),
                array($this, 'render_meta_box'),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Render meta box content
     */
    public function render_meta_box($post)
    {
        // Add nonce field
        wp_nonce_field('llm_seo_meta_box', 'llm_seo_nonce');

        // Get current SEO data
        $seo_data = $this->seo_data_handler->get_seo_data($post->ID);

        echo '<div id="llm-seo-meta-box">';
        echo '<p>' . __('Generate SEO fields using AI analysis of your page content.', 'llm-seo-generator') . '</p>';

        if (!empty($seo_data)) {
            echo '<div class="llm-seo-current-data">';
            echo '<h4>' . __('Current SEO Data:', 'llm-seo-generator') . '</h4>';
            echo '<p><strong>' . __('Focus Keyphrase:', 'llm-seo-generator') . '</strong> ' . esc_html($seo_data['focus-keyphrase'] ?? '') . '</p>';
            echo '<p><strong>' . __('Title:', 'llm-seo-generator') . '</strong> ' . esc_html($seo_data['title'] ?? '') . '</p>';
            echo '<p><strong>' . __('Description:', 'llm-seo-generator') . '</strong> ' . esc_html($seo_data['description'] ?? '') . '</p>';
            echo '</div>';
        }

        echo '<button type="button" id="llm-seo-generate-btn" class="button button-primary" data-post-id="' . $post->ID . '">';
        echo __('Generate SEO Fields', 'llm-seo-generator');
        echo '</button>';

        echo '<div id="llm-seo-loading" style="display:none;">';
        echo '<p>' . __('Generating SEO content...', 'llm-seo-generator') . '</p>';
        echo '</div>';

        echo '<div id="llm-seo-results" style="display:none;"></div>';
        echo '</div>';
    }

    // Admin menu is now handled by the LLM_SEO_Admin_Settings class
    // This prevents duplicate menu registration conflicts

    /**
     * Handle AJAX request to generate SEO for single post
     */
    public function ajax_generate_seo()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'llm_seo_meta_box')) {
            wp_die(__('Security check failed', 'llm-seo-generator'));
        }

        // Check permissions
        if (!current_user_can('edit_posts')) {
            wp_die(__('Insufficient permissions', 'llm-seo-generator'));
        }

        $post_id = intval($_POST['post_id']);

        try {
            // Extract content from post
            $content = $this->content_extractor->extract_content($post_id);

            // Generate SEO data using active LLM provider
            $seo_data = $this->provider_manager->generate_seo_data($post_id, $content);

            // Save SEO data
            $this->seo_data_handler->save_seo_data($post_id, $seo_data);

            wp_send_json_success(array(
                'message' => __('SEO data generated successfully!', 'llm-seo-generator'),
                'seo_data' => $seo_data
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => $e->getMessage()
            ));
        }
    }

    /**
     * Handle AJAX request for bulk processing
     */
    public function ajax_bulk_process()
    {
        // Implementation for bulk processing
        wp_send_json_error(array('message' => 'Bulk processing not yet implemented'));
    }

    /**
     * Add generate metadata button to attachment details modal
     */
    public function add_generate_button_to_attachment($form_fields, $post)
    {
        // Only show for image attachments
        if (!wp_attachment_is_image($post->ID)) {
            return $form_fields;
        }

        $form_fields['llm_generate_metadata'] = array(
            'label' => __('AI Metadata Generator', 'llm-seo-generator'),
            'input' => 'html',
            'html' => sprintf(
                '<button type="button" id="llm-generate-attachment-metadata" class="button button-secondary" data-attachment-id="%d">
                    <span class="dashicons dashicons-lightbulb" style="margin-top: 3px;"></span> %s
                </button>
                <span id="llm-attachment-status" style="margin-left: 10px;"></span>
                <p class="description">%s</p>',
                $post->ID,
                __('Generate Metadata', 'llm-seo-generator'),
                __('Use AI to generate alt text, caption, and description for this image.', 'llm-seo-generator')
            ),
            'show_in_edit' => true
        );

        return $form_fields;
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function admin_scripts($hook)
    {
        // Only load on post edit screens and our admin pages
        $admin_pages = array(
            'post.php',
            'post-new.php',
            'toplevel_page_llm-seo-generator',
            'llm-seo-generator_page_llm-seo-media-generator',
            'upload.php' // Media library
        );

        if (!in_array($hook, $admin_pages)) {
            return;
        }

        // Enqueue main admin styles and scripts
        wp_enqueue_script(
            'llm-seo-admin',
            LLM_SEO_PLUGIN_URL . 'admin/js/admin.js',
            array('jquery'),
            LLM_SEO_VERSION,
            true
        );

        wp_enqueue_style(
            'llm-seo-admin',
            LLM_SEO_PLUGIN_URL . 'admin/css/admin.css',
            array(),
            LLM_SEO_VERSION
        );

        // Enqueue Media Generator specific assets on that page only
        if ($hook === 'llm-seo-generator_page_llm-seo-media-generator') {
            // Enqueue WordPress media scripts
            wp_enqueue_media();

            // Enqueue media generator CSS
            wp_enqueue_style(
                'llm-seo-media-generator',
                LLM_SEO_PLUGIN_URL . 'admin/css/media-generator.css',
                array('llm-seo-admin'),
                LLM_SEO_VERSION
            );

            // Enqueue media generator JS
            wp_enqueue_script(
                'llm-seo-media-generator',
                LLM_SEO_PLUGIN_URL . 'admin/js/media-generator.js',
                array('jquery', 'media-upload', 'media-views'),
                LLM_SEO_VERSION,
                true
            );
        }

        // Enqueue attachment details script on media library and post editor
        if (in_array($hook, array('upload.php', 'post.php', 'post-new.php'))) {
            wp_enqueue_script(
                'llm-seo-attachment-details',
                LLM_SEO_PLUGIN_URL . 'admin/js/attachment-details.js',
                array('jquery'),
                LLM_SEO_VERSION,
                true
            );

            // Get default keywords and prompt for attachment metadata generation
            $default_keywords = get_option('llm_seo_default_media_keywords', '');
            $default_prompt = get_option('llm_seo_default_media_prompt', '');

            // Localize script for attachment details
            wp_localize_script('llm-seo-attachment-details', 'llmAttachmentAjax', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('llm_media_generator'),
                'defaultKeywords' => $default_keywords,
                'defaultPrompt' => $default_prompt,
                'strings' => array(
                    'generating' => __('Generating...', 'llm-seo-generator'),
                    'success' => __('Metadata generated! Save the attachment to apply changes.', 'llm-seo-generator'),
                    'error' => __('Error generating metadata. Please try again.', 'llm-seo-generator')
                )
            ));
        }

        // Localize script for AJAX
        wp_localize_script('llm-seo-admin', 'llmSeoAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('llm_seo_meta_box'),
            'media_nonce' => wp_create_nonce('llm_media_generator'),
            'strings' => array(
                'generating' => __('Generating SEO content...', 'llm-seo-generator'),
                'generating_media' => __('Generating media metadata...', 'llm-seo-generator'),
                'error' => __('An error occurred. Please try again.', 'llm-seo-generator'),
                'success' => __('SEO data generated successfully!', 'llm-seo-generator'),
                'media_success' => __('Media metadata generated successfully!', 'llm-seo-generator'),
                'select_image' => __('Select Image', 'llm-seo-generator'),
                'use_image' => __('Use this image', 'llm-seo-generator'),
                'metadata_saved' => __('Metadata saved to image!', 'llm-seo-generator')
            )
        ));
    }

    /**
     * Enqueue frontend scripts (if needed)
     */
    public function frontend_scripts()
    {
        // Frontend scripts if needed
    }

    /**
     * Plugin activation
     */
    public function activate()
    {
        // Create database tables if needed
        // Set default options
        add_option('llm_seo_version', LLM_SEO_VERSION);
    }

    /**
     * Plugin deactivation
     */
    public function deactivate()
    {
        // Cleanup if needed
    }

    /**
     * Get Media Data Handler instance
     *
     * @return LLM_SEO_Media_Data_Handler|null
     */
    public function get_media_data_handler()
    {
        return $this->media_data_handler;
    }

    /**
     * Get SEO Data Handler instance
     *
     * @return LLM_SEO_Data_Handler|null
     */
    public function get_seo_data_handler()
    {
        return $this->seo_data_handler;
    }

    /**
     * Get Provider Manager instance
     *
     * @return LLM_SEO_Provider_Manager|null
     */
    public function get_provider_manager()
    {
        return $this->provider_manager;
    }
}

// Initialize the plugin
function llm_seo_generator_init()
{
    return LLM_SEO_Generator::get_instance();
}

// Start the plugin
add_action('plugins_loaded', 'llm_seo_generator_init');
