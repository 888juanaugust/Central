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
 * A hanging row: sheets of paper in a row that scrolls sideways, each taped to the board at
 * the middle of its top edge. The row moves one sheet every three seconds and goes back to
 * the first after the last; it holds while somebody is busy with it.
 *
 * When the row moves, the wind takes the sheets, as it takes paper that hangs from one piece
 * of tape: a sheet swings about the tape, trailing behind the row; its foot lifts off the
 * board and flutters; one side comes up more than the other; then it falls back, slaps the
 * board once or twice and rests. The wind is the row's own speed, and at the least one gust
 * for every step the row is sent, so a browser that jumps where others slide blows the
 * sheets all the same. The gust runs along the row, a sheet at a time, from the side the row
 * moves towards. A sheet moves inside a slot that keeps its place and holds what spills out
 * of it (contain: layout), so the row's size and where a sheet snaps never change.
 */
const EVERY = 3000;
const AFTER_TOUCH = 2500;
// The wind: the speed of the row, in sheets a second, that blows as hard as the gust of one step; no wind is
// taken for more than GALE gusts; and the gust reaches the next sheet WAVE seconds after the one before it.
const GUST = 7;
const GALE = 1.2;
const WAVE = 0.07;
// What one full gust does to a sheet, in degrees: the swing about the tape, the foot's lift off the board,
// the twist that brings one side up, and the lean of the foot behind the top.
const SWING = 6;
const LIFT = 11;
const TWIST = 6;
const LEAN = 2.5;
// What no sheet passes, however hard the row is thrown.
const SWAY = 9;
const LIFT_MOST = 24;
const TWIST_MOST = 10;
const LEAN_MOST = 5;
// Only where a slot holds what spills out of it can a sheet move without lengthening the row.
const HELD = typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('contain', 'layout');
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
    let stride = 1;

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
        to = Math.max(0, Math.min(last, to));
        shelf.scrollTo({ left: to, behavior: lessMotion.matches ? 'instant' : 'smooth' });
        // The row goes, and takes the air with it: one gust, the way the row goes.
        if (Math.abs(to - at) > 1) blow(Math.sign(to - at));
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
        const sheet = slots[0].getBoundingClientRect().width;
        stride = Math.max(1, step());
        showing = Math.max(1, Math.floor((room + stride - sheet + 2) / stride));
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

    // The wind. One loop for the whole row, running only while something still moves.
    const sheets = slots.map((slot, i) => ({
        slot,
        leaf: slot.querySelector('.site-leaf'),
        // The gust on its way to this sheet: when it arrives (seconds) and which way it blows.
        gustAt: -Infinity,
        gustWay: 0,
        // The wind as this sheet feels it, and the air still stirring around it once the gust has passed.
        felt: 0,
        air: 0,
        swing: 0, swingSpeed: 0,
        lift: 0, liftSpeed: 0,
        twist: 0, twistSpeed: 0,
        lean: 0, leanSpeed: 0,
        // No two sheets are the same paper: each swings, catches the wind and flutters a little differently.
        stiffness: 44 + ((i * 7) % 5) * 4,
        damping: 5.2 + (i % 3) * 0.4,
        gain: 0.86 + ((i * 3) % 4) * 0.09,
        beat: 15 + ((i * 5) % 7) * 1.1,
        phase: i * 1.7,
    }));
    const within = (value, most) => Math.max(-most, Math.min(most, value));
    /** One step of a damped spring towards where the wind would have it; answers the new place and speed. */
    const pulled = (place, speed, to, stiffness, damping, dt) => {
        const faster = speed + (-stiffness * (place - to) - damping * speed) * dt;

        return [place + faster * dt, faster];
    };
    /** How hard a gust blows, so many seconds after it arrived: it rises fast, holds a moment and dies away. */
    const gust = (since) => (since <= 0 ? 0 : since < 0.06 ? since / 0.06 : since < 0.22 ? 1 : Math.exp(-(since - 0.22) / 0.11));
    let frame = 0;
    let lastLeft = shelf.scrollLeft;
    let lastTime = 0;
    let velocity = 0;

    /** The sheets, a moment later: every sheet answers the wind that reaches it. Says whether any still moves. */
    function pass(steady, clock, dt) {
        let alive = false;
        for (const sheet of sheets) {
            // The wind is the row's speed, or the gust of the step it was sent, whichever blows harder.
            const puff = sheet.gustWay * gust(clock - sheet.gustAt);
            sheet.felt += ((Math.abs(puff) > Math.abs(steady) ? puff : steady) - sheet.felt) * (1 - Math.exp(-dt / 0.025));
            const force = Math.abs(sheet.felt);
            sheet.air += (force - sheet.air) * (1 - Math.exp(-dt / (force > sheet.air ? 0.05 : 0.45)));
            if (sheet.air < 0.02 && force < 0.02) sheet.air = 0;
            // Stirring air does not push evenly: the foot comes up in beats.
            const beats = 1 + 0.5 * Math.sin(clock * sheet.beat + sheet.phase) + 0.3 * Math.sin(clock * sheet.beat * 1.73 + sheet.phase * 2.1);

            // About the tape: the foot trails behind the row, swings past its rest and settles.
            [sheet.swing, sheet.swingSpeed] = pulled(sheet.swing, sheet.swingSpeed, -sheet.felt * SWING * sheet.gain, sheet.stiffness, sheet.damping, dt);
            if (Math.abs(sheet.swing) > SWAY) {
                sheet.swing = within(sheet.swing, SWAY);
                if (sheet.swingSpeed * sheet.swing > 0) sheet.swingSpeed = 0;
            }
            // Off the board: the wind gets under the sheet and lifts its foot. When it drops, the paper slaps the
            // board, comes up a little once more and lies still; with the air gone it settles quickly.
            [sheet.lift, sheet.liftSpeed] = pulled(sheet.lift, sheet.liftSpeed, sheet.air * LIFT * sheet.gain * beats, 150, 4.5 + 10 * (1 - Math.min(1, sheet.air / 0.15)), dt);
            if (sheet.lift < 0) {
                sheet.lift = 0;
                sheet.liftSpeed = sheet.liftSpeed < -14 ? -sheet.liftSpeed * 0.3 : 0;
            } else if (sheet.lift > LIFT_MOST) {
                sheet.lift = LIFT_MOST;
                if (sheet.liftSpeed > 0) sheet.liftSpeed = 0;
            }
            // The side the wind comes from lifts first, and the foot leans behind the top.
            [sheet.twist, sheet.twistSpeed] = pulled(sheet.twist, sheet.twistSpeed, sheet.felt * TWIST * (0.6 + 0.6 * Math.sin(clock * sheet.beat * 0.8 + sheet.phase)), 120, 6, dt);
            sheet.twist = within(sheet.twist, TWIST_MOST);
            [sheet.lean, sheet.leanSpeed] = pulled(sheet.lean, sheet.leanSpeed, sheet.felt * LEAN, 90, 7, dt);
            sheet.lean = within(sheet.lean, LEAN_MOST);

            if (clock < sheet.gustAt + 0.22 || sheet.air > 0 || sheet.lift > 0.05 || Math.abs(sheet.liftSpeed) > 0.4
                || Math.abs(sheet.swing) > 0.03 || Math.abs(sheet.swingSpeed) > 0.25
                || Math.abs(sheet.twist) > 0.05 || Math.abs(sheet.twistSpeed) > 0.4
                || Math.abs(sheet.lean) > 0.03 || Math.abs(sheet.leanSpeed) > 0.3) alive = true;
        }

        return alive;
    }
    function flap(now) {
        // The time since the last picture, however long the browser took over it: a slow one shows fewer pictures,
        // not slower paper. After a long stall the sheets go on from where they were, a little later.
        const since = Math.max(0.004, (now - lastTime) / 1000);
        const elapsed = Math.min(0.12, since);
        lastTime = now;
        const left = shelf.scrollLeft;
        velocity += ((left - lastLeft) / since - velocity) * Math.min(1, since / 0.05);
        lastLeft = left;
        const steady = within(velocity / (stride * GUST), GALE);
        let alive = Math.abs(velocity) > 3;
        // In steps of a hundredth of a second, so the springs keep time and never run away.
        for (let done = 0; done < elapsed - 0.0005;) {
            const dt = Math.min(0.01, elapsed - done);
            done += dt;
            alive = pass(steady, now / 1000 - elapsed + done, dt) || alive;
        }
        for (const sheet of sheets) {
            sheet.leaf.style.setProperty('--sway', `${sheet.swing.toFixed(3)}deg`);
            sheet.leaf.style.setProperty('--flap', `${sheet.lift.toFixed(3)}deg`);
            sheet.leaf.style.setProperty('--twist', `${sheet.twist.toFixed(3)}deg`);
            sheet.leaf.style.setProperty('--lean', `${sheet.lean.toFixed(3)}deg`);
            // How far off the board the sheet is, for the shadow it throws there.
            sheet.slot.style.setProperty('--air', (sheet.lift / LIFT_MOST).toFixed(3));
        }
        if (alive) {
            frame = requestAnimationFrame(flap);

            return;
        }
        frame = 0;
        velocity = 0;
        for (const sheet of sheets) {
            sheet.felt = sheet.air = sheet.swing = sheet.swingSpeed = sheet.lift = sheet.liftSpeed = sheet.twist = sheet.twistSpeed = sheet.lean = sheet.leanSpeed = 0;
            for (const name of ['--sway', '--flap', '--twist', '--lean']) sheet.leaf.style.removeProperty(name);
            sheet.slot.style.removeProperty('--air');
        }
        delete wrap.dataset.swaying;
    }
    /** Let the sheets move, if they may and do not already. */
    function rouse() {
        if (lessMotion.matches || !HELD || frame) return;
        wrap.dataset.swaying = '';
        lastLeft = shelf.scrollLeft;
        lastTime = performance.now() - 16;
        frame = requestAnimationFrame(flap);
    }
    /** One gust along the row, the way the row goes (1 towards the next sheet, -1 back): it meets first the sheet in view on the side the row moves towards. */
    function blow(way) {
        if (lessMotion.matches || !HELD) return;
        const now = performance.now() / 1000;
        const lead = shelf.scrollLeft / stride;
        for (const [i, sheet] of sheets.entries()) {
            sheet.gustWay = way;
            sheet.gustAt = now + WAVE * Math.max(0, Math.min(showing, way > 0 ? i - lead : lead + showing - 1 - i));
        }
        rouse();
    }
    shelf.addEventListener('scroll', () => {
        requestAnimationFrame(sync);
        rouse();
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
