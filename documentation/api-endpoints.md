# SLA API Integration Documentation

## Overview

This document describes the integration between the CCEL website and the SLA (Semantic Library Assistant) API service for AI-powered theological assistance.

## ⚠️ Security Notice

**IMPORTANT**: The SLA API endpoint is not included in this public code repository as it connects to a paid LLM service. To use this code:

1. Set up your own SLA API service or equivalent
2. Replace `YOUR_SLA_API_ENDPOINT_HERE` with your actual API URL
3. Ensure proper API key management and access controls
4. Consider rate limiting and usage monitoring for cost control

## API Endpoints

### Base URL
```
YOUR_SLA_API_ENDPOINT_HERE
```
*Note: Replace with your actual SLA API endpoint URL*

### 1. Session Management

#### Create/Get Session
- **Endpoint**: `GET /query-agent-sessions`
- **Purpose**: Initialize a new conversation session or retrieve existing session
- **Headers**: 
  ```
  Accept: application/json
  ```
- **Response**:
  ```json
  {
    "session_id": "uuid-string",
    "created_at": "timestamp",
    "status": "active"
  }
  ```

### 2. Query Processing

#### Send Query
- **Endpoint**: `POST /query-agent`
- **Purpose**: Send user question to AI assistant
- **Headers**:
  ```
  Content-Type: application/json
  Accept: application/json
  x-session-id: [session-id]
  ```
- **Request Body**:
  ```json
  {
    "query": "What does Augustine say about the birth of Jesus?"
  }
  ```
- **Response**:
  ```json
  {
    "answer": "Based on Augustine's writings...",
    "sources": [
      {
        "record_id": "ccel/a/augustine/enchiridion.xml:chapter10-p3",
        "link": "https://ccel.org/ccel/augustine/enchiridion/enchiridion.chapter10.html",
        "citation_text": "Augustine, Enchiridion (Handbook on Faith, Hope, and Love)"
      }
    ],
    "conversation_history": [...],
    "session_id": "updated-session-id"
  }
  ```

## Integration Architecture

### Frontend (JavaScript)
```javascript
// Configuration
const API_BASE_URL = 'YOUR_SLA_API_ENDPOINT_HERE';

// Session creation
const response = await fetch(`${API_BASE_URL}/query-agent-sessions`, {
    method: 'GET',
    headers: { 'Accept': 'application/json' }
});

// Query submission
const response = await fetch(`${API_BASE_URL}/query-agent`, {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'x-session-id': sessionId
    },
    body: JSON.stringify({ query: userQuestion })
});
```

### Backend Integration (Laravel/PHP)
The integration is handled entirely on the frontend to avoid exposing API credentials and to enable real-time communication.

## Error Handling

### Common Error Scenarios

1. **Session Expired (404)**
   - **Response**: `404 Not Found`
   - **Action**: Create new session and retry request
   - **Implementation**: Automatic retry with exponential backoff

2. **CORS Issues**
   - **Symptom**: `TypeError: Failed to fetch`
   - **Cause**: Cross-origin request restrictions
   - **Solution**: SLA API configured to allow CCEL domain

3. **Rate Limiting (429)**
   - **Response**: `429 Too Many Requests`
   - **Action**: Implement request throttling and user feedback

4. **Service Unavailable (503)**
   - **Response**: `503 Service Unavailable`
   - **Action**: Show maintenance message with fallback options

### Error Handling Code
```javascript
try {
    const response = await fetch(apiEndpoint, requestConfig);
    
    if (response.ok) {
        return await response.json();
    } else if (response.status === 404) {
        // Session expired - create new session and retry
        await createNewSession();
        return await retryRequest();
    } else {
        throw new Error(`API Error: ${response.status}`);
    }
} catch (error) {
    if (error.name === 'TypeError' && error.message.includes('fetch')) {
        // CORS or network error
        showCORSError();
    } else {
        showGenericError();
    }
}
```

## Session Management

### Session Lifecycle
1. **Initialization**: Create session on chatbot first use
2. **Maintenance**: Include session ID in all subsequent requests
3. **Updates**: Handle session ID updates from API responses
4. **Expiration**: Detect 404 responses and create new sessions
5. **Cleanup**: Sessions expire automatically on server side

### Session Storage
- **Type**: In-memory JavaScript variable (not persistent)
- **Scope**: Per browser tab/window
- **Duration**: Until page refresh or navigation
- **Security**: No sensitive data stored locally

## Citation Processing

### Citation Format in API Response
```json
{
  "answer": "Augustine explains... [[1]](#source-1) ...more text... [[2]](#source-2)",
  "sources": [
    {
      "record_id": "ccel/a/augustine/enchiridion.xml:chapter10-p3",
      "link": "https://ccel.org/ccel/augustine/enchiridion/enchiridion.chapter10.html",
      "citation_text": "Augustine, Enchiridion"
    }
  ]
}
```

### Citation Link Conversion
1. **Parse Response**: Extract `answer` text and `sources` array
2. **Render Markdown**: Convert `[[1]](#source-1)` to `<span class="citation-ref">1</span>`
3. **DOM Processing**: Find citation spans and replace with clickable links
4. **Link Creation**: Generate `<a>` elements with proper CCEL URLs

### Citation Link HTML Output
```html
<a href="https://ccel.org/ccel/augustine/enchiridion/enchiridion.chapter10.html" 
   target="_blank" 
   rel="noopener" 
   class="chat-link citation-link" 
   title="Augustine, Enchiridion">1</a>
```

## Performance Considerations

### Request Optimization
- **Lazy Loading**: Chatbot only loads when user opens it
- **Session Reuse**: Maintain session across multiple queries
- **Debouncing**: Prevent rapid-fire requests from user
- **Caching**: No caching implemented (real-time responses required)

### Response Processing
- **Streaming**: Not implemented (responses are complete JSON)
- **Progressive Rendering**: Citations processed after markdown rendering
- **DOM Efficiency**: Batch DOM updates for better performance

## Security Considerations

### Cross-Origin Requests
- **CORS Policy**: SLA API allows requests from CCEL domains
- **Headers**: Standard JSON headers, session ID in custom header
- **Credentials**: No authentication credentials exposed to frontend

### Content Security
- **HTML Escaping**: All user input and API responses are HTML-escaped
- **Link Validation**: Citation links validated against CCEL domain
- **XSS Prevention**: No `innerHTML` usage with unescaped content

### Data Privacy
- **Session Data**: Sessions contain conversation history on SLA side
- **User Queries**: Processed by SLA service for AI responses
- **Local Storage**: No persistent storage of user data in browser

## Monitoring and Analytics

### Client-Side Logging
```javascript
// Success tracking
console.log('SLA Response Full:', apiResponse);
console.log('Session updated:', oldSessionId, 'to', newSessionId);

// Error tracking
console.error('SLA API Error - Status:', response.status);
console.error('Session creation failed:', error);
```

### Metrics to Track
- **API Response Times**: Monitor SLA service performance
- **Error Rates**: Track 404s, 500s, and CORS issues
- **Session Lifecycle**: Monitor session creation and expiration
- **Citation Conversion**: Success rate of citation link processing

### Health Monitoring
```javascript
async function healthCheck() {
    try {
        const response = await fetch(`${baseURL}/query-agent-sessions`, {
            method: 'GET',
            headers: { 'Accept': 'application/json' }
        });
        return response.ok;
    } catch (error) {
        return false;
    }
}
```

## Future Enhancements

### Planned Improvements
1. **Response Streaming**: Real-time response chunks for better UX
2. **Offline Support**: Cached responses for common queries
3. **Advanced Analytics**: User engagement and query pattern analysis
4. **Enhanced Error Recovery**: Smarter retry logic and fallback responses

### API Evolution
- **Versioning**: Monitor for API version updates from SLA team
- **New Features**: Watch for new endpoints or response formats
- **Performance**: Track and optimize API usage patterns

## Troubleshooting Guide

### Common Issues

1. **Citations Not Converting to Links**
   - Check console for `citation-ref` spans
   - Verify sources array in API response
   - Ensure DOM processing runs after markdown rendering

2. **CORS Errors**
   - Verify SLA API CORS configuration
   - Check browser security settings
   - Test with different browsers

3. **Session Management Issues**
   - Monitor session creation responses
   - Check for 404 responses indicating expired sessions
   - Verify `x-session-id` header format

4. **Slow Response Times**
   - Monitor network tab for request duration
   - Check SLA service status
   - Consider implementing request timeouts