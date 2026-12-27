/*
 * The public site's one script: the folded menu, the promo carousel and the
 * scroll-in reveal. Bundled by Vite and loaded from this origin; the site's
 * content policy allows no inline script. Everything degrades: without this
 * file the menu is still reachable through the links, the first slide shows,
 * every section is visible.
 */
document.documentElement.classList.add('js');

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// The folded menu is a details element: it opens without this file. Here it is named by its state and closed by Escape or a click outside.
const menu = document.querySelector('[data-site-menu]');
if (menu) {
    const summary = menu.querySelector('summary');
    menu.addEventListener('toggle', () => summary.setAttribute('aria-label', menu.open ? summary.dataset.labelClose : summary.dataset.labelOpen));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            summary.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
}

// Scroll-in reveal: settle each section once a fifth of it is in view.
const targets = document.querySelectorAll('[data-reveal]');
if (reduceMotion || !('IntersectionObserver' in window)) {
    targets.forEach((el) => el.classList.add('is-in'));
} else {
    const io = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-in');
                io.unobserve(entry.target);
            }
        }
    }, { threshold: 0.2 });
    targets.forEach((el) => io.observe(el));
}

// Carousel, promos or categories: rotates the slides, pauses on hover and focus, stops under reduced motion.
for (const carousel of document.querySelectorAll('[data-carousel]')) {
    const slides = Array.from(carousel.querySelectorAll('[data-slide]'));
    const dots = Array.from(carousel.querySelectorAll('[data-dot]'));
    if (slides.length < 2) continue;
    let current = 0;
    let timer = null;
    const show = (index) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            slide.classList.toggle('is-active', i === current);
            slide.setAttribute('aria-hidden', String(i !== current));
        });
        dots.forEach((dot, i) => dot.setAttribute('aria-current', i === current ? 'true' : 'false'));
    };
    const start = () => { if (!reduceMotion) { stop(); timer = window.setInterval(() => show(current + 1), 6000); } };
    const stop = () => { if (timer) { window.clearInterval(timer); timer = null; } };
    carousel.querySelector('[data-prev]')?.addEventListener('click', () => { show(current - 1); start(); });
    carousel.querySelector('[data-next]')?.addEventListener('click', () => { show(current + 1); start(); });
    dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); start(); }));
    carousel.addEventListener('mouseenter', stop);
    carousel.addEventListener('mouseleave', start);
    carousel.addEventListener('focusin', stop);
    carousel.addEventListener('focusout', start);
    show(0);
    start();
}

// Cookie notice: said once. The acknowledgement lives in local storage (never a cookie, which
// would itself need naming); storage blocked means the notice shows and closes for this page.
const notice = document.querySelector('[data-site-notice]');
if (notice) {
    let seen = false;
    try { seen = window.localStorage.getItem('site-notice') === '1'; } catch { /* storage blocked */ }
    if (!seen) {
        notice.hidden = false;
        document.body.classList.add('has-notice');
        requestAnimationFrame(() => requestAnimationFrame(() => notice.classList.add('is-in')));
        notice.querySelector('[data-site-notice-close]')?.addEventListener('click', () => {
            try { window.localStorage.setItem('site-notice', '1'); } catch { /* storage blocked */ }
            document.body.classList.remove('has-notice');
            notice.classList.remove('is-in');
            const close = () => { notice.hidden = true; };
            if (reduceMotion) { close(); } else { notice.addEventListener('transitionend', close, { once: true }); window.setTimeout(close, 400); }
        });
    }
}
