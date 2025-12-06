jQuery(document).ready(function($) {
    let isScanning = false;
    let isTranslating = false;
    let currentStringId = null;
    let selectedStrings = [];
    
    // Initialize event handlers
    initializeEventHandlers();
    
    // Check if there's a string_id parameter in URL for individual translation
    const urlParams = new URLSearchParams(window.location.search);
    const stringId = urlParams.get('string_id');
    if (stringId && urlParams.get('tab') === 'translate') {
        loadStringForIndividualTranslation(stringId);
    }
    
    function initializeEventHandlers() {
        // Scan tab handlers
        $('#cgt-select-all-plugins').on('click', selectAllPlugins);
        $('#cgt-deselect-all-plugins').on('click', deselectAllPlugins);
        $('#cgt-string-scan-form').on('submit', handleScanSubmit);
        
        // Translate tab handlers
        $('#cgt-load-strings').on('click', loadStringsForTranslation);
        $('#cgt-select-all-strings').on('change', handleSelectAllStrings);
        $('#cgt-bulk-translate-selected').on('click', handleBulkTranslate);
        
        // Individual translation handlers
        $(document).on('click', '.cgt-translate-string', handleIndividualTranslate);
        $('#cgt-gpt-translate-single').on('click', handleGPTTranslateSingle);
        $('#cgt-save-translation').on('click', handleSaveTranslation);
        $('#cgt-cancel-translation').on('click', handleCancelTranslation);
        
        // Export/Import handlers
        $('#cgt-export-form').on('submit', handleExportSubmit);
        $('#cgt-import-form').on('submit', handleImportSubmit);
        
        // Stats handlers
        $('#cgt-cleanup-deprecated').on('click', handleCleanupDeprecated);
        
        // Inline editing handlers
        $(document).on('click', '.cgt-editable-translation', handleEditTranslationInline);
        $(document).on('click', '.cgt-save-inline', handleSaveInlineTranslation);
        $(document).on('click', '.cgt-cancel-inline', handleCancelInlineEdit);
        
        // Sync to theme files handler
        $('#cgt-sync-to-theme-files').on('click', handleSyncToThemeFiles);
        
        // Delete string handler
        $(document).on('click', '.cgt-delete-string', handleDeleteString);
    }
    
    // Scan functionality
    function selectAllPlugins() {
        $('input[name=\"scan_plugins[]\"]').prop('checked', true);
    }
    
    function deselectAllPlugins() {
        $('input[name=\"scan_plugins[]\"]').prop('checked', false);
    }
    
    function handleScanSubmit(e) {
        e.preventDefault();
        
        if (isScanning) {
            return;
        }
        
        if (!confirm(cgtStringTranslate.strings.confirmScan)) {
            return;
        }
        
        startStringScan();
    }
    
    function startStringScan() {
        isScanning = true;
        
        // Update UI
        $('#cgt-start-scan').prop('disabled', true).text(cgtStringTranslate.strings.scanInProgress);
        $('#cgt-scan-progress').show();
        $('#cgt-scan-results').hide();
        
        // Animate progress bar
        let progress = 0;
        const progressInterval = setInterval(function() {
            progress += 2;
            if (progress <= 90) { // Don't complete until we get response
                $('#cgt-scan-progress .cgt-progress-fill').css('width', progress + '%');
                $('#cgt-scan-progress .cgt-progress-text').text('Scanning... ' + progress + '%');
            }
        }, 200);
        
        // Collect form data
        const formData = new FormData($('#cgt-string-scan-form')[0]);
        formData.append('action', 'cgt_scan_strings');
        formData.append('nonce', cgtStringTranslate.nonce);
        
        console.log('Starting scan with form data:', Object.fromEntries(formData.entries()));
        
        // Start scan
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            timeout: 300000, // 5 minutes timeout
            success: function(response) {
                console.log('Scan response:', response);
                clearInterval(progressInterval);
                $('#cgt-scan-progress .cgt-progress-fill').css('width', '100%');
                $('#cgt-scan-progress .cgt-progress-text').text('Scan completed!');
                
                if (response.success) {
                    displayScanResults(response.data);
                } else {
                    showNotification('Scan failed: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error('Scan error:', xhr, status, error);
                clearInterval(progressInterval);
                let errorMessage = 'Scan failed: ';
                
                if (status === 'timeout') {
                    errorMessage += 'Request timed out. Try scanning fewer plugins or contact support.';
                } else if (xhr.status === 500) {
                    errorMessage += 'Server error (500). Check server logs or try with fewer options.';
                } else {
                    errorMessage += error || 'Unknown error';
                }
                
                showNotification(errorMessage, 'error');
            },
            complete: function() {
                isScanning = false;
                $('#cgt-start-scan').prop('disabled', false).text('Start Scan');
                setTimeout(() => {
                    $('#cgt-scan-progress').hide();
                }, 2000);
            }
        });
    }
    
    function displayScanResults(data) {
        const resultsHtml = `
            <div class=\"cgt-scan-summary\">
                <h4>Scan Summary</h4>
                <ul>
                    <li><strong>Strings Found:</strong> ${data.stats.total_strings}</li>
                    <li><strong>Files Scanned:</strong> ${data.stats.total_files}</li>
                    <li><strong>Sources:</strong> ${data.stats.plugins_count}</li>
                    <li><strong>New Strings:</strong> ${data.saved}</li>
                    <li><strong>Updated Strings:</strong> ${data.updated}</li>
                </ul>
            </div>
            
            <div class=\"cgt-scan-details\">
                <h4>Files by Type</h4>
                <ul>
                    ${Object.entries(data.stats.files_by_type).map(([type, count]) => 
                        `<li><strong>${type.toUpperCase()}:</strong> ${count} files</li>`
                    ).join('')}
                </ul>
            </div>
            
            <div class=\"cgt-scan-actions\">
                <a href=\"?page=cgt-string-translate&tab=manage\" class=\"button button-primary\">
                    View Scanned Strings
                </a>
            </div>
        `;
        
        $('#cgt-scan-results-content').html(resultsHtml);
        $('#cgt-scan-results').show();
        
        showNotification(`Scan completed! Found ${data.stats.total_strings} translatable strings.`, 'success');
    }
    
    // Translation functionality
    function loadStringsForTranslation() {
        const textDomain = $('#cgt-bulk-text-domain').val();
        const sourceType = $('#cgt-bulk-source-type').val();
        const targetLanguage = $('#cgt-target-language').val();
        
        if (!targetLanguage) {
            alert(cgtStringTranslate.strings.selectLanguage);
            return;
        }
        
        // Show loading state
        $('#cgt-load-strings').prop('disabled', true).text('Loading...');
        
        console.log('Loading strings with:', {
            textDomain: textDomain,
            sourceType: sourceType,
            targetLanguage: targetLanguage
        });
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_load_strings_for_translation',
                nonce: cgtStringTranslate.nonce,
                text_domain: textDomain,
                source_type: sourceType,
                target_language: targetLanguage,
                has_translation: 'no' // Only untranslated strings
            },
            success: function(response) {
                console.log('Load strings response:', response);
                if (response.success) {
                    displayStringsForTranslation(response.data.strings);
                } else {
                    showNotification('Failed to load strings: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error('Load strings error:', xhr, status, error);
                showNotification('Failed to load strings: ' + error, 'error');
            },
            complete: function() {
                $('#cgt-load-strings').prop('disabled', false).text('Load Strings');
            }
        });
    }
    
    function displayStringsForTranslation(strings) {
        if (strings.length === 0) {
            $('#cgt-strings-content').html(`
                <div class="cgt-no-strings">
                    <p><strong>No untranslated strings found for the selected criteria.</strong></p>
                    <p>This could mean:</p>
                    <ul>
                        <li>All strings for this language are already translated</li>
                        <li>No strings have been scanned for the selected text domain/source</li>
                        <li>Try scanning for strings first on the "Scan & Import" tab</li>
                    </ul>
                    <a href="?page=cgt-string-translate&tab=scan" class="button">Go to Scan Tab</a>
                </div>
            `);
            $('#cgt-strings-for-translation').show();
            return;
        }
        
        let stringsHtml = '<div class=\"cgt-strings-grid\">';
        
        strings.forEach(function(string) {
            stringsHtml += `
                <div class=\"cgt-string-item\" data-string-id=\"${string.string_id}\">
                    <label class=\"cgt-string-checkbox\">
                        <input type=\"checkbox\" class=\"cgt-string-select\" value=\"${string.string_id}\">
                        <div class=\"cgt-string-content\">
                            <div class=\"cgt-string-text\">${escapeHtml(string.original_string)}</div>
                            <div class=\"cgt-string-meta\">
                                <span class=\"source\">${string.source_name}</span>
                                <span class=\"domain\">${string.text_domain}</span>
                                ${string.context ? `<span class=\"context\">${escapeHtml(string.context)}</span>` : ''}
                            </div>
                        </div>
                    </label>
                </div>
            `;
        });
        
        stringsHtml += '</div>';
        
        $('#cgt-strings-content').html(stringsHtml);
        $('#cgt-strings-for-translation').show();
        
        // Update select all checkbox handler
        $(document).off('change', '.cgt-string-select').on('change', '.cgt-string-select', updateSelectedStrings);
    }
    
    function handleSelectAllStrings() {
        const isChecked = $(this).is(':checked');
        $('.cgt-string-select').prop('checked', isChecked);
        updateSelectedStrings();
    }
    
    function updateSelectedStrings() {
        selectedStrings = $('.cgt-string-select:checked').map(function() {
            return $(this).val();
        }).get();
        
        $('#cgt-bulk-translate-selected').prop('disabled', selectedStrings.length === 0);
        
        // Update select all checkbox state
        const totalStrings = $('.cgt-string-select').length;
        const checkedStrings = $('.cgt-string-select:checked').length;
        
        $('#cgt-select-all-strings').prop('indeterminate', checkedStrings > 0 && checkedStrings < totalStrings);
        $('#cgt-select-all-strings').prop('checked', checkedStrings === totalStrings);
    }
    
    function handleBulkTranslate() {
        if (selectedStrings.length === 0) {
            alert(cgtStringTranslate.strings.selectStrings);
            return;
        }
        
        const targetLanguage = $('#cgt-target-language').val();
        if (!targetLanguage) {
            alert(cgtStringTranslate.strings.selectLanguage);
            return;
        }
        
        if (!confirm(cgtStringTranslate.strings.confirmBulkTranslate)) {
            return;
        }
        
        startBulkTranslation(selectedStrings, targetLanguage);
    }
    
    function startBulkTranslation(stringIds, targetLanguage) {
        isTranslating = true;
        
        // Update UI
        $('#cgt-bulk-translate-selected').prop('disabled', true).text(cgtStringTranslate.strings.translationInProgress);
        $('#cgt-translation-progress').show();
        $('.cgt-string-item').addClass('translating');
        
        let completedCount = 0;
        const totalCount = stringIds.length;
        
        // Update progress
        function updateProgress() {
            const percentage = Math.round((completedCount / totalCount) * 100);
            $('#cgt-translation-progress .cgt-progress-fill').css('width', percentage + '%');
            $('#cgt-translation-progress .cgt-progress-text').text(`Translating... ${completedCount}/${totalCount} (${percentage}%)`);
        }
        
        updateProgress();
        
        // Process strings in batches
        const batchSize = 5;
        let currentBatch = 0;
        
        function processBatch() {
            const startIndex = currentBatch * batchSize;
            const endIndex = Math.min(startIndex + batchSize, stringIds.length);
            const batchIds = stringIds.slice(startIndex, endIndex);
            
            if (batchIds.length === 0) {
                // All done
                finishBulkTranslation();
                return;
            }
            
            $.ajax({
                url: cgtStringTranslate.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'cgt_bulk_translate_strings',
                    nonce: cgtStringTranslate.nonce,
                    string_ids: batchIds,
                    target_language: targetLanguage
                },
                success: function(response) {
                    if (response.success) {
                        // Mark strings as completed
                        batchIds.forEach(function(stringId) {
                            $(`.cgt-string-item[data-string-id=\"${stringId}\"]`).addClass('translated');
                        });
                        
                        completedCount += batchIds.length;
                        updateProgress();
                        
                        // Process next batch
                        currentBatch++;
                        setTimeout(processBatch, 1000); // Small delay between batches
                    } else {
                        showNotification('Translation batch failed: ' + (response.data || 'Unknown error'), 'error');
                        // Continue with next batch anyway
                        completedCount += batchIds.length;
                        updateProgress();
                        currentBatch++;
                        setTimeout(processBatch, 1000);
                    }
                },
                error: function(xhr, status, error) {
                    showNotification('Translation batch failed: ' + error, 'error');
                    // Continue with next batch anyway
                    completedCount += batchIds.length;
                    updateProgress();
                    currentBatch++;
                    setTimeout(processBatch, 1000);
                }
            });
        }
        
        // Start processing
        processBatch();
    }
    
    function finishBulkTranslation() {
        isTranslating = false;
        
        $('#cgt-bulk-translate-selected').prop('disabled', false).text('Translate Selected');
        $('#cgt-translation-progress').hide();
        $('.cgt-string-item').removeClass('translating');
        
        showNotification(`Bulk translation completed! Translated ${selectedStrings.length} strings.`, 'success');
        
        // Reload strings to show updated state
        setTimeout(loadStringsForTranslation, 2000);
    }
    
    // Individual translation
    function handleIndividualTranslate(e) {
        e.preventDefault();
        
        currentStringId = $(this).data('string-id');
        const originalString = $(this).closest('tr').find('td:first strong').text();
        
        // Check if we're on the translate tab, if not redirect
        const currentTab = new URLSearchParams(window.location.search).get('tab');
        if (currentTab !== 'translate') {
            // Redirect to translate tab with pre-filled data
            const newUrl = window.location.pathname + '?page=cgt-string-translate&tab=translate&string_id=' + currentStringId;
            window.location.href = newUrl;
            return;
        }
        
        // Load the full string details via AJAX instead of using table data
        loadStringForIndividualTranslation(currentStringId);
    }
    
    function handleGPTTranslateSingle() {
        const targetLanguage = $('#cgt-target-language').val();
        if (!targetLanguage) {
            alert(cgtStringTranslate.strings.selectLanguage);
            return;
        }
        
        $('#cgt-gpt-translate-single').prop('disabled', true).text('Translating...');
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_translate_single_string',
                nonce: cgtStringTranslate.nonce,
                string_id: currentStringId,
                target_language: targetLanguage
            },
            success: function(response) {
                if (response.success) {
                    $('#cgt-translation-text').val(response.data.translation);
                    showNotification('Translation generated successfully!', 'success');
                } else {
                    showNotification('Translation failed: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                showNotification('Translation failed: ' + error, 'error');
            },
            complete: function() {
                $('#cgt-gpt-translate-single').prop('disabled', false).text('Translate with GPT');
            }
        });
    }
    
    function handleSaveTranslation() {
        const translation = $('#cgt-translation-text').val().trim();
        const targetLanguage = $('#cgt-target-language').val();
        
        if (!translation) {
            alert('Please enter a translation.');
            return;
        }
        
        if (!targetLanguage) {
            alert(cgtStringTranslate.strings.selectLanguage);
            return;
        }
        
        $('#cgt-save-translation').prop('disabled', true).text('Saving...');
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_save_string_translation',
                nonce: cgtStringTranslate.nonce,
                string_id: currentStringId,
                target_language: targetLanguage,
                translation: translation
            },
            success: function(response) {
                if (response.success) {
                    showNotification('Translation saved successfully!', 'success');
                    $('#cgt-individual-translate-form').hide();
                    
                    // Update the row to show translation exists
                    const $row = $(`.cgt-translate-string[data-string-id=\"${currentStringId}\"]`).closest('tr');
                    const $translationCount = $row.find('.translation-count');
                    $translationCount.text(parseInt($translationCount.text()) + 1);
                    
                    // Add language tag if not exists
                    const $languageTags = $row.find('.translation-languages');
                    if (!$languageTags.find(`.language-tag:contains(\"${targetLanguage}\")`).length) {
                        $languageTags.append(`<span class=\"language-tag\">${targetLanguage}</span>`);
                    }
                } else {
                    showNotification('Save failed: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                showNotification('Save failed: ' + error, 'error');
            },
            complete: function() {
                $('#cgt-save-translation').prop('disabled', false).text('Save Translation');
            }
        });
    }
    
    function handleCancelTranslation() {
        $('#cgt-individual-translate-form').hide();
        currentStringId = null;
    }
    
    // Export functionality
    function handleExportSubmit(e) {
        e.preventDefault();
        
        const language = $('#cgt-export-language').val();
        const textDomain = $('#cgt-export-text-domain').val();
        const format = $('#cgt-export-format').val();
        
        if (!language) {
            alert('Please select a language to export.');
            return;
        }
        
        // Create download link
        const params = new URLSearchParams({
            action: 'cgt_export_translations',
            nonce: cgtStringTranslate.nonce,
            language: language,
            text_domain: textDomain,
            format: format
        });
        
        const downloadUrl = cgtStringTranslate.ajaxUrl + '?' + params.toString();
        
        // Trigger download
        const link = document.createElement('a');
        link.href = downloadUrl;
        link.download = `translations-${language}.${format}`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        showNotification('Export started. Download should begin shortly.', 'success');
    }
    
    // Import functionality
    function handleImportSubmit(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        formData.append('action', 'cgt_import_translations');
        
        $('#cgt-import-results').hide();
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    $('#cgt-import-results').html(`
                        <div class=\"notice notice-success\">
                            <p><strong>Import successful!</strong></p>
                            <ul>
                                <li>Imported: ${response.data.imported} translations</li>
                                <li>Updated: ${response.data.updated} translations</li>
                                <li>Skipped: ${response.data.skipped} translations</li>
                            </ul>
                        </div>
                    `).show();
                    
                    // Reset form
                    $('#cgt-import-form')[0].reset();
                } else {
                    $('#cgt-import-results').html(`
                        <div class=\"notice notice-error\">
                            <p><strong>Import failed:</strong> ${response.data || 'Unknown error'}</p>
                        </div>
                    `).show();
                }
            },
            error: function(xhr, status, error) {
                $('#cgt-import-results').html(`
                    <div class=\"notice notice-error\">
                        <p><strong>Import failed:</strong> ${error}</p>
                    </div>
                `).show();
            }
        });
    }
    
    // Cleanup functionality
    function handleCleanupDeprecated() {
        if (!confirm('This will mark old unused strings as deprecated. Continue?')) {
            return;
        }
        
        $(this).prop('disabled', true).text('Cleaning up...');
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_cleanup_deprecated_strings',
                nonce: cgtStringTranslate.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotification(`Cleanup completed! Marked ${response.data.updated} strings as deprecated.`, 'success');
                    setTimeout(() => location.reload(), 2000);
                } else {
                    showNotification('Cleanup failed: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                showNotification('Cleanup failed: ' + error, 'error');
            },
            complete: function() {
                $('#cgt-cleanup-deprecated').prop('disabled', false).text('Cleanup Deprecated Strings');
            }
        });
    }
    
    // Display individual translation form with string and existing translations
    function displayIndividualTranslationForm(string, translations) {
        // Clear any existing content first
        $('.cgt-string-context').remove();
        $('.cgt-existing-translations').remove();
        
        $('#cgt-original-text').text(string.original_string);
        
        // Show string context and details
        let contextHtml = `
            <div class="cgt-string-context">
                <div class="cgt-string-details">
                    <span class="cgt-string-source">${escapeHtml(string.source_name)}</span>
                    <span class="cgt-string-file">${escapeHtml(string.source_file)}:${string.line_number}</span>
                    ${string.context ? `<span class="cgt-string-ctx">Context: ${escapeHtml(string.context)}</span>` : ''}
                </div>
            </div>
        `;
        $('#cgt-original-text').after(contextHtml);
        
        // Display existing translations if any
        if (translations && translations.length > 0) {
            let translationsHtml = `
                <div class="cgt-existing-translations">
                    <h4>Existing Translations:</h4>
                    <div class="cgt-translations-list">
            `;
            
            translations.forEach(function(translation) {
                const methodClass = 'cgt-method-' + translation.translation_method;
                const statusClass = 'cgt-status-' + translation.status;
                translationsHtml += `
                    <div class="cgt-translation-item ${methodClass} ${statusClass}" data-translation-id="${translation.id}">
                        <div class="cgt-translation-header">
                            <strong class="cgt-language">${translation.language_code.toUpperCase()}</strong>
                            <span class="cgt-method">${translation.translation_method}</span>
                            <span class="cgt-date">${new Date(translation.updated_at).toLocaleDateString()}</span>
                            <button type="button" class="button button-small cgt-edit-translation" data-language="${translation.language_code}">Edit</button>
                        </div>
                        <div class="cgt-translation-text">${escapeHtml(translation.translated_string)}</div>
                    </div>
                `;
            });
            
            translationsHtml += `
                    </div>
                </div>
            `;
            
            $('.cgt-translation-input').before(translationsHtml);
            
            // Add event handlers for edit buttons
            $('.cgt-edit-translation').on('click', function() {
                const language = $(this).data('language');
                const translationText = $(this).closest('.cgt-translation-item').find('.cgt-translation-text').text();
                
                // Set the language and fill the text area
                $('#cgt-target-language').val(language);
                $('#cgt-translation-text').val(translationText);
                
                // Scroll to input area
                $('html, body').animate({
                    scrollTop: $('.cgt-translation-input').offset().top - 100
                }, 500);
            });
        }
        
        // Clear any previous content and show form
        $('#cgt-translation-text').val('');
        $('#cgt-individual-translate-form').show();
    }
    
    // Load string for individual translation from URL parameter
    function loadStringForIndividualTranslation(stringId) {
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_get_string_details',
                nonce: cgtStringTranslate.nonce,
                string_id: stringId
            },
            success: function(response) {
                if (response.success && response.data) {
                    const data = response.data;
                    const string = data.string;
                    const translations = data.translations || [];
                    
                    displayIndividualTranslationForm(string, translations);
                    currentStringId = stringId;
                    
                    // Scroll to form
                    const $form = $('#cgt-individual-translate-form');
                    if ($form.length && $form.offset()) {
                        $('html, body').animate({
                            scrollTop: $form.offset().top - 100
                        }, 500);
                    }
                } else {
                    showNotification('Failed to load string: ' + (response.data || 'String not found'), 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error('Load string error:', xhr, status, error);
                showNotification('Failed to load string: ' + error, 'error');
            }
        });
    }
    
    // Utility functions
    function showNotification(message, type = 'success') {
        const notificationClass = type === 'success' ? 'notice-success' : 'notice-error';
        const notification = $(`
            <div class=\"notice ${notificationClass} is-dismissible cgt-notification\">
                <p>${message}</p>
                <button type=\"button\" class=\"notice-dismiss\">
                    <span class=\"screen-reader-text\">Dismiss this notice.</span>
                </button>
            </div>
        `);
        
        $('.wrap h1').after(notification);
        
        // Auto dismiss after 5 seconds
        setTimeout(() => {
            notification.fadeOut(500, function() {
                $(this).remove();
            });
        }, 5000);
        
        // Manual dismiss
        notification.find('.notice-dismiss').on('click', function() {
            notification.fadeOut(500, function() {
                $(this).remove();
            });
        });
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    // Inline editing functions
    function handleEditTranslationInline(e) {
        const element = e.target;
        const item = $(element).closest('.translation-item-inline');
        const textSpan = item.find('.translation-text');
        const input = item.find('.translation-edit-input');
        const actions = item.find('.translation-actions');
        
        // Hide text, show input and actions
        textSpan.hide();
        input.show().focus().select();
        actions.show();
    }
    
    function handleSaveInlineTranslation(e) {
        const element = e.target;
        const item = $(element).closest('.translation-item-inline');
        const translationId = item.data('translation-id');
        const input = item.find('.translation-edit-input');
        const newTranslation = input.val().trim();
        
        // Debug logging
        console.log('Translation ID:', translationId);
        console.log('New Translation:', newTranslation);
        console.log('Item data:', item.data());
        
        if (!newTranslation) {
            alert('Translation cannot be empty');
            return;
        }
        
        if (!translationId) {
            alert('Translation ID is missing');
            return;
        }
        
        // Show loading state
        $(element).text('Saving...').prop('disabled', true);
        
        const postData = {
            action: 'cgt_update_translation_inline',
            translation_id: translationId,
            translation: newTranslation,
            nonce: cgtStringTranslate.nonce
        };
        
        console.log('Sending data:', postData);
        
        $.post(ajaxurl, postData, function(response) {
            if (response.success) {
                // Update the display text
                const textSpan = item.find('.translation-text');
                textSpan.text(newTranslation);
                
                // Hide input and actions, show text
                handleCancelInlineEdit({target: element});
                
                // Show success notification
                showNotification('Translation updated successfully!', 'success');
            } else {
                alert('Error: ' + (response.data || 'Failed to update translation'));
            }
        }).fail(function() {
            alert('Network error occurred');
        }).always(function() {
            $(element).text('Save').prop('disabled', false);
        });
    }
    
    function handleCancelInlineEdit(e) {
        const element = e.target;
        const item = $(element).closest('.translation-item-inline');
        const textSpan = item.find('.translation-text');
        const input = item.find('.translation-edit-input');
        const actions = item.find('.translation-actions');
        
        // Reset input to original value
        input.val(input.prop('defaultValue'));
        
        // Show text, hide input and actions
        textSpan.show();
        input.hide();
        actions.hide();
    }
    
    // Sync to theme files functionality
    function handleSyncToThemeFiles(e) {
        e.preventDefault();
        
        const textDomain = $('#cgt-sync-text-domain').val();
        const languageCode = $('#cgt-sync-language').val();
        
        if (!textDomain) {
            alert('Please select a text domain to sync.');
            return;
        }
        
        if (!languageCode) {
            alert('Please select a language to sync.');
            return;
        }
        
        // Show progress
        $('#cgt-sync-progress').show();
        $('#cgt-sync-result').html('');
        $('#cgt-sync-to-theme-files').prop('disabled', true);
        
        // Prepare data for AJAX request
        const data = {
            action: 'cgt_sync_to_theme_files',
            nonce: cgtStringTranslate.nonce,
            text_domain: textDomain,
            language_code: languageCode
        };
        
        // Make AJAX request
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: data,
            timeout: 60000, // 60 second timeout
            success: function(response) {
                $('#cgt-sync-progress').hide();
                $('#cgt-sync-to-theme-files').prop('disabled', false);
                
                if (response.success) {
                    showSyncSuccess(response.data);
                } else {
                    showSyncError(response.data || 'Sync failed');
                }
            },
            error: function(xhr, status, error) {
                $('#cgt-sync-progress').hide();
                $('#cgt-sync-to-theme-files').prop('disabled', false);
                
                let errorMessage = 'Request failed';
                if (status === 'timeout') {
                    errorMessage = 'Request timed out. The sync might still be in progress.';
                } else if (xhr.responseJSON && xhr.responseJSON.data) {
                    errorMessage = xhr.responseJSON.data;
                } else {
                    errorMessage = `${status}: ${error}`;
                }
                
                showSyncError(errorMessage);
            }
        });
    }
    
    function showSyncSuccess(data) {
        const html = `
            <div class="notice notice-success" style="padding: 10px; margin: 0;">
                <p><strong>✅ Sync Completed Successfully!</strong></p>
                <ul style="margin: 10px 0; padding-left: 20px;">
                    <li>Text Domain: <strong>${data.text_domain}</strong></li>
                    <li>Language: <strong>${data.language}</strong></li>
                    <li>Translations: <strong>${data.translation_count}</strong></li>
                    <li>PO File: <code>${data.po_file}</code></li>
                    <li>MO File: <code>${data.mo_file}</code></li>
                </ul>
                <p><em>Your theme translations should now be active! Visit your site in Spanish to see the translated strings.</em></p>
            </div>
        `;
        $('#cgt-sync-result').html(html);
    }
    
    function showSyncError(error) {
        const html = `
            <div class="notice notice-error" style="padding: 10px; margin: 0;">
                <p><strong>❌ Sync Failed</strong></p>
                <p>${error}</p>
                <p><em>Please check the logs for more details or try again.</em></p>
            </div>
        `;
        $('#cgt-sync-result').html(html);
    }
    
    // Delete string functionality
    function handleDeleteString(e) {
        e.preventDefault();
        
        const button = $(this);
        const stringId = button.data('string-id');
        const stringText = button.data('string-text');
        
        if (!stringId) {
            alert('String ID is missing');
            return;
        }
        
        // Confirm deletion
        const confirmMessage = stringText 
            ? `Are you sure you want to delete the string "${stringText}..." and ALL its translations? This action cannot be undone.`
            : 'Are you sure you want to delete this string and ALL its translations? This action cannot be undone.';
            
        if (!confirm(confirmMessage)) {
            return;
        }
        
        // Show loading state
        button.prop('disabled', true).text('Deleting...');
        
        $.ajax({
            url: cgtStringTranslate.ajaxUrl,
            type: 'POST',
            data: {
                action: 'cgt_delete_string',
                nonce: cgtStringTranslate.nonce,
                string_id: stringId
            },
            success: function(response) {
                if (response.success) {
                    // Remove the entire row from the UI
                    const row = button.closest('tr');
                    row.fadeOut(500, function() {
                        $(this).remove();
                        
                        // Update results count if visible
                        const resultInfo = $('.cgt-results-info p');
                        if (resultInfo.length) {
                            const currentText = resultInfo.text();
                            const matches = currentText.match(/Showing (\d+) of (\d+)/);
                            if (matches) {
                                const currentShowing = parseInt(matches[1]);
                                const currentTotal = parseInt(matches[2]);
                                resultInfo.text(`Showing ${currentShowing - 1} of ${currentTotal - 1} strings`);
                            }
                        }
                    });
                    
                    showNotification('String and all translations deleted successfully!', 'success');
                } else {
                    showNotification('Delete failed: ' + (response.data || 'Unknown error'), 'error');
                    button.prop('disabled', false).text('Delete');
                }
            },
            error: function(xhr, status, error) {
                showNotification('Delete failed: ' + error, 'error');
                button.prop('disabled', false).text('Delete');
            }
        });
    }
});