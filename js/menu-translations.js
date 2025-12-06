/**
 * Menu Translations Management - Frontend JavaScript
 * Handles scanning, creation, and management of translated menus
 */

jQuery(document).ready(function($) {
    'use strict';

    // Global variables
    let scanResults = [];
    let selectedMenus = [];
    let isProcessing = false;

    // DOM elements
    const $selectAllCheckbox = $('#cgt-select-all-checkbox, #cgt-select-all-table-checkbox');
    const $menuCheckboxes = $('input[name="cgt-menu-select"]');
    const $scanSelectedBtn = $('#cgt-scan-selected');
    const $createTranslationsBtn = $('#cgt-create-translations');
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
    }

    function setupEventListeners() {
        // Select all checkboxes
        $selectAllCheckbox.on('change', handleSelectAll);
        
        // Individual menu checkboxes
        $(document).on('change', 'input[name="cgt-menu-select"]', handleIndividualSelect);
        
        // Scan selected menus button
        $scanSelectedBtn.on('click', handleScanSelected);
        
        // Create translations button
        $createTranslationsBtn.on('click', handleCreateTranslations);
        
        // Individual scan buttons
        $(document).on('click', '.cgt-scan-menu', handleScanIndividual);
        
        // Individual scan links
        $(document).on('click', '.cgt-scan-individual', handleScanIndividual);
        
        // Manage translations buttons
        $(document).on('click', '.cgt-manage-translations', handleManageTranslations);
    }

    function handleSelectAll() {
        const isChecked = $(this).prop('checked');
        $menuCheckboxes.prop('checked', isChecked);
        updateSelectAllState();
        updateButtonStates();
    }

    function handleIndividualSelect() {
        updateSelectAllState();
        updateButtonStates();
    }

    function updateSelectAllState() {
        const totalCheckboxes = $menuCheckboxes.length;
        const checkedCheckboxes = $menuCheckboxes.filter(':checked').length;
        
        if (checkedCheckboxes === 0) {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
        } else if (checkedCheckboxes === totalCheckboxes) {
            $selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
        } else {
            $selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
        }
    }

    function updateButtonStates() {
        const selectedCount = $menuCheckboxes.filter(':checked').length;
        const hasResults = scanResults.length > 0;
        const hasTranslatableMenus = scanResults.some(result => result.translatable_items > 0);
        
        $scanSelectedBtn.prop('disabled', selectedCount === 0 || isProcessing);
        $createTranslationsBtn.prop('disabled', !hasTranslatableMenus || isProcessing);
    }

    function handleScanSelected() {
        if (isProcessing) return;
        
        selectedMenus = [];
        $menuCheckboxes.filter(':checked').each(function() {
            selectedMenus.push(parseInt($(this).val()));
        });

        if (selectedMenus.length === 0) {
            showNotification('error', cgt_menu_translations_ajax.strings.select_menus);
            return;
        }

        startScanning(selectedMenus);
    }

    function handleScanIndividual(e) {
        e.preventDefault();
        
        if (isProcessing) return;
        
        const menuId = parseInt($(this).data('menu-id'));
        const $button = $(this);
        const $row = $button.closest('tr');
        
        // Update UI for individual scan
        if ($button.hasClass('button')) {
            $button.prop('disabled', true).text(cgt_menu_translations_ajax.strings.scanning);
        }
        showScanStatus($row, 'scanning');
        
        scanSingleMenu(menuId, $button, $row);
    }

    function handleCreateTranslations() {
        if (isProcessing) return;
        
        // Find all menus with translatable items
        const menusWithTranslatableItems = scanResults.filter(result => 
            result.translatable_items > 0 && !result.error
        );
        
        if (menusWithTranslatableItems.length === 0) {
            showNotification('error', 'No translatable menus found in scan results.');
            return;
        }
        
        // Show translation creation modal
        showTranslationCreationModal(menusWithTranslatableItems);
    }

    function handleManageTranslations() {
        const menuId = parseInt($(this).data('menu-id'));
        showMenuManagementModal(menuId);
    }

    function startScanning(menuIds) {
        isProcessing = true;
        scanResults = [];
        
        // Show progress section
        $progressSection.show();
        $resultsSection.hide();
        $progressLog.empty();
        
        // Reset progress
        updateProgress(0, menuIds.length);
        logProgress('Starting menu scanning...');
        
        // Update button states
        updateButtonStates();

        // Prepare AJAX data
        const scanData = {
            action: 'cgt_scan_menu_translations',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_ids: menuIds
        };

        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: scanData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    scanResults = response.data.results;
                    const summary = response.data.summary;
                    
                    logProgress('Scan completed successfully', 'success');
                    logProgress(`Found ${summary.translatable_items} translatable items across ${summary.total_menus} menus`, 'info');
                    
                    // Update progress to 100%
                    updateProgress(menuIds.length, menuIds.length);
                    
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
                isProcessing = false;
                updateButtonStates();
            }
        });
    }

    function scanSingleMenu(menuId, $button, $row) {
        const scanData = {
            action: 'cgt_scan_menu_translations',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_ids: [menuId]
        };

        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: scanData,
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data.results.length > 0) {
                    const result = response.data.results[0];
                    
                    if (result.error) {
                        showScanStatus($row, 'error', result.error);
                        if ($button.hasClass('button')) {
                            $button.text(cgt_menu_translations_ajax.strings.error);
                        }
                    } else {
                        const statusText = sprintf(
                            cgt_menu_translations_ajax.strings.menu_found,
                            result.translatable_items
                        );
                        showScanStatus($row, 'scanned', statusText);
                        
                        // Update scan results
                        const existingIndex = scanResults.findIndex(r => r.menu_id === menuId);
                        if (existingIndex >= 0) {
                            scanResults[existingIndex] = result;
                        } else {
                            scanResults.push(result);
                        }
                    }
                } else {
                    showScanStatus($row, 'error', response.data || 'Scan failed');
                }
            },
            error: function(xhr, status, error) {
                showScanStatus($row, 'error', 'Network error');
            },
            complete: function() {
                if ($button.hasClass('button')) {
                    $button.prop('disabled', false).text('Scan Menu');
                }
                updateButtonStates();
            }
        });
    }

    function updateTableWithResults(results) {
        results.forEach(function(result) {
            const $row = $('tr[data-menu-id="' + result.menu_id + '"]');
            if ($row.length > 0) {
                if (result.error) {
                    showScanStatus($row, 'error', result.error);
                } else {
                    const statusText = sprintf(
                        cgt_menu_translations_ajax.strings.menu_found,
                        result.translatable_items
                    );
                    showScanStatus($row, 'scanned', statusText);
                }
            }
        });
    }

    function showScanStatus($row, status, text) {
        const $scanStatus = $row.find('.cgt-scan-status');
        const $spinner = $scanStatus.find('.spinner');
        const $scanText = $scanStatus.find('.scan-text');
        
        $spinner.hide();
        
        switch (status) {
            case 'scanning':
                $spinner.show();
                $scanText.text(cgt_menu_translations_ajax.strings.scanning);
                break;
            case 'scanned':
                $scanText.text(text || cgt_menu_translations_ajax.strings.scanned);
                break;
            case 'error':
                $scanText.html('<span style="color: red;">' + (text || cgt_menu_translations_ajax.strings.error) + '</span>');
                break;
            default:
                $scanText.text(text || 'Not scanned');
        }
    }

    function showResultsSummary(summary) {
        const $summaryDiv = $('#cgt-results-summary');
        
        let summaryHtml = '<div class="cgt-summary-stats">';
        summaryHtml += '<div class="stat-item"><strong>Menus Scanned:</strong> ' + summary.total_menus + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Total Items:</strong> ' + summary.total_items + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Translatable Items:</strong> ' + summary.translatable_items + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Internal Links:</strong> ' + summary.internal_links + '</div>';
        summaryHtml += '<div class="stat-item"><strong>Menus with Translations:</strong> ' + summary.menus_with_translations + '</div>';
        summaryHtml += '</div>';
        
        if (summary.by_type && Object.keys(summary.by_type).length > 0) {
            summaryHtml += '<div class="cgt-type-breakdown"><h4>Breakdown by Type:</h4>';
            for (const [type, count] of Object.entries(summary.by_type)) {
                if (count > 0) {
                    summaryHtml += '<div class="type-stat">';
                    summaryHtml += '<strong>' + type.charAt(0).toUpperCase() + type.slice(1) + ':</strong> ' + count + ' items';
                    summaryHtml += '</div>';
                }
            }
            summaryHtml += '</div>';
        }
        
        $summaryDiv.html(summaryHtml);
        $resultsSection.show();
    }

    function showTranslationCreationModal(menus) {
        // Create modal HTML
        const modalHtml = createTranslationCreationModalHtml(menus);
        
        // Create backdrop
        const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
        const $modal = $(modalHtml);
        
        $backdrop.append($modal);
        $('body').append($backdrop);
        
        // Setup modal event handlers
        setupTranslationCreationModalEvents($modal, $backdrop, menus);
    }

    function createTranslationCreationModalHtml(menus) {
        let modalHtml = `
            <div class="cgt-modal cgt-translation-creation-modal">
                <div class="cgt-modal-header">
                    <h3>🔄 Create Menu Translations</h3>
                    <button type="button" class="cgt-modal-close">&times;</button>
                </div>
                <div class="cgt-modal-body">
                    <div class="cgt-creation-summary">
                        <p><strong>Ready to create translations for ${menus.length} menu(s)</strong></p>
                        <p>This will create translated copies of your menus with updated internal links.</p>
                    </div>
                    
                    <div class="cgt-translation-settings">
                        <h4>Translation Settings:</h4>
                        <div class="cgt-setting-item">
                            <label><strong>Menu Title Translation:</strong></label>
                            <select id="cgt-menu-title-method" class="cgt-title-method-select">
                                <option value="page_title" selected>Use Translated Page Titles</option>
                                <option value="ai_translate">Translate Custom Labels with AI</option>
                                <option value="both">Use Page Titles + AI for Custom Labels</option>
                                <option value="keep_original">Keep Original Titles</option>
                            </select>
                            <p class="description">
                                <small>
                                    <strong>Page Titles:</strong> Uses the title from the translated page (recommended)<br>
                                    <strong>AI Translate:</strong> Translates menu labels using AI (for custom labels)<br>
                                    <strong>Both:</strong> Uses page titles when available, AI for custom labels<br>
                                    <strong>Keep Original:</strong> Doesn't translate menu titles
                                </small>
                            </p>
                        </div>
                    </div>
                    
                    <div class="cgt-menus-list">
                        <h4>Menus to Translate:</h4>
        `;
        
        menus.forEach((menu, index) => {
            modalHtml += `
                <div class="cgt-menu-item">
                    <div class="cgt-menu-header">
                        <input type="checkbox" id="menu-${index}" class="cgt-menu-checkbox" 
                               data-menu-id="${menu.menu_id}" checked />
                        <label for="menu-${index}">
                            <strong>${escapeHtml(menu.menu_name)}</strong>
                            (${menu.translatable_items} translatable items)
                        </label>
                    </div>
                    <div class="cgt-menu-details">
                        <div class="cgt-language-selection">
                            <label>Target Languages:</label>
                            <div class="cgt-language-checkboxes">
                                <label><input type="checkbox" value="es" checked> Spanish (ES)</label>
                                <label><input type="checkbox" value="fr"> French (FR)</label>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        });
        
        modalHtml += `
                    </div>
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-modal-cancel">Cancel</button>
                    <button type="button" class="button button-primary cgt-create-selected">Create Translations</button>
                </div>
            </div>
        `;
        
        return modalHtml;
    }

    function setupTranslationCreationModalEvents($modal, $backdrop, menus) {
        // Close modal events
        $modal.find('.cgt-modal-close, .cgt-modal-cancel').on('click', function() {
            $backdrop.remove();
        });
        
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
            }
        });
        
        // Create translations event
        $modal.find('.cgt-create-selected').on('click', function() {
            const selectedCreations = [];
            const titleMethod = $modal.find('#cgt-menu-title-method').val() || 'page_title';
            
            $modal.find('.cgt-menu-checkbox:checked').each(function() {
                const menuId = $(this).data('menu-id');
                const $menuItem = $(this).closest('.cgt-menu-item');
                const selectedLanguages = [];
                
                $menuItem.find('.cgt-language-checkboxes input:checked').each(function() {
                    selectedLanguages.push($(this).val());
                });
                
                if (selectedLanguages.length > 0) {
                    selectedCreations.push({
                        menu_id: menuId,
                        languages: selectedLanguages
                    });
                }
            });
            
            if (selectedCreations.length === 0) {
                showNotification('error', 'No menus or languages selected.');
                return;
            }
            
            if (!confirm(cgt_menu_translations_ajax.strings.confirm_create)) {
                return;
            }
            
            // Save title translation method setting
            saveTitleTranslationMethod(titleMethod, function() {
                createMenuTranslations(selectedCreations, $backdrop);
            });
        });
    }

    function createMenuTranslations(creations, $backdrop) {
        const $createBtn = $backdrop.find('.cgt-create-selected');
        $createBtn.prop('disabled', true).text(cgt_menu_translations_ajax.strings.processing);
        
        // Show progress
        $progressSection.show();
        $progressLog.empty();
        logProgress('Starting menu translation creation...', 'info');
        
        let totalOperations = 0;
        creations.forEach(creation => {
            totalOperations += creation.languages.length;
        });
        
        let completedOperations = 0;
        
        // Process each creation sequentially
        processMenuCreations(creations, 0, 0, totalOperations, completedOperations, function(success) {
            $backdrop.remove();
            isProcessing = false;
            updateButtonStates();
            
            if (success) {
                showNotification('success', 'Menu translations created successfully.');
                // Refresh the page to show new translations
                setTimeout(() => {
                    window.location.reload();
                }, 2000);
            } else {
                showNotification('error', 'Some translations failed to create. Check the log for details.');
            }
        });
    }

    function processMenuCreations(creations, creationIndex, languageIndex, totalOperations, completedOperations, callback) {
        if (creationIndex >= creations.length) {
            // All done
            logProgress('All menu translations completed', 'success');
            updateProgress(totalOperations, totalOperations);
            callback(true);
            return;
        }
        
        const creation = creations[creationIndex];
        
        if (languageIndex >= creation.languages.length) {
            // Move to next creation
            processMenuCreations(creations, creationIndex + 1, 0, totalOperations, completedOperations, callback);
            return;
        }
        
        const menuId = creation.menu_id;
        const language = creation.languages[languageIndex];
        
        logProgress(`Creating ${language.toUpperCase()} translation for menu ID ${menuId}...`, 'info');
        updateProgress(completedOperations + 1, totalOperations);
        
        const createData = {
            action: 'cgt_create_translated_menu',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_id: menuId,
            target_language: language
        };
        
        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: createData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    logProgress(`✓ Created ${language.toUpperCase()} menu: "${response.data.translated_menu_name}"`, 'success');
                } else {
                    logProgress(`✗ Failed to create ${language.toUpperCase()} menu: ${response.data}`, 'error');
                }
            },
            error: function(xhr, status, error) {
                logProgress(`✗ Network error creating ${language.toUpperCase()} menu: ${error}`, 'error');
            },
            complete: function() {
                // Move to next language
                processMenuCreations(creations, creationIndex, languageIndex + 1, totalOperations, completedOperations + 1, callback);
            }
        });
    }

    function showMenuManagementModal(menuId) {
        // Get menu translation status first
        const statusData = {
            action: 'cgt_get_menu_translation_status',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_id: menuId
        };

        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: statusData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    const modalHtml = createMenuManagementModalHtml(menuId, response.data);
                    const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
                    const $modal = $(modalHtml);
                    
                    $backdrop.append($modal);
                    $('body').append($backdrop);
                    
                    setupMenuManagementModalEvents($modal, $backdrop, menuId);
                } else {
                    showNotification('error', 'Failed to get menu status: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                showNotification('error', 'Network error: ' + error);
            }
        });
    }

    function createMenuManagementModalHtml(menuId, statusData) {
        const menuName = $(`tr[data-menu-id="${menuId}"] .menu-title`).text() || 'Unknown Menu';
        
        let modalHtml = `
            <div class="cgt-modal cgt-menu-management-modal">
                <div class="cgt-modal-header">
                    <h3>⚙️ Manage Translations: ${escapeHtml(menuName)}</h3>
                    <button type="button" class="cgt-modal-close">&times;</button>
                </div>
                <div class="cgt-modal-body">
                    <div class="cgt-management-summary">
                        <p><strong>Menu ID:</strong> ${menuId}</p>
                        <p><strong>Available Languages:</strong> ${statusData.available_languages.join(', ')}</p>
                    </div>
                    
                    <div class="cgt-translations-list">
                        <h4>Translation Status:</h4>
        `;
        
        for (const [language, status] of Object.entries(statusData.translation_status)) {
            modalHtml += `
                <div class="cgt-translation-item">
                    <div class="cgt-translation-header">
                        <strong>${language.toUpperCase()}:</strong>
                        ${status.exists ? 
                            `<span style="color: #46b450;">✓ ${status.menu_name}</span>` : 
                            '<span style="color: #dc3232;">○ Not created</span>'
                        }
                    </div>
                    <div class="cgt-translation-actions">
                        ${status.exists ? 
                            `<button type="button" class="button cgt-delete-translation" data-menu-id="${status.menu_id}" data-language="${language}">Delete</button>` :
                            `<button type="button" class="button button-primary cgt-create-single-translation" data-original-menu-id="${menuId}" data-language="${language}">Create</button>`
                        }
                    </div>
                </div>
            `;
        }
        
        modalHtml += `
                    </div>
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-modal-close">Close</button>
                </div>
            </div>
        `;
        
        return modalHtml;
    }

    function setupMenuManagementModalEvents($modal, $backdrop, menuId) {
        // Close modal events
        $modal.find('.cgt-modal-close').on('click', function() {
            $backdrop.remove();
        });
        
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
            }
        });
        
        // Create single translation
        $modal.find('.cgt-create-single-translation').on('click', function() {
            const originalMenuId = $(this).data('original-menu-id');
            const language = $(this).data('language');
            
            createSingleTranslation(originalMenuId, language, $(this), $backdrop);
        });
        
        // Delete translation
        $modal.find('.cgt-delete-translation').on('click', function() {
            const translatedMenuId = $(this).data('menu-id');
            const language = $(this).data('language');
            
            if (confirm(`Are you sure you want to delete the ${language.toUpperCase()} translation?`)) {
                deleteSingleTranslation(translatedMenuId, language, $(this), $backdrop);
            }
        });
    }

    function createSingleTranslation(originalMenuId, language, $button, $backdrop) {
        $button.prop('disabled', true).text(cgt_menu_translations_ajax.strings.creating_menu);
        
        const createData = {
            action: 'cgt_create_translated_menu',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_id: originalMenuId,
            target_language: language
        };
        
        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: createData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    showNotification('success', cgt_menu_translations_ajax.strings.menu_created);
                    $backdrop.remove();
                    // Refresh translation status
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showNotification('error', 'Creation failed: ' + response.data);
                    $button.prop('disabled', false).text('Create');
                }
            },
            error: function(xhr, status, error) {
                showNotification('error', 'Network error: ' + error);
                $button.prop('disabled', false).text('Create');
            }
        });
    }

    function deleteSingleTranslation(translatedMenuId, language, $button, $backdrop) {
        $button.prop('disabled', true).text('Deleting...');
        
        const deleteData = {
            action: 'cgt_delete_translated_menu',
            nonce: cgt_menu_translations_ajax.nonce,
            menu_id: translatedMenuId
        };
        
        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: deleteData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    showNotification('success', 'Translation deleted successfully');
                    $backdrop.remove();
                    // Refresh page
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    showNotification('error', 'Deletion failed: ' + response.data);
                    $button.prop('disabled', false).text('Delete');
                }
            },
            error: function(xhr, status, error) {
                showNotification('error', 'Network error: ' + error);
                $button.prop('disabled', false).text('Delete');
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

    function saveTitleTranslationMethod(method, callback) {
        const saveData = {
            action: 'cgt_save_menu_title_method',
            nonce: cgt_menu_translations_ajax.nonce,
            method: method
        };

        $.ajax({
            url: cgt_menu_translations_ajax.ajax_url,
            type: 'POST',
            data: saveData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    logProgress('✓ Title translation method saved: ' + method, 'success');
                    if (typeof callback === 'function') {
                        callback();
                    }
                } else {
                    showNotification('warning', 'Failed to save settings, but continuing with translation...');
                    if (typeof callback === 'function') {
                        callback();
                    }
                }
            },
            error: function(xhr, status, error) {
                showNotification('warning', 'Failed to save settings, but continuing with translation...');
                if (typeof callback === 'function') {
                    callback();
                }
            }
        });
    }
});