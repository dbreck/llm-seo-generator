/**
 * LLM SEO Generator Admin JavaScript
 */

jQuery(document).ready(function($) {
    
    // Handle SEO generation button click
    $('#llm-seo-generate-btn').on('click', function(e) {
        e.preventDefault();
        
        var $button = $(this);
        var postId = $button.data('post-id');
        var $loading = $('#llm-seo-loading');
        var $results = $('#llm-seo-results');
        
        // Show loading state
        $button.prop('disabled', true);
        $loading.show();
        $results.hide();
        
        // Make AJAX request
        $.ajax({
            url: llmSeoAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'llm_seo_generate',
                post_id: postId,
                nonce: llmSeoAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Show success message and generated data
                    var html = '<div class="notice notice-success"><p>' + response.data.message + '</p></div>';
                    
                    if (response.data.seo_data) {
                        html += '<div class="llm-seo-generated-data">';
                        html += '<h4>Generated SEO Data:</h4>';
                        html += '<p><strong>Focus Keyphrase:</strong> ' + escapeHtml(response.data.seo_data['focus-keyphrase']) + '</p>';
                        html += '<p><strong>Title:</strong> ' + escapeHtml(response.data.seo_data.title) + '</p>';
                        html += '<p><strong>Description:</strong> ' + escapeHtml(response.data.seo_data.description) + '</p>';
                        html += '</div>';
                    }
                    
                    $results.html(html).show();
                    
                    // Refresh the current data display
                    location.reload();
                    
                } else {
                    // Show error message
                    var errorMsg = response.data && response.data.message ? response.data.message : llmSeoAjax.strings.error;
                    $results.html('<div class="notice notice-error"><p>' + errorMsg + '</p></div>').show();
                }
            },
            error: function(xhr, status, error) {
                $results.html('<div class="notice notice-error"><p>' + llmSeoAjax.strings.error + '</p></div>').show();
            },
            complete: function() {
                // Hide loading state
                $button.prop('disabled', false);
                $loading.hide();
            }
        });
    });
    
    // Handle API key test button (if on settings page)
    $('#llm-seo-test-api').on('click', function(e) {
        e.preventDefault();
        
        var $button = $(this);
        var apiKey = $('#llm_seo_claude_api_key').val();
        
        if (!apiKey) {
            alert('Please enter an API key first.');
            return;
        }
        
        $button.prop('disabled', true).text('Testing...');
        
        $.ajax({
            url: llmSeoAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'llm_seo_test_api',
                api_key: apiKey,
                nonce: llmSeoAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    alert('API connection successful!');
                } else {
                    alert('API test failed: ' + (response.data.message || 'Unknown error'));
                }
            },
            error: function() {
                alert('API test failed: Network error');
            },
            complete: function() {
                $button.prop('disabled', false).text('Test API Connection');
            }
        });
    });
    
    // Handle bulk processing (placeholder for future implementation)
    $('#llm-seo-bulk-process').on('click', function(e) {
        e.preventDefault();
        alert('Bulk processing feature coming soon!');
    });
    
    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }
    
});