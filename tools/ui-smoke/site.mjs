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
async function home({ width = 1440, height = 900, language = 'id', reducedMotion = 'no-preference', colorScheme = 'light', from = browser } = {}) {
    const context = await from.newContext({ viewport: { width, height }, reducedMotion, colorScheme });
    const page = await context.newPage();
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
    if (language !== 'id') await page.goto(`${base}/bahasa/${language}`, { waitUntil: 'load' });
    await page.goto(`${base}/`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);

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
        step: slots[1].offsetLeft - slots[0].offsetLeft,
        auto: wrap.dataset.auto,
        swaying: 'swaying' in wrap.dataset,
        sway: slots.map((slot) => parseFloat(slot.querySelector('.site-leaf').style.getPropertyValue('--sway')) || 0),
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
const still = async (page, time = 6000) => {
    const before = await row(page);
    await page.waitForTimeout(time);
    const after = await row(page);

    return { before, after, moved: Math.abs(after.left - before.left) > 2 };
};

try {
    // 1. No sideways scroll, and no arrow over a sheet's words or drawing.
    for (const language of ['id', 'en']) {
        for (const width of [320, 360, 390, 820, 1024, 1100, 1280, 1440, 1920]) {
            const { context, page } = await home({ width, language });
            const sideways = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            const city = await page.evaluate(() => document.querySelector('#label-city')?.clientWidth ?? null);
            if (city !== null) check(city >= 160, `the label's City field has room to type in at ${width}px in ${language} (${city}px)`);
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
    let at = await until(page, (now) => now.left >= start.step - 2 && !now.swaying, 9000);
    check(Math.abs(at.left - start.step) <= 2 && at.count === '2–4', `the row advances one sheet within its five seconds (${at.left} of ${start.step}, "${at.count}")`);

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

    // 6. The sheets sway while the row slides, and come to rest.
    await page.mouse.move(2, 2);
    await until(page, (now) => !now.swaying, 5000);
    const rest = await row(page);
    await page.locator(`${ROW} [data-prev]`).click();
    let widest = 0;
    let stretched = false;
    let seenSwaying = false;
    for (let i = 0; i < 30; i++) {
        const now = await row(page);
        widest = Math.max(widest, ...now.sway.map(Math.abs));
        stretched ||= now.width !== rest.width;
        seenSwaying ||= now.swaying;
        await page.waitForTimeout(50);
    }
    check(seenSwaying && widest > 1.5 && widest <= 5, `a sheet swings past 1.5 degrees and none past 5 (${widest.toFixed(2)})`);
    check(!stretched, `the row keeps its width while the sheets turn (${rest.width})`);
    await page.mouse.move(2, 2);
    await page.waitForTimeout(2600);
    at = await row(page);
    check(!at.swaying && at.sway.every((angle) => angle === 0), `the sheets are still within four seconds (${at.sway.filter(Boolean).length} still turning)`);
    await context.close();

    // 7. Less motion asked for: nothing moves by itself, nothing sways, the arrows still work.
    const calm = await home({ reducedMotion: 'reduce' });
    await intoView(calm.page);
    held = await still(calm.page);
    check(!held.moved && held.after.auto === 'off', `with reduced motion the row does not move by itself (${held.before.left} to ${held.after.left})`);
    await calm.page.locator(`${ROW} [data-next]`).click();
    let swayed = false;
    for (let i = 0; i < 12; i++) {
        swayed ||= (await row(calm.page)).sway.some(Boolean);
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
        await label.locator('input[name=business]').fill('Bengkel Maju & Putra #2');
        await label.locator('input[name=city]').fill('  Bandung ');
        await label.locator('input[name=kind]').first().check();
        const needs = label.locator('input[name=needs]');
        await needs.nth(0).check();
        await needs.nth(2).check();
        const kind = await label.locator('input[name=kind]').first().inputValue();
        const chosen = [await needs.nth(0).inputValue(), await needs.nth(2).inputValue()];
        sent = await link();
        const lines = [greeting, 'Kepada: Bengkel Maju & Putra #2', 'Kota: Bandung', `Jenis usaha: ${kind}`, `Isi: ${chosen.join(', ')}`];
        check(sent.text === lines.join('\n'), `the message has the greeting and one line for each part (${JSON.stringify(sent.text)})`);
        check(sent.raw.includes('%26') && sent.raw.includes('%23') && !sent.raw.includes('#'), 'the ampersand and the hash travel encoded');
        await needs.nth(0).uncheck();
        await needs.nth(2).uncheck();
        await label.locator('input[name=city]').fill('');
        sent = await link();
        check(sent.text === [greeting, 'Kepada: Bengkel Maju & Putra #2', `Jenis usaha: ${kind}`].join('\n'), 'a part left empty has no line');

        // 9. What is typed stays text.
        const bold = await label.locator('b').count();
        const typed = '"><b>x</b> 😀 1+1';
        await label.locator('input[name=business]').fill(typed);
        sent = await link();
        check(await label.locator('b').count() === bold && sent.text.includes(`Kepada: ${typed}`) && sent.raw.includes('1%2B1'), 'markup and a plus sign typed into the label stay text, whole, in the message');
        await label.screenshot({ path: path.join(out, 'site-label.png') });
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
