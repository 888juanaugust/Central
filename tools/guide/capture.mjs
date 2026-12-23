#!/usr/bin/env node
/**
 * Takes the screenshots of the user guide (docs/guide) from the running app,
 * signed in as the demo user of each role, in Indonesian and the light theme.
 *
 *   php artisan db:seed --class="App\Client\Seeders\Demo\GuideScenarioSeeder"
 *   php artisan serve --port 8000 &
 *   npm run guide:shots [-- name name ...]
 *
 * Writes docs/guide/img/<name>.jpg. Only ever point it at a development
 * database holding the demo company: every name on a screenshot must be
 * made up. Printable pages need a signed address, so the script asks the
 * app for those first (php artisan tinker).
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const base = process.env.APP_URL_GUIDE ?? 'http://127.0.0.1:8000';
const password = process.env.GUIDE_PASSWORD ?? 'password';
const out = path.join(root, 'docs/guide/img');
const only = process.argv.slice(2).filter((a) => !a.startsWith('--'));
await fs.mkdir(out, { recursive: true });

// The records the forms and prints open, and signed print addresses for this server.
const php = `
URL::forceRootUrl('${base}');
$customer = App\\Models\\Sales\\Customer::query()->where('name', 'Acme Trading')->value('id');
$item = App\\Models\\Inventory\\Item::query()->where('number', 'YH-1001')->value('id');
$awaiting = App\\Models\\Sales\\SalesOrder::query()->where('approval_status', 'awaiting')->orderBy('id')->value('id');
$delivery = App\\Models\\Sales\\Delivery::query()->orderBy('id')->first();
$invoice = App\\Models\\Sales\\SalesInvoice::query()->whereHas('lines', fn ($q) => $q->where('source_line_type', 'delivery_line'))->first();
$exchange = App\\Models\\Sales\\InvoiceExchange::query()->orderBy('id')->first();
$pengantar = App\\Models\\Company\\PrintLayout::query()->where('name', 'Surat Pengantar')->value('id');
$import = App\\Client\\Models\\PriceListImport::query()->where('status', 'parsed')->value('id');
$claimable = App\\Models\\Sales\\SalesInvoice::query()->where('customer_id', $customer)->orderByDesc('trans_date')->value('id');
$employee = App\\Models\\Company\\Employee::query()->has('salaryComponents')->orderBy('name')->value('id');
echo 'GUIDE_JSON:'.json_encode([
  'customer' => $customer, 'item' => $item, 'awaiting' => $awaiting, 'import' => $import, 'claimable' => $claimable, 'employee' => $employee,
  'suratJalan' => App\\Domain\\Printing\\PrintJob::url($delivery),
  'suratPengantar' => App\\Domain\\Printing\\PrintJob::url($delivery, $pengantar),
  'faktur' => App\\Domain\\Printing\\PrintJob::url($invoice),
  'tandaTerima' => $exchange ? App\\Domain\\Printing\\PrintJob::url($exchange) : null,
]).PHP_EOL;`;
const raw = execFileSync('php', ['artisan', 'tinker', '--execute', php], { cwd: root, encoding: 'utf8' });
const ids = JSON.parse(raw.split('\n').find((l) => l.startsWith('GUIDE_JSON:')).slice('GUIDE_JSON:'.length));
const abs = (u) => (u ? u.replace(/^https?:\/\/[^/]+/, '') : null);

/** [name, who, path, options]; who is a demo login, 'buyer' for the portal, null for no login. */
const shots = [
    ['login', null, '/admin/login', { focus: 'form' }],
    ['portal-login', null, '/portal/login', { focus: 'form' }],
    ['situs-beranda', null, '/', { height: 1700, clicks: ['text="Mengerti"'] }],
    ['situs-kontak', null, '/kontak', { height: 1300, clicks: ['text="Mengerti"'] }],

    ['workspace', 'admin', '/admin', { settle: 1500 }],
    ['workspace-menu', 'admin', '/admin', { settle: 1200, clicks: ['[data-group-btn="sales"]'] }],
    ['workspace-tab', 'admin', '/admin', { settle: 2500, clicks: ['[data-group-btn="sales"]', '.ae-modmenu[data-group="sales"] .ae-tile[data-key="customer__sales-order"]', '[data-group-btn="sales"]', '.ae-modmenu[data-group="sales"] .ae-tile[data-key="customer__sales-invoice"]'] }],
    ['profil', 'admin', '/admin/profile'],
    ['pelanggan-daftar', 'admin', '/admin/customer/customer'],
    ['pelanggan-form', 'admin', `/admin/customer/customer/${ids.customer}/edit`, { height: 1200 }],
    ['pelanggan-undang', 'admin', `/admin/customer/customer/${ids.customer}/edit`, { settle: 1200, frameClicks: ['button:has-text("Undang pembeli")'] }],
    ['tipe-pelanggan', 'admin', '/admin/client/customer-types'],
    ['tim', 'admin', '/admin/client/teams'],
    ['barang-daftar', 'admin', '/admin/inventory/item'],
    ['barang-form', 'admin', `/admin/inventory/item/${ids.item}/edit`, { height: 1500 }],
    ['daftar-harga', 'admin', '/admin/client/price-list'],
    ['daftar-harga-impor', 'admin', ids.import ? `/admin/client/price-list/${ids.import}` : '/admin/client/price-list'],
    ['harga-pelanggan', 'admin', '/admin/client/customer-prices'],
    ['pesanan-daftar', 'admin', '/admin/customer/sales-order'],
    ['pesanan-form', 'admin', `/admin/customer/sales-order/${ids.awaiting}/edit`],
    ['persetujuan-pesanan', 'marketing', '/admin/client/order-approvals', { height: 1400 }],
    ['pemenuhan', 'admin', '/admin/client/fulfilment'],
    ['surat-jalan-daftar', 'admin', '/admin/customer/delivery-order'],
    ['cetak-surat-jalan', 'admin', abs(ids.suratJalan), { height: 1400 }],
    ['cetak-surat-pengantar', 'admin', abs(ids.suratPengantar), { height: 1000 }],
    ['faktur-daftar', 'admin', '/admin/customer/sales-invoice'],
    ['cetak-faktur', 'admin', abs(ids.faktur), { height: 1300 }],
    ['tanda-terima-faktur', 'admin', '/admin/customer/exchange-invoice'],
    ['cetak-tanda-terima-faktur', 'admin', abs(ids.tandaTerima), { height: 1100 }],
    ['penerimaan-daftar', 'admin', '/admin/customer/sales-receipt'],
    ['penerimaan-form', 'keuangan', '/admin/customer/sales-receipt/create'],
    ['klaim-pelunasan', 'keuangan', '/admin/client/settlement-claims'],
    ['klaim-biaya', 'keuangan', '/admin/client/expense-claims'],
    ['klaim-retur', 'pembelian', '/admin/client/return-claims'],
    ['penagihan', 'keuangan', '/admin/client/collections'],
    ['pengawasan-kirim', 'admin', '/admin/client/delivery-watch'],
    ['umur-piutang', 'keuangan', '/admin/report/receivable-aging'],
    ['po-daftar', 'pembelian', '/admin/vendor/purchase-order'],
    ['penerimaan-barang', 'pembelian', '/admin/vendor/receive-item'],
    ['stok-gudang', 'pembelian', '/admin/inventory/stock-warehouse'],
    ['lembar-hitung', 'gudang', '/admin/client/count-sheets'],
    ['umur-stok', 'pembelian', '/admin/client/stock-age'],
    ['analitik-produk', 'pembelian', '/admin/client/product-analytics'],
    ['barang-rusak', 'pembelian', '/admin/client/damaged-goods'],
    ['buku-bank', 'keuangan', '/admin/cash-bank/bank-book'],
    ['jurnal', 'keuangan', '/admin/general-ledger/journal-voucher'],
    ['tutup-bulan', 'keuangan', '/admin/company/period-end'],
    ['tutup-tahun', 'admin', '/admin/client/year-end'],
    ['aset-tetap', 'keuangan', '/admin/fixed-asset/fixed-asset'],
    ['coretax', 'keuangan', '/admin/company/efaktur-ctas'],
    ['neraca', 'keuangan', '/admin/report/balance-sheet'],
    ['buku-besar', 'keuangan', '/admin/report/general-ledger'],
    ['katalog-laporan', 'keuangan', '/admin/report/report'],
    ['karyawan-gaji', 'keuangan', `/admin/company/employee/${ids.employee}/edit`, { height: 1200, frameClicks: ['[role=tab]:has-text("Gaji bulanan")'] }],
    ['pencatatan-gaji', 'keuangan', '/admin/cash-bank/employee-payment/create', { height: 1300, frameClicks: ['button:has-text("Desember"), [role=combobox]:has-text("Desember"), .fi-select-input-btn:has-text("Desember")', '[role=option]:has-text("November")', 'button:has-text("Hitung penggajian")', '.fi-modal-window button:has-text("Konfirmasi")'], settle: 1500 }],
    ['laporan-penjual', 'keuangan', '/admin/report/unpaid-invoices-by-salesperson', { height: 1100 }],
    ['laporan-riwayat-po', 'keuangan', '/admin/report/purchase-order-history'],
    ['penjualan-saya', 'sales', '/admin/report/my-sales', { height: 1100 }],
    ['otorisasi', 'admin', '/admin/client/authorizations', { height: 1300 }],
    ['pengguna', 'admin', '/admin/company/user-company'],
    ['grup-akses', 'admin', '/admin/company/access-privilege'],
    ['kalender', 'admin', '/admin/company/calendar'],
    ['log-aktivitas', 'admin', '/admin/company/audit'],
    ['operasi', 'admin', '/admin/client/operations', { height: 1500 }],
    ['kesiapan-luncur', 'admin', '/admin/client/launch-readiness', { height: 1500 }],
    ['website', 'admin', '/admin/client/website'],
    ['akun-pembeli', 'admin', '/admin/client/buyer-accounts'],
    ['akun-gudang', 'admin', '/admin/client/warehouse-accounts'],
    ['preferensi', 'admin', '/admin/company/preferences'],

    ['ruang-kerja-sales', 'sales', '/admin', { settle: 1500 }],
    ['ruang-kerja-gudang', 'gudang', '/admin', { settle: 1500 }],
    ['pemenuhan-gudang', 'gudang', '/admin/client/fulfilment'],

    ['portal-beranda', 'buyer', '/portal', { height: 1400 }],
    ['portal-katalog', 'buyer', '/portal/catalogue'],
    ['portal-keranjang', 'buyer', '/portal/cart'],
    ['portal-pesanan', 'buyer', '/portal/orders'],
    ['portal-faktur', 'buyer', '/portal/invoices'],
    ['portal-klaim-form', 'buyer', `/portal/invoices/${ids.claimable}`, { height: 1300, clicks: ['button:has-text("Ajukan klaim")'], settle: 1200 }],
    ['portal-klaim', 'buyer', '/portal/claims'],
];

const logins = {
    admin: 'owner@example.test',
    keuangan: 'keuangan@example.test',
    marketing: 'marketing@example.test',
    sales: 'sales@example.test',
    pembelian: 'pembelian@example.test',
    gudang: 'gudang@example.test',
    buyer: 'buyer@example.test',
};

const executablePath = await fs.access('/opt/pw-browsers/chromium').then(() => '/opt/pw-browsers/chromium', () => undefined);
const browser = await chromium.launch({ headless: true, executablePath });
const contexts = new Map();
const viewport = { width: 1440, height: 900 };
// The named menu leaves a wide table less room: the window may grow this far so that every column shows.
const widest = 1760;

/** How many pixels of the screen in front are scrolled out of sight sideways (a wide table, mostly). */
const hiddenWidth = (page) => page.evaluate(() => {
    const frame = [...document.querySelectorAll('iframe')].find((f) => f.offsetParent !== null && f.getBoundingClientRect().height > 0);
    const doc = frame?.contentDocument ?? document;

    return Math.max(0, ...[...doc.querySelectorAll('.fi-page *')]
        .filter((el) => el.clientWidth > 0 && ['auto', 'scroll'].includes(el.ownerDocument.defaultView.getComputedStyle(el).overflowX))
        .map((el) => el.scrollWidth - el.clientWidth));
});

async function contextFor(who) {
    if (contexts.has(who)) return contexts.get(who);
    const context = await browser.newContext({ viewport, deviceScaleFactor: 1, locale: 'id-ID', colorScheme: 'light' });
    if (who !== null) {
        const page = await context.newPage();
        const loginPath = who === 'buyer' ? '/portal/login' : '/admin/login';
        await page.goto(`${base}${loginPath}`, { waitUntil: 'networkidle' });
        await page.fill('input[type=email]', logins[who]);
        await page.fill('input[type=password]', password);
        await page.click('button[type=submit]');
        await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 20000 });
        await page.close();
    }
    contexts.set(who, context);

    return context;
}

let failed = 0;
for (const [name, who, target, options = {}] of shots) {
    if (only.length && !only.includes(name)) continue;
    if (!target) {
        console.warn(`skip ${name}: nothing to open`);
        continue;
    }
    const context = await contextFor(who);
    const page = await context.newPage();
    // The workspace reopens the tabs saved in localStorage and stops at ten: each shot starts from a clean strip.
    await page.addInitScript(() => {
        if (window === window.top) {
            try {
                window.localStorage.clear();
            } catch {}
        }
    });
    try {
        const maxHeight = options.height ?? 1100;
        await page.setViewportSize({ width: viewport.width, height: maxHeight });
        const response = await page.goto(`${base}${target}`, { waitUntil: 'networkidle' });
        if (response && response.status() >= 400) throw new Error(`HTTP ${response.status()}`);
        for (const selector of options.clicks ?? []) {
            await page.locator(selector).first().click();
            await page.waitForTimeout(900);
        }
        // A click on the screen itself happens in the open tab's frame.
        for (const selector of options.frameClicks ?? []) {
            await page.waitForTimeout(1500);
            const frame = page.frames().find((f) => f !== page.mainFrame() && f.url().includes(target)) ?? page.mainFrame();
            await frame.locator(selector).first().click();
            await page.waitForTimeout(900);
        }
        await page.waitForTimeout(options.settle ?? 700);
        // Widen the window until nothing is cut off at the right; a table wider than the limit keeps its scroll.
        let width = viewport.width;
        const hidden = await hiddenWidth(page);
        if (hidden > 1 && width + hidden <= widest) {
            width += hidden;
            await page.setViewportSize({ width, height: maxHeight });
            await page.waitForTimeout(700);
        }
        // In the workspace the screen lives in the open tab's frame: cut the shot where its content ends.
        const content = await page.evaluate(() => {
            const frame = [...document.querySelectorAll('iframe')].find((f) => f.offsetParent !== null && f.getBoundingClientRect().height > 0);
            try {
                if (!frame) return document.documentElement.scrollHeight;
                // The page fills the frame at least; its last block says where the content really ends.
                const pageEl = frame.contentDocument.querySelector('.fi-page') ?? frame.contentDocument.body;
                const bottom = Math.max(...[...pageEl.querySelectorAll('*')].map((el) => el.getBoundingClientRect().bottom).filter((b) => b > 0), 0);

                return frame.getBoundingClientRect().top + bottom;
            } catch {
                return document.documentElement.scrollHeight;
            }
        });
        // The menu stands as high as the window: cut lower than it needs, its foot would be sliced through.
        const menu = await page.evaluate(() => {
            const list = document.querySelector('.ae-side-list');
            if (!list) return 0;

            return [...list.parentElement.children].reduce((sum, el) => sum + (el === list ? [...list.children].reduce((h, row) => h + row.getBoundingClientRect().height, 0) : el.getBoundingClientRect().height), 0) + 24;
        });
        const height = Math.max(Math.min(Math.ceil(content) + 24, maxHeight), Math.ceil(menu), 420);
        if (menu) {
            await page.setViewportSize({ width, height });
            await page.waitForTimeout(500);
        }
        const file = path.join(out, `${name}.jpg`);
        // A page that is mostly empty canvas (the sign-in pages) is cut around the element that matters.
        const box = options.focus ? await page.locator(options.focus).first().boundingBox() : null;
        const clip = box
            ? { x: Math.max(box.x - 200, 0), y: Math.max(box.y - 140, 0), width: Math.min(box.width + 400, viewport.width), height: box.height + 220 }
            : { x: 0, y: 0, width, height };
        await page.screenshot({ path: file, type: 'jpeg', quality: 82, clip, fullPage: true });
        console.log(`${name} ← ${target}${width > viewport.width ? ` (${width} px wide)` : hidden > 1 ? ` (${hidden} px scrolled)` : ''}`);
    } catch (e) {
        failed++;
        console.error(`FAILED ${name} (${target}): ${e.message.split('\n')[0]}`);
    } finally {
        await page.close();
    }
}
await browser.close();
process.exitCode = failed ? 1 : 0;
