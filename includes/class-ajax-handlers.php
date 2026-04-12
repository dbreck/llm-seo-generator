<?php
/**
 * AJAX Handlers Class
 *
 * Handles all AJAX requests for the LLM SEO Generator plugin
 * Includes media metadata generation and other AJAX operations
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Ajax_Handlers
{

    /**
     * Media data handler instance
     */
    private $media_data_handler;

    /**
     * Provider manager instance
     */
    private $provider_manager;

    /**
     * Constructor
     *
     * @param LLM_SEO_Media_Data_Handler $media_data_handler Media data handler instance
     * @param LLM_SEO_Provider_Manager $provider_manager Provider manager instance
     */
    public function __construct($media_data_handler, $provider_manager)
    {
        $this->media_data_handler = $media_data_handler;
        $this->provider_manager = $provider_manager;

        // Register AJAX actions
        $this->register_ajax_actions();
    }

    /**
     * Register AJAX actions
     */
    private function register_ajax_actions()
    {
        // Get attachment data
        add_action('wp_ajax_llm_get_attachment_data', array($this, 'handle_get_attachment_data'));

        // Media metadata generation
        add_action('wp_ajax_llm_generate_media_metadata', array($this, 'handle_generate_media_metadata'));

        // Bulk processing
        add_action('wp_ajax_llm_count_images_for_bulk', array($this, 'handle_count_images_for_bulk'));
        add_action('wp_ajax_llm_bulk_generate_media', array($this, 'handle_bulk_generate_media'));

        // Image browser
        add_action('wp_ajax_llm_browse_missing_images', array($this, 'handle_browse_missing_images'));
    }

    /**
     * Handle AJAX request to get attachment data
     */
    public function handle_get_attachment_data()
    {
        // Security check
        check_ajax_referer('llm_media_generator', 'nonce');

        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'llm-seo-generator')
            ));
        }

        // Get and validate attachment ID
        $attachment_id = isset($_POST['attachment_id']) ? intval($_POST['attachment_id']) : 0;
        if (!$attachment_id) {
            wp_send_json_error(array(
                'message' => __('Invalid attachment ID', 'llm-seo-generator')
            ));
        }

        // Get attachment data
        $data = $this->media_data_handler->get_attachment_data($attachment_id);

        if (is_wp_error($data)) {
            wp_send_json_error(array(
                'message' => $data->get_error_message()
            ));
        }

        // Return attachment data
        wp_send_json_success(array(
            'data' => $data
        ));
    }

    /**
     * Handle AJAX request to generate media metadata
     */
    public function handle_generate_media_metadata()
    {
        // Start timing
        $start_time = microtime(true);

        // Security check
        check_ajax_referer('llm_media_generator', 'nonce');

        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions to generate media metadata', 'llm-seo-generator')
            ));
        }

        // Get and validate attachment ID
        $attachment_id = isset($_POST['attachment_id']) ? intval($_POST['attachment_id']) : 0;
        if (!$attachment_id) {
            wp_send_json_error(array(
                'message' => __('Invalid attachment ID', 'llm-seo-generator')
            ));
        }

        // Validate attachment
        $validation = $this->media_data_handler->validate_attachment($attachment_id);
        if (is_wp_error($validation)) {
            wp_send_json_error(array(
                'message' => $validation->get_error_message()
            ));
        }

        // Get requested fields
        $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? $_POST['fields'] : array('title', 'alt_text', 'caption', 'description');
        $fields = array_map('sanitize_text_field', $fields);

        // Validate fields
        $allowed_fields = array('title', 'alt_text', 'caption', 'description');
        $fields = array_intersect($fields, $allowed_fields);

        if (empty($fields)) {
            wp_send_json_error(array(
                'message' => __('No valid fields specified', 'llm-seo-generator')
            ));
        }

        // Get SEO keywords if provided, otherwise use defaults
        $seo_keywords = isset($_POST['seo_keywords']) ? sanitize_text_field($_POST['seo_keywords']) : '';
        if (empty($seo_keywords)) {
            $seo_keywords = get_option('llm_seo_default_media_keywords', '');
        }

        // Get custom prompt if provided, otherwise use defaults
        $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';
        if (empty($custom_prompt)) {
            $custom_prompt = get_option('llm_seo_default_media_prompt', '');
        }

        try {
            // Get attachment context
            $attachment_context = $this->media_data_handler->get_attachment_context($attachment_id);
            if (is_wp_error($attachment_context)) {
                throw new Exception($attachment_context->get_error_message());
            }

            // Get active provider first (needed for format conversion decision)
            $active_provider = $this->provider_manager->get_active_provider();
            if (!$active_provider) {
                throw new Exception(__('No active LLM provider configured', 'llm-seo-generator'));
            }

            if (!$active_provider->is_available()) {
                throw new Exception(__('Active LLM provider is not available', 'llm-seo-generator'));
            }

            $provider_id = $active_provider->get_provider_id();

            // Get image file path and prepare for vision API
            $image_data = null;
            $temp_file_cleanup = null;
            $mime_type = get_post_mime_type($attachment_id);
            $file_path = get_attached_file($attachment_id);

            if ($file_path && file_exists($file_path) && is_readable($file_path)) {
                // For Ollama, convert PNG/WebP to JPEG for better compatibility
                if ($provider_id === 'ollama') {
                    $prepared_image = $this->prepare_image_for_ollama($file_path, $mime_type);

                    if (is_wp_error($prepared_image)) {
                        error_log('LLM SEO Generator: Image preparation failed: ' . $prepared_image->get_error_message());
                        throw new Exception('Image preparation failed: ' . $prepared_image->get_error_message());
                    }

                    $image_data = base64_encode($prepared_image['data']);
                    $temp_file_cleanup = $prepared_image['cleanup'];
                    $mime_type = $prepared_image['mime_type']; // Update to converted MIME type

                    error_log(sprintf(
                        'LLM SEO Generator: Image prepared for Ollama - Format: %s, Size: %d bytes, Encoded: %d bytes',
                        $mime_type,
                        strlen($prepared_image['data']),
                        strlen($image_data)
                    ));
                } else {
                    // For other providers (Claude, OpenAI), read image directly
                    $image_contents = @file_get_contents($file_path);

                    if ($image_contents !== false && strlen($image_contents) > 0) {
                        // Verify the image is valid by checking magic bytes
                        $is_valid = $this->validate_image_data($image_contents, $mime_type);

                        if ($is_valid) {
                            // Base64 encode the raw binary data
                            $image_data = base64_encode($image_contents);
                            error_log(sprintf(
                                'LLM SEO Generator: Image encoded for vision - Format: %s, Original size: %d bytes, Encoded size: %d bytes',
                                $mime_type,
                                strlen($image_contents),
                                strlen($image_data)
                            ));
                        } else {
                            error_log('LLM SEO Generator: Warning - Image validation failed for: ' . $file_path . ' (MIME: ' . $mime_type . ')');
                        }
                    } else {
                        error_log('LLM SEO Generator: Warning - Failed to read image contents: ' . $file_path);
                    }
                }
            } else {
                error_log('LLM SEO Generator: Warning - Image file not accessible: ' . $file_path);
            }

            // Build prompt with SEO keywords
            $prompt = $this->build_media_prompt($attachment_id, $attachment_context, $fields, $custom_prompt, $seo_keywords);

            // Generate content using provider with vision
            $llm_response = $this->call_provider($active_provider, $prompt, $image_data, $mime_type);

            // Parse response
            $metadata = $this->parse_media_response($llm_response, $fields);

            // Save metadata
            $save_result = $this->media_data_handler->save_metadata($attachment_id, $metadata);
            if (is_wp_error($save_result)) {
                throw new Exception($save_result->get_error_message());
            }

            // Calculate generation time
            $generation_time = round(microtime(true) - $start_time, 2);

            // Clean up temp file if it was created
            if ($temp_file_cleanup && file_exists($temp_file_cleanup)) {
                @unlink($temp_file_cleanup);
                error_log('LLM SEO Generator: Cleaned up temp file: ' . $temp_file_cleanup);
            }

            // Return success response
            wp_send_json_success(array(
                'message' => __('Media metadata generated successfully', 'llm-seo-generator'),
                'data' => array_merge($metadata, array(
                    'generation_time' => $generation_time,
                    'attachment_id' => $attachment_id,
                    'fields_generated' => array_keys($metadata)
                ))
            ));
        } catch (Exception $e) {
            // Clean up temp file on error
            if (isset($temp_file_cleanup) && $temp_file_cleanup && file_exists($temp_file_cleanup)) {
                @unlink($temp_file_cleanup);
                error_log('LLM SEO Generator: Cleaned up temp file after error: ' . $temp_file_cleanup);
            }

            wp_send_json_error(array(
                'message' => __('Failed to generate metadata: ', 'llm-seo-generator') . $e->getMessage()
            ));
        }
    }

    /**
     * Validate image data by checking magic bytes
     *
     * @param string $image_contents Raw image binary data
     * @param string $mime_type Expected MIME type
     * @return bool True if valid image data
     */
    private function validate_image_data($image_contents, $mime_type)
    {
        if (empty($image_contents) || strlen($image_contents) < 12) {
            return false;
        }

        // Check magic bytes for different image formats
        $magic_bytes = substr($image_contents, 0, 12);

        switch ($mime_type) {
            case 'image/jpeg':
            case 'image/jpg':
                // JPEG magic bytes: FF D8 FF
                return (bin2hex(substr($magic_bytes, 0, 3)) === 'ffd8ff');

            case 'image/png':
                // PNG magic bytes: 89 50 4E 47 0D 0A 1A 0A
                return (bin2hex(substr($magic_bytes, 0, 8)) === '89504e470d0a1a0a');

            case 'image/webp':
                // WebP magic bytes: RIFF xxxx WEBP
                $riff = substr($magic_bytes, 0, 4);
                $webp = substr($magic_bytes, 8, 4);
                return ($riff === 'RIFF' && $webp === 'WEBP');

            case 'image/gif':
                // GIF magic bytes: GIF87a or GIF89a
                $header = substr($magic_bytes, 0, 6);
                return ($header === 'GIF87a' || $header === 'GIF89a');

            default:
                // For other formats, just check if we have data
                error_log('LLM SEO Generator: Unknown image format: ' . $mime_type);
                return true;
        }
    }

    /**
     * Convert image to JPEG format if needed (for Ollama compatibility)
     *
     * @param string $file_path Path to image file
     * @param string $mime_type Image MIME type
     * @return array|WP_Error Array with 'data' (binary) and 'cleanup' (temp file path or null), or WP_Error on failure
     */
    private function prepare_image_for_ollama($file_path, $mime_type)
    {
        // JPEG images can be used directly
        if (in_array($mime_type, array('image/jpeg', 'image/jpg'))) {
            error_log('LLM SEO Generator: Image is already JPEG, no conversion needed');
            $image_data = @file_get_contents($file_path);

            if ($image_data === false) {
                return new WP_Error('read_failed', __('Failed to read JPEG image', 'llm-seo-generator'));
            }

            return array(
                'data' => $image_data,
                'cleanup' => null,
                'mime_type' => $mime_type
            );
        }

        // Convert PNG and WebP to JPEG for better Ollama compatibility
        if (in_array($mime_type, array('image/png', 'image/webp'))) {
            error_log(sprintf('LLM SEO Generator: Converting %s to JPEG for Ollama', $mime_type));

            // Use WordPress image editor
            $editor = wp_get_image_editor($file_path);

            if (is_wp_error($editor)) {
                error_log('LLM SEO Generator: Image editor error: ' . $editor->get_error_message());
                return new WP_Error(
                    'editor_failed',
                    sprintf(__('Failed to initialize image editor: %s', 'llm-seo-generator'), $editor->get_error_message())
                );
            }

            // Set JPEG quality
            $editor->set_quality(90);

            // Create temp file - use WordPress temp directory
            $upload_dir = wp_upload_dir();
            $temp_dir = $upload_dir['basedir'] . '/llm-temp';

            // Create temp directory if it doesn't exist
            if (!file_exists($temp_dir)) {
                wp_mkdir_p($temp_dir);
            }

            $temp_file = $temp_dir . '/llm-img-' . uniqid() . '.jpg';

            // Save as JPEG - the file extension and mime_type parameter handle the format conversion
            $saved = $editor->save($temp_file, 'image/jpeg');

            if (is_wp_error($saved)) {
                @unlink($temp_file);
                error_log('LLM SEO Generator: Image save error: ' . $saved->get_error_message());
                return new WP_Error(
                    'save_failed',
                    sprintf(__('Failed to convert image: %s', 'llm-seo-generator'), $saved->get_error_message())
                );
            }

            // Read the converted JPEG data
            $image_data = @file_get_contents($saved['path']);

            if ($image_data === false) {
                @unlink($saved['path']);
                return new WP_Error('read_converted_failed', __('Failed to read converted JPEG image', 'llm-seo-generator'));
            }

            error_log(sprintf(
                'LLM SEO Generator: Successfully converted %s to JPEG (size: %d bytes)',
                $mime_type,
                strlen($image_data)
            ));

            return array(
                'data' => $image_data,
                'cleanup' => $saved['path'],
                'mime_type' => 'image/jpeg'
            );
        }

        // For other formats, try to read directly
        error_log(sprintf('LLM SEO Generator: Unsupported format %s, attempting direct read', $mime_type));
        $image_data = @file_get_contents($file_path);

        if ($image_data === false) {
            return new WP_Error('unsupported_format', sprintf(__('Unsupported image format: %s', 'llm-seo-generator'), $mime_type));
        }

        return array(
            'data' => $image_data,
            'cleanup' => null,
            'mime_type' => $mime_type
        );
    }

    /**
     * Build prompt for media metadata generation
     *
     * @param int $attachment_id Attachment ID
     * @param string $attachment_context Attachment context string
     * @param array $fields Fields to generate
     * @param string $custom_prompt Optional custom prompt
     * @param string $seo_keywords Optional SEO keywords for alt text
     * @return string Complete prompt
     */
    private function build_media_prompt($attachment_id, $attachment_context, $fields, $custom_prompt = '', $seo_keywords = '')
    {
        $site_context = $this->get_site_context();

        // Lead with vision instruction for more accurate descriptions
        $prompt = "Describe this image accurately and objectively. Focus on what is actually visible in the image.\n\n";

        // Site context section
        if (!empty($site_context['business_type']) || !empty($site_context['location'])) {
            $prompt .= "SITE CONTEXT:\n";
            $context_parts = array();
            if (!empty($site_context['business_type'])) {
                $context_parts[] = $site_context['business_type'];
            }
            if (!empty($site_context['location'])) {
                $context_parts[] = $site_context['location'];
            }
            $prompt .= implode(', ', $context_parts) . " website\n\n";
        }

        // Image information section
        $prompt .= "IMAGE INFORMATION:\n";
        $prompt .= $attachment_context . "\n\n";

        // Custom instructions section (applies to all fields)
        if (!empty($custom_prompt)) {
            $prompt .= "ADDITIONAL CONTEXT:\n";
            $prompt .= $custom_prompt . "\n";
            $prompt .= "Apply this context naturally across all generated fields.\n\n";
        }

        // Field requirements section
        $prompt .= "GENERATE THE FOLLOWING FIELDS:\n";
        $field_descriptions = array(
            'title' => '',  // Will be built with specific vision-based guidelines below
            'alt_text' => '',  // Will be built dynamically based on SEO keywords
            'caption' => "Caption: 1-2 sentences. Engaging description of what's shown in the image.",
            'description' => "Description: 2-3 sentences. Detailed explanation of the image content and context."
        );

        // Build title requirement with vision-based guidelines
        if (in_array('title', $fields)) {
            $field_descriptions['title'] = "Title: 3-6 words. VISION-BASED title describing what you ACTUALLY SEE in this specific image. Must be unique and descriptive of THIS image's visual content.";
        }

        // Build alt text requirement based on whether SEO keywords are provided
        if (in_array('alt_text', $fields)) {
            if (!empty($seo_keywords)) {
                $field_descriptions['alt_text'] = "Alt Text: Brief, scannable description (aim for 100-125 characters). Describe what's visible in 1-2 short sentences. Focus on key visual elements only. Be concise and direct - this is for screen readers and SEO. Naturally incorporate these SEO keywords: \"{$seo_keywords}\". Make it sound natural, not keyword-stuffed.";
            } else {
                $field_descriptions['alt_text'] = "Alt Text: Brief, scannable description (aim for 100-125 characters). Describe what's visible in 1-2 short sentences. Focus on key visual elements only. Be concise and direct - this is for screen readers.";
            }
        }

        foreach ($fields as $field) {
            if (isset($field_descriptions[$field]) && !empty($field_descriptions[$field])) {
                $prompt .= "- " . $field_descriptions[$field] . "\n";
            }
        }

        $prompt .= "\nGUIDELINES:\n";
        $prompt .= "- Describe only what you can see in the image\n";
        $prompt .= "- Be accurate and objective\n";
        $prompt .= "- Use natural language\n";
        $prompt .= "- Avoid phrases like 'image of' or 'picture of' in alt text\n";
        $prompt .= "- Include relevant details that help understand the image\n";

        // Specific title guidelines with examples
        if (in_array('title', $fields)) {
            $prompt .= "\nCRITICAL RULES FOR TITLE:\n";
            $prompt .= "The title MUST describe what you VISUALLY SEE in THIS specific image.\n";
            $prompt .= "Each image is DIFFERENT - titles must be UNIQUE based on visual content.\n";
            $prompt .= "Focus on the PRIMARY SUBJECT and key distinguishing features you observe.\n\n";

            $prompt .= "TITLE FORMULA: [Primary Subject] + [Key Visual Feature(s)]\n\n";

            $prompt .= "EXAMPLES OF GOOD VISION-BASED TITLES:\n";
            $prompt .= "✓ 'White Coastal Home Blue Roof' - describes architecture style + distinctive color\n";
            $prompt .= "✓ 'Modern Kitchen Marble Countertops' - describes room + prominent material\n";
            $prompt .= "✓ 'Sunset Beach Palm Trees' - describes scene + key elements\n";
            $prompt .= "✓ 'Gray Sectional Sofa Living Room' - describes furniture + color + location\n";
            $prompt .= "✓ 'Red Brick Townhouse Garden' - describes building + material + feature\n";
            $prompt .= "✓ 'Pool Deck Ocean View' - describes area + key visual feature\n\n";

            $prompt .= "EXAMPLES OF BAD (TOO GENERIC) TITLES:\n";
            $prompt .= "✗ 'Luxury Custom Home' - not vision-based, could describe ANY home\n";
            $prompt .= "✗ 'Beautiful Property' - generic, describes nothing specific\n";
            $prompt .= "✗ 'Real Estate Photography' - describes the photo type, not content\n";
            $prompt .= "✗ 'Home Exterior View' - vague, applies to thousands of images\n\n";

            $prompt .= "TITLE CHECKLIST:\n";
            $prompt .= "1. Does it identify the PRIMARY subject you see? (building, room, landscape, etc.)\n";
            $prompt .= "2. Does it mention a DISTINCTIVE visual feature? (color, material, style, element)\n";
            $prompt .= "3. Would someone know THIS image from ANOTHER after reading the title?\n";
            $prompt .= "4. Is it 3-6 words? (concise but descriptive)\n";
            $prompt .= "5. Does it avoid generic marketing language? (luxury, beautiful, stunning, etc.)\n\n";

            $prompt .= "OBSERVE THESE VISUAL ELEMENTS:\n";
            $prompt .= "- Architecture: Colonial, Modern, Craftsman, Victorian, Contemporary, Ranch\n";
            $prompt .= "- Colors: White, Blue, Gray, Red, Beige, Dark, Light, Two-tone\n";
            $prompt .= "- Materials: Brick, Stone, Wood, Metal, Glass, Stucco, Vinyl\n";
            $prompt .= "- Features: Pool, Garden, Balcony, Porch, Deck, Fireplace, Island\n";
            $prompt .= "- Room types: Kitchen, Living Room, Bedroom, Bathroom, Office\n";
            $prompt .= "- Styles: Traditional, Modern, Rustic, Industrial, Coastal\n";
            $prompt .= "- Landscape: Trees, Ocean, Mountain, Garden, Lawn, Waterfront\n\n";
        }

        // Specific alt text guidelines
        if (in_array('alt_text', $fields)) {
            $prompt .= "\nFOR ALT TEXT:\n";
            $prompt .= "Think Twitter-length brevity. Capture essence, not every detail.\n";
            $prompt .= "GOOD: 'Woman in black sleeveless top against white background'\n";
            $prompt .= "BAD: 'A confident woman poses against a white background wearing a sleeveless top with...'\n";
            $prompt .= "Focus on what's immediately visible and most important. Be direct and scannable.\n";
        }

        // Critical guidelines for SEO keywords
        if (!empty($seo_keywords) && in_array('alt_text', $fields)) {
            $prompt .= "\nCRITICAL FOR ALT TEXT WITH SEO:\n";
            $prompt .= "Must remain accessible and descriptive while naturally incorporating specified SEO keywords.\n";
            $prompt .= "Never sacrifice clarity for SEO. The description must make sense and be helpful for screen readers.\n";
            $prompt .= "Brevity is more important than keyword density. Keep it under 125 characters.\n";
        }

        $prompt .= "\n";

        // Build JSON format requirement based on requested fields
        $prompt .= "Please respond with ONLY a JSON object in this format:\n";
        $json_example = '{';
        $examples = array();
        foreach ($fields as $field) {
            switch ($field) {
                case 'title':
                    $examples[] = '"title": "Short Image Title"';
                    break;
                case 'alt_text':
                    $examples[] = '"alt_text": "Brief descriptive alt text"';
                    break;
                case 'caption':
                    $examples[] = '"caption": "Engaging caption text"';
                    break;
                case 'description':
                    $examples[] = '"description": "Detailed description text"';
                    break;
            }
        }
        $json_example .= implode(', ', $examples) . '}';
        $prompt .= $json_example;

        return $prompt;
    }

    /**
     * Call LLM provider to generate content
     *
     * @param object $provider Provider instance
     * @param string $prompt Prompt text
     * @param string|null $image_data Base64 encoded image data
     * @param string|null $mime_type Image MIME type
     * @return string Provider response
     * @throws Exception If provider call fails
     */
    private function call_provider($provider, $prompt, $image_data = null, $mime_type = null)
    {
        $provider_id = $provider->get_provider_id();

        // Use reflection to call the make_api_request method
        // Since each provider implements this differently, we'll use generate_seo_data as template
        // and adapt it for generic content generation

        try {
            // For Claude provider
            if ($provider_id === 'claude') {
                return $this->call_claude_provider($provider, $prompt, $image_data, $mime_type);
            }
            // For Ollama provider
            elseif ($provider_id === 'ollama') {
                return $this->call_ollama_provider($provider, $prompt, $image_data);
            }
            // For OpenAI provider
            elseif ($provider_id === 'openai') {
                return $this->call_openai_provider($provider, $prompt, $image_data, $mime_type);
            } else {
                throw new Exception(__('Unsupported provider', 'llm-seo-generator'));
            }
        } catch (Exception $e) {
            throw new Exception(__('Provider error: ', 'llm-seo-generator') . $e->getMessage());
        }
    }

    /**
     * Call Claude provider
     *
     * @param object $provider Provider instance
     * @param string $prompt Prompt text
     * @param string|null $image_data Base64 encoded image data
     * @param string|null $mime_type Image MIME type
     * @return string Response text
     * @throws Exception If call fails
     */
    private function call_claude_provider($provider, $prompt, $image_data = null, $mime_type = null)
    {
        // Get API key using reflection
        $reflection = new ReflectionClass($provider);
        $method = $reflection->getMethod('get_api_key');
        $method->setAccessible(true);
        $api_key = $method->invoke($provider);

        if (empty($api_key)) {
            throw new Exception(__('Claude API key not configured', 'llm-seo-generator'));
        }

        // Get configuration
        $model_method = $reflection->getMethod('get_model');
        $model_method->setAccessible(true);
        $model = $model_method->invoke($provider);

        $max_tokens_method = $reflection->getMethod('get_max_tokens');
        $max_tokens_method->setAccessible(true);
        $max_tokens = $max_tokens_method->invoke($provider);

        $temp_method = $reflection->getMethod('get_temperature');
        $temp_method->setAccessible(true);
        $temperature = $temp_method->invoke($provider);

        // Build content array with image support
        $content = array();

        // Add image if provided (Claude vision format)
        if ($image_data && $mime_type) {
            $content[] = array(
                'type' => 'image',
                'source' => array(
                    'type' => 'base64',
                    'media_type' => $mime_type,
                    'data' => $image_data
                )
            );
            error_log('LLM SEO Generator: Sending image to Claude vision API');
        }

        // Add text prompt
        $content[] = array(
            'type' => 'text',
            'text' => $prompt
        );

        // Make API request
        $headers = array(
            'Content-Type' => 'application/json',
            'x-api-key' => $api_key,
            'anthropic-version' => '2023-06-01'
        );

        $body = array(
            'model' => $model,
            'max_tokens' => $max_tokens,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $content
                )
            )
        );

        if ($temperature !== 0.7) {
            $body['temperature'] = $temperature;
        }

        $response = wp_remote_post('https://api.anthropic.com/v1/messages', array(
            'headers' => $headers,
            'body' => json_encode($body),
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            throw new Exception($response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            $response_body = wp_remote_retrieve_body($response);
            $error_data = json_decode($response_body, true);
            $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';
            throw new Exception('Claude API error: ' . $error_message);
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!isset($data['content'][0]['text'])) {
            throw new Exception(__('Invalid response format from Claude', 'llm-seo-generator'));
        }

        return $data['content'][0]['text'];
    }

    /**
     * Call Ollama provider
     *
     * @param object $provider Provider instance
     * @param string $prompt Prompt text
     * @param string|null $image_data Base64 encoded image data
     * @return string Response text
     * @throws Exception If call fails
     */
    private function call_ollama_provider($provider, $prompt, $image_data = null)
    {
        // Get endpoint and model using reflection
        $reflection = new ReflectionClass($provider);

        $endpoint_method = $reflection->getMethod('get_endpoint');
        $endpoint_method->setAccessible(true);
        $endpoint = $endpoint_method->invoke($provider);

        $model_method = $reflection->getMethod('get_model');
        $model_method->setAccessible(true);
        $model = $model_method->invoke($provider);

        $temp_method = $reflection->getMethod('get_temperature');
        $temp_method->setAccessible(true);
        $temperature = $temp_method->invoke($provider);

        // Make API request to Ollama
        $body = array(
            'model' => $model,
            'prompt' => $prompt,
            'stream' => false,
            'options' => array(
                'temperature' => $temperature
            )
        );

        // Add images array for vision support (Ollama format)
        if ($image_data) {
            $body['images'] = array($image_data);
            error_log('LLM SEO Generator: Sending image to Ollama vision model');
        }

        $response = wp_remote_post($endpoint . '/api/generate', array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode($body),
            'timeout' => 60
        ));

        if (is_wp_error($response)) {
            throw new Exception($response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            throw new Exception('Ollama API error: HTTP ' . $response_code);
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!isset($data['response'])) {
            throw new Exception(__('Invalid response format from Ollama', 'llm-seo-generator'));
        }

        return $data['response'];
    }

    /**
     * Call OpenAI provider
     *
     * @param object $provider Provider instance
     * @param string $prompt Prompt text
     * @param string|null $image_data Base64 encoded image data
     * @param string|null $mime_type Image MIME type
     * @return string Response text
     * @throws Exception If call fails
     */
    private function call_openai_provider($provider, $prompt, $image_data = null, $mime_type = null)
    {
        // Get API key using reflection
        $reflection = new ReflectionClass($provider);

        $method = $reflection->getMethod('get_api_key');
        $method->setAccessible(true);
        $api_key = $method->invoke($provider);

        if (empty($api_key)) {
            throw new Exception(__('OpenAI API key not configured', 'llm-seo-generator'));
        }

        $model_method = $reflection->getMethod('get_model');
        $model_method->setAccessible(true);
        $model = $model_method->invoke($provider);

        $max_tokens_method = $reflection->getMethod('get_max_tokens');
        $max_tokens_method->setAccessible(true);
        $max_tokens = $max_tokens_method->invoke($provider);

        $temp_method = $reflection->getMethod('get_temperature');
        $temp_method->setAccessible(true);
        $temperature = $temp_method->invoke($provider);

        // Build content for message
        $content = array();

        // Add image if provided (OpenAI vision format)
        if ($image_data && $mime_type) {
            $content[] = array(
                'type' => 'image_url',
                'image_url' => array(
                    'url' => 'data:' . $mime_type . ';base64,' . $image_data
                )
            );
            error_log('LLM SEO Generator: Sending image to OpenAI vision API');
        }

        // Add text prompt
        $content[] = array(
            'type' => 'text',
            'text' => $prompt
        );

        // Make API request to OpenAI
        $headers = array(
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $api_key
        );

        $body = array(
            'model' => $model,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $content
                )
            ),
            'max_tokens' => $max_tokens,
            'temperature' => $temperature
        );

        $response = wp_remote_post('https://api.openai.com/v1/chat/completions', array(
            'headers' => $headers,
            'body' => json_encode($body),
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            throw new Exception($response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            $response_body = wp_remote_retrieve_body($response);
            $error_data = json_decode($response_body, true);
            $error_message = isset($error_data['error']['message']) ? $error_data['error']['message'] : 'Unknown API error';
            throw new Exception('OpenAI API error: ' . $error_message);
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!isset($data['choices'][0]['message']['content'])) {
            throw new Exception(__('Invalid response format from OpenAI', 'llm-seo-generator'));
        }

        return $data['choices'][0]['message']['content'];
    }

    /**
     * Parse media metadata response from LLM
     *
     * @param string $response Raw LLM response
     * @param array $fields Expected fields
     * @return array Parsed metadata
     * @throws Exception If parsing fails
     */
    private function parse_media_response($response, $fields)
    {
        // Strip common markdown code fences (```json ... ```).
        $cleaned = trim($response);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
        $cleaned = preg_replace('/\s*```\s*$/', '', $cleaned);

        // Try to extract the outermost balanced JSON object from the response.
        $json_str = $this->extract_json_object($cleaned);
        if ($json_str === null) {
            $json_str = $cleaned;
        }

        $metadata = json_decode($json_str, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($metadata)) {
            throw new Exception(__('Could not parse metadata from LLM response', 'llm-seo-generator'));
        }

        // Collect whatever fields the LLM actually returned. Missing fields are skipped,
        // not fatal — a partial save is better than losing everything.
        $result = array();
        foreach ($fields as $field) {
            if (isset($metadata[$field]) && is_string($metadata[$field]) && $metadata[$field] !== '') {
                $result[$field] = sanitize_text_field($metadata[$field]);
            }
        }

        if (empty($result)) {
            throw new Exception(__('LLM response did not contain any of the requested fields', 'llm-seo-generator'));
        }

        return $result;
    }

    /**
     * Extract the first balanced JSON object from a string.
     *
     * Handles nested braces and quoted strings (including escaped quotes).
     *
     * @param string $text Source text.
     * @return string|null The JSON substring, or null if no object was found.
     */
    private function extract_json_object($text)
    {
        $len = strlen($text);
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }

        $depth = 0;
        $in_string = false;
        $escape = false;

        for ($i = $start; $i < $len; $i++) {
            $ch = $text[$i];

            if ($in_string) {
                if ($escape) {
                    $escape = false;
                } elseif ($ch === '\\') {
                    $escape = true;
                } elseif ($ch === '"') {
                    $in_string = false;
                }
                continue;
            }

            if ($ch === '"') {
                $in_string = true;
            } elseif ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }

    /**
     * Get site context for prompts
     *
     * @return array Site context data
     */
    private function get_site_context()
    {
        return array(
            'business_type' => get_option('llm_seo_business_type', ''),
            'location' => get_option('llm_seo_location', ''),
            'target_audience' => get_option('llm_seo_target_audience', '')
        );
    }

    /**
     * Handle AJAX request to count images for bulk processing
     */
    public function handle_count_images_for_bulk()
    {
        // Security check
        check_ajax_referer('llm_media_generator', 'nonce');

        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'llm-seo-generator')
            ));
        }

        // Get fields (dual purpose: filter criteria AND fields to generate)
        $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? $_POST['fields'] : array();
        $fields = array_map('sanitize_text_field', $fields);

        if (empty($fields)) {
            wp_send_json_error(array(
                'message' => __('No fields specified', 'llm-seo-generator')
            ));
        }

        // Get processing mode (missing or regenerate)
        $mode = isset($_POST['processing_mode']) ? sanitize_text_field($_POST['processing_mode']) : 'missing';

        // Find images based on mode
        if ($mode === 'regenerate') {
            // Regenerate mode: find ALL images regardless of existing metadata
            $attachment_ids = $this->find_all_images();
        } else {
            // Missing mode (default): find only images missing the specified fields
            $attachment_ids = $this->find_images_missing_fields($fields);
        }

        // Per-field breakdown of what's missing within the found set
        $breakdown = $this->count_missing_per_field($attachment_ids, $fields);

        wp_send_json_success(array(
            'count' => count($attachment_ids),
            'attachment_ids' => $attachment_ids,
            'fields' => $fields,
            'mode' => $mode,
            'breakdown' => $breakdown,
        ));
    }

    /**
     * Count how many attachments in the given set are missing each selected field.
     *
     * @param array $attachment_ids Attachment IDs to inspect.
     * @param array $fields         Fields selected by the user.
     * @return array Map of field => count of images missing that field.
     */
    private function count_missing_per_field($attachment_ids, $fields)
    {
        $breakdown = array();
        foreach ($fields as $field) {
            $breakdown[$field] = 0;
        }

        foreach ($attachment_ids as $attachment_id) {
            $attachment = get_post($attachment_id);
            if (!$attachment) {
                continue;
            }

            foreach ($fields as $field) {
                switch ($field) {
                    case 'title':
                        // Titles are auto-populated by WordPress, so treat as always "to be regenerated".
                        $breakdown[$field]++;
                        break;
                    case 'alt_text':
                        if (empty(get_post_meta($attachment_id, '_wp_attachment_image_alt', true))) {
                            $breakdown[$field]++;
                        }
                        break;
                    case 'caption':
                        if (empty($attachment->post_excerpt)) {
                            $breakdown[$field]++;
                        }
                        break;
                    case 'description':
                        if (empty($attachment->post_content)) {
                            $breakdown[$field]++;
                        }
                        break;
                }
            }
        }

        return $breakdown;
    }

    /**
     * Find all images (for regenerate mode)
     *
     * @return array Array of attachment IDs
     */
    private function find_all_images()
    {
        $query_args = array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'posts_per_page' => -1,
            'fields' => 'ids'
        );

        $query = new WP_Query($query_args);
        return $query->posts;
    }

    /**
     * Find images missing specified fields
     *
     * @param array $fields Fields to check (alt_text, caption, description)
     * @return array Array of attachment IDs
     */
    private function find_images_missing_fields($fields)
    {
        // Get all image attachments
        $query_args = array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'posts_per_page' => -1,
            'fields' => 'ids'
        );

        $query = new WP_Query($query_args);
        $all_ids = $query->posts;

        // Title doesn't participate in filtering — WordPress always auto-fills post_title from
        // the filename, so "missing" never applies. Title is a tag-along: if selected, it gets
        // regenerated on every image that gets processed for other reasons.
        $filter_fields = array_values(array_diff($fields, array('title')));

        // If only Title was selected, every image is eligible (the entire library needs new titles).
        if (empty($filter_fields)) {
            return $all_ids;
        }

        // Filter attachments that are missing any of the non-title selected fields
        $filtered_ids = array();

        foreach ($all_ids as $attachment_id) {
            $attachment = get_post($attachment_id);
            $should_include = false;

            foreach ($filter_fields as $field) {
                switch ($field) {
                    case 'alt_text':
                        $alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                        if (empty($alt_text)) {
                            $should_include = true;
                        }
                        break;

                    case 'caption':
                        if (empty($attachment->post_excerpt)) {
                            $should_include = true;
                        }
                        break;

                    case 'description':
                        if (empty($attachment->post_content)) {
                            $should_include = true;
                        }
                        break;
                }
            }

            if ($should_include) {
                $filtered_ids[] = $attachment_id;
            }
        }

        return $filtered_ids;
    }

    /**
     * Handle AJAX request to bulk generate media metadata
     * Processes one batch at a time (10 images)
     * Note: Processing mode only affects which images were found - generation always overwrites
     */
    public function handle_bulk_generate_media()
    {
        // Security check
        check_ajax_referer('llm_media_generator', 'nonce');

        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'llm-seo-generator')
            ));
        }

        // Get batch of attachment IDs
        $attachment_ids = isset($_POST['attachment_ids']) && is_array($_POST['attachment_ids']) ? array_map('intval', $_POST['attachment_ids']) : array();

        if (empty($attachment_ids)) {
            wp_send_json_error(array(
                'message' => __('No attachment IDs provided', 'llm-seo-generator')
            ));
        }

        // Get fields to generate (same fields used for filtering)
        $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? $_POST['fields'] : array();
        $fields = array_map('sanitize_text_field', $fields);

        if (empty($fields)) {
            wp_send_json_error(array(
                'message' => __('No fields specified', 'llm-seo-generator')
            ));
        }

        // Get processing mode (for logging/tracking, doesn't affect generation)
        $mode = isset($_POST['processing_mode']) ? sanitize_text_field($_POST['processing_mode']) : 'missing';

        // Get SEO keywords and custom prompt
        $seo_keywords = isset($_POST['seo_keywords']) ? sanitize_text_field($_POST['seo_keywords']) : '';
        if (empty($seo_keywords)) {
            $seo_keywords = get_option('llm_seo_default_media_keywords', '');
        }

        $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';
        if (empty($custom_prompt)) {
            $custom_prompt = get_option('llm_seo_default_media_prompt', '');
        }

        // Process results
        $results = array(
            'success' => array(),
            'failed' => array(),
            'total_processed' => 0
        );

        // Get active provider first (needed for all processing)
        $active_provider = $this->provider_manager->get_active_provider();
        if (!$active_provider || !$active_provider->is_available()) {
            wp_send_json_error(array(
                'message' => __('No active LLM provider available', 'llm-seo-generator')
            ));
            return;
        }

        $provider_id = $active_provider->get_provider_id();

        // Process each attachment
        foreach ($attachment_ids as $attachment_id) {
            try {
                // Validate attachment
                $validation = $this->media_data_handler->validate_attachment($attachment_id);
                if (is_wp_error($validation)) {
                    $results['failed'][] = array(
                        'id' => $attachment_id,
                        'error' => $validation->get_error_message()
                    );
                    continue;
                }

                // Get attachment context
                $attachment_context = $this->media_data_handler->get_attachment_context($attachment_id);
                if (is_wp_error($attachment_context)) {
                    $results['failed'][] = array(
                        'id' => $attachment_id,
                        'error' => $attachment_context->get_error_message()
                    );
                    continue;
                }

                // Get image file path and prepare for vision API
                $image_data = null;
                $temp_file_cleanup = null;
                $mime_type = get_post_mime_type($attachment_id);
                $file_path = get_attached_file($attachment_id);

                if ($file_path && file_exists($file_path) && is_readable($file_path)) {
                    // Use the provider_id we got earlier

                    // For Ollama, convert PNG/WebP to JPEG for better compatibility
                    if ($provider_id === 'ollama') {
                        $prepared_image = $this->prepare_image_for_ollama($file_path, $mime_type);

                        if (is_wp_error($prepared_image)) {
                            throw new Exception('Image preparation failed: ' . $prepared_image->get_error_message());
                        }

                        $image_data = base64_encode($prepared_image['data']);
                        $temp_file_cleanup = $prepared_image['cleanup'];
                        $mime_type = $prepared_image['mime_type']; // Update to converted MIME type
                    } else {
                        // For other providers (Claude, OpenAI), read image directly
                        $image_contents = @file_get_contents($file_path);

                        if ($image_contents !== false && strlen($image_contents) > 0) {
                            // Verify the image is valid by checking magic bytes
                            $is_valid = $this->validate_image_data($image_contents, $mime_type);

                            if ($is_valid) {
                                // Base64 encode the raw binary data
                                $image_data = base64_encode($image_contents);
                            }
                        }
                    }
                }

                // In "missing" mode, only ask the LLM to generate fields that aren't already populated.
                // Title is always regenerated (WordPress auto-fills titles from filenames).
                $fields_to_generate = $fields;
                if ($mode !== 'regenerate') {
                    $attachment_post = get_post($attachment_id);
                    $fields_to_generate = array_values(array_filter($fields, function ($field) use ($attachment_id, $attachment_post) {
                        switch ($field) {
                            case 'title':
                                return true;
                            case 'alt_text':
                                return empty(get_post_meta($attachment_id, '_wp_attachment_image_alt', true));
                            case 'caption':
                                return !$attachment_post || empty($attachment_post->post_excerpt);
                            case 'description':
                                return !$attachment_post || empty($attachment_post->post_content);
                        }
                        return true;
                    }));
                }

                // If nothing needs generating, skip the LLM call and mark as success.
                if (empty($fields_to_generate)) {
                    if (isset($temp_file_cleanup) && $temp_file_cleanup && file_exists($temp_file_cleanup)) {
                        @unlink($temp_file_cleanup);
                    }
                    $results['success'][] = array(
                        'id' => $attachment_id,
                        'metadata' => array(),
                        'skipped' => true,
                    );
                    $results['total_processed']++;
                    continue;
                }

                // Build prompt
                $prompt = $this->build_media_prompt($attachment_id, $attachment_context, $fields_to_generate, $custom_prompt, $seo_keywords);

                // Generate content using the active provider we got earlier
                $llm_response = $this->call_provider($active_provider, $prompt, $image_data, $mime_type);

                // Parse response
                $metadata = $this->parse_media_response($llm_response, $fields_to_generate);

                // Save metadata
                $save_result = $this->media_data_handler->save_metadata($attachment_id, $metadata);
                if (is_wp_error($save_result)) {
                    throw new Exception($save_result->get_error_message());
                }

                // Clean up temp file if it was created
                if (isset($temp_file_cleanup) && $temp_file_cleanup && file_exists($temp_file_cleanup)) {
                    @unlink($temp_file_cleanup);
                }

                // Add to success results
                $results['success'][] = array(
                    'id' => $attachment_id,
                    'metadata' => $metadata
                );

            } catch (Exception $e) {
                // Clean up temp file on error
                if (isset($temp_file_cleanup) && $temp_file_cleanup && file_exists($temp_file_cleanup)) {
                    @unlink($temp_file_cleanup);
                }

                $results['failed'][] = array(
                    'id' => $attachment_id,
                    'error' => $e->getMessage()
                );
            }

            $results['total_processed']++;
        }

        wp_send_json_success($results);
    }

    /**
     * Handle AJAX request to browse images missing metadata.
     *
     * Returns a paginated list of image attachments filtered by which
     * metadata fields are empty, with thumbnail URLs and status indicators.
     */
    public function handle_browse_missing_images()
    {
        check_ajax_referer('llm_media_generator', 'nonce');

        if (!current_user_can('upload_files')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'llm-seo-generator')));
        }

        $fields = isset($_POST['fields']) && is_array($_POST['fields'])
            ? array_map('sanitize_text_field', $_POST['fields'])
            : array('alt_text');

        $page    = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? min(100, max(1, intval($_POST['per_page']))) : 24;

        // Get all image attachment IDs
        $all_ids = get_posts(array(
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        // Filter to only those missing at least one of the requested fields
        $matching_ids = array();
        foreach ($all_ids as $id) {
            $post = get_post($id);
            if (!$post) {
                continue;
            }
            foreach ($fields as $field) {
                $is_missing = false;
                switch ($field) {
                    case 'alt_text':
                        $is_missing = empty(get_post_meta($id, '_wp_attachment_image_alt', true));
                        break;
                    case 'caption':
                        $is_missing = empty($post->post_excerpt);
                        break;
                    case 'description':
                        $is_missing = empty($post->post_content);
                        break;
                }
                if ($is_missing) {
                    $matching_ids[] = $id;
                    break; // at least one field missing — include this image
                }
            }
        }

        $total   = count($matching_ids);
        $pages   = max(1, ceil($total / $per_page));
        $page    = min($page, $pages);
        $offset  = ($page - 1) * $per_page;
        $page_ids = array_slice($matching_ids, $offset, $per_page);

        // Build image data for the page
        $images = array();
        foreach ($page_ids as $id) {
            $post      = get_post($id);
            $thumb_url = wp_get_attachment_image_url($id, 'thumbnail');
            $full_url  = wp_get_attachment_image_url($id, 'medium');

            $missing = array();
            if (empty(get_post_meta($id, '_wp_attachment_image_alt', true))) {
                $missing[] = 'alt_text';
            }
            if (empty($post->post_excerpt)) {
                $missing[] = 'caption';
            }
            if (empty($post->post_content)) {
                $missing[] = 'description';
            }

            $images[] = array(
                'id'        => $id,
                'title'     => $post->post_title,
                'filename'  => wp_basename(get_attached_file($id)),
                'thumbnail' => $thumb_url ?: '',
                'medium'    => $full_url ?: '',
                'missing'   => $missing,
            );
        }

        wp_send_json_success(array(
            'images'       => $images,
            'total'        => $total,
            'page'         => $page,
            'pages'        => $pages,
            'per_page'     => $per_page,
            'all_ids'      => $matching_ids,
        ));
    }
}
