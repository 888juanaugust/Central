/*
 * The public site's one script: the folded menu, the hanging rows, the shipping
 * label, the floating sticker and the cookie notice. Bundled by Vite and loaded from this origin; the
 * site's content policy allows no inline script or style, so the only style
 * written here is a custom property set through the CSSOM. Everything degrades:
 * without this file the menu still opens, a row scrolls under the finger, the
 * label's button opens the chat without a message.
 */
document.documentElement.classList.add('js');

const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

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

/*
 * A hanging row: sheets of paper in a row that scrolls sideways, each hanging from a piece
 * of tape. The row moves one sheet every three seconds and goes back to the first after the
 * last; it holds while somebody is busy with it. While it slides, each sheet turns about
 * its tape: a damped spring pulled by the row's speed, so the sheet trails behind, swings
 * past its rest and settles. The sheet turns inside a slot that keeps its place, so the
 * row's width and where a sheet snaps never change.
 */
const EVERY = 3000;
const AFTER_TOUCH = 2500;
// The sway: how far the row's speed pulls a sheet (degrees for each pixel a second), and the angle
// no sheet turns past, however hard the row is thrown.
const PULL = 0.0056;
const SWAY = 9;
// The room an arrow stands in at the window's edge (the row is cleared there on a wide window, see
// site.css): a sheet that reaches into it does not count as showing whole.
const GUTTER = 72;

function hang(wrap) {
    const shelf = wrap.querySelector('[data-shelf]');
    const slots = Array.from(shelf.querySelectorAll('.site-slot'));
    const foot = wrap.nextElementSibling?.matches('[data-shelf-foot]') ? wrap.nextElementSibling : null;
    if (slots.length < 2 || !foot) return;

    const count = foot.querySelector('[data-shelf-count]');
    const live = foot.querySelector('[data-shelf-live]');
    const toggle = foot.querySelector('[data-shelf-toggle]');
    const word = foot.querySelector('[data-shelf-toggle-text]');
    const step = () => slots[1].getBoundingClientRect().left - slots[0].getBoundingClientRect().left;
    const end = () => shelf.scrollWidth - shelf.clientWidth;
    let showing = 1;

    // What holds the row: the visitor's own switch, the pointer, the keyboard, a finger, being out of sight.
    const holds = { on: !lessMotion.matches, hover: false, keys: false, touch: false, seen: false };
    const playing = () => holds.on && !holds.hover && !holds.keys && !holds.touch && holds.seen && !document.hidden && !('fits' in wrap.dataset);
    let timer = 0;
    let finger = 0;

    function move(direction) {
        const at = shelf.scrollLeft;
        const last = end();
        const width = step();
        // Within a quarter of a sheet of an end the row is at that end: where it snaps and where it stops can differ by a few pixels.
        const near = Math.max(2, Math.min(width / 4, last / 2));
        let to = at + direction * width;
        if (direction > 0 && at >= last - near) to = 0;
        else if (direction < 0 && at <= near) to = last;
        shelf.scrollTo({ left: Math.max(0, Math.min(last, to)), behavior: lessMotion.matches ? 'instant' : 'smooth' });
    }

    /** Start the three seconds again, or stop counting while the row is held. */
    function wind() {
        window.clearInterval(timer);
        const on = playing();
        wrap.dataset.auto = on ? 'on' : 'off';
        if (on) timer = window.setInterval(() => move(1), EVERY);
    }

    /** The counter says which sheets show ("2–4"). */
    function sync() {
        const first = Math.min(slots.length, Math.round(shelf.scrollLeft / step()) + 1);
        const last = Math.min(slots.length, first + showing - 1);
        const text = last > first ? `${first}–${last}` : `${first}`;
        if (count.textContent !== text) count.textContent = text;
    }

    /** How many whole sheets the row holds between its edges; the arrows and the foot go when every sheet fits. */
    function measure() {
        const style = getComputedStyle(shelf);
        // On a window wider than the page's column the row runs on to the window's edge, less the arrow's room.
        const room = shelf.clientWidth - parseFloat(style.paddingLeft) - Math.min(parseFloat(style.paddingRight), GUTTER);
        // The last sheet's foot may not swing past the row's end: that would lengthen the row while it turns.
        const lastLeaf = springs[springs.length - 1];
        lastLeaf.reach = Math.min(SWAY, Math.asin(Math.min(1, Math.max(0, parseFloat(style.paddingRight) - 8) / lastLeaf.leaf.offsetHeight)) * 180 / Math.PI);
        const sheet = slots[0].getBoundingClientRect().width;
        showing = Math.max(1, Math.floor((room + step() - sheet + 2) / step()));
        const fits = end() <= 1;
        if (fits !== 'fits' in wrap.dataset) {
            wrap.toggleAttribute('data-fits', fits);
            wind();
        }
        sync();
    }

    function label() {
        toggle.dataset.state = holds.on ? 'playing' : 'paused';
        toggle.setAttribute('aria-label', holds.on ? toggle.dataset.labelPause : toggle.dataset.labelPlay);
        word.textContent = holds.on ? toggle.dataset.textPause : toggle.dataset.textPlay;
        // The count is read out only while the row is paused: a row that moves by itself would talk every three seconds.
        live.setAttribute('aria-live', holds.on ? 'off' : 'polite');
    }

    wrap.querySelector('[data-prev]')?.addEventListener('click', () => { move(-1); wind(); });
    wrap.querySelector('[data-next]')?.addEventListener('click', () => { move(1); wind(); });
    toggle.addEventListener('click', () => { holds.on = !holds.on; label(); wind(); });
    shelf.addEventListener('keydown', (event) => {
        if (event.target !== shelf || (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')) return;
        event.preventDefault();
        move(event.key === 'ArrowRight' ? 1 : -1);
    });
    wrap.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') { holds.hover = true; wind(); } });
    wrap.addEventListener('pointerleave', () => { holds.hover = false; wind(); });
    wrap.addEventListener('focusin', () => { holds.keys = wrap.querySelector(':focus-visible') !== null; wind(); });
    wrap.addEventListener('focusout', () => { holds.keys = false; wind(); });
    shelf.addEventListener('touchstart', () => { window.clearTimeout(finger); holds.touch = true; wind(); }, { passive: true });
    shelf.addEventListener('touchend', () => {
        window.clearTimeout(finger);
        finger = window.setTimeout(() => { holds.touch = false; wind(); }, AFTER_TOUCH);
    }, { passive: true });
    document.addEventListener('visibilitychange', wind);
    lessMotion.addEventListener('change', () => { if (lessMotion.matches) { holds.on = false; label(); wind(); } });
    new IntersectionObserver(([entry]) => { holds.seen = entry.isIntersecting; wind(); }, { threshold: 0.35 }).observe(wrap);
    new ResizeObserver(measure).observe(shelf);

    // The sway. One loop for the whole row, running only while something still moves.
    const springs = slots.map((slot, i) => ({
        leaf: slot.querySelector('.site-leaf'),
        angle: 0,
        speed: 0,
        stiffness: 44 + ((i * 7) % 5) * 4,
        damping: 4.4 + (i % 3) * 0.4,
        gain: 0.86 + ((i * 3) % 4) * 0.09,
        // How far it may turn the way that carries its foot towards the row's end (see measure()).
        reach: SWAY,
    }));
    let frame = 0;
    let lastLeft = shelf.scrollLeft;
    let lastTime = 0;
    let velocity = 0;
    function swing(now) {
        const dt = Math.min(0.034, Math.max(0.004, (now - lastTime) / 1000));
        lastTime = now;
        const left = shelf.scrollLeft;
        velocity += ((left - lastLeft) / dt - velocity) * 0.3;
        lastLeft = left;
        const pull = Math.max(-SWAY, Math.min(SWAY, -velocity * PULL));
        let alive = Math.abs(velocity) > 3;
        for (const spring of springs) {
            spring.speed += (-spring.stiffness * (spring.angle - pull * spring.gain) - spring.damping * spring.speed) * dt;
            spring.angle += spring.speed * dt;
            if (spring.angle > SWAY || spring.angle < -spring.reach) {
                spring.angle = Math.max(-spring.reach, Math.min(SWAY, spring.angle));
                if (spring.speed * spring.angle > 0) spring.speed = 0;
            }
            if (Math.abs(spring.angle) > 0.03 || Math.abs(spring.speed) > 0.25) alive = true;
            spring.leaf.style.setProperty('--sway', `${spring.angle.toFixed(3)}deg`);
        }
        if (alive) {
            frame = requestAnimationFrame(swing);

            return;
        }
        frame = 0;
        velocity = 0;
        for (const spring of springs) {
            spring.angle = 0;
            spring.speed = 0;
            spring.leaf.style.removeProperty('--sway');
        }
        delete wrap.dataset.swaying;
    }
    shelf.addEventListener('scroll', () => {
        requestAnimationFrame(sync);
        if (lessMotion.matches || frame) return;
        wrap.dataset.swaying = '';
        lastLeft = shelf.scrollLeft;
        lastTime = performance.now() - 16;
        frame = requestAnimationFrame(swing);
    }, { passive: true });

    label();
    measure();
    wind();
}
document.querySelectorAll('[data-shelf-wrap]').forEach(hang);

/*
 * The shipping label. Its button is a link to the company's WhatsApp chat; what the visitor
 * typed and chose is written into that link as the message: the greeting, then one line for
 * each part that was filled in, captioned as on the label. Nothing is sent to or kept by the
 * site, and nothing typed is ever put into the page as markup.
 */
const slip = document.querySelector('[data-label]');
const send = slip?.querySelector('[data-label-send]');
if (slip && send) {
    // Half of a character pair (a paste gone wrong) cannot be put in an address: it becomes the replacement mark.
    const whole = (text) => (typeof text.toWellFormed === 'function'
        ? text.toWellFormed()
        : Array.from(text, (sign) => (sign.length === 1 && sign >= '\uD800' && sign <= '\uDFFF' ? '\uFFFD' : sign)).join(''));
    const write = () => {
        const lines = [slip.dataset.greeting];
        for (const part of slip.querySelectorAll('[data-line]')) {
            const value = part.matches('input')
                ? part.value.replace(/\s+/g, ' ').trim()
                : Array.from(part.querySelectorAll('input:checked'), (input) => input.value).join(', ');
            if (value) lines.push(`${part.dataset.line}: ${value}`);
        }
        send.href = `${slip.dataset.wa}?text=${encodeURIComponent(whole(lines.join('\n')))}`;
    };
    slip.addEventListener('input', write);
    slip.addEventListener('change', write);
    // A page brought back from history comes with its fields as they were left.
    window.addEventListener('pageshow', write);
    write();
}

// The floating WhatsApp sticker steps aside while the label, which has the same action, is in view.
const sticker = document.querySelector('.site-whatsapp');
if (sticker && send) {
    new IntersectionObserver(([entry]) => sticker.toggleAttribute('data-aside', entry.isIntersecting), { threshold: 0.2 }).observe(slip);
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
            if (lessMotion.matches) { close(); } else { notice.addEventListener('transitionend', close, { once: true }); window.setTimeout(close, 400); }
        });
    }
}
