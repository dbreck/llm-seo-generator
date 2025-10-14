<?php
/**
 * SEO Data Handler Class
 * 
 * Handles reading and writing SEO meta data for different SEO plugins
 * Focuses on WPBakery SEO module first, extensible for other plugins
 */

if (!defined('ABSPATH')) {
    exit;
}

class LLM_SEO_Data_Handler {
    
    /**
     * WPBakery SEO meta key
     */
    const WPBAKERY_SEO_META_KEY = '_wpb_post_custom_seo_settings';
    
    /**
     * Backup meta key for original data
     */
    const BACKUP_META_KEY = '_llm_seo_backup';
    
    /**
     * Get SEO data for a post
     * 
     * @param int $post_id Post ID
     * @return array|null SEO data or null if not found
     */
    public function get_seo_data($post_id) {
        // Try WPBakery SEO first
        $wpbakery_data = $this->get_wpbakery_seo_data($post_id);
        if ($wpbakery_data) {
            return $wpbakery_data;
        }
        
        // Could extend to other SEO plugins here
        // $yoast_data = $this->get_yoast_seo_data($post_id);
        // $rankmath_data = $this->get_rankmath_seo_data($post_id);
        
        return null;
    }
    
    /**
     * Get WPBakery SEO data
     * 
     * @param int $post_id Post ID
     * @return array|null SEO data array or null
     */
    private function get_wpbakery_seo_data($post_id) {
        $seo_json = get_post_meta($post_id, self::WPBAKERY_SEO_META_KEY, true);
        
        if (empty($seo_json)) {
            return null;
        }
        
        $seo_data = json_decode($seo_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        
        // Ensure we have the expected structure
        return array(
            'focus-keyphrase' => $seo_data['focus-keyphrase'] ?? '',
            'title' => $seo_data['title'] ?? '',
            'description' => $seo_data['description'] ?? ''
        );
    }
    
    /**
     * Save SEO data for a post
     * 
     * @param int $post_id Post ID
     * @param array $seo_data SEO data to save
     * @return bool Success status
     */
    public function save_seo_data($post_id, $seo_data) {
        // Backup existing data first
        $this->backup_existing_seo_data($post_id);
        
        // Save to WPBakery format (primary target)
        return $this->save_wpbakery_seo_data($post_id, $seo_data);
    }
    
    /**
     * Save WPBakery SEO data
     * 
     * @param int $post_id Post ID
     * @param array $seo_data SEO data
     * @return bool Success status
     */
    private function save_wpbakery_seo_data($post_id, $seo_data) {
        // Ensure we have the required fields
        $wpbakery_data = array(
            'focus-keyphrase' => $seo_data['focus-keyphrase'] ?? $seo_data['focus_keyphrase'] ?? '',
            'title' => $seo_data['title'] ?? '',
            'description' => $seo_data['description'] ?? ''
        );
        
        // Convert to JSON
        $seo_json = json_encode($wpbakery_data);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }
        
        // Save to database
        $result = update_post_meta($post_id, self::WPBAKERY_SEO_META_KEY, $seo_json);
        
        return $result !== false;
    }
    
    /**
     * Backup existing SEO data before making changes
     * 
     * @param int $post_id Post ID
     */
    private function backup_existing_seo_data($post_id) {
        $existing_data = $this->get_seo_data($post_id);
        
        if ($existing_data) {
            $backup_data = array(
                'timestamp' => current_time('mysql'),
                'data' => $existing_data,
                'source' => 'wpbakery'
            );
            
            update_post_meta($post_id, self::BACKUP_META_KEY, $backup_data);
        }
    }
    
    /**
     * Get backup SEO data
     * 
     * @param int $post_id Post ID
     * @return array|null Backup data or null
     */
    public function get_backup_seo_data($post_id) {
        return get_post_meta($post_id, self::BACKUP_META_KEY, true);
    }
    
    /**
     * Restore SEO data from backup
     * 
     * @param int $post_id Post ID
     * @return bool Success status
     */
    public function restore_from_backup($post_id) {
        $backup_data = $this->get_backup_seo_data($post_id);
        
        if (!$backup_data || !isset($backup_data['data'])) {
            return false;
        }
        
        return $this->save_seo_data($post_id, $backup_data['data']);
    }
    
    /**
     * Check if post has SEO data
     * 
     * @param int $post_id Post ID
     * @return bool True if has SEO data
     */
    public function has_seo_data($post_id) {
        return !empty($this->get_seo_data($post_id));
    }
    
    /**
     * Get posts that need SEO data
     * 
     * @param array $args Query arguments
     * @return array Array of post IDs
     */
    public function get_posts_needing_seo($args = array()) {
        $default_args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => self::WPBAKERY_SEO_META_KEY,
                    'compare' => 'NOT EXISTS'
                ),
                array(
                    'key' => self::WPBAKERY_SEO_META_KEY,
                    'value' => '',
                    'compare' => '='
                )
            )
        );
        
        $args = wp_parse_args($args, $default_args);
        
        $query = new WP_Query($args);
        return $query->posts;
    }
    
    /**
     * Get posts with existing SEO data
     * 
     * @param array $args Query arguments
     * @return array Array of post IDs
     */
    public function get_posts_with_seo($args = array()) {
        $default_args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(
                array(
                    'key' => self::WPBAKERY_SEO_META_KEY,
                    'compare' => 'EXISTS'
                ),
                array(
                    'key' => self::WPBAKERY_SEO_META_KEY,
                    'value' => '',
                    'compare' => '!='
                )
            )
        );
        
        $args = wp_parse_args($args, $default_args);
        
        $query = new WP_Query($args);
        return $query->posts;
    }
    
    /**
     * Validate SEO data structure
     * 
     * @param array $seo_data SEO data to validate
     * @return bool|WP_Error True if valid, WP_Error if invalid
     */
    public function validate_seo_data($seo_data) {
        if (!is_array($seo_data)) {
            return new WP_Error('invalid_format', __('SEO data must be an array', 'llm-seo-generator'));
        }
        
        // Check for required fields
        $required_fields = array('focus-keyphrase', 'title', 'description');
        foreach ($required_fields as $field) {
            if (!isset($seo_data[$field])) {
                // Try alternative field names
                $alt_field = str_replace('-', '_', $field);
                if (!isset($seo_data[$alt_field])) {
                    return new WP_Error('missing_field', sprintf(__('Missing required field: %s', 'llm-seo-generator'), $field));
                }
            }
        }
        
        // Validate field lengths
        $title = $seo_data['title'] ?? '';
        $description = $seo_data['description'] ?? '';
        
        if (strlen($title) > 60) {
            return new WP_Error('title_too_long', __('SEO title should be 60 characters or less', 'llm-seo-generator'));
        }
        
        if (strlen($description) > 160) {
            return new WP_Error('description_too_long', __('Meta description should be 160 characters or less', 'llm-seo-generator'));
        }
        
        return true;
    }
    
    /**
     * Get SEO data statistics
     * 
     * @return array Statistics array
     */
    public function get_seo_statistics() {
        $total_posts = wp_count_posts('page')->publish + wp_count_posts('post')->publish;
        $posts_with_seo = count($this->get_posts_with_seo());
        $posts_needing_seo = count($this->get_posts_needing_seo());
        
        return array(
            'total_posts' => $total_posts,
            'posts_with_seo' => $posts_with_seo,
            'posts_needing_seo' => $posts_needing_seo,
            'completion_percentage' => $total_posts > 0 ? round(($posts_with_seo / $total_posts) * 100, 2) : 0
        );
    }
}