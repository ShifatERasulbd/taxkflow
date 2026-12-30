// Chat API (ChatController / ChatMessageController)
const HEADERS = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

/** `body`: sent as JSON; `form`: a FormData (files), sent as multipart */
async function requestJson(url, { method = 'GET', body, form, freshCookie = method !== 'GET' } = {}) {
    if (freshCookie) {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: HEADERS });
    }

    const response = await fetch(url, {
        method,
        credentials: 'include',
        // The browser sets a FormData's multipart Content-Type itself
        headers: body === undefined ? HEADERS : { ...HEADERS, 'Content-Type': 'application/json' },
        body: form ?? (body === undefined ? undefined : JSON.stringify(body)),
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const first = payload?.errors ? Object.values(payload.errors)[0]?.[0] : null;
        const fallback =
            response.status === 413
                ? 'The files are too large to send together (100 MB at most per message).'
                : response.status === 419
                  ? 'Your session has expired. Reload the page and try again.'
                  : `Request failed (${response.status})`;
        const error = new Error(first || payload?.message || fallback);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/** [{ id, name, email, department, online }]: the people the user may chat with */
export const fetchContacts = () => requestJson('/api/chat/contacts');

/** { total, conversations, last_incoming_id, call_cursor }: unread messages, the chats that have any, the newest message from someone else, and the newest call event */
export const fetchUnread = () => requestJson('/api/chat/unread');

/**
 * [{ id, type: direct|group, name, custom_name, created_by, other, participants: [{ id, name, email, online,
 * last_read_message_id }], last_message, unread_count, last_message_at }], the latest activity first
 */
export const fetchConversations = () => requestJson('/api/chat/conversations');

export const fetchConversation = (id) => requestJson(`/api/chat/conversations/${id}`);

/** { user_ids: [one id] } opens the direct chat; { user_ids, name } makes a group */
export const startConversation = (data) => requestJson('/api/chat/conversations', { method: 'POST', body: data });

export const renameConversation = (id, name) => requestJson(`/api/chat/conversations/${id}`, { method: 'PATCH', body: { name } });

export const addParticipants = (id, userIds) =>
    requestJson(`/api/chat/conversations/${id}/participants`, { method: 'POST', body: { user_ids: userIds } });

export const removeParticipant = (id, userId) => requestJson(`/api/chat/conversations/${id}/participants/${userId}`, { method: 'DELETE' });

/** { room_name, mode }: start an audio or video call and invite every other participant */
export const startCall = (id, mode) =>
    requestJson(`/api/chat/conversations/${id}/call`, { method: 'POST', body: { mode } });

/** { cursor, events, ice_servers }: news about calls after event `after` (null: this page just opened) */
export const fetchCallEvents = (after) => requestJson(`/api/chat/calls/events${after === null ? '' : `?after=${after}`}`);

/** { active, joined, people }: whether the call is still on for the user, and whether they answered it */
export const fetchCallStatus = (id, roomName) =>
    requestJson(`/api/chat/conversations/${id}/call?room_name=${encodeURIComponent(roomName)}`);

/** { people }: adds people to the call and rings them */
export const addCallPeople = (id, roomName, userIds) =>
    requestJson(`/api/chat/conversations/${id}/call/people`, { method: 'POST', body: { room_name: roomName, user_ids: userIds } });

/** `to`: the one person it's for (offer, answer, ice); without it, everyone in the call. Many are sent at once, so no cookie refresh. */
export const signalCall = (id, roomName, signal, payload = {}, to = null) =>
    requestJson(`/api/chat/conversations/${id}/call/signal`, {
        method: 'POST',
        body: { room_name: roomName, signal, payload, to },
        freshCookie: false,
    });

/**
 * { messages (oldest first), has_more, participants, server_time }. `before`: an older page; `since`: the
 * server_time of the last answer, for what changed since (new, edited and deleted messages).
 */
export const fetchMessages = (id, { before, since } = {}) => {
    const query = new URLSearchParams({ ...(before ? { before: String(before) } : {}), ...(since ? { since } : {}) }).toString();
    return requestJson(`/api/chat/conversations/${id}/messages${query ? `?${query}` : ''}`);
};

/** Text, files (File[]) and the message it replies to; with files it goes as multipart */
export const sendMessage = (id, { body = '', files = [], replyToId = null } = {}) => {
    const url = `/api/chat/conversations/${id}/messages`;
    if (!files.length) {
        return requestJson(url, { method: 'POST', body: { body, reply_to_id: replyToId } });
    }

    const form = new FormData();
    if (body) form.append('body', body);
    if (replyToId) form.append('reply_to_id', String(replyToId));
    files.forEach((file) => form.append('files[]', file, file.name));
    return requestJson(url, { method: 'POST', form });
};

/** One emoji per person: another replaces theirs, the same one again takes it off. Returns the message. */
export const reactToMessage = (messageId, emoji) =>
    requestJson(`/api/chat/messages/${messageId}/reactions`, { method: 'POST', body: { emoji } });

export const editMessage = (messageId, body) => requestJson(`/api/chat/messages/${messageId}`, { method: 'PATCH', body: { body } });

export const deleteMessage = (messageId) => requestJson(`/api/chat/messages/${messageId}`, { method: 'DELETE' });

/**
 * Intelligence: mode 'write' (text = a topic, e.g. "sick leave tomorrow") or 'improve' (text = the user's draft),
 * tone professional|formal|friendly, length short|standard|detailed, variant (+1 for "Try another").
 * → { text, understood: [labels], intent, tip }. Written inside the app (ChatWritingController); nothing is sent.
 */
export const composeMessage = (id, { mode, text, tone, length, variant = 0 }) =>
    requestJson(`/api/chat/conversations/${id}/compose`, { method: 'POST', body: { mode, text, tone, length, variant } });

/** { engine: 'ai' | 'rules', model }: whether the on-device AI is ready; it also loads it, so the first message is quicker */
export const intelligenceStatus = () => requestJson('/api/chat/intelligence/status', { method: 'POST', body: {} });

export const markRead = (id, messageId) =>
    requestJson(`/api/chat/conversations/${id}/read`, { method: 'POST', body: { message_id: messageId } });
