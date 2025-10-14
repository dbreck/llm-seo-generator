/**
 * LLM SEO Generator - Attachment Details
 *
 * Handles "Generate Metadata" button in WordPress attachment details modal
 */

(function($) {
    'use strict';

    /**
     * Attachment Details Handler
     */
    const AttachmentDetails = {
        /**
         * Initialize
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         * Use event delegation since modal content loads dynamically
         */
        bindEvents: function() {
            $(document).on('click', '#llm-generate-attachment-metadata', this.generateMetadata.bind(this));
        },

        /**
         * Generate metadata for attachment
         */
        generateMetadata: function(e) {
            e.preventDefault();

            const $button = $(e.currentTarget);
            const attachmentId = $button.data('attachment-id');
            const $status = $('#llm-attachment-status');

            // Validate attachment ID
            if (!attachmentId) {
                this.showError($status, 'Invalid attachment ID');
                return;
            }

            // Prepare data for AJAX request
            const data = {
                action: 'llm_generate_media_metadata',
                nonce: llmAttachmentAjax.nonce,
                attachment_id: attachmentId,
                fields: ['alt_text', 'caption', 'description'], // Generate all three fields
                seo_keywords: llmAttachmentAjax.defaultKeywords || '',
                custom_prompt: llmAttachmentAjax.defaultPrompt || ''
            };

            // Show loading state
            $button.prop('disabled', true);
            $status.html('<span class="spinner is-active" style="float: none; margin: 0;"></span> <span style="color: #666;">' + llmAttachmentAjax.strings.generating + '</span>');

            // Make AJAX request
            $.ajax({
                url: llmAttachmentAjax.ajaxurl,
                type: 'POST',
                data: data,
                success: this.handleSuccess.bind(this, $button, $status, attachmentId),
                error: this.handleError.bind(this, $button, $status)
            });
        },

        /**
         * Handle successful metadata generation
         */
        handleSuccess: function($button, $status, attachmentId, response) {
            $button.prop('disabled', false);

            if (response.success && response.data) {
                const metadata = response.data.data || response.data;

                // Update the form fields in the modal
                this.updateFormFields(attachmentId, metadata);

                // Show success message
                this.showSuccess($status, llmAttachmentAjax.strings.success);
            } else {
                this.showError($status, response.data && response.data.message ? response.data.message : llmAttachmentAjax.strings.error);
            }
        },

        /**
         * Handle AJAX error
         */
        handleError: function($button, $status) {
            $button.prop('disabled', false);
            this.showError($status, llmAttachmentAjax.strings.error);
        },

        /**
         * Update form fields in attachment details modal
         */
        updateFormFields: function(attachmentId, metadata) {
            // Update alt text field
            if (metadata.alt_text) {
                const $altField = $('#attachments-' + attachmentId + '-alt, input[name="attachments[' + attachmentId + '][image_alt]"]');
                $altField.val(metadata.alt_text);

                // Also update the media modal's alt text field if it exists
                $('.attachment-details .setting[data-setting="alt"] textarea, .attachment-details .setting[data-setting="alt"] input').val(metadata.alt_text).trigger('change');
            }

            // Update caption field
            if (metadata.caption) {
                const $captionField = $('#attachments-' + attachmentId + '-post_excerpt, textarea[name="attachments[' + attachmentId + '][post_excerpt]"]');
                $captionField.val(metadata.caption);

                // Also update the media modal's caption field
                $('.attachment-details .setting[data-setting="caption"] textarea').val(metadata.caption).trigger('change');
            }

            // Update description field
            if (metadata.description) {
                const $descField = $('#attachments-' + attachmentId + '-post_content, textarea[name="attachments[' + attachmentId + '][post_content]"]');
                $descField.val(metadata.description);

                // Also update the media modal's description field
                $('.attachment-details .setting[data-setting="description"] textarea').val(metadata.description).trigger('change');
            }

            // Trigger WordPress's internal update to ensure changes are recognized
            if (wp && wp.media && wp.media.frame) {
                const attachment = wp.media.attachment(attachmentId);
                if (attachment) {
                    if (metadata.alt_text) {
                        attachment.set('alt', metadata.alt_text);
                    }
                    if (metadata.caption) {
                        attachment.set('caption', metadata.caption);
                    }
                    if (metadata.description) {
                        attachment.set('description', metadata.description);
                    }
                    attachment.save();
                }
            }
        },

        /**
         * Show success message
         */
        showSuccess: function($status, message) {
            $status.html('<span class="dashicons dashicons-yes-alt" style="color: #00a32a; margin-top: 3px;"></span> <span style="color: #00a32a;">' + message + '</span>');

            setTimeout(function() {
                $status.fadeOut();
            }, 5000);
        },

        /**
         * Show error message
         */
        showError: function($status, message) {
            $status.html('<span class="dashicons dashicons-warning" style="color: #d63638; margin-top: 3px;"></span> <span style="color: #d63638;">' + message + '</span>');

            setTimeout(function() {
                $status.fadeOut();
            }, 5000);
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        AttachmentDetails.init();
    });

})(jQuery);
