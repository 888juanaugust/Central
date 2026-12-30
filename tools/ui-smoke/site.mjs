#!/usr/bin/env node
/**
 * Drives the public home in Chromium and fails when the hanging row or the
 * shipping label breaks: no page scrolls sideways at any width in either
 * language (nor in dark, nor where scrollbars take room) and no arrow covers a
 * sheet's words, the label's City field has room at every width, the folded
 * menu shows the keyboard's ring, the floating
 * WhatsApp sticker steps aside for the label, the row moves a sheet at a
 * time by itself and holds under the pointer, the button under it pauses and
 * resumes it, the arrows wrap around, the sheets sway and come to rest without
 * changing the row's width, nothing moves for somebody who asked for less
 * motion, and the label writes what was typed and chosen into the WhatsApp
 * link, encoded. It only opens pages and types into the label: nothing is
 * sent. Screenshots land in storage/app/smoke/site-*.png.
 *
 *   npm run build && php artisan serve --port 8000 &
 *   npm run smoke:site
 *
 * The label's checks need a WhatsApp number on the site (Website → Contact).
 */
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const base = process.env.APP_URL_SMOKE ?? process.env.APP_URL ?? 'http://127.0.0.1:8000';
const out = path.join(root, 'storage/app/smoke');
await fs.mkdir(out, { recursive: true });

const executablePath = await fs.access('/opt/pw-browsers/chromium').then(() => '/opt/pw-browsers/chromium', () => undefined);
const browser = await chromium.launch({ headless: true, executablePath });

let failures = 0;
function check(condition, message) {
    console.log(`${condition ? 'ok  ' : 'fail'} ${message}`);
    if (!condition) failures++;
}
const errors = [];
/** A window on the home, in one language, with what the console complained about collected. */
async function home({ width = 1440, height = 900, language = 'id', reducedMotion = 'no-preference', colorScheme = 'light', from = browser, at = '/', forcedColors = 'none', script = true, first = null } = {}) {
    const context = await from.newContext({ viewport: { width, height }, reducedMotion, colorScheme, forcedColors, javaScriptEnabled: script });
    const page = await context.newPage();
    if (first) await page.addInitScript(first);
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
    if (language !== 'id') await page.goto(`${base}/bahasa/${language}`, { waitUntil: 'load' });
    await page.goto(`${base}${at}`, { waitUntil: 'networkidle' });
    if (script) await page.evaluate(() => document.fonts.ready);

    return { context, page };
}
/** How far two colours stand apart (WCAG contrast), from what the browser computed ("rgb(…)"). */
function contrast(one, other) {
    const light = (colour) => {
        const [r, g, b] = colour.match(/[\d.]+/g).slice(0, 3).map((part) => {
            const share = Number(part) / 255;

            return share <= 0.03928 ? share / 12.92 : ((share + 0.055) / 1.055) ** 2.4;
        });

        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const [high, low] = [light(one), light(other)].sort((a, b) => b - a);

    return (high + 0.05) / (low + 0.05);
}
const ROW = '[data-shelf-wrap]:has([data-sheet="group"])';
/** The row of groups: where it stands, how far a sheet is, what the page says about it. */
const row = (page) => page.evaluate((selector) => {
    const wrap = document.querySelector(selector);
    const shelf = wrap.querySelector('[data-shelf]');
    const slots = [...shelf.querySelectorAll('.site-slot')];
    const foot = wrap.nextElementSibling;

    return {
        left: Math.round(shelf.scrollLeft),
        end: shelf.scrollWidth - shelf.clientWidth,
        width: shelf.scrollWidth,
        height: shelf.scrollHeight,
        step: slots[1].offsetLeft - slots[0].offsetLeft,
        auto: wrap.dataset.auto,
        swaying: 'swaying' in wrap.dataset,
        sway: slots.map((slot) => parseFloat(slot.querySelector('.site-leaf').style.getPropertyValue('--sway')) || 0),
        lift: slots.map((slot) => parseFloat(slot.querySelector('.site-leaf').style.getPropertyValue('--flap')) || 0),
        count: foot?.querySelector('[data-shelf-count]')?.textContent.trim(),
        live: foot?.querySelector('[data-shelf-live]')?.getAttribute('aria-live'),
        state: foot?.querySelector('[data-shelf-toggle]')?.dataset.state,
        name: foot?.querySelector('[data-shelf-toggle]')?.getAttribute('aria-label'),
        word: foot?.querySelector('[data-shelf-toggle-text]')?.textContent.trim(),
    };
}, ROW);
/** Bring the row on screen, and give the page a moment to notice that it is. */
const intoView = async (page) => {
    await page.locator(ROW).evaluate((wrap) => wrap.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.waitForTimeout(300);
};
/** Wait until the row says something, or the time is up; answers the row as it then is. */
async function until(page, test, timeout = 6500) {
    const started = Date.now();
    let at = await row(page);
    while (!test(at) && Date.now() - started < timeout) {
        await page.waitForTimeout(100);
        at = await row(page);
    }

    return at;
}
/**
 * Press an arrow and watch every sheet, frame by frame, in the page: how far the sheets swing and lift, how often
 * the foot of the liveliest comes up, when each sheet in view first leaves the board, the shadow under it, and
 * whether the row changed size meanwhile.
 */
const blow = async ({ selector, press, time }) => {
    const wrap = document.querySelector(selector);
    const shelf = wrap.querySelector('[data-shelf]');
    const slots = [...shelf.querySelectorAll('.site-slot')];
    const leaves = slots.map((slot) => slot.querySelector('.site-leaf'));
    const of = (leaf, name) => parseFloat(leaf.style.getPropertyValue(name)) || 0;
    const shadow = (slot) => (getComputedStyle(slot, '::before').content === 'none' ? 0 : parseFloat(getComputedStyle(slot, '::before').opacity) || 0);
    const frame = () => new Promise(requestAnimationFrame);
    const size = { width: shelf.scrollWidth, height: shelf.scrollHeight };
    const from = shelf.scrollLeft;
    const box = shelf.getBoundingClientRect();
    const seen = slots.map((slot) => { const at = slot.getBoundingClientRect(); return at.left >= box.left - 1 && at.right <= box.right + 1; });
    const out = { swing: 0, lift: 0, low: 0, peaks: 0, met: [], shadow: 0, shadowAtRest: shadow(slots[0]), stretched: false, moved: false };
    const series = leaves.map(() => []);
    const first = leaves.map(() => null);
    wrap.querySelector(press).click();
    const started = performance.now();
    while (performance.now() - started < time) {
        await frame();
        const now = performance.now() - started;
        out.stretched ||= shelf.scrollWidth !== size.width || shelf.scrollHeight !== size.height;
        out.moved ||= Math.abs(shelf.scrollLeft - from) > 2;
        leaves.forEach((leaf, i) => {
            const lift = of(leaf, '--flap');
            series[i].push(lift);
            out.swing = Math.max(out.swing, Math.abs(of(leaf, '--sway')));
            out.lift = Math.max(out.lift, lift);
            out.low = Math.min(out.low, lift);
            if (first[i] === null && lift > 2) first[i] = Math.round(now);
            out.shadow = Math.max(out.shadow, shadow(slots[i]));
        });
    }
    // The liveliest sheet: how many times its foot rose and fell again by more than a degree.
    const lively = series.reduce((best, one) => (Math.max(...one) > Math.max(...best) ? one : best), series[0]);
    let turn = 0;
    let rising = true;
    for (const lift of lively) {
        if (rising && lift < turn - 1) { out.peaks++; rising = false; turn = lift; } else if (!rising && lift > turn + 1) { rising = true; turn = lift; } else if (rising ? lift > turn : lift < turn) turn = lift;
    }
    // The sheets that were whole in view, in the order the gust meets them: from the side the row moves towards.
    const way = Math.sign(shelf.scrollLeft - from) || (press.includes('prev') ? -1 : 1);
    const inView = first.map((at, i) => ({ at, i })).filter((one) => seen[one.i] && one.at !== null);
    out.met = (way > 0 ? inView : inView.reverse()).map((one) => one.at);

    return out;
};
const still = async (page, time = 4200) => {
    const before = await row(page);
    await page.waitForTimeout(time);
    const after = await row(page);

    return { before, after, moved: Math.abs(after.left - before.left) > 2 };
};

try {
    // 1. No sideways scroll, and no arrow over a sheet's words or drawing.
    for (const language of ['id', 'en']) {
        for (const width of [320, 360, 390, 820, 900, 1024, 1100, 1280, 1440, 1920, 2300]) {
            const { context, page } = await home({ width, language });
            const sideways = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            const city = await page.evaluate(() => document.querySelector('#label-city')?.clientWidth ?? null);
            if (city !== null) check(city >= 160, `the label's City field has room to type in at ${width}px in ${language} (${city}px)`);
            // Who the carton is addressed to: two kinds of buyer, on the first carton's flap and each on a slip of its own.
            const to = await page.evaluate(() => {
                const ink = (part) => {
                    const range = document.createRange();
                    range.selectNodeContents(part);

                    return range.getBoundingClientRect();
                };
                const head = document.querySelector('.site-serve__head').getBoundingClientRect();
                const face = document.querySelector('.site-flap').parentElement;

                return {
                    wide: document.documentElement.clientWidth,
                    edge: Math.round(face.getBoundingClientRect().right - parseFloat(getComputedStyle(face).paddingRight)),
                    flap: [...document.querySelectorAll('.site-flap p span')].map((line) => Math.round(ink(line).right)),
                    head: { right: Math.round(head.right), bottom: Math.round(head.bottom) },
                    slips: [...document.querySelectorAll('[aria-labelledby="serves-h"] .site-addr')].map((slip) => {
                        const box = slip.getBoundingClientRect();

                        return {
                            left: Math.round(box.left), right: Math.round(box.right), top: Math.round(box.top), bottom: Math.round(box.bottom),
                            title: parseFloat(getComputedStyle(slip.querySelector('h3')).fontSize), text: parseFloat(getComputedStyle(slip.querySelector('p')).fontSize),
                        };
                    }),
                };
            });
            check(to.flap.length === 2 && to.flap.every((right) => right <= to.edge + 1), `the first carton's flap names two kinds of buyer, inside the carton's margin, at ${width}px in ${language} (ends at ${to.flap.join(', ')} of ${to.edge})`);
            const [one, two] = to.slips;
            check(to.slips.length === 2 && to.slips.every((slip) => slip.title >= slip.text * 1.4), `each of the two slips is headed by its buyer's name, larger than its text, at ${width}px in ${language} (${to.slips.map((slip) => `${slip.title} over ${slip.text}`).join(', ')})`);
            if (to.slips.length === 2) {
                check(to.slips.every((slip) => slip.left >= 0 && slip.right <= to.wide), `the slips lie inside the window at ${width}px in ${language}`);
                check(width >= 600 ? one.right <= two.left + 4 && Math.abs(one.top - two.top) <= 80 : one.bottom <= two.top + 12, `the slips lie ${width >= 600 ? 'side by side' : 'one under the other'} at ${width}px in ${language}`);
                check(width >= 1100 ? to.head.right <= one.left + 4 : to.head.bottom <= Math.min(one.top, two.top) + 8, `the heading stands ${width >= 1100 ? 'left of' : 'above'} its slips at ${width}px in ${language}`);
            }
            await intoView(page);
            const covered = await page.evaluate(() => {
                const hits = [];
                for (const wrap of document.querySelectorAll('[data-shelf-wrap]')) {
                    const shelf = wrap.querySelector('[data-shelf]').getBoundingClientRect();
                    const arrows = [...wrap.querySelectorAll('.site-shelf__btn')].filter((arrow) => arrow.checkVisibility()).map((arrow) => arrow.getBoundingClientRect());
                    for (const slot of wrap.querySelectorAll('.site-slot')) {
                        const box = slot.getBoundingClientRect();
                        if (box.left < shelf.left - 1 || box.right > shelf.right + 1) continue;
                        for (const part of slot.querySelectorAll('.site-leaf__art svg, .site-leaf h3, .site-leaf li, .site-leaf p, .site-leaf img, .site-leaf a')) {
                            const range = document.createRange();
                            range.selectNodeContents(part);
                            const ink = part.matches('svg, img') ? part.getBoundingClientRect() : range.getBoundingClientRect();
                            if (arrows.some((arrow) => ink.left < arrow.right && ink.right > arrow.left && ink.top < arrow.bottom && ink.bottom > arrow.top)) hits.push(part.textContent.trim().slice(0, 24) || part.tagName);
                        }
                    }
                }

                return hits;
            });
            if (language === 'id') {
                const sides = await page.evaluate((selector) => {
                    const wrap = document.querySelector(selector);
                    const prev = wrap.querySelector('[data-prev]');
                    const next = wrap.querySelector('[data-next]');

                    return { shown: prev.checkVisibility(), left: Math.round(prev.getBoundingClientRect().left), right: Math.round(document.documentElement.clientWidth - next.getBoundingClientRect().right), count: wrap.nextElementSibling.querySelector('[data-shelf-count]').textContent };
                }, ROW);
                if (sides.shown) check(sides.left <= 12 && sides.right <= 12, `the arrows stand at the window's two edges at ${width}px (${sides.left}px and ${sides.right}px from them)`);
                if (width === 2300) check(sides.count === '1–4', `on a window wider than the column the count names every sheet that shows whole ("${sides.count}")`);
            }
            check(sideways === 0, `no sideways scroll at ${width}px in ${language} (${sideways})`);
            check(covered.length === 0, `no arrow covers a sheet's words or drawing at ${width}px in ${language}${covered.length ? ': ' + covered.slice(0, 3).join(' | ') : ''}`);
            if (language === 'id' && [390, 1440].includes(width)) await page.screenshot({ path: path.join(out, `site-home-${width}.png`), fullPage: true });
            await context.close();
        }
    }

    for (const width of [390, 1440]) {
        const { context, page } = await home({ width, colorScheme: 'dark' });
        const sideways = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        const ground = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
        check(sideways === 0 && ground !== 'rgb(241, 244, 250)', `no sideways scroll at ${width}px in dark, on the dark board (${sideways}, ${ground})`);
        if (width === 1440) await page.screenshot({ path: path.join(out, 'site-home-dark.png'), fullPage: true });
        await context.close();
    }

    // The folded menu: the keyboard's ring shows on its paper sheet.
    for (const colorScheme of ['light', 'dark']) {
        const { context, page } = await home({ width: 390, colorScheme });
        await page.locator('[data-site-menu] summary').focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('Tab');
        const ring = await page.evaluate(() => {
            const link = document.activeElement;
            const sheet = link.closest('.site-menu__sheet');

            return { inside: Boolean(sheet), colour: getComputedStyle(link).outlineColor, width: parseFloat(getComputedStyle(link).outlineWidth), paper: sheet ? getComputedStyle(sheet).backgroundColor : 'rgb(0, 0, 0)' };
        });
        const apart = contrast(ring.colour, ring.paper);
        check(ring.inside && ring.width >= 2 && apart >= 3, `the focus ring shows on the folded menu's sheet in ${colorScheme} (${ring.colour} on ${ring.paper}, ${apart.toFixed(2)}:1)`);
        await context.close();
    }

    // The folded menu says what its button does and where you are, without leaning on colour.
    {
        const { context, page } = await home({ width: 390, at: '/kontak' });
        const icons = () => page.evaluate(() => ['open', 'close'].map((name) => {
            const path = document.querySelector(`[data-site-menu] [data-ico-${name}]`);

            return path ? getComputedStyle(path).opacity === '1' : null;
        }));
        const closed = await icons();
        await page.locator('[data-site-menu] summary').click();
        await page.waitForTimeout(400);
        const opened = await icons();
        const here = await page.evaluate(() => {
            const link = document.querySelector('.site-menu__sheet a[aria-current="page"]');
            const other = document.querySelector('.site-menu__sheet a:not([aria-current])');

            return link && other ? { weight: getComputedStyle(link).fontWeight !== getComputedStyle(other).fontWeight, mark: getComputedStyle(link, '::before').content !== 'none' } : null;
        });
        check(closed?.[0] === true && closed?.[1] === false && opened?.[0] === false && opened?.[1] === true, `the menu button shows three bars closed and a cross open (${JSON.stringify(closed)}, ${JSON.stringify(opened)})`);
        check(Boolean(here?.mark), `the folded menu marks the page you are on with more than colour (${JSON.stringify(here)})`);
        await context.close();
    }
    {
        const { context, page } = await home({ width: 360, language: 'en' });
        const lines = await page.evaluate(() => {
            const range = document.createRange();
            range.selectNodeContents(document.querySelector('.site-top .site-sticker'));

            return new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size;
        });
        check(lines === 1, `"Sign in" stays on one line in its sticker at 360px in English (${lines})`);
        await context.close();
    }

    // A first visit on a small phone: the cookie slip is short, and the keyboard reaches its button at once.
    {
        const { context, page } = await home({ width: 360, height: 640 });
        await page.waitForTimeout(400);
        const slip = await page.evaluate(() => Math.round(document.querySelector('[data-site-notice]').getBoundingClientRect().height));
        let stops = 0;
        let reached = false;
        while (stops < 6 && !reached) {
            await page.keyboard.press('Tab');
            stops++;
            reached = await page.evaluate(() => document.activeElement?.matches('[data-site-notice-close]') ?? false);
        }
        check(slip > 0 && slip <= 150, `the cookie slip is short on a small phone (${slip}px of 640)`);
        check(reached && stops <= 3, `the keyboard reaches the slip's button within three stops (${reached ? stops : 'not in six'})`);
        await context.close();
    }

    // On the home the floating sticker is aside from the first paint, not after a blink.
    {
        const { context, page } = await home({ first: () => document.addEventListener('DOMContentLoaded', () => { window.firstSticker = getComputedStyle(document.querySelector('.site-whatsapp')).visibility; }) });
        const first = await page.evaluate(() => window.firstSticker);
        check(first === 'hidden', `the floating sticker is aside when the home is first drawn (${first})`);
        await context.close();
    }

    // Windows high contrast: a chosen kind of business still looks chosen.
    {
        const { context, page } = await home({ forcedColors: 'active' });
        const drawn = await page.evaluate(() => getComputedStyle(document.querySelector('.site-pick input[type=radio]')).appearance);
        check(drawn === 'auto', `in forced colours the browser draws the radios itself (${drawn})`);
        await context.close();
    }

    // Where scrollbars take room (Windows, most Linux), the row still shows whole sheets and counts them right.
    const scrolled = await chromium.launch({ headless: true, executablePath, ignoreDefaultArgs: ['--hide-scrollbars'] });
    try {
        for (const [width, expected] of [[820, '1–2'], [1024, '1–2'], [1280, '1–3']]) {
            const { context, page } = await home({ width, from: scrolled, reducedMotion: 'reduce' });
            const bar = await page.evaluate(() => window.innerWidth - document.documentElement.clientWidth);
            await intoView(page);
            const seen = await page.evaluate((selector) => {
                const wrap = document.querySelector(selector);
                const shelf = wrap.querySelector('[data-shelf]').getBoundingClientRect();
                const whole = [...wrap.querySelectorAll('.site-slot')].filter((slot) => {
                    const box = slot.getBoundingClientRect();

                    return box.left >= shelf.left - 1 && box.right <= shelf.right + 1;
                }).length;

                return { whole, sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth };
            }, ROW);
            const before = await row(page);
            check(bar > 0 && before.count === expected && seen.whole === Number(expected.slice(-1)) && seen.sideways === 0, `with a ${bar}px scrollbar at ${width}px the row shows and counts whole sheets (${seen.whole} whole, "${before.count}", sideways ${seen.sideways})`);
            const stops = [before.left];
            for (let press = 0; press < 9 && (press === 0 || stops.at(-1) !== 0); press++) {
                await page.locator(`${ROW} [data-next]`).click();
                await page.waitForTimeout(120);
                stops.push((await row(page)).left);
            }
            const short = stops.slice(1).filter((left, i) => left !== 0 && left - stops[i] < before.step / 2);
            check(stops.at(-1) === 0 && short.length === 0, `with a scrollbar at ${width}px every press moves a sheet until the row goes back to the first (${stops.join(', ')})`);
            await context.close();
        }
        // Without the script there are no arrows: the row shows its scrollbar so a mouse can reach every sheet.
        const bare = await home({ from: scrolled, script: false });
        const bar = await bare.page.evaluate((selector) => {
            const shelf = document.querySelector(`${selector} [data-shelf]`);

            return { width: getComputedStyle(shelf).scrollbarWidth, room: shelf.offsetHeight - shelf.clientHeight };
        }, ROW);
        check(bar.width !== 'none' && bar.room > 0, `without the script the row shows a scrollbar (${bar.width}, ${bar.room}px)`);
        await bare.context.close();
    } finally {
        await scrolled.close();
    }

    // 2. The row moves a sheet at a time, by itself.
    const { context, page } = await home();
    const sticker = () => page.locator('.site-whatsapp').evaluate((node) => getComputedStyle(node).visibility);
    await page.waitForTimeout(500);
    const beside = await sticker();
    await intoView(page);
    await page.waitForTimeout(500);
    check(beside === 'hidden' && await sticker() === 'visible', `the floating WhatsApp sticker steps aside while the label is in view (${beside}, then ${await sticker()})`);
    const start = await row(page);
    check(start.left === 0 && start.count === '1–3' && start.auto === 'on', `the row starts at the first sheet, moving by itself (${start.left}, "${start.count}", ${start.auto})`);
    let at = await until(page, (now) => now.left >= start.step - 2, 9000);
    const firstMove = Date.now();
    check(Math.abs(at.left - start.step) <= 2 && at.count === '2–4', `the row advances one sheet by itself (${at.left} of ${start.step}, "${at.count}")`);
    at = await until(page, (now) => now.left >= 2 * start.step - 2, 9000);
    const pace = Date.now() - firstMove;
    check(Math.abs(at.left - 2 * start.step) <= 2 && pace > 2400 && pace < 3700, `the next sheet follows three seconds later (${pace}ms)`);

    // 3. It holds while the pointer is over it.
    await page.locator(`${ROW} [data-shelf]`).hover();
    await page.waitForTimeout(600);
    let held = await still(page);
    check(!held.moved && held.after.auto === 'off', `the row holds under the pointer (${held.before.left} to ${held.after.left}, auto ${held.after.auto})`);
    await page.mouse.move(2, 2);

    // It holds while the keyboard is in it, and the arrow keys move it.
    await page.locator(`${ROW} [data-prev]`).focus();
    await page.keyboard.press('Tab');
    await page.waitForTimeout(200);
    const keyed = await row(page);
    const onRow = await page.evaluate(() => document.activeElement?.matches('[data-shelf]') ?? false);
    await page.keyboard.press('ArrowRight');
    at = await until(page, (now) => now.left >= keyed.left + keyed.step - 2 && !now.swaying, 4000);
    check(onRow && keyed.auto === 'off' && Math.abs(at.left - keyed.left - keyed.step) <= 2, `the row holds while the keyboard is in it, and the right arrow key moves one sheet (${keyed.auto}, ${keyed.left} to ${at.left})`);
    await page.evaluate(() => document.activeElement?.blur());

    // 4. The button under the row pauses and resumes it.
    const toggle = page.locator(`${ROW} + [data-shelf-foot] [data-shelf-toggle]`);
    await toggle.click();
    await page.mouse.move(2, 2);
    held = await still(page);
    check(!held.moved && held.after.state === 'paused' && held.after.live === 'polite' && held.after.word === 'Putar' && held.after.name.includes('Putar'), `paused, the row stays and its count is announced (${held.after.state}, ${held.after.live}, "${held.after.word}")`);
    await toggle.click();
    await page.mouse.move(2, 2);
    const from = (await row(page)).left;
    at = await until(page, (now) => Math.abs(now.left - from) > 2, 7000);
    check(Math.abs(at.left - from) > 2 && at.state !== 'paused' && at.live === 'off' && at.word === 'Jeda', `resumed, the row moves again (${from} to ${at.left}, "${at.word}")`);

    // 5. The arrows wrap around.
    await toggle.click();
    await page.mouse.move(2, 2);
    await page.locator(`${ROW} [data-shelf]`).evaluate((shelf) => shelf.scrollTo({ left: shelf.scrollWidth, behavior: 'instant' }));
    await page.waitForTimeout(400);
    await page.locator(`${ROW} [data-next]`).click();
    at = await until(page, (now) => now.left <= 2, 5000);
    check(at.left <= 2, `next from the last sheet goes back to the first (${at.left})`);
    await page.waitForTimeout(600);
    await page.locator(`${ROW} [data-prev]`).click();
    at = await until(page, (now) => now.end - now.left <= 2, 5000);
    check(at.end - at.left <= 2, `previous from the first sheet goes to the last (${at.left} of ${at.end})`);

    // 6. A sheet is paper taped at its top: when the row slides the wind takes it. It swings about the tape, its
    // foot lifts off the board and flutters, and it comes to rest.
    await page.mouse.move(2, 2);
    await until(page, (now) => !now.swaying, 5000);
    const rest = await row(page);
    const blown = await page.evaluate(blow, { selector: ROW, press: '[data-prev]', time: 2600 });
    check(blown.swing > 4 && blown.swing <= 9.001, `on an arrow's press a sheet swings past 4 degrees about its tape and none past 9 (${blown.swing.toFixed(2)})`);
    check(blown.lift > 8 && blown.lift <= 24.001, `the wind lifts a sheet's foot off the board past 8 degrees and never past 24 (${blown.lift.toFixed(2)})`);
    check(blown.low >= 0, `no sheet goes through the board (${blown.low.toFixed(2)})`);
    check(blown.peaks >= 2, `a sheet flutters: its foot comes up more than once before it rests (${blown.peaks})`);
    check(blown.shadow > 0.15 && blown.shadowAtRest === 0, `a lifted sheet throws a shadow on the board, a resting one none of its own (${blown.shadow.toFixed(2)}, ${blown.shadowAtRest})`);
    check(!blown.stretched, `the row keeps its width and height while the sheets are blown (${rest.width} by ${rest.height})`);
    await page.mouse.move(2, 2);
    await page.waitForTimeout(1400);
    at = await row(page);
    check(!at.swaying && at.sway.every((angle) => angle === 0) && at.lift.every((angle) => angle === 0), `the sheets are still within four seconds (${at.sway.filter(Boolean).length + at.lift.filter(Boolean).length} still moving)`);
    // The gust runs along the row. A browser that stalls on its first pictures shows every sheet lifted at once, so a tie is looked at again.
    const inTurn = (met) => met.length >= 2 && met[0] < met[met.length - 1];
    let met = blown.met;
    for (let again = 0; again < 3 && !inTurn(met); again++) {
        await until(page, (now) => !now.swaying, 5000);
        met = (await page.evaluate(blow, { selector: ROW, press: '[data-next]', time: 700 })).met;
    }
    check(inTurn(met), `the gust runs along the row: the sheet it meets first lifts first (${met.join(', ')} ms)`);
    await until(page, (now) => !now.swaying, 5000);

    // However hard the row is thrown, no sheet turns past its limit.
    const thrown = await page.evaluate(async (selector) => {
        const shelf = document.querySelector(`${selector} [data-shelf]`);
        const leaves = [...shelf.querySelectorAll('.site-leaf')];
        const frame = () => new Promise(requestAnimationFrame);
        const most = { swing: 0, lift: 0 };
        const read = () => {
            for (const leaf of leaves) {
                most.swing = Math.max(most.swing, Math.abs(parseFloat(leaf.style.getPropertyValue('--sway')) || 0));
                most.lift = Math.max(most.lift, Math.abs(parseFloat(leaf.style.getPropertyValue('--flap')) || 0));
            }
        };
        shelf.style.setProperty('scroll-snap-type', 'none');
        shelf.scrollTo({ left: 0, behavior: 'instant' });
        // Back and forth at four thousand pixels a second, in the sheets' own rhythm, which is what swings them
        // furthest; by the clock, so a slow browser throws the row as hard as a fast one.
        const started = performance.now();
        for (let last = started, now = started; now - started < 2700; last = now) {
            await frame();
            now = performance.now();
            shelf.scrollBy({ left: (Math.floor((now - started) / 450) % 2 ? -4 : 4) * Math.min(50, now - last), behavior: 'instant' });
            read();
        }
        for (let i = 0; i < 40; i++) {
            await frame();
            read();
        }
        shelf.style.removeProperty('scroll-snap-type');

        return most;
    }, ROW);
    check(thrown.swing > 7 && thrown.swing <= 9.001 && thrown.lift > 16 && thrown.lift <= 24.001, `thrown hard, a sheet swings and lifts far, and none swings past 9 degrees or lifts past 24 (${thrown.swing.toFixed(2)}, ${thrown.lift.toFixed(2)})`);
    await context.close();

    // A browser that jumps where others slide (an old one, or one told not to animate scrolling): the wind still blows.
    const jumpy = await home({ first: () => {
        const scrollTo = Element.prototype.scrollTo;
        Element.prototype.scrollTo = function (to, ...more) { return typeof to === 'object' && to ? scrollTo.call(this, { ...to, behavior: 'instant' }) : scrollTo.call(this, to, ...more); };
    } });
    await intoView(jumpy.page);
    await jumpy.page.locator(`${ROW} + [data-shelf-foot] [data-shelf-toggle]`).click();
    await jumpy.page.mouse.move(2, 2);
    await until(jumpy.page, (now) => !now.swaying, 5000);
    const jumped = await jumpy.page.evaluate(blow, { selector: ROW, press: '[data-next]', time: 1500 });
    check(jumped.moved && jumped.lift > 8 && jumped.swing > 4, `where the row jumps instead of sliding, an arrow's press still blows the sheets (lift ${jumped.lift.toFixed(2)}, swing ${jumped.swing.toFixed(2)})`);
    await jumpy.context.close();

    // 7. Less motion asked for: nothing moves by itself, nothing sways, the arrows still work.
    const calm = await home({ reducedMotion: 'reduce' });
    await intoView(calm.page);
    held = await still(calm.page);
    check(!held.moved && held.after.auto === 'off', `with reduced motion the row does not move by itself (${held.before.left} to ${held.after.left})`);
    await calm.page.locator(`${ROW} [data-next]`).click();
    let swayed = false;
    for (let i = 0; i < 12; i++) {
        const now = await row(calm.page);
        swayed ||= now.sway.some(Boolean) || now.lift.some(Boolean);
        await calm.page.waitForTimeout(50);
    }
    at = await row(calm.page);
    check(Math.abs(at.left - at.step) <= 2 && !swayed && !at.swaying, `with reduced motion the arrow moves the row at once and nothing sways (${at.left} of ${at.step})`);
    check(await calm.page.locator(`${ROW} + [data-shelf-foot] [data-shelf-toggle]`).isHidden(), 'with reduced motion there is nothing to pause');
    await calm.context.close();

    // 8. The label writes what was typed and chosen into the WhatsApp link.
    const desk = await home();
    const label = desk.page.locator('[data-label]');
    if (await label.count() === 0) {
        check(false, 'the label has its fields (set a WhatsApp number on the Website screen)');
    } else {
        const link = () => label.locator('[data-label-send]').evaluate((send) => ({ raw: send.getAttribute('href'), text: new URL(send.href).searchParams.get('text'), host: new URL(send.href).host }));
        const greeting = await label.getAttribute('data-greeting');
        let sent = await link();
        check(sent.host === 'wa.me' && sent.text === greeting, `with nothing filled in the message is the greeting alone ("${sent.text}")`);
        await label.locator('input[name=business]').fill('Toko Maju & Putra #2');
        await label.locator('input[name=city]').fill('  Bandung ');
        await label.locator('input[name=kind]').first().check();
        const needs = label.locator('input[name=needs]');
        await needs.nth(0).check();
        await needs.nth(2).check();
        const kind = await label.locator('input[name=kind]').first().inputValue();
        const chosen = [await needs.nth(0).inputValue(), await needs.nth(2).inputValue()];
        sent = await link();
        const lines = [greeting, 'Kepada: Toko Maju & Putra #2', 'Kota: Bandung', `Jenis usaha: ${kind}`, `Isi: ${chosen.join(', ')}`];
        check(sent.text === lines.join('\n'), `the message has the greeting and one line for each part (${JSON.stringify(sent.text)})`);
        check(sent.raw.includes('%26') && sent.raw.includes('%23') && !sent.raw.includes('#'), 'the ampersand and the hash travel encoded');
        await needs.nth(0).uncheck();
        await needs.nth(2).uncheck();
        await label.locator('input[name=city]').fill('');
        sent = await link();
        check(sent.text === [greeting, 'Kepada: Toko Maju & Putra #2', `Jenis usaha: ${kind}`].join('\n'), 'a part left empty has no line');

        // 9. What is typed stays text.
        const bold = await label.locator('b').count();
        const typed = '"><b>x</b> 😀 1+1';
        await label.locator('input[name=business]').fill(typed);
        sent = await link();
        check(await label.locator('b').count() === bold && sent.text.includes(`Kepada: ${typed}`) && sent.raw.includes('1%2B1'), 'markup and a plus sign typed into the label stay text, whole, in the message');
        await label.screenshot({ path: path.join(out, 'site-label.png') });

        // A character cut in half (possible only from a script or a paste gone wrong) does not stop the message.
        await label.locator('input[name=business]').evaluate((input) => {
            input.value = 'Toko \uD83D';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        sent = await link();
        check(sent.text.includes('Kepada: Toko'), `half a character typed into the label still leaves a message ("${sent.text.split('\n')[1] ?? ''}")`);

        // The keyboard's place in a text field of the label shows as a ring, as everywhere else on paper.
        await label.locator('input[name=kind]').first().focus();
        await desk.page.keyboard.press('Shift+Tab');
        const field = await desk.page.evaluate(() => ({ city: document.activeElement?.id, style: getComputedStyle(document.activeElement).outlineStyle, width: parseFloat(getComputedStyle(document.activeElement).outlineWidth) }));
        check(field.city === 'label-city' && field.style !== 'none' && field.width >= 2, `a text field of the label shows the focus ring (${field.city}: ${field.style} ${field.width}px)`);
    }
    await desk.context.close();
} catch (error) {
    check(false, `stopped: ${error.message.split('\n')[0]}`);
} finally {
    await browser.close();
}

// 10. Nothing went wrong in the page, and the content policy refused nothing.
check(errors.length === 0, `no console error, nothing refused by the content policy${errors.length ? ': ' + [...new Set(errors)].slice(0, 3).join(' | ') : ''}`);
process.exit(failures ? 1 : 0);
