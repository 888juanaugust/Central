#!/usr/bin/env node
/**
 * Drives the buyer portal in Chromium and fails when its menu, band or sheet
 * breaks: the bar stands on the band and the sheet over it, the three figures
 * share a row, the bar's breadcrumb follows a move without a full reload and
 * the browser's back button, an opened order names its section, the menu folds
 * to named icons with the cart's count and stays folded, no page scrolls
 * sideways at any width, "Add to cart" is in view, the drawer opens and closes
 * on a phone, a long name pushes nothing off the bar, and dark has the dark
 * band. It only opens pages: nothing is added to the cart, no form but the
 * sign-in is submitted. Screenshots land in storage/app/smoke/portal-*.png.
 *
 *   php artisan serve --port 8000 &
 *   npm run smoke:portal
 *
 * The buyer (PORTAL_EMAIL, PORTAL_PASSWORD) needs at least one order, one item
 * in the catalogue and one in the cart.
 */
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const base = process.env.APP_URL_SMOKE ?? process.env.APP_URL ?? 'http://127.0.0.1:8000';
const email = process.env.PORTAL_EMAIL ?? 'buyer@example.test';
const password = process.env.PORTAL_PASSWORD || 'password';
const out = path.join(root, 'storage/app/smoke');
await fs.mkdir(out, { recursive: true });

const executablePath = await fs.access('/opt/pw-browsers/chromium').then(() => '/opt/pw-browsers/chromium', () => undefined);
const browser = await chromium.launch({ headless: true, executablePath });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: 'light' });
const page = await context.newPage();
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));

let failures = 0;
function check(condition, message) {
    console.log(`${condition ? 'ok  ' : 'fail'} ${message}`);
    if (!condition) failures++;
}
const box = (selector, on = page) => on.locator(selector).first().evaluate((node) => {
    const { left, top, right, bottom, width, height } = node.getBoundingClientRect();
    return { left, top, right, bottom, width, height };
});
const open = async (to, on = page) => {
    await on.goto(`${base}${to}`, { waitUntil: 'networkidle' });
    await on.waitForTimeout(300);
};
const shot = (name, on = page) => on.screenshot({ path: path.join(out, `portal-${name}.png`) });
/** The colours of the bar, the band and the sheet as drawn, beside the tokens they should be. */
const grounds = (on = page) => on.evaluate(() => {
    const probe = document.createElement('i');
    document.body.append(probe);
    const token = (name) => {
        probe.style.color = `var(${name})`;
        return getComputedStyle(probe).color;
    };
    const wanted = { band: token('--ae-band'), canvas: token('--ae-canvas') };
    probe.remove();
    const band = getComputedStyle(document.body, '::before');
    const drawn = (selector) => getComputedStyle(document.querySelector(selector)).backgroundColor;
    return { ...wanted, bar: drawn('.fi-topbar'), painted: band.backgroundColor, bandBottom: parseFloat(band.height), sheet: drawn('.fi-main-ctn') };
});
/** The breadcrumb's parts in view ("home" for the icon alone), its links and the current page. */
const crumb = () => page.evaluate(() => {
    const shown = [...document.querySelectorAll('.ae-crumb :is(a, .ae-crumb-screen)')].filter((node) => node.checkVisibility());
    return {
        parts: shown.map((node) => node.textContent.trim() || 'home').join(' > '),
        links: shown.filter((node) => node.matches('a:not(.ae-crumb-home)')).map((node) => new URL(node.href).pathname),
        current: shown.filter((node) => node.getAttribute('aria-current') === 'page').map((node) => node.textContent.trim()).join(),
    };
});
const menuRow = (to) => page.locator(`.fi-sidebar-item-btn[href$="${to}"]`);
const label = async (to) => (await menuRow(to).locator('.fi-sidebar-item-label').textContent()).trim();
const menu = () => page.evaluate(() => ({
    width: document.querySelector('.fi-sidebar').getBoundingClientRect().width,
    pressed: document.querySelector('.ae-side-fold').getAttribute('aria-pressed'),
}));

try {
    await open('/portal/login');
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', password);
    await page.click('button[type=submit]');
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 20000 });

    // 1. The frame of the window, at 1440×900.
    await open('/portal');
    const light = await grounds();
    const [bar, sheet, side] = [await box('.fi-topbar'), await box('.fi-main-ctn'), await box('.fi-sidebar')];
    check(light.bar === light.band && light.painted === light.band, `the bar stands on the navy band (${light.bar})`);
    check(sheet.top === bar.bottom && sheet.top < light.bandBottom && light.sheet === light.canvas, `the sheet starts at the bar's edge, inside the band (${sheet.top} < ${light.bandBottom})`);
    check(sheet.left === side.right + 16 && sheet.right === 1440 - 16, `the sheet stands 16px in from the menu and from the window's edge (${sheet.left - side.right}, ${1440 - sheet.right})`);
    const figures = await page.locator('.ae-credit-strip__item').evaluateAll((nodes) => nodes.map((node) => node.getBoundingClientRect().top));
    check(figures.length === 3 && new Set(figures).size === 1, `the three figures share one row (${figures.join(', ')})`);
    check(await page.locator('.ae-brand-name').evaluateAll((nodes) => nodes.filter((node) => node.checkVisibility()).length) === 1, 'the trading name shows once');
    await shot('home');

    // 2. The breadcrumb follows a move without a full reload, and the way back.
    const [home, catalogue, orders] = [await label('/portal'), await label('/portal/catalogue'), await label('/portal/orders')];
    let at = await crumb();
    check(at.parts === home && at.current === home, `at home the bar reads "${home}" (${at.parts})`);
    await page.evaluate(() => { window.__mark = true; });
    await menuRow('/portal/catalogue').click();
    await page.waitForURL('**/portal/catalogue');
    await page.waitForTimeout(800);
    at = await crumb();
    check(await page.evaluate(() => window.__mark === true) && at.current === catalogue && at.parts === `home > ${catalogue}`, `the catalogue's row moves there without a reload and the bar reads "${catalogue}" (${at.parts})`);
    await page.goBack();
    await page.waitForURL('**/portal');
    await page.waitForTimeout(800);
    at = await crumb();
    check(await page.evaluate(() => window.__mark === true) && at.parts === home, `the browser's back button brings "${home}" back (${at.parts})`);

    // 3. An opened order: its section is a link, its number the current page.
    await open('/portal/orders');
    const order = await page.locator('.fi-ta-row a[href*="/portal/orders/"]').evaluateAll((links) => links.map((link) => new URL(link.href).pathname).find((to) => /\/orders\/\d+$/.test(to)));
    check(order !== undefined, 'the orders list opens an order');
    if (order !== undefined) {
        await open(order);
        at = await crumb();
        const number = (await page.locator('.fi-header-heading').textContent()).trim();
        check(at.parts === `home > ${orders} > ${number}` && at.links.join() === '/portal/orders' && at.current === number, `an order's bar names the section as a link and the order as the page (${at.parts})`);
    }

    // 4. The menu folds to icons, keeps its names and the cart's count, and remembers it.
    await open('/portal');
    const rows = await page.locator('.fi-sidebar-item-btn').count();
    await page.click('.ae-side-fold');
    await page.waitForTimeout(500);
    let fold = await menu();
    check(fold.width === 56 && fold.pressed === 'true' && (await box('.fi-main-ctn')).left === 56 + 16, `the menu folds to 56px and the sheet takes the room (${fold.width}, pressed ${fold.pressed})`);
    const names = (await page.locator('.fi-sidebar-nav').ariaSnapshot()).match(/- link "[^"]+"/g) ?? [];
    check(names.length === rows && names[0] === `- link "${home}"`, `every folded row keeps its name (${names.length} of ${rows})`);
    const count = await page.evaluate(() => {
        const badge = document.querySelector('.fi-sidebar-item-btn[href$="/portal/cart"] .fi-badge');
        if (!badge?.checkVisibility()) return null;
        const [mine, menuBox] = [badge.getBoundingClientRect(), document.querySelector('.fi-sidebar').getBoundingClientRect()];
        return mine.left >= menuBox.left && mine.right <= menuBox.right ? badge.textContent.trim() : null;
    });
    check(/^\d+$/.test(count ?? ''), `the folded menu still shows the cart's count (${count})`);
    await shot('folded');
    await page.reload({ waitUntil: 'networkidle' });
    await page.waitForTimeout(400);
    fold = await menu();
    check(fold.width === 56 && fold.pressed === 'true', `the fold survives a reload (${fold.width})`);
    await menuRow('/portal/orders').click();
    await page.waitForURL('**/portal/orders');
    await page.waitForTimeout(800);
    fold = await menu();
    check(fold.width === 56 && fold.pressed === 'true', `the fold survives a move to another page (${fold.width})`);
    await page.click('.ae-side-fold');
    await page.waitForTimeout(500);
    fold = await menu();
    check(fold.width === 224 && fold.pressed === 'false', `a second click opens the menu again (${fold.width})`);

    // 5. No page scrolls sideways; a wide table scrolls inside its card.
    for (const width of [1440, 1100, 768, 390]) {
        await page.setViewportSize({ width, height: 900 });
        const wide = [];
        for (const to of ['/portal', '/portal/catalogue', '/portal/cart', '/portal/orders']) {
            await open(to);
            const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            if (over > 0) wide.push(`${to} by ${over}px`);
        }
        check(wide.length === 0, `at ${width}px no page scrolls sideways${wide.length ? `: ${wide.join(', ')}` : ''}`);
    }

    // 6. "Add to cart" is in view on the catalogue.
    for (const width of [1440, 1100]) {
        await page.setViewportSize({ width, height: 900 });
        await open('/portal/catalogue');
        const add = await box('.fi-ta-row > :last-child :is(button, a)');
        check(add.width > 0 && add.left >= 0 && add.right <= width, `at ${width}px the first row's "Add to cart" lies inside the window (${Math.round(add.left)} to ${Math.round(add.right)})`);
    }

    // 7. A phone: the drawer, and the catalogue's search at the head of its card.
    await page.setViewportSize({ width: 390, height: 844 });
    await open('/portal/catalogue');
    const [card, field] = [await box('.fi-ta-ctn'), await box('.fi-ta-header-toolbar .fi-input-wrp')];
    check(field.top - card.top <= 24, `on a phone no empty strip stands above the catalogue's search (${field.top - card.top}px)`);
    const [button, name] = [await box('.fi-topbar-open-sidebar-btn'), await box('.ae-crumb-part.is-last')];
    check(button.width >= 44 && button.height >= 44 && button.right <= name.left, `the menu button is 44px and stands before the page's name (${button.width}×${button.height})`);
    await page.click('.fi-topbar-open-sidebar-btn');
    await page.waitForTimeout(700);
    const drawer = await box('.fi-sidebar');
    check(drawer.left === 0 && drawer.width === 280, `the bar's button opens the drawer (${drawer.left}, ${drawer.width})`);
    await shot('drawer');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(700);
    check((await box('.fi-sidebar')).right <= 0, 'Escape closes the drawer');

    // 8. A long name is cut and pushes nothing off the bar.
    for (const width of [1100, 768]) {
        await page.setViewportSize({ width, height: 900 });
        await open('/portal/catalogue');
        const cut = await page.evaluate(() => [...document.querySelectorAll('.ae-user-name, .ae-user-role')].map((node) => {
            node.textContent = 'PT Sumber Makmur Sejahtera Abadi Nusantara Jaya Sentosa Raya'.padEnd(60, 'a');
            return node.scrollWidth > node.clientWidth && getComputedStyle(node).textOverflow === 'ellipsis';
        }));
        const [search, avatar, last] = [await box('.fi-topbar .fi-global-search-ctn'), await box('.fi-user-menu-trigger'), await box('.ae-crumb')];
        check(cut.length === 2 && cut.every(Boolean) && search.left >= last.right && search.width >= 112 && avatar.right <= width, `at ${width}px a name of 60 letters is cut; the search and the avatar stay (${Math.round(search.left)} to ${Math.round(avatar.right)})`);
        if (width === 1100) await shot('long-name');
    }

    // 9. Dark: the same structure through the dark tokens.
    const night = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: 'dark', storageState: { cookies: (await context.storageState()).cookies, origins: [] } });
    await night.addInitScript(() => {
        try {
            window.localStorage.setItem('filament:theme:mode', 'dark');
        } catch {}
    });
    const dark = await night.newPage();
    dark.on('pageerror', (error) => errors.push(error.message));
    await open('/portal', dark);
    const drawn = await grounds(dark);
    check(drawn.band !== light.band && drawn.bar === drawn.band && drawn.painted === drawn.band, `in dark the bar has the dark band's ground (${drawn.bar})`);
    check(drawn.canvas !== light.canvas && drawn.sheet === drawn.canvas, `in dark the sheet has the dark canvas (${drawn.sheet})`);
    await shot('home-dark', dark);
} catch (error) {
    check(false, `stopped on ${page.url()}: ${error.message.split('\n')[0]}`);
} finally {
    await browser.close();
}

check(errors.length === 0, `no script errors${errors.length ? ': ' + errors.slice(0, 3).join(' | ') : ''}`);
process.exit(failures ? 1 : 0);
