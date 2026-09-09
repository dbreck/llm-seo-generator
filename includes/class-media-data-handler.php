<?php
/**
 * Media Data Handler Class
 *
 * Handles reading and writing media attachment metadata (alt text, captions, descriptions)
 * Provides context extraction for LLM-based metadata generation
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Media_Data_Handler
{

    /**
     * Meta keys for LLM-generated metadata
     */
    const META_ALT_TEXT = '_llm_alt_text';
    const META_CAPTION = '_llm_caption';
    const META_DESCRIPTION = '_llm_description';
    const META_TITLE = '_llm_title';

    /**
     * Backup meta key for original data
     */
    const BACKUP_META_KEY = '_llm_media_backup';

    /**
     * Validate attachment
     *
     * @param int $attachment_id Attachment ID
     * @return bool|WP_Error True if valid, WP_Error if invalid
     */
    public function validate_attachment($attachment_id)
    {
        // Check if attachment exists
        $attachment = get_post($attachment_id);
        if (!$attachment || $attachment->post_type !== 'attachment') {
            return new WP_Error('invalid_attachment', __('Invalid attachment ID', 'llm-seo-generator'));
        }

        // Check if it's an image
        $mime_type = get_post_mime_type($attachment_id);
        if (!$mime_type || strpos($mime_type, 'image/') !== 0) {
            return new WP_Error('not_image', __('Attachment is not an image', 'llm-seo-generator'));
        }

        return true;
    }

    /**
     * Get attachment data
     *
     * @param int $attachment_id Attachment ID
     * @return array|WP_Error Attachment data or WP_Error
     */
    public function get_attachment_data($attachment_id)
    {
        // Validate attachment
        $validation = $this->validate_attachment($attachment_id);
        if (is_wp_error($validation)) {
            return $validation;
        }

        $attachment = get_post($attachment_id);
        $metadata = wp_get_attachment_metadata($attachment_id);
        $image_src = wp_get_attachment_image_src($attachment_id, 'full');

        // Get current WordPress alt text
        $wp_alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);

        // Get LLM-generated metadata
        $llm_alt_text = get_post_meta($attachment_id, self::META_ALT_TEXT, true);
        $llm_caption = get_post_meta($attachment_id, self::META_CAPTION, true);
        $llm_description = get_post_meta($attachment_id, self::META_DESCRIPTION, true);
        $llm_title = get_post_meta($attachment_id, self::META_TITLE, true);

        // Get file information
        $file_path = get_attached_file($attachment_id);
        $file_size = $file_path && file_exists($file_path) ? filesize($file_path) : 0;

        return array(
            'id' => $attachment_id,
            'filename' => basename($attachment->guid),
            'title' => $attachment->post_title,
            'mime_type' => get_post_mime_type($attachment_id),
            'file_size' => $file_size,
            'file_size_formatted' => size_format($file_size),
            'width' => isset($metadata['width']) ? $metadata['width'] : null,
            'height' => isset($metadata['height']) ? $metadata['height'] : null,
            'url' => $image_src ? $image_src[0] : '',
            'upload_date' => $attachment->post_date,
            'wordpress_data' => array(
                'title' => $attachment->post_title,
                'alt_text' => $wp_alt_text,
                'caption' => $attachment->post_excerpt,
                'description' => $attachment->post_content
            ),
            'llm_generated' => array(
                'title' => $llm_title,
                'alt_text' => $llm_alt_text,
                'caption' => $llm_caption,
                'description' => $llm_description,
                'has_generated_data' => !empty($llm_title) || !empty($llm_alt_text) || !empty($llm_caption) || !empty($llm_description)
            )
        );
    }

    /**
     * Get attachment context for LLM prompt
     *
     * @param int $attachment_id Attachment ID
     * @return string|WP_Error Context string or WP_Error
     */
    public function get_attachment_context($attachment_id)
    {
        // Validate attachment
        $validation = $this->validate_attachment($attachment_id);
        if (is_wp_error($validation)) {
            return $validation;
        }

        $attachment = get_post($attachment_id);
        $data = $this->get_attachment_data($attachment_id);

        if (is_wp_error($data)) {
            return $data;
        }

        $context_parts = array();

        // Add filename context (often descriptive)
        $filename = pathinfo($data['filename'], PATHINFO_FILENAME);
        // Convert filename to readable format (replace dashes/underscores with spaces)
        $readable_filename = str_replace(array('-', '_'), ' ', $filename);
        $context_parts[] = sprintf(__('Filename: %s', 'llm-seo-generator'), $readable_filename);

        // Add image dimensions
        if ($data['width'] && $data['height']) {
            $context_parts[] = sprintf(__('Dimensions: %dx%d pixels', 'llm-seo-generator'), $data['width'], $data['height']);
        }

        // Add existing WordPress alt text if available
        if (!empty($data['wordpress_data']['alt_text'])) {
            $context_parts[] = sprintf(__('Current alt text: %s', 'llm-seo-generator'), $data['wordpress_data']['alt_text']);
        }

        // Add existing caption if available
        if (!empty($data['wordpress_data']['caption'])) {
            $context_parts[] = sprintf(__('Current caption: %s', 'llm-seo-generator'), $data['wordpress_data']['caption']);
        }

        // Add parent post context if attached to a post
        $parent_id = $attachment->post_parent;
        if ($parent_id) {
            $parent_post = get_post($parent_id);
            if ($parent_post) {
                $context_parts[] = sprintf(__('Attached to post: %s', 'llm-seo-generator'), $parent_post->post_title);

                // Add post type context
                $post_type_obj = get_post_type_object($parent_post->post_type);
                if ($post_type_obj) {
                    $context_parts[] = sprintf(__('Post type: %s', 'llm-seo-generator'), $post_type_obj->labels->singular_name);
                }
            }
        }

        // Add upload date
        $upload_date = date_i18n(get_option('date_format'), strtotime($data['upload_date']));
        $context_parts[] = sprintf(__('Uploaded: %s', 'llm-seo-generator'), $upload_date);

        // Build natural language context string
        $context = implode("\n", $context_parts);

        return $context;
    }

    /**
     * Save metadata for attachment
     *
     * @param int $attachment_id Attachment ID
     * @param array $metadata_array Metadata to save (alt_text, caption, description)
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function save_metadata($attachment_id, $metadata_array)
    {
        // Validate attachment
        $validation = $this->validate_attachment($attachment_id);
        if (is_wp_error($validation)) {
            return $validation;
        }

        // Validate metadata array
        if (!is_array($metadata_array)) {
            return new WP_Error('invalid_metadata', __('Metadata must be an array', 'llm-seo-generator'));
        }

        // Backup existing data
        $this->backup_existing_metadata($attachment_id);

        $success = true;

        // Save title
        if (isset($metadata_array['title'])) {
            $title = sanitize_text_field($metadata_array['title']);
            $result = update_post_meta($attachment_id, self::META_TITLE, $title);
            // update_post_meta() returns false when the value is unchanged — that's
            // not a failure. Only flag failure if the value did not actually persist.
            if ($result === false && get_post_meta($attachment_id, self::META_TITLE, true) !== $title) {
                $success = false;
            }

            // Also update WordPress's native title (post_title)
            wp_update_post(array(
                'ID' => $attachment_id,
                'post_title' => $title
            ));
        }

        // Save alt text
        if (isset($metadata_array['alt_text'])) {
            $alt_text = sanitize_text_field($metadata_array['alt_text']);
            $result = update_post_meta($attachment_id, self::META_ALT_TEXT, $alt_text);
            if ($result === false && get_post_meta($attachment_id, self::META_ALT_TEXT, true) !== $alt_text) {
                $success = false;
            }

            // Also update WordPress's native alt text
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);
        }

        // Save caption
        if (isset($metadata_array['caption'])) {
            $caption = sanitize_text_field($metadata_array['caption']);
            $result = update_post_meta($attachment_id, self::META_CAPTION, $caption);
            if ($result === false && get_post_meta($attachment_id, self::META_CAPTION, true) !== $caption) {
                $success = false;
            }

            // Also update post excerpt (WordPress caption field)
            wp_update_post(array(
                'ID' => $attachment_id,
                'post_excerpt' => $caption
            ));
        }

        // Save description
        if (isset($metadata_array['description'])) {
            $description = sanitize_textarea_field($metadata_array['description']);
            $result = update_post_meta($attachment_id, self::META_DESCRIPTION, $description);
            if ($result === false && get_post_meta($attachment_id, self::META_DESCRIPTION, true) !== $description) {
                $success = false;
            }

            // Also update post content (WordPress description field)
            wp_update_post(array(
                'ID' => $attachment_id,
                'post_content' => $description
            ));
        }

        // Record generation timestamp
        update_post_meta($attachment_id, '_llm_media_generated_at', current_time('mysql'));

        if (!$success) {
            return new WP_Error('save_failed', __('Failed to save some metadata fields', 'llm-seo-generator'));
        }

        return true;
    }

    /**
     * Backup existing metadata before making changes
     *
     * @param int $attachment_id Attachment ID
     */
    private function backup_existing_metadata($attachment_id)
    {
        $attachment = get_post($attachment_id);

        if (!$attachment) {
            return;
        }

        $backup_data = array(
            'timestamp' => current_time('mysql'),
            'data' => array(
                'title' => $attachment->post_title,
                'alt_text' => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
                'caption' => $attachment->post_excerpt,
                'description' => $attachment->post_content,
                'llm_title' => get_post_meta($attachment_id, self::META_TITLE, true),
                'llm_alt_text' => get_post_meta($attachment_id, self::META_ALT_TEXT, true),
                'llm_caption' => get_post_meta($attachment_id, self::META_CAPTION, true),
                'llm_description' => get_post_meta($attachment_id, self::META_DESCRIPTION, true)
            )
        );

        update_post_meta($attachment_id, self::BACKUP_META_KEY, $backup_data);
    }

    /**
     * Get backup metadata
     *
     * @param int $attachment_id Attachment ID
     * @return array|null Backup data or null
     */
    public function get_backup_metadata($attachment_id)
    {
        return get_post_meta($attachment_id, self::BACKUP_META_KEY, true);
    }

    /**
     * Restore metadata from backup
     *
     * @param int $attachment_id Attachment ID
     * @return bool|WP_Error Success status
     */
    public function restore_from_backup($attachment_id)
    {
        $backup_data = $this->get_backup_metadata($attachment_id);

        if (!$backup_data || !isset($backup_data['data'])) {
            return new WP_Error('no_backup', __('No backup data found', 'llm-seo-generator'));
        }

        $data = $backup_data['data'];

        // Restore WordPress native fields
        if (isset($data['title'])) {
            wp_update_post(array(
                'ID' => $attachment_id,
                'post_title' => $data['title']
            ));
        }

        if (isset($data['alt_text'])) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $data['alt_text']);
        }

        wp_update_post(array(
            'ID' => $attachment_id,
            'post_excerpt' => $data['caption'] ?? '',
            'post_content' => $data['description'] ?? ''
        ));

        // Restore LLM fields
        if (isset($data['llm_title'])) {
            update_post_meta($attachment_id, self::META_TITLE, $data['llm_title']);
        }
        if (isset($data['llm_alt_text'])) {
            update_post_meta($attachment_id, self::META_ALT_TEXT, $data['llm_alt_text']);
        }
        if (isset($data['llm_caption'])) {
            update_post_meta($attachment_id, self::META_CAPTION, $data['llm_caption']);
        }
        if (isset($data['llm_description'])) {
            update_post_meta($attachment_id, self::META_DESCRIPTION, $data['llm_description']);
        }

        return true;
    }

    /**
     * Check if attachment has LLM-generated metadata
     *
     * @param int $attachment_id Attachment ID
     * @return bool True if has generated metadata
     */
    public function has_generated_metadata($attachment_id)
    {
        $llm_title = get_post_meta($attachment_id, self::META_TITLE, true);
        $llm_alt = get_post_meta($attachment_id, self::META_ALT_TEXT, true);
        $llm_caption = get_post_meta($attachment_id, self::META_CAPTION, true);
        $llm_description = get_post_meta($attachment_id, self::META_DESCRIPTION, true);

        return !empty($llm_title) || !empty($llm_alt) || !empty($llm_caption) || !empty($llm_description);
    }

    /**
     * Get attachments needing metadata
     *
     * @param array $args Query arguments
     * @return array Array of attachment IDs
     */
    public function get_attachments_needing_metadata($args = array())
    {
        $default_args = array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key' => self::META_ALT_TEXT,
                    'compare' => 'NOT EXISTS'
                )
            )
        );

        $args = wp_parse_args($args, $default_args);

        $query = new WP_Query($args);
        return $query->posts;
    }

    /**
     * Get attachments with generated metadata
     *
     * @param array $args Query arguments
     * @return array Array of attachment IDs
     */
    public function get_attachments_with_metadata($args = array())
    {
        $default_args = array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => self::META_ALT_TEXT,
                    'compare' => 'EXISTS'
                ),
                array(
                    'key' => self::META_CAPTION,
                    'compare' => 'EXISTS'
                ),
                array(
                    'key' => self::META_DESCRIPTION,
                    'compare' => 'EXISTS'
                )
            )
        );

        $args = wp_parse_args($args, $default_args);

        $query = new WP_Query($args);
        return $query->posts;
    }

    /**
     * Get media statistics
     *
     * @return array Statistics array
     */
    public function get_media_statistics()
    {
        // Count all image attachments
        $total_images_query = new WP_Query(array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ));
        $total_images = count($total_images_query->posts);

        $images_with_metadata = count($this->get_attachments_with_metadata());
        $images_needing_metadata = count($this->get_attachments_needing_metadata());

        return array(
            'total_images' => $total_images,
            'images_with_metadata' => $images_with_metadata,
            'images_needing_metadata' => $images_needing_metadata,
            'completion_percentage' => $total_images > 0 ? round(($images_with_metadata / $total_images) * 100, 2) : 0
        );
    }

    /**
     * Clear all LLM-generated metadata for an attachment
     *
     * @param int $attachment_id Attachment ID
     * @return bool Success status
     */
    public function clear_generated_metadata($attachment_id)
    {
        delete_post_meta($attachment_id, self::META_TITLE);
        delete_post_meta($attachment_id, self::META_ALT_TEXT);
        delete_post_meta($attachment_id, self::META_CAPTION);
        delete_post_meta($attachment_id, self::META_DESCRIPTION);
        delete_post_meta($attachment_id, '_llm_media_generated_at');

        return true;
    }

    /**
     * Get supported image mime types
     *
     * @return array Supported mime types
     */
    public function get_supported_mime_types()
    {
        return array(
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/svg+xml'
        );
    }
}
