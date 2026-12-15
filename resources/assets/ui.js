// Shared helpers for the guide's scripts: icons from the sprite and short messages.

const sprite = () => document.querySelector('[data-guide-icons]')?.dataset.guideIcons || '';

export function icon(name) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'g-icon');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    use.setAttribute('href', `${sprite()}#${name.replace(/^bi-/, '')}`);
    svg.append(use);
    return svg;
}

export function iconHtml(name) {
    return `<svg class="g-icon" aria-hidden="true" focusable="false"><use href="${sprite()}#${name}"></use></svg>`;
}

const ICONS = { success: 'check2-circle', error: 'exclamation-triangle', warning: 'exclamation-triangle', info: 'info-circle' };

/**
 * A short message. Uses the app's toastr when it has one, so messages look like the rest of the app.
 */
export function toast(message, kind = 'success') {
    if (window.toastr && typeof window.toastr[kind] === 'function') {
        window.toastr[kind](message);
        return;
    }

    let box = document.querySelector('.g-toasts');
    if (!box) {
        box = document.createElement('div');
        box.className = 'g-toasts';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        document.body.append(box);
    }

    const item = document.createElement('div');
    item.className = `g-toast is-${kind}`;
    item.append(icon(ICONS[kind] || ICONS.info), Object.assign(document.createElement('span'), { textContent: message }));
    box.append(item);
    setTimeout(() => item.remove(), kind === 'error' ? 7000 : 4000);
}
