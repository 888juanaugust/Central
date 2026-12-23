#!/usr/bin/env node
/**
 * Drives the workspace shell in Chromium and fails on the first broken
 * behaviour: a module's view filters its tiles and gives the focus back, tiles
 * open tabs, a tab keeps what was typed while another tab or a module's view is
 * in front, no tile's name spills out in Indonesian, the tab list survives a
 * reload, a deep link opens as a tab, a link to another screen inside a tab
 * opens a new tab, closing a tab with unsaved changes asks first, Cancel on a
 * tab's first page stays in the tab, an eleventh screen closes the tab used
 * least recently (never one with unsaved changes) and says so, and a new
 * sign-in starts from the dashboard alone. Screenshots land in
 * storage/app/smoke/shell-*.png.
 *
 *   php artisan serve --port 8000 &
 *   npm run smoke:shell
 */
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const base = process.env.APP_URL_SMOKE ?? 'http://127.0.0.1:8000';
const email = process.env.ADMIN_EMAIL ?? 'admin@example.test';
const password = process.env.ADMIN_PASSWORD || 'password';
const out = path.join(root, 'storage/app/smoke');
await fs.mkdir(out, { recursive: true });

const executablePath = await fs.access('/opt/pw-browsers/chromium').then(() => '/opt/pw-browsers/chromium', () => undefined);
const browser = await chromium.launch({ headless: true, executablePath });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));

let failures = 0;
function check(condition, message) {
    console.log(`${condition ? 'ok  ' : 'FAIL'} ${message}`);
    if (!condition) failures++;
}
const tabs = async () => (await page.locator('.ae-tab .ae-tab-title').allInnerTexts()).map((t) => t.trim());
const frameFor = (fragment) => page.frames().find((frame) => frame.url().includes(fragment));
async function openTile(group, key) {
    await page.click(`[data-group-btn="${group}"]`);
    await page.click(`.ae-modmenu[data-group="${group}"] .ae-tile[data-key="${key}"]`);
    await page.waitForTimeout(2000);
}
const view = (group) => page.locator(`.ae-modmenu[data-group="${group}"]`);
const focusIsOn = (selector) => page.evaluate((wanted) => document.activeElement?.matches(wanted) ?? false, selector);

/** The frame of the signed-in user's profile page, once its form is live. The other tabs go first: reloading them all at once can outlast the wait. */
async function profileFrame() {
    await page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('ae.tabs')).forEach((key) => localStorage.removeItem(key)));
    await page.reload({ waitUntil: 'networkidle' });
    await page.evaluate(() => window.aeShell.open('/admin/profile'));
    await page.waitForFunction(() => [...document.querySelectorAll('iframe.ae-frame')].some((frame) => frame.contentWindow.location.pathname.endsWith('/profile') && frame.contentWindow.Livewire?.all().length), null, { timeout: 20000 });

    return frameFor('/admin/profile');
}

/** The signed-in user's own language (null: as the company). */
async function ownLanguage() {
    return (await profileFrame()).evaluate(() => window.Livewire.all().find((component) => component.$wire.data && 'locale' in component.$wire.data).$wire.data.locale ?? null);
}

/** Saves the signed-in user's own language through the profile page the way its form does, and reopens the workspace in it. */
async function setLanguage(locale) {
    await (await profileFrame()).evaluate(async (value) => {
        const profile = window.Livewire.all().find((component) => component.$wire.data && 'locale' in component.$wire.data).$wire;
        await profile.set('data.locale', value);
        await profile.save();
    }, locale);
    await page.waitForTimeout(1500);
    await page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('ae.tabs')).forEach((key) => localStorage.removeItem(key)));
    await page.goto(`${base}/admin`);
    await page.reload({ waitUntil: 'networkidle' });
}

/** The tile names of a module's view that are cut off sideways or need a third line. */
async function spillingLabels(group) {
    await page.evaluate((key) => window.aeShell.group(key), group);
    await view(group).waitFor({ state: 'visible' });
    const labels = await view(group).locator('.ae-tile-label').evaluateAll((nodes) => nodes.map((node) => ({
        text: node.textContent.trim(),
        spills: node.scrollWidth > node.clientWidth || node.scrollHeight > 2 * parseFloat(getComputedStyle(node).lineHeight) + 1,
    })));
    await page.evaluate(() => window.aeShell.closeGroup());

    return { count: labels.length, spilling: labels.filter((label) => label.spills).map((label) => label.text) };
}

async function signIn() {
    await page.goto(`${base}/admin/login`, { waitUntil: 'networkidle' });
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', password);
    await page.click('button[type=submit]');
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 20000 });
}

try {
    await signIn();
    await page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('ae.tabs')).forEach((key) => localStorage.removeItem(key)));
    await page.reload({ waitUntil: 'networkidle' });
    check((await tabs()).join() === 'Dashboard', 'the workspace opens on the pinned dashboard tab');

    await page.click('[data-group-btn="company"]');
    await page.waitForTimeout(300);
    await page.screenshot({ path: path.join(out, 'shell-flyout.png') });
    await page.keyboard.press('Escape');

    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    check(await focusIsOn('.ae-modmenu[data-group="sales"] .ae-modmenu-filter'), 'a module opens its view with the focus in the filter');
    check((await page.locator('.ae-tab.is-active').count()) === 0 && (await page.locator('.ae-tab[aria-selected="true"]').count()) === 1, 'no tab is drawn as active while a module is open, and one stays selected');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    check(!(await view('sales').isVisible()) && await focusIsOn('[data-group-btn="sales"]'), 'Escape closes the view and the focus is on the module\'s button');

    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    await page.keyboard.type('zzz');
    check(await view('sales').locator('.ae-modmenu-none').isVisible() && !(await view('sales').locator('.ae-modmenu-kind').first().isVisible()), 'a filter that matches nothing says so and hides every kind');
    await page.keyboard.press('Control+A');
    await page.keyboard.type(' INVOICE ');
    const found = (await view('sales').locator('.ae-tile:visible .ae-tile-label').allInnerTexts()).map((text) => text.trim());
    check(found.length > 0 && found.every((text) => text.toLowerCase().includes('invoice')) && !(await view('sales').locator('.ae-modmenu-none').isVisible()), `the filter leaves only the tiles whose name holds it (${found.join(', ')})`);
    await page.keyboard.press('Enter');
    await page.waitForTimeout(2000);
    check((await tabs()).includes(found[0]) && !(await view('sales').isVisible()) && (await page.locator('.ae-tab.is-active').innerText()).trim() === found[0], 'Enter in the filter opens the first match as the tab in front');
    await page.locator('.ae-tab.is-active .ae-tab-close').click();

    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    const names = await view('sales').locator('.ae-tile').evaluateAll((tiles) => tiles.map((tile) => tile.dataset.key));
    const focusedKey = () => page.evaluate(() => document.activeElement?.dataset.key);
    await view('sales').locator('.ae-tile').first().focus();
    await page.keyboard.press('ArrowRight');
    const second = await focusedKey();
    await page.keyboard.press('ArrowLeft');
    const back = await focusedKey();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    const lower = await page.evaluate(() => document.activeElement?.closest('.ae-modmenu-kind')?.dataset.kind);
    check(second === names[1] && back === names[0] && lower === 'setup', 'the arrow keys move between tiles, and on into the next kind');
    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    check(!(await view('sales').isVisible()), 'a second click on the module closes its view');

    await openTile('sales', 'customer__sales-invoice');
    const invoices = frameFor('/customer/sales-invoice');
    await invoices.click('text=New sales invoice');
    await invoices.waitForURL(/create/, { timeout: 15000 });
    await invoices.waitForLoadState('networkidle');
    const notes = invoices.locator('textarea').first();
    await invoices.click('.fi-sc-tabs.fi-vertical .fi-tabs-item:nth-child(2)');
    await notes.fill('Typed before switching tabs');
    check((await tabs()).includes('Create Sales Invoice'), 'a tab follows its frame to the create page and takes its title');
    await page.screenshot({ path: path.join(out, 'shell-form.png') });

    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(500);
    await view('sales').locator('.ae-modmenu-close').click();
    await page.waitForTimeout(400);
    const kept = frameFor('/customer/sales-invoice/create');
    check(kept === invoices && (await kept.locator('textarea').first().inputValue()) === 'Typed before switching tabs'
        && await kept.locator('textarea').first().isVisible()
        && (await page.locator('.ae-tab.is-active').innerText()).trim() === 'Create Sales Invoice', 'a half-typed form keeps its note while a module opens and closes over it, and its tab is active again');

    await openTile('inventory', 'inventory__item');
    check((await tabs()).includes('Items & Services'), 'a second tile opens a second tab');
    await page.locator('.ae-tab', { hasText: 'Create Sales Invoice' }).click();
    await page.waitForTimeout(300);
    check((await frameFor('/customer/sales-invoice/create').locator('textarea').first().inputValue()) === 'Typed before switching tabs', 'the form keeps what was typed while another tab was in front');

    const items = frameFor('/inventory/item');
    await page.locator('.ae-tab', { hasText: 'Items & Services' }).click();
    await items.evaluate(() => { const link = document.createElement('a'); link.href = '/admin/inventory/warehouse'; document.body.appendChild(link); link.click(); });
    await page.waitForTimeout(2000);
    check((await tabs()).includes('Warehouses'), 'a link to another screen inside a tab opens a new tab');
    check(frameFor('/inventory/item') !== undefined, 'the tab the link was in stays on its screen');
    await page.screenshot({ path: path.join(out, 'shell-tabs.png') });

    // The theme is picked in the workspace's user menu; the screen open in a tab follows at once.
    const pickTheme = async (label) => {
        await page.click('.fi-user-menu-trigger');
        await page.click(`.fi-theme-switcher-btn[aria-label="${label}"]`);
        await page.waitForTimeout(500);
    };
    const frameIsDark = () => frameFor('/inventory/item').evaluate(() => document.documentElement.classList.contains('dark'));
    await pickTheme('Enable dark theme');
    const darkened = await frameIsDark();
    await pickTheme('Enable light theme');
    check(darkened && !(await frameIsDark()), 'a screen open in a tab follows the theme picked in the workspace, to dark and back');

    let asked = false;
    page.once('dialog', async (dialog) => { asked = true; await dialog.dismiss(); });
    await page.locator('.ae-tab', { hasText: 'Create Sales Invoice' }).locator('.ae-tab-close').click();
    await page.waitForTimeout(300);
    check(asked && (await tabs()).includes('Create Sales Invoice'), 'closing a tab with unsaved changes asks first, and cancelling keeps it');

    await page.reload({ waitUntil: 'networkidle' });
    await page.waitForTimeout(1500);
    const reopened = await tabs();
    check(['Items & Services', 'Warehouses'].every((title) => reopened.includes(title)), 'the open tabs come back after a reload');

    await page.goto(`${base}/admin/vendor/vendor`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(1500);
    check(new URL(page.url()).pathname === '/admin' && (await tabs()).some((title) => title.startsWith('Vendor')), 'a deep link opens as a tab of the workspace');

    // Cancel on a tab's first page stays in the workspace and goes to the screen's list, inside the tab.
    await page.evaluate(() => window.aeShell.open('/admin/customer/customer/1/edit'));
    await page.waitForTimeout(3000);
    const editor = frameFor('/customer/customer/1/edit');
    await editor.locator('button:has-text("Cancel")').first().click();
    await page.waitForTimeout(2500);
    check(new URL(page.url()).pathname === '/admin' && page.frames().some((frame) => /\/customer\/customer$/.test(new URL(frame.url()).pathname)), 'Cancel on a new tab goes to the list inside the tab, not off the workspace');

    // Indonesian names are the longest: none may spill out of its tile, down to the narrowest (112px, on a phone).
    // Whatever fails after the switch, the administrator gets their own language back.
    const shown = await page.locator('html').getAttribute('lang');
    const language = await ownLanguage();
    try {
        await setLanguage('id');
        for (const width of [1440, 1024, 390]) {
            await page.setViewportSize({ width, height: 900 });
            for (const group of ['sales', 'settings']) {
                const { count, spilling } = await spillingLabels(group);
                check(count > 0 && spilling.length === 0, `at ${width}px the ${count} Indonesian names of the ${group} view stay in their tiles${spilling.length ? ': ' + spilling.join(', ') : ''}`);
            }
        }
        check((await page.locator('html').getAttribute('lang')) === 'id', 'the names were read in Indonesian');
    } finally {
        await page.setViewportSize({ width: 1440, height: 900 });
        await setLanguage(language);
        check((await page.locator('html').getAttribute('lang')) === shown, `the administrator's own language is back (${shown})`);
    }

    // Fill the strip to its limit, then open one more: the least recently used clean tab gives way, the unsaved form stays.
    // The form is typed into first, so it is the least recently used tab of all and must still be skipped.
    await page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('ae.tabs')).forEach((key) => localStorage.removeItem(key)));
    await page.reload({ waitUntil: 'networkidle' });
    await page.evaluate(() => window.aeShell.open('/admin/customer/sales-invoice/create'));
    await page.waitForTimeout(3000);
    const draft = frameFor('/customer/sales-invoice/create');
    await draft.click('.fi-sc-tabs.fi-vertical .fi-tabs-item:nth-child(2)');
    await draft.locator('textarea').first().fill('Unsaved while the strip fills');
    const screens = ['/admin/inventory/warehouse', '/admin/company/branch', '/admin/company/calendar', '/admin/company/contact', '/admin/customer/sales-order', '/admin/customer/delivery-order', '/admin/customer/sales-receipt', '/admin/vendor/purchase-order', '/admin/vendor/receive-item', '/admin/inventory/stock-warehouse', '/admin/company/audit'];
    for (const url of screens) {
        if ((await tabs()).length >= 10) break;
        await page.evaluate((target) => window.aeShell.open(target), url);
        await page.waitForTimeout(400);
    }
    const before = await tabs();
    await page.evaluate(() => window.aeShell.open('/admin/general-ledger/journal-voucher'));
    await page.waitForTimeout(2500);
    const after = await tabs();
    check(before.length === 10 && after.length === 10, `the strip stays at ten tabs (${before.length} then ${after.length})`);
    check(after.includes('Create Sales Invoice'), 'the tab with unsaved changes is never the one closed');
    check(await page.locator('.ae-tab').last().getAttribute('aria-selected') === 'true', 'the new screen is in front');
    check(await page.locator('.fi-no-notification').first().isVisible().catch(() => false), 'a notice says which tab was closed');
    await page.screenshot({ path: path.join(out, 'shell-limit.png') });

    // A new sign-in (a new session) does not bring back the tabs of the last one.
    page.once('dialog', (dialog) => dialog.accept());
    await page.context().clearCookies();
    await signIn();
    await page.waitForTimeout(1000);
    check((await tabs()).join() === 'Dashboard', 'a new sign-in starts from the dashboard alone');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.click('.ae-menu-btn');
    await page.waitForTimeout(300);
    await page.screenshot({ path: path.join(out, 'shell-phone.png') });
} finally {
    await browser.close();
}

check(errors.length === 0, `no script errors${errors.length ? ': ' + errors.slice(0, 3).join(' | ') : ''}`);
process.exit(failures ? 1 : 0);
