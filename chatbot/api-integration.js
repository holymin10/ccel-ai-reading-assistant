/**
 * API Integration JavaScript for CCEL AI Chatbot
 * 
 * This module handles communication with the SLA (Semantic Library Assistant) API
 * Author: Sungmin Choi (Calvin University CS Senior Project)
 */

class CCELChatbotAPI {
    constructor() {
        this.baseURL = process.env.SLA_API_URL || 'YOUR_API_ENDPOINT_HERE';
        this.sessionId = null;
        this.maxRetries = 3;
        this.retryDelay = 1000; // 1 second
    }

    /**
     * Create a new session with the SLA API
     * @returns {Promise<string>} Session ID
     */
    async createSession() {
        try {
            const response = await fetch(`${this.baseURL}/query-agent-sessions`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                }
            });
            
            if (response.ok) {
                const data = await response.json();
                this.sessionId = data.session_id || data.id || this.generateFallbackSession();
                console.log('Session created via API:', this.sessionId);
            } else {
                this.sessionId = this.generateFallbackSession();
                console.log('Session API failed, using fallback:', this.sessionId);
            }
        } catch (error) {
            this.sessionId = this.generateFallbackSession();
            console.log('Session creation error, using fallback:', this.sessionId);
        }
        
        return this.sessionId;
    }

    /**
     * Generate a fallback session ID when API is unavailable
     * @returns {string} Generated session ID
     */
    generateFallbackSession() {
        return 'ccel_session_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    /**
     * Send a query to the SLA API with automatic retry logic
     * @param {string} query - The user's question
     * @param {number} retryCount - Current retry attempt
     * @returns {Promise<Object>} API response data
     */
    async sendQuery(query, retryCount = 0) {
        // Ensure we have a session
        if (!this.sessionId) {
            await this.createSession();
        }

        try {
            const response = await fetch(`${this.baseURL}/query-agent`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'x-session-id': this.sessionId, // Session ID in header
                },
                body: JSON.stringify({
                    query: query
                })
            });

            if (response.ok) {
                const data = await response.json();
                
                // Handle session updates from the server
                if (data.session_id && data.session_id !== this.sessionId) {
                    console.log('Session updated from', this.sessionId, 'to', data.session_id);
                    this.sessionId = data.session_id;
                }

                return {
                    success: true,
                    data: data,
                    answer: data.answer || data.response || data.result || data.message,
                    sources: data.sources || [],
                    sessionId: data.session_id
                };

            } else if (response.status === 404 && retryCount < this.maxRetries) {
                // Session not found - create new session and retry
                console.log('Session not found, creating new session and retrying...');
                await this.createSession();
                
                // Wait before retrying
                await this.delay(this.retryDelay);
                
                return this.sendQuery(query, retryCount + 1);

            } else {
                throw new Error(`API request failed with status ${response.status}`);
            }

        } catch (error) {
            if (retryCount < this.maxRetries) {
                console.log(`Retry ${retryCount + 1}/${this.maxRetries} after error:`, error.message);
                await this.delay(this.retryDelay * (retryCount + 1)); // Exponential backoff
                return this.sendQuery(query, retryCount + 1);
            }

            return {
                success: false,
                error: error.message,
                isCORSError: error.name === 'TypeError' && error.message.includes('fetch')
            };
        }
    }

    /**
     * Utility function to add delay
     * @param {number} ms - Milliseconds to delay
     * @returns {Promise}
     */
    delay(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    /**
     * Get current session ID
     * @returns {string} Current session ID
     */
    getSessionId() {
        return this.sessionId;
    }

    /**
     * Reset session (force creation of new session)
     */
    resetSession() {
        this.sessionId = null;
    }

    /**
     * Health check for the API
     * @returns {Promise<boolean>} True if API is accessible
     */
    async healthCheck() {
        try {
            const response = await fetch(`${this.baseURL}/query-agent-sessions`, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            return response.ok;
        } catch (error) {
            return false;
        }
    }
}

/**
 * Citation Processing Utilities
 */
class CitationProcessor {
    /**
     * Convert citation spans to clickable links using sources data
     * @param {Element} messageElement - The DOM element containing the message
     * @param {Array} sources - Array of source objects from API response
     */
    static processCitations(messageElement, sources) {
        if (!sources || sources.length === 0) return;

        sources.forEach((source, index) => {
            const citationNum = index + 1;
            const citationSpans = messageElement.querySelectorAll('.citation-ref');
            
            citationSpans.forEach(span => {
                if (span.textContent.trim() === citationNum.toString()) {
                    const link = document.createElement('a');
                    link.href = source.link;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.className = 'chat-link citation-link';
                    link.title = source.citation_text;
                    link.textContent = citationNum.toString();
                    
                    // Replace the span with the link
                    span.parentNode.replaceChild(link, span);
                    console.log(`Converted citation ${citationNum} to clickable link: ${source.link}`);
                }
            });
        });
    }

    /**
     * Validate that a source object has required properties
     * @param {Object} source - Source object to validate
     * @returns {boolean} True if valid
     */
    static isValidSource(source) {
        return source && 
               typeof source.link === 'string' && 
               source.link.startsWith('http') &&
               typeof source.citation_text === 'string';
    }
}

/**
 * Markdown Processing Utilities
 */
class MarkdownProcessor {
    /**
     * Render basic markdown to HTML
     * @param {string} text - Raw markdown text
     * @returns {string} HTML string
     */
    static render(text) {
        // Escape HTML first
        text = this.escapeHtml(text);
        
        // Process markdown elements
        text = text
            // Citations: [[1]](#source-1) -> styled spans
            .replace(/\[\[([^\]]+)\]\]\(([^)]+)\)/g, '<sup><span class="citation-ref">$1</span></sup>')
            
            // Links: [text](url)
            .replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="chat-link">$1</a>')
            
            // Bold: **text**
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            
            // Italic: *text*
            .replace(/(?<!\*)\*([^*\n]+)\*(?!\*)/g, '<em>$1</em>')
            
            // Code: `text`
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            
            // Headers
            .replace(/^### (.+)$/gm, '<h3>$1</h3>')
            .replace(/^## (.+)$/gm, '<h2>$1</h2>')
            .replace(/^# (.+)$/gm, '<h1>$1</h1>')
            
            // Line breaks
            .replace(/\n\n/g, '</p><p>')
            .replace(/\n/g, '<br>');
        
        // Wrap in paragraphs
        if (!text.match(/^<(h[1-6]|ul|ol|blockquote|div)/)) {
            text = '<p>' + text + '</p>';
        }
        
        // Clean up empty paragraphs
        text = text.replace(/<p><\/p>/g, '');
        
        return text;
    }

    /**
     * Escape HTML characters for security
     * @param {string} unsafe - Raw text
     * @returns {string} HTML-escaped text
     */
    static escapeHtml(unsafe) {
        return unsafe
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }
}

/**
 * Clipboard Utilities
 */
class ClipboardManager {
    /**
     * Copy text to clipboard with fallback for older browsers
     * @param {string} text - Text to copy
     * @returns {Promise<boolean>} True if successful
     */
    static async copyText(text) {
        // Remove HTML tags for plain text copying
        const plainText = this.stripHtml(text);
        
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(plainText);
                return true;
            } catch (err) {
                console.error('Clipboard API failed:', err);
                return this.fallbackCopy(plainText);
            }
        } else {
            return this.fallbackCopy(plainText);
        }
    }

    /**
     * Fallback copy method for older browsers
     * @param {string} text - Text to copy
     * @returns {boolean} True if successful
     */
    static fallbackCopy(text) {
        const textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.position = "fixed";
        textArea.style.left = "-999999px";
        textArea.style.top = "-999999px";
        
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        
        try {
            const successful = document.execCommand('copy');
            document.body.removeChild(textArea);
            return successful;
        } catch (err) {
            console.error('Fallback copy failed:', err);
            document.body.removeChild(textArea);
            return false;
        }
    }

    /**
     * Strip HTML tags from text
     * @param {string} html - HTML string
     * @returns {string} Plain text
     */
    static stripHtml(html) {
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = html;
        return tempDiv.textContent || tempDiv.innerText || '';
    }
}

// Export classes for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        CCELChatbotAPI,
        CitationProcessor,
        MarkdownProcessor,
        ClipboardManager
    };
}