import { iconHtml, fitLayout } from './ui.js';

// User guide reader: contents drawer, smooth sections and "On this page".
(function () {
    const guide = document.querySelector('.guide');
    if (!guide) {
        return;
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const drawer = window.matchMedia('(max-width: 991.98px)');
    const rail = document.getElementById('guideContents');
    const opener = guide.querySelector('[data-guide-open]');
    const search = document.getElementById('guideSearch');

    // Contents drawer on small screens
    function setDrawer(open) {
        guide.classList.toggle('is-open', open);
        opener?.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            (rail.querySelector('[aria-current="page"]') || search)?.focus({ preventScroll: true });
        } else if (drawer.matches) {
            opener?.focus({ preventScroll: true });
        }
    }

    opener?.addEventListener('click', () => setDrawer(true));
    guide.querySelectorAll('[data-guide-close]').forEach((el) => el.addEventListener('click', () => setDrawer(false)));
    drawer.addEventListener('change', () => setDrawer(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && guide.classList.contains('is-open')) {
            setDrawer(false);
        }

        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName) || document.activeElement?.isContentEditable;
        if (event.key === '/' && !typing && search) {
            event.preventDefault();
            if (drawer.matches) {
                setDrawer(true);
            }
            search.focus();
        }
    });

    // Expanding sections and chapters open and close smoothly
    function slide(details, opening) {
        if (details.dataset.moving) {
            return;
        }

        if (reduceMotion.matches || !details.animate) {
            details.open = opening;
            return;
        }

        const summary = details.querySelector(':scope > summary');
        const start = details.offsetHeight;
        details.dataset.moving = '1';
        details.style.overflow = 'hidden';
        details.open = true;
        const end = opening ? details.offsetHeight : summary.offsetHeight + (details.offsetHeight - details.clientHeight);

        const motion = details.animate(
            { height: [start + 'px', end + 'px'] },
            { duration: 220, easing: 'cubic-bezier(.2, .8, .2, 1)' }
        );

        motion.onfinish = () => {
            details.open = opening;
            details.style.overflow = '';
            delete details.dataset.moving;
        };
    }

    const chapters = Array.from(guide.querySelectorAll('details.guide-toc-chapter'));

    guide.querySelectorAll('details.guide-more, details.guide-toc-chapter').forEach((details) => {
        details.querySelector(':scope > summary').addEventListener('click', (event) => {
            event.preventDefault();
            const opening = !details.open;
            slide(details, opening);

            // One chapter open at a time in the contents
            if (opening && chapters.includes(details)) {
                chapters.filter((other) => other !== details && other.open).forEach((other) => slide(other, false));
            }
        });
    });

    // Pictures with numbered points: tap a point, or walk through them in order
    function setupShot(figure, inLightbox = false, signal = undefined) {
        const frame = figure.querySelector('.guide-shot-frame');
        const stage = figure.querySelector('.guide-shot-stage');
        const pins = Array.from(stage.querySelectorAll('.guide-shot-pin'));
        if (!pins.length) {
            return;
        }

        const boxes = Array.from(stage.querySelectorAll('.guide-shot-box'));
        const legend = Array.from(figure.querySelectorAll('.guide-shot-legend li'));
        const num = (node, key) => parseFloat(node.dataset[key]) || 0;
        const boxOf = (pin) => boxes.find((box) => box.dataset.marker === pin.dataset.marker);
        let current = -1;

        pins.forEach((pin, i) => {
            pin.style.left = `clamp(14px, ${num(pin, 'x')}%, calc(100% - 14px))`;
            pin.style.top = `clamp(14px, ${num(pin, 'y')}%, calc(100% - 14px))`;
            pin.style.setProperty('--i', i);
            pin.setAttribute('aria-expanded', 'false');
        });
        boxes.forEach((box) => {
            box.style.left = `${num(box, 'x')}%`;
            box.style.top = `${num(box, 'y')}%`;
            box.style.width = `${num(box, 'w')}%`;
            box.style.height = `${num(box, 'h')}%`;
        });

        const spot = document.createElement('div');
        spot.className = 'guide-shot-spot';
        spot.setAttribute('aria-hidden', 'true');
        stage.append(spot);

        const card = document.createElement('div');
        card.className = 'guide-shot-card';
        card.hidden = true;
        card.setAttribute('role', 'group');
        card.innerHTML = `
            <div class="guide-shot-card-head">
                <span class="guide-shot-count"></span>
                <button type="button" class="guide-shot-close" aria-label="Close">${iconHtml('x-lg')}</button>
            </div>
            <div aria-live="polite">
                <p class="guide-shot-card-title"></p>
                <p class="guide-shot-card-text"></p>
            </div>
            <div class="guide-shot-card-nav">
                <button type="button" class="guide-shot-back">${iconHtml('arrow-left')} Back</button>
                <button type="button" class="guide-shot-next"></button>
            </div>`;
        frame.append(card);

        const count = card.querySelector('.guide-shot-count');
        const title = card.querySelector('.guide-shot-card-title');
        const text = card.querySelector('.guide-shot-card-text');
        const back = card.querySelector('.guide-shot-back');
        const next = card.querySelector('.guide-shot-next');

        function place(target) {
            card.style.left = '';
            card.style.top = '';
            if (getComputedStyle(card).position !== 'absolute') {
                return; // Narrow pictures show the card under the picture instead
            }

            const f = frame.getBoundingClientRect();
            const t = target.getBoundingClientRect();
            const width = card.offsetWidth;
            const height = card.offsetHeight;
            const below = f.bottom - t.bottom;
            const above = t.top - f.top;
            let top = below >= height + 14 || below >= above ? t.bottom - f.top + 12 : t.top - f.top - height - 12;

            if (inLightbox) {
                top = Math.min(Math.max(8, top), f.height - height - 8);
            }

            card.style.left = `${Math.min(Math.max(8, t.left - f.left + t.width / 2 - width / 2), f.width - width - 8)}px`;
            card.style.top = `${top}px`;
        }

        function show(i, from = 'pin') {
            const first = current < 0;
            current = i;
            const pin = pins[i];
            const box = boxOf(pin);
            const [x, y, w, h] = ['x', 'y', 'w', 'h'].map((key) => num(pin, key));

            figure.classList.add('is-touring', 'is-explored');
            pins.forEach((p, j) => {
                p.classList.toggle('is-active', j === i);
                p.setAttribute('aria-expanded', String(j === i));
            });
            boxes.forEach((b) => b.classList.toggle('is-active', b === box));
            legend.forEach((li) => li.classList.toggle('is-active', li.dataset.marker === pin.dataset.marker));

            // The spotlight jumps into place the first time, then glides between points
            spot.classList.toggle('is-jump', first);
            Object.assign(spot.style, w > 0
                ? { left: `calc(${x}% - 6px)`, top: `calc(${y}% - 6px)`, width: `calc(${w}% + 12px)`, height: `calc(${h}% + 12px)`, borderRadius: '10px' }
                : { left: `calc(${x}% - 30px)`, top: `calc(${y}% - 30px)`, width: '60px', height: '60px', borderRadius: '50%' });

            count.textContent = `${i + 1} of ${pins.length}`;
            title.textContent = pin.dataset.title || `Point ${i + 1}`;
            text.textContent = pin.dataset.text || '';
            text.hidden = !pin.dataset.text;
            back.disabled = i === 0;
            next.innerHTML = i === pins.length - 1 ? 'Done' : `Next ${iconHtml('arrow-right')}`;

            card.classList.toggle('is-jump', first);
            card.hidden = false;
            place(box || pin);
            requestAnimationFrame(() => {
                spot.classList.remove('is-jump');
                card.classList.remove('is-jump');
            });

            const motion = reduceMotion.matches ? 'auto' : 'smooth';
            if (from === 'legend') {
                (box || pin).scrollIntoView({ block: 'center', behavior: motion });
            } else {
                card.scrollIntoView({ block: 'nearest', behavior: motion });
            }
            if (from !== 'pin-pointer') {
                next.focus({ preventScroll: true });
            }
        }

        function hide(returnFocus = false) {
            if (current < 0) {
                return;
            }
            const pin = pins[current];
            current = -1;
            card.hidden = true;
            figure.classList.remove('is-touring');
            pins.forEach((p) => {
                p.classList.remove('is-active');
                p.setAttribute('aria-expanded', 'false');
            });
            boxes.forEach((b) => b.classList.remove('is-active'));
            legend.forEach((li) => li.classList.remove('is-active'));
            if (returnFocus) {
                pin.focus({ preventScroll: true });
            }
        }

        pins.forEach((pin, i) => pin.addEventListener('click', (event) => {
            event.stopPropagation();
            if (current === i) {
                hide();
            } else {
                show(i, event.detail ? 'pin-pointer' : 'pin');
            }
        }));
        figure.querySelector('[data-guide-tour]')?.addEventListener('click', () => show(0));
        figure.querySelectorAll('.guide-shot-legend button[data-marker]').forEach((button) => {
            button.addEventListener('click', () => show(pins.findIndex((pin) => pin.dataset.marker === button.dataset.marker), 'legend'));
        });
        back.addEventListener('click', () => current > 0 && show(current - 1));
        next.addEventListener('click', () => (current < pins.length - 1 ? show(current + 1) : hide(true)));
        card.querySelector('.guide-shot-close').addEventListener('click', () => hide(true));

        // While a point is open, a tap on the picture closes it instead of opening the picture larger
        stage.addEventListener('click', (event) => {
            if (current >= 0 && !event.target.closest('.guide-shot-pin')) {
                event.preventDefault();
                event.stopPropagation();
                hide();
            }
        }, true);

        figure.addEventListener('keydown', (event) => {
            if (current < 0) {
                return;
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                hide(true);
            } else if (event.key === 'ArrowRight' && current < pins.length - 1) {
                show(current + 1);
            } else if (event.key === 'ArrowLeft' && current > 0) {
                show(current - 1);
            }
        });

        document.addEventListener('click', (event) => {
            if (current >= 0 && !figure.contains(event.target)) {
                hide();
            }
        }, { signal });

        if ('ResizeObserver' in window) {
            const resized = new ResizeObserver(() => current >= 0 && place(boxOf(pins[current]) || pins[current]));
            resized.observe(frame);
            signal?.addEventListener('abort', () => resized.disconnect());
        }

        figure.classList.add('is-ready');

        // Points appear one by one the first time the picture comes into view
        if (inLightbox || reduceMotion.matches || !('IntersectionObserver' in window)) {
            figure.classList.add('is-shown');
        } else {
            const seen = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    figure.classList.add('is-shown');
                    seen.disconnect();
                }
            }, { threshold: 0.35 });
            seen.observe(stage);
        }
    }

    guide.querySelectorAll('[data-guide-shot]').forEach((figure) => setupShot(figure));

    // Pictures open larger in a lightbox; pictures with points stay explorable there
    const lightbox = document.getElementById('guideLightbox');

    if (lightbox?.showModal) {
        const body = lightbox.appendChild(document.createElement('div'));
        body.className = 'guide-lightbox-body';
        const caption = lightbox.querySelector('[data-guide-lightbox-title]');

        guide.addEventListener('click', (event) => {
            const zoom = event.target.closest('[data-guide-zoom]');
            if (!zoom) {
                return;
            }

            const shot = zoom.closest('[data-guide-shot]');

            if (shot) {
                const copy = shot.querySelector('.guide-shot-frame').cloneNode(true);
                copy.querySelector('.guide-zoom').replaceWith(copy.querySelector('.guide-zoom img'));
                copy.querySelectorAll('.guide-shot-card, .guide-shot-spot').forEach((node) => node.remove());
                copy.querySelectorAll('.is-active').forEach((node) => node.classList.remove('is-active'));
                const holder = document.createElement('div');
                holder.className = 'guide-shot';
                holder.append(copy);
                body.replaceChildren(holder);
                const done = new AbortController();
                lightbox.addEventListener('close', () => done.abort(), { once: true });
                setupShot(holder, true, done.signal);
            } else {
                const image = document.createElement('img');
                image.src = zoom.dataset.guideZoom;
                image.alt = zoom.dataset.guideZoomAlt || '';
                body.replaceChildren(image);
            }

            caption.textContent = zoom.dataset.guideZoomAlt || 'Picture';
            lightbox.showModal();
        });

        lightbox.addEventListener('click', (event) => {
            if (event.target === lightbox || event.target.closest('[data-guide-lightbox-close]')) {
                lightbox.close();
            }
        });
    }

    // Highlight the section being read in "On this page"
    const links = Array.from(guide.querySelectorAll('[data-guide-outline]'));
    const sections = links
        .map((link) => document.getElementById(decodeURIComponent(link.hash.slice(1))))
        .filter(Boolean);

    if (sections.length && 'IntersectionObserver' in window) {
        const visible = new Set();

        const mark = () => {
            const current = sections.find((section) => visible.has(section)) || null;
            links.forEach((link) => link.classList.toggle('is-active', current !== null && link.hash === '#' + current.id));
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => (entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target)));
            mark();
        }, { rootMargin: '-80px 0px -55% 0px' });

        sections.forEach((section) => observer.observe(section));
    }
})();

fitLayout(document.querySelector('.guide-root'));
