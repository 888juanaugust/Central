# The Central user guide

`central-panduan.pdf` is the user guide of Central, in Bahasa Indonesia: Bagian I (what the
system is, the roles, the rules), Bagian II (each piece of work as a use case, with screens),
Bagian III (the technical framework) and the appendices. This folder holds its source, and
the PDF is rebuilt from it.

| Where | What |
|---|---|
| `src/NN-name.md` | One chapter per file, ordered by its number: 01–09 Bagian I, 10–29 Bagian II, 30–39 Bagian III, 40 and up the appendices. The first line is `# NN. Title`. |
| `img/*.jpg` | Screenshots, taken from demo data by `npm run guide:shots`. Never edit them by hand. |
| `diagrams/*.svg` | The diagrams, plain SVG in the DESIGN.md palette, set inline so their text is Geist. |
| `guide.css` | The print stylesheet: A4, Geist, the cover, the part openers, callouts, tables. |
| `../../tools/guide/build.mjs` | Markdown to PDF through Chromium (`npm run guide`). |
| `../../tools/guide/capture.mjs` | The screenshots (`npm run guide:shots`). |
| `../../app/Client/Seeders/Demo/GuideScenarioSeeder.php` | The demo working day the screenshots show. |

## Writing

- Plain Markdown. A quote that opens with `**Aturan**`, `**Perhatian**` or `**Tips**` is set as
  a callout; a numbered list is set as steps.
- A screenshot is `![Gambar: caption](img/<name>.jpg)` on its own line; a diagram is
  `![caption](diagrams/<name>.svg)`. Both are numbered per chapter (Gambar 13.2).
- Examples use the demo company only: Acme Trading, Northwind Workshop, Globex Distribution,
  the `…@example.test` logins. Never a real customer, a real staff address, a password or the
  production server's address.
- Describe what the code does. Where the code and a spec disagree, the guide follows the code.

## Rebuilding

The PDF only:

```
npm run guide            # fails on a missing image
npm run guide -- --draft # builds anyway, with a placeholder for what is missing
```

New screenshots, on a development database only (never production):

```
php artisan erp:install --demo --fresh   # or any database holding only the demo company
php artisan db:seed --class="App\Client\Seeders\Demo\GuideScenarioSeeder"
php artisan serve --port 8000 &
npm run guide:shots                      # or: npm run guide:shots -- workspace pesanan-daftar
npm run guide
```

The scenario adds one demo login per role (`owner@`, `keuangan@`, `marketing@`, `sales@`,
`pembelian@`, `gudang@` and the buyer `buyer@example.test`, password `password`), switches the
company to Indonesian, and lays down a working day counted back from today: orders at every
step (awaiting approval, reserved, split across two cabang, delivered and invoiced, overdue for
delivery), invoices past the notice and freeze days, claims of each kind, a collection promise,
a tanda terima faktur, a purchase order half received, today's count sheet, a buyer with a cart
and a second price file waiting in its preview. Every document goes through the same services
the screens use. It refuses to run in production and runs once.

The diagrams are plain SVG files; change them there.
