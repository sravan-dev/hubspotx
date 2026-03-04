/**
 * HubspotX Admin Scripts
 */

(function ($) {
    'use strict';

    $(document).ready(function () {

        // Test Connection Button
        $('#hubspotx-test-connection').on('click', function (e) {
            e.preventDefault();

            var $button = $(this);
            var $status = $('#hubspotx-connection-status');
            var apiKey = $('#hubspotx_api_key').val();

            if (!apiKey) {
                showStatus($status, 'error', 'Please enter an API key first.');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $status.removeClass('success error').text('');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_test_connection',
                    nonce: hubspotxAjax.nonce,
                    api_key: apiKey
                },
                success: function (response) {
                    if (response.success) {
                        showStatus($status, 'success', response.data.message);
                    } else {
                        showStatus($status, 'error', response.data.message);
                    }
                },
                error: function () {
                    showStatus($status, 'error', 'Connection test failed. Please try again.');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });

        // Delete Blog Post
        $('.hubspotx-delete-btn').on('click', function (e) {
            e.preventDefault();

            if (!confirm(hubspotxAjax.confirmDelete)) {
                return;
            }

            var $button = $(this);
            var $row = $button.closest('tr');
            var postId = $button.data('post-id');

            $button.prop('disabled', true).text('Deleting...');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_delete_blog',
                    nonce: hubspotxAjax.nonce,
                    post_id: postId
                },
                success: function (response) {
                    if (response.success) {
                        if (response.data && response.data.warning) {
                            alert(response.data.warning);
                        }

                        $row.fadeOut(400, function () {
                            $(this).remove();

                            // Check if table is empty
                            if ($('.hubspotx-table tbody tr').length === 0) {
                                location.reload();
                            }
                        });
                    } else {
                        alert('Error: ' + response.data.message);
                        $button.prop('disabled', false).text('Delete');
                    }
                },
                error: function () {
                    alert('An error occurred while deleting the blog post.');
                    $button.prop('disabled', false).text('Delete');
                }
            });
        });

        // Import Blog Post
        // Import Blog Post
        // Import Blog Post
        $(document).on('click', '.hubspotx-import-btn', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to import this blog post to WordPress?')) {
                return;
            }

            var $btn = $(this);
            var post_id = $btn.data('post-id');
            var originalText = $btn.text();

            // Show spinner on button
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin" style="margin-right:5px; animation: rotation 2s infinite linear;"></span> Importing...');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_import_blog',
                    post_id: post_id,
                    nonce: hubspotxAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        $btn.replaceWith('<span class="button button-disabled">Imported</span>');
                        location.reload(); // Reload to show updated buttons (View/Delete from WP)
                    } else {
                        alert(response.data.message || 'Error importing blog post');
                        $btn.prop('disabled', false).html(originalText);
                    }
                },
                error: function () {
                    alert('Connection error');
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });

        // Import All Blogs
        var importAllState = {
            running: false,
            offset: 0,
            total: 0,
            processed: 0,
            imported: 0,
            skipped: 0,
            failed: 0,
            batchSize: 5
        };

        $(document).on('click', '#hubspotx-import-all-btn', function (e) {
            e.preventDefault();

            if (importAllState.running) {
                return;
            }

            if (!confirm('Import all HubSpot blogs to WordPress? Already imported posts will be skipped.')) {
                return;
            }

            importAllState.running = true;
            importAllState.offset = 0;
            importAllState.total = 0;
            importAllState.processed = 0;
            importAllState.imported = 0;
            importAllState.skipped = 0;
            importAllState.failed = 0;

            $('#hubspotx-import-progress').show();
            $('#hubspotx-progress-fill').css('width', '0%');
            $('#hubspotx-progress-text')
                .removeClass('error')
                .text('Starting import...');

            $('#hubspotx-import-all-btn')
                .prop('disabled', true)
                .text('Importing...');

            runImportAllBatch();
        });

        function runImportAllBatch() {
            if (!importAllState.running) {
                return;
            }

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_import_all_blogs',
                    nonce: hubspotxAjax.nonce,
                    offset: importAllState.offset,
                    batch_size: importAllState.batchSize
                },
                success: function (response) {
                    if (!response.success) {
                        finishImportAllWithError((response.data && response.data.message) ? response.data.message : 'Import failed.');
                        return;
                    }

                    var data = response.data || {};
                    var processedInBatch = parseInt(data.processed, 10) || 0;
                    var importedInBatch = parseInt(data.imported, 10) || 0;
                    var skippedInBatch = parseInt(data.skipped, 10) || 0;
                    var failedInBatch = parseInt(data.failed, 10) || 0;
                    var total = parseInt(data.total, 10) || 0;
                    var nextOffset = parseInt(data.next_offset, 10);

                    if (total > 0) {
                        importAllState.total = total;
                    }

                    importAllState.processed += processedInBatch;
                    importAllState.imported += importedInBatch;
                    importAllState.skipped += skippedInBatch;
                    importAllState.failed += failedInBatch;
                    importAllState.offset = isNaN(nextOffset) ? (importAllState.offset + processedInBatch) : nextOffset;

                    markRowsAsImported(data.imported_ids || []);
                    updateImportAllProgressText();

                    if (data.done) {
                        importAllState.running = false;
                        $('#hubspotx-import-all-btn')
                            .prop('disabled', false)
                            .text('Import All Blogs');

                        updateImportAllProgressText(true);
                        return;
                    }

                    setTimeout(runImportAllBatch, 50);
                },
                error: function () {
                    finishImportAllWithError('Connection error while importing blogs.');
                }
            });
        }

        function finishImportAllWithError(message) {
            importAllState.running = false;

            $('#hubspotx-import-all-btn')
                .prop('disabled', false)
                .text('Import All Blogs');

            $('#hubspotx-import-progress').show();
            $('#hubspotx-progress-text')
                .addClass('error')
                .text(message);
        }

        function updateImportAllProgressText(isComplete) {
            var total = importAllState.total;
            var processed = importAllState.processed;
            var progressPercent = 0;

            if (total > 0) {
                progressPercent = Math.min(100, Math.round((processed / total) * 100));
            } else if (isComplete) {
                progressPercent = 100;
            }

            $('#hubspotx-progress-fill').css('width', progressPercent + '%');

            var summary = 'Processed ' + processed + (total > 0 ? (' of ' + total) : '') +
                ' | Imported ' + importAllState.imported +
                ' | Skipped ' + importAllState.skipped +
                ' | Failed ' + importAllState.failed;

            if (isComplete) {
                summary += ' | Completed';
            }

            $('#hubspotx-progress-text')
                .removeClass('error')
                .text(summary);
        }

        function markRowsAsImported(importedIds) {
            if (!Array.isArray(importedIds) || importedIds.length === 0) {
                return;
            }

            importedIds.forEach(function (hubspotId) {
                var $row = $('tr[data-post-id="' + hubspotId + '"]');
                if (!$row.length) {
                    return;
                }

                var $actions = $row.find('.hubspotx-import-actions');
                var $importButton = $actions.find('.hubspotx-import-btn');

                if ($importButton.length) {
                    $importButton.replaceWith('<span class="button button-disabled">Imported</span>');
                }
            });
        }

        // Remove Import (Delete from WordPress)
        $(document).on('click', '.hubspotx-remove-import-btn', function (e) {
            e.preventDefault();
            if (!confirm('Are you sure you want to delete this post from WordPress? The HubSpot post will remain.')) {
                return;
            }

            var $btn = $(this);
            var $wrapper = $btn.closest('.hubspotx-import-actions');
            var post_id = $btn.data('post-id');
            var originalText = $btn.text();

            $btn.prop('disabled', true).text('Deleting...');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_remove_import',
                    post_id: post_id,
                    nonce: hubspotxAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        // Dynamically replace with Import button
                        var importBtnHtml = '<button type="button" class="button button-secondary hubspotx-import-btn" data-post-id="' + post_id + '">Import to WordPress</button>';
                        $wrapper.html(importBtnHtml);
                    } else {
                        alert(response.data.message || 'Error removing import');
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function () {
                    alert('Connection error');
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });

        // Live search / filter
        var $searchInput = $('#hubspotx-search-input');
        var $searchCount = $('#hubspotx-search-count');
        var $allRows     = $('.hubspotx-table tbody tr');
        var totalRows    = $allRows.length;

        function updateSlNos() {
            var visibleIndex = 0;
            var pageOffset   = parseInt($('.hubspotx-table tbody tr:first td:first-child').text(), 10) || 1;
            // Re-number only the currently visible rows sequentially.
            $allRows.each(function () {
                if ($(this).is(':visible')) {
                    visibleIndex++;
                    $(this).find('td:first-child').text(pageOffset + visibleIndex - 1);
                }
            });
        }

        if ($searchInput.length) {
            $searchCount.text('Showing ' + totalRows + ' of ' + totalRows);

            $searchInput.on('input', function () {
                var term = $(this).val().toLowerCase().trim();
                var visible = 0;

                $allRows.each(function () {
                    var haystack = ($(this).data('search') || '') + ' ' + $(this).find('.column-title a').text().toLowerCase();
                    if (!term || haystack.indexOf(term) !== -1) {
                        $(this).show();
                        visible++;
                    } else {
                        $(this).hide();
                    }
                });

                $searchCount.text('Showing ' + visible + ' of ' + totalRows);

                // Show no-results row if everything is hidden.
                $('#hubspotx-no-results-row').remove();
                if (visible === 0) {
                    $('.hubspotx-table tbody').append(
                        '<tr id="hubspotx-no-results-row"><td colspan="9" style="text-align:center;padding:20px;color:#646970;">No results found for &ldquo;' + $('<div>').text(term).html() + '&rdquo;</td></tr>'
                    );
                }
            });
        }

        // Fix All Titles
        var fixTitlesState = {
            running: false,
            offset: 0,
            total: 0,
            fixed: 0,
            skipped: 0
        };

        $(document).on('click', '#hubspotx-fix-titles-btn', function (e) {
            e.preventDefault();

            if (fixTitlesState.running) {
                return;
            }

            if (!confirm('Fix titles of all imported blog posts? This will strip the " | Site Name" suffix from post titles.')) {
                return;
            }

            fixTitlesState.running = true;
            fixTitlesState.offset  = 0;
            fixTitlesState.total   = 0;
            fixTitlesState.fixed   = 0;
            fixTitlesState.skipped = 0;

            $('#hubspotx-fix-titles-progress').show();
            $('#hubspotx-fix-titles-fill').css('width', '0%');
            $('#hubspotx-fix-titles-text').removeClass('error').text('Starting...');
            $('#hubspotx-fix-titles-btn').prop('disabled', true).text('Fixing...');

            runFixTitlesBatch();
        });

        function runFixTitlesBatch() {
            if (!fixTitlesState.running) {
                return;
            }

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_fix_titles',
                    nonce: hubspotxAjax.nonce,
                    offset: fixTitlesState.offset
                },
                success: function (response) {
                    if (!response.success) {
                        var msg = (response.data && response.data.message) ? response.data.message : 'Fix failed.';
                        $('#hubspotx-fix-titles-text').addClass('error').text(msg);
                        fixTitlesState.running = false;
                        $('#hubspotx-fix-titles-btn').prop('disabled', false).text('Fix All Titles');
                        return;
                    }

                    var data = response.data || {};
                    var total   = parseInt(data.total, 10) || 0;
                    var fixed   = parseInt(data.fixed, 10) || 0;
                    var skipped = parseInt(data.skipped, 10) || 0;

                    if (total > 0) { fixTitlesState.total = total; }
                    fixTitlesState.fixed   += fixed;
                    fixTitlesState.skipped += skipped;
                    fixTitlesState.offset   = parseInt(data.next_offset, 10) || fixTitlesState.offset;

                    var pct = fixTitlesState.total > 0
                        ? Math.min(100, Math.round((fixTitlesState.offset / fixTitlesState.total) * 100))
                        : 0;
                    $('#hubspotx-fix-titles-fill').css('width', pct + '%');

                    var summary = 'Fixed: ' + fixTitlesState.fixed + ' | Skipped (already clean): ' + fixTitlesState.skipped;

                    if (data.done) {
                        fixTitlesState.running = false;
                        $('#hubspotx-fix-titles-fill').css('width', '100%');
                        $('#hubspotx-fix-titles-text').removeClass('error').text(summary + ' | Done!');
                        $('#hubspotx-fix-titles-btn').prop('disabled', false).text('Fix All Titles');
                        return;
                    }

                    $('#hubspotx-fix-titles-text').removeClass('error').text(summary);
                    setTimeout(runFixTitlesBatch, 50);
                },
                error: function () {
                    $('#hubspotx-fix-titles-text').addClass('error').text('Connection error while fixing titles.');
                    fixTitlesState.running = false;
                    $('#hubspotx-fix-titles-btn').prop('disabled', false).text('Fix All Titles');
                }
            });
        }

        // Remove All Imported Blogs
        var removeAllState = {
            running: false,
            deleted: 0,
            failed: 0
        };

        $(document).on('click', '#hubspotx-remove-all-btn', function (e) {
            e.preventDefault();

            if (removeAllState.running) {
                return;
            }

            if (!confirm('Are you sure you want to delete ALL imported blog posts from WordPress? This cannot be undone. HubSpot posts will not be affected.')) {
                return;
            }

            removeAllState.running = true;
            removeAllState.deleted = 0;
            removeAllState.failed  = 0;

            $('#hubspotx-fix-titles-progress').hide();
            $('#hubspotx-import-progress').hide();
            $('#hubspotx-remove-all-progress').show();
            $('#hubspotx-remove-all-fill').css('width', '0%');
            $('#hubspotx-remove-all-text').removeClass('error').text('Starting...');
            $('#hubspotx-remove-all-btn').prop('disabled', true).text('Removing...');
            $('#hubspotx-import-all-btn').prop('disabled', true);
            $('#hubspotx-fix-titles-btn').prop('disabled', true);

            runRemoveAllBatch();
        });

        function runRemoveAllBatch() {
            if (!removeAllState.running) {
                return;
            }

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_remove_all_imports',
                    nonce: hubspotxAjax.nonce
                },
                success: function (response) {
                    if (!response.success) {
                        var msg = (response.data && response.data.message) ? response.data.message : 'Removal failed.';
                        removeAllState.running = false;
                        $('#hubspotx-remove-all-text').addClass('error').text('Error: ' + msg);
                        $('#hubspotx-remove-all-btn').prop('disabled', false).text('Remove All Imported Blogs');
                        $('#hubspotx-import-all-btn').prop('disabled', false);
                        $('#hubspotx-fix-titles-btn').prop('disabled', false);
                        return;
                    }

                    var data = response.data || {};
                    var total   = parseInt(data.total, 10) || 0;
                    removeAllState.deleted += parseInt(data.deleted, 10) || 0;
                    removeAllState.failed  += parseInt(data.failed, 10) || 0;

                    var pct = (total > 0)
                        ? Math.min(99, Math.round((removeAllState.deleted / total) * 100))
                        : 0;
                    $('#hubspotx-remove-all-fill').css('width', pct + '%');
                    $('#hubspotx-remove-all-text').text('Deleted: ' + removeAllState.deleted + (total > 0 ? ' of ' + total : '') + (removeAllState.failed > 0 ? ' | Failed: ' + removeAllState.failed : ''));

                    if (data.done) {
                        removeAllState.running = false;
                        $('#hubspotx-remove-all-fill').css('width', '100%');
                        $('#hubspotx-remove-all-text').text('Done! Deleted: ' + removeAllState.deleted + (removeAllState.failed > 0 ? ' | Failed: ' + removeAllState.failed : '') + ' posts.');
                        setTimeout(function () { location.reload(); }, 1200);
                        return;
                    }

                    setTimeout(runRemoveAllBatch, 50);
                },
                error: function () {
                    removeAllState.running = false;
                    $('#hubspotx-remove-all-text').addClass('error').text('Connection error while removing blogs.');
                    $('#hubspotx-remove-all-btn').prop('disabled', false).text('Remove All Imported Blogs');
                    $('#hubspotx-import-all-btn').prop('disabled', false);
                    $('#hubspotx-fix-titles-btn').prop('disabled', false);
                }
            });
        }

        // Featured Image Upload
        var mediaUploader;

        $('#hubspotx-upload-btn').on('click', function (e) {
            e.preventDefault();

            // If the uploader object has already been created, reopen the dialog
            if (mediaUploader) {
                mediaUploader.open();
                return;
            }

            // Extend the wp.media object
            mediaUploader = wp.media.frames.file_frame = wp.media({
                title: 'Select Featured Image',
                button: {
                    text: 'Use as Featured Image'
                },
                multiple: false
            });

            // When a file is selected, grab the URL and set it as the text field's value
            mediaUploader.on('select', function () {
                var attachment = mediaUploader.state().get('selection').first().toJSON();

                // Update hidden input
                $('#hubspotx_featured_image').val(attachment.url);

                // Update preview
                var $preview = $('#hubspotx-image-preview');
                var html = '<img src="' + attachment.url + '" class="hubspotx-featured-img">';
                $preview.html(html);

                // Update buttons
                $('#hubspotx-upload-btn').text('Replace Image');
                $('#hubspotx-remove-img-btn').show();
            });

            // Open the uploader dialog
            mediaUploader.open();
        });

        // Remove Featured Image
        $('#hubspotx-remove-img-btn').on('click', function (e) {
            e.preventDefault();

            // Clear hidden input
            $('#hubspotx_featured_image').val('');

            // Reset preview
            var $preview = $('#hubspotx-image-preview');
            var html = '<div class="hubspotx-no-image"><span class="dashicons dashicons-format-image"></span><p>No featured image</p></div>';
            $preview.html(html);

            // Update buttons
            $('#hubspotx-upload-btn').text('Set Featured Image');
            $(this).hide();
        });

        // Edit Blog Form Submission
        $('#hubspotx-edit-form').on('submit', function (e) {
            e.preventDefault();

            var $form = $(this);
            var $button = $('#hubspotx-save-btn');
            var $spinner = $('.hubspotx-form-actions .spinner');
            var $message = $('#hubspotx-edit-message');

            // Get content from WordPress editor
            var content = '';
            if (typeof tinymce !== 'undefined') {
                var editor = tinymce.get('blog_content');
                if (editor) {
                    content = editor.getContent();
                } else {
                    content = $('#blog_content').val();
                }
            } else {
                content = $('#blog_content').val();
            }

            var formData = {
                action: 'hubspotx_save_blog',
                nonce: hubspotxAjax.nonce,
                post_id: $form.find('input[name="post_id"]').val(),
                title: $form.find('input[name="title"]').val(),
                slug: $form.find('input[name="slug"]').val(),
                content: content,
                meta_description: $form.find('textarea[name="meta_description"]').val(),
                featured_image: $form.find('input[name="featured_image"]').val()
            };

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $message.removeClass('show success error');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: formData,
                success: function (response) {
                    if (response.success) {
                        showMessage($message, 'success', response.data.message);

                        // Scroll to message
                        $('html, body').animate({
                            scrollTop: $message.offset().top - 100
                        }, 500);
                    } else {
                        showMessage($message, 'error', response.data.message);
                    }
                },
                error: function () {
                    showMessage($message, 'error', 'An error occurred while saving the blog post.');
                },
                complete: function () {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        /**
         * Show status message
         */
        function showStatus($element, type, message) {
            $element.removeClass('success error')
                .addClass(type)
                .text(message);
        }

        /**
         * Show form message
         */
        function showMessage($element, type, message) {
            $element.removeClass('success error')
                .addClass(type + ' show')
                .text(message);
        }

        // ========== FAQ Modal ==========

        var $faqModal = $('#hubspotx-faq-modal');

        // Open FAQ modal
        $(document).on('click', '.hubspotx-faq-btn', function (e) {
            e.preventDefault();
            var wpId = $(this).data('wp-id');
            var title = $(this).data('post-title');

            $('#hubspotx-faq-wp-id').val(wpId);
            $('#hubspotx-faq-post-title').text(title);
            $('#hubspotx-faq-status').text('').removeClass('success error');
            $('#hubspotx-faq-list').html('<p style="color:#646970;">Loading...</p>');
            $faqModal.show();

            // Load existing FAQs
            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_get_faqs',
                    nonce: hubspotxAjax.nonce,
                    wp_id: wpId
                },
                success: function (response) {
                    if (response.success && response.data.faqs && response.data.faqs.length > 0) {
                        renderFaqList(response.data.faqs);
                    } else {
                        $('#hubspotx-faq-list').html('<p style="color:#646970;text-align:center;">No FAQs yet. Click "Add FAQ" to create one.</p>');
                    }
                },
                error: function () {
                    $('#hubspotx-faq-list').html('<p style="color:#d63638;">Error loading FAQs.</p>');
                }
            });
        });

        // Close modal
        $(document).on('click', '.hubspotx-modal-close, .hubspotx-modal-overlay', function () {
            $faqModal.hide();
        });

        // Close on Escape key
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $faqModal.is(':visible')) {
                $faqModal.hide();
            }
        });

        // Add new FAQ item
        $(document).on('click', '#hubspotx-faq-add-btn', function () {
            var $list = $('#hubspotx-faq-list');
            // Remove the "no FAQs" message if present
            $list.find('> p').remove();
            var index = $list.find('.hubspotx-faq-item').length + 1;
            $list.append(buildFaqItemHtml(index, '', ''));
            // Scroll to new item
            var $body = $('.hubspotx-modal-body');
            $body.animate({ scrollTop: $body[0].scrollHeight }, 300);
        });

        // Remove FAQ item
        $(document).on('click', '.hubspotx-faq-remove', function () {
            $(this).closest('.hubspotx-faq-item').fadeOut(200, function () {
                $(this).remove();
                renumberFaqItems();
                if ($('#hubspotx-faq-list .hubspotx-faq-item').length === 0) {
                    $('#hubspotx-faq-list').html('<p style="color:#646970;text-align:center;">No FAQs yet. Click "Add FAQ" to create one.</p>');
                }
            });
        });

        // Save FAQs
        $(document).on('click', '#hubspotx-faq-save-btn', function () {
            var $btn = $(this);
            var $status = $('#hubspotx-faq-status');
            var wpId = $('#hubspotx-faq-wp-id').val();
            var faqs = [];

            $('#hubspotx-faq-list .hubspotx-faq-item').each(function () {
                var question = $(this).find('.hubspotx-faq-question').val().trim();
                var answer = $(this).find('.hubspotx-faq-answer').val().trim();
                if (question || answer) {
                    faqs.push({ question: question, answer: answer });
                }
            });

            $btn.prop('disabled', true).text('Saving...');
            $status.text('').removeClass('success error');

            $.ajax({
                url: hubspotxAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'hubspotx_save_faqs',
                    nonce: hubspotxAjax.nonce,
                    wp_id: wpId,
                    faqs: JSON.stringify(faqs)
                },
                success: function (response) {
                    if (response.success) {
                        $status.text('Saved!').addClass('success').css('color', '#00a32a');
                        // Update the button text in the table
                        var $tableBtn = $('button.hubspotx-faq-btn[data-wp-id="' + wpId + '"]');
                        if (faqs.length > 0) {
                            $tableBtn.text('FAQ (' + faqs.length + ')');
                        } else {
                            $tableBtn.text('Add FAQ');
                        }
                        setTimeout(function () { $status.text(''); }, 2000);
                    } else {
                        $status.text(response.data.message || 'Save failed').addClass('error').css('color', '#d63638');
                    }
                },
                error: function () {
                    $status.text('Connection error').addClass('error').css('color', '#d63638');
                },
                complete: function () {
                    $btn.prop('disabled', false).text('Save FAQs');
                }
            });
        });

        function buildFaqItemHtml(index, question, answer) {
            return '<div class="hubspotx-faq-item">' +
                '<button type="button" class="hubspotx-faq-remove" title="Remove">&times;</button>' +
                '<div class="hubspotx-faq-question-group">' +
                '<label><span class="hubspotx-faq-number">' + index + '</span> Question</label>' +
                '<input type="text" class="hubspotx-faq-question" placeholder="Enter question..." value="' + escapeAttr(question) + '" />' +
                '</div>' +
                '<div>' +
                '<label>Answer</label>' +
                '<textarea class="hubspotx-faq-answer" placeholder="Enter answer...">' + escapeHtml(answer) + '</textarea>' +
                '</div>' +
                '</div>';
        }

        function renderFaqList(faqs) {
            var html = '';
            for (var i = 0; i < faqs.length; i++) {
                html += buildFaqItemHtml(i + 1, faqs[i].question || '', faqs[i].answer || '');
            }
            $('#hubspotx-faq-list').html(html);
        }

        function renumberFaqItems() {
            $('#hubspotx-faq-list .hubspotx-faq-item').each(function (i) {
                $(this).find('.hubspotx-faq-number').text(i + 1);
            });
        }

        function escapeAttr(str) {
            return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        function escapeHtml(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

    });

})(jQuery);
