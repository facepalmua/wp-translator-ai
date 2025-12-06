/**
 * Fix Permalinks - Frontend JavaScript
 * Handles scanning and fixing custom permalinks without trailing slashes
 */

jQuery(document).ready(function($) {
    'use strict';

    // Global variables
    let isProcessing = false;
    let stats = {
        scanned: 0,
        needsFix: 0,
        fixed: 0
    };

    // DOM elements
    const $selectAllCheckbox = $('#cgt-select-all-checkbox, #cgt-select-all-header');
    const $postCheckboxes = $('.cgt-post-checkbox');
    const $scanSelectedBtn = $('#cgt-scan-selected');
    const $fixSelectedBtn = $('#cgt-fix-selected');
    const $progressSection = $('.cgt-progress-section');
    const $progressLog = $('#cgt-progress-log');

    // Initialize
    init();

    function init() {
        setupEventListeners();
        updateButtonStates();
        updateSelectionInfo();
    }

    function setupEventListeners() {
        // Select all checkboxes
        $selectAllCheckbox.on('change', handleSelectAll);
        
        // Individual post checkboxes
        $(document).on('change', '.cgt-post-checkbox', handleIndividualSelect);
        
        // Scan selected posts button
        $scanSelectedBtn.on('click', handleScanSelected);
        
        // Fix selected posts button
        $fixSelectedBtn.on('click', handleFixSelected);
        
        // Individual scan buttons
        $(document).on('click', '.cgt-scan-single', handleScanSingle);
        
        // Individual fix buttons
        $(document).on('click', '.cgt-fix-single', handleFixSingle);
    }

    function handleSelectAll() {
        const isChecked = $(this).prop('checked');
        $postCheckboxes.prop('checked', isChecked);
        $selectAllCheckbox.prop('checked', isChecked);
        updateButtonStates();
        updateSelectionInfo();
    }

    function handleIndividualSelect() {
        const totalCheckboxes = $postCheckboxes.length;
        const checkedCheckboxes = $postCheckboxes.filter(':checked').length;
        
        if (checkedCheckboxes === 0) {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
        } else if (checkedCheckboxes === totalCheckboxes) {
            $selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
        } else {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
        }
        
        updateButtonStates();
        updateSelectionInfo();
    }

    function updateButtonStates() {
        const selectedCount = $postCheckboxes.filter(':checked').length;
        
        $scanSelectedBtn.prop('disabled', selectedCount === 0 || isProcessing);
        $fixSelectedBtn.prop('disabled', selectedCount === 0 || isProcessing);
    }

    function updateSelectionInfo() {
        const selectedCount = $postCheckboxes.filter(':checked').length;
        const infoText = selectedCount === 0 
            ? 'No pages selected' 
            : selectedCount === 1 
                ? '1 page selected' 
                : `${selectedCount} pages selected`;
        
        $('.cgt-selection-info').text(infoText);
    }

    function updateStats() {
        $('#cgt-scanned-count').text(stats.scanned);
        $('#cgt-needs-fixing-count').text(stats.needsFix);
        $('#cgt-fixed-count').text(stats.fixed);
    }

    function handleScanSelected() {
        if (isProcessing) return;
        
        const selectedIds = [];
        $postCheckboxes.filter(':checked').each(function() {
            selectedIds.push(parseInt($(this).val()));
        });

        if (selectedIds.length === 0) {
            showNotification('error', 'Please select at least one page to scan.');
            return;
        }

        processBulkScan(selectedIds);
    }

    function handleFixSelected() {
        if (isProcessing) return;
        
        const selectedIds = [];
        $postCheckboxes.filter(':checked').each(function() {
            const $checkbox = $(this);
            const postId = parseInt($checkbox.val());
            const $row = $checkbox.closest('tr');
            const $status = $row.find('.cgt-status');
            
            // Only include pages that need fixing
            if ($status.hasClass('cgt-status-needs-fix')) {
                selectedIds.push(postId);
            }
        });

        if (selectedIds.length === 0) {
            showNotification('error', 'No pages need fixing. Please scan pages first.');
            return;
        }

        if (!confirm(`Fix trailing slashes for ${selectedIds.length} page(s)?\n\nThis will update the custom permalinks to include trailing slashes.`)) {
            return;
        }

        processBulkFix(selectedIds);
    }

    function handleScanSingle() {
        if (isProcessing) return;
        
        const $button = $(this);
        const postId = parseInt($button.data('post-id'));
        
        scanSinglePost(postId, $button);
    }

    function handleFixSingle() {
        if (isProcessing) return;
        
        const $button = $(this);
        const postId = parseInt($button.data('post-id'));
        
        if (!confirm('Fix trailing slash for this page?\n\nThis will update the custom permalink to include a trailing slash.')) {
            return;
        }
        
        fixSinglePost(postId, $button);
    }

    function processBulkScan(postIds) {
        isProcessing = true;
        updateButtonStates();
        
        $progressSection.show();
        $progressLog.empty();
        logProgress('Starting bulk scan...', 'info');
        logProgress(`Processing ${postIds.length} pages in batches of 10...`, 'info');
        
        const total = postIds.length;
        
        // Process posts in batches of 10
        processNextScanBatch(postIds, 0, total);
    }

    function processNextScanBatch(postIds, startIndex, total) {
        if (startIndex >= postIds.length) {
            logProgress(`✓ Bulk scan completed. Scanned ${total} pages.`, 'success');
            isProcessing = false;
            updateButtonStates();
            showNotification('success', `Scanned ${total} page(s) successfully.`);
            return;
        }
        
        // Get next batch of up to 10 posts
        const batchSize = 10;
        const endIndex = Math.min(startIndex + batchSize, postIds.length);
        const batchIds = postIds.slice(startIndex, endIndex);
        const batchNumber = Math.floor(startIndex / batchSize) + 1;
        const totalBatches = Math.ceil(postIds.length / batchSize);
        
        logProgress(`[Batch ${batchNumber}/${totalBatches}] Scanning ${batchIds.length} pages...`, 'info');
        
        scanPostBatch(batchIds, function(result) {
            if (result.success && result.data.results) {
                // Process results for each post in the batch
                result.data.results.forEach(function(postResult, index) {
                    const postId = postResult.post_id;
                    const $row = $('tr[data-post-id="' + postId + '"]');
                    const postTitle = $row.find('strong').first().text();
                    const currentIndex = startIndex + index + 1;
                    
                    if (postResult.success) {
                        updateRowAfterScan($row, postResult.data);
                        
                        if (postResult.data.needs_fix) {
                            logProgress(`[${currentIndex}/${total}] ⚠ "${postTitle}" needs fixing`, 'warning');
                        } else {
                            logProgress(`[${currentIndex}/${total}] ✓ "${postTitle}" is OK`, 'success');
                        }
                    } else {
                        logProgress(`[${currentIndex}/${total}] ✗ Error scanning "${postTitle}": ${postResult.message}`, 'error');
                    }
                });
            } else {
                logProgress(`✗ Batch ${batchNumber} failed: ${result.message || 'Unknown error'}`, 'error');
            }
            
            // Process next batch
            setTimeout(function() {
                processNextScanBatch(postIds, endIndex, total);
            }, 200);
        });
    }

    function processBulkFix(postIds) {
        isProcessing = true;
        updateButtonStates();
        
        $progressSection.show();
        $progressLog.empty();
        logProgress('Starting bulk fix...', 'info');
        logProgress(`Processing ${postIds.length} pages in batches of 10...`, 'info');
        
        const total = postIds.length;
        
        // Process posts in batches of 10
        processNextFixBatch(postIds, 0, total);
    }

    function processNextFixBatch(postIds, startIndex, total) {
        if (startIndex >= postIds.length) {
            logProgress(`✓ Bulk fix completed. Fixed ${total} pages.`, 'success');
            isProcessing = false;
            updateButtonStates();
            showNotification('success', `Fixed ${total} page(s) successfully.`);
            return;
        }
        
        // Get next batch of up to 10 posts
        const batchSize = 10;
        const endIndex = Math.min(startIndex + batchSize, postIds.length);
        const batchIds = postIds.slice(startIndex, endIndex);
        const batchNumber = Math.floor(startIndex / batchSize) + 1;
        const totalBatches = Math.ceil(postIds.length / batchSize);
        
        logProgress(`[Batch ${batchNumber}/${totalBatches}] Fixing ${batchIds.length} pages...`, 'info');
        
        fixPostBatch(batchIds, function(result) {
            if (result.success && result.data.results) {
                // Process results for each post in the batch
                result.data.results.forEach(function(postResult, index) {
                    const postId = postResult.post_id;
                    const $row = $('tr[data-post-id="' + postId + '"]');
                    const postTitle = $row.find('strong').first().text();
                    const currentIndex = startIndex + index + 1;
                    
                    if (postResult.success) {
                        updateRowAfterFix($row, postResult.data);
                        logProgress(`[${currentIndex}/${total}] ✓ Fixed "${postTitle}"`, 'success');
                    } else {
                        logProgress(`[${currentIndex}/${total}] ✗ Error fixing "${postTitle}": ${postResult.message}`, 'error');
                    }
                });
            } else {
                logProgress(`✗ Batch ${batchNumber} failed: ${result.message || 'Unknown error'}`, 'error');
            }
            
            // Process next batch
            setTimeout(function() {
                processNextFixBatch(postIds, endIndex, total);
            }, 200);
        });
    }

    function scanSinglePost(postId, $button) {
        const $row = $button.closest('tr');
        const $statusCell = $row.find('.cgt-status-cell');
        
        // Update UI
        $button.prop('disabled', true).addClass('cgt-loading');
        $statusCell.html('<span class="cgt-status cgt-status-scanning">Scanning...</span>');
        
        scanPost(postId, function(result) {
            $button.prop('disabled', false).removeClass('cgt-loading');
            
            if (result.success) {
                updateRowAfterScan($row, result.data);
                showNotification('success', 'Scan completed.');
            } else {
                $statusCell.html('<span class="cgt-status cgt-status-error">Error</span>');
                showNotification('error', result.message || 'Scan failed.');
            }
        });
    }

    function fixSinglePost(postId, $button) {
        const $row = $button.closest('tr');
        const $statusCell = $row.find('.cgt-status-cell');
        
        // Update UI
        $button.prop('disabled', true).addClass('cgt-loading');
        $statusCell.html('<span class="cgt-status cgt-status-scanning">Fixing...</span>');
        
        fixPost(postId, function(result) {
            $button.prop('disabled', false).removeClass('cgt-loading');
            
            if (result.success) {
                updateRowAfterFix($row, result.data);
                showNotification('success', 'Permalink fixed successfully.');
            } else {
                $statusCell.html('<span class="cgt-status cgt-status-error">Error</span>');
                showNotification('error', result.message || 'Fix failed.');
            }
        });
    }

    function scanPost(postId, callback) {
        // Get the language prefix check option
        const checkLanguagePrefix = $('#cgt-check-language-prefix').is(':checked');
        
        $.ajax({
            url: cgtFixPermalinks.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_scan_permalink',
                nonce: cgtFixPermalinks.nonce,
                post_id: postId,
                check_language_prefix: checkLanguagePrefix ? '1' : '0'
            },
            success: function(response) {
                if (response.success) {
                    // Update stats
                    stats.scanned++;
                    if (response.data.needs_fix) {
                        stats.needsFix++;
                    }
                    updateStats();
                }
                callback(response);
            },
            error: function() {
                callback({
                    success: false,
                    message: 'AJAX request failed'
                });
            }
        });
    }

    function fixPost(postId, callback) {
        // Get the language prefix check option
        const checkLanguagePrefix = $('#cgt-check-language-prefix').is(':checked');
        
        $.ajax({
            url: cgtFixPermalinks.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_fix_permalink',
                nonce: cgtFixPermalinks.nonce,
                post_id: postId,
                check_language_prefix: checkLanguagePrefix ? '1' : '0'
            },
            success: function(response) {
                if (response.success) {
                    // Update stats
                    stats.fixed++;
                    stats.needsFix = Math.max(0, stats.needsFix - 1);
                    updateStats();
                }
                callback(response);
            },
            error: function() {
                callback({
                    success: false,
                    message: 'AJAX request failed'
                });
            }
        });
    }

    function scanPostBatch(postIds, callback) {
        // Get the language prefix check option
        const checkLanguagePrefix = $('#cgt-check-language-prefix').is(':checked');
        
        $.ajax({
            url: cgtFixPermalinks.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_scan_permalink_batch',
                nonce: cgtFixPermalinks.nonce,
                post_ids: postIds,
                check_language_prefix: checkLanguagePrefix ? '1' : '0'
            },
            success: function(response) {
                if (response.success && response.data.results) {
                    // Update stats for all successful scans in batch
                    response.data.results.forEach(function(result) {
                        if (result.success) {
                            stats.scanned++;
                            if (result.data.needs_fix) {
                                stats.needsFix++;
                            }
                        }
                    });
                    updateStats();
                }
                callback(response);
            },
            error: function() {
                callback({
                    success: false,
                    message: 'AJAX request failed'
                });
            }
        });
    }

    function fixPostBatch(postIds, callback) {
        // Get the language prefix check option
        const checkLanguagePrefix = $('#cgt-check-language-prefix').is(':checked');
        
        $.ajax({
            url: cgtFixPermalinks.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_fix_permalink_batch',
                nonce: cgtFixPermalinks.nonce,
                post_ids: postIds,
                check_language_prefix: checkLanguagePrefix ? '1' : '0'
            },
            success: function(response) {
                if (response.success && response.data.results) {
                    // Update stats for all successful fixes in batch
                    response.data.results.forEach(function(result) {
                        if (result.success) {
                            stats.fixed++;
                            stats.needsFix = Math.max(0, stats.needsFix - 1);
                        }
                    });
                    updateStats();
                }
                callback(response);
            },
            error: function() {
                callback({
                    success: false,
                    message: 'AJAX request failed'
                });
            }
        });
    }

    function updateRowAfterScan($row, data) {
        const $statusCell = $row.find('.cgt-status-cell');
        const $actionsCell = $row.find('.cgt-actions-cell');
        const $permalinkValue = $row.find('.cgt-permalink-value');
        
        // Update permalink display with issues info
        let issuesText = '';
        if (data.issues && data.issues.length > 0) {
            const issueLabels = {
                'missing_trailing_slash': 'Missing /',
                'missing_language_prefix': 'Missing ' + (data.language || 'lang') + '/'
            };
            const issuesList = data.issues.map(issue => issueLabels[issue] || issue).join(', ');
            issuesText = '<br><small style="color: #dba617;">Issues: ' + issuesList + '</small>';
        }
        
        $permalinkValue.html(
            '<span>' + data.current_permalink + '</span>' + issuesText +
            (data.suggested_permalink && data.suggested_permalink !== data.current_permalink ? 
                '<br><small style="color: #00a32a;">→ ' + data.suggested_permalink + '</small>' : '')
        );
        
        // Update status
        if (data.needs_fix) {
            const issueCount = data.issues ? data.issues.length : 1;
            $statusCell.html('<span class="cgt-status cgt-status-needs-fix">Needs Fix (' + issueCount + ')</span>');
            
            // Show fix button
            $actionsCell.find('.cgt-scan-single').hide();
            $actionsCell.find('.cgt-fix-single').show();
        } else {
            $statusCell.html('<span class="cgt-status cgt-status-ok">OK</span>');
            
            // Hide fix button
            $actionsCell.find('.cgt-fix-single').hide();
        }
    }

    function updateRowAfterFix($row, data) {
        const $statusCell = $row.find('.cgt-status-cell');
        const $actionsCell = $row.find('.cgt-actions-cell');
        const $permalinkValue = $row.find('.cgt-permalink-value');
        
        // Update permalink display with what was fixed
        let fixedText = '';
        if (data.issues_fixed && data.issues_fixed.length > 0) {
            const fixLabels = {
                'trailing_slash': 'Added /',
                'language_prefix': 'Added ' + (data.language || 'lang') + '/'
            };
            const fixesList = data.issues_fixed.map(issue => fixLabels[issue] || issue).join(' + ');
            fixedText = '<br><small style="color: #046b1f;">Fixed: ' + fixesList + '</small>';
        }
        
        $permalinkValue.html(
            '<span>' + data.new_permalink + '</span>' + fixedText
        );
        
        // Update status
        $statusCell.html('<span class="cgt-status cgt-status-fixed">Fixed</span>');
        
        // Hide all action buttons
        $actionsCell.find('.cgt-scan-single, .cgt-fix-single').hide();
    }

    function logProgress(message, type) {
        type = type || 'info';
        const timestamp = new Date().toLocaleTimeString();
        const cssClass = 'cgt-log-' + type;
        
        $progressLog.append(
            $('<div>').addClass(cssClass).text(`[${timestamp}] ${message}`)
        );
        
        // Auto-scroll to bottom
        $progressLog.scrollTop($progressLog[0].scrollHeight);
    }

    function showNotification(type, message) {
        // Create WordPress-style notice
        const noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
        const $notice = $('<div>')
            .addClass(`notice ${noticeClass} is-dismissible cgt-notification`)
            .html(`<p><strong>${message}</strong></p>`)
            .hide();
        
        // Add dismiss button
        $notice.append('<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>');
        
        // Insert at top of page
        $('.wrap h1').after($notice);
        $notice.slideDown();
        
        // Handle dismiss
        $notice.find('.notice-dismiss').on('click', function() {
            $notice.slideUp(function() {
                $(this).remove();
            });
        });
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            $notice.slideUp(function() {
                $(this).remove();
            });
        }, 5000);
    }
});

