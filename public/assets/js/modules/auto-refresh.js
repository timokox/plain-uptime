// Keeps the marked parts of the overview up to date. Waits while the page is not visible.

const SECONDS = 30;

export function init(element) {
    let lastHtml = null;

    const refresh = async () => {
        if (document.visibilityState !== 'visible') {
            return;
        }
        try {
            const response = await fetch(element.dataset.url, { headers: { Accept: 'text/html' } });
            if (response.redirected) {
                // The session has ended, or an update is waiting.
                location.reload();
                return;
            }
            const html = response.ok ? await response.text() : lastHtml;
            if (html !== lastHtml && replaceParts(element, html)) {
                lastHtml = html;
            }
        } catch {
            // No connection right now. The next attempt follows by itself.
        }
    };

    setInterval(refresh, SECONDS * 1000);
    document.addEventListener('visibilitychange', refresh);
}

/** Leaves everything alone while a part has the focus, which would get lost. */
function replaceParts(element, html) {
    const parts = [...element.querySelectorAll('[data-live]')];
    if (parts.some((part) => part.contains(document.activeElement))) {
        return false;
    }
    const fresh = new DOMParser().parseFromString(html, 'text/html');
    for (const part of parts) {
        const replacement = fresh.getElementById(part.id);
        if (replacement) {
            part.replaceWith(replacement);
        }
    }
    return true;
}
