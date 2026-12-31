#!/usr/bin/env node
/**
 * Drives the workspace shell in Chromium and fails on the first broken
 * behaviour: the bar, the band, the sheet and the tabs have their sizes, the
 * bar's breadcrumb says which module and screen is in front and leads back to
 * them, the bar holds one bell, a tab's close button stands beside the tab and not in
 * it, the tab in front is brought into view when ten do not fit, the menu
 * folds, stays folded after a reload and folds without browser storage too, on
 * a phone it is a drawer that keeps the focus and a form shows every tab's icon, a
 * module's view filters its tiles and gives the focus back, tiles open tabs, a
 * tab keeps what was typed while another tab or a module's view is in front, no
 * tile's name spills out in Indonesian, the bar's search names a screen first and
 * opens it as a tab, the home greets, finds a screen, opens its shortcuts as
 * tabs and asks again what waits only after a minute, a tile shows how much
 * waits on its screen, the tab list survives a reload, a deep
 * link opens as a tab, a link to another screen inside a tab opens a new tab,
 * closing a tab with unsaved changes asks first, Cancel on a tab's first page
 * stays in the tab, an eleventh screen closes the tab used least recently (never
 * one with unsaved changes) and says so, and a new sign-in starts from the
 * dashboard alone. Screenshots land in storage/app/smoke/shell-*.png.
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
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await context.newPage();
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));

let failures = 0;
function check(condition, message) {
    console.log(`${condition ? 'ok  ' : 'FAIL'} ${message}`);
    if (!condition) failures++;
}
const tabs = async () => (await page.locator('.ae-tab .ae-tab-btn').allInnerTexts()).map((t) => t.trim());
const frameFor = (fragment) => page.frames().find((frame) => frame.url().includes(fragment));
async function openTile(group, key) {
    await page.click(`[data-group-btn="${group}"]`);
    await page.click(`.ae-modmenu[data-group="${group}"] .ae-tile[data-key="${key}"]`);
    await page.waitForTimeout(2000);
}
const box = (selector) => page.locator(selector).first().evaluate((node) => {
    const { left, top, right, bottom, width, height } = node.getBoundingClientRect();
    return { left, top, right, bottom, width, height };
});
/** Whether the tab in front lies whole inside the strip, and whether the strip has more than it shows. */
const strip = () => page.evaluate(() => {
    const row = document.querySelector('.ae-tabstrip');
    const tab = row.querySelector('.ae-tab.is-active').getBoundingClientRect();
    const { left, right } = row.getBoundingClientRect();
    return { scrolls: row.scrollWidth > row.clientWidth, inView: tab.left >= left && tab.right <= right, at: [tab.left - left, right - tab.right] };
});
/** The gaps between the boxes of the strip, in whole pixels: all 6 once the tabs have slid into place. */
const gaps = () => page.evaluate(() => {
    const boxes = [...document.querySelectorAll('.ae-tab')].map((tab) => tab.getBoundingClientRect());
    return boxes.slice(1).map((rect, index) => Math.round(rect.left - boxes[index].right));
});
/** The breadcrumb's parts in view ("home" for the icon), and the ones that call themselves the current page. */
const crumb = () => page.evaluate(() => {
    const shown = [...document.querySelectorAll('.ae-crumb :is(button, .ae-crumb-screen)')].filter((node) => node.checkVisibility());
    const name = (node) => (node.matches('.ae-crumb-home') ? 'home' : node.textContent.trim());
    return { parts: shown.map(name).join(' > '), current: shown.filter((node) => node.getAttribute('aria-current') === 'page').map(name).join() };
});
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
    // Several companies: a login that may enter more than one chooses; the smoke works in the first.
    await page.waitForLoadState('networkidle');
    if (new URL(page.url()).pathname.endsWith('/choose-company')) {
        await page.locator('.ae-choose-card').first().click();
        await page.waitForURL((url) => !url.pathname.endsWith('/choose-company'), { timeout: 20000 });
    }
}

try {
    await signIn();
    await page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('ae.tabs')).forEach((key) => localStorage.removeItem(key)));
    await page.reload({ waitUntil: 'networkidle' });
    check((await tabs()).join() === 'Dashboard', 'the workspace opens on the pinned dashboard tab');

    // The frame of the window, at 1440×900: the bar on the band, the sheet over it, the tab row and its boxes.
    await page.evaluate(() => window.aeShell.open('/admin/customer/sales-invoice'));
    await page.waitForTimeout(2000);
    const bar = await box('.fi-topbar');
    const sheet = await box('.ae-workspace');
    const menu = await box('.ae-side');
    check(bar.height === 56 && sheet.top === bar.bottom, `the bar is 56px tall and the sheet starts at its bottom edge (${bar.height}, ${sheet.top})`);
    check(sheet.left === menu.right + 16 && sheet.right === 1440 - 16 && sheet.bottom === 900, `the sheet stands 16px in from the menu and from the window's edge (${sheet.left - menu.right}, ${1440 - sheet.right})`);
    const [search, user] = [await box('.fi-topbar .fi-global-search-ctn'), await box('.fi-user-menu-trigger')];
    check(search.width === 280 && user.right === sheet.right, `the search is 280px wide and the bar ends with the sheet (${search.width}, ${user.right})`);
    const bells = await page.evaluate(() => {
        const shown = [...document.querySelectorAll('.fi-topbar .fi-icon-btn')].filter((node) => node.checkVisibility({ visibilityProperty: true }));
        const count = document.querySelector('.ae-approvals .fi-icon-btn-badge-ctn .fi-badge');
        return {
            approvals: shown.map((node) => node.closest('.ae-approvals') !== null),
            at: shown[0]?.getBoundingClientRect().left,
            corner: count === null ? null : parseFloat(getComputedStyle(count).borderTopLeftRadius),
        };
    });
    check(bells.approvals.join() === 'true' && bells.at >= search.right && bells.at < user.left, `the bar holds one bell, the approvals, between the search and the user menu (${bells.approvals.length})`);
    check(bells.corner === null || bells.corner <= 5, `the bell's count is not round (${bells.corner === null ? 'nothing waits for approval' : bells.corner + 'px'})`);
    const [row, tab, closer] = [await box('.ae-tabstrip'), await box('.ae-tab'), await box('.ae-tab.is-active .ae-tab-close')];
    check(row.height === 50 && tab.height === 32 && closer.width >= 24 && closer.height >= 24, `the tab row is 50px tall, a tab 32px, and its close button at least 24px each way (${row.height}, ${tab.height}, ${closer.width}×${closer.height})`);
    const band = await page.evaluate(() => {
        const drawn = getComputedStyle(document.body);
        const probe = document.createElement('i');
        probe.style.color = 'var(--ae-band)';
        document.body.append(probe);
        const token = getComputedStyle(probe).color;
        probe.remove();
        return { is: drawn.backgroundImage === `linear-gradient(${token}, ${token})`, size: drawn.backgroundSize, bar: getComputedStyle(document.querySelector('.fi-topbar')).backgroundColor };
    });
    check(band.is && band.size === '100% 124px' && band.bar === 'rgba(0, 0, 0, 0)', `the navy band fills the top 124px and shows through the bar (${band.size}, ${band.bar})`);
    check(await page.evaluate(() => {
        const list = document.querySelector('[role="tablist"]');
        const owned = (list.getAttribute('aria-owns') ?? '').split(' ').map((id) => document.getElementById(id));
        const drawn = [...document.querySelectorAll('.ae-tab [role="tab"]')];
        return drawn.length === 2 && drawn.every((node, index) => node === owned[index]) && owned.length === 2
            && document.querySelectorAll('[role="tab"] button, [role="tab"] a, button button').length === 0;
    }), 'the tab list owns its tabs in order, and no close button stands inside a tab');
    check(await page.locator('.ae-tab.is-pinned .ae-tab-close').isHidden(), 'the dashboard tab has no close button');
    await page.locator('.ae-tab.is-active [role="tab"]').focus();
    await page.keyboard.press('ArrowLeft');
    await page.waitForTimeout(200);
    const left = await page.evaluate(() => ({ title: document.activeElement.textContent.trim(), selected: document.activeElement.getAttribute('aria-selected') }));
    await page.keyboard.press('End');
    await page.waitForTimeout(200);
    const end = await page.evaluate(() => document.activeElement.textContent.trim());
    await page.keyboard.press('Tab');
    check(left.title === 'Dashboard' && left.selected === 'true' && end === 'Sales Invoices' && await focusIsOn('.ae-tab.is-active .ae-tab-close'), 'the arrow keys and End move between tabs and show them, and Tab goes on to the close button');
    await page.setViewportSize({ width: 800, height: 900 });
    await page.waitForTimeout(500);
    const narrow = await box('.ae-workspace');
    check(narrow.left === 8 && narrow.right === 792, `at 800px the sheet stands 8px in from both sides (${narrow.left}, ${800 - narrow.right})`);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(500);
    await page.locator('.ae-tab.is-active').click({ button: 'middle' });
    await page.waitForTimeout(400);
    check((await tabs()).join() === 'Dashboard', 'a middle click closes a tab');

    const folded = () => page.evaluate(() => ({ marked: document.documentElement.classList.contains('ae-side-folded'), width: document.querySelector('.ae-side').getBoundingClientRect().width }));
    await page.click('.ae-side-fold');
    await page.waitForTimeout(400);
    let fold = await folded();
    await page.hover('[data-group-btn="purchasing"]');
    await page.waitForTimeout(400);
    const tip = page.locator('.ae-tt');
    check(fold.marked && fold.width === 56 && (await tip.getAttribute('data-show')) === 'true' && (await tip.innerText()).trim() === 'Purchasing', 'the menu folds to 56px and a row is named in the tooltip under the pointer');
    await page.screenshot({ path: path.join(out, 'shell-folded.png') });
    await page.reload({ waitUntil: 'networkidle' });
    fold = await folded();
    check(fold.marked && fold.width === 56 && (await page.getAttribute('.ae-side-fold', 'aria-pressed')) === 'true', 'the menu is still folded after a reload');
    await page.click('.ae-side-fold');
    await page.waitForTimeout(400);
    fold = await folded();
    await page.hover('[data-group-btn="purchasing"]');
    await page.waitForTimeout(400);
    check(!fold.marked && fold.width === 224 && (await tip.getAttribute('data-show')) === 'false', 'the menu unfolds to 224px and its names need no tooltip');
    check((await page.getAttribute('[data-home]', 'aria-current')) === 'true', 'Dashboard is the active row while its tab is in front');

    await page.click('[data-group-btn="company"]');
    await page.waitForTimeout(300);
    await page.screenshot({ path: path.join(out, 'shell-module.png') });
    await page.keyboard.press('Escape');

    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    check(await focusIsOn('.ae-modmenu[data-group="sales"] .ae-modmenu-filter'), 'a module opens its view with the focus in the filter');
    check((await page.locator('.ae-tab.is-active').count()) === 0 && (await page.locator('.ae-tab [aria-selected="true"]').count()) === 1, 'no tab is drawn as active while a module is open, and one stays selected');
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

    check((await crumb()).parts === 'home' && (await crumb()).current === 'home', 'on the dashboard the breadcrumb is the home part alone, as the current page');
    await openTile('sales', 'customer__sales-invoice');
    let trail = await crumb();
    check(trail.parts === 'home > Sales > Sales Invoices' && trail.current === 'Sales Invoices', `the breadcrumb names the module and the screen in front (${trail.parts})`);
    const invoices = frameFor('/customer/sales-invoice');
    await invoices.click('text=New sales invoice');
    await invoices.waitForURL(/create/, { timeout: 15000 });
    await invoices.waitForLoadState('networkidle');
    const notes = invoices.locator('textarea').first();
    await invoices.click('.fi-sc-tabs.fi-vertical .fi-tabs-item:nth-child(2)');
    await notes.fill('Typed before switching tabs');
    check((await tabs()).includes('Create Sales Invoice'), 'a tab follows its frame to the create page and takes its title');
    await page.screenshot({ path: path.join(out, 'shell-form.png') });
    trail = await crumb();
    check(trail.parts === 'home > Sales > Sales Invoices' && trail.current === 'Sales Invoices', `the breadcrumb keeps the screen's name on its create page (${trail.parts})`);
    await page.click('.ae-crumb-group');
    await page.waitForTimeout(500);
    check(await view('sales').isVisible() && (await page.getAttribute('.ae-crumb-group', 'aria-expanded')) === 'true' && (await crumb()).parts === trail.parts, 'the module part opens the Sales view, and the breadcrumb still names the tab in front');
    await page.click('.ae-crumb-home');
    await page.waitForTimeout(500);
    trail = await crumb();
    check(!(await view('sales').isVisible()) && (await page.locator('.ae-tab.is-active').innerText()).trim() === 'Dashboard' && trail.parts === 'home' && trail.current === 'home', 'the home part activates the dashboard tab');
    await page.locator('.ae-tab', { hasText: 'Create Sales Invoice' }).click();
    await page.waitForTimeout(300);

    const activeRows = () => page.locator('.ae-side-row.is-active .ae-side-name').allInnerTexts();
    const ofTab = (await activeRows()).join();
    await page.click('[data-group-btn="company"]');
    await page.waitForTimeout(400);
    const ofModule = (await activeRows()).join();
    await page.keyboard.press('Escape');
    check(ofTab === 'Sales' && ofModule === 'Company', 'the active row is the open module\'s, else the one the tab in front belongs to');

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
    const restored = (await page.locator('.ae-tab.is-active').innerText()).trim();
    trail = await crumb();
    check(trail.parts === `home > Inventory > ${restored}` && trail.current === restored, `the breadcrumb names the restored tab in front (${trail.parts})`);

    await page.evaluate(() => window.aeShell.open('/admin/profile'));
    await page.waitForTimeout(2500);
    const profileTitle = (await page.locator('.ae-tab.is-active').innerText()).trim();
    trail = await crumb();
    check(trail.parts === `home > ${profileTitle}` && trail.current === profileTitle, `a tab off the menu shows its title alone, with no module part (${trail.parts})`);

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
    // A screen already open comes to the front, however its address was written.
    await page.evaluate(() => window.aeShell.open('/admin/company/branch/'));
    await page.waitForTimeout(400);
    check((await tabs()).length === before.length, 'a screen already open is not opened twice');
    // At the limit nothing closes unasked: saying no keeps every tab, saying yes makes room.
    let roomAsked = '';
    page.once('dialog', (dialog) => { roomAsked = dialog.message(); dialog.dismiss(); });
    await page.evaluate(() => window.aeShell.open('/admin/general-ledger/journal-voucher'));
    await page.waitForTimeout(800);
    check(roomAsked !== '' && (await tabs()).length === 10 && !(await tabs()).some((title) => /journal|jurnal/i.test(title)), `at the limit a tab closes only when the person says so (${roomAsked})`);
    page.once('dialog', (dialog) => dialog.accept());
    await page.evaluate(() => window.aeShell.open('/admin/general-ledger/journal-voucher'));
    await page.waitForTimeout(2500);
    const after = await tabs();
    check(before.length === 10 && after.length === 10, `the strip stays at ten tabs (${before.length} then ${after.length})`);
    check((await gaps()).every((gap) => gap === 6), `the tabs stand side by side again after one took another's place (${(await gaps()).join()})`);
    check(after.includes('Create Sales Invoice'), 'the tab with unsaved changes is never the one closed');
    check(await page.locator('.ae-tab [role="tab"]').last().getAttribute('aria-selected') === 'true', 'the new screen is in front');
    await page.screenshot({ path: path.join(out, 'shell-limit.png') });

    // Ten tabs do not fit a 1024px window: the row scrolls to the tab in front, wherever it was before.
    await page.setViewportSize({ width: 1024, height: 768 });
    await page.evaluate(() => { document.querySelector('.ae-tabstrip').scrollLeft = 0; });
    await page.evaluate(() => window.aeShell.open('/admin/company/audit'));
    await page.waitForTimeout(2500);
    const last = await strip();
    await page.evaluate(() => window.aeShell.home());
    await page.waitForTimeout(400);
    const first = await strip();
    check((await tabs()).length === 10 && last.scrolls && last.inView && first.inView, `at 1024px ten tabs scroll sideways, and the tab in front is in view (${JSON.stringify([last, first])})`);
    // Two tabs closed one right after the other: the second lands on the slide of the first.
    await page.locator('.ae-tab:not(.is-pinned) .ae-tab-close').nth(2).click();
    await page.waitForTimeout(80);
    await page.locator('.ae-tab:not(.is-pinned) .ae-tab-close').nth(2).click();
    await page.waitForTimeout(800);
    check((await tabs()).length === 8 && (await gaps()).every((gap) => gap === 6), `two tabs closed in quick succession leave no hole (${(await gaps()).join()})`);
    await page.setViewportSize({ width: 1440, height: 900 });

    // A new sign-in (a new session) does not bring back the tabs of the last one.
    page.once('dialog', (dialog) => dialog.accept());
    await context.clearCookies();
    await signIn();
    await page.waitForTimeout(1000);
    check((await tabs()).join() === 'Dashboard', 'a new sign-in starts from the dashboard alone');

    // The bar's search: a screen by part of its name, listed first, and it opens as a tab.
    const dropdown = page.locator('.fi-global-search-results-ctn');
    await page.locator('.fi-global-search-field input').pressSequentially('sales inv');
    await dropdown.locator('.fi-global-search-result-link').first().waitFor({ state: 'visible', timeout: 15000 });
    const category = (await dropdown.locator('.fi-global-search-result-group-header').first().textContent()).trim();
    await dropdown.locator('.fi-global-search-result-link', { has: page.getByRole('heading', { name: 'Sales Invoices', exact: true }) }).first().click();
    await page.waitForTimeout(2500);
    check(category === 'Screens' && (await tabs()).join() === 'Dashboard,Sales Invoices' && await page.locator('.ae-tab.is-active').innerText() === 'Sales Invoices'
        && new URL(page.url()).pathname === '/admin' && !(await dropdown.isVisible()), 'the search names screens first, and a chosen screen opens as a tab while the results close');
    await page.evaluate(() => window.aeShell.home());

    // The home: its search and its shortcuts open screens as tabs, and the counts of what waits stand on the tiles.
    const home = frameFor('/admin/dashboard');
    const field = home.locator('.ae-home-search-field');
    const results = home.locator('.ae-home-results');
    check((await home.locator('.ae-home-title').innerText()).startsWith('Welcome') && await field.isVisible() && await home.locator('.ae-wait[x-data]').isVisible(), 'the dashboard tab greets, has a search field and says what waits');
    await field.pressSequentially('sales ord');
    await results.locator('.ae-home-result').first().waitFor({ state: 'visible', timeout: 15000 });
    await results.locator('.ae-home-result', { has: home.getByText('Sales Orders', { exact: true }) }).first().click();
    await page.waitForTimeout(2500);
    check((await tabs()).includes('Sales Orders') && (await page.locator('.ae-tab.is-active').innerText()).trim() === 'Sales Orders', 'a result of the home\'s search opens as a tab');
    await page.evaluate(() => window.aeShell.home());
    await page.waitForTimeout(500);
    check((await field.inputValue()) === '' && (await results.count()) === 0, 'back on the dashboard the search is empty and its results are gone');
    await home.locator('.ae-shortcuts .ae-tile[data-key="customer__customer"]').click();
    await page.waitForTimeout(2500);
    check((await tabs()).includes('Customers') && (await page.locator('.ae-tab.is-active').innerText()).trim() === 'Customers', 'a shortcut opens its screen as a tab');

    let asks = 0;
    const count = (request) => { if (request.frame() === home && request.method() === 'POST') asks++; };
    page.on('request', count);
    await page.evaluate(() => window.aeShell.home());
    await page.waitForTimeout(800);
    const soon = asks;
    await page.evaluate(() => window.aeShell.open('/admin/customer/customer'));
    await home.evaluate(() => { const now = Date.now; Date.now = () => now() + 61000; });
    await page.evaluate(() => window.aeShell.home());
    await page.waitForTimeout(1500);
    page.off('request', count);
    check(soon === 0 && asks === 1, `the waiting column asks again when its tab is back in view, but not within a minute (${soon}, ${asks})`);

    // The counts go out from the waiting column's own component, as they do after each of its renders.
    await home.evaluate(() => window.Livewire.find(document.querySelector('.ae-wait').closest('[wire\\:id]').getAttribute('wire:id'))
        .$dispatch('ae-counts', { counts: { 'customer__sales-order': 3, 'customer__sales-invoice': 120 } }));
    await page.waitForTimeout(200);
    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(400);
    const countOf = (key) => view('sales').locator(`.ae-tile[data-key="${key}"]`).evaluate((tile) => [tile.querySelector('.ae-tile-count [aria-hidden]')?.textContent, tile.querySelector('.ae-tile-count .fi-sr-only')?.textContent].join('/'));
    const [orders, invoiced] = [await countOf('customer__sales-order'), await countOf('customer__sales-invoice')];
    check(orders === '3/3 waiting' && invoiced === '99+/120 waiting' && (await view('sales').locator('.ae-tile-count').count()) === 2, `a count the waiting column sends reaches the tile of its screen (${orders}, ${invoiced})`);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(500);
    check(await home.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'on a phone the home does not scroll sideways');
    const drawer = page.locator('.ae-side');
    const focusInDrawer = () => page.evaluate(() => document.activeElement?.closest('.ae-side') !== null);
    check(!(await drawer.isVisible()), 'on a phone the menu is out of the page');
    const [button, avatar] = [await box('.ae-menu-btn'), await box('.fi-user-menu-trigger')];
    check(button.left >= 0 && button.width === 44 && avatar.width === 32 && avatar.right <= 390 - 8, `on a phone the whole bar fits, from the menu button to the avatar (${button.left}, ${avatar.right})`);
    check((await crumb()).parts === 'home', 'on a phone the dashboard keeps the home part');
    for (const width of [320, 360, 390]) {
        await page.setViewportSize({ width, height: 844 });
        await page.waitForTimeout(200);
        const [part, search] = [await box('.ae-crumb-home'), await box('.fi-topbar .fi-global-search-ctn')];
        check(part.right <= search.left + 1, `at ${width}px the search does not cover the home part (${Math.round(part.right)}, ${Math.round(search.left)})`);
    }
    await page.evaluate(() => window.aeShell.open('/admin/customer/sales-invoice'));
    await page.waitForTimeout(2500);
    const whole390 = await page.locator('.ae-crumb-screen').evaluate((node) => node.scrollWidth <= node.clientWidth && node.getBoundingClientRect().width >= node.scrollWidth - 0.5);
    check(whole390 && (await box('.fi-topbar .fi-global-search-ctn')).width >= 112, 'on a phone the search gives way before the screen\'s name is cut');
    const [name390, bell390, user390] = [await box('.ae-crumb-screen'), await box('.ae-approvals .fi-icon-btn'), await box('.fi-user-menu-trigger')];
    check((await crumb()).parts === 'Sales Invoices' && name390.width >= 60 && name390.right <= bell390.left && user390.width === 32 && user390.right <= 390 - 8, `on a phone only the screen's name stays, short of the bell and the avatar (${Math.round(name390.width)}px)`);
    await page.evaluate(() => window.aeShell.home());
    await page.click('.ae-menu-btn');
    await page.waitForTimeout(600);
    await page.screenshot({ path: path.join(out, 'shell-phone.png') });
    const names390 = (await drawer.locator('.ae-side-name:visible').allInnerTexts()).map((text) => text.trim());
    let kept390 = await focusInDrawer();
    for (let i = 0; i < 15; i++) {
        await page.keyboard.press('Tab');
        kept390 = kept390 && await focusInDrawer();
    }
    check(names390.includes('Sales') && names390.includes('Settings') && !names390.includes('Collapse menu') && kept390, 'the menu button opens the menu as a drawer, by name, and Tab stays inside it');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600);
    check(!(await drawer.isVisible()) && await focusIsOn('.ae-menu-btn'), 'Escape closes the drawer and the focus is on the menu button');
    await page.click('.ae-menu-btn');
    await page.waitForTimeout(600);
    await page.mouse.click(370, 500);
    await page.waitForTimeout(600);
    check(!(await drawer.isVisible()) && await focusIsOn('.ae-menu-btn'), 'a click outside closes the drawer');
    await page.click('.ae-menu-btn');
    await page.waitForTimeout(600);
    await page.click('[data-group-btn="sales"]');
    await page.waitForTimeout(600);
    check(!(await drawer.isVisible()) && await view('sales').isVisible() && await focusIsOn('.ae-modmenu[data-group="sales"] .ae-modmenu-filter'), 'choosing Sales closes the drawer and opens its view, with the focus in the filter');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    check(!(await view('sales').isVisible()) && await focusIsOn('.ae-menu-btn'), 'closing the view on a phone puts the focus on the menu button');

    await page.evaluate(() => window.aeShell.open('/admin/customer/customer/create'));
    await page.waitForTimeout(2500);
    const customer = frameFor('/customer/customer/create');
    await customer.waitForSelector('.fi-sc-tabs.fi-vertical');
    for (const width of [320, 390]) {
        await page.setViewportSize({ width, height: 844 });
        await page.waitForTimeout(300);
        const icons = await customer.evaluate(() => {
            const form = document.querySelector('.fi-sc-tabs.fi-vertical').getBoundingClientRect();
            const items = [...document.querySelectorAll('.fi-sc-tabs.fi-vertical > .fi-tabs .fi-tabs-item')].filter((node) => node.checkVisibility()).map((node) => node.getBoundingClientRect());
            const row = document.querySelector('.fi-sc-tabs.fi-vertical > .fi-tabs').getBoundingClientRect();
            const whole = items.filter((item) => item.width === 36 && item.left >= row.left && item.right <= row.right && item.bottom <= row.bottom);
            return { count: items.length, whole: whole.length, across: row.width >= form.width - 2, sideways: document.documentElement.scrollWidth > window.innerWidth };
        });
        check(icons.count > 1 && icons.whole === icons.count && icons.across && !icons.sideways, `at ${width}px a form shows every tab's icon across its top (${icons.whole} of ${icons.count})`);
    }

    // A private window may refuse storage altogether: the menu still folds, for the visit. Filament's own scripts
    // read their keys (filament…) unguarded and throw; the refusal names its key, so only theirs are let pass.
    const refused = await context.newPage();
    refused.on('pageerror', (error) => { if (!/^storage refused: filament[.:]/.test(error.message)) errors.push(error.message); });
    await refused.addInitScript(() => {
        Storage.prototype.getItem = Storage.prototype.setItem = (key) => { throw new DOMException(`storage refused: ${key}`, 'SecurityError'); };
    });
    await refused.setViewportSize({ width: 1440, height: 900 });
    await refused.goto(`${base}/admin`, { waitUntil: 'networkidle' });
    await refused.click('.ae-side-fold');
    await refused.waitForTimeout(400);
    check(await refused.evaluate(() => document.documentElement.classList.contains('ae-side-folded') && document.querySelector('.ae-side').getBoundingClientRect().width === 56), 'the menu folds where the browser refuses storage');
    await refused.close();
} finally {
    await browser.close();
}

check(errors.length === 0, `no script errors${errors.length ? ': ' + errors.slice(0, 3).join(' | ') : ''}`);
process.exit(failures ? 1 : 0);
