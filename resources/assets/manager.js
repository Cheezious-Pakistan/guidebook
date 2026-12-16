// Guide manager: drag chapters and pages into order, and the add, edit and delete dialogs.
import Sortable from 'sortablejs';
import { toast, fitLayout } from './ui.js';

const manager = document.querySelector('[data-gm]');
const root = document.querySelector('[data-gm-chapters]');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content
    || document.querySelector('input[name="_token"]')?.value;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (manager?.dataset.status) toast(manager.dataset.status, 'success');
if (manager?.dataset.error) toast(manager.dataset.error, 'error');

function order() {
    return Array.from(root.querySelectorAll('[data-gm-chapter]')).map((chapter) => ({
        id: Number(chapter.dataset.gmChapter),
        pages: Array.from(chapter.querySelectorAll('[data-gm-page]')).map((page) => Number(page.dataset.gmPage)),
    }));
}

function renumber() {
    root.querySelectorAll('[data-gm-chapter]').forEach((chapter, i) => {
        const number = chapter.querySelector('.gm-chapter-num');
        if (number) number.textContent = String(i + 1);
        const empty = chapter.querySelector('.gm-pages-empty');
        if (empty) empty.hidden = chapter.querySelector('[data-gm-page]') !== null;
    });
}

async function saveOrder() {
    renumber();
    try {
        const response = await fetch(root.dataset.orderUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ chapters: order() }),
        });
        if (!response.ok) throw new Error(String(response.status));
        toast('Order saved.', 'success');
    } catch {
        toast('The new order could not be saved. Refresh the page and try again.', 'error');
    }
}

if (root && root.querySelector('[data-gm-handle]')) {
    const options = {
        handle: '[data-gm-handle]',
        animation: reduceMotion ? 0 : 180,
        easing: 'cubic-bezier(.2, .8, .2, 1)',
        ghostClass: 'gm-ghost',
        chosenClass: 'gm-chosen',
        onEnd: saveOrder,
    };
    Sortable.create(root, { ...options, draggable: '[data-gm-chapter]' });
    root.querySelectorAll('[data-gm-pages]').forEach((list) => {
        Sortable.create(list, { ...options, group: 'guide-pages', draggable: '[data-gm-page]', emptyInsertThreshold: 24 });
    });
}

// Dialogs: buttons with data-g-open="name" open <dialog data-g-dialog="name">
const fill = {
    addPage(dialog, trigger) {
        if (trigger.dataset.chapter) dialog.querySelector('select[name="guide_chapter_id"]').value = trigger.dataset.chapter;
        dialog.querySelector('input[name="title"]').value = '';
    },
    editChapter(dialog, trigger) {
        dialog.querySelector('form').action = trigger.dataset.url;
        dialog.querySelector('input[name="title"]').value = trigger.dataset.title || '';
        dialog.querySelector('input[name="description"]').value = trigger.dataset.description || '';
    },
    deleteItem(dialog, trigger) {
        dialog.querySelector('form').action = trigger.dataset.url;
        dialog.querySelector('[data-g-heading]').textContent = trigger.dataset.heading || 'Delete?';
        dialog.querySelector('[data-g-message]').textContent = trigger.dataset.message || '';
    },
};

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-g-open]');
    if (!trigger) return;
    const dialog = document.querySelector(`[data-g-dialog="${trigger.dataset.gOpen}"]`);
    if (!dialog) return;
    fill[trigger.dataset.gOpen]?.(dialog, trigger);
    dialog.showModal();
    dialog.querySelector('input[type="text"], select, button[type="submit"]')?.focus();
});

document.querySelectorAll('.g-dialog').forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-g-close]')) dialog.close();
    });
});

fitLayout(document.querySelector('.guide-root'));
