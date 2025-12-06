/**
 * Internal Links Management - Frontend JavaScript
 * Handles scanning, preview, and management of internal links in translated pages
 */

jQuery(document).ready(function($) {
    'use strict';

    // Global variables
    let scanResults = [];
    let selectedPosts = [];
    let isScanning = false;

    // DOM elements
    const $selectAllCheckbox = $('#cgt-select-all-checkbox, #cgt-select-all-table-checkbox');
    const $postCheckboxes = $('input[name="cgt-post-select"]');
    const $scanSelectedBtn = $('#cgt-scan-selected');
    const $applyAllChangesBtn = $('#cgt-apply-all-changes');
    const $exportReportBtn = $('#cgt-export-report');
    const $progressSection = $('#cgt-scanning-progress');
    const $resultsSection = $('#cgt-scan-results');
    const $progressFill = $('#cgt-progress-fill');
    const $progressText = $('#cgt-progress-text');
    const $progressLog = $('#cgt-progress-log');

    // Initialize
    init();

    function init() {
        setupEventListeners();
        updateButtonStates();
        setupPaginationFeatures();
    }

    function setupEventListeners() {
        // Select all checkboxes
        $selectAllCheckbox.on('change', handleSelectAll);
        
        // Individual post checkboxes
        $(document).on('change', 'input[name="cgt-post-select"]', handleIndividualSelect);
        
        // Scan selected posts button
        $scanSelectedBtn.on('click', handleScanSelected);
        
        // Apply all changes button
        $applyAllChangesBtn.on('click', handleApplyAllChanges);
        
        // Export report button
        $exportReportBtn.on('click', handleExportReport);
        
        // Individual scan buttons
        $(document).on('click', '.cgt-scan-individual', handleScanIndividual);
        
        // Preview changes buttons
        $(document).on('click', '.cgt-preview-changes', handlePreviewChanges);
    }

    function handleSelectAll() {
        const isChecked = $(this).prop('checked');
        $postCheckboxes.prop('checked', isChecked);
        updateSelectAllState();
        updateButtonStates();
    }

    function handleIndividualSelect() {
        updateSelectAllState();
        updateButtonStates();
    }

    function updateSelectAllState() {
        const totalCheckboxes = $postCheckboxes.length;
        const checkedCheckboxes = $postCheckboxes.filter(':checked').length;
        
        if (checkedCheckboxes === 0) {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
        } else if (checkedCheckboxes === totalCheckboxes) {
            $selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
        } else {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
        }
    }

    function updateButtonStates() {
        const selectedCount = $postCheckboxes.filter(':checked').length;
        const hasResults = scanResults.length > 0;
        const hasReplaceableLinks = scanResults.some(result => result.replaceable_links > 0);
        
        $scanSelectedBtn.prop('disabled', selectedCount === 0 || isScanning);
        $applyAllChangesBtn.prop('disabled', !hasReplaceableLinks || isScanning);
        $exportReportBtn.prop('disabled', !hasResults || isScanning);
    }

    function handleScanSelected() {
        if (isScanning) return;
        
        selectedPosts = [];
        $postCheckboxes.filter(':checked').each(function() {
            selectedPosts.push(parseInt($(this).val()));
        });

        if (selectedPosts.length === 0) {
            showNotification('error', cgt_internal_links_ajax.strings.select_posts);
            return;
        }

        startScanning(selectedPosts);
    }

    function handleScanIndividual() {
        if (isScanning) return;
        
        const postId = parseInt($(this).data('post-id'));
        const $button = $(this);
        const $row = $button.closest('tr');
        
        // Update UI for individual scan
        $button.prop('disabled', true).text(cgt_internal_links_ajax.strings.scanning);
        showLinksCount($row, 'scanning');
        
        scanSinglePost(postId, $button, $row);
    }

    function handlePreviewChanges() {
        const postId = parseInt($(this).data('post-id'));
        showLinkPreviewModal(postId);
    }

    function handleApplyAllChanges() {
        if (isScanning) return;
        
        // Find all posts with replaceable links
        const postsWithReplaceableLinks = scanResults.filter(result => 
            result.replaceable_links > 0 && !result.error
        );
        
        if (postsWithReplaceableLinks.length === 0) {
            showNotification('error', 'No replaceable links found in scanned posts.');
            return;
        }
        
        // Confirm with user
        const confirmMessage = sprintf(
            cgt_internal_links_ajax.strings.confirm_bulk_apply + '\n\nFound %d posts with replaceable links.',
            postsWithReplaceableLinks.length
        );
        
        if (!confirm(confirmMessage)) {
            return;
        }
        
        // Start bulk apply process
        isScanning = true;
        updateButtonStates();
        
        // Show progress
        $progressSection.show();
        $progressLog.empty();
        logProgress('Starting bulk link replacement...', 'info');
        
        let processed = 0;
        const total = postsWithReplaceableLinks.length;
        
        // Process each post sequentially
        processBulkApply(postsWithReplaceableLinks, 0, total);
    }
    
    function processBulkApply(posts, index, total) {
        if (index >= posts.length) {
            // Completed
            logProgress(`Bulk apply completed. Processed ${index} posts.`, 'success');
            updateProgress(total, total);
            isScanning = false;
            updateButtonStates();
            showNotification('success', 'All link changes have been applied successfully.');
            return;
        }
        
        const post = posts[index];
        const progress = Math.round(((index + 1) / total) * 100);
        
        logProgress(`Processing "${post.post_title}" (${index + 1}/${total})...`, 'info');
        updateProgress(index + 1, total);
        
        // Prepare all replaceable links for this post
        const allLinks = [...(post.content_links || []), ...(post.acf_links || [])];
        const replaceableLinks = allLinks.filter(link => link.has_translation);
        
        const replacements = replaceableLinks.map(link => ({
            original_url: link.url,
            new_url: link.translated_url,
            apply: true
        }));
        
        // Apply changes to this post
        applyLinkChangesToPost(post.post_id, replacements, function(success) {
            if (success) {
                logProgress(`✓ Applied ${replacements.length} link changes to "${post.post_title}"`, 'success');
                
                // Update table to show changes applied with replacement info
                const $row = $('tr[data-post-id="' + post.post_id + '"]');
                const now = new Date();
                const dateStr = now.toISOString().slice(0, 16).replace('T', ' ');
                const replacedText = '✓ ' + replacements.length + ' links replaced' +
                                    '<br><small style="color: #666;">on ' + dateStr + '</small>';
                showLinksCount($row, 'replaced', replacedText);
                
                // Disable preview button after replacement
                $row.find('.cgt-preview-changes').prop('disabled', true);
            } else {
                logProgress(`✗ Failed to apply changes to "${post.post_title}"`, 'error');
            }
            
            // Process next post
            setTimeout(() => {
                processBulkApply(posts, index + 1, total);
            }, 500); // Small delay between requests
        });
    }
    
    function applyLinkChangesToPost(postId, replacements, callback) {
        const applyData = {
            action: 'cgt_apply_link_changes',
            nonce: cgt_internal_links_ajax.nonce,
            post_id: postId,
            replacements: replacements
        };
        
        $.ajax({
            url: cgt_internal_links_ajax.ajax_url,
            type: 'POST',
            data: applyData,
            dataType: 'json',
            success: function(response) {
                callback(response.success);
            },
            error: function(xhr, status, error) {
                callback(false);
            }
        });
    }

    function handleExportReport() {
        if (scanResults.length === 0) {
            showNotification('error', 'No scan results to export.');
            return;
        }

        // Prepare data for export
        const exportData = {
            action: 'cgt_export_link_report',
            nonce: cgt_internal_links_ajax.nonce,
            results: scanResults
        };

        // Show loading state
        $exportReportBtn.prop('disabled', true).text(cgt_internal_links_ajax.strings.processing);

        $.ajax({
            url: cgt_internal_links_ajax.ajax_url,
            type: 'POST',
            data: exportData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // Create and download CSV file
                    downloadCSV(response.data.csv_content, response.data.filename);
                    showNotification('success', response.data.message);
                } else {
                    showNotification('error', response.data || 'Export failed.');
                }
            },
            error: function(xhr, status, error) {
                showNotification('error', 'Network error: ' + error);
            },
            complete: function() {
                $exportReportBtn.prop('disabled', false).text('Export Report');
            }
        });
    }

    function startScanning(postIds) {
        isScanning = true;
        scanResults = [];
        
        // Show progress section
        $progressSection.show();
        $resultsSection.hide();
        $progressLog.empty();
        
        // Reset progress
        updateProgress(0, postIds.length);
        logProgress('Starting internal links scan...');
        
        // Update button states
        updateButtonStates();

        // Prepare AJAX data
        const scanData = {
            action: 'cgt_scan_internal_links',
            nonce: cgt_internal_links_ajax.nonce,
            post_ids: postIds
        };

        $.ajax({
            url: cgt_internal_links_ajax.ajax_url,
            type: 'POST',
            data: scanData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    scanResults = response.data.results;
                    const summary = response.data.summary;
                    
                    logProgress('Scan completed successfully', 'success');
                    logProgress(`Found ${summary.total_links} total links, ${summary.replaceable_links} can be replaced`, 'info');
                    
                    // Update progress to 100%
                    updateProgress(postIds.length, postIds.length);
                    
                    // Update UI with results
                    updateTableWithResults(scanResults);
                    showResultsSummary(summary);
                    
                    showNotification('success', response.data.message);
                } else {
                    logProgress('Scan failed: ' + (response.data || 'Unknown error'), 'error');
                    showNotification('error', response.data || 'Scan failed.');
                }
            },
            error: function(xhr, status, error) {
                logProgress('Network error: ' + error, 'error');
                showNotification('error', 'Network error occurred during scanning.');
            },
            complete: function() {
                isScanning = false;
                updateButtonStates();
            }
        });
    }

    function scanSinglePost(postId, $button, $row) {
        const scanData = {
            action: 'cgt_scan_internal_links',
            nonce: cgt_internal_links_ajax.nonce,
            post_ids: [postId]
        };

        $.ajax({
            url: cgt_internal_links_ajax.ajax_url,
            type: 'POST',
            data: scanData,
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data.results.length > 0) {
                    const result = response.data.results[0];
                    
                    if (result.error) {
                        showLinksCount($row, 'error', result.error);
                        $button.text(cgt_internal_links_ajax.strings.error);
                    } else {
                        // Format with date
                        const now = new Date();
                        const dateStr = now.toISOString().slice(0, 16).replace('T', ' ');
                        const linksText = result.total_links + ' total, ' + result.replaceable_links + ' replaceable' +
                                         '<br><small style="color: #666;">scanned ' + dateStr + '</small>';
                        showLinksCount($row, 'scanned', linksText);
                        
                        // Enable preview button if replaceable links found
                        if (result.replaceable_links > 0) {
                            $row.find('.cgt-preview-changes').prop('disabled', false);
                        }
                        
                        // Update scan results
                        const existingIndex = scanResults.findIndex(r => r.post_id === postId);
                        if (existingIndex >= 0) {
                            scanResults[existingIndex] = result;
                        } else {
                            scanResults.push(result);
                        }
                    }
                } else {
                    showLinksCount($row, 'error', response.data || 'Scan failed');
                }
            },
            error: function(xhr, status, error) {
                showLinksCount($row, 'error', 'Network error');
            },
            complete: function() {
                $button.prop('disabled', false).text('Scan Links');
                updateButtonStates();
            }
        });
    }

    function updateTableWithResults(results) {
        results.forEach(function(result) {
            const $row = $('tr[data-post-id="' + result.post_id + '"]');
            if ($row.length > 0) {
                if (result.error) {
                    showLinksCount($row, 'error', result.error);
                } else {
                    // Format with date
                    const now = new Date();
                    const dateStr = now.toISOString().slice(0, 16).replace('T', ' ');
                    const linksText = result.total_links + ' total, ' + result.replaceable_links + ' replaceable' +
                                     '<br><small style="color: #666;">scanned ' + dateStr + '</small>';
                    showLinksCount($row, 'scanned', linksText);
                    
                    // Enable preview button if replaceable links found
                    if (result.replaceable_links > 0) {
                        $row.find('.cgt-preview-changes').prop('disabled', false);
                    }
                }
            }
        });
    }

    function showLinksCount($row, status, text, scanDate) {
        const $linksCount = $row.find('.cgt-links-count');
        const $spinner = $linksCount.find('.spinner');
        const $linksText = $linksCount.find('.links-text');
        
        $spinner.hide();
        
        switch (status) {
            case 'scanning':
                $spinner.show();
                $linksText.text(cgt_internal_links_ajax.strings.scanning);
                $linksCount.attr('data-status', 'scanning');
                break;
            case 'scanned':
                $linksText.html(text || cgt_internal_links_ajax.strings.scanned);
                $linksCount.attr('data-status', 'scanned');
                break;
            case 'replaced':
                $linksText.html(text || cgt_internal_links_ajax.strings.replaced);
                $linksCount.attr('data-status', 'replaced');
                break;
            case 'error':
                $linksText.html('<span style="color: red;">' + (text || cgt_internal_links_ajax.strings.error) + '</span>');
                $linksCount.attr('data-status', 'error');
                break;
            default:
                $linksText.text(text || cgt_internal_links_ajax.strings.no_links);
                $linksCount.attr('data-status', 'not_scanned');
        }
    }

    function showResultsSummary(summary) {
        const $summaryDiv = $('#cgt-results-summary');
        
        let summaryHtml = '<div class="cgt-summary-stats">';
        summaryHtml += '<div class="stat-item"><strong>Posts Scanned:</strong> ' + summary.total_posts + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Total Links Found:</strong> ' + summary.total_links + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Replaceable Links:</strong> ' + summary.replaceable_links + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Posts with Links:</strong> ' + summary.posts_with_links + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Posts with Replaceable Links:</strong> ' + summary.posts_with_replaceable_links + '</div>';
        summaryHtml += '</div>';
        
        if (summary.languages && Object.keys(summary.languages).length > 0) {
            summaryHtml += '<div class="cgt-language-breakdown"><h4>Breakdown by Language:</h4>';
            for (const [lang, stats] of Object.entries(summary.languages)) {
                summaryHtml += '<div class="language-stat">';
                summaryHtml += '<strong>' + lang.toUpperCase() + ':</strong> ';
                summaryHtml += stats.posts + ' posts, ' + stats.links + ' links, ' + stats.replaceable + ' replaceable';
                summaryHtml += '</div>';
            }
            summaryHtml += '</div>';
        }
        
        $summaryDiv.html(summaryHtml);
        $resultsSection.show();
    }

    function showLinkPreviewModal(postId) {
        // Find result for this post
        const result = scanResults.find(r => r.post_id === postId);
        if (!result || result.error) {
            showNotification('error', 'No scan results found for this post. Please scan first.');
            return;
        }

        // Create modal HTML
        const modalHtml = createPreviewModalHtml(result);
        
        // Create backdrop
        const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
        const $modal = $(modalHtml);
        
        $backdrop.append($modal);
        $('body').append($backdrop);
        
        // Setup modal event handlers
        setupPreviewModalEvents($modal, $backdrop, result);
    }

    function createPreviewModalHtml(result) {
        const allLinks = [...(result.content_links || []), ...(result.acf_links || [])];
        const replaceableLinks = allLinks.filter(link => link.has_translation);
        
        let modalHtml = `
            <div class="cgt-modal cgt-preview-modal">
                <div class="cgt-modal-header">
                    <h3>🔗 Link Preview: ${escapeHtml(result.post_title)}</h3>
                    <button type="button" class="cgt-modal-close">&times;</button>
                </div>
                <div class="cgt-modal-body">
                    <div class="cgt-preview-summary">
                        <p><strong>Total Links:</strong> ${result.total_links}</p>
                        <p><strong>Replaceable Links:</strong> ${result.replaceable_links}</p>
                    </div>
        `;
        
        if (replaceableLinks.length > 0) {
            modalHtml += '<div class="cgt-replaceable-links"><h4>Links that can be replaced:</h4>';
            modalHtml += '<div class="cgt-links-list">';
            
            replaceableLinks.forEach((link, index) => {
                modalHtml += `
                    <div class="cgt-link-item">
                        <div class="cgt-link-header">
                            <input type="checkbox" id="link-${index}" class="cgt-link-checkbox" 
                                   data-original-url="${escapeHtml(link.url)}" 
                                   data-new-url="${escapeHtml(link.translated_url)}" checked />
                            <label for="link-${index}">
                                <strong>Source:</strong> ${escapeHtml(link.source)} | 
                                <strong>Text:</strong> "${escapeHtml(link.link_text)}"
                            </label>
                        </div>
                        <div class="cgt-link-urls">
                            <div class="cgt-original-url">
                                <strong>Current URL:</strong> <code>${escapeHtml(link.url)}</code>
                            </div>
                            <div class="cgt-new-url">
                                <strong>New URL:</strong> <code>${escapeHtml(link.translated_url)}</code>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            modalHtml += '</div></div>';
        } else {
            modalHtml += '<div class="cgt-no-replaceable">No replaceable links found.</div>';
        }
        
        modalHtml += `
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-modal-cancel">Cancel</button>
                    ${replaceableLinks.length > 0 ? '<button type="button" class="button button-primary cgt-apply-changes">Apply Selected Changes</button>' : ''}
                </div>
            </div>
        `;
        
        return modalHtml;
    }

    function setupPreviewModalEvents($modal, $backdrop, result) {
        // Close modal events
        $modal.find('.cgt-modal-close, .cgt-modal-cancel').on('click', function() {
            $backdrop.remove();
        });
        
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
            }
        });
        
        // Apply changes event
        $modal.find('.cgt-apply-changes').on('click', function() {
            const selectedReplacements = [];
            
            $modal.find('.cgt-link-checkbox:checked').each(function() {
                selectedReplacements.push({
                    original_url: $(this).data('original-url'),
                    new_url: $(this).data('new-url'),
                    apply: true
                });
            });
            
            if (selectedReplacements.length === 0) {
                showNotification('error', 'No changes selected.');
                return;
            }
            
            if (!confirm(cgt_internal_links_ajax.strings.confirm_apply)) {
                return;
            }
            
            applyLinkChanges(result.post_id, selectedReplacements, $backdrop);
        });
    }

    function applyLinkChanges(postId, replacements, $backdrop) {
        const $applyBtn = $backdrop.find('.cgt-apply-changes');
        $applyBtn.prop('disabled', true).text(cgt_internal_links_ajax.strings.processing);
        
        const applyData = {
            action: 'cgt_apply_link_changes',
            nonce: cgt_internal_links_ajax.nonce,
            post_id: postId,
            replacements: replacements
        };
        
        $.ajax({
            url: cgt_internal_links_ajax.ajax_url,
            type: 'POST',
            data: applyData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    showNotification('success', response.data.message);
                    $backdrop.remove();
                    
                    // Update table to reflect changes applied with replacement info
                    const $row = $('tr[data-post-id="' + postId + '"]');
                    const replacedCount = replacements.length;
                    const now = new Date();
                    const dateStr = now.toISOString().slice(0, 16).replace('T', ' ');
                    const replacedText = '✓ ' + replacedCount + ' links replaced' +
                                        '<br><small style="color: #666;">on ' + dateStr + '</small>';
                    showLinksCount($row, 'replaced', replacedText);
                    
                    // Disable preview button after replacement
                    $row.find('.cgt-preview-changes').prop('disabled', true);
                } else {
                    showNotification('error', response.data || 'Failed to apply changes.');
                }
            },
            error: function(xhr, status, error) {
                showNotification('error', 'Network error: ' + error);
            },
            complete: function() {
                $applyBtn.prop('disabled', false).text('Apply Selected Changes');
            }
        });
    }

    function updateProgress(current, total) {
        const percentage = total > 0 ? Math.round((current / total) * 100) : 0;
        $progressFill.css('width', percentage + '%');
        $progressText.text(percentage + '%');
    }

    function logProgress(message, type) {
        type = type || 'info';
        const timestamp = new Date().toLocaleTimeString();
        const className = 'cgt-log-' + type;
        const logEntry = `<div class="${className}">[${timestamp}] ${escapeHtml(message)}</div>`;
        
        $progressLog.append(logEntry);
        $progressLog.scrollTop($progressLog[0].scrollHeight);
    }

    function showNotification(type, message) {
        const notificationClass = type === 'success' ? 'notice-success' : 'notice-error';
        const $notification = $(`
            <div class="notice ${notificationClass} is-dismissible cgt-notification">
                <p>${escapeHtml(message)}</p>
                <button type="button" class="notice-dismiss">
                    <span class="screen-reader-text">Dismiss this notice.</span>
                </button>
            </div>
        `);
        
        $('.wrap h1').after($notification);
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            $notification.fadeOut(300, function() {
                $(this).remove();
            });
        }, 5000);
        
        // Manual dismiss
        $notification.find('.notice-dismiss').on('click', function() {
            $notification.fadeOut(300, function() {
                $(this).remove();
            });
        });
    }

    function downloadCSV(csvContent, filename) {
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        
        if (link.download !== undefined) {
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', filename);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    }

    function escapeHtml(text) {
        if (typeof text !== 'string') return text;
        
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    function sprintf(str, ...args) {
        return str.replace(/%[sd]/g, function(match) {
            return args.length > 0 ? args.shift() : match;
        });
    }

    // Pagination and per-page functionality
    function setupPaginationFeatures() {
        // Auto-submit form when per_page dropdown changes
        $('#per_page').on('change', function() {
            $(this).closest('form').submit();
        });
        
        // Display current results info if pagination data is available
        if (typeof cgt_internal_links_pagination !== 'undefined') {
            displayResultsInfo();
        }
    }
    
    function displayResultsInfo() {
        const data = cgt_internal_links_pagination;
        const totalPosts = parseInt(data.total_posts) || 0;
        const currentPage = parseInt(data.current_page) || 1;
        const perPage = parseInt(data.per_page) || 20;
        
        if (totalPosts > 0) {
            let resultsText = '';
            
            if (perPage === -1 || perPage >= totalPosts) {
                // Showing all items
                resultsText = 'Showing all ' + totalPosts + ' items';
            } else {
                // Showing paginated items
                const startIndex = ((currentPage - 1) * perPage) + 1;
                const endIndex = Math.min(currentPage * perPage, totalPosts);
                resultsText = 'Showing ' + startIndex + '-' + endIndex + ' of ' + totalPosts + ' items';
            }
            
            // Add results info after the bulk actions if not already present
            if ($('.cgt-results-info').length === 0) {
                const $resultsInfo = $('<div class="cgt-results-info" style="padding: 10px 0; font-style: italic; color: #666;"></div>');
                $resultsInfo.text(resultsText);
                $('.tablenav-pages').after($resultsInfo);
            } else {
                $('.cgt-results-info').text(resultsText);
            }
        }
    }
});