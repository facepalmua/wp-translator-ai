// File: index.js

import { registerPlugin } from '@wordpress/plugins';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/edit-post';
import {
    PanelBody,
    SelectControl,
    Button,
    Spinner,
    ToggleControl,
    TextControl,
    CheckboxControl,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import { withSelect } from '@wordpress/data';
import { compose } from '@wordpress/compose';

const ChatGPTTranslateSidebar = (props) => {
    const { translatedMeta, alternateMeta, currentLanguage, originalLanguage, originalPostId } = props;
    const [sourceLang, setSourceLang] = useState('en');
    const [targetLang, setTargetLang] = useState('');
    const [selectedTypes, setSelectedTypes] = useState([]);
    const [isTranslating, setIsTranslating] = useState(false);
    const [translationProgress, setTranslationProgress] = useState([]);
    const [isTranslated, setIsTranslated] = useState(false);
    const [alternatePage, setAlternatePage] = useState('');
    const [currentLang, setCurrentLang] = useState('');
    const [origLang, setOrigLang] = useState('');
    const [originalPostID, setOriginalPostID] = useState('');
    const [duplicatePage, setDuplicatePage] = useState(false);
    const [newPageLink, setNewPageLink] = useState('');
    const [languages, setLanguages] = useState([
        { label: 'English', value: 'en' },
        { label: 'Russian', value: 'ru' },
    ]); // Default languages

    useEffect(() => {
        let formattedLanguages = [];
        if (
            window.cgt_ajax_object &&
            window.cgt_ajax_object.languages &&
            Array.isArray(window.cgt_ajax_object.languages) &&
            window.cgt_ajax_object.languages.length > 0
        ) {
            console.log(window.cgt_ajax_object.languages); // Should log ["en", "ru"] or custom language codes
            formattedLanguages = window.cgt_ajax_object.languages.map((lang) => {
                // Extended language mapping
                const languageNames = {
                    en: 'English',
                    es: 'Spanish',
                    fr: 'French',
                    de: 'German',
                    it: 'Italian',
                    pt: 'Portuguese',
                    ru: 'Russian',
                    zh: 'Chinese',
                    ja: 'Japanese',
                    ko: 'Korean',
                    ar: 'Arabic',
                    hi: 'Hindi',
                    pl: 'Polish',
                    nl: 'Dutch',
                    sv: 'Swedish',
                    da: 'Danish',
                    no: 'Norwegian',
                    fi: 'Finnish',
                    tr: 'Turkish',
                    cs: 'Czech',
                    hu: 'Hungarian',
                    ro: 'Romanian',
                    bg: 'Bulgarian',
                    hr: 'Croatian',
                    sk: 'Slovak',
                    sl: 'Slovenian',
                    et: 'Estonian',
                    lv: 'Latvian',
                    lt: 'Lithuanian',
                    uk: 'Ukrainian',
                    be: 'Belarusian',
                    ka: 'Georgian',
                    hy: 'Armenian',
                    he: 'Hebrew',
                    th: 'Thai',
                    vi: 'Vietnamese',
                    id: 'Indonesian',
                    ms: 'Malay',
                    tl: 'Filipino',
                    sw: 'Swahili',
                    af: 'Afrikaans'
                };
                return {
                    label: languageNames[lang] || lang.toUpperCase(),
                    value: lang,
                };
            });

            setLanguages(formattedLanguages);
            setSourceLang(formattedLanguages[0].value);
            // Set target language to second available option if available
            if (formattedLanguages.length > 1) {
                setTargetLang(formattedLanguages[1].value);
            }
        } else {
            // Fallback to default languages if AJAX languages are not available
            const defaultLanguages = [
                { label: 'English', value: 'en' },
                { label: 'Russian', value: 'ru' },
            ];

            formattedLanguages = defaultLanguages;
            setLanguages(formattedLanguages);
            setSourceLang('en');
            // Set target language to second default option
            if (formattedLanguages.length > 1) {
                setTargetLang(formattedLanguages[1].value);
            }
        }

        // Set meta fields from props correctly using boolean
        setIsTranslated(Boolean(translatedMeta));
        setAlternatePage(alternateMeta || '');

        // Set current language
        setCurrentLang(currentLanguage || '');

        // Set original language
        setOrigLang(originalLanguage || '');

        // Set original post ID
        setOriginalPostID(originalPostId || '');
    }, [translatedMeta, alternateMeta, currentLanguage, originalLanguage, originalPostId]);

    const translationOptions = [
        { label: 'Content', value: 'content' },
        { label: 'ACF Fields', value: 'acf' },
        { label: 'Excerpt', value: 'excerpt' },
        { label: 'Page URL', value: 'url' },
        { label: 'Yoast Meta Fields', value: 'yoast' },
        { label: 'Post Title', value: 'title' },
    ];

    const handleCheckboxChange = (type) => {
        setSelectedTypes((prevTypes) =>
            prevTypes.includes(type)
                ? prevTypes.filter((t) => t !== type)
                : [...prevTypes, type]
        );
    };

    const handleToggleAll = () => {
        const allTypes = translationOptions.map(option => option.value);
        const isAllSelected = allTypes.every(type => selectedTypes.includes(type));
        
        if (isAllSelected) {
            // If all are selected, deselect all
            setSelectedTypes([]);
        } else {
            // If not all are selected, select all
            setSelectedTypes(allTypes);
        }
    };

    const handleTranslateSelected = async () => {
        if (!targetLang) {
            alert('Please select a target language.');
            return;
        }

        if (selectedTypes.length === 0) {
            alert('Please select at least one translation type.');
            return;
        }

        setIsTranslating(true);
        setTranslationProgress([]);
        setNewPageLink(''); // Clear any previous link

        let workingPostId = wp.data.select('core/editor').getCurrentPostId();

        // Duplicate page if checkbox is checked
        if (duplicatePage) {
            try {
                setTranslationProgress((prev) => [...prev, { type: 'duplicate', status: 'pending' }]);

                const duplicateData = {
                    action: 'cgt_create_post_copy',
                    nonce: window.cgt_ajax_object.nonce,
                    post_id: workingPostId,
                    target_lang: targetLang,
                };

                const duplicateResponse = await fetch(window.cgt_ajax_object.ajax_url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    },
                    body: new URLSearchParams(duplicateData),
                });

                console.log(`Duplicate HTTP Status: ${duplicateResponse.status} ${duplicateResponse.statusText}`);
                
                // Handle duplicate response parsing with detailed error info
                const duplicateResponseText = await duplicateResponse.text();
                console.log(`Duplicate raw response (first 500 chars):`, duplicateResponseText.substring(0, 500));

                let duplicateResult;
                try {
                    duplicateResult = JSON.parse(duplicateResponseText);
                } catch (parseError) {
                    const errorDetails = `Failed to parse duplication response. HTTP ${duplicateResponse.status}.\n\nResponse preview:\n${duplicateResponseText.substring(0, 1000)}`;
                    
                    setTranslationProgress((prev) =>
                        prev.map((item) =>
                            item.type === 'duplicate' ? { ...item, status: 'error', message: errorDetails } : item
                        )
                    );
                    setIsTranslating(false);
                    return;
                }

                if (duplicateResult.success) {
                    workingPostId = duplicateResult.data.new_post_id;
                    const editLink = duplicateResult.data.edit_link;
                    setNewPageLink(editLink);
                    
                    setTranslationProgress((prev) =>
                        prev.map((item) =>
                            item.type === 'duplicate' ? { ...item, status: 'success' } : item
                        )
                    );
                } else {
                    let errorMessage = duplicateResult.data || 'Unknown duplication error';
                    
                    // Add debug info if available
                    if (duplicateResult.debug_info) {
                        errorMessage += `\n\nDebug Info:\n${JSON.stringify(duplicateResult.debug_info, null, 2)}`;
                    }
                    
                    setTranslationProgress((prev) =>
                        prev.map((item) =>
                            item.type === 'duplicate' ? { ...item, status: 'error', message: errorMessage } : item
                        )
                    );
                    setIsTranslating(false);
                    return;
                }
            } catch (error) {
                let errorMessage = `Duplication Network Error: ${error.message}`;
                
                if (error.name === 'TypeError' && error.message.includes('fetch')) {
                    errorMessage += '\n\nThis could indicate server connectivity issues during page duplication.';
                }
                
                setTranslationProgress((prev) =>
                    prev.map((item) =>
                        item.type === 'duplicate' ? { ...item, status: 'error', message: errorMessage } : item
                    )
                );
                setIsTranslating(false);
                return;
            }
        }

        for (const type of selectedTypes) {
            let action = '';
            switch (type) {
                case 'content':
                    action = 'cgt_translate';
                    break;
                case 'acf':
                    action = 'cgt_translate_acf';
                    break;
                case 'excerpt':
                    action = 'cgt_translate_excerpt';
                    break;
                case 'url':
                    action = 'cgt_translate_url';
                    break;
                case 'yoast':
                    action = 'cgt_translate_yoast';
                    break;
                case 'title':
                    action = 'cgt_translate_title';
                    break;
                default:
                    console.warn(`Unknown translation type: ${type}`);
                    continue;
            }

            // Handle content translation with streaming support
            if (type === 'content') {
                await handleContentTranslationWithProgress(workingPostId, sourceLang, targetLang, type);
            } else {
                // Handle other translation types normally
                setTranslationProgress((prev) => [...prev, { type, status: 'pending' }]);

                try {
                    const data = {
                        action: action,
                        nonce: window.cgt_ajax_object.nonce,
                        post_id: workingPostId,
                        source_lang: sourceLang,
                        target_lang: targetLang,
                    };

                    // Log the AJAX request data
                    console.log(`AJAX Request - Action: ${action}, Type: ${type}`, data);

                    const response = await fetch(window.cgt_ajax_object.ajax_url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        },
                        body: new URLSearchParams(data),
                    });

                    // Log response details for debugging
                    console.log(`HTTP Status: ${response.status} ${response.statusText}`);
                    
                    // Get the raw response text first
                    const responseText = await response.text();
                    console.log(`Raw response (first 500 chars):`, responseText.substring(0, 500));

                    let responseData;
                    try {
                        responseData = JSON.parse(responseText);
                    } catch (parseError) {
                        // Handle JSON parsing errors with detailed info
                        const errorDetails = `Failed to parse JSON response. HTTP ${response.status}.\n\nResponse preview:\n${responseText.substring(0, 1000)}`;
                        
                        setTranslationProgress((prev) =>
                            prev.map((item) =>
                                item.type === type ? { 
                                    ...item, 
                                    status: 'error', 
                                    message: errorDetails
                                } : item
                            )
                        );
                        console.error(`JSON Parse Error - Action: ${action}, Type: ${type}`, parseError);
                        console.error('Raw response:', responseText);
                        return;
                    }

                    // Log the parsed AJAX response
                    console.log(`AJAX Response - Action: ${action}, Type: ${type}`, responseData);

                    if (responseData.success) {
                        setTranslationProgress((prev) =>
                            prev.map((item) =>
                                item.type === type ? { ...item, status: 'success' } : item
                            )
                        );
                    } else {
                        // Format error message with more details
                        let errorMessage = responseData.data || 'Unknown error occurred';
                        
                        // If response has additional debug info, include it
                        if (responseData.debug_info) {
                            errorMessage += `\n\nDebug Info:\n${JSON.stringify(responseData.debug_info, null, 2)}`;
                        }
                        
                        setTranslationProgress((prev) =>
                            prev.map((item) =>
                                item.type === type ? { ...item, status: 'error', message: errorMessage } : item
                            )
                        );
                        console.error(`Translation failed for type: ${type}`, responseData);
                    }
                } catch (error) {
                    // Enhanced network error handling
                    let errorMessage = `Network Error: ${error.message}`;
                    
                    if (error.name === 'TypeError' && error.message.includes('fetch')) {
                        errorMessage += '\n\nThis could indicate:\n- Network connectivity issues\n- CORS problems\n- Server is unreachable';
                    }
                    
                    setTranslationProgress((prev) =>
                        prev.map((item) =>
                            item.type === type ? { ...item, status: 'error', message: errorMessage } : item
                        )
                    );
                    console.error(`Network Error - Action: ${action}, Type: ${type}`, error);
                }
            }
        }

        setIsTranslating(false);
    };

    // Handle content translation with streaming block progress
    const handleContentTranslationWithProgress = async (postId, sourceLang, targetLang, type) => {
        setTranslationProgress((prev) => [...prev, { 
            type, 
            status: 'pending', 
            blockProgress: { current: 0, total: 0, blockName: '' }
        }]);

        try {
            const data = {
                action: 'cgt_translate',
                nonce: window.cgt_ajax_object.nonce,
                post_id: postId,
                source_lang: sourceLang,
                target_lang: targetLang,
            };

            console.log(`Starting streaming content translation for post ${postId}`);

            const response = await fetch(window.cgt_ajax_object.ajax_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body: new URLSearchParams(data),
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';

            while (true) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });
                const lines = buffer.split('\n');
                buffer = lines.pop(); // Keep incomplete line in buffer

                for (const line of lines) {
                    if (line.trim()) {
                        try {
                            const data = JSON.parse(line);
                            console.log('Streaming data:', data);

                            if (data.type === 'block_progress') {
                                // Update block progress
                                setTranslationProgress((prev) =>
                                    prev.map((item) =>
                                        item.type === type ? {
                                            ...item,
                                            status: 'translating',
                                            blockProgress: {
                                                current: data.current,
                                                total: data.total,
                                                blockName: data.block_name,
                                                percentage: data.percentage
                                            }
                                        } : item
                                    )
                                );
                            } else if (data.type === 'success') {
                                // Translation completed
                                setTranslationProgress((prev) =>
                                    prev.map((item) =>
                                        item.type === type ? { ...item, status: 'success' } : item
                                    )
                                );
                            } else if (data.type === 'error') {
                                // Translation failed
                                setTranslationProgress((prev) =>
                                    prev.map((item) =>
                                        item.type === type ? { 
                                            ...item, 
                                            status: 'error', 
                                            message: data.message 
                                        } : item
                                    )
                                );
                            }
                        } catch (parseError) {
                            console.warn('Failed to parse streaming data:', line, parseError);
                        }
                    }
                }
            }

            // Process any remaining buffer
            if (buffer.trim()) {
                try {
                    const data = JSON.parse(buffer);
                    if (data.type === 'success') {
                        setTranslationProgress((prev) =>
                            prev.map((item) =>
                                item.type === type ? { ...item, status: 'success' } : item
                            )
                        );
                    }
                } catch (parseError) {
                    console.warn('Failed to parse final buffer:', buffer, parseError);
                }
            }

        } catch (error) {
            console.error('Streaming translation error:', error);
            setTranslationProgress((prev) =>
                prev.map((item) =>
                    item.type === type ? { 
                        ...item, 
                        status: 'error', 
                        message: `Streaming error: ${error.message}` 
                    } : item
                )
            );
        }
    };

    const handleMetaFieldChange = (field, value) => {
        const postId = wp.data.select('core/editor').getCurrentPostId();

        const data = {
            action: 'cgt_update_meta_fields',
            nonce: window.cgt_ajax_object.nonce,
            post_id: postId,
            field: field,
            value: value,
        };

        console.log('data handlemetagieldchange = ', data);

        fetch(window.cgt_ajax_object.ajax_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: new URLSearchParams(data),
        })
            .then((response) => response.json())
            .then((responseData) => {
                if (responseData.success) {
                    // Optionally, provide feedback to the user
                    console.log(`${field} updated successfully.`);
                } else {
                    console.error(`${field} update failed: `, responseData.data);
                }
            })
            .catch((error) => {
                console.error(`${field} update error: `, error);
            });
    };

    const handleCurrentLanguageChange = (value) => {
        setCurrentLang(value);
        handleMetaFieldChange('_cgt_current_language', value);
    };

    const handleOriginalLanguageChange = (value) => {
        setOrigLang(value);
        handleMetaFieldChange('_cgt_original_language', value);
    };

    const handleOriginalPostIDChange = (value) => {
        setOriginalPostID(value);
        handleMetaFieldChange('_cgt_original_post_id', value);
    };

    const handleAlternatePageChange = (value) => {
        setAlternatePage(value);
        handleMetaFieldChange('_cgt_alternative_url', value);
    };

    const renderTranslationStatus = () => {
        if (translationProgress.length === 0) return null;

        return (
            <PanelBody title="Translation Progress" initialOpen={true}>
                {translationProgress.map((item, index) => (
                    <div key={index} style={{ marginBottom: '15px', padding: '10px', border: '1px solid #ddd', borderRadius: '4px' }}>
                        <div style={{ marginBottom: '5px' }}>
                            <strong>{item.type.toUpperCase()}:</strong>{' '}
                            {item.status === 'pending' && (
                                <span style={{ color: '#f39c12' }}>⏳ Pending...</span>
                            )}
                            {item.status === 'translating' && (
                                <span style={{ color: '#3498db' }}>🔄 Translating...</span>
                            )}
                            {item.status === 'success' && (
                                <span style={{ color: '#27ae60' }}>✅ Success!</span>
                            )}
                            {item.status === 'error' && (
                                <span style={{ color: '#e74c3c' }}>❌ Error</span>
                            )}
                        </div>
                        {item.type === 'content' && item.blockProgress && item.blockProgress.total > 0 && (
                            <div style={{ marginTop: '8px', padding: '8px', backgroundColor: '#f8f9fa', border: '1px solid #e9ecef', borderRadius: '3px' }}>
                                <div style={{ marginBottom: '5px', fontSize: '12px', fontWeight: 'bold' }}>
                                    Block Progress: {item.blockProgress.current}/{item.blockProgress.total} ({item.blockProgress.percentage}%)
                                </div>
                                <div style={{ width: '100%', height: '6px', backgroundColor: '#e9ecef', borderRadius: '3px', overflow: 'hidden' }}>
                                    <div style={{ 
                                        width: `${item.blockProgress.percentage}%`, 
                                        height: '100%', 
                                        backgroundColor: '#3498db', 
                                        transition: 'width 0.3s ease' 
                                    }}></div>
                                </div>
                                {item.blockProgress.blockName && (
                                    <div style={{ marginTop: '4px', fontSize: '11px', color: '#666' }}>
                                        Current: {item.blockProgress.blockName}
                                    </div>
                                )}
                            </div>
                        )}
                        {item.status === 'error' && item.message && (
                            <div style={{ 
                                marginTop: '8px', 
                                padding: '8px', 
                                backgroundColor: '#ffeaea', 
                                border: '1px solid #e74c3c', 
                                borderRadius: '3px',
                                fontSize: '12px',
                                lineHeight: '1.4',
                                fontFamily: 'monospace',
                                wordBreak: 'break-word',
                                whiteSpace: 'pre-wrap'
                            }}>
                                <strong>Error Details:</strong><br />
                                {typeof item.message === 'string' ? item.message : JSON.stringify(item.message, null, 2)}
                            </div>
                        )}
                    </div>
                ))}
            </PanelBody>
        );
    };

    return (
        <div>
            <PluginSidebarMoreMenuItem target="cgt-translate-sidebar">
                CHAT GPT Translate
            </PluginSidebarMoreMenuItem>
            <PluginSidebar name="cgt-translate-sidebar" title="ChatGPT Translate">
                <PanelBody title="Translation Settings" initialOpen={true}>
                    <SelectControl
                        label="Source Language"
                        value={sourceLang}
                        options={languages.map((lang) => ({
                            label: lang.label,
                            value: lang.value,
                        }))}
                        onChange={(value) => setSourceLang(value)}
                    />
                    <SelectControl
                        label="Target Language"
                        value={targetLang}
                        options={languages.map((lang) => ({
                            label: lang.label,
                            value: lang.value,
                        }))}
                        onChange={(value) => setTargetLang(value)}
                    />
                </PanelBody>

                <PanelBody title="Select Elements to Translate" initialOpen={true}>
                    <div style={{ marginBottom: '15px', paddingBottom: '10px', borderBottom: '1px solid #ddd' }}>
                        <Button
                            isSecondary
                            onClick={handleToggleAll}
                            style={{ marginBottom: '10px' }}
                        >
                            {translationOptions.every(option => selectedTypes.includes(option.value)) 
                                ? 'Deselect All' 
                                : 'Select All'
                            }
                        </Button>
                    </div>
                    {translationOptions.map((option) => (
                        <CheckboxControl
                            key={option.value}
                            label={option.label}
                            checked={selectedTypes.includes(option.value)}
                            onChange={() => handleCheckboxChange(option.value)}
                        />
                    ))}
                </PanelBody>

                <PanelBody title="Translation Options" initialOpen={true}>
                    <CheckboxControl
                        label="Duplicate page and translate copy"
                        checked={duplicatePage}
                        onChange={(value) => setDuplicatePage(value)}
                        help="Creates a new page copy and translates it instead of modifying the current page"
                    />
                </PanelBody>

                <PanelBody title="Translate Selected Elements" initialOpen={true}>
                    <Button
                        isPrimary
                        onClick={handleTranslateSelected}
                        disabled={isTranslating}
                    >
                        {isTranslating ? <Spinner /> : 'Translate Selected'}
                    </Button>
                    {newPageLink && (
                        <div style={{ marginTop: '10px' }}>
                            <p><strong>New translated page created:</strong></p>
                            <a href={newPageLink} target="_blank" rel="noopener noreferrer">
                                Edit new translated page
                            </a>
                        </div>
                    )}
                </PanelBody>

                {renderTranslationStatus()}

                <PanelBody title="Meta Fields for Translated Pages" initialOpen={true}>
                    <ToggleControl
                        label="Mark as Translated Page"
                        checked={isTranslated}
                        onChange={(value) => {
                            setIsTranslated(value);
                            handleMetaFieldChange('_cgt_translated_page', value ? '1' : '0');
                        }}
                    />
                    <TextControl
                        label="Alternative Page URL"
                        value={alternatePage}
                        onChange={handleAlternatePageChange}
                        placeholder="https://example.com/original-page/"
                    />
                    <SelectControl
                        label="Current Language"
                        value={currentLang}
                        options={languages.map((lang) => ({
                            label: lang.label,
                            value: lang.value,
                        }))}
                        onChange={(value) => handleCurrentLanguageChange(value)}
                    />
                    <SelectControl
                        label="Original Language"
                        value={origLang}
                        options={languages.map((lang) => ({
                            label: lang.label,
                            value: lang.value,
                        }))}
                        onChange={(value) => handleOriginalLanguageChange(value)}
                    />
                    <TextControl
                        label="Original Post ID"
                        value={originalPostID}
                        onChange={(value) => handleOriginalPostIDChange(value)}
                        placeholder="12345"
                    />
                </PanelBody>
            </PluginSidebar>
        </div>
    );
};

const EnhancedChatGPTTranslateSidebar = compose([
    withSelect((select) => {
        const languagesData = select('core').getEntityRecords('taxonomy', 'language', { per_page: -1 });

        const languages = languagesData && languagesData.length > 0
            ? languagesData.map(lang => ({
                label: lang.name,
                value: lang.slug,
            }))
            : [
                { label: 'English', value: 'en' },
                { label: 'Spanish', value: 'es' },
            ];

        // Fetch meta fields from the current post
        const postId = select('core/editor').getCurrentPostId();
        const meta = select('core/editor').getEditedPostAttribute('meta');

        return {
            languages: languages,
            translatedMeta: meta['_cgt_translated_page'],
            alternateMeta: meta['_cgt_alternative_url'],
            currentLanguage: meta['_cgt_current_language'],
            originalLanguage: meta['_cgt_original_language'],
            originalPostId: meta['_cgt_original_post_id'],
        };
    }),
])(ChatGPTTranslateSidebar);

registerPlugin('cgt-translate-plugin', {
    render: EnhancedChatGPTTranslateSidebar,
});