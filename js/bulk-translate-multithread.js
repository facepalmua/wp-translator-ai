/**
 * Multithreaded Bulk Translation Manager
 * Handles concurrent translation of up to 10 pages simultaneously
 * with queue management and data integrity protection
 */

class CGTMultithreadManager {
    constructor() {
        this.maxConcurrentWorkers = 10;
        this.activeWorkers = 0;
        this.translationQueue = [];
        this.completedQueue = [];
        this.errorQueue = [];
        this.isProcessing = false;
        
        // Progress tracking
        this.totalTasks = 0;
        this.completedTasks = 0;
        this.failedTasks = 0;
        
        // Worker management
        this.workers = new Map(); // workerId -> worker data
        this.nextWorkerId = 1;
        
        // Queue processing state
        this.processingStartTime = null;
        this.estimatedTimeRemaining = 0;
        
        // Callbacks
        this.onProgressUpdate = null;
        this.onComplete = null;
        this.onError = null;
        
        // Bind methods
        this.processQueue = this.processQueue.bind(this);
        this.workerComplete = this.workerComplete.bind(this);
        this.workerError = this.workerError.bind(this);
    }

    /**
     * Initialize the multithreading manager
     */
    init(options = {}) {
        this.maxConcurrentWorkers = options.maxWorkers || 10;
        this.onProgressUpdate = options.onProgress || null;
        this.onComplete = options.onComplete || null;
        this.onError = options.onError || null;
        
        this.log('Multithreading manager initialized', 'info');
        this.log(`Max concurrent workers: ${this.maxConcurrentWorkers}`, 'info');
    }

    /**
     * Start bulk translation with multithreading
     */
    startBulkTranslation(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation = false) {
        if (this.isProcessing) {
            this.log('Translation already in progress', 'error');
            return false;
        }

        // Clear previous state
        this.reset();
        
        // Prepare translation queue
        this.prepareTranslationQueue(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation);
        
        // Start processing
        this.isProcessing = true;
        this.processingStartTime = Date.now();
        
        this.log(`Starting multithreaded translation of ${this.totalTasks} tasks`, 'info');
        this.log(`Using up to ${this.maxConcurrentWorkers} concurrent workers`, 'info');
        
        // Begin queue processing
        this.processQueue();
        
        return true;
    }

    /**
     * Prepare the translation queue from selected posts
     */
    prepareTranslationQueue(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation) {
        this.translationQueue = [];
        
        selectedPosts.forEach(postId => {
            const task = {
                id: `task_${Date.now()}_${postId}`,
                postId: postId,
                options: [...translationOptions], // Clone array
                sourceLang: sourceLang,
                targetLang: targetLang,
                inPlace: inPlaceTranslation,
                newPostId: null,
                status: 'pending',
                attempts: 0,
                maxAttempts: 3,
                createdAt: Date.now(),
                startedAt: null,
                completedAt: null,
                error: null
            };
            
            this.translationQueue.push(task);
        });
        
        this.totalTasks = this.translationQueue.length;
        this.log(`Prepared ${this.totalTasks} tasks for translation`, 'info');
    }

    /**
     * Process the translation queue with concurrent workers
     */
    processQueue() {
        if (!this.isProcessing) {
            return;
        }

        // Update progress
        this.updateProgress();
        
        // Check if all tasks are complete
        if (this.translationQueue.length === 0 && this.activeWorkers === 0) {
            this.completeProcessing();
            return;
        }
        
        // Start new workers if queue has tasks and we have available slots
        while (this.translationQueue.length > 0 && this.activeWorkers < this.maxConcurrentWorkers) {
            const task = this.translationQueue.shift(); // Remove from queue
            this.startWorker(task);
        }
        
        // Schedule next queue check
        setTimeout(() => {
            this.processQueue();
        }, 1000); // Check every second
    }

    /**
     * Start a worker for a specific translation task
     */
    async startWorker(task) {
        const workerId = this.nextWorkerId++;
        this.activeWorkers++;
        
        const worker = {
            id: workerId,
            task: task,
            startTime: Date.now()
        };
        
        this.workers.set(workerId, worker);
        task.status = 'processing';
        task.startedAt = Date.now();
        task.attempts++;
        
        this.log(`Worker ${workerId} started for post ${task.postId}`, 'info');
        
        try {
            // Execute the translation workflow
            await this.executeTranslationWorkflow(workerId, task);
        } catch (error) {
            this.log(`Worker ${workerId} encountered error: ${error.message}`, 'error');
            this.workerError(workerId, error);
        }
    }

    /**
     * Execute the complete translation workflow for a task
     */
    async executeTranslationWorkflow(workerId, task) {
        const worker = this.workers.get(workerId);
        
        try {
            // Step 1: Create post copy
            this.log(`Worker ${workerId}: Creating post copy for post ${task.postId} (target: ${task.targetLang}, inPlace: ${task.inPlace})`, 'info');
            const newPostId = await this.createPostCopyAsync(task.postId, task.targetLang, task.inPlace);
            
            if (!newPostId) {
                throw new Error('Failed to create post copy');
            }
            
            task.newPostId = newPostId;
            this.log(`Worker ${workerId}: Post copy created with ID ${newPostId}`, 'success');
            
            // Step 2: Translate all elements
            for (let i = 0; i < task.options.length; i++) {
                const element = task.options[i];
                this.log(`Worker ${workerId}: Translating ${element} for post ${task.postId}`, 'info');
                
                let success;
                
                // Handle content translation with full-content JavaScript approach (not individual blocks)
                if (element === 'content') {
                    success = await this.translateContentWithJavaScriptAsync(newPostId, task.sourceLang, task.targetLang);
                } else {
                    success = await this.translateElementAsync(newPostId, element, task.sourceLang, task.targetLang);
                }
                
                if (!success) {
                    throw new Error(`Failed to translate ${element}`);
                }
                
                this.log(`Worker ${workerId}: Successfully translated ${element}`, 'success');
                
                // Small delay between elements to avoid overwhelming the API
                await this.delay(500);
            }
            
            // Step 3: Finalize translation
            this.log(`Worker ${workerId}: Finalizing translation for post ${task.postId}`, 'info');
            await this.finalizeTranslationAsync(task);
            
            // Task completed successfully
            task.status = 'completed';
            task.completedAt = Date.now();
            
            this.workerComplete(workerId);
            
        } catch (error) {
            this.log(`Worker ${workerId}: Translation failed: ${error.message}`, 'error');
            task.error = error.message;
            this.workerError(workerId, error);
        }
    }

    /**
     * Handle successful worker completion
     */
    workerComplete(workerId) {
        const worker = this.workers.get(workerId);
        if (!worker) return;
        
        const task = worker.task;
        const duration = Date.now() - worker.startTime;
        
        this.completedQueue.push(task);
        this.completedTasks++;
        this.activeWorkers--;
        this.workers.delete(workerId);
        
        this.log(`Worker ${workerId} completed in ${Math.round(duration / 1000)}s - Post ${task.postId}`, 'success');
        
        // Update progress
        this.updateProgress();
    }

    /**
     * Handle worker error
     */
    workerError(workerId, error) {
        const worker = this.workers.get(workerId);
        if (!worker) return;
        
        const task = worker.task;
        task.status = 'failed';
        task.error = error.message;
        
        // Retry logic
        if (task.attempts < task.maxAttempts) {
            this.log(`Worker ${workerId} failed, retrying (${task.attempts}/${task.maxAttempts})`, 'warning');
            
            // Reset task and put back in queue
            task.status = 'pending';
            task.startedAt = null;
            this.translationQueue.unshift(task); // Put at front of queue for retry
        } else {
            this.log(`Worker ${workerId} failed permanently after ${task.maxAttempts} attempts`, 'error');
            this.errorQueue.push(task);
            this.failedTasks++;
        }
        
        this.activeWorkers--;
        this.workers.delete(workerId);
        
        // Update progress
        this.updateProgress();
    }

    /**
     * Update progress and call progress callback
     */
    updateProgress() {
        const totalProcessed = this.completedTasks + this.failedTasks;
        const progressPercent = this.totalTasks > 0 ? (totalProcessed / this.totalTasks) * 100 : 0;
        
        // Calculate estimated time remaining
        if (this.processingStartTime && totalProcessed > 0) {
            const elapsed = Date.now() - this.processingStartTime;
            const averageTimePerTask = elapsed / totalProcessed;
            const remaining = this.totalTasks - totalProcessed;
            this.estimatedTimeRemaining = Math.round((remaining * averageTimePerTask) / 1000);
        }
        
        const progressData = {
            totalTasks: this.totalTasks,
            completedTasks: this.completedTasks,
            failedTasks: this.failedTasks,
            activeWorkers: this.activeWorkers,
            queueSize: this.translationQueue.length,
            progressPercent: Math.round(progressPercent),
            estimatedTimeRemaining: this.estimatedTimeRemaining,
            averageWorkersActive: this.activeWorkers
        };
        
        if (this.onProgressUpdate) {
            this.onProgressUpdate(progressData);
        }
    }

    /**
     * Complete the processing
     */
    completeProcessing() {
        this.isProcessing = false;
        const totalTime = Math.round((Date.now() - this.processingStartTime) / 1000);
        
        this.log(`Multithreaded translation completed in ${totalTime}s`, 'success');
        this.log(`Completed: ${this.completedTasks}, Failed: ${this.failedTasks}`, 'info');
        
        const results = {
            completed: this.completedQueue,
            failed: this.errorQueue,
            totalTime: totalTime,
            completedCount: this.completedTasks,
            failedCount: this.failedTasks
        };
        
        if (this.onComplete) {
            this.onComplete(results);
        }
    }

    /**
     * Reset the manager state
     */
    reset() {
        this.activeWorkers = 0;
        this.translationQueue = [];
        this.completedQueue = [];
        this.errorQueue = [];
        this.isProcessing = false;
        this.totalTasks = 0;
        this.completedTasks = 0;
        this.failedTasks = 0;
        this.workers.clear();
        this.nextWorkerId = 1;
        this.processingStartTime = null;
        this.estimatedTimeRemaining = 0;
    }

    /**
     * Stop processing (gracefully)
     */
    stop() {
        this.isProcessing = false;
        this.log('Stopping multithreaded translation...', 'warning');
        
        // Note: Active workers will complete their current tasks
        // but no new workers will be started
    }

    /**
     * Force stop (cancel active workers)
     */
    forceStop() {
        this.stop();
        this.workers.clear();
        this.activeWorkers = 0;
        this.log('Force stopped multithreaded translation', 'error');
    }

    // =====================================================
    // ASYNC WRAPPER METHODS FOR EXISTING AJAX FUNCTIONS
    // =====================================================

    /**
     * Create post copy asynchronously
     */
    createPostCopyAsync(originalPostId, targetLang, inPlace) {
        return new Promise((resolve, reject) => {
            // Check if required AJAX data is available
            if (typeof cgt_bulk_ajax === 'undefined') {
                reject(new Error('AJAX configuration not available'));
                return;
            }

            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_create_post_copy',
                    nonce: cgt_bulk_ajax.bulk_nonce,
                    post_id: originalPostId,
                    target_lang: targetLang,
                    inPlace: inPlace
                },
                timeout: 30000, // 30 second timeout
                success: (response) => {
                    if (response && response.success) {
                        resolve(response.data.new_post_id);
                    } else {
                        const errorMsg = response && response.data ? response.data : 'Failed to create post copy';
                        reject(new Error(errorMsg));
                    }
                },
                error: (xhr, status, error) => {
                    reject(new Error(`AJAX error creating post copy: ${error} (status: ${status})`));
                }
            });
        });
    }

    /**
     * Translate element asynchronously
     */
    translateElementAsync(postId, element, sourceLang, targetLang) {
        return new Promise((resolve, reject) => {
            // Check if required AJAX data is available
            if (typeof cgt_bulk_ajax === 'undefined') {
                reject(new Error('AJAX configuration not available'));
                return;
            }

            // Map elements to actions (same as sequential version)
            const actionMap = {
                'title': 'cgt_translate_title',
                'content': 'cgt_translate_blocks_individually',
                'excerpt': 'cgt_translate_excerpt',
                'url': 'cgt_translate_url',
                'acf': 'cgt_translate_acf',
                'yoast': 'cgt_translate_yoast'
            };
            
            let action = actionMap[element];
            
            if (!action) {
                reject(new Error(`Unknown translation element: ${element}`));
                return;
            }

            const ajaxData = {
                action: action,
                nonce: cgt_bulk_ajax.translate_nonce,
                post_id: postId,
                source_lang: sourceLang,
                target_lang: targetLang
            };

            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: ajaxData,
                timeout: 120000, // 2 minute timeout for translation
                success: (response) => {
                    if (response.success) {
                        resolve(true);
                    } else {
                        reject(new Error(response.data || `Failed to translate ${element}`));
                    }
                },
                error: (xhr, status, error) => {
                    reject(new Error(`Translation AJAX error: ${error}`));
                }
            });
        });
    }

    /**
     * Finalize translation asynchronously
     */
    finalizeTranslationAsync(task) {
        return new Promise((resolve, reject) => {
            // Check if required AJAX data is available
            if (typeof cgt_bulk_ajax === 'undefined') {
                reject(new Error('AJAX configuration not available'));
                return;
            }

            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_finalize_translation',
                    nonce: cgt_bulk_ajax.bulk_nonce,
                    new_post_id: task.newPostId,
                    original_post_id: task.postId,
                    target_lang: task.targetLang
                },
                timeout: 30000,
                success: (response) => {
                    if (response.success) {
                        resolve(true);
                    } else {
                        reject(new Error(response.data || 'Failed to finalize translation'));
                    }
                },
                error: (xhr, status, error) => {
                    reject(new Error(`Finalize AJAX error: ${error}`));
                }
            });
        });
    }

    /**
     * JavaScript-based content translation (full content, not individual blocks)
     */
    async translateContentWithJavaScriptAsync(postId, sourceLang, targetLang) {
        try {
            this.log(`Starting JavaScript content translation for post ${postId}...`, 'info');
            
            // Step 1: Get post content via WordPress AJAX
            const postData = await this.getPostContentForTranslationAsync(postId);
            if (!postData.success) {
                throw new Error(postData.message || 'Failed to retrieve post content');
            }
            
            this.log(`Retrieved post content (${postData.content.length} chars)`, 'info');
            
            // Step 2: Analyze content to determine translation strategy
            const analysis = await this.analyzePostContentAsync(postData.content);
            this.log(`Content analysis: ${analysis.recommendation} - ${analysis.reason}`, 'info');
            
            // Step 3: Translate content using JavaScript (direct OpenAI call)
            const translatedContent = await this.translateContentDirectlyAsync(postData.content, sourceLang, targetLang, analysis);
            this.log('OpenAI translation completed successfully', 'success');
            
            // Step 4: Save translated content back to WordPress
            const saveResult = await this.saveTranslatedContentAsync(postId, translatedContent, sourceLang, targetLang);
            if (!saveResult.success) {
                throw new Error(saveResult.message || 'Failed to save translated content');
            }
            
            this.log(`Content translation saved successfully for post ${postId}`, 'success');
            return true;
            
        } catch (error) {
            this.log(`JavaScript content translation failed: ${error.message}`, 'error');
            return false;
        }
    }

    /**
     * Get post content for translation
     */
    getPostContentForTranslationAsync(postId) {
        return new Promise((resolve) => {
            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_get_post_content_for_translation',
                    nonce: cgt_bulk_ajax.translate_nonce,
                    post_id: postId
                },
                timeout: 30000,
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
                        message: `AJAX Error getting content: ${error}`
                    });
                }
            });
        });
    }

    /**
     * Analyze post content
     */
    analyzePostContentAsync(content) {
        return new Promise((resolve) => {
            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_analyze_post_content',
                    nonce: cgt_bulk_ajax.translate_nonce,
                    content: content
                },
                timeout: 30000,
                success: function(response) {
                    resolve(response && response.data ? response.data : {
                        recommendation: 'individual',
                        reason: 'Analysis failed, using safe default'
                    });
                },
                error: function() {
                    resolve({
                        recommendation: 'individual', 
                        reason: 'Analysis failed, using safe default'
                    });
                }
            });
        });
    }

    /**
     * Translate content directly using OpenAI
     */
    async translateContentDirectlyAsync(content, sourceLang, targetLang, analysis) {
        // Build translation prompt (match sequential version logic)
        let prompt;
        if (analysis.recommendation === 'batch') {
            prompt = `Translate the following Gutenberg block content from ${sourceLang} to ${targetLang}. Preserve all HTML structure, Gutenberg block comments (<!-- wp:block -->), and formatting exactly. Only translate the actual text content, not the HTML tags or block attributes:\n\n${content}`;
        } else {
            prompt = `Translate the following content from ${sourceLang} to ${targetLang}. Preserve all HTML structure and formatting exactly. Only translate the actual text content:\n\n${content}`;
        }
        
        this.log('Sending request to OpenAI API...', 'info');

        // Get OpenAI configuration from global window object (same as sequential version)
        const apiKey = window.cgtConfig && window.cgtConfig.openaiApiKey;
        if (!apiKey) {
            throw new Error('OpenAI API key not configured');
        }
        const model = window.cgtConfig && window.cgtConfig.model || 'gpt-4o-mini';
        const temperature = window.cgtConfig && window.cgtConfig.temperature || 0.2;

        const requestData = {
            model: model,
            messages: [
                {
                    role: 'user',
                    content: prompt
                }
            ],
            temperature: temperature,
            max_tokens: 4000
        };

        const response = await fetch('https://api.openai.com/v1/chat/completions', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${apiKey}`
            },
            body: JSON.stringify(requestData)
        });

        if (!response.ok) {
            throw new Error(`OpenAI API error: ${response.status} ${response.statusText}`);
        }

        const data = await response.json();
        
        if (!data.choices || !data.choices[0] || !data.choices[0].message) {
            throw new Error('Invalid response from OpenAI API');
        }

        return data.choices[0].message.content;
    }

    /**
     * Save translated content back to WordPress
     */
    saveTranslatedContentAsync(postId, translatedContent, sourceLang, targetLang) {
        return new Promise((resolve) => {
            jQuery.ajax({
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

    /**
     * Utility delay function
     */
    delay(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    /**
     * Logging function
     */
    log(message, type = 'info') {
        const timestamp = new Date().toLocaleTimeString();
        const logMessage = `[${timestamp}] [MULTITHREAD] ${message}`;
        
        // Call external logging function if available
        if (typeof logProgress === 'function') {
            logProgress(logMessage, type);
        } else {
            console.log(logMessage);
        }
    }
}

// Create global instance
window.cgtMultithread = new CGTMultithreadManager();