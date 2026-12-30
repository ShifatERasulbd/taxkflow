/** Copies text; rejects when the browser refuses. navigator.clipboard only exists on HTTPS and localhost, so http pages use the older way. */
export async function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return;
    }

    const focused = document.activeElement;
    const area = document.createElement('textarea');
    area.value = text;
    area.readOnly = true;
    area.style.cssText = 'position:fixed;top:0;left:0;opacity:0;pointer-events:none';
    document.body.appendChild(area);
    // Open menus and dialogs can take the focus back from the textarea, so the text is also set on the copy event itself
    let copied = false;
    const onCopy = (event) => {
        event.preventDefault();
        event.stopImmediatePropagation();
        event.clipboardData.setData('text/plain', text);
        copied = true;
    };
    document.addEventListener('copy', onCopy, true);
    try {
        area.focus({ preventScroll: true });
        area.select();
        document.execCommand('copy');
    } finally {
        document.removeEventListener('copy', onCopy, true);
        area.remove();
        focused?.focus?.({ preventScroll: true });
    }
    if (!copied) throw new Error('Copy was refused.');
}
