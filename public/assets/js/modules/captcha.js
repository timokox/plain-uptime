// Loads the ALTCHA widget and shows it. Without scripts or HTTPS the element stays hidden,
// and the lock simply has to run out.

const version = new URL(import.meta.url).search;
const vendor = (file) => new URL(`../../vendor/altcha/${file}${version}`, import.meta.url).href;

export async function init(element) {
    // Browsers offer the necessary functions only for HTTPS and localhost.
    if (!window.isSecureContext) {
        return;
    }

    const styles = document.createElement('link');
    styles.rel = 'stylesheet';
    styles.href = vendor('altcha.css');
    document.head.append(styles);

    // The translation and the worker have to be known before the widget starts.
    await import(vendor('de.js'));
    globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () => new Worker(vendor('pbkdf2.js')));
    element.hidden = false;
    await import(vendor('altcha.min.js'));
}
