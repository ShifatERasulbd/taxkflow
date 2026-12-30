import { differenceInCalendarDays, format, isToday, isYesterday } from 'date-fns';

/** "10:42 AM" */
export const timeOf = (iso) => (iso ? format(new Date(iso), 'p') : '');

/** The chat list's time: "10:42 AM", "Yesterday", "Mon" (this week) or "21/11/26" */
export function listTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (isToday(d)) return format(d, 'p');
    if (isYesterday(d)) return 'Yesterday';
    if (differenceInCalendarDays(new Date(), d) < 7) return format(d, 'EEE');
    return format(d, 'dd/MM/yy');
}

/** The line between days in a chat: "Today", "Yesterday", "Monday, 17 November 2026" */
export function dayLabel(iso) {
    const d = new Date(iso);
    if (isToday(d)) return 'Today';
    if (isYesterday(d)) return 'Yesterday';
    return format(d, 'EEEE, d MMMM yyyy');
}

export const sameDay = (a, b) => new Date(a).toDateString() === new Date(b).toDateString();

/** Same as ChatMessageReaction::EMOJIS (the exact characters: ❤️ carries a variation selector) */
export const REACTION_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏', '🎉', '🔥'];

/** Same as ChatAttachment::EXTENSIONS / MAX_KB / MAX_TOTAL_KB / MAX_FILES */
export const ATTACHMENT_EXTENSIONS = [
    'jpg', 'jpeg', 'jfif', 'pjpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'heic', 'heif', 'tif', 'tiff',
    'mp4', 'mov', 'm4v', 'webm', 'avi', 'mkv', '3gp',
    'mp3', 'm4a', 'wav', 'ogg', 'aac', 'opus',
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf',
    'txt', 'csv', 'md', 'json',
    'zip', 'rar', '7z',
];
export const MAX_ATTACHMENT_BYTES = 50 * 1024 * 1024;
export const MAX_TOTAL_ATTACHMENT_BYTES = 100 * 1024 * 1024;
export const MAX_ATTACHMENTS = 10;

/** 2048 → "2 KB", 3_500_000 → "3.3 MB" */
export function fileSize(bytes = 0) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export const extensionOf = (name = '') => (name.includes('.') ? name.split('.').pop().toLowerCase() : '');

/** "📷 Photo", "📷 3 photos", "📎 report.pdf", "📎 2 files" */
export function attachmentsLabel(attachments = []) {
    if (!attachments.length) return '';
    const images = attachments.filter((a) => a.is_image).length;
    if (images === attachments.length) return images === 1 ? '📷 Photo' : `📷 ${images} photos`;
    return attachments.length === 1 ? `📎 ${attachments[0].name}` : `📎 ${attachments.length} files`;
}

/** The chat list's preview of a chat's last message */
export function previewOf(message, conversation) {
    if (!message) return conversation.type === 'group' ? 'Group created' : 'Say hello 👋';
    if (message.kind === 'system') return message.body;
    if (message.deleted) return message.mine ? 'You deleted a message' : 'This message was deleted';
    const who = message.mine ? 'You: ' : conversation.type === 'group' && message.sender ? `${message.sender.name.split(' ')[0]}: ` : '';
    return `${who}${message.body || attachmentsLabel(message.attachments)}`;
}

/** A replied-to message, as the reply banner and the quote show it */
export function quoteText(quote) {
    if (!quote) return '';
    if (quote.deleted) return 'This message was deleted';
    if (quote.body) return quote.body;
    if (quote.attachment) {
        if (quote.attachment.count > 1) return quote.attachment.image ? `📷 ${quote.attachment.count} photos` : `📎 ${quote.attachment.count} files`;
        return quote.attachment.image ? '📷 Photo' : `📎 ${quote.attachment.name}`;
    }
    return '';
}

/** A message as a reply_to quote (for the banner while writing a reply) */
export const asQuote = (m) => ({
    id: m.id,
    sender: m.mine ? 'You' : (m.sender?.name ?? 'Deleted user'),
    sender_id: m.sender?.id,
    body: m.body,
    deleted: m.deleted,
    attachment: m.attachments?.length
        ? { image: m.attachments[0].is_image, name: m.attachments[0].name, count: m.attachments.length }
        : null,
});
