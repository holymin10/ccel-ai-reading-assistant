<?php
/** 
 * Global Chatbot Partial
 * 
 * AI Chatbot available on all pages of CCEL
 * Provides theological assistance and research help
 * 
 * Author: Sungmin Choi (Calvin University CS Senior Project)
 * Integration with SLA API service for AI-powered theological assistance
 */
?>

<!-- AI Chatbot Float Button - Global -->
<div id="global-ai-chatbot" class="ai-chatbot-container">
    <button id="global-chatbot-toggle" class="ai-chatbot-float-btn" title="Ask CCEL a Question">
        <i class="fas fa-magic"></i>
    </button>
    
    <!-- Chatbot Window (initially hidden) -->
    <div id="global-chatbot-window" class="ai-chatbot-window" style="display: none;">
        <div class="ai-chatbot-header">
            <h5>Ask CCEL a Question</h5>
            <div class="chatbot-header-buttons">
                <button id="global-chatbot-close" class="ai-chatbot-close-btn" title="Close">&times;</button>
            </div>
        </div>
        <div class="ai-chatbot-body">
            <div id="global-custom-chat" style="display: flex; flex-direction: column; height: 100%;">
                <div id="global-chatbot-messages" class="ai-chatbot-messages">
                    <div class="ai-message">
                        <p>Hello! I'm your Christian Library Assistant. I can help you with theological research, explain concepts, or answer questions about church history and doctrine. How can I assist you today?</p>
                    </div>
                </div>
                <div class="ai-chatbot-input-area">
                    <textarea id="global-chatbot-input" placeholder="Ask me about theology, church history, or any Christian topic..." rows="2"></textarea>
                    <button id="global-chatbot-send" class="ai-chatbot-send-btn">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * Global AI Chatbot JavaScript Implementation
 * 
 * This script handles:
 * - UI interaction and toggle functionality
 * - API communication with SLA service
 * - Session management with automatic retry
 * - Markdown rendering with citation processing
 * - DOM-based citation link conversion
 * 
 * Author: Sungmin Choi
 */
document.addEventListener('DOMContentLoaded', function() {
    // Configuration - Replace with your actual API endpoint
    const API_BASE_URL = 'YOUR_API_ENDPOINT_HERE';
    
    const chatbotToggle = document.getElementById('global-chatbot-toggle');
    const chatbotWindow = document.getElementById('global-chatbot-window');
    const chatbotClose = document.getElementById('global-chatbot-close');
    const chatbotInput = document.getElementById('global-chatbot-input');
    const chatbotSend = document.getElementById('global-chatbot-send');
    const chatbotMessages = document.getElementById('global-chatbot-messages');
    
    let isOpen = false;
    let sessionId = null;
    
    // Initialize session on load
    createSession();
    
    // Toggle chatbot visibility
    chatbotToggle.addEventListener('click', function() {
        isOpen = !isOpen;
        chatbotWindow.style.display = isOpen ? 'block' : 'none';
        if (isOpen) {
            chatbotInput.focus();
        }
    });
    
    // Close chatbot
    chatbotClose.addEventListener('click', function() {
        isOpen = false;
        chatbotWindow.style.display = 'none';
    });
    
    // Send message functionality
    chatbotSend.addEventListener('click', sendMessage);
    chatbotInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
    
    // Main message sending function
    async function sendMessage() {
        const message = chatbotInput.value.trim();
        if (!message) return;
        
        // Add user message to chat
        addMessage(message, 'user');
        chatbotInput.value = '';
        
        // Add typing indicator
        addTypingIndicator();
        
        // Disable send button during processing
        chatbotSend.disabled = true;
        
        try {
            // Ensure we have a session
            if (!sessionId) {
                await createSession();
            }
            
            // Send the message to the SLA query agent
            const response = await fetch(`${API_BASE_URL}/query-agent`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'x-session-id': sessionId,  // Session ID in header
                },
                body: JSON.stringify({
                    query: message
                })
            });
            
            if (response.ok) {
                const data = await response.json();
                removeTypingIndicator();
                
                // Handle session updates
                if (data.session_id && data.session_id !== sessionId) {
                    console.log('Session updated from', sessionId, 'to', data.session_id);
                    sessionId = data.session_id;
                }
                
                // Handle different possible response formats
                const aiResponse = data.answer || data.response || data.result || data.message || 'I received your message but couldn\\'t parse the response properly.';
                const sources = data.sources || [];
                
                // Debug logging
                console.log('SLA Response Full:', data);
                console.log('AI Response Text:', aiResponse);
                console.log('Sources:', sources);
                
                // Add the message with sources for link processing
                addMessage(aiResponse, 'ai', sources);
            } else if (response.status === 404) {
                // Handle session not found - create new session and retry
                console.log('Session not found, creating new session and retrying...');
                removeTypingIndicator();
                await createSession();
                // Retry the request with new session
                await sendMessage();
                return;
            } else {
                console.error('SLA API Error - Status:', response.status);
                const errorText = await response.text();
                console.error('Error details:', errorText);
                throw new Error(`API request failed with status ${response.status}`);
            }
            
        } catch (error) {
            console.error('Error communicating with SLA:', error);
            removeTypingIndicator();
            
            // Check if it's a CORS error
            if (error.name === 'TypeError' && error.message.includes('fetch')) {
                addMessage('Unable to connect due to CORS restrictions. The SLA service may need to allow cross-origin requests from this domain.', 'ai');
            } else {
                addMessage('Sorry, I\\'m having trouble connecting to the AI service right now. Please try again later.', 'ai');
            }
        } finally {
            chatbotSend.disabled = false;
        }
    }
    
    // Create a new session ID
    async function createSession() {
        try {
            // Try using GET for session creation
            const response = await fetch(`${API_BASE_URL}/query-agent-sessions`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                }
            });
            
            if (response.ok) {
                const data = await response.json();
                sessionId = data.session_id || data.id || generateFallbackSession();
                console.log('Global chat session created via API:', sessionId);
            } else {
                sessionId = generateFallbackSession();
                console.log('Session API failed, using fallback:', sessionId);
            }
        } catch (error) {
            sessionId = generateFallbackSession();
            console.log('Session creation error, using fallback:', sessionId);
        }
    }
    
    function generateFallbackSession() {
        return 'ccel_session_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }
    
    // Add message to chat
    function addMessage(text, sender, sources = []) {
        const messageDiv = document.createElement('div');
        messageDiv.className = sender === 'user' ? 'user-message' : 'ai-message';
        
        if (sender === 'ai') {
            // Render markdown for AI messages with source links
            const messageContent = document.createElement('div');
            messageContent.className = 'message-content';
            const processedHTML = renderMarkdown(text);
            console.log('HTML before citation processing:', processedHTML.substring(0, 800));
            console.log('Full HTML search for citations:', processedHTML.includes('[[1]]') ? 'Found [[1]]' : 'No [[1]] found');
            console.log('Search for citation-ref spans:', processedHTML.includes('citation-ref') ? 'Found citation-ref spans' : 'No citation-ref spans');
            messageContent.innerHTML = processedHTML;
            
            // Now post-process the DOM to convert citations to links
            if (sources.length > 0) {
                sources.forEach((source, index) => {
                    const citationNum = index + 1;
                    const citationSpans = messageContent.querySelectorAll('.citation-ref');
                    citationSpans.forEach(span => {
                        if (span.textContent.trim() === citationNum.toString()) {
                            const link = document.createElement('a');
                            link.href = source.link;
                            link.target = '_blank';
                            link.rel = 'noopener';
                            link.className = 'chat-link citation-link';
                            link.title = source.citation_text;
                            link.textContent = citationNum.toString();
                            span.parentNode.replaceChild(link, span);
                            console.log(`Converted citation ${citationNum} to clickable link`);
                        }
                    });
                });
            }
            
            // Create copy button for AI messages
            const copyBtn = document.createElement('button');
            copyBtn.className = 'copy-message-btn-bottom';
            copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy to clipboard';
            copyBtn.title = 'Copy message to clipboard';
            
            // Add copy functionality
            copyBtn.addEventListener('click', function() {
                copyToClipboard(text);
                copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                copyBtn.style.background = '#28a745';
                setTimeout(() => {
                    copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy to clipboard';
                    copyBtn.style.background = '';
                }, 2000);
            });
            
            messageDiv.appendChild(messageContent);
            messageDiv.appendChild(copyBtn);
        } else {
            // Keep user messages as plain text
            messageDiv.innerHTML = '<p>' + escapeHtml(text) + '</p>';
        }
        
        chatbotMessages.appendChild(messageDiv);
        chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
    }
    
    // Copy to clipboard function
    function copyToClipboard(text) {
        // Remove HTML tags for plain text copying
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = text;
        const plainText = tempDiv.textContent || tempDiv.innerText || '';
        
        if (navigator.clipboard && window.isSecureContext) {
            // Use modern clipboard API
            navigator.clipboard.writeText(plainText).catch(err => {
                console.error('Failed to copy: ', err);
                fallbackCopyTextToClipboard(plainText);
            });
        } else {
            // Fallback for older browsers
            fallbackCopyTextToClipboard(plainText);
        }
    }
    
    // Fallback copy method
    function fallbackCopyTextToClipboard(text) {
        const textArea = document.createElement("textarea");
        textArea.value = text;
        
        // Avoid scrolling to bottom
        textArea.style.top = "0";
        textArea.style.left = "0";
        textArea.style.position = "fixed";
        
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        
        try {
            document.execCommand('copy');
        } catch (err) {
            console.error('Fallback: Oops, unable to copy', err);
        }
        
        document.body.removeChild(textArea);
    }
    
    // Simple markdown renderer for common formatting
    function renderMarkdown(text) {
        return renderMarkdownContinue(escapeHtml(text));
    }
    
    // Continue markdown processing without HTML escaping
    function renderMarkdownContinue(text) {
        // Convert markdown to HTML (text is already HTML-escaped)
        text = text
            // Academic citations: [[1]](#source-1) - make them styled spans that we can convert to links later
            .replace(/\\[\\[([^\\]]+)\\]\\]\\(([^)]+)\\)/g, '<sup><span class="citation-ref">$1</span></sup>')
            
            // Regular links: [text](url) - process links
            .replace(/\\[([^\\]]+)\\]\\(([^)]+)\\)/g, '<a href="$2" target="_blank" rel="noopener" class="chat-link">$1</a>')
            
            // Handle bare URLs that might be returned
            .replace(/https?:\\/\\/[^\\s<>"{}|\\\\^`[\\]]+/g, '<a href="$&" target="_blank" rel="noopener" class="chat-link">$&</a>')
            
            // Handle reference-style links: [text][ref] (some markdown parsers use this)
            .replace(/\\[([^\\]]+)\\]\\[([^\\]]+)\\]/g, '<span class="markdown-ref-link" data-ref="$2">$1</span>')
            
            // Bold: **text** or __text__
            .replace(/\\*\\*([^*]+)\\*\\*/g, '<strong>$1</strong>')
            .replace(/__([^_]+)__/g, '<strong>$1</strong>')
            
            // Italic: *text* or _text_ (but avoid conflicts with existing ** and __)
            .replace(/(?<!\\*)\\*([^*\\n]+)\\*(?!\\*)/g, '<em>$1</em>')
            .replace(/(?<!_)_([^_\\n]+)_(?!_)/g, '<em>$1</em>')
            
            // Code: `text`
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            
            // Headers: # text, ## text, ### text (process before other formatting)
            .replace(/^### (.+)$/gm, '<h3>$1</h3>')
            .replace(/^## (.+)$/gm, '<h2>$1</h2>')
            .replace(/^# (.+)$/gm, '<h1>$1</h1>')
            
            // Blockquotes: > text
            .replace(/^> (.+)$/gm, '<blockquote>$1</blockquote>')
            
            // Lists: - item or * item
            .replace(/^[-*] (.+)$/gm, '<li>$1</li>')
            
            // Line breaks: convert double \\n to paragraph breaks, single \\n to <br>
            .replace(/\\n\\n/g, '</p><p>')
            .replace(/\\n/g, '<br>');
            
        // Wrap content in paragraphs if not already wrapped in other elements
        if (!text.match(/^<(h[1-6]|ul|ol|blockquote|div)/)) {
            text = '<p>' + text + '</p>';
        }
            
        // Wrap consecutive <li> elements in <ul>
        text = text.replace(/(<li>.*?<\\/li>)(\\s*<li>.*?<\\/li>)*/gs, function(match) {
            return '<ul>' + match + '</ul>';
        });
        
        // Clean up multiple <ul> tags
        text = text.replace(/<\\/ul>\\s*<ul>/g, '');
        
        // Clean up empty paragraphs
        text = text.replace(/<p><\\/p>/g, '');
        
        return text;
    }
    
    // Add typing indicator
    function addTypingIndicator() {
        const typingDiv = document.createElement('div');
        typingDiv.className = 'ai-message typing-indicator';
        typingDiv.innerHTML = '<p><i class="fas fa-spinner fa-spin"></i> Thinking...</p>';
        typingDiv.id = 'global-typing-indicator';
        chatbotMessages.appendChild(typingDiv);
        chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
    }
    
    // Remove typing indicator
    function removeTypingIndicator() {
        const typingIndicator = document.getElementById('global-typing-indicator');
        if (typingIndicator) {
            typingIndicator.remove();
        }
    }
    
    // HTML escape function for security
    function escapeHtml(unsafe) {
        return unsafe
             .replace(/&/g, "&amp;")
             .replace(/</g, "&lt;")
             .replace(/>/g, "&gt;")
             .replace(/"/g, "&quot;")
             .replace(/'/g, "&#039;");
    }
    
    // Keyboard shortcut to toggle chatbot (Ctrl/Cmd + /)
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === '/') {
            e.preventDefault();
            chatbotToggle.click();
        }
    });
});
</script>