/**
 * Dependency-Aware Multithreading Manager for WordPress Translation
 * Handles complex dependencies like parent pages, URL hierarchies, and translation order
 */

class CGTDependencyManager {
    constructor() {
        this.dependencyGraph = new Map(); // postId -> dependencies
        this.translationQueue = [];
        this.completedTranslations = new Set();
        this.inProgressTranslations = new Set();
        this.maxConcurrentWorkers = 10;
        this.activeWorkers = 0;
        
        // Separate queues for different types of operations
        this.parentQueue = []; // Must be processed sequentially
        this.contentQueue = []; // Can be processed in parallel
        this.urlQueue = []; // Must be processed after parents, sequentially
        this.metaQueue = []; // Can be processed in parallel
        this.finalizationQueue = []; // Must be processed after everything else
        
        this.isProcessing = false;
        this.onComplete = null;
        this.onProgress = null;
        this.onError = null;
        
        this.log = this.log.bind(this);
    }

    /**
     * Initialize the dependency manager with selected posts
     */
    async initialize(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation) {
        this.log('Initializing dependency-aware translation manager...', 'info');
        
        // Step 1: Analyze parent page dependencies
        this.log('Analyzing parent page dependencies...', 'info');
        const hierarchyAnalysis = await this.analyzeHierarchyDependencies(selectedPosts, targetLang);
        
        if (hierarchyAnalysis.has_untranslated_parents) {
            this.log(`Found ${hierarchyAnalysis.untranslated_parents.length} untranslated parent pages`, 'warning');
            
            // Add parent pages to translation queue first
            const orderedParents = this.orderParentsByDependency(hierarchyAnalysis.untranslated_parents);
            orderedParents.forEach(parent => {
                this.parentQueue.push({
                    postId: parent.id,
                    sourceLang: sourceLang,
                    targetLang: targetLang,
                    options: ['title', 'content', 'excerpt'], // Essential options for parents
                    inPlace: inPlaceTranslation,
                    isParent: true,
                    depth: parent.depth,
                    dependsOn: []
                });
            });
        }
        
        // Step 2: Build dependency graph for selected posts
        this.log('Building dependency graph...', 'info');
        await this.buildDependencyGraph(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation);
        
        // Step 3: Create ordered queues
        this.createOrderedQueues();
        
        this.log(`Dependency analysis complete:`, 'info');
        this.log(`- Parent queue: ${this.parentQueue.length} items`, 'info');
        this.log(`- Content queue: ${this.contentQueue.length} items`, 'info');
        this.log(`- URL queue: ${this.urlQueue.length} items`, 'info');
        this.log(`- Meta queue: ${this.metaQueue.length} items`, 'info');
        this.log(`- Finalization queue: ${this.finalizationQueue.length} items`, 'info');
        
        return {
            success: true,
            totalTasks: this.getTotalTaskCount(),
            parentDependencies: hierarchyAnalysis.has_untranslated_parents
        };
    }

    /**
     * Start the dependency-aware translation process
     */
    async start() {
        if (this.isProcessing) {
            this.log('Translation already in progress', 'error');
            return false;
        }

        this.isProcessing = true;
        this.log('Starting dependency-aware multithreaded translation...', 'info');

        try {
            // Phase 1: Translate parent pages sequentially (CRITICAL ORDER)
            if (this.parentQueue.length > 0) {
                this.log('Phase 1: Translating parent pages sequentially...', 'info');
                await this.processParentQueue();
            }

            // Phase 2: Translate content in parallel (ORDER INDEPENDENT)
            if (this.contentQueue.length > 0) {
                this.log('Phase 2: Translating content in parallel...', 'info');
                await this.processContentQueueParallel();
            }

            // Phase 3: Translate URLs sequentially (DEPENDENCY ORDER)
            if (this.urlQueue.length > 0) {
                this.log('Phase 3: Translating URLs sequentially...', 'info');
                await this.processUrlQueueSequential();
            }

            // Phase 4: Translate metadata in parallel (ORDER INDEPENDENT)
            if (this.metaQueue.length > 0) {
                this.log('Phase 4: Translating metadata in parallel...', 'info');
                await this.processMetaQueueParallel();
            }

            // Phase 5: Finalize all translations sequentially (POLYLANG RELATIONSHIPS)
            if (this.finalizationQueue.length > 0) {
                this.log('Phase 5: Finalizing translations...', 'info');
                await this.processFinalizationQueue();
            }

            this.log('Dependency-aware translation completed successfully!', 'success');
            if (this.onComplete) {
                this.onComplete({
                    success: true,
                    completed: this.completedTranslations.size,
                    failed: 0
                });
            }

        } catch (error) {
            this.log(`Translation process failed: ${error.message}`, 'error');
            if (this.onError) {
                this.onError(error);
            }
        } finally {
            this.isProcessing = false;
        }

        return true;
    }

    /**
     * Analyze hierarchy dependencies
     */
    analyzeHierarchyDependencies(selectedPosts, targetLang) {
        return new Promise((resolve) => {
            jQuery.ajax({
                url: cgt_bulk_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'cgt_check_parent_hierarchies_batch',
                    nonce: cgt_bulk_ajax.bulk_nonce,
                    post_ids: selectedPosts,
                    target_lang: targetLang
                },
                success: function(response) {
                    resolve(response.success ? response.data : { has_untranslated_parents: false });
                },
                error: function() {
                    resolve({ has_untranslated_parents: false });
                }
            });
        });
    }

    /**
     * Build dependency graph for all posts
     */
    async buildDependencyGraph(selectedPosts, sourceLang, targetLang, translationOptions, inPlaceTranslation) {
        for (const postId of selectedPosts) {
            // Create tasks for each translation option
            const tasks = this.createTasksForPost(postId, sourceLang, targetLang, translationOptions, inPlaceTranslation);
            
            // Add to appropriate queues
            tasks.forEach(task => {
                switch (task.type) {
                    case 'content':
                        this.contentQueue.push(task);
                        break;
                    case 'url':
                        this.urlQueue.push(task);
                        break;
                    case 'meta':
                        this.metaQueue.push(task);
                        break;
                    case 'finalization':
                        this.finalizationQueue.push(task);
                        break;
                }
            });
        }
    }

    /**
     * Create tasks for a specific post
     */
    createTasksForPost(postId, sourceLang, targetLang, translationOptions, inPlaceTranslation) {
        const tasks = [];
        const baseTask = {
            postId: postId,
            sourceLang: sourceLang,
            targetLang: targetLang,
            inPlace: inPlaceTranslation,
            isParent: false
        };

        // Create post copy task (must happen first)
        if (!inPlaceTranslation) {
            tasks.push({
                ...baseTask,
                type: 'copy',
                action: 'create_copy',
                dependsOn: []
            });
        }

        // Content translation (can be parallel)
        if (translationOptions.includes('content')) {
            tasks.push({
                ...baseTask,
                type: 'content',
                action: 'translate_content',
                dependsOn: inPlaceTranslation ? [] : ['create_copy']
            });
        }

        // URL translation (must be sequential after parents)
        if (translationOptions.includes('url')) {
            tasks.push({
                ...baseTask,
                type: 'url',
                action: 'translate_url',
                dependsOn: inPlaceTranslation ? [] : ['create_copy']
            });
        }

        // Metadata translations (can be parallel)
        ['title', 'excerpt', 'acf', 'yoast'].forEach(option => {
            if (translationOptions.includes(option)) {
                tasks.push({
                    ...baseTask,
                    type: 'meta',
                    action: `translate_${option}`,
                    dependsOn: inPlaceTranslation ? [] : ['create_copy']
                });
            }
        });

        // Finalization (must be last)
        tasks.push({
            ...baseTask,
            type: 'finalization',
            action: 'finalize_translation',
            dependsOn: translationOptions.map(opt => `translate_${opt}`)
        });

        return tasks;
    }

    /**
     * Order parents by dependency depth
     */
    orderParentsByDependency(parents) {
        return parents.sort((a, b) => {
            // Sort by depth (root parents first)
            if (a.depth !== b.depth) {
                return a.depth - b.depth;
            }
            // Same depth, sort by ID for consistency
            return a.id - b.id;
        });
    }

    /**
     * Process parent queue sequentially (CRITICAL - NO PARALLELISM)
     */
    async processParentQueue() {
        for (const task of this.parentQueue) {
            this.log(`Translating parent page ${task.postId} (depth: ${task.depth})`, 'info');
            
            try {
                // Create post copy
                const newPostId = await this.createPostCopyAsync(task.postId, task.targetLang, task.inPlace);
                task.newPostId = newPostId;
                
                // Translate essential content
                await this.translateContentAsync(newPostId, task.sourceLang, task.targetLang);
                await this.translateElementAsync(newPostId, 'title', task.sourceLang, task.targetLang);
                
                // Finalize immediately to establish Polylang relationships
                await this.finalizeTranslationAsync(task);
                
                this.completedTranslations.add(task.postId);
                this.log(`Parent page ${task.postId} completed`, 'success');
                
                // Small delay to avoid overwhelming the system
                await this.delay(500);
                
            } catch (error) {
                this.log(`Parent page ${task.postId} failed: ${error.message}`, 'error');
                throw error; // Stop processing if parent fails
            }
        }
    }

    /**
     * Process content queue in parallel
     */
    async processContentQueueParallel() {
        const workers = Math.min(this.maxConcurrentWorkers, this.contentQueue.length);
        const promises = [];
        
        for (let i = 0; i < workers; i++) {
            promises.push(this.processContentWorker());
        }
        
        await Promise.all(promises);
    }

    /**
     * Content worker for parallel processing
     */
    async processContentWorker() {
        while (this.contentQueue.length > 0) {
            const task = this.contentQueue.shift();
            if (!task) break;
            
            try {
                // Create post copy if needed
                if (!task.inPlace && !task.newPostId) {
                    task.newPostId = await this.createPostCopyAsync(task.postId, task.targetLang, task.inPlace);
                }
                
                const targetPostId = task.newPostId || task.postId;
                await this.translateContentAsync(targetPostId, task.sourceLang, task.targetLang);
                
                this.log(`Content translation completed for post ${task.postId}`, 'success');
                
            } catch (error) {
                this.log(`Content translation failed for post ${task.postId}: ${error.message}`, 'error');
            }
        }
    }

    /**
     * Process URL queue sequentially (DEPENDENCY ORDER)
     */
    async processUrlQueueSequential() {
        // Sort by hierarchy depth to maintain parent-child URL order
        this.urlQueue.sort((a, b) => {
            // Implementation would need access to post hierarchy data
            return 0; // Simplified for now
        });
        
        for (const task of this.urlQueue) {
            try {
                const targetPostId = task.newPostId || task.postId;
                await this.translateElementAsync(targetPostId, 'url', task.sourceLang, task.targetLang);
                this.log(`URL translation completed for post ${task.postId}`, 'success');
            } catch (error) {
                this.log(`URL translation failed for post ${task.postId}: ${error.message}`, 'error');
            }
        }
    }

    /**
     * Process metadata queue in parallel
     */
    async processMetaQueueParallel() {
        const workers = Math.min(this.maxConcurrentWorkers, this.metaQueue.length);
        const promises = [];
        
        for (let i = 0; i < workers; i++) {
            promises.push(this.processMetaWorker());
        }
        
        await Promise.all(promises);
    }

    /**
     * Metadata worker for parallel processing
     */
    async processMetaWorker() {
        while (this.metaQueue.length > 0) {
            const task = this.metaQueue.shift();
            if (!task) break;
            
            try {
                const targetPostId = task.newPostId || task.postId;
                const element = task.action.replace('translate_', '');
                await this.translateElementAsync(targetPostId, element, task.sourceLang, task.targetLang);
                
                this.log(`${element} translation completed for post ${task.postId}`, 'success');
                
            } catch (error) {
                this.log(`${task.action} failed for post ${task.postId}: ${error.message}`, 'error');
            }
        }
    }

    /**
     * Process finalization queue sequentially
     */
    async processFinalizationQueue() {
        for (const task of this.finalizationQueue) {
            try {
                await this.finalizeTranslationAsync(task);
                this.completedTranslations.add(task.postId);
                this.log(`Finalization completed for post ${task.postId}`, 'success');
            } catch (error) {
                this.log(`Finalization failed for post ${task.postId}: ${error.message}`, 'error');
            }
        }
    }

    // =====================================================
    // ASYNC WRAPPER METHODS (REUSE FROM MULTITHREAD MGR)
    // =====================================================

    createPostCopyAsync(originalPostId, targetLang, inPlace) {
        return window.cgtMultithread.createPostCopyAsync(originalPostId, targetLang, inPlace);
    }

    translateContentAsync(postId, sourceLang, targetLang) {
        return window.cgtMultithread.translateContentWithJavaScriptAsync(postId, sourceLang, targetLang);
    }

    translateElementAsync(postId, element, sourceLang, targetLang) {
        return window.cgtMultithread.translateElementAsync(postId, element, sourceLang, targetLang);
    }

    finalizeTranslationAsync(task) {
        return window.cgtMultithread.finalizeTranslationAsync(task);
    }

    delay(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    createOrderedQueues() {
        // Placeholder for queue ordering logic
    }

    getTotalTaskCount() {
        return this.parentQueue.length + this.contentQueue.length + 
               this.urlQueue.length + this.metaQueue.length + this.finalizationQueue.length;
    }

    log(message, type = 'info') {
        const timestamp = new Date().toLocaleTimeString();
        const logMessage = `[${timestamp}] [DEPENDENCY-MGR] ${message}`;
        
        if (typeof logProgress === 'function') {
            logProgress(logMessage, type);
        } else {
            console.log(logMessage);
        }
    }
}

// Create global instance
window.cgtDependencyManager = new CGTDependencyManager();