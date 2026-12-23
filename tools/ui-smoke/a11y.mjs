#!/usr/bin/env node
/**
 * Runs the axe-core accessibility rules (WCAG 2.x, levels A and AA) against
 * pages of the running app and lists what fails, worst first.
 *
 *   php artisan serve --port 8000 &
 *   npm run a11y -- [/admin /admin/customer/sales-invoice ...]
 *   npm run a11y -- --portal /portal /portal/catalogue
 *   npm run a11y -- --public / /kontak
 *   npm run a11y -- --dark /admin
 *
 * Signs in the way smoke.mjs does (same flags and environment variables). A
 * panel screen opens as a tab of the workspace; the scan covers the tab's
 * frame as well as the shell. The full result of each page is written to
 * storage/app/smoke/a11y-<slug>.json (gitignored). Exits 1 when a serious or
 * critical rule fails.
 *
 * axe finds what a machine can find (contrast, names, roles, labels). Keyboard
 * order, focus and whether a label makes sense still need a person.
 */
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { AxeBuilder } from '@axe-core/playwright';
import { chromium } from 'playwright';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');

const base = process.env.APP_URL_SMOKE ?? 'http://127.0.0.1:8000';
const portal = process.argv.includes('--portal');
const isPublic = process.argv.includes('--public');
const dark = process.argv.includes('--dark');
const email = portal ? (process.env.PORTAL_EMAIL ?? 'buyer@example.test') : (process.env.ADMIN_EMAIL ?? 'admin@example.test');
const password = (portal ? process.env.PORTAL_PASSWORD : process.env.ADMIN_PASSWORD) || 'password';
const given = process.argv.slice(2).filter((a) => !a.startsWith('--'));
const pages = given.length ? given : [isPublic ? '/' : portal ? '/portal' : '/admin'];
const loginPath = portal ? '/portal/login' : '/admin/login';
const out = path.join(root, 'storage/app/smoke');
await fs.mkdir(out, { recursive: true });

const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const order = ['critical', 'serious', 'moderate', 'minor'];

const executablePath = await fs.access('/opt/pw-browsers/chromium').then(() => '/opt/pw-browsers/chromium', () => undefined);
const browser = await chromium.launch({ headless: true, executablePath });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: dark ? 'dark' : 'light' });
// The panel keeps the chosen theme in localStorage; the public site follows the colour scheme.
await context.addInitScript((theme) => {
    try {
        window.localStorage.setItem('filament:theme:mode', theme);
    } catch {}
}, dark ? 'dark' : 'light');
const page = await context.newPage();

let blocking = 0;
try {
    if (!isPublic) {
        await page.goto(`${base}${loginPath}`, { waitUntil: 'networkidle' });
        await page.fill('input[type=email]', email);
        await page.fill('input[type=password]', password);
        await page.click('button[type=submit]');
        await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 20000 });
    }
    for (const p of pages) {
        await page.goto(`${base}${p}`, { waitUntil: 'networkidle' });
        // A screen opened on its own becomes a tab of the workspace: give its frame time to load.
        await page.waitForTimeout(1500);
        const results = await new AxeBuilder({ page }).withTags(tags).analyze();
        const slug = p.replace(/^\/+/, '').replace(/[^\w-]+/g, '-') || 'home';
        const file = path.join(out, `a11y-${slug}${dark ? '-dark' : ''}.json`);
        await fs.writeFile(file, JSON.stringify(results, null, 2));

        const violations = [...results.violations].sort((a, b) => order.indexOf(a.impact) - order.indexOf(b.impact));
        const counts = order.map((i) => [i, violations.filter((v) => v.impact === i).length]).filter(([, n]) => n);
        blocking += violations.filter((v) => v.impact === 'critical' || v.impact === 'serious').length;
        console.log(`\n${page.url()}${dark ? ' (dark)' : ''}: ${violations.length ? counts.map(([i, n]) => `${n} ${i}`).join(', ') : 'no rule fails'} (${results.passes.length} rules pass) → ${path.relative(root, file)}`);
        for (const v of violations) {
            console.log(`  [${v.impact}] ${v.id}: ${v.help} (${v.nodes.length} element${v.nodes.length === 1 ? '' : 's'})`);
            for (const node of v.nodes.slice(0, 3)) {
                console.log(`      ${node.target.flat().join(' » ')}`);
            }
            if (v.nodes.length > 3) console.log(`      … and ${v.nodes.length - 3} more`);
        }
    }
} catch (e) {
    console.error(`a11y scan failed on ${page.url()}: ${e.message.split('\n')[0]}`);
    process.exitCode = 1;
} finally {
    await browser.close();
}
if (blocking) process.exitCode = 1;
