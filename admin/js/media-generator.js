/**
 * LLM SEO Generator - Media Generator JavaScript
 *
 * Handles media picker, metadata fetching, and generation UI
 */

(function($) {
    'use strict';

    // State management
    const MediaGenerator = {
        selectedAttachmentId: null,
        mediaFrame: null,
        isGenerating: false,

        /**
         * Initialize
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Image selection buttons
            $('#select-image-btn, #change-image-btn').on('click', this.openMediaPicker.bind(this));

            // Generate button
            $('#generate-metadata-btn').on('click', this.generateMetadata.bind(this));

            // Regenerate button
            $('#regenerate-btn').on('click', this.regenerateMetadata.bind(this));

            // Save button (for now just shows it's been saved)
            $('#save-metadata-btn').on('click', this.saveMetadata.bind(this));

            // Field checkboxes - enable Generate button when at least one is checked
            $('input[name="fields[]"]').on('change', this.validateForm.bind(this));
        },

        /**
         * Open WordPress media picker
         */
        openMediaPicker: function(e) {
            e.preventDefault();

            // Create media frame if it doesn't exist
            if (!this.mediaFrame) {
                this.mediaFrame = wp.media({
                    title: llmSeoAjax.strings.select_image || 'Select Image',
                    button: {
                        text: llmSeoAjax.strings.use_image || 'Use this image'
                    },
                    multiple: false,
                    library: {
                        type: 'image'
                    }
                });

                // When an image is selected
                this.mediaFrame.on('select', this.onImageSelected.bind(this));
            }

            // Open the media frame
            this.mediaFrame.open();
        },

        /**
         * Handle image selection from media picker
         */
        onImageSelected: function() {
            const attachment = this.mediaFrame.state().get('selection').first().toJSON();
            this.selectedAttachmentId = attachment.id;

            // Fetch full attachment data via AJAX
            this.fetchAttachmentData(attachment.id);
        },

        /**
         * Fetch attachment data via AJAX
         */
        fetchAttachmentData: function(attachmentId) {
            const self = this;

            $.ajax({
                url: llmSeoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'llm_get_attachment_data',
                    nonce: llmSeoAjax.media_nonce,
                    attachment_id: attachmentId
                },
                beforeSend: function() {
                    self.showLoading();
                },
                success: function(response) {
                    if (response.success && response.data.data) {
                        self.displayAttachmentData(response.data.data);
                    } else {
                        self.showError(response.data.message || llmSeoAjax.strings.error);
                    }
                },
                error: function() {
                    self.showError(llmSeoAjax.strings.error);
                }
            });
        },

        /**
         * Display attachment data in UI
         */
        displayAttachmentData: function(data) {
            // Hide empty state, show loaded state
            $('#preview-empty').hide();
            $('#preview-loaded').show();

            // Update image preview
            $('#preview-image').attr('src', data.url).attr('alt', data.title);
            $('#preview-dimensions').text(data.width + ' × ' + data.height + ' px');
            $('#preview-size').text(data.file_size_formatted);

            // Show metadata box
            $('#current-metadata-box').show();

            // Update metadata fields
            $('#meta-filename').text(data.filename);

            // Title
            if (data.wordpress_data.title) {
                $('#meta-title').text(data.wordpress_data.title).removeClass('meta-empty');
            } else {
                $('#meta-title').text('[Empty]').addClass('meta-empty');
            }

            // Alt text
            if (data.wordpress_data.alt_text) {
                $('#meta-alt-text').text(data.wordpress_data.alt_text).removeClass('meta-empty');
            } else {
                $('#meta-alt-text').text('[Empty - needs generation]').addClass('meta-empty');
            }

            // Caption
            if (data.wordpress_data.caption) {
                $('#meta-caption').text(data.wordpress_data.caption).removeClass('meta-empty');
            } else {
                $('#meta-caption').text('[Empty]').addClass('meta-empty');
            }

            // Description
            if (data.wordpress_data.description) {
                $('#meta-description').text(data.wordpress_data.description).removeClass('meta-empty');
            } else {
                $('#meta-description').text('[Empty]').addClass('meta-empty');
            }

            // Show generation settings section
            $('#generation-settings-section').slideDown();

            // Enable generate button
            this.validateForm();

            // Hide results section
            $('#results-section').hide();
        },

        /**
         * Show loading state
         */
        showLoading: function() {
            $('#generate-status').html('<span class="spinner is-active"></span>').show();
        },

        /**
         * Show error message
         */
        showError: function(message) {
            $('#generate-status')
                .html('<span class="error">' + message + '</span>')
                .show();

            setTimeout(function() {
                $('#generate-status').fadeOut();
            }, 5000);
        },

        /**
         * Validate form and enable/disable Generate button
         */
        validateForm: function() {
            const hasImage = this.selectedAttachmentId !== null;
            const hasFieldSelected = $('input[name="fields[]"]:checked').length > 0;

            $('#generate-metadata-btn').prop('disabled', !(hasImage && hasFieldSelected));
        },

        /**
         * Generate metadata via AJAX
         */
        generateMetadata: function(e) {
            e.preventDefault();

            if (this.isGenerating) {
                return;
            }

            const self = this;
            const fields = [];
            $('input[name="fields[]"]:checked').each(function() {
                fields.push($(this).val());
            });

            const seoKeywords = $('#seo-keywords').val().trim();
            const customPrompt = $('#custom-prompt').val().trim();

            this.isGenerating = true;

            $.ajax({
                url: llmSeoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'llm_generate_media_metadata',
                    nonce: llmSeoAjax.media_nonce,
                    attachment_id: self.selectedAttachmentId,
                    fields: fields,
                    seo_keywords: seoKeywords,
                    custom_prompt: customPrompt
                },
                beforeSend: function() {
                    $('#generate-metadata-btn').prop('disabled', true);
                    $('#generate-status')
                        .html('<span class="spinner is-active"></span> ' +
                            (llmSeoAjax.strings.generating_media || 'Generating...'))
                        .show();
                },
                success: function(response) {
                    if (response.success && response.data) {
                        self.displayResults(response.data);
                        // Clear status message on success
                        $('#generate-status').fadeOut();
                    } else {
                        self.showError(response.data.message || llmSeoAjax.strings.error);
                        $('#generate-metadata-btn').prop('disabled', false);
                    }
                },
                error: function() {
                    self.showError(llmSeoAjax.strings.error);
                    $('#generate-metadata-btn').prop('disabled', false);
                },
                complete: function() {
                    self.isGenerating = false;
                    // Don't hide status here - let showError() handle error message timing
                }
            });
        },

        /**
         * Display generated results
         */
        displayResults: function(data) {
            // Update status message
            const generationTime = data.generation_time || data.data.generation_time;
            $('#status-message').text(llmSeoAjax.strings.media_success || 'Generated successfully');
            $('#generation-time').text('(' + generationTime + 's)');

            // Build results HTML
            const resultsHtml = this.buildResultsHTML(data);
            $('#generated-fields').html(resultsHtml);

            // Show results section
            $('#results-section').slideDown();

            // Re-enable generate button
            $('#generate-metadata-btn').prop('disabled', false);

            // Scroll to results
            $('html, body').animate({
                scrollTop: $('#results-section').offset().top - 100
            }, 500);
        },

        /**
         * Build HTML for results
         */
        buildResultsHTML: function(data) {
            let html = '';
            const metadata = data.data || data;

            const fieldLabels = {
                title: 'Title',
                alt_text: 'Alt Text',
                caption: 'Caption',
                description: 'Description'
            };

            // Display each generated field
            const fields = metadata.fields_generated || Object.keys(metadata).filter(k =>
                ['title', 'alt_text', 'caption', 'description'].includes(k)
            );

            fields.forEach(function(field) {
                if (metadata[field]) {
                    const label = fieldLabels[field] || field;
                    const value = metadata[field];
                    const length = value.length;

                    html += '<div class="llm-generated-field">';
                    html += '<h4>' + label + ' <span class="char-count">(' + length + ' characters)</span></h4>';
                    html += '<div class="llm-generated-value">' + self.escapeHtml(value) + '</div>';
                    html += '</div>';
                }
            });

            return html;
        },

        /**
         * Regenerate metadata (calls generate again)
         */
        regenerateMetadata: function(e) {
            e.preventDefault();
            $('#results-section').slideUp();
            this.generateMetadata(e);
        },

        /**
         * Save metadata (placeholder - actual saving happens on generate)
         */
        saveMetadata: function(e) {
            e.preventDefault();

            // Show success message
            const message = '<span class="dashicons dashicons-yes-alt"></span> ' +
                (llmSeoAjax.strings.metadata_saved || 'Metadata saved to image!');

            $('#generation-status')
                .html(message)
                .addClass('success')
                .show();

            // Optionally refresh attachment data to show saved values
            this.fetchAttachmentData(this.selectedAttachmentId);

            setTimeout(function() {
                $('#generation-status').removeClass('success').fadeOut();
            }, 3000);
        },

        /**
         * Escape HTML for safe display
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    // Use self-reference for escapeHtml
    const self = MediaGenerator;

    // Bulk processing state management
    const BulkProcessor = {
        attachmentIds: [],
        selectedImageIds: [],
        selectedImages: [],
        currentIndex: 0,
        batchSize: 10,
        isProcessing: false,
        isPaused: false,
        mediaFrame: null,
        stats: {
            processed: 0,
            success: 0,
            failed: 0,
            total: 0
        },

        /**
         * Initialize bulk processor
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Selection method switching
            $('input[name="selection_method"]').on('change', this.switchSelectionMethod.bind(this));

            // Filter mode
            $('#find-images-btn').on('click', this.findImages.bind(this));

            // Manual mode
            $('#select-images-btn').on('click', this.openManualSelection.bind(this));
            $('#clear-selection-btn').on('click', this.clearManualSelection.bind(this));

            // Processing controls
            $('#bulk-start-btn').on('click', this.startProcessing.bind(this));
            $('#bulk-pause-btn').on('click', this.pauseProcessing.bind(this));
            $('#bulk-resume-btn').on('click', this.resumeProcessing.bind(this));
            $('#bulk-stop-btn').on('click', this.stopProcessing.bind(this));
        },

        /**
         * Switch between filter and manual selection methods
         */
        switchSelectionMethod: function(e) {
            const method = $(e.target).val();

            // Update tab styling
            $('.llm-method-tab').removeClass('llm-method-tab-active');
            $(e.target).closest('.llm-method-tab').addClass('llm-method-tab-active');

            if (method === 'manual') {
                $('#filter-selection-section').hide();
                $('#manual-selection-section').show();

                // Hide find images button, show selection button or count
                $('#find-images-btn').closest('.llm-bulk-actions').hide();

                // If we have manual selections, show the progress section
                if (this.selectedImageIds.length > 0) {
                    this.showManualSelectionCount();
                }
            } else {
                $('#filter-selection-section').show();
                $('#manual-selection-section').hide();
                $('#find-images-btn').closest('.llm-bulk-actions').show();
                $('#bulk-progress-section').hide();
            }
        },

        /**
         * Open manual image selection (WordPress media library)
         */
        openManualSelection: function(e) {
            e.preventDefault();

            const self = this;

            // Create media frame if it doesn't exist
            if (!this.mediaFrame) {
                this.mediaFrame = wp.media({
                    title: 'Select Images to Process',
                    button: {
                        text: 'Select Images'
                    },
                    multiple: true,
                    library: {
                        type: 'image'
                    }
                });

                // When images are selected
                this.mediaFrame.on('select', function() {
                    const selection = self.mediaFrame.state().get('selection');
                    self.selectedImages = selection.toJSON();
                    self.selectedImageIds = self.selectedImages.map(function(img) {
                        return parseInt(img.id, 10);
                    });

                    self.displayManualSelection();
                });
            }

            // Open the media frame
            this.mediaFrame.open();
        },

        /**
         * Display manually selected images
         */
        displayManualSelection: function() {
            const count = this.selectedImageIds.length;

            if (count === 0) {
                $('#manual-selection-display').hide();
                return;
            }

            // Show display section
            $('#manual-selection-display').show();

            // Update count
            $('#manual-image-count').text(count);

            // Display thumbnails (max 10)
            const maxDisplay = 10;
            const thumbnailsHtml = [];

            for (let i = 0; i < Math.min(count, maxDisplay); i++) {
                const image = this.selectedImages[i];
                const thumbnailUrl = image.sizes && image.sizes.thumbnail
                    ? image.sizes.thumbnail.url
                    : image.url;

                thumbnailsHtml.push(
                    '<div class="llm-thumbnail">' +
                    '<img src="' + thumbnailUrl + '" alt="' + (image.alt || image.title || '') + '">' +
                    '</div>'
                );
            }

            $('#manual-thumbnails-grid').html(thumbnailsHtml.join(''));

            // Show "and X more" if needed
            if (count > maxDisplay) {
                const moreCount = count - maxDisplay;
                $('#manual-more-number').text(moreCount);
                $('#manual-more-count').show();
            } else {
                $('#manual-more-count').hide();
            }

            // Show count in found-count area
            this.showManualSelectionCount();
        },

        /**
         * Show manual selection count in the UI
         */
        showManualSelectionCount: function() {
            const count = this.selectedImageIds.length;
            $('#found-count').html('<strong>' + count + ' images selected</strong>').css('color', '#00a32a').show();

            // Show progress section
            $('#bulk-progress-section').slideDown();
            $('#bulk-total-count').text(count);

            // Set up for processing
            this.attachmentIds = this.selectedImageIds;
            this.stats.total = count;
            this.resetProgress();
        },

        /**
         * Clear manual selection
         */
        clearManualSelection: function(e) {
            e.preventDefault();

            this.selectedImageIds = [];
            this.selectedImages = [];
            this.attachmentIds = [];

            $('#manual-selection-display').hide();
            $('#found-count').text('').hide();
            $('#bulk-progress-section').hide();
        },

        /**
         * Find images based on selected fields and processing mode
         */
        findImages: function(e) {
            e.preventDefault();

            const self = this;
            const fields = [];

            $('input[name="bulk_fields[]"]:checked').each(function() {
                fields.push($(this).val());
            });

            if (fields.length === 0) {
                alert('Please select at least one field to process');
                return;
            }

            // Get processing mode
            const mode = $('input[name="processing_mode"]:checked').val();

            $.ajax({
                url: llmSeoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'llm_count_images_for_bulk',
                    nonce: llmSeoAjax.media_nonce,
                    fields: fields,
                    processing_mode: mode
                },
                beforeSend: function() {
                    const searchText = mode === 'regenerate' ? 'Finding all images...' : 'Finding images missing metadata...';
                    $('#find-images-btn').prop('disabled', true).text(searchText);
                    $('#found-count').text('');
                },
                success: function(response) {
                    if (response.success && response.data) {
                        const count = response.data.count;
                        const breakdown = response.data.breakdown || {};
                        self.attachmentIds = response.data.attachment_ids;
                        self.stats.total = count;

                        if (count > 0) {
                            const fieldLabels = {
                                title: 'Title',
                                alt_text: 'Alt Text',
                                caption: 'Caption',
                                description: 'Description'
                            };
                            const parts = [];
                            let titleSelected = false;
                            Object.keys(breakdown).forEach(function(field) {
                                if (field === 'title') {
                                    titleSelected = true;
                                    return;
                                }
                                const label = fieldLabels[field] || field;
                                parts.push(breakdown[field] + ' missing ' + label);
                            });
                            if (titleSelected) {
                                parts.push('Title will be regenerated on all');
                            }
                            let html = '<strong>' + count + ' images found</strong>';
                            html += ' — all will be updated';
                            if (parts.length > 0) {
                                html += ' <span style="color:#555; font-weight:normal;">(' + parts.join(', ') + ')</span>';
                            }
                            $('#found-count').html(html).css('color', '#00a32a');
                            $('#bulk-progress-section').slideDown();
                            $('#bulk-total-count').text(count);
                            self.resetProgress();
                        } else {
                            $('#found-count').html('<em>No images found matching filters</em>').css('color', '#666');
                            $('#bulk-progress-section').slideUp();
                        }
                    } else {
                        alert(response.data.message || 'Error finding images');
                    }
                },
                error: function() {
                    alert('Error communicating with server');
                },
                complete: function() {
                    $('#find-images-btn').prop('disabled', false).text('Find Images');
                }
            });
        },

        /**
         * Start bulk processing
         */
        startProcessing: function(e) {
            e.preventDefault();

            // Validate that we have images to process
            if (this.attachmentIds.length === 0) {
                alert('Please find images first using the "Find Images" button');
                return;
            }

            this.isProcessing = true;
            this.isPaused = false;
            this.currentIndex = 0;

            // Show/hide buttons
            $('#bulk-start-btn').hide();
            $('#bulk-pause-btn').show();
            $('#bulk-stop-btn').show();

            this.processBatch();
        },

        /**
         * Process one batch of images
         */
        processBatch: function() {
            if (!this.isProcessing || this.isPaused) {
                return;
            }

            if (this.currentIndex >= this.attachmentIds.length) {
                this.completeProcessing();
                return;
            }

            const self = this;
            const batchIds = this.attachmentIds.slice(this.currentIndex, this.currentIndex + this.batchSize);
            const fields = [];

            // Get fields based on selection method
            const selectionMethod = $('input[name="selection_method"]:checked').val();
            const fieldSelector = selectionMethod === 'manual' ? 'input[name="manual_fields[]"]:checked' : 'input[name="bulk_fields[]"]:checked';

            $(fieldSelector).each(function() {
                fields.push($(this).val());
            });

            const seoKeywords = $('#bulk-seo-keywords').val().trim();
            const customPrompt = $('#bulk-custom-prompt').val().trim();
            const mode = $('input[name="processing_mode"]:checked').val();

            $.ajax({
                url: llmSeoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'llm_bulk_generate_media',
                    nonce: llmSeoAjax.media_nonce,
                    attachment_ids: batchIds,
                    fields: fields,
                    seo_keywords: seoKeywords,
                    custom_prompt: customPrompt,
                    processing_mode: mode
                },
                success: function(response) {
                    if (response.success && response.data) {
                        const results = response.data;

                        // Update stats
                        self.stats.success += results.success.length;
                        self.stats.failed += results.failed.length;
                        self.stats.processed += results.total_processed;

                        self.updateProgress();

                        // Move to next batch
                        self.currentIndex += self.batchSize;

                        // Continue processing after delay
                        if (self.isProcessing && !self.isPaused) {
                            setTimeout(function() {
                                self.processBatch();
                            }, 1000); // 1 second delay between batches
                        }
                    } else {
                        self.showError(response.data.message || 'Error processing batch');
                        self.pauseProcessing();
                    }
                },
                error: function() {
                    self.showError('Error communicating with server');
                    self.pauseProcessing();
                }
            });
        },

        /**
         * Pause processing
         */
        pauseProcessing: function(e) {
            if (e) e.preventDefault();

            this.isPaused = true;
            $('#bulk-pause-btn').hide();
            $('#bulk-resume-btn').show();
            this.showStatus('Processing paused', 'warning');
        },

        /**
         * Resume processing
         */
        resumeProcessing: function(e) {
            e.preventDefault();

            this.isPaused = false;
            $('#bulk-resume-btn').hide();
            $('#bulk-pause-btn').show();
            this.showStatus('Processing resumed...', 'info');
            this.processBatch();
        },

        /**
         * Stop processing
         */
        stopProcessing: function(e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to stop processing? Progress will be lost.')) {
                return;
            }

            this.isProcessing = false;
            this.isPaused = false;

            // Reset buttons
            $('#bulk-pause-btn').hide();
            $('#bulk-resume-btn').hide();
            $('#bulk-stop-btn').hide();
            $('#bulk-start-btn').show();

            this.showStatus('Processing stopped by user', 'error');
        },

        /**
         * Complete processing
         */
        completeProcessing: function() {
            this.isProcessing = false;
            this.isPaused = false;

            // Reset buttons
            $('#bulk-pause-btn').hide();
            $('#bulk-resume-btn').hide();
            $('#bulk-stop-btn').hide();
            $('#bulk-start-btn').show();

            const message = 'Processing complete! ' +
                           this.stats.success + ' successful, ' +
                           this.stats.failed + ' failed';

            this.showStatus(message, 'success');
        },

        /**
         * Update progress display
         */
        updateProgress: function() {
            const percent = Math.round((this.stats.processed / this.stats.total) * 100);

            $('#bulk-progress-fill').css('width', percent + '%');
            $('#bulk-progress-text').text(percent + '%');
            $('#bulk-processed-count').text(this.stats.processed);
            $('#bulk-success-count').text(this.stats.success);
            $('#bulk-failed-count').text(this.stats.failed);

            this.showStatus('Processing... (' + this.stats.processed + ' of ' + this.stats.total + ')', 'info');
        },

        /**
         * Reset progress
         */
        resetProgress: function() {
            this.stats = {
                processed: 0,
                success: 0,
                failed: 0,
                total: this.stats.total
            };

            $('#bulk-progress-fill').css('width', '0%');
            $('#bulk-progress-text').text('0%');
            $('#bulk-processed-count').text('0');
            $('#bulk-success-count').text('0');
            $('#bulk-failed-count').text('0');
            $('#bulk-status-message').text('');
        },

        /**
         * Show status message
         */
        showStatus: function(message, type) {
            const $status = $('#bulk-status-message');
            $status.removeClass('success warning error info');

            if (type) {
                $status.addClass(type);
            }

            $status.text(message).show();
        },

        /**
         * Show error message
         */
        showError: function(message) {
            this.showStatus(message, 'error');
        }
    };

    // ──────────────────────────────────────────────
    // Image Browser — browse images missing metadata
    // ──────────────────────────────────────────────
    const ImageBrowser = {

        // Separate state for single vs bulk browsers
        browsers: {
            single: { page: 1, allIds: [], selectedId: null },
            bulk:   { page: 1, allIds: [], selectedIds: [] }
        },

        init: function() {
            // Single image browser
            $('#single-browse-btn').on('click', function() { ImageBrowser.browse('single'); });

            // Bulk image browser
            $('#bulk-browse-btn').on('click', function() { ImageBrowser.browse('bulk'); });

            // Bulk selection actions
            $('#bulk-browser-select-all').on('click', this.selectAllOnPage.bind(this));
            $('#bulk-browser-select-none').on('click', this.deselectAll.bind(this));
            $('#bulk-browser-use-selected').on('click', this.useSelectedForBulk.bind(this));
        },

        /**
         * Fetch and display images missing metadata
         */
        browse: function(mode, page) {
            var state = this.browsers[mode];
            page = page || 1;
            state.page = page;

            var fields = [];
            var fieldSelector = mode === 'single'
                ? 'input[name="browse_single_fields[]"]:checked'
                : 'input[name="browse_bulk_fields[]"]:checked';

            $(fieldSelector).each(function() { fields.push($(this).val()); });

            if (fields.length === 0) {
                alert('Please select at least one metadata field to filter by.');
                return;
            }

            var prefix = mode === 'single' ? 'single' : 'bulk';
            var self = this;

            $.ajax({
                url: llmSeoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'llm_browse_missing_images',
                    nonce: llmSeoAjax.media_nonce,
                    fields: fields,
                    page: page,
                    per_page: 24
                },
                beforeSend: function() {
                    $('#' + prefix + '-browser-results').hide();
                    $('#' + prefix + '-browser-empty').hide();
                    $('#' + prefix + '-browser-loading').show();
                },
                success: function(response) {
                    $('#' + prefix + '-browser-loading').hide();

                    if (!response.success || !response.data) {
                        $('#' + prefix + '-browser-empty').show();
                        return;
                    }

                    var data = response.data;
                    state.allIds = data.all_ids || [];

                    if (data.images.length === 0) {
                        $('#' + prefix + '-browser-empty').show();
                        return;
                    }

                    $('#' + prefix + '-browser-count').html(
                        '<strong>' + data.total + '</strong> images found missing metadata'
                    );

                    self.renderGrid(mode, data.images);
                    self.renderPagination(mode, data.page, data.pages);
                    $('#' + prefix + '-browser-results').show();
                },
                error: function() {
                    $('#' + prefix + '-browser-loading').hide();
                    alert('Error fetching images.');
                }
            });
        },

        /**
         * Render the image grid
         */
        renderGrid: function(mode, images) {
            var prefix = mode === 'single' ? 'single' : 'bulk';
            var $grid = $('#' + prefix + '-browser-grid');
            var state = this.browsers[mode];
            var self = this;

            $grid.empty();

            var fieldLabels = {
                alt_text: 'Alt',
                caption: 'Cap',
                description: 'Desc'
            };

            images.forEach(function(img) {
                var isSelected = mode === 'single'
                    ? state.selectedId === img.id
                    : state.selectedIds.indexOf(img.id) !== -1;

                var $item = $('<div class="llm-browser-item' + (isSelected ? ' llm-browser-item-selected' : '') + '" data-id="' + img.id + '">');

                // Thumbnail
                var thumbSrc = img.thumbnail || img.medium || '';
                $item.append('<div class="llm-browser-thumb"><img src="' + thumbSrc + '" alt=""></div>');

                // Missing field indicators
                var $badges = $('<div class="llm-browser-badges">');
                img.missing.forEach(function(field) {
                    $badges.append('<span class="llm-badge llm-badge-missing">' + (fieldLabels[field] || field) + '</span>');
                });
                $item.append($badges);

                // Filename
                var displayName = img.filename.length > 20
                    ? img.filename.substring(0, 18) + '...'
                    : img.filename;
                $item.append('<div class="llm-browser-filename" title="' + self.escapeAttr(img.filename) + '">' + self.escapeHtml(displayName) + '</div>');

                $grid.append($item);
            });

            // Bind click events
            $grid.find('.llm-browser-item').on('click', function() {
                var id = parseInt($(this).data('id'), 10);
                if (mode === 'single') {
                    self.selectSingleImage(id, $(this));
                } else {
                    self.toggleBulkImage(id, $(this));
                }
            });
        },

        /**
         * Select a single image from the browser
         */
        selectSingleImage: function(id, $el) {
            var state = this.browsers.single;

            // Deselect previous
            $('#single-browser-grid .llm-browser-item').removeClass('llm-browser-item-selected');

            state.selectedId = id;
            $el.addClass('llm-browser-item-selected');

            // Feed into the existing MediaGenerator flow
            MediaGenerator.selectedAttachmentId = id;
            MediaGenerator.fetchAttachmentData(id);
        },

        /**
         * Toggle an image in bulk selection
         */
        toggleBulkImage: function(id, $el) {
            var state = this.browsers.bulk;
            var idx = state.selectedIds.indexOf(id);

            if (idx === -1) {
                state.selectedIds.push(id);
                $el.addClass('llm-browser-item-selected');
            } else {
                state.selectedIds.splice(idx, 1);
                $el.removeClass('llm-browser-item-selected');
            }

            this.updateBulkSelectedCount();
        },

        /**
         * Select all images on the current page
         */
        selectAllOnPage: function(e) {
            e.preventDefault();
            var state = this.browsers.bulk;

            $('#bulk-browser-grid .llm-browser-item').each(function() {
                var id = parseInt($(this).data('id'), 10);
                if (state.selectedIds.indexOf(id) === -1) {
                    state.selectedIds.push(id);
                }
                $(this).addClass('llm-browser-item-selected');
            });

            this.updateBulkSelectedCount();
        },

        /**
         * Deselect all images
         */
        deselectAll: function(e) {
            e.preventDefault();
            this.browsers.bulk.selectedIds = [];
            $('#bulk-browser-grid .llm-browser-item').removeClass('llm-browser-item-selected');
            this.updateBulkSelectedCount();
        },

        /**
         * Update the bulk selected count display
         */
        updateBulkSelectedCount: function() {
            var count = this.browsers.bulk.selectedIds.length;
            $('#bulk-browser-selected-count').text(count > 0 ? count + ' selected' : '');
            $('#bulk-browser-use-selected').prop('disabled', count === 0);
        },

        /**
         * Feed selected images into BulkProcessor
         */
        useSelectedForBulk: function(e) {
            e.preventDefault();
            var state = this.browsers.bulk;

            if (state.selectedIds.length === 0) {
                return;
            }

            // Set up BulkProcessor with selected IDs
            BulkProcessor.attachmentIds = state.selectedIds.slice();
            BulkProcessor.selectedImageIds = state.selectedIds.slice();
            BulkProcessor.stats.total = state.selectedIds.length;

            // Show the count and progress section
            var count = state.selectedIds.length;
            $('#found-count').html('<strong>' + count + ' images selected</strong> from browser').css('color', '#00a32a').show();
            $('#bulk-progress-section').slideDown();
            $('#bulk-total-count').text(count);
            BulkProcessor.resetProgress();

            // Scroll to progress
            $('html, body').animate({
                scrollTop: $('#bulk-progress-section').offset().top - 100
            }, 500);
        },

        /**
         * Render pagination controls
         */
        renderPagination: function(mode, currentPage, totalPages) {
            var prefix = mode === 'single' ? 'single' : 'bulk';
            var $pag = $('#' + prefix + '-browser-pagination');
            var self = this;

            $pag.empty();

            if (totalPages <= 1) {
                return;
            }

            // Previous
            if (currentPage > 1) {
                $pag.append('<button type="button" class="button button-small llm-page-btn" data-page="' + (currentPage - 1) + '">&laquo; Prev</button>');
            }

            // Page numbers (show max 7 pages around current)
            var startPage = Math.max(1, currentPage - 3);
            var endPage = Math.min(totalPages, currentPage + 3);

            if (startPage > 1) {
                $pag.append('<button type="button" class="button button-small llm-page-btn" data-page="1">1</button>');
                if (startPage > 2) {
                    $pag.append('<span class="llm-page-ellipsis">...</span>');
                }
            }

            for (var p = startPage; p <= endPage; p++) {
                var activeClass = p === currentPage ? ' button-primary' : '';
                $pag.append('<button type="button" class="button button-small llm-page-btn' + activeClass + '" data-page="' + p + '">' + p + '</button>');
            }

            if (endPage < totalPages) {
                if (endPage < totalPages - 1) {
                    $pag.append('<span class="llm-page-ellipsis">...</span>');
                }
                $pag.append('<button type="button" class="button button-small llm-page-btn" data-page="' + totalPages + '">' + totalPages + '</button>');
            }

            // Next
            if (currentPage < totalPages) {
                $pag.append('<button type="button" class="button button-small llm-page-btn" data-page="' + (currentPage + 1) + '">Next &raquo;</button>');
            }

            // Bind pagination clicks
            $pag.find('.llm-page-btn').on('click', function() {
                var pg = parseInt($(this).data('page'), 10);
                self.browse(mode, pg);
            });
        },

        escapeHtml: function(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        escapeAttr: function(text) {
            return text.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        MediaGenerator.init();
        BulkProcessor.init();
        ImageBrowser.init();
    });

})(jQuery);
