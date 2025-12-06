jQuery(document).ready(function($) {
    let isTranslating = false;
    let translationQueue = [];
    let currentTranslationIndex = 0;
    let translationOptions = [];
    let onTranslationCompleteCallback = null;
    
    // Progress tracking for multi-phase translation (parent pages + selected pages)
    let totalTranslationWork = 0;
    let completedTranslationWork = 0;
    
    // Multithreading settings
    let useMultithreading = false;
    let maxConcurrentWorkers = 10;

    // Initialize event handlers
    initializeEventHandlers();
    
    // Initialize multithreading manager if available
    if (typeof window.cgtMultithread !== 'undefined') {
        window.cgtMultithread.init({
            maxWorkers: maxConcurrentWorkers,
            onProgress: updateMultithreadProgress,
            onComplete: onMultithreadComplete,
            onError: onMultithreadError
        });
    }
    
    // Initialize select all checkbox state
    updateSelectAllCheckbox();

    function initializeEventHandlers() {
        // Select all/deselect all functionality with parent-first prioritization
        $('#cgt-select-all').on('click', function() {
            $('input[name="cgt-post-select"]').prop('checked', true);
            
            // Show notification about parent-first ordering
            const selectedCount = $('input[name="cgt-post-select"]:checked').length;
            if (selectedCount > 1) {
                logProgress(`Selected all ${selectedCount} posts. Parent pages will be translated first to maintain proper URL hierarchy.`, 'info');
            }
            
            updateStartButtonState();
            updateBulkDeleteButtonState();
        });

        $('#cgt-deselect-all').on('click', function() {
            $('input[name="cgt-post-select"]').prop('checked', false);
            updateStartButtonState();
            updateBulkDeleteButtonState();
        });

        $('#cgt-select-all-checkbox').on('change', function() {
            const isChecked = $(this).is(':checked');
            $('input[name="cgt-post-select"]').prop('checked', isChecked);
            
            // Show notification about parent-first ordering when selecting all
            if (isChecked) {
                const selectedCount = $('input[name="cgt-post-select"]:checked').length;
                if (selectedCount > 1) {
                    logProgress(`Selected all ${selectedCount} posts. Parent pages will be translated first to maintain proper URL hierarchy.`, 'info');
                }
            }
            
            updateStartButtonState();
            updateBulkDeleteButtonState();
        });

        // Range selection support with shift+click
        let lastChecked = null;
        
        $(document).on('click', 'input[name="cgt-post-select"]', function(e) {
            const $this = $(this);
            const $checkboxes = $('input[name="cgt-post-select"]');
            
            if (e.shiftKey && lastChecked !== null) {
                // Find the range between the last checked and current checkbox
                const currentIndex = $checkboxes.index($this);
                const lastIndex = $checkboxes.index(lastChecked);
                
                const startIndex = Math.min(currentIndex, lastIndex);
                const endIndex = Math.max(currentIndex, lastIndex);
                
                // Set all checkboxes in the range to the same state as the last checked
                const shouldCheck = lastChecked.prop('checked');
                
                for (let i = startIndex; i <= endIndex; i++) {
                    $checkboxes.eq(i).prop('checked', shouldCheck);
                }
                
                // Visual feedback for range selection
                showRangeSelectionFeedback(startIndex, endIndex);
            }
            
            // Update the last checked reference
            lastChecked = $this;
            
            updateStartButtonState();
            updateSelectAllCheckbox();
            updateBulkDeleteButtonState();
        });

        // Target language selection
        $('#cgt-target-language').on('change', function() {
            updateStartButtonState();
        });

        // Translation options
        $('input[type="checkbox"][id^="cgt-translate-"]').on('change', function() {
            updateStartButtonState();
        });

        // Force legacy content option
        $('#cgt-force-legacy-content').on('change', function() {
            updateStartButtonState();
        });

        // Multithreading toggle
        $('#cgt-use-multithreading').on('change', function() {
            useMultithreading = $(this).is(':checked');
            updateMultithreadingSettings();
        });

        // Concurrent workers slider
        $('#cgt-max-workers').on('input change', function() {
            const value = parseInt($(this).val());
            maxConcurrentWorkers = Math.max(1, Math.min(10, value));
            $('#cgt-max-workers-display').text(maxConcurrentWorkers);
            
            if (typeof window.cgtMultithread !== 'undefined') {
                window.cgtMultithread.maxConcurrentWorkers = maxConcurrentWorkers;
            }
        });

        // Translation options that affect multithreading
        $('input[type="checkbox"][id^="cgt-translate-"]').on('change', function() {
            updateStartButtonState();
        });

        // Start translation button
        $('#cgt-start-translation').on('click', function() {
            if (!isTranslating) {
                startBulkTranslation();
            }
        });

        // Bulk delete button
        $('#cgt-bulk-delete').on('click', function() {
            if (!isTranslating) {
                startBulkDelete();
            }
        });

        // Search functionality
        $('#cgt-search-btn').on('click', function() {
            performSearch();
        });

        $('#cgt-search-input').on('keypress', function(e) {
            if (e.which === 13) { // Enter key
                performSearch();
            }
        });

        $('#cgt-post-type-filter').on('change', function() {
            performSearch();
        });

        $('#cgt-per-page-filter').on('change', function() {
            performSearch();
        });

        $('#cgt-clear-search').on('click', function() {
            $('#cgt-search-input').val('');
            $('#cgt-post-type-filter').val(null).trigger('change'); // Clear multiple selections
            performSearch();
        });

        // Delete post functionality
        $(document).on('click', '.cgt-delete-post', function(e) {
            e.preventDefault();
            
            const postId = $(this).data('post-id');
            const postTitle = $(this).data('post-title');
            const $row = $(this).closest('tr');
            
            showDeleteConfirmationModal(postId, postTitle, $row);
        });
    }

    function updateSelectAllCheckbox() {
        const totalCheckboxes = $('input[name="cgt-post-select"]').length;
        const checkedCheckboxes = $('input[name="cgt-post-select"]:checked').length;
        const selectAllCheckbox = $('#cgt-select-all-checkbox');

        if (checkedCheckboxes === 0) {
            selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
        } else if (checkedCheckboxes === totalCheckboxes) {
            selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
        } else {
            selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
        }
    }

    function performSearch() {
        const searchTerm = $('#cgt-search-input').val().trim();
        const postTypeFilter = $('#cgt-post-type-filter').val(); // This will be an array for multiple select
        const perPageFilter = $('#cgt-per-page-filter').val();
        
        // Build URL with search parameters
        const currentUrl = new URL(window.location.href);
        const params = new URLSearchParams(currentUrl.search);
        
        // Remove pagination when searching
        params.delete('paged');
        
        if (searchTerm) {
            params.set('search', searchTerm);
        } else {
            params.delete('search');
        }
        
        if (postTypeFilter && postTypeFilter.length > 0) {
            // Join multiple selected post types with commas
            params.set('post_type_filter', postTypeFilter.join(','));
        } else {
            params.delete('post_type_filter');
        }
        
        if (perPageFilter && perPageFilter !== '100') {
            params.set('per_page', perPageFilter);
        } else {
            params.delete('per_page');
        }
        
        // Preserve tab parameter if it exists
        const currentTab = params.get('tab');
        if (currentTab) {
            params.set('tab', currentTab);
        }
        
        // Redirect to new URL
        window.location.href = currentUrl.pathname + '?' + params.toString();
    }

    function updateStartButtonState() {
        const selectedPosts = $('input[name="cgt-post-select"]:checked').length;
        const targetLanguage = $('#cgt-target-language').val();
        const selectedOptions = $('input[type="checkbox"][id^="cgt-translate-"]:checked').length;

        const canStart = selectedPosts > 0 && targetLanguage && selectedOptions > 0 && !isTranslating;
        $('#cgt-start-translation').prop('disabled', !canStart);
    }

    function updateBulkDeleteButtonState() {
        const selectedPosts = $('input[name="cgt-post-select"]:checked').length;
        const canDelete = selectedPosts > 0 && !isTranslating;
        $('#cgt-bulk-delete').prop('disabled', !canDelete);
    }

    function startBulkTranslation() {
        const selectedPosts = $('input[name="cgt-post-select"]:checked').map(function() {
            return $(this).val();
        }).get();

        const sourceLang = $('#cgt-source-language').val();
        const targetLang = $('#cgt-target-language').val();

        // Get selected translation options
        translationOptions = [];
        $('input[type="checkbox"][id^="cgt-translate-"]:checked').each(function() {
            const optionId = $(this).attr('id').replace('cgt-translate-', '');
            // Skip the in-place option as it's handled separately
            if (optionId !== 'in-place') {
                translationOptions.push(optionId);
            }
        });

        // Check if in-place translation is selected
        const inPlaceTranslation = $('#cgt-translate-in-place').is(':checked');

        if (selectedPosts.length === 0 || !targetLang || translationOptions.length === 0) {
            alert('Please select posts, target language, and translation options.');
            return;
        }

        // Show confirmation for in-place translation since it replaces original content
        if (inPlaceTranslation) {
            const confirmMessage = 'WARNING: In-place translation will REPLACE the original content of the selected pages with translated content. This action cannot be undone.\n\nDo you want to continue?';
            if (!confirm(confirmMessage)) {
                return;
            }
        }

        // Check for parent page hierarchy before starting translation using new batch method
        checkParentPagesHierarchyBatch(selectedPosts, targetLang, function(parentCheckResults) {
            if (parentCheckResults.has_untranslated_parents) {
                showParentPageModal(parentCheckResults, function(userChoice, parentData) {
                    if (userChoice === 'proceed') {
                        startTranslationProcess(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
                    } else if (userChoice === 'translate_parents') {
                        translateParentPagesFirst(parentData, selectedPosts, sourceLang, targetLang);
                    }
                });
            } else {
                // No parent page issues, proceed directly
                startTranslationProcess(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
            }
        });
    }

    function startTranslationProcess(selectedPosts, sourceLang, targetLang, inPlaceTranslation = false) {
        // Clear bulk parent cache to prevent duplicates during this bulk operation
        clearBulkParentCache();
        
        // Check if we should use multithreading
        if (useMultithreading && typeof window.cgtMultithread !== 'undefined' && selectedPosts.length > 1) {
            startMultithreadedTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
            return;
        }
        
        // Fall back to sequential processing
        startSequentialTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
    }

    function startSequentialTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation = false) {
        // Prepare translation queue - one entry per post with all options
        translationQueue = [];
        selectedPosts.forEach(postId => {
            translationQueue.push({
                postId: postId,
                options: translationOptions, // Array of all selected options
                sourceLang: sourceLang,
                targetLang: targetLang,
                inPlace: inPlaceTranslation, // Whether to translate in place or create duplicate
                newPostId: null // Will be set after creating the copy (only for duplicated posts)
            });
        });

        // Start translation process
        isTranslating = true;
        currentTranslationIndex = 0;
        
        // Initialize progress tracking for single-phase translation
        totalTranslationWork = 0;
        completedTranslationWork = 0;
        
        // Show progress area and setup UI
        setupTranslationUI('Sequential Translation');
        
        // Start first translation
        processNextTranslation();
    }

    async function startMultithreadedTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation = false) {
        if (typeof window.cgtDependencyManager === 'undefined') {
            logProgress('Dependency manager not available, falling back to basic multithreading', 'warning');
            
            if (typeof window.cgtMultithread === 'undefined') {
                logProgress('Multithreading manager not available, falling back to sequential', 'warning');
                startSequentialTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
                return;
            }

            // Fallback to basic multithreading (without dependency management)
            startBasicMultithreadedTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
            return;
        }

        // Start translation process with dependency management
        isTranslating = true;
        
        // Show progress area and setup UI
        setupTranslationUI(`Dependency-Aware Multithreaded Translation (${maxConcurrentWorkers} workers)`);
        
        logProgress('Initializing dependency-aware multithreaded translation...', 'info');
        
        try {
            // Initialize dependency manager
            window.cgtDependencyManager.onComplete = onMultithreadComplete;
            window.cgtDependencyManager.onProgress = updateMultithreadProgress;
            window.cgtDependencyManager.onError = onMultithreadError;
            window.cgtDependencyManager.maxConcurrentWorkers = maxConcurrentWorkers;
            
            // Analyze dependencies
            const analysis = await window.cgtDependencyManager.initialize(
                selectedPosts, 
                sourceLang, 
                targetLang, 
                translationOptions, 
                inPlaceTranslation
            );
            
            if (!analysis.success) {
                throw new Error('Failed to analyze dependencies');
            }
            
            logProgress(`Dependency analysis complete. ${analysis.totalTasks} total tasks identified.`, 'info');
            
            if (analysis.parentDependencies) {
                logProgress('Parent page dependencies detected. Processing in correct order...', 'warning');
            }
            
            // Start dependency-aware translation
            const success = await window.cgtDependencyManager.start();
            
            if (!success) {
                throw new Error('Failed to start dependency-aware translation');
            }
            
        } catch (error) {
            logProgress(`Dependency-aware translation failed: ${error.message}`, 'error');
            logProgress('Falling back to sequential translation...', 'warning');
            startSequentialTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
        }
    }

    function startBasicMultithreadedTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation = false) {
        // Show warning about potential issues
        logProgress('WARNING: Using basic multithreading without dependency management. This may cause issues with parent-child page relationships.', 'warning');
        
        // Show progress area and setup UI
        setupTranslationUI(`Basic Multithreaded Translation (${maxConcurrentWorkers} workers) - NO DEPENDENCY MANAGEMENT`);
        
        logProgress(`Starting basic multithreaded translation with ${maxConcurrentWorkers} concurrent workers`, 'info');
        
        // Start basic multithreaded process
        const success = window.cgtMultithread.startBulkTranslation(
            selectedPosts, 
            sourceLang, 
            targetLang, 
            translationOptions, 
            inPlaceTranslation
        );
        
        if (!success) {
            logProgress('Failed to start basic multithreaded translation', 'error');
            startSequentialTranslation(selectedPosts, sourceLang, targetLang, inPlaceTranslation);
        }
    }

    function setupTranslationUI(mode) {
        // Show progress area
        $('#cgt-translation-progress').show();
        $('#cgt-translation-mode').text(mode);
        updateProgressDisplay();
        
        // Disable form elements
        $('.cgt-translation-settings input, .cgt-translation-settings select').prop('disabled', true);
        $('#cgt-start-translation').text('Translating...').prop('disabled', true);

        // Show page refresh warning
        showTranslationInProgressNotification();
        
        // Add page unload protection
        addPageUnloadProtection();
    }

    function processNextTranslation() {
        if (currentTranslationIndex >= translationQueue.length) {
            // All translations completed
            completeTranslation();
            return;
        }

        const currentTask = translationQueue[currentTranslationIndex];
        const postTitle = $('input[name="cgt-post-select"][value="' + currentTask.postId + '"]')
            .closest('tr').find('td:nth-child(2) .post-title').text();

        logProgress('Starting translation for: ' + postTitle);

        // Create a new post copy first (only once per post)
        if (!currentTask.newPostId) {
            createPostCopy(currentTask.postId, currentTask.targetLang, currentTask.inPlace, function(newPostId) {
                if (newPostId) {
                    currentTask.newPostId = newPostId;
                    // Start translating all selected elements for this post
                    translateAllElements(currentTask, 0);
                } else {
                    logProgress('Error: Failed to create copy for post ' + currentTask.postId, 'error');
                    currentTranslationIndex++;
                    processNextTranslation();
                }
            });
        } else {
            // Post copy already exists, translate remaining elements
            translateAllElements(currentTask, 0);
        }
    }

    function translateAllElements(task, elementIndex) {
        if (elementIndex >= task.options.length) {
            // All elements translated for this post, finalize Polylang integration
            logProgress('Completed all translations for post ' + task.postId + ', finalizing...', 'success');
            
            // Finalize the translation (set up Polylang properly)
            finalizeTranslation(task, function() {
                currentTranslationIndex++;
                
                // Update multi-phase progress tracking if applicable
                if (totalTranslationWork > 0) {
                    completedTranslationWork++;
                }
                
                updateProgressDisplay();
                
                // Add delay before next post
                setTimeout(function() {
                    processNextTranslation();
                }, 1000);
            });
            return;
        }

        const element = task.options[elementIndex];
        const postTitle = $('input[name="cgt-post-select"][value="' + task.postId + '"]')
            .closest('tr').find('td:nth-child(2) .post-title').text();

        logProgress('Translating ' + element + ' for: ' + postTitle);

        translateElement(task.newPostId, element, task.sourceLang, task.targetLang, function(success) {
            if (success) {
                logProgress('Successfully translated ' + element + ' for post ' + task.postId, 'success');
            } else {
                logProgress('Error translating ' + element + ' for post ' + task.postId, 'error');
            }
            
            // Move to next element for this post
            setTimeout(function() {
                translateAllElements(task, elementIndex + 1);
            }, 500);
        });
    }

    function createPostCopy(originalPostId, targetLang, inPlace, callback) {
        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_create_post_copy',
                nonce: cgt_bulk_ajax.bulk_nonce,
                post_id: originalPostId,
                target_lang: targetLang,
                inPlace: inPlace
            },
            success: function(response) {
                if (response.success) {
                    callback(response.data.new_post_id);
                } else {
                    logProgress('Error creating post copy: ' + response.data, 'error');
                    callback(null);
                }
            },
            error: function(xhr, status, error) {
                logProgress('AJAX Error creating post copy: ' + error, 'error');
                callback(null);
            }
        });
    }

    function translateElement(postId, element, sourceLang, targetLang, callback) {
        const actionMap = {
            'title': 'cgt_translate_title',
            'content': 'cgt_translate_blocks_individually',
            'excerpt': 'cgt_translate_excerpt',
            'url': 'cgt_translate_url',
            'acf': 'cgt_translate_acf',
            'yoast': 'cgt_translate_yoast'
        };

        // Check if legacy content translation is forced
        const forceLegacyContent = $('#cgt-force-legacy-content').is(':checked');
        
        let action = actionMap[element];
        
        // Override content action if legacy content is forced
        if (element === 'content' && forceLegacyContent) {
            action = 'cgt_translate_legacy_content';
            logProgress(`Force legacy content translation enabled for post ${postId}`, 'info');
        }
        
        if (!action) {
            logProgress('Unknown translation element: ' + element, 'error');
            callback(false);
            return;
        }

        logProgress(`Starting ${element} translation for post ${postId}...`, 'info');

        // Handle content translation - use JavaScript for non-legacy, WordPress AJAX for legacy
        if (element === 'content') {
            if (forceLegacyContent) {
                // LEGACY: Use WordPress AJAX for forced legacy content (unchanged)
                translateContentWithStreaming(postId, sourceLang, targetLang, action, function(success) {
                    logProgress(`Legacy content translation for post ${postId}: ${success ? 'SUCCESS' : 'FAILED'}`, success ? 'success' : 'error');
                    callback(success);
                });
            } else {
                // NEW: Use JavaScript for non-legacy content (bypasses WordPress HTTP timeout)
                translateContentWithJavaScript(postId, sourceLang, targetLang, function(success) {
                    logProgress(`JavaScript content translation for post ${postId}: ${success ? 'SUCCESS' : 'FAILED'}`, success ? 'success' : 'error');
                    callback(success);
                });
            }
        } else {
            // Standard AJAX for other elements
            $.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: action,
                    nonce: cgt_bulk_ajax.translate_nonce,
                    post_id: postId,
                    source_lang: sourceLang,
                    target_lang: targetLang
                },
                timeout: 180000, // 3 minutes timeout for non-content translations
                success: function(response) {
                    const success = response && response.success;
                    logProgress(`${element} translation for post ${postId}: ${success ? 'SUCCESS' : 'FAILED'}`, success ? 'success' : 'error');
                    if (!success && response && response.data) {
                        logProgress(`${element} error details: ${response.data}`, 'error');
                    }
                    callback(success);
                },
                error: function(xhr, status, error) {
                    logProgress('AJAX Error translating ' + element + ': ' + error, 'error');
                    logProgress(`${element} translation for post ${postId}: FAILED (AJAX Error)`, 'error');
                    
                    // If this is a critical error, ensure we clean up protection
                    if (isTranslating && translationQueue.length > 0 && currentTranslationIndex >= translationQueue.length - 1) {
                        setTimeout(function() {
                            if (isTranslating) {
                                logProgress('Multiple translation errors detected. Cleaning up...', 'error');
                                finishTranslationProcess();
                            }
                        }, 5000);
                    }
                    
                    callback(false);
                }
            });
        }
    }

    function updateProgressDisplay() {
        let progress;
        
        if (totalTranslationWork > 0) {
            // Multi-phase translation: use total work calculation
            progress = (completedTranslationWork / totalTranslationWork) * 100;
        } else {
            // Single-phase translation: use current queue
            progress = (currentTranslationIndex / translationQueue.length) * 100;
        }
        
        $('#cgt-progress-fill').css('width', progress + '%');
        $('#cgt-progress-text').text(Math.round(progress) + '%');
    }

    function logProgress(message, type = 'info') {
        const timestamp = new Date().toLocaleTimeString();
        const className = type === 'error' ? 'error' : (type === 'success' ? 'success' : 'info');
        const logEntry = '<div class="' + className + '">[' + timestamp + '] ' + message + '</div>';
        $('#cgt-progress-log').append(logEntry);
        $('#cgt-progress-log').scrollTop($('#cgt-progress-log')[0].scrollHeight);
    }

    function finalizeTranslation(task, callback) {
        logProgress('Finalizing Polylang integration for post ' + task.postId + '...', 'info');
        
        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_finalize_translation',
                nonce: cgt_bulk_ajax.bulk_nonce,
                new_post_id: task.newPostId,
                original_post_id: task.postId,
                target_lang: task.targetLang
            },
            success: function(response) {
                if (response.success) {
                    logProgress('Polylang integration completed for post ' + task.postId, 'success');
                } else {
                    logProgress('Error finalizing translation: ' + response.data, 'error');
                }
                callback();
            },
            error: function(xhr, status, error) {
                logProgress('AJAX Error finalizing translation: ' + error, 'error');
                callback();
            }
        });
    }

    function completeTranslation() {
        isTranslating = false;
        logProgress('Bulk translation completed!', 'success');
        
        // Update the translation status in the table without refreshing
        updateTableTranslationStatus();
        
        // If there's a callback (for parent page translation), execute it
        if (onTranslationCompleteCallback && typeof onTranslationCompleteCallback === 'function') {
            const callback = onTranslationCompleteCallback;
            onTranslationCompleteCallback = null; // Clear callback before executing
            callback();
            return; // Don't reset the form yet if we have more work to do
        }
        
        // All translation work is truly complete - clean up everything
        finishTranslationProcess();
    }

    function finishTranslationProcess() {
        // Force set isTranslating to false to ensure all protection is removed
        isTranslating = false;
        
        // Remove page unload protection
        removePageUnloadProtection();
        
        // Hide translation in progress notification
        hideTranslationInProgressNotification();
        
        // Reset progress tracking
        totalTranslationWork = 0;
        completedTranslationWork = 0;
        
        // Clear any remaining callbacks
        onTranslationCompleteCallback = null;
        
        // Re-enable form elements
        $('.cgt-translation-settings input, .cgt-translation-settings select').prop('disabled', false);
        $('#cgt-start-translation').text('Start Translation').prop('disabled', false);
        
        // Clear selection and reset form
        $('input[name="cgt-post-select"]').prop('checked', false);
        updateSelectAllCheckbox();
        updateStartButtonState();
        updateBulkDeleteButtonState();
        
        logProgress('Translation process fully completed. You can now start a new translation or review the translated posts.', 'success');
    }

    function updateTableTranslationStatus() {
        // Update the translation status for processed posts in the table
        translationQueue.forEach(function(task) {
            if (task.newPostId) {
                const row = $('input[name="cgt-post-select"][value="' + task.postId + '"]').closest('tr');
                const statusCell = row.find('td:last-child');
                const editLink = '/wp-admin/post.php?post=' + task.newPostId + '&action=edit';
                const originalLink = '/wp-admin/post.php?post=' + task.postId + '&action=edit';
                
                statusCell.html(
                    '<span class="cgt-translation-status translated">' +
                    '<span class="dashicons dashicons-yes-alt"></span> ' +
                    '<a href="' + editLink + '" target="_blank">Edit <span class="dashicons dashicons-external"></span></a>' +
                    '<br><small>' +
                    '<a href="' + originalLink + '" target="_blank" class="cgt-original-link">' +
                    '<span class="dashicons dashicons-arrow-left-alt2"></span> Original' +
                    '</a>' +
                    '</small>' +
                    '</span>'
                );
            }
        });
    }

    // Add CSS for log styling
    // Function to handle content translation with streaming support
    function translateContentWithStreaming(postId, sourceLang, targetLang, action, callback) {
        const xhr = new XMLHttpRequest();
        let responseBuffer = '';
        
        xhr.open('POST', cgt_bulk_ajax.ajax_url, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        
        // Handle streaming response
        xhr.onprogress = function() {
            const newData = xhr.responseText.substring(responseBuffer.length);
            responseBuffer = xhr.responseText;
            
            if (newData) {
                const lines = newData.split('\n');
                lines.forEach(function(line) {
                    if (line.trim()) {
                        try {
                            const data = JSON.parse(line);
                            if (data.type === 'progress' && data.message) {
                                logProgress('Content: ' + data.message, 'info');
                            } else if (data.type === 'block_progress') {
                                // Handle block progress updates
                                const progressMsg = data.block_name + ' (' + data.current + '/' + data.total + ' - ' + data.percentage + '%)';
                                logProgress('Content: ' + progressMsg, 'info');
                            } else if (data.type === 'error') {
                                logProgress('Content Error: ' + data.message, 'error');
                            } else if (data.type === 'start') {
                                logProgress('Content: ' + data.message, 'info');
                            } else if (data.type === 'complete' && data.success) {
                                logProgress('Content: ' + data.message + ' ✅', 'success');
                            }
                        } catch (e) {
                            // Ignore parsing errors for partial JSON
                        }
                    }
                });
            }
        };
        
        xhr.onload = function() {
            if (xhr.status === 200) {
                // Debug: Log the response for analysis
                console.log('Content translation response:', xhr.responseText.substring(0, 500) + '...');
                
                // Look for the final success message in the response
                const lines = xhr.responseText.split('\n');
                let success = false;
                
                // Check for streaming JSON responses
                lines.forEach(function(line) {
                    if (line.trim()) {
                        try {
                            const data = JSON.parse(line);
                            if (data.type === 'success' || (data.type === 'complete' && data.success === true)) {
                                success = true;
                                if (data.type === 'complete') {
                                    logProgress('Content translation and publishing completed successfully ✅', 'success');
                                } else {
                                    logProgress('Content translation completed successfully (streaming)', 'success');
                                }
                            }
                        } catch (e) {
                            // Ignore individual line parsing errors for streaming
                        }
                    }
                });
                
                // If no streaming success found, check for standard WordPress AJAX response
                if (!success) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            success = true;
                            logProgress('Content translation completed successfully (standard)', 'success');
                        }
                    } catch (e) {
                        // If no JSON response found but we got HTTP 200, 
                        // check if response contains success indicators
                        if (xhr.responseText.includes('"type":"success"') || 
                            xhr.responseText.includes('Content translation completed successfully')) {
                            success = true;
                            logProgress('Content translation completed successfully (text match)', 'success');
                        } else {
                            // Log the issue for debugging
                            logProgress('Content translation: Unable to parse success response. Response length: ' + xhr.responseText.length, 'error');
                            console.log('Failed to parse response:', xhr.responseText);
                        }
                    }
                }
                
                callback(success);
            } else {
                logProgress('Content translation failed with status: ' + xhr.status, 'error');
                callback(false);
            }
        };
        
        xhr.onerror = function() {
            logProgress('Content translation network error', 'error');
            callback(false);
        };
        
        xhr.ontimeout = function() {
            logProgress('Content translation timed out', 'error');
            callback(false);
        };
        
        xhr.timeout = 300000; // 5 minutes timeout for content translation
        
        // Send the request - using the provided action (block or legacy content translation)
        const formData = 'action=' + encodeURIComponent(action) + '&nonce=' + encodeURIComponent(cgt_bulk_ajax.translate_nonce) + 
                        '&post_id=' + encodeURIComponent(postId) + 
                        '&source_lang=' + encodeURIComponent(sourceLang) + 
                        '&target_lang=' + encodeURIComponent(targetLang);
        
        xhr.send(formData);
    }

    /**
     * Create a unified translation queue with dependency-aware ordering
     * Parents are placed first in dependency order, then original selected posts
     */
    function createUnifiedTranslationQueue(orderedParents, originalSelectedPosts, sourceLang, targetLang) {
        const queue = [];
        
        // Add parent pages first (already in dependency order)
        orderedParents.forEach(parent => {
            queue.push({
                postId: parent.id,
                options: translationOptions,
                sourceLang: sourceLang,
                targetLang: targetLang,
                newPostId: null,
                isParent: true,
                dependencyLevel: parent.depth,
                title: parent.title,
                requiredFor: parent.required_for_titles?.join(', ') || 'Unknown'
            });
        });
        
        // Add original selected posts, excluding any that are already in parent queue
        const parentIds = new Set(orderedParents.map(p => p.id));
        originalSelectedPosts.forEach(postId => {
            if (!parentIds.has(parseInt(postId))) {
                // Get post title for better logging (fallback to ID if not available)
                const postTitle = $(`input[name="cgt-post-select"][value="${postId}"]`)
                    .closest('tr').find('.post-title').text().trim() || `Post ID: ${postId}`;
                
                queue.push({
                    postId: postId,
                    options: translationOptions,
                    sourceLang: sourceLang,
                    targetLang: targetLang,
                    newPostId: null,
                    isParent: false,
                    dependencyLevel: undefined,
                    title: postTitle,
                    requiredFor: undefined
                });
            }
        });
        
        return queue;
    }

    function translateParentPagesFirst(parentCheckResults, originalSelectedPosts, sourceLang, targetLang) {
        logProgress('Creating unified dependency-ordered translation queue...', 'info');
        
        // Use the ordered parents from dependency resolution
        const orderedParents = parentCheckResults.ordered_parents || [];
        
        // Create a unified translation queue with parents first, then children
        const unifiedQueue = createUnifiedTranslationQueue(orderedParents, originalSelectedPosts, sourceLang, targetLang);
        
        if (unifiedQueue.length === 0) {
            logProgress('No posts to translate', 'warning');
            return;
        }
        
        logProgress(`Created unified translation queue with ${unifiedQueue.length} posts:`, 'info');
        
        // Log the translation order for debugging
        unifiedQueue.forEach((item, index) => {
            const type = item.isParent ? 'Parent' : 'Selected';
            const depLevel = item.dependencyLevel !== undefined ? ` (Depth: ${item.dependencyLevel})` : '';
            logProgress(`${index + 1}. [${type}] ${item.title}${depLevel}`, 'info');
        });
        
        // Set up single-phase progress tracking
        totalTranslationWork = unifiedQueue.length;
        completedTranslationWork = 0;
        
        logProgress(`Starting unified translation process for ${totalTranslationWork} posts`, 'info');
        
        // Set the translation queue
        translationQueue = unifiedQueue;
        
        // Start translation process
        isTranslating = true;
        currentTranslationIndex = 0;
        
        // Show progress area
        $('#cgt-translation-progress').show();
        updateProgressDisplay();
        
        // Disable form elements
        $('.cgt-translation-settings input, .cgt-translation-settings select').prop('disabled', true);
        $('#cgt-start-translation').text('Translating Posts...').prop('disabled', true);
        
        // Show page refresh warning for parent page translation too
        showTranslationInProgressNotification();
        
        // Add page unload protection
        addPageUnloadProtection();
        
        // Clear any existing callback (simplified single-phase system)
        onTranslationCompleteCallback = null;
        
        // Start unified translation process
        processNextTranslation();
    }

    // Enhanced parent page hierarchy checking functions
    function checkParentPagesHierarchyBatch(postIds, targetLang, callback) {
        if (postIds.length === 0) {
            callback({ has_untranslated_parents: false, untranslated_parents: [] });
            return;
        }

        logProgress(`Checking parent page dependencies for ${postIds.length} posts...`, 'info');

        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_check_parent_hierarchies_batch',
                nonce: cgt_bulk_ajax.bulk_nonce,
                post_ids: postIds,
                target_lang: targetLang
            },
            success: function(response) {
                if (response.success) {
                    const results = response.data;
                    
                    if (results.has_untranslated_parents) {
                        logProgress(`Found ${results.total_dependencies} parent dependencies requiring translation`, 'info');
                        
                        // Enhance results with post titles for UI display
                        results.untranslated_parents.forEach(function(parent) {
                            const requiredFor = results.dependency_graph[parent.id]?.required_for || [];
                            parent.required_for_titles = requiredFor.map(function(postId) {
                                // Try to get the title from the current page's DOM
                                const titleFromDOM = $('input[name="cgt-post-select"][value="' + postId + '"]')
                                    .closest('tr').find('td:nth-child(2) .post-title').text().trim();
                                
                                if (titleFromDOM) {
                                    return titleFromDOM;
                                }
                                
                                // Fallback: try alternative selectors
                                const altTitle = $('input[name="cgt-post-select"][value="' + postId + '"]')
                                    .closest('tr').find('.post-title').text().trim();
                                
                                if (altTitle) {
                                    return altTitle;
                                }
                                
                                // If we can't find the title in DOM, return a descriptive fallback
                                return 'Post ID: ' + postId;
                            }).filter(title => title && title !== 'Post ID: ' + requiredFor[0]); // Remove empty or default titles
                            
                            // If no titles found, provide a more helpful message
                            if (parent.required_for_titles.length === 0 && requiredFor.length > 0) {
                                parent.required_for_titles = ['Selected page(s)'];
                            }
                        });
                    } else {
                        logProgress('No parent page dependencies found', 'info');
                    }
                    
                    callback(results);
                } else {
                    logProgress('Error checking parent dependencies: ' + response.data, 'error');
                    callback({ has_untranslated_parents: false, untranslated_parents: [] });
                }
            },
            error: function(xhr, status, error) {
                logProgress('Network error checking parent dependencies: ' + error, 'error');
                callback({ has_untranslated_parents: false, untranslated_parents: [] });
            }
        });
    }

    // Deprecated - keep for backward compatibility
    function checkParentPagesHierarchy(postIds, targetLang, callback) {
        // Redirect to batch function
        checkParentPagesHierarchyBatch(postIds, targetLang, callback);
    }

    function showParentPageModal(parentCheckResults, callback) {
        const modalHtml = createParentPageModalHtml(parentCheckResults);
        
        // Create modal backdrop
        const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
        const $modal = $(modalHtml);
        
        $backdrop.append($modal);
        $('body').append($backdrop);
        
        // Handle modal buttons
        $modal.find('.cgt-btn-proceed').on('click', function() {
            $backdrop.remove();
            callback('proceed');
        });
        
        $modal.find('.cgt-btn-translate-parents').on('click', function() {
            $backdrop.remove();
            callback('translate_parents', parentCheckResults);
        });
        
        $modal.find('.cgt-btn-cancel').on('click', function() {
            $backdrop.remove();
            callback('cancel');
        });
        
        // Handle backdrop click to close
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
                callback('cancel');
            }
        });
    }

    function createParentPageModalHtml(parentCheckResults) {
        // Get all parents from individual results to show complete hierarchy
        const individualResults = parentCheckResults.individual_results || {};
        const orderedParents = parentCheckResults.ordered_parents || [];
        
        // Build complete hierarchy view
        let allParentsHtml = '';
        let untranslatedParentsHtml = '';
        
        // Show complete URL hierarchy from first selected post
        const firstPostId = Object.keys(individualResults)[0];
        if (firstPostId && individualResults[firstPostId] && individualResults[firstPostId].parent_chain) {
            const allParents = individualResults[firstPostId].parent_chain;
            
            allParentsHtml = `
                <div class="cgt-complete-hierarchy">
                    <h4>Complete URL Hierarchy Found:</h4>
                    <ul class="cgt-hierarchy-list">
                        ${allParents.map(function(parent, index) {
                            const depthIcon = '→'.repeat(parent.depth || 0);
                            let urlSegment = '';
                            
                            if (parent.url_segment || parent.custom_permalink || parent.slug) {
                                // Prioritize URL segment from custom permalink, then custom permalink, then slug
                                const segment = parent.url_segment || parent.custom_permalink || parent.slug;
                                const translatedSegment = parent.translated_custom_permalink || parent.translated_slug || parent.slug;
                                urlSegment = parent.translated ? 
                                    `<div class="cgt-url-preview"><small>URL: /${segment}/ → <strong>/${translatedSegment}/</strong></small></div>` :
                                    `<div class="cgt-url-preview"><small>URL: /${segment}/</small></div>`;
                            }
                            
                            return `
                                <li class="cgt-hierarchy-item ${parent.translated ? 'translated' : 'untranslated'}">
                                    <div class="cgt-hierarchy-info">
                                        <strong>${parent.title}</strong> 
                                        <span class="cgt-status-badge">${parent.translated ? '✅ Translated' : '❌ Needs Translation'}</span>
                                    </div>
                                    ${urlSegment}
                                    <div class="cgt-hierarchy-meta">
                                        <small>Depth: ${parent.depth || 0} | Source: ${parent.source || 'unknown'}</small>
                                    </div>
                                </li>
                            `;
                        }).join('')}
                    </ul>
                </div>
            `;
        }
        
        // Show only untranslated parents that need translation
        if (orderedParents.length > 0) {
            const dependencyInfo = `<p><strong>Translation Required:</strong> ${orderedParents.length} parent pages need to be translated first.</p>`;
            
            untranslatedParentsHtml = `
                <div class="cgt-untranslated-parents">
                    ${dependencyInfo}
                    <h4>Parents Requiring Translation (in dependency order):</h4>
                    <ul class="cgt-dependency-list">
                        ${orderedParents.map(function(parent, index) {
                            const requiredFor = parent.required_for_titles?.join(', ') || 'Selected pages';
                            const depthIcon = '→'.repeat(parent.depth || 0);
                            
                            let urlPreview = '';
                            if (parent.url_segment || parent.custom_permalink || parent.slug) {
                                const segment = parent.url_segment || parent.custom_permalink || parent.slug;
                                urlPreview = `<div class="cgt-url-preview"><small>URL: /${segment}/ (needs translation)</small></div>`;
                            }
                            
                            return `
                                <li class="cgt-parent-item">
                                    <div class="cgt-dependency-level">${index + 1}. ${depthIcon} <strong>${parent.title}</strong></div>
                                    <div class="cgt-parent-details">
                                        <small>Depth: ${parent.depth || 0} | Source: ${parent.source || 'unknown'} | Required for: ${requiredFor}</small><br>
                                        ${urlPreview}
                                        <a href="${parent.url}" target="_blank" class="cgt-parent-link">View Parent Page</a>
                                        <span class="cgt-parent-status">❌ Not translated</span>
                                    </div>
                                </li>
                            `;
                        }).join('')}
                    </ul>
                </div>
            `;
        }

        return `
            <div class="cgt-modal">
                <div class="cgt-modal-header">
                    <h3>⚠️ Parent Page Dependencies Detected</h3>
                </div>
                <div class="cgt-modal-body">
                    <p>Selected pages have parent pages that are not yet translated to the target language. 
                    Translating child pages before their parents may result in broken URL hierarchies.</p>
                    
                    ${allParentsHtml}
                    
                    ${untranslatedParentsHtml}
                    
                    <div class="cgt-modal-recommendation">
                        <strong>💡 Recommendation:</strong> Translate parent pages first to maintain proper URL structure and hierarchy.
                    </div>
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-btn-cancel">Cancel</button>
                    <button type="button" class="button cgt-btn-proceed">⚠️ Skip & Risk Broken URLs</button>
                    <button type="button" class="button button-primary cgt-btn-translate-parents">
                        ✅ Translate Dependencies First (Recommended)
                    </button>
                </div>
            </div>
        `;
    }

    $('<style>')
        .prop('type', 'text/css')
        .html(`
            #cgt-progress-log .error { color: #dc3232; }
            #cgt-progress-log .success { color: #46b450; }
            #cgt-progress-log .info { color: #333; }
            #cgt-progress-log div { margin-bottom: 5px; }
            
            /* Parent Page Modal Styles */
            .cgt-modal-backdrop {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.7);
                z-index: 100000;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .cgt-modal {
                background: #fff;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
                max-width: 600px;
                width: 90%;
                max-height: 80vh;
                overflow-y: auto;
                animation: cgt-modal-appear 0.3s ease-out;
            }
            
            @keyframes cgt-modal-appear {
                from {
                    opacity: 0;
                    transform: scale(0.9) translateY(-20px);
                }
                to {
                    opacity: 1;
                    transform: scale(1) translateY(0);
                }
            }
            
            .cgt-modal-header {
                padding: 20px 24px 0;
                border-bottom: 1px solid #ddd;
            }
            
            .cgt-modal-header h3 {
                margin: 0 0 15px 0;
                font-size: 18px;
                color: #d63638;
            }
            
            .cgt-modal-body {
                padding: 20px 24px;
            }
            
            .cgt-parent-pages-list {
                margin: 15px 0;
            }
            
            .cgt-parent-pages-list h4 {
                margin: 0 0 10px 0;
                font-size: 14px;
                color: #333;
            }
            
            .cgt-parent-pages-list ul {
                margin: 0;
                padding-left: 0;
                list-style: none;
            }
            
            .cgt-parent-item {
                background: #f8f9fa;
                border: 1px solid #e9ecef;
                border-radius: 4px;
                padding: 12px;
                margin-bottom: 8px;
                font-size: 13px;
                line-height: 1.4;
            }
            
            .cgt-parent-item strong {
                color: #333;
            }
            
            .cgt-dependency-level {
                font-weight: 600;
                margin-bottom: 4px;
                color: #1d2327;
            }
            
            .cgt-parent-details {
                margin-left: 20px;
                color: #666;
            }
            
            .cgt-parent-link {
                color: #2271b1;
                text-decoration: none;
                margin-right: 10px;
            }
            
            .cgt-parent-link:hover {
                text-decoration: underline;
            }
            
            .cgt-parent-status {
                display: inline-block;
                margin-left: 10px;
                color: #d63638;
                font-weight: 500;
            }
            
            .cgt-dependency-list {
                max-height: 250px;
                overflow-y: auto;
                border: 1px solid #ddd;
                padding: 8px;
                background: #fafafa;
                border-radius: 4px;
            }
            
            .cgt-modal-recommendation {
                background: #fff3cd;
                border: 1px solid #ffeaa7;
                border-radius: 4px;
                padding: 12px;
                margin-top: 15px;
                font-size: 13px;
                color: #856404;
            }
            
            .cgt-modal-footer {
                padding: 15px 24px 20px;
                text-align: right;
                border-top: 1px solid #ddd;
            }
            
            .cgt-modal-footer .button {
                margin-left: 10px;
            }
            
            /* Delete Modal Styles */
            .cgt-delete-modal .cgt-modal-header h3 {
                color: #d63638;
            }
            
            .cgt-delete-post-info {
                background: #f8f9fa;
                border: 1px solid #e9ecef;
                border-radius: 4px;
                padding: 12px;
                margin: 15px 0;
                font-size: 14px;
            }
            
            .cgt-delete-warning {
                background: #fff3cd;
                border: 1px solid #ffeaa7;
                border-radius: 4px;
                padding: 12px;
                margin: 15px 0;
                font-size: 13px;
                color: #856404;
            }
            
            /* Loading states */
            .cgt-deleting {
                opacity: 0.6;
                pointer-events: none;
            }
            
            .cgt-deleting .cgt-delete-post {
                color: #999 !important;
                cursor: not-allowed !important;
            }
            
            /* Post Status Labels */
            .post-status-label {
                font-size: 11px;
                font-weight: normal;
                color: #666;
                margin-left: 5px;
            }
            
            .post-status-label:before {
                content: " ";
            }

            /* URL Preview styles */
            .cgt-url-preview {
                background: #f0f0f0;
                border-radius: 3px;
                padding: 4px 8px;
                margin: 4px 0;
                font-family: monospace;
            }

            .cgt-url-preview small {
                color: #666;
            }

            /* Complete hierarchy styles */
            .cgt-complete-hierarchy {
                margin: 15px 0;
                padding: 15px;
                background: #f8f9fa;
                border: 1px solid #dee2e6;
                border-radius: 6px;
            }

            .cgt-complete-hierarchy h4 {
                margin: 0 0 10px 0;
                color: #333;
                font-size: 14px;
            }

            .cgt-hierarchy-list {
                list-style: none;
                margin: 0;
                padding: 0;
            }

            .cgt-hierarchy-item {
                background: #fff;
                border: 1px solid #e9ecef;
                border-radius: 4px;
                padding: 10px;
                margin-bottom: 8px;
            }

            .cgt-hierarchy-item.translated {
                border-left: 4px solid #28a745;
            }

            .cgt-hierarchy-item.untranslated {
                border-left: 4px solid #dc3545;
            }

            .cgt-hierarchy-info {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 5px;
            }

            .cgt-status-badge {
                font-size: 12px;
                font-weight: 500;
            }

            .cgt-hierarchy-meta {
                font-size: 11px;
                color: #6c757d;
            }

            .cgt-untranslated-parents {
                margin: 15px 0;
            }
        `)
        .appendTo('head');

    // Page unload protection and notification functions
    let pageUnloadHandler = null;
    let translationNotificationElement = null;

    function addPageUnloadProtection() {
        pageUnloadHandler = function(e) {
            const message = 'Translation is in progress. If you leave this page, the translation will be interrupted and may be incomplete. Are you sure you want to leave?';
            e.preventDefault();
            e.returnValue = message;
            return message;
        };
        
        window.addEventListener('beforeunload', pageUnloadHandler);
    }

    function removePageUnloadProtection() {
        if (pageUnloadHandler) {
            window.removeEventListener('beforeunload', pageUnloadHandler);
            pageUnloadHandler = null;
        }
    }

    function showTranslationInProgressNotification() {
        const notificationHtml = `
            <div class="notice notice-warning cgt-translation-warning" style="margin: 15px 0; padding: 12px; border-left: 4px solid #ffb900;">
                <p>
                    <strong>⚠️ Translation in Progress</strong><br>
                    Please do not refresh or navigate away from this page while translation is running. 
                    Doing so will interrupt the process and may result in incomplete translations.
                    <br><br>
                    <em>Note: This translation system requires an active browser connection and cannot run in the background.</em>
                </p>
            </div>
        `;
        
        translationNotificationElement = $(notificationHtml);
        $('.wrap h1').after(translationNotificationElement);
        
        // Scroll to the notification
        $('html, body').animate({
            scrollTop: translationNotificationElement.offset().top - 50
        }, 500);
    }

    function hideTranslationInProgressNotification() {
        if (translationNotificationElement) {
            translationNotificationElement.fadeOut(300, function() {
                $(this).remove();
            });
            translationNotificationElement = null;
        }
    }

    // Bulk delete functionality
    function startBulkDelete() {
        const selectedPosts = $('input[name="cgt-post-select"]:checked').map(function() {
            return {
                id: $(this).val(),
                title: $(this).closest('tr').find('.post-title').text().trim()
            };
        }).get();

        if (selectedPosts.length === 0) {
            alert('Please select posts to delete.');
            return;
        }

        showBulkDeleteConfirmationModal(selectedPosts);
    }

    function showBulkDeleteConfirmationModal(selectedPosts) {
        const modalHtml = createBulkDeleteModalHtml(selectedPosts);
        
        // Create modal backdrop
        const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
        const $modal = $(modalHtml);
        
        $backdrop.append($modal);
        $('body').append($backdrop);
        
        // Handle modal buttons
        $modal.find('.cgt-btn-bulk-delete-cancel').on('click', function() {
            $backdrop.remove();
        });
        
        $modal.find('.cgt-btn-bulk-delete-confirm').on('click', function() {
            $backdrop.remove();
            executeBulkDelete(selectedPosts);
        });
        
        // Handle backdrop click to close
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
            }
        });
    }

    function createBulkDeleteModalHtml(selectedPosts) {
        const postsList = selectedPosts.map(function(post) {
            return `<li><strong>${post.title || '(no title)'}</strong> (ID: ${post.id})</li>`;
        }).join('');

        return `
            <div class="cgt-modal cgt-bulk-delete-modal">
                <div class="cgt-modal-header">
                    <h3>🗑️ Bulk Delete Posts</h3>
                </div>
                <div class="cgt-modal-body">
                    <p>Are you sure you want to delete the following <strong>${selectedPosts.length}</strong> posts?</p>
                    
                    <div class="cgt-bulk-delete-list">
                        <h4>Selected Posts:</h4>
                        <ul style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #f9f9f9;">
                            ${postsList}
                        </ul>
                    </div>
                    
                    <div class="cgt-delete-warning">
                        <strong>⚠️ Warning:</strong> This action will move all selected posts to trash. 
                        Translation relationships will be cleaned up automatically.
                    </div>
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-btn-bulk-delete-cancel">Cancel</button>
                    <button type="button" class="button button-primary cgt-btn-bulk-delete-confirm" style="background-color: #d63638; border-color: #d63638;">
                        🗑️ Delete ${selectedPosts.length} Posts
                    </button>
                </div>
            </div>
        `;
    }

    function executeBulkDelete(selectedPosts) {
        const postIds = selectedPosts.map(post => post.id);
        
        // Show loading state
        selectedPosts.forEach(function(post) {
            const $row = $(`input[name="cgt-post-select"][value="${post.id}"]`).closest('tr');
            $row.addClass('cgt-deleting');
        });
        
        // Disable bulk delete button
        $('#cgt-bulk-delete').prop('disabled', true).text('Deleting...');
        
        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_bulk_delete_posts',
                nonce: cgt_bulk_ajax.bulk_nonce,
                post_ids: postIds
            },
            success: function(response) {
                if (response.success) {
                    const data = response.data;
                    
                    // Remove successfully deleted rows
                    if (data.results) {
                        data.results.forEach(function(result) {
                            if (result.status === 'success') {
                                const $row = $(`input[name="cgt-post-select"][value="${result.id}"]`).closest('tr');
                                $row.fadeOut(400, function() {
                                    $(this).remove();
                                    updateSelectAllCheckbox();
                                    updateBulkDeleteButtonState();
                                    updateStartButtonState();
                                });
                            }
                        });
                    }
                    
                    // Show notification with details
                    let message = data.message;
                    if (data.failed_count > 0) {
                        message += ' See details below.';
                        console.log('Failed posts:', data.failed_posts);
                    }
                    
                    showNotification('success', message);
                    
                    // If there were failures, show them
                    if (data.failed_posts && data.failed_posts.length > 0) {
                        setTimeout(function() {
                            const failedList = data.failed_posts.map(function(failed) {
                                return `• ${failed.title} (ID: ${failed.id}): ${failed.error}`;
                            }).join('<br>');
                            showNotification('error', `Failed to delete:<br>${failedList}`);
                        }, 1000);
                    }
                    
                } else {
                    // Reset loading state for all rows
                    selectedPosts.forEach(function(post) {
                        const $row = $(`input[name="cgt-post-select"][value="${post.id}"]`).closest('tr');
                        $row.removeClass('cgt-deleting');
                    });
                    
                    showNotification('error', response.data || 'Failed to delete posts.');
                }
                
                // Reset button state
                $('#cgt-bulk-delete').text('🗑️ Delete Selected');
                updateBulkDeleteButtonState();
            },
            error: function(xhr, status, error) {
                // Reset loading state for all rows
                selectedPosts.forEach(function(post) {
                    const $row = $(`input[name="cgt-post-select"][value="${post.id}"]`).closest('tr');
                    $row.removeClass('cgt-deleting');
                });
                
                $('#cgt-bulk-delete').text('🗑️ Delete Selected');
                updateBulkDeleteButtonState();
                
                showNotification('error', 'Network error occurred during bulk delete.');
            }
        });
    }

    // Delete functionality
    function showDeleteConfirmationModal(postId, postTitle, $row) {
        const modalHtml = createDeleteModalHtml(postId, postTitle);
        
        // Create modal backdrop
        const $backdrop = $('<div class="cgt-modal-backdrop"></div>');
        const $modal = $(modalHtml);
        
        $backdrop.append($modal);
        $('body').append($backdrop);
        
        // Handle modal buttons
        $modal.find('.cgt-btn-delete-cancel').on('click', function() {
            $backdrop.remove();
        });
        
        $modal.find('.cgt-btn-delete-confirm').on('click', function() {
            $backdrop.remove();
            deletePost(postId, postTitle, $row);
        });
        
        // Handle backdrop click to close
        $backdrop.on('click', function(e) {
            if (e.target === $backdrop[0]) {
                $backdrop.remove();
            }
        });
    }

    function createDeleteModalHtml(postId, postTitle) {
        return `
            <div class="cgt-modal cgt-delete-modal">
                <div class="cgt-modal-header">
                    <h3>🗑️ Delete Post</h3>
                </div>
                <div class="cgt-modal-body">
                    <p>Are you sure you want to delete the following post?</p>
                    
                    <div class="cgt-delete-post-info">
                        <strong>Title:</strong> ${postTitle || '(no title)'}<br>
                        <strong>ID:</strong> ${postId}
                    </div>
                    
                    <div class="cgt-delete-warning">
                        <strong>⚠️ Warning:</strong> This action will move the post to trash. If this is a translated post, 
                        it will also clean up translation relationships.
                    </div>
                </div>
                <div class="cgt-modal-footer">
                    <button type="button" class="button cgt-btn-delete-cancel">Cancel</button>
                    <button type="button" class="button button-primary cgt-btn-delete-confirm" style="background-color: #d63638; border-color: #d63638;">
                        🗑️ Delete Post
                    </button>
                </div>
            </div>
        `;
    }

    function deletePost(postId, postTitle, $row) {
        // Show loading state
        $row.addClass('cgt-deleting');
        $row.find('.cgt-delete-post').text('Deleting...');
        
        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_delete_post',
                nonce: cgt_bulk_ajax.bulk_nonce,
                post_id: postId
            },
            success: function(response) {
                if (response.success) {
                    // Remove the row with animation
                    $row.fadeOut(400, function() {
                        $(this).remove();
                        
                        // Update select all checkbox and button states
                        updateSelectAllCheckbox();
                        updateBulkDeleteButtonState();
                        
                        // Show success message
                        showNotification('success', response.data.message);
                    });
                } else {
                    // Reset loading state
                    $row.removeClass('cgt-deleting');
                    $row.find('.cgt-delete-post').text('Delete');
                    
                    showNotification('error', response.data || 'Failed to delete post.');
                }
            },
            error: function(xhr, status, error) {
                // Reset loading state
                $row.removeClass('cgt-deleting');
                $row.find('.cgt-delete-post').text('Delete');
                
                showNotification('error', 'Network error occurred while deleting post.');
            }
        });
    }

    function showNotification(type, message) {
        const notificationClass = type === 'success' ? 'notice-success' : 'notice-error';
        const $notification = $(`
            <div class="notice ${notificationClass} is-dismissible cgt-notification" style="margin: 10px 0;">
                <p>${message}</p>
                <button type="button" class="notice-dismiss">
                    <span class="screen-reader-text">Dismiss this notice.</span>
                </button>
            </div>
        `);
        
        // Insert at the top of the page
        $('.wrap h1').after($notification);
        
        // Handle dismiss button
        $notification.find('.notice-dismiss').on('click', function() {
            $notification.fadeOut(300, function() {
                $(this).remove();
            });
        });
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            $notification.fadeOut(300, function() {
                $(this).remove();
            });
        }, 5000);
    }

    /**
     * Clear bulk parent cache to prevent duplicates during bulk operations
     */
    function clearBulkParentCache() {
        $.ajax({
            url: cgt_bulk_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'cgt_clear_bulk_parent_cache',
                nonce: cgt_bulk_ajax.bulk_nonce
            },
            success: function(response) {
                if (response.success) {
                    logProgress('Bulk parent cache cleared for new translation batch', 'info');
                } else {
                    logProgress('Warning: Could not clear bulk parent cache', 'warning');
                }
            },
            error: function() {
                logProgress('Warning: Failed to clear bulk parent cache', 'warning');
            }
        });
    }

    /**
     * Show visual feedback for range selection
     */
    function showRangeSelectionFeedback(startIndex, endIndex) {
        const $checkboxes = $('input[name="cgt-post-select"]');
        const selectedCount = endIndex - startIndex + 1;
        
        // Highlight the selected rows briefly
        for (let i = startIndex; i <= endIndex; i++) {
            const $row = $checkboxes.eq(i).closest('tr');
            $row.addClass('cgt-range-selected');
        }
        
        // Show notification
        showNotification('success', `Selected ${selectedCount} posts using shift+click range selection.`);
        
        // Remove highlight after 2 seconds
        setTimeout(function() {
            $('.cgt-range-selected').removeClass('cgt-range-selected');
        }, 2000);
    }

    /**
     * NEW: JavaScript-based content translation (bypasses WordPress HTTP timeout issues)
     * This function handles non-legacy content translation using direct OpenAI API calls
     */
    async function translateContentWithJavaScript(postId, sourceLang, targetLang, callback) {
        try {
            logProgress(`Starting JavaScript content translation for post ${postId}...`, 'info');
            
            // Step 1: Get post content via WordPress AJAX
            const postData = await getPostContentForTranslation(postId);
            if (!postData.success) {
                throw new Error(postData.message || 'Failed to retrieve post content');
            }
            
            logProgress(`Retrieved post content (${postData.content.length} chars)`, 'info');
            
            // Step 2: Analyze content to determine translation strategy
            const analysis = await analyzePostContent(postData.content);
            logProgress(`Content analysis: ${analysis.recommendation} - ${analysis.reason}`, 'info');
            
            // Step 3: Translate content using JavaScript (direct OpenAI call)
            const translatedContent = await translateContentDirectly(postData.content, sourceLang, targetLang, analysis);
            logProgress('OpenAI translation completed successfully', 'success');
            
            // Step 4: Save translated content back to WordPress
            const saveResult = await saveTranslatedContent(postId, translatedContent, sourceLang, targetLang);
            if (!saveResult.success) {
                throw new Error(saveResult.message || 'Failed to save translated content');
            }
            
            logProgress(`Content translation saved successfully for post ${postId}`, 'success');
            callback(true);
            
        } catch (error) {
            logProgress(`JavaScript content translation failed: ${error.message}`, 'error');
            console.error('Content translation error:', error);
            callback(false);
        }
    }

    /**
     * Get post content for translation via WordPress AJAX
     */
    function getPostContentForTranslation(postId) {
        return new Promise((resolve) => {
            $.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_get_post_content_for_translation',
                    nonce: cgt_bulk_ajax.translate_nonce,
                    post_id: postId
                },
                timeout: 30000, // 30 seconds should be enough for retrieving content
                success: function(response) {
                    resolve({
                        success: response && response.success,
                        content: response && response.data ? response.data.content : '',
                        message: response && response.data ? response.data.message : ''
                    });
                },
                error: function(xhr, status, error) {
                    resolve({
                        success: false,
                        message: `AJAX Error retrieving content: ${error}`
                    });
                }
            });
        });
    }

    /**
     * Analyze content to determine translation strategy
     */
    function analyzePostContent(content) {
        return new Promise((resolve) => {
            $.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_analyze_post_content',
                    nonce: cgt_bulk_ajax.translate_nonce,
                    content: content
                },
                timeout: 30000,
                success: function(response) {
                    if (response && response.success) {
                        resolve(response.data);
                    } else {
                        // Fallback to batch translation if analysis fails
                        resolve({
                            recommendation: 'batch',
                            reason: 'Analysis failed, using batch translation as fallback'
                        });
                    }
                },
                error: function() {
                    // Fallback to batch translation if analysis fails
                    resolve({
                        recommendation: 'batch',
                        reason: 'Analysis failed, using batch translation as fallback'
                    });
                }
            });
        });
    }

    /**
     * Translate content directly using OpenAI API (bypasses WordPress HTTP)
     */
    async function translateContentDirectly(content, sourceLang, targetLang, analysis) {
        // Get API configuration from WordPress (exposed in page)
        const apiKey = window.cgtConfig && window.cgtConfig.openaiApiKey;
        if (!apiKey) {
            throw new Error('OpenAI API key not configured');
        }

        const model = window.cgtConfig && window.cgtConfig.model || 'gpt-4o-mini';
        const temperature = window.cgtConfig && window.cgtConfig.temperature || 0.2;
        
        // Create appropriate translation prompt based on content analysis
        let prompt;
        if (analysis.recommendation === 'batch') {
            prompt = `Translate the following Gutenberg block content from ${sourceLang} to ${targetLang}. Preserve all HTML structure, Gutenberg block comments (<!-- wp:block -->), and formatting exactly. Only translate the actual text content, not the HTML tags or block attributes:\n\n${content}`;
        } else {
            prompt = `Translate the following content from ${sourceLang} to ${targetLang}. Preserve all HTML structure and formatting exactly. Only translate the actual text content:\n\n${content}`;
        }

        logProgress('Sending request to OpenAI API...', 'info');

        // Direct fetch to OpenAI (bypasses WordPress HTTP entirely)
        const response = await fetch('https://api.openai.com/v1/chat/completions', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${apiKey}`,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                model: model,
                messages: [{
                    role: 'user',
                    content: prompt
                }],
                temperature: temperature
            })
        });

        if (!response.ok) {
            throw new Error(`OpenAI API error: HTTP ${response.status}`);
        }

        const data = await response.json();
        if (!data.choices || !data.choices[0] || !data.choices[0].message) {
            throw new Error('Invalid response format from OpenAI API');
        }

        return data.choices[0].message.content;
    }

    /**
     * Save translated content back to WordPress
     */
    function saveTranslatedContent(postId, translatedContent, sourceLang, targetLang) {
        return new Promise((resolve) => {
            $.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_save_translated_content',
                    nonce: cgt_bulk_ajax.translate_nonce,
                    post_id: postId,
                    translated_content: translatedContent,
                    source_lang: sourceLang,
                    target_lang: targetLang
                },
                timeout: 60000, // 1 minute for saving
                success: function(response) {
                    resolve({
                        success: response && response.success,
                        message: response && response.data ? response.data.message : ''
                    });
                },
                error: function(xhr, status, error) {
                    resolve({
                        success: false,
                        message: `AJAX Error saving content: ${error}`
                    });
                }
            });
        });
    }

    // =====================================================
    // MULTITHREADING CALLBACK FUNCTIONS
    // =====================================================

    /**
     * Update multithreading settings visibility
     */
    function updateMultithreadingSettings() {
        const $settings = $('.cgt-multithreading-settings');
        if (useMultithreading) {
            $settings.show();
            logProgress(`Multithreading enabled with ${maxConcurrentWorkers} workers`, 'info');
        } else {
            $settings.hide();
            logProgress('Using sequential translation (single thread)', 'info');
        }
    }

    /**
     * Handle multithreading progress updates
     */
    function updateMultithreadProgress(progressData) {
        // Update progress bar
        $('#cgt-progress-fill').css('width', progressData.progressPercent + '%');
        
        // Update progress text
        const remaining = progressData.estimatedTimeRemaining > 0 ? 
            ` (ETA: ${Math.floor(progressData.estimatedTimeRemaining / 60)}m ${progressData.estimatedTimeRemaining % 60}s)` : '';
        
        $('#cgt-progress-text').html(`
            ${progressData.completedTasks}/${progressData.totalTasks} posts completed${remaining}
            <br><small>Active workers: ${progressData.activeWorkers}/${maxConcurrentWorkers} | Queue: ${progressData.queueSize}</small>
        `);
        
        // Log progress updates
        if (progressData.completedTasks > 0 && progressData.completedTasks % 5 === 0) {
            logProgress(`Multithreading progress: ${progressData.completedTasks}/${progressData.totalTasks} completed (${progressData.progressPercent}%)`, 'info');
        }
    }

    /**
     * Handle multithreading completion
     */
    function onMultithreadComplete(results) {
        logProgress(`Multithreaded translation completed!`, 'success');
        logProgress(`Completed: ${results.completedCount}, Failed: ${results.failedCount}, Total time: ${Math.floor(results.totalTime / 60)}m ${results.totalTime % 60}s`, 'info');
        
        if (results.failedCount > 0) {
            logProgress(`${results.failedCount} translations failed. Check the logs for details.`, 'warning');
        }
        
        // Complete the translation
        completeTranslation();
    }

    /**
     * Handle multithreading errors
     */
    function onMultithreadError(error) {
        logProgress(`Multithreading error: ${error}`, 'error');
        logProgress('Falling back to sequential translation...', 'warning');
        
        // Fall back to sequential processing
        useMultithreading = false;
        $('#cgt-use-multithreading').prop('checked', false);
        updateMultithreadingSettings();
    }

    /**
     * Stop current translation process
     */
    function stopTranslation() {
        if (useMultithreading && typeof window.cgtMultithread !== 'undefined') {
            window.cgtMultithread.stop();
            logProgress('Stopping multithreaded translation...', 'warning');
        }
        
        isTranslating = false;
        
        // Reset UI
        $('.cgt-translation-settings input, .cgt-translation-settings select').prop('disabled', false);
        $('#cgt-start-translation').text('Start Translation').prop('disabled', false);
        removePageUnloadProtection();
        
        logProgress('Translation process stopped by user', 'warning');
    }

    /**
     * Force stop translation process
     */
    function forceStopTranslation() {
        if (useMultithreading && typeof window.cgtMultithread !== 'undefined') {
            window.cgtMultithread.forceStop();
            logProgress('Force stopping all translation workers...', 'error');
        }
        
        stopTranslation();
    }

    // Make functions available globally for UI controls
    window.stopTranslation = stopTranslation;
    window.forceStopTranslation = forceStopTranslation;
});