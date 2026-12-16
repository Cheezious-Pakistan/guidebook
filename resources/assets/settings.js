// Guide settings: section list, live colour preview with readability, storage choices and test, layout rules, screens list.
import { toast, fitLayout } from './ui.js';

const page = document.querySelector('[data-gs]');

/* -- The section list follows the reader down the page -- */
function sectionList() {
    const links = new Map(Array.from(page.querySelectorAll('[data-gs-nav]')).map((link) => [link.dataset.gsNav, link]));
    const visible = new Set();
    const mark = (id) => links.forEach((link, key) => {
        link.classList.toggle('is-current', key === id);
        if (key === id) link.setAttribute('aria-current', 'true');
        else link.removeAttribute('aria-current');
    });

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => (entry.isIntersecting ? visible.add(entry.target.id) : visible.delete(entry.target.id)));
        const first = Array.from(links.keys()).find((id) => visible.has(id));
        if (first) mark(first);
    }, { rootMargin: '-20% 0px -60% 0px' });

    page.querySelectorAll('[data-gs-section]').forEach((section) => observer.observe(section));
    mark(location.hash.slice(1) || 'overview');
}

/* -- "Not saved yet" next to a section's Save button, and a warning before leaving -- */
function unsavedChanges() {
    const dirty = new Set();

    page.querySelectorAll('[data-gs-form]').forEach((form) => {
        const note = form.querySelector('[data-gs-dirty]');
        const changed = () => {
            dirty.add(form);
            if (note) note.hidden = false;
        };
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        form.addEventListener('gs:changed', changed);
        form.addEventListener('submit', () => dirty.clear());
    });

    window.addEventListener('beforeunload', (event) => {
        if (dirty.size > 0) event.preventDefault();
    });
}

function confirmations() {
    page.querySelectorAll('[data-gs-confirm]').forEach((button) => button.addEventListener('click', (event) => {
        if (!window.confirm(button.dataset.gsConfirm)) event.preventDefault();
    }));

    document.querySelectorAll('[data-gs-confirm-form]').forEach((form) => form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.gsConfirmForm)) event.preventDefault();
    }));
}

function markInvalidFields() {
    page.querySelectorAll('.gs-error[id]').forEach((error) => {
        const field = error.closest('.g-field, .gs-colour, .gs-rule, .gs-mode-panel')?.querySelector('input:not([type="hidden"]):not([type="color"]), select, textarea');
        if (!field) return;
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', `${field.getAttribute('aria-describedby') || ''} ${error.id}`.trim());
    });
}

/* -- Appearance: colours, preview and readability, worked out as the package does in Theme.php -- */
const HEX = /^#[0-9a-f]{6}$/i;

const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
const toHex = (parts) => `#${parts.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')}`.toUpperCase();
const mix = (a, b, amount) => toHex(rgb(a).map((v, i) => v + (rgb(b)[i] - v) * amount));
const luminance = (hex) => {
    const [r, g, b] = rgb(hex).map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrast = (a, b) => {
    const [x, y] = [luminance(a), luminance(b)];
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
};
const readable = (colour, background) => {
    let c = colour;
    for (let i = 0; i <= 20 && contrast(c, background) < 4.5; i++) c = mix(c, '#000000', 0.08);
    return c;
};

function tokens(t) {
    const onAccent = contrast('#FFFFFF', t.accent) >= 4.5 ? '#FFFFFF' : (contrast(t.ink, t.accent) >= 4.5 ? t.ink : '#000000');
    const [r, g, b] = rgb(t.accent);
    const font = !t.font || t.font === 'inherit' ? 'inherit' : `"${t.font.replace(/[^A-Za-z0-9 -]/g, '')}", system-ui, -apple-system, "Segoe UI", sans-serif`;

    return {
        '--guide-accent': t.accent,
        '--guide-accent-strong': mix(t.accent, '#000000', 0.18),
        '--guide-accent-soft': mix(t.accent, t.surface, 0.88),
        '--guide-accent-text': readable(t.accent, t.surface),
        '--guide-on-accent': onAccent,
        '--guide-ink': t.ink,
        '--guide-muted': readable(t.muted, t.surface),
        '--guide-paper': t.paper,
        '--guide-surface': t.surface,
        '--guide-line': t.line,
        '--guide-hover': mix(t.ink, t.surface, 0.94),
        '--guide-mark': t.mark,
        '--guide-danger': t.danger,
        '--guide-radius': `${t.radius}px`,
        '--guide-focus': `0 0 0 3px rgba(${r}, ${g}, ${b}, 0.3)`,
        '--guide-font': font,
    };
}

function appearance() {
    const form = page.querySelector('#appearance');
    const preview = page.querySelector('[data-gs-preview]');
    if (!form || !preview) return;

    const fields = Object.fromEntries(Array.from(form.querySelectorAll('[data-gs-colour]')).map((input) => [input.dataset.gsColour, input]));
    const pickers = Object.fromEntries(Array.from(form.querySelectorAll('[data-gs-picker]')).map((input) => [input.dataset.gsPicker, input]));
    const radius = form.querySelector('[data-gs-radius]');
    const radiusOut = form.querySelector('[data-gs-radius-out]');
    const font = form.querySelector('[data-gs-font]');
    const fontUrl = form.querySelector('[data-gs-font-url]');
    const brand = form.querySelector('[data-gs-brand]');
    const brandOut = preview.querySelector('[data-gs-brand-out]');
    const ratios = Object.fromEntries(Array.from(page.querySelectorAll('[data-gs-ratio]')).map((el) => [el.dataset.gsRatio, el]));
    const loadedFonts = new Set();

    const current = () => {
        const t = { radius: Number(radius.value), font: font.value.trim() };
        Object.entries(fields).forEach(([key, input]) => {
            const value = input.value.trim();
            t[key] = HEX.test(value) ? value.toUpperCase() : (pickers[key]?.value || '#000000').toUpperCase();
        });
        return t;
    };

    const ratioText = (el, ratio) => {
        if (!el) return;
        el.textContent = `${ratio.toFixed(1)} to 1, ${ratio >= 4.5 ? 'readable' : 'too faint'}`;
        el.classList.toggle('is-low', ratio < 4.5);
    };

    const render = () => {
        const t = current();
        const values = tokens(t);
        Object.entries(values).forEach(([name, value]) => preview.style.setProperty(name, value));
        radiusOut.textContent = `${t.radius}px`;
        if (brandOut) brandOut.textContent = brand.value.trim() || brand.placeholder || brandOut.textContent;

        ratioText(ratios['on-accent'], contrast(values['--guide-on-accent'], t.accent));
        ratioText(ratios['accent-text'], contrast(values['--guide-accent-text'], t.surface));
        ratioText(ratios.ink, contrast(t.ink, t.surface));
        ratioText(ratios.muted, contrast(values['--guide-muted'], t.surface));

        const url = fontUrl.value.trim();
        if (url.startsWith('https://') && !loadedFonts.has(url)) {
            loadedFonts.add(url);
            document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: url }));
        }
    };

    Object.entries(fields).forEach(([key, input]) => {
        input.addEventListener('input', () => {
            const value = input.value.trim();
            if (HEX.test(value) && pickers[key]) pickers[key].value = value.toLowerCase();
            render();
        });
        input.addEventListener('blur', () => {
            const value = input.value.trim();
            if (/^#?[0-9a-f]{6}$/i.test(value)) input.value = `#${value.replace('#', '')}`.toUpperCase();
        });
    });

    Object.entries(pickers).forEach(([key, picker]) => picker.addEventListener('input', () => {
        fields[key].value = picker.value.toUpperCase();
        fields[key].dispatchEvent(new Event('input', { bubbles: true }));
    }));

    [radius, font, fontUrl, brand].forEach((input) => input.addEventListener('input', render));

    // "Match this app" and "Use the guide's own colours": fill the fields, nothing is saved yet
    form.querySelectorAll('[data-gs-fill]').forEach((button) => button.addEventListener('click', () => {
        const values = JSON.parse(button.dataset.gsFill || '{}');
        Object.entries(values).forEach(([key, value]) => {
            if (fields[key] && HEX.test(String(value))) {
                fields[key].value = String(value).toUpperCase();
                if (pickers[key]) pickers[key].value = String(value).toLowerCase();
            }
        });
        if (values.radius !== undefined) radius.value = values.radius;
        if (values.font !== undefined) font.value = values.font || 'inherit';
        if (values.font_url !== undefined) fontUrl.value = values.font_url || '';
        render();
        form.dispatchEvent(new Event('gs:changed'));
        toast('Filled in. Save appearance to use these colours.', 'info');
    }));

    render();
}

/* -- Storage: show the fields for the chosen kind, and test before saving -- */
function storage() {
    const form = page.querySelector('[data-gs-storage]');
    if (form) {
        const panels = form.querySelectorAll('[data-gs-panel]');
        const show = () => {
            const mode = form.querySelector('[data-gs-mode]:checked')?.value;
            panels.forEach((panel) => { panel.hidden = panel.dataset.gsPanel !== mode; });
        };
        form.querySelectorAll('[data-gs-mode]').forEach((radio) => radio.addEventListener('change', show));
        show();
    }

    page.querySelectorAll('[data-gs-test-storage]').forEach((button) => button.addEventListener('click', async () => {
        const source = document.getElementById(button.dataset.gsTestForm || '') || button.closest('form');
        const result = button.parentElement.querySelector('[data-gs-test-result]');
        const data = new FormData(source);
        data.delete('_method');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        result.className = 'gs-result';
        result.textContent = 'Testing…';

        try {
            const response = await fetch(button.dataset.gsTestStorage, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: data,
            });
            const json = await response.json();
            result.textContent = json.message || (response.ok ? 'Done.' : 'The test could not run.');
            result.classList.add(json.ok ? 'is-ok' : 'is-fail');
        } catch {
            result.textContent = 'The test could not reach the app. Check the connection and try again.';
            result.classList.add('is-fail');
        } finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    }));
}

/* -- Layout rules: add and remove rows -- */
function rules() {
    const list = page.querySelector('[data-gs-rules]');
    const template = page.querySelector('[data-gs-rule-template]');
    const add = page.querySelector('[data-gs-add-rule]');
    if (!list || !template || !add) return;

    let next = list.querySelectorAll('[data-gs-rule]').length;
    const wire = (row) => {
        row.querySelector('[data-gs-remove-rule]')?.addEventListener('click', () => {
            const form = row.closest('form');
            row.remove();
            form?.dispatchEvent(new Event('gs:changed'));
            add.focus();
        });
        const by = row.querySelector('[data-gs-rule-by]');
        by?.addEventListener('change', () => {
            row.querySelector('input[type="text"]')?.setAttribute('list', by.value === 'role' ? 'gs-role-names' : '');
        });
    };

    list.querySelectorAll('[data-gs-rule]').forEach(wire);
    add.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__i__', String(next++));
        list.insertAdjacentHTML('beforeend', html);
        const row = list.lastElementChild;
        wire(row);
        row.querySelector('input[type="text"]')?.focus();
        row.closest('form')?.dispatchEvent(new Event('gs:changed'));
    });
}

/* -- "Go to" screens: find, and count the chosen ones -- */
function screens() {
    const filter = page.querySelector('[data-gs-filter]');
    const rows = Array.from(page.querySelectorAll('[data-gs-screen]'));
    const count = page.querySelector('[data-gs-chosen-count]');
    if (!filter || rows.length === 0) return;

    const recount = () => {
        const chosen = rows.filter((row) => row.querySelector('[data-gs-screen-on]').checked).length;
        count.textContent = `${chosen} of ${rows.length} chosen`;
    };

    filter.addEventListener('input', () => {
        const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        rows.forEach((row) => { row.hidden = !words.every((word) => row.dataset.gsScreen.includes(word)); });
    });

    rows.forEach((row) => row.querySelector('[data-gs-screen-on]').addEventListener('change', recount));
    recount();
}

/*
 * "Use that" buttons send name=reset. Apps that stop double submits disable the clicked
 * button, and a disabled button is not sent, so the reset would save instead: copy it.
 */
function resetButtons() {
    page.addEventListener('submit', (event) => {
        const form = event.target;
        let field = form.querySelector('input[data-gs-reset]');
        if (!field) {
            field = Object.assign(document.createElement('input'), { type: 'hidden', name: 'reset' });
            field.dataset.gsReset = '';
            form.append(field);
        }
        field.value = event.submitter?.name === 'reset' ? event.submitter.value : '';
        field.disabled = field.value === '';
    }, true);
}

if (page) {
    resetButtons();
    if (page.dataset.status) toast(page.dataset.status, 'success');
    if (page.dataset.error) toast(page.dataset.error, 'error');

    sectionList();
    unsavedChanges();
    confirmations();
    appearance();
    storage();
    rules();
    screens();
    markInvalidFields();
}

fitLayout(document.querySelector('.guide-root'));
