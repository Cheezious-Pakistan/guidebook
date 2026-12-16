// Guide page editor: blocks, rich text, pictures, readers, autosave.
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';
import Sortable from 'sortablejs';
import { icon, toast, fitLayout } from './ui.js';

const root = document.querySelector('[data-guide-editor]');
const state = JSON.parse(document.getElementById('guideEditorState').textContent);
// Layouts without the csrf-token meta tag still work: the page state carries the token
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || state.csrf;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const draft = {
    title: state.draft.title || '',
    summary: state.draft.summary || '',
    visible_to: state.draft.visible_to || null,
    is_public: Boolean(state.draft.is_public),
    blocks: Array.isArray(state.draft.blocks) ? state.draft.blocks : [],
};
const media = { ...state.media };
const views = new Map();

/* ---------- small helpers ---------- */

function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
        if (value === null || value === undefined || value === false) continue;
        if (key === 'class') node.className = value;
        else if (key === 'text') node.textContent = value;
        else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
        else node.setAttribute(key, value === true ? '' : value);
    }
    node.append(...children.flat().filter((c) => c !== null && c !== undefined && c !== false));
    return node;
}

const uid = () => Math.random().toString(36).slice(2, 12);
const emptyDoc = () => ({ type: 'doc', content: [{ type: 'paragraph' }] });
const clone = (value) => JSON.parse(JSON.stringify(value));

function iconButton(name, label, onclick, extra = '') {
    return el('button', { type: 'button', class: `ge-icon-btn ${extra}`, 'aria-label': label, title: label, onclick }, icon(name));
}

function autoGrow(textarea) {
    const fit = () => {
        textarea.style.height = 'auto';
        textarea.style.height = `${textarea.scrollHeight}px`;
    };
    textarea.addEventListener('input', fit);
    requestAnimationFrame(fit);
    return textarea;
}

async function request(url, method = 'POST', body = null) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf };
    if (body && !(body instanceof FormData)) headers['Content-Type'] = 'application/json';
    const response = await fetch(url, { method, headers, body: body && !(body instanceof FormData) ? JSON.stringify(body) : body });
    const json = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(firstError(json) || 'Something went wrong. Please try again.');
        error.status = response.status;
        throw error;
    }
    return json;
}

function firstError(json) {
    if (json?.errors) return Object.values(json.errors).flat()[0];
    return json?.message;
}

/* ---------- dialogs ---------- */

document.querySelectorAll('.ge-dialog').forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-ge-close]')) dialog.close();
    });
});

function confirmAction(title, message, okLabel) {
    const dialog = document.querySelector('[data-ge-confirm-dialog]');
    dialog.querySelector('[data-ge-confirm-title]').textContent = title;
    dialog.querySelector('[data-ge-confirm-message]').textContent = message;
    const ok = dialog.querySelector('[data-ge-confirm-ok]');
    ok.textContent = okLabel;
    return new Promise((resolve) => {
        const done = (answer) => {
            ok.removeEventListener('click', yes);
            dialog.removeEventListener('close', no);
            resolve(answer);
        };
        const yes = () => { dialog.close(); done(true); };
        const no = () => done(false);
        ok.addEventListener('click', yes);
        dialog.addEventListener('close', no, { once: true });
        dialog.showModal();
    });
}

/* ---------- rich text ---------- */

function richText(doc, onChange, placeholder) {
    const area = el('div', { class: 'ge-rich-area guide-text' });
    let linkBox = null;

    const editor = new Editor({
        element: area,
        content: doc && doc.type === 'doc' ? doc : emptyDoc(),
        extensions: [
            StarterKit.configure({
                heading: false,
                blockquote: false,
                code: false,
                codeBlock: false,
                horizontalRule: false,
                strike: false,
                underline: false,
                link: {
                    openOnClick: false,
                    autolink: true,
                    defaultProtocol: 'https',
                    protocols: ['http', 'https', 'mailto'],
                },
            }),
            Placeholder.configure({ placeholder }),
        ],
        editorProps: { attributes: { class: 'ge-prose', 'aria-label': placeholder, role: 'textbox', 'aria-multiline': 'true' } },
        onUpdate: ({ editor: e }) => onChange(e.getJSON()),
        onTransaction: () => refresh(),
    });

    const buttons = [
        ['bold', 'bi-type-bold', 'Bold', () => editor.chain().focus().toggleBold().run()],
        ['italic', 'bi-type-italic', 'Italic', () => editor.chain().focus().toggleItalic().run()],
        ['link', 'bi-link-45deg', 'Link', () => toggleLinkBox()],
        ['bulletList', 'bi-list-ul', 'Bullet list', () => editor.chain().focus().toggleBulletList().run()],
        ['orderedList', 'bi-list-ol', 'Numbered list', () => editor.chain().focus().toggleOrderedList().run()],
    ].map(([name, iconName, label, run]) => {
        const button = el('button', { type: 'button', class: 'ge-tool', 'aria-label': label, title: label, 'aria-pressed': 'false', onmousedown: (e) => e.preventDefault(), onclick: run }, icon(iconName));
        button.dataset.mark = name;
        return button;
    });

    const toolbar = el('div', { class: 'ge-rich-tools', role: 'toolbar', 'aria-label': 'Text style' }, buttons);

    function refresh() {
        buttons.forEach((button) => button.setAttribute('aria-pressed', editor.isActive(button.dataset.mark) ? 'true' : 'false'));
    }

    function toggleLinkBox() {
        if (linkBox) {
            linkBox.remove();
            linkBox = null;
            return;
        }
        const current = editor.getAttributes('link').href || '';
        const input = el('input', { type: 'url', class: 'g-input is-small', placeholder: 'https://... or /folders', value: current, 'aria-label': 'Link address' });
        const apply = () => {
            const href = input.value.trim();
            const chain = editor.chain().focus().extendMarkRange('link');
            (href ? chain.setLink({ href }) : chain.unsetLink()).run();
            toggleLinkBox();
        };
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); apply(); }
            if (e.key === 'Escape') { e.preventDefault(); toggleLinkBox(); editor.commands.focus(); }
        });
        linkBox = el('div', { class: 'ge-link-box' },
            input,
            el('button', { type: 'button', class: 'g-btn is-primary', onclick: apply }, 'Add link'),
            current ? el('button', { type: 'button', class: 'g-btn', onclick: () => { editor.chain().focus().extendMarkRange('link').unsetLink().run(); toggleLinkBox(); } }, 'Remove') : null,
        );
        toolbar.after(linkBox);
        input.focus();
    }

    const wrap = el('div', { class: 'ge-rich' }, toolbar, area);
    wrap.destroyEditor = () => editor.destroy();
    return wrap;
}

/* ---------- pictures ---------- */

async function uploadPicture(file) {
    const limit = state.maxKb >= 1024 ? `${Math.round((state.maxKb / 1024) * 10) / 10} MB` : `${state.maxKb} KB`;
    const tooBig = new Error(`The picture is too big. Use one under ${limit}.`);
    if (state.maxKb && file.size > state.maxKb * 1024) throw tooBig;
    const form = new FormData();
    form.append('file', file);
    // 413: the web server or PHP refused the request body before the guide saw it
    const json = await request(state.urls.media, 'POST', form).catch((error) => {
        throw error.status === 413 ? tooBig : error;
    });
    media[json.key] = { url: json.url, width: json.width, height: json.height };
    return json.key;
}

function pictureSlot(getKey, setKey, markers, { compact = false, label = 'Add a picture' } = {}) {
    const slot = el('div', { class: `ge-picture ${compact ? 'is-compact' : ''}` });
    const input = el('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp,image/gif', class: 'g-sr-only', tabindex: '-1' });

    async function take(file) {
        if (!file) return;
        if (!file.type.startsWith('image/')) {
            toast('Choose a picture: PNG, JPG, WEBP or GIF.', 'error');
            return;
        }
        slot.classList.add('is-busy');
        draw('Adding the picture...');
        try {
            setKey(await uploadPicture(file));
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            slot.classList.remove('is-busy');
            draw();
        }
    }

    function draw(busyText = null) {
        const key = getKey();
        const pic = key ? media[key] : null;
        slot.replaceChildren();

        if (busyText) {
            slot.append(el('div', { class: 'ge-drop' }, el('span', { class: 'g-spinner', 'aria-hidden': 'true' }), el('span', { text: busyText })), input);
            return;
        }

        if (pic) {
            slot.append(shotEditor(pic, markers, {
                key,
                replace: () => input.click(),
                swap: (newKey) => { setKey(newKey); draw(); },
                remove: () => {
                    const oldMarkers = markers.splice(0);
                    setKey(null);
                    draw();
                    offerUndo('Picture removed.', () => { markers.push(...oldMarkers); setKey(key); draw(); });
                },
            }), input);
            return;
        }

        const drop = el('div', { class: 'ge-drop', tabindex: '0', role: 'button', 'aria-label': `${label}: drop a picture, paste one, or press Enter to choose a file` },
            icon('bi-image'),
            el('span', {}, el('strong', { text: label }), compact ? null : el('span', { text: ' Drop it here, paste it, or ' })),
            el('span', { class: 'ge-drop-link', text: compact ? 'choose' : 'choose a file' }),
        );
        drop.addEventListener('click', () => input.click());
        drop.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
        });
        drop.addEventListener('paste', (e) => {
            const file = Array.from(e.clipboardData?.files || []).find((f) => f.type.startsWith('image/'));
            if (file) { e.preventDefault(); take(file); }
        });
        ['dragenter', 'dragover'].forEach((type) => drop.addEventListener(type, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
        ['dragleave', 'drop'].forEach((type) => drop.addEventListener(type, () => drop.classList.remove('is-over')));
        drop.addEventListener('drop', (e) => { e.preventDefault(); take(e.dataTransfer.files[0]); });
        slot.append(drop, input);
    }

    input.addEventListener('change', () => { take(input.files[0]); input.value = ''; });
    draw();
    return slot;
}

/* ---------- explaining a picture: numbered points, boxes and blur ---------- */

const MAX_MARKERS = 20;
const clamp = (value, min, max) => Math.min(Math.max(value, min), max);
const round2 = (value) => Math.round(value * 100) / 100;

const TOOL_HINTS = {
    point: 'Click the picture where you want a number. Drag a number to move it; click it to change or remove it.',
    box: 'Drag across the picture to draw a box around an area. Drag its number to move it and its corner to resize it.',
};

function shotEditor(pic, markers, actions) {
    let tool = 'point';
    let blurs = [];
    let selected = null;

    const stage = el('div', { class: 'ge-shot-stage' });
    const layer = el('div', { class: 'ge-shot-layer' });
    const drawing = el('div', { class: 'ge-shot-draw', hidden: true });
    stage.append(el('img', { src: pic.url, width: pic.width, height: pic.height, alt: '', draggable: 'false' }), layer, drawing);

    const frame = el('div', { class: 'ge-shot-frame' }, stage);
    const items = el('ol', { class: 'ge-shot-list' });

    // A small card next to the point, so naming it never takes the writer away from the picture
    const popLabel = el('span', { class: 'ge-shot-pop-label' });
    const popTitle = el('input', { type: 'text', class: 'ge-shot-pop-title', maxlength: 120, 'aria-label': 'Name' });
    const popText = el('textarea', { class: 'ge-shot-pop-text', rows: 3, maxlength: 600, 'aria-label': 'What it means', placeholder: 'What it shows or what it does, in one or two short sentences' });
    const popReaders = el('div', { class: 'ge-shot-pop-readers' });
    const pop = el('div', { class: 'ge-shot-pop', hidden: true, role: 'group', 'aria-label': 'Explain this point' },
        el('div', { class: 'ge-shot-pop-head' }, popLabel, iconButton('bi-x-lg', 'Close', () => closePop(true))),
        popTitle,
        popText,
        popReaders,
        el('div', { class: 'ge-shot-pop-foot' },
            el('button', { type: 'button', class: 'ge-shot-pop-remove', onclick: () => removeMarker(popFor) }, icon('bi-trash'), ' Remove'),
            el('button', { type: 'button', class: 'g-btn is-primary', onclick: () => closePop(true) }, 'Done')));
    frame.append(pop);
    let popFor = null;
    const hint = el('p', { class: 'ge-shot-hint' });
    const toolButtons = [['point', 'bi-geo-alt', 'Point'], ['box', 'bi-bounding-box', 'Box'], ['blur', 'bi-droplet-half', 'Blur']].map(([name, iconName, label]) => {
        const button = el('button', { type: 'button', 'aria-pressed': String(name === tool), onclick: () => setTool(name) }, icon(iconName), ` ${label}`);
        button.dataset.tool = name;
        return button;
    });
    const applyButton = el('button', { type: 'button', class: 'g-btn is-primary', onclick: () => applyBlur() }, icon('bi-droplet-half'), ' Blur');
    const blurBar = el('div', { class: 'ge-shot-blurbar', hidden: true },
        el('span', { text: 'Drag across names, phone numbers or anything private, then press Blur. The blur is saved into the picture, so nobody can undo it later.' }),
        el('div', { class: 'ge-shot-blurbar-actions' },
            el('button', { type: 'button', class: 'g-btn', onclick: () => setTool('point') }, 'Cancel'),
            applyButton));

    const at = (event) => {
        const box = stage.getBoundingClientRect();
        return { x: clamp(((event.clientX - box.left) / box.width) * 100, 0, 100), y: clamp(((event.clientY - box.top) / box.height) * 100, 0, 100) };
    };
    const rectFrom = (a, b) => ({ x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), w: Math.abs(a.x - b.x), h: Math.abs(a.y - b.y) });
    const byId = (id) => markers.find((m) => m.id === id);

    function place(node, r) {
        node.style.left = `${r.x}%`;
        node.style.top = `${r.y}%`;
        node.style.width = `${r.w}%`;
        node.style.height = `${r.h}%`;
    }

    function position(m) {
        const pin = layer.querySelector(`[data-pin][data-id="${m.id}"]`);
        const box = layer.querySelector(`[data-box][data-id="${m.id}"]`);
        if (pin) {
            pin.style.left = `clamp(14px, ${m.x}%, calc(100% - 14px))`;
            pin.style.top = `clamp(14px, ${m.y}%, calc(100% - 14px))`;
        }
        if (box) place(box, m);
    }

    function pinLabel(m, i) {
        const limited = m.visible_to?.length ? ` ${readersLabel(m.visible_to)}.` : '';
        return `Point ${i + 1}: ${m.title || 'no name yet'}.${limited} Arrow keys move it, Delete removes it, Enter changes it.`;
    }

    function syncRow(m) {
        const row = items.querySelector(`.ge-shot-item[data-id="${m.id}"]`);
        if (!row) return;
        row.querySelector('.ge-shot-title').value = m.title;
        const text = row.querySelector('.ge-shot-text');
        text.value = m.text;
        text.style.height = 'auto';
        text.style.height = `${text.scrollHeight}px`;
        layer.querySelector(`[data-pin][data-id="${m.id}"]`)?.setAttribute('aria-label', pinLabel(m, markers.indexOf(m)));
    }

    function placePop(m) {
        const f = frame.getBoundingClientRect();
        const s = stage.getBoundingClientRect();
        const x = s.left - f.left + (s.width * m.x) / 100;
        const y = s.top - f.top + (s.height * m.y) / 100;
        const w = (s.width * m.w) / 100;
        const h = (s.height * m.h) / 100;
        const gap = m.w > 0 ? 10 : 22;
        const below = y + h + gap;
        const above = y - pop.offsetHeight - gap;
        pop.style.left = `${clamp(x + w / 2 - pop.offsetWidth / 2, 0, Math.max(0, f.width - pop.offsetWidth))}px`;
        pop.style.top = `${below + pop.offsetHeight <= f.height || above < 0 ? below : above}px`;
    }

    function openPop(id) {
        const m = byId(id);
        if (!m) return;
        const i = markers.indexOf(m);
        popFor = id;
        select(id);
        popLabel.replaceChildren(el('span', { class: 'ge-shot-num', 'aria-hidden': 'true', text: String(i + 1) }), m.w > 0 ? ` Box ${i + 1}` : ` Point ${i + 1}`);
        popTitle.placeholder = m.w > 0 ? 'Name of this area, for example: Recent files' : 'Name of this part, for example: Upload file';
        popTitle.value = m.title;
        popText.value = m.text;
        popReaders.replaceChildren(el('span', { text: 'Who can see it:' }), readersChip(() => m.visible_to, (names) => { m.visible_to = names; render(); }));
        pop.hidden = false;
        placePop(m);
        popTitle.focus({ preventScroll: true });
    }

    function closePop(focusPin = false) {
        if (!popFor) return;
        const id = popFor;
        popFor = null;
        pop.hidden = true;
        if (focusPin) layer.querySelector(`[data-pin][data-id="${id}"]`)?.focus({ preventScroll: true });
    }

    popTitle.addEventListener('input', () => {
        const m = byId(popFor);
        if (!m) return;
        m.title = popTitle.value;
        syncRow(m);
        changed();
    });
    popText.addEventListener('input', () => {
        const m = byId(popFor);
        if (!m) return;
        m.text = popText.value;
        syncRow(m);
        changed();
    });
    popTitle.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') { event.preventDefault(); popText.focus(); }
    });
    pop.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closePop(true); }
    });
    document.addEventListener('pointerdown', (event) => {
        if (popFor && frame.isConnected && !frame.contains(event.target) && !event.target.closest('dialog')) closePop();
    });

    function select(id) {
        selected = id;
        layer.querySelectorAll('[data-id]').forEach((node) => node.classList.toggle('is-active', node.dataset.id === id));
        items.querySelectorAll('.ge-shot-item').forEach((row) => row.classList.toggle('is-active', row.dataset.id === id));
    }

    function focusRow(id) {
        const row = items.querySelector(`.ge-shot-item[data-id="${id}"]`);
        row?.querySelector('.ge-shot-title')?.focus({ preventScroll: true });
        row?.scrollIntoView({ block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
        select(id);
    }

    function render() {
        layer.replaceChildren(
            ...markers.filter((m) => m.w > 0).map((m) => el('div', { class: 'ge-shot-box', 'data-box': '', 'data-id': m.id },
                el('span', { class: 'ge-shot-resize', 'data-resize': '', 'data-id': m.id, 'aria-hidden': 'true' }))),
            ...markers.map((m, i) => el('button', { type: 'button', class: `ge-shot-pin${m.visible_to?.length ? ' is-limited' : ''}`, 'data-pin': '', 'data-id': m.id, 'aria-label': pinLabel(m, i) },
                String(i + 1),
                m.visible_to?.length ? el('span', { class: 'ge-shot-lock', 'aria-hidden': 'true' }, icon('bi-lock-fill')) : null)),
        );
        markers.forEach(position);

        items.replaceChildren(...markers.map((m, i) => el('li', { class: 'ge-shot-item', 'data-id': m.id, onfocusin: () => select(m.id) },
            el('button', { type: 'button', class: 'ge-handle ge-shot-handle', 'aria-label': `Drag to move point ${i + 1}` }, icon('bi-grip-vertical')),
            el('span', { class: 'ge-shot-num', 'aria-hidden': 'true', text: String(i + 1) }),
            el('div', { class: 'ge-shot-fields' },
                field({ class: 'ge-shot-title', placeholder: m.w > 0 ? 'Name of this area, for example: Recent files' : 'Name of this part, for example: Upload file', maxlength: 120, 'aria-label': `Name of point ${i + 1}` }, m.title, (v) => {
                    m.title = v;
                    layer.querySelector(`[data-pin][data-id="${m.id}"]`)?.setAttribute('aria-label', pinLabel(m, i));
                }),
                field({ class: 'ge-shot-text', placeholder: 'What it shows or what it does, in one or two short sentences', maxlength: 600, multiline: true, 'aria-label': `What point ${i + 1} means` }, m.text, (v) => { m.text = v; }),
                el('div', { class: 'ge-shot-foot' },
                    el('span', { class: 'ge-shot-kind' }, icon(m.w > 0 ? 'bi-bounding-box' : 'bi-geo-alt'), m.w > 0 ? ' Box' : ' Point'),
                    readersChip(() => m.visible_to, (names) => { m.visible_to = names; render(); }))),
            iconButton('bi-x-lg', `Remove point ${i + 1}`, () => removeMarker(m.id), 'ge-shot-remove'))));

        if (!markers.length) {
            items.append(el('li', { class: 'ge-shot-empty', text: 'No points yet. Readers will see the picture without numbers.' }));
        }
        if (selected) select(selected);
        drawBlurs();
    }

    function addMarker(r) {
        if (markers.length >= MAX_MARKERS) {
            toast(`A picture can hold up to ${MAX_MARKERS} points.`, 'warning');
            return;
        }
        const m = { id: uid(), x: round2(r.x), y: round2(r.y), w: round2(r.w), h: round2(r.h), title: '', text: '', visible_to: null };
        markers.push(m);
        render();
        changed();
        openPop(m.id);
    }

    function removeMarker(id) {
        const index = markers.findIndex((m) => m.id === id);
        if (index < 0) return;
        if (popFor === id) closePop();
        const [m] = markers.splice(index, 1);
        render();
        changed();
        offerUndo(`Point ${index + 1} removed.`, () => { markers.splice(index, 0, m); render(); changed(); focusRow(m.id); });
    }

    stage.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || event.target.closest('[data-unblur]')) return;
        event.preventDefault();
        closePop();
        const handle = tool === 'blur' ? null : event.target.closest('[data-resize], [data-pin]');
        const marker = handle ? byId(handle.dataset.id) : null;
        const mode = marker ? (handle.hasAttribute('data-resize') ? 'resize' : 'move') : 'draw';
        const origin = marker ? { ...marker } : null;
        const start = at(event);
        let moved = false;
        stage.setPointerCapture(event.pointerId);
        if (marker) select(marker.id);

        const onMove = (e) => {
            if (!moved && Math.hypot(e.clientX - event.clientX, e.clientY - event.clientY) < 5) return;
            moved = true;
            const p = at(e);
            if (mode === 'move') {
                marker.x = clamp(origin.x + p.x - start.x, 0, 100 - origin.w);
                marker.y = clamp(origin.y + p.y - start.y, 0, 100 - origin.h);
                position(marker);
            } else if (mode === 'resize') {
                marker.w = clamp(origin.w + p.x - start.x, 2, 100 - origin.x);
                marker.h = clamp(origin.h + p.y - start.y, 2, 100 - origin.y);
                position(marker);
            } else {
                drawing.hidden = false;
                drawing.classList.toggle('is-blur', tool === 'blur');
                place(drawing, rectFrom(start, p));
            }
        };

        const onUp = (e) => {
            stage.removeEventListener('pointermove', onMove);
            stage.removeEventListener('pointerup', onUp);
            stage.removeEventListener('pointercancel', onUp);
            drawing.hidden = true;
            if (e.type === 'pointercancel') return;
            if (mode === 'draw') {
                const r = rectFrom(start, at(e));
                if (tool === 'blur') {
                    if (moved && r.w >= 1 && r.h >= 1) { blurs.push(r); drawBlurs(); }
                } else if (moved && r.w >= 2 && r.h >= 2) {
                    addMarker(r);
                } else if (tool === 'point') {
                    addMarker({ x: start.x, y: start.y, w: 0, h: 0 });
                } else {
                    hint.classList.remove('is-nudged');
                    requestAnimationFrame(() => hint.classList.add('is-nudged'));
                }
            } else if (moved) {
                ['x', 'y', 'w', 'h'].forEach((key) => { marker[key] = round2(marker[key]); });
                changed();
            } else {
                openPop(marker.id);
            }
        };

        stage.addEventListener('pointermove', onMove);
        stage.addEventListener('pointerup', onUp);
        stage.addEventListener('pointercancel', onUp);
    });

    // Keyboard: arrows move the focused point (Shift for bigger steps), Delete removes it
    layer.addEventListener('keydown', (event) => {
        const pin = event.target.closest('[data-pin]');
        const m = pin ? byId(pin.dataset.id) : null;
        if (!m) return;
        const step = event.shiftKey ? 2 : 0.5;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (moves[event.key]) {
            event.preventDefault();
            m.x = round2(clamp(m.x + moves[event.key][0], 0, 100 - m.w));
            m.y = round2(clamp(m.y + moves[event.key][1], 0, 100 - m.h));
            position(m);
            changed();
        } else if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            removeMarker(m.id);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            openPop(m.id);
        }
    });
    layer.addEventListener('focusin', (event) => {
        const pin = event.target.closest('[data-pin]');
        if (pin) select(pin.dataset.id);
    });

    function setTool(name) {
        tool = name;
        blurs = [];
        closePop();
        stage.dataset.tool = name;
        stage.classList.toggle('is-blurring', name === 'blur');
        blurBar.hidden = name !== 'blur';
        hint.hidden = name === 'blur';
        hint.replaceChildren(icon('bi-info-circle'), ` ${TOOL_HINTS[name] || ''}`);
        toolButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.tool === name)));
        drawBlurs();
    }

    function drawBlurs() {
        layer.querySelectorAll('.ge-shot-blur').forEach((node) => node.remove());
        blurs.forEach((r, i) => {
            const node = el('div', { class: 'ge-shot-blur' },
                el('button', { type: 'button', class: 'ge-shot-unblur', 'data-unblur': '', 'aria-label': 'Keep this part as it is', title: 'Keep this part as it is', onclick: () => { blurs.splice(i, 1); drawBlurs(); } }, icon('bi-x')));
            place(node, r);
            layer.append(node);
        });
        applyButton.disabled = blurs.length === 0;
        applyButton.lastChild.textContent = blurs.length > 1 ? ` Blur ${blurs.length} parts` : ' Blur';
    }

    // The blur is drawn into a new copy of the picture, so the hidden details never reach readers
    async function applyBlur() {
        applyButton.disabled = true;
        stage.classList.add('is-busy');
        try {
            const image = new Image();
            image.src = pic.url;
            await image.decode();
            const canvas = el('canvas', { width: image.naturalWidth, height: image.naturalHeight });
            const ctx = canvas.getContext('2d');
            ctx.drawImage(image, 0, 0);
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            blurs.forEach((r) => {
                const x = Math.round((r.x / 100) * canvas.width);
                const y = Math.round((r.y / 100) * canvas.height);
                const w = Math.max(1, Math.round((r.w / 100) * canvas.width));
                const h = Math.max(1, Math.round((r.h / 100) * canvas.height));
                const small = el('canvas', { width: Math.max(1, Math.round(w / 16)), height: Math.max(1, Math.round(h / 16)) });
                small.getContext('2d').drawImage(canvas, x, y, w, h, 0, 0, small.width, small.height);
                ctx.drawImage(small, 0, 0, small.width, small.height, x, y, w, h);
            });
            const blob = await new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('The picture could not be blurred. Please try again.'))), 'image/png'));
            const blurred = await uploadPicture(new File([blob], 'picture.png', { type: 'image/png' }));
            actions.swap(blurred);
            offerUndo('Private details blurred.', () => actions.swap(actions.key));
        } catch (error) {
            toast(error.message, 'error');
            stage.classList.remove('is-busy');
            setTool('point');
        }
    }

    Sortable.create(items, {
        handle: '.ge-shot-handle',
        animation: reduceMotion ? 0 : 160,
        ghostClass: 'ge-ghost',
        onEnd: () => {
            closePop();
            const order = Array.from(items.children).map((li) => li.dataset.id);
            markers.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
            render();
            changed();
        },
    });

    render();
    setTool('point');

    return el('div', { class: 'ge-shot' },
        el('div', { class: 'ge-shot-tools' },
            el('div', { class: 'ge-segment ge-shot-modes', role: 'group', 'aria-label': 'Picture tools' }, toolButtons),
            el('div', { class: 'ge-shot-actions' },
                el('button', { type: 'button', class: 'g-btn', onclick: actions.replace }, icon('bi-arrow-repeat'), ' Replace picture'),
                el('button', { type: 'button', class: 'g-btn', onclick: actions.remove }, icon('bi-x-lg'), ' Remove picture'))),
        hint,
        blurBar,
        frame,
        items);
}

/* ---------- who can see this ---------- */

const readersDialog = document.querySelector('[data-ge-readers-dialog]');
const permList = readersDialog.querySelector('[data-ge-perm-list]');
const permSearch = readersDialog.querySelector('[data-ge-perm-search]');
const permLabels = {};
const roleNames = {};
const MEMBERS = '@members';

const roleItems = (state.roles || []).map((role) => {
    roleNames[role.token] = role.name;
    return el('label', { class: 'ge-perm', 'data-label': role.name.toLowerCase() },
        el('input', { type: 'checkbox', value: role.token }),
        el('span', { text: role.name }));
});
if (roleItems.length) {
    permList.append(el('fieldset', { class: 'ge-perm-group' }, el('legend', { text: 'Roles' }), roleItems));
}
permList.append(el('p', { class: 'ge-perm-heading', text: 'Or what their role can do' }));

state.permissions.forEach((group) => {
    const items = group.permissions.map((permission) => {
        permLabels[permission.name] = permission.label;
        return el('label', { class: 'ge-perm', 'data-label': permission.label.toLowerCase() },
            el('input', { type: 'checkbox', value: permission.name }),
            el('span', { text: permission.label }));
    });
    permList.append(el('fieldset', { class: 'ge-perm-group' }, el('legend', { text: group.module }), items));
});

permSearch.addEventListener('input', () => {
    const term = permSearch.value.trim().toLowerCase();
    permList.querySelectorAll('.ge-perm').forEach((item) => { item.hidden = term !== '' && !item.dataset.label.includes(term); });
    permList.querySelectorAll('.ge-perm-group').forEach((group) => { group.hidden = !group.querySelector('.ge-perm:not([hidden])'); });
});

const isMembersOnly = (names) => Array.isArray(names) && names.length === 1 && names[0] === MEMBERS;
const tokenLabel = (name) => roleNames[name] || permLabels[name] || (name === MEMBERS ? 'logged-in people' : name);

function readersLabel(names, isPublic = false) {
    if (isPublic) return 'Anyone, no login needed';
    if (!names || names.length === 0) return 'Everyone';
    if (isMembersOnly(names)) return 'Only logged-in people';
    const more = names.length > 1 ? ` and ${names.length - 1} more` : '';
    const rolesOnly = names.every((name) => name.startsWith('role:'));
    const permsOnly = names.every((name) => !name.startsWith('role:') && name !== MEMBERS);
    if (permsOnly) return `Only if they can: ${tokenLabel(names[0])}${more}`;
    return `Only${rolesOnly ? ' roles' : ''}: ${tokenLabel(names[0])}${more}`;
}

function readersIcon(names, isPublic = false) {
    if (isPublic) return 'bi-globe2';
    if (!names || names.length === 0) return 'bi-people';
    return isMembersOnly(names) ? 'bi-person-check' : 'bi-person-lock';
}

/**
 * The page chooses between public, everyone with the guide and some people;
 * parts of a page between everyone who can read it, logged-in people and some people.
 */
function chooseReaders({ names, isPublic = false }, onSave, { page = false } = {}) {
    const some = Array.isArray(names) && names.length > 0 && !isMembersOnly(names);
    const who = isPublic ? 'public' : isMembersOnly(names) ? 'members' : some ? 'some' : 'all';
    const radio = (value) => readersDialog.querySelector(`input[name="ge-who"][value="${value}"]`);

    readersDialog.querySelector('[data-ge-who-option="public"]').hidden = !page;
    readersDialog.querySelector('[data-ge-who-option="members"]').hidden = page;
    readersDialog.querySelector('[data-ge-who-all]').textContent = page ? 'Everyone who can open the guide' : 'Everyone who can read this page';
    radio(who).checked = true;
    permList.querySelectorAll('input[type="checkbox"]').forEach((box) => { box.checked = some && names.includes(box.value); });
    permSearch.value = '';
    permSearch.dispatchEvent(new Event('input'));

    const sync = () => permList.classList.toggle('is-off', readersDialog.querySelector('input[name="ge-who"]:checked').value !== 'some');
    readersDialog.querySelectorAll('input[name="ge-who"]').forEach((input) => { input.onchange = sync; });
    permList.onchange = (e) => {
        if (e.target.checked) radio('some').checked = true;
        sync();
    };
    sync();

    readersDialog.querySelector('[data-ge-readers-save]').onclick = () => {
        const choice = readersDialog.querySelector('input[name="ge-who"]:checked').value;
        const ticked = Array.from(permList.querySelectorAll('input:checked')).map((box) => box.value);
        if (choice === 'some' && ticked.length === 0) {
            toast('Tick at least one role or thing they can do, or choose another option.', 'warning');
            return;
        }
        onSave({
            isPublic: choice === 'public',
            names: choice === 'some' ? ticked : choice === 'members' ? [MEMBERS] : null,
        });
        readersDialog.close();
    };
    readersDialog.showModal();
}

function readersChip(getNames, setNames) {
    const chip = el('button', { type: 'button', class: 'ge-chip' });
    const draw = () => {
        const names = getNames();
        chip.replaceChildren(icon(readersIcon(names)), ` ${readersLabel(names)}`);
        chip.classList.toggle('is-limited', Boolean(names && names.length));
        chip.setAttribute('aria-label', `Who can see this: ${readersLabel(names)}. Change`);
    };
    chip.addEventListener('click', () => chooseReaders({ names: getNames() }, ({ names }) => { setNames(names); draw(); changed(); }));
    draw();
    return chip;
}

function pageReadersChip() {
    const chip = el('button', { type: 'button', class: 'ge-chip' });
    const draw = () => {
        chip.replaceChildren(icon(readersIcon(draft.visible_to, draft.is_public)), ` ${readersLabel(draft.visible_to, draft.is_public)}`);
        chip.classList.toggle('is-limited', Boolean(draft.visible_to && draft.visible_to.length));
        chip.classList.toggle('is-public', draft.is_public);
        chip.setAttribute('aria-label', `Who can read this page: ${readersLabel(draft.visible_to, draft.is_public)}. Change`);
    };
    chip.addEventListener('click', () => chooseReaders({ names: draft.visible_to, isPublic: draft.is_public }, ({ names, isPublic }) => {
        draft.visible_to = names;
        draft.is_public = isPublic;
        draw();
        changed();
    }, { page: true }));
    draw();
    return chip;
}

/* ---------- block types ---------- */

const KINDS = [
    { key: 'text', type: 'text', label: 'Text', icon: 'bi-text-paragraph', hint: 'Paragraphs and lists.', data: () => ({ doc: emptyDoc() }) },
    { key: 'heading', type: 'heading', label: 'Section title', icon: 'bi-type-h2', hint: 'Starts a new part of the page. Listed in On this page.', data: () => ({ text: '', level: 2 }) },
    { key: 'steps', type: 'steps', label: 'Numbered steps', icon: 'bi-list-ol', hint: 'One action per step, each with an optional picture.', data: () => ({ items: [newStep()] }) },
    { key: 'image', type: 'image', label: 'Picture', icon: 'bi-image', hint: 'A picture of a screen. Click on it to number and explain each part.', data: () => ({ media: null, alt: '', caption: '', markers: [] }) },
    { key: 'tip', type: 'callout', label: 'Tip', icon: 'bi-lightbulb', hint: 'A helpful shortcut or hint.', data: () => ({ tone: 'tip', title: '', doc: emptyDoc() }) },
    { key: 'note', type: 'callout', label: 'Good to know', icon: 'bi-info-circle', hint: 'Something worth knowing.', data: () => ({ tone: 'note', title: '', doc: emptyDoc() }) },
    { key: 'warning', type: 'callout', label: 'Be careful', icon: 'bi-exclamation-triangle', hint: 'A mistake to avoid.', data: () => ({ tone: 'warning', title: '', doc: emptyDoc() }) },
    { key: 'expandable', type: 'expandable', label: 'Question and answer', icon: 'bi-question-circle', hint: 'A question readers open to see the answer.', data: () => ({ title: '', doc: emptyDoc() }) },
    { key: 'screen_link', type: 'screen_link', label: 'Go to a screen', icon: 'bi-box-arrow-up-right', hint: 'A button that opens one of the app\'s screens.', data: () => ({ route: '', label: '' }) },
    { key: 'divider', type: 'divider', label: 'Divider', icon: 'bi-dash-lg', hint: 'A line between two parts.', data: () => ({}) },
];

const TONES = { tip: 'Tip', note: 'Good to know', warning: 'Be careful' };

function kindOf(block) {
    if (block.type === 'callout') return KINDS.find((k) => k.key === (block.data?.tone || 'note'));
    return KINDS.find((k) => k.type === block.type) || { label: block.type, icon: 'bi-square' };
}

function newStep() {
    return { id: uid(), title: '', doc: emptyDoc(), media: null, markers: [] };
}

function field(attrs, value, onInput) {
    const input = el(attrs.multiline ? 'textarea' : 'input', { ...attrs, multiline: null, rows: attrs.multiline ? 1 : null });
    input.value = value || '';
    input.addEventListener('input', () => { onInput(input.value); changed(); });
    return attrs.multiline ? autoGrow(input) : input;
}

const editorsFor = {
    text(block, destroyers) {
        const rich = richText(block.data.doc, (doc) => { block.data.doc = doc; changed(); }, 'Write here. Keep sentences short and simple.');
        destroyers.push(rich.destroyEditor);
        return rich;
    },

    heading(block) {
        const input = field({ class: 'ge-heading-input', placeholder: 'Section title, for example: Before you start', maxlength: 200, 'aria-label': 'Section title', multiline: true }, block.data.text, (v) => { block.data.text = v; });
        const level = el('div', { class: 'ge-segment', role: 'group', 'aria-label': 'Size' },
            [[2, 'Section'], [3, 'Smaller section']].map(([value, text]) => {
                const button = el('button', { type: 'button', 'aria-pressed': String(block.data.level === value), text });
                button.addEventListener('click', () => {
                    block.data.level = value;
                    input.classList.toggle('is-small', value === 3);
                    level.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
                    changed();
                });
                return button;
            }));
        input.classList.toggle('is-small', block.data.level === 3);
        return el('div', { class: 'ge-heading' }, input, level);
    },

    steps(block, destroyers) {
        block.data.items = Array.isArray(block.data.items) && block.data.items.length ? block.data.items : [newStep()];
        block.data.items.forEach((item) => { item.markers = Array.isArray(item.markers) ? item.markers : []; });
        const list = el('ol', { class: 'ge-steps' });
        let stepEditors = [];
        destroyers.push(() => stepEditors.forEach((destroy) => destroy()));

        const drawSteps = () => {
            stepEditors.forEach((destroy) => destroy());
            stepEditors = [];
            list.replaceChildren(...block.data.items.map((item, index) => {
                const rich = richText(item.doc, (doc) => { item.doc = doc; changed(); }, 'More detail for this step (optional)');
                stepEditors.push(rich.destroyEditor);
                return el('li', { class: 'ge-step', 'data-step': item.id },
                    el('div', { class: 'ge-step-side' },
                        el('button', { type: 'button', class: 'ge-handle ge-step-handle', 'aria-label': `Drag to move step ${index + 1}` }, icon('bi-grip-vertical')),
                        el('span', { class: 'guide-step-num', 'aria-hidden': 'true', text: String(index + 1) })),
                    el('div', { class: 'ge-step-main' },
                        field({ class: 'ge-step-title', placeholder: 'What to do, for example: Click Upload file', maxlength: 200, 'aria-label': `Step ${index + 1}`, multiline: true }, item.title, (v) => { item.title = v; }),
                        rich,
                        pictureSlot(() => item.media, (key) => { item.media = key; changed(); }, item.markers, { compact: true, label: 'Add a picture for this step' })),
                    iconButton('bi-x-lg', `Remove step ${index + 1}`, () => {
                        if (block.data.items.length === 1) return;
                        block.data.items.splice(index, 1);
                        drawSteps();
                        changed();
                    }, 'ge-step-remove'));
            }));
        };

        drawSteps();
        Sortable.create(list, {
            handle: '.ge-step-handle',
            animation: reduceMotion ? 0 : 160,
            ghostClass: 'ge-ghost',
            onEnd: () => {
                const order = Array.from(list.children).map((li) => li.dataset.step);
                block.data.items.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
                drawSteps();
                changed();
            },
        });

        return el('div', {}, list, el('button', { type: 'button', class: 'ge-add-step', onclick: () => { block.data.items.push(newStep()); drawSteps(); changed(); list.lastElementChild?.querySelector('.ge-step-title')?.focus(); } }, icon('bi-plus-lg'), ' Add step'));
    },

    image(block) {
        block.data.markers = Array.isArray(block.data.markers) ? block.data.markers : [];
        return el('div', { class: 'ge-image' },
            pictureSlot(() => block.data.media, (key) => { block.data.media = key; changed(); }, block.data.markers),
            field({ class: 'g-input', placeholder: 'What does the picture show? (read aloud to people who cannot see it)', maxlength: 300, 'aria-label': 'Picture description' }, block.data.alt, (v) => { block.data.alt = v; }),
            field({ class: 'g-input', placeholder: 'Caption under the picture (optional)', maxlength: 300, 'aria-label': 'Caption' }, block.data.caption, (v) => { block.data.caption = v; }));
    },

    callout(block, destroyers) {
        const box = el('div', { class: `guide-callout is-${block.data.tone || 'note'} ge-callout` });
        const tone = el('div', { class: 'ge-segment', role: 'group', 'aria-label': 'Kind of box' },
            Object.entries(TONES).map(([value, text]) => {
                const button = el('button', { type: 'button', 'aria-pressed': String(block.data.tone === value), text });
                button.addEventListener('click', () => {
                    block.data.tone = value;
                    box.className = `guide-callout is-${value} ge-callout`;
                    tone.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
                    views.get(block.id)?.refreshKind?.();
                    changed();
                });
                return button;
            }));
        const rich = richText(block.data.doc, (doc) => { block.data.doc = doc; changed(); }, 'What should the reader know?');
        destroyers.push(rich.destroyEditor);
        box.append(el('div', { class: 'ge-callout-main' },
            field({ class: 'ge-callout-title', placeholder: `Title (optional, shown as "${TONES[block.data.tone] || 'Good to know'}" when empty)`, maxlength: 120, 'aria-label': 'Box title' }, block.data.title, (v) => { block.data.title = v; }),
            rich));
        return el('div', {}, tone, box);
    },

    expandable(block, destroyers) {
        const rich = richText(block.data.doc, (doc) => { block.data.doc = doc; changed(); }, 'The answer');
        destroyers.push(rich.destroyEditor);
        return el('div', { class: 'guide-more ge-more' },
            el('div', { class: 'ge-more-head' }, icon('bi-question-circle'),
                field({ class: 'ge-more-title', placeholder: 'The question, for example: What if I forgot my password?', maxlength: 200, 'aria-label': 'Question' }, block.data.title, (v) => { block.data.title = v; })),
            el('div', { class: 'guide-more-body' }, rich));
    },

    screen_link(block) {
        const select = el('select', { class: 'g-select', 'aria-label': 'Screen', 'data-no-select2': '', 'data-select2-ignore': '' },
            el('option', { value: '', text: 'Choose a screen' }),
            state.screens.map((screen) => el('option', { value: screen.route, text: screen.label, selected: block.data.route === screen.route })));
        const label = field({ class: 'g-input', placeholder: 'Button text after "Go to" (optional)', maxlength: 80, 'aria-label': 'Button text' }, block.data.label, (v) => { block.data.label = v; preview(); });
        const button = el('span', { class: 'guide-go ge-go-preview' });
        const preview = () => {
            const screen = state.screens.find((s) => s.route === block.data.route);
            button.replaceChildren(icon('bi-box-arrow-up-right'), ` Go to ${block.data.label || screen?.label || 'this screen'}`);
        };
        select.addEventListener('change', () => { block.data.route = select.value; preview(); changed(); });
        preview();
        return el('div', { class: 'ge-screen-link' }, el('div', { class: 'ge-row' }, select, label), button);
    },

    divider() {
        return el('hr', { class: 'guide-rule' });
    },
};

/* ---------- block list ---------- */

const list = root.querySelector('[data-ge-blocks]');
const addDialog = document.querySelector('[data-ge-add-dialog]');
let insertAt = 0;

addDialog.querySelector('[data-ge-add-grid]').append(...KINDS.map((kind) => el('button', {
    type: 'button',
    class: 'ge-add-option',
    onclick: () => {
        const block = { id: uid(), type: kind.type, visible_to: null, data: kind.data() };
        draft.blocks.splice(insertAt, 0, block);
        addDialog.close();
        renderList();
        changed();
        focusBlock(block.id);
    },
}, icon(kind.icon), el('span', {}, el('strong', { text: kind.label }), el('span', { text: kind.hint })))));

function openAdd(index) {
    insertAt = index;
    addDialog.showModal();
    addDialog.querySelector('.ge-add-option')?.focus();
}

function focusBlock(id) {
    const view = views.get(id);
    if (!view) return;
    // Focus right away: a delayed focus could steal the caret from a field the user already clicked.
    view.querySelector('.ProseMirror, input, textarea, select, .ge-drop')?.focus({ preventScroll: true });
    view.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
}

function createView(block) {
    block.data = block.data || {};
    const destroyers = [];
    const kindLabel = el('span', { class: 'ge-block-kind' });
    const refreshKind = () => {
        const kind = kindOf(block);
        kindLabel.replaceChildren(icon(kind.icon), ` ${kind.label}`);
    };
    refreshKind();

    const index = () => draft.blocks.indexOf(block);
    const tools = el('div', { class: 'ge-block-tools' },
        iconButton('bi-arrow-up', 'Move up', () => move(index(), -1)),
        iconButton('bi-arrow-down', 'Move down', () => move(index(), 1)),
        iconButton('bi-copy', 'Duplicate', () => duplicate(index())),
        iconButton('bi-trash', 'Delete', () => remove(index()), 'is-danger'));

    const view = el('section', { class: `ge-block ge-block-${block.type}`, 'data-block': block.id },
        el('button', { type: 'button', class: 'ge-handle ge-block-handle', 'aria-label': 'Drag to move this block' }, icon('bi-grip-vertical')),
        el('div', { class: 'ge-block-main' },
            el('div', { class: 'ge-block-head' }, kindLabel, readersChip(() => block.visible_to, (names) => { block.visible_to = names; }), tools),
            el('div', { class: 'ge-block-body' }, (editorsFor[block.type] || (() => el('p', { class: 'guide-muted', text: 'This kind of block cannot be edited here yet.' })))(block, destroyers))));

    view.refreshKind = refreshKind;
    view.destroy = () => destroyers.forEach((fn) => fn());
    views.set(block.id, view);
    return view;
}

function insertLine(index) {
    return el('div', { class: 'ge-insert' },
        el('button', { type: 'button', class: 'ge-insert-btn', 'aria-label': 'Add a block here', title: 'Add a block here', onclick: () => openAdd(index) }, icon('bi-plus-lg')));
}

function renderList() {
    const children = [];
    draft.blocks.forEach((block, i) => {
        children.push(insertLine(i), views.get(block.id) || createView(block));
    });
    const end = el('button', { type: 'button', class: 'ge-add-end', onclick: () => openAdd(draft.blocks.length) },
        icon('bi-plus-lg'), draft.blocks.length ? ' Add a block' : ' Add the first block');
    list.replaceChildren(...children, end);
    if (!draft.blocks.length) {
        list.prepend(el('p', { class: 'ge-empty', text: 'This page is empty. Start with Numbered steps or Text, then add pictures of the screen.' }));
    }
}

function move(index, step) {
    const target = index + step;
    if (index < 0 || target < 0 || target >= draft.blocks.length) return;
    const [block] = draft.blocks.splice(index, 1);
    draft.blocks.splice(target, 0, block);
    renderList();
    changed();
    views.get(block.id)?.querySelector(step < 0 ? '[aria-label="Move up"]' : '[aria-label="Move down"]')?.focus();
}

function duplicate(index) {
    const copy = clone(draft.blocks[index]);
    copy.id = uid();
    [...(copy.data?.items || []), ...(copy.data?.markers || []), ...(copy.data?.items || []).flatMap((item) => item.markers || [])].forEach((part) => { part.id = uid(); });
    draft.blocks.splice(index + 1, 0, copy);
    renderList();
    changed();
    focusBlock(copy.id);
}

const undoBar = document.querySelector('[data-ge-undo]');
let undoTimer = null;

function offerUndo(text, restore) {
    undoBar.querySelector('[data-ge-undo-text]').textContent = text;
    undoBar.hidden = false;
    clearTimeout(undoTimer);
    undoBar.querySelector('[data-ge-undo-btn]').onclick = () => {
        undoBar.hidden = true;
        restore();
    };
    undoTimer = setTimeout(() => { undoBar.hidden = true; }, 8000);
}

function remove(index) {
    const [block] = draft.blocks.splice(index, 1);
    const view = views.get(block.id);
    view?.destroy();
    views.delete(block.id);
    renderList();
    changed();

    offerUndo(`${kindOf(block).label} deleted.`, () => {
        draft.blocks.splice(Math.min(index, draft.blocks.length), 0, block);
        renderList();
        changed();
        focusBlock(block.id);
    });
}

Sortable.create(list, {
    handle: '.ge-block-handle',
    draggable: '.ge-block',
    animation: reduceMotion ? 0 : 180,
    easing: 'cubic-bezier(.2, .8, .2, 1)',
    ghostClass: 'ge-ghost',
    onEnd: () => {
        const order = Array.from(list.querySelectorAll(':scope > .ge-block')).map((view) => view.dataset.block);
        draft.blocks.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
        renderList();
        changed();
    },
});

/* ---------- page fields ---------- */

const titleInput = autoGrow(root.querySelector('[data-ge-title]'));
const summaryInput = autoGrow(root.querySelector('[data-ge-summary]'));
titleInput.value = draft.title;
summaryInput.value = draft.summary;
titleInput.addEventListener('input', () => { draft.title = titleInput.value.replace(/\s*\n\s*/g, ' '); changed(); });
titleInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); summaryInput.focus(); } });
summaryInput.addEventListener('input', () => { draft.summary = summaryInput.value.replace(/\s*\n\s*/g, ' '); changed(); });
summaryInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });

root.querySelector('[data-ge-page-readers]').replaceWith(pageReadersChip());

/* ---------- saving and publishing ---------- */

const savedLabel = root.querySelector('[data-ge-saved]');
const statusLabel = root.querySelector('[data-ge-status]');
const publishButton = root.querySelector('[data-ge-publish]');
const unpublishButton = root.querySelector('[data-ge-unpublish]');
let status = state.status;
let unpublished = state.unpublished;
let lastSaved = JSON.stringify(payload());
let saving = null;
let timer = null;

function payload() {
    return { title: draft.title, summary: draft.summary, visible_to: draft.visible_to, is_public: draft.is_public, blocks: draft.blocks };
}

function showSaved(text, kind = '') {
    savedLabel.textContent = text;
    savedLabel.dataset.kind = kind;
}

function showStatus() {
    const published = status === 'published';
    const text = !published ? 'Draft' : unpublished ? 'Unpublished changes' : 'Published';
    const kind = !published ? 'muted' : unpublished ? 'warning' : 'success';
    statusLabel.replaceChildren(el('span', { class: `g-badge is-${kind}` }, icon('bi-circle-fill'), ` ${text}`));
    if (unpublishButton) unpublishButton.hidden = !published;
    if (publishButton) publishButton.lastChild.textContent = published && !unpublished ? ' Published' : ' Publish';
    if (publishButton) publishButton.disabled = published && !unpublished;
}

function changed() {
    showSaved('Saving soon...');
    clearTimeout(timer);
    timer = setTimeout(save, 900);
}

async function save() {
    clearTimeout(timer);
    if (saving) {
        await saving;
    }
    const body = payload();
    const text = JSON.stringify(body);
    if (text === lastSaved) {
        showSaved('All changes saved');
        return true;
    }
    showSaved('Saving...');
    saving = request(state.urls.draft, 'PUT', body)
        .then((json) => {
            lastSaved = text;
            unpublished = json.unpublished ?? true;
            showStatus();
            showSaved('All changes saved');
            return true;
        })
        .catch((error) => {
            showSaved(error.status === 422 ? `Not saved: ${error.message}` : 'Not saved. Check your connection; trying again on your next change.', 'error');
            return false;
        })
        .finally(() => { saving = null; });
    return saving;
}

window.addEventListener('beforeunload', (event) => {
    if (JSON.stringify(payload()) !== lastSaved) {
        event.preventDefault();
    }
});

publishButton?.addEventListener('click', async () => {
    if (!(await save())) return;
    publishButton.disabled = true;
    try {
        const json = await request(state.urls.publish, 'POST');
        status = json.status;
        unpublished = false;
        toast(json.message, 'success');
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        publishButton.disabled = false;
        showStatus();
    }
});

unpublishButton?.addEventListener('click', async () => {
    if (!(await confirmAction('Hide this page?', 'Readers will not find this page until you publish it again. Your work stays here.', 'Hide page'))) return;
    await save();
    try {
        const json = await request(state.urls.unpublish, 'POST');
        status = json.status;
        unpublished = true;
        toast(json.message, 'success');
    } catch (error) {
        toast(error.message, 'error');
    }
    showStatus();
});

document.querySelectorAll('[data-ge-preview]').forEach((link) => link.addEventListener('click', async (event) => {
    event.preventDefault();
    const tab = window.open('about:blank', '_blank');
    await save();
    if (tab) tab.location = link.href;
}));

/* ---------- history ---------- */

const historyDialog = document.querySelector('[data-ge-history-dialog]');
const historyList = historyDialog.querySelector('[data-ge-history-list]');
const when = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

root.querySelector('[data-ge-history]').addEventListener('click', async () => {
    historyList.replaceChildren(el('li', { class: 'ge-history-empty', text: 'Loading...' }));
    historyDialog.showModal();
    try {
        const revisions = await request(state.urls.revisions, 'GET');
        historyList.replaceChildren(...(revisions.length ? revisions.map((revision) => el('li', { class: 'ge-history-item' },
            el('div', {}, el('strong', { text: when.format(new Date(revision.published_at)) }), el('span', { text: `Published by ${revision.published_by}: ${revision.title}` })),
            el('button', {
                type: 'button',
                class: 'g-btn',
                onclick: async () => {
                    historyDialog.close();
                    if (!(await confirmAction('Restore this version?', 'It replaces your current draft. Readers see it only after you publish.', 'Restore'))) return;
                    try {
                        await request(revision.restore_url, 'POST');
                        lastSaved = JSON.stringify(payload());
                        window.location.reload();
                    } catch (error) {
                        toast(error.message, 'error');
                    }
                },
            }, icon('bi-arrow-counterclockwise'), ' Restore'))) : [el('li', { class: 'ge-history-empty', text: 'Nothing published yet. A copy is kept each time you publish.' })]));
    } catch (error) {
        historyList.replaceChildren(el('li', { class: 'ge-history-empty', text: error.message }));
    }
});

/* ---------- start ---------- */

renderList();
showStatus();
showSaved(state.draft.blocks?.length || state.draft.title ? 'All changes saved' : '');
if (!draft.blocks.length && draft.title) {
    summaryInput.focus();
}

fitLayout(document.querySelector('.guide-root'));
