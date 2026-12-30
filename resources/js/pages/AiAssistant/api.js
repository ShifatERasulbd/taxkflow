// The AI Assistant's endpoints (/api/ai/...)
const HEADERS = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

async function requestJson(url, { method = 'GET', body } = {}) {
    const response = await fetch(url, {
        method,
        credentials: 'include',
        headers: body === undefined ? HEADERS : { ...HEADERS, 'Content-Type': 'application/json' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const first = payload?.errors ? Object.values(payload.errors)[0]?.[0] : null;
        const fallback =
            response.status === 419
                ? 'Your session has expired. Reload the page and try again.'
                : response.status === 429 && !payload?.retry_after
                  ? 'Too many requests in a short time. Wait a minute and try again.'
                  : `Request failed (${response.status})`;
        const error = new Error(first || payload?.message || fallback);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/**
 * { message, history: [{ role: 'user' | 'assistant', content }], image_id } (the earlier turns, not including this
 * message; image_id: the image made last in this chat, so "make it brighter" changes it, or null)
 * → { reply, engine: 'image' | 'knowledge' | 'web' | 'ai' | 'rules', question_id, image? }
 */
export const sendMessage = (message, history = [], imageId = null) =>
    requestJson('/api/ai/chat', { method: 'POST', body: { message, history, image_id: imageId } });

/**
 * A picture asked for in the chat: how far the drawing got, and the picture once it is drawn
 * → { image: { status: 'pending' | 'ready' | 'failed', ... }, progress: { status, step, steps, position } | null, message }
 */
export const getImage = (imageId) => requestJson(`/api/ai/images/${imageId}`);

/** rating: 1 (helpful), -1 (not helpful) or 0 (take the rating back) → { rating } */
export const sendFeedback = (questionId, rating) =>
    requestJson(`/api/ai/chat/${questionId}/feedback`, { method: 'POST', body: { rating } });
