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

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/**
 * A short message. Uses the app's toastr when it has one, so messages look like the rest of the app.
 * Messages can hold page titles writers typed, so they always go in as text, never as HTML.
 * While a dialog is open the message is shown inside it, as the page behind it is covered.
 */
export function toast(message, kind = 'success') {
    const dialog = document.querySelector('dialog[open]');

    if (!dialog && window.toastr && typeof window.toastr[kind] === 'function') {
        window.toastr[kind](escapeHtml(message), '', { escapeHtml: false, timeOut: kind === 'error' ? 7000 : 4000, extendedTimeOut: 2000 });
        return;
    }

    const host = dialog || document.body;
    let box = host.querySelector(':scope > .g-toasts');
    if (!box) {
        box = document.createElement('div');
        box.className = 'g-toasts';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        host.append(box);
    }

    const item = document.createElement('div');
    item.className = `g-toast is-${kind}`;
    item.append(icon(ICONS[kind] || ICONS.info), Object.assign(document.createElement('span'), { textContent: message }));
    box.append(item);
    setTimeout(() => item.remove(), kind === 'error' ? 7000 : 4000);
}

/*
 * Fit the guide into the app's layout, whatever it is, and keep it fitted.
 *
 * - Gutter: how far the guide's screens reach out to the edges of the app's content area
 *   (its padding, at every screen size), measured from the boxes on the page.
 * - Top: the bottom of the bars that stay at the top of the screen (one or several,
 *   and as they stick and unstick while scrolling), so the guide's own sticky parts sit below them.
 * - Scroller: when the app scrolls its content inside a box rather than the window,
 *   sticky parts stick to that box.
 * - Size: phone, narrow, medium or wide by the space the guide really has, not the window
 *   (an app's fixed sidebar can leave a narrow guide on a wide screen).
 *
 * Results are CSS variables and data attributes on .guide-root; config values are the fallback
 * until this runs, so nothing jumps when the measurement agrees with the config.
 */
const SIZES = [['phone', 560], ['narrow', 800], ['medium', 1100]];

const scrollable = (el) => /(auto|scroll|overlay)/.test(getComputedStyle(el).overflowY);

export function fitLayout(root) {
    if (!root || root.dataset.guideMeasure === '0') return;

    const region = (root.dataset.guideRegion && root.closest(root.dataset.guideRegion))
        || root.closest('main, [role="main"]')
        || root.parentElement;
    let scroller = null;
    for (let el = root.parentElement; el && el !== document.body && el !== document.documentElement; el = el.parentElement) {
        if (scrollable(el) && el.scrollHeight > el.clientHeight + 1) { scroller = el; break; }
    }

    let bars = [];
    const findBars = () => {
        const within = scroller || document.body;
        bars = Array.from(within.querySelectorAll('*')).filter((el) => {
            if (root.contains(el) || el.closest('dialog, .g-toasts, .g-help-button, .toast-container, #toast-container')) return false;
            const style = getComputedStyle(el);
            return (style.position === 'fixed' || style.position === 'sticky') && style.display !== 'none' && style.visibility !== 'hidden';
        });
    };

    // How far the guide can reach up (or down) into the padding around it: only through
    // padding, never over something the app shows above or below it (a banner, a page header)
    const reach = (side) => {
        let total = 0;
        let child = root;
        for (let el = root.parentElement; el; child = el, el = el.parentElement) {
            const style = getComputedStyle(el);
            const outer = el.getBoundingClientRect();
            const inner = child.getBoundingClientRect();
            const padding = parseFloat(style[`padding${side}`]) || 0;
            const border = parseFloat(style[`border${side}Width`]) || 0;
            const gap = side === 'Top' ? inner.top - (outer.top + border + padding) : (outer.bottom - border - padding) - inner.bottom;
            if (gap > 1.5) break;
            total += padding;
            if (el === region) break;
        }
        return total;
    };

    const measure = () => {
        const rect = root.getBoundingClientRect();
        const box = region.getBoundingClientRect();
        const r = getComputedStyle(region);
        const edge = {
            left: Math.max(0, rect.left - (box.left + parseFloat(r.borderLeftWidth))),
            right: Math.max(0, (box.right - parseFloat(r.borderRightWidth)) - rect.right),
            top: reach('Top'),
            bottom: reach('Bottom'),
        };
        const view = scroller ? scroller.getBoundingClientRect() : { top: 0, height: window.innerHeight, width: window.innerWidth };
        const viewWidth = scroller ? scroller.clientWidth : document.documentElement.clientWidth;

        // Bars stuck at the top: full-ish width, short, starting where the previous one ends
        let top = 0;
        bars.map((el) => el.getBoundingClientRect())
            .filter((b) => b.height > 0 && b.height < view.height * 0.4 && b.width >= viewWidth * 0.3)
            .sort((a, b) => a.top - b.top)
            .forEach((b) => {
                if (b.top - view.top <= top + 2 && b.bottom - view.top > top) top = b.bottom - view.top;
            });

        const s = root.style;
        s.setProperty('--guide-gutter-left', `${Math.round(edge.left)}px`);
        s.setProperty('--guide-gutter-right', `${Math.round(edge.right)}px`);
        s.setProperty('--guide-gutter-top', `${Math.round(edge.top)}px`);
        s.setProperty('--guide-gutter-bottom', `${Math.round(edge.bottom)}px`);
        s.setProperty('--guide-top', `${Math.round(top)}px`);
        s.setProperty('--guide-viewport', `${Math.round(view.height)}px`);
        root.toggleAttribute('data-guide-flush', edge.left < 8 && edge.right < 8);

        const width = rect.width + edge.left + edge.right;
        root.dataset.guideSize = (SIZES.find(([, max]) => width < max) || ['wide'])[0];
        root.dataset.guideFit = '1';
    };

    let frame = 0;
    const schedule = () => {
        if (!frame) frame = requestAnimationFrame(() => { frame = 0; measure(); });
    };

    findBars();
    measure();
    (scroller || window).addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', () => { findBars(); schedule(); });
    if ('ResizeObserver' in window) new ResizeObserver(schedule).observe(region);
}
