#!/usr/bin/env node
/**
 * Builds the user guide: docs/guide/src/*.md (Bahasa Indonesia) into
 * docs/guide/central-panduan.pdf, through Chromium's page.pdf().
 *
 *   npm run guide            build; fails on a missing screenshot or diagram
 *   npm run guide -- --draft build anyway, with a placeholder for what is missing
 *
 * Chapters are ordered by their file name; the number before the dash
 * places them in a part (01–09 Bagian I, 10–29 Bagian II, 30–39 Bagian III,
 * 40 and up Lampiran). The first heading of a file is "# <n>. <title>".
 * Images are img/<name>.jpg (screenshots, from `npm run guide:shots`) or
 * diagrams/<name>.svg; a quote that opens with **Aturan:**, **Perhatian:**
 * or **Tips:** is set as a callout. The table of contents gets its page
 * numbers from a first pass: each heading leaves an invisible mark that
 * pdftotext finds, and the second pass prints without the marks.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { Marked } from 'marked';
import { chromium } from 'playwright';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const guide = path.join(root, 'docs/guide');
const work = path.join(guide, '.build');
const output = path.join(guide, 'central-panduan.pdf');
const draft = process.argv.includes('--draft');

const parts = [
    { from: 1, to: 9, label: 'Bagian I', title: 'Gambaran sistem', lede: 'Apa itu Central, siapa memakainya, aturan yang selalu berlaku, dan alur besar dari pesanan sampai uang masuk.' },
    { from: 10, to: 29, label: 'Bagian II', title: 'Panduan penggunaan', lede: 'Setiap pekerjaan sebagai satu kasus: siapa melakukannya, kapan, langkah demi langkah di layar, apa yang bisa ditolak sistem, dan dokumen apa yang dihasilkan.' },
    { from: 30, to: 39, label: 'Bagian III', title: 'Kerangka teknis', lede: 'Bagaimana sistem disusun dan dijaga: arsitektur, aturan data yang tidak boleh dilanggar, keamanan, operasi, dan cara mengembangkannya.' },
    { from: 40, to: 99, label: 'Lampiran', title: 'Lampiran', lede: 'Rujukan cepat: hak akses per peran, perintah dan jadwalnya, daftar layar, dan daftar periksa peluncuran.' },
];

const escape = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const slug = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60);
const exists = (p) => fs.access(p).then(() => true, () => false);

/** Resolves an image reference against docs/guide; a screenshot may be named .png or .jpg in the text. */
async function resolveImage(href) {
    const clean = href.replace(/^\.\//, '').replace(/^\.\.\//, '');
    const candidates = [clean];
    if (/\.(png|jpe?g)$/i.test(clean)) {
        const stem = clean.replace(/\.(png|jpe?g)$/i, '');
        candidates.push(`${stem}.jpg`, `${stem}.png`, `${stem}.jpeg`);
    }
    for (const c of candidates) {
        const file = path.join(guide, c);
        if (!(await exists(file))) continue;
        // A diagram goes in inline, so its text is set in the page's Geist; an <img> could not reach the font.
        if (c.endsWith('.svg')) return { svg: (await fs.readFile(file, 'utf8')).replace(/<\?xml[^>]*>\s*/, '').replace(/<!--[\s\S]*?-->\s*/g, '') };

        return { url: pathToFileURL(file).href, width: jpegWidth(await fs.readFile(file)) };
    }

    return null;
}

const missing = new Set();

/** A JPEG's pixel width, from its frame header; null for anything else. */
function jpegWidth(bytes) {
    if (bytes[0] !== 0xff || bytes[1] !== 0xd8) return null;
    for (let i = 2; i < bytes.length - 9; ) {
        if (bytes[i] !== 0xff) return null;
        const marker = bytes[i + 1];
        if (marker >= 0xc0 && marker <= 0xc3) return bytes.readUInt16BE(i + 7);
        i += 2 + bytes.readUInt16BE(i + 2);
    }

    return null;
}

// Screenshots are taken 1440 px wide; a narrower one keeps the same scale on the page.
const SHOT_WIDTH = 1440;

/** One chapter: its number, title, sections and HTML. */
async function renderChapter(file, withMarks, pages) {
    const source = await fs.readFile(path.join(guide, 'src', file), 'utf8');
    const fileNumber = Number.parseInt(file, 10);
    const headings = [];
    const images = new Map();
    let chapter = { number: fileNumber, title: file, id: `c${fileNumber}` };
    let figure = 0;
    const used = new Set();

    // Images are resolved before rendering, since marked's renderer is synchronous.
    for (const match of source.matchAll(/!\[[^\]]*\]\(([^)\s]+)/g)) {
        if (!images.has(match[1])) images.set(match[1], await resolveImage(match[1]));
    }

    const mark = (id) => (withMarks ? `<span class="page-mark">QQMARK${id}QQ</span>` : '');
    const marked = new Marked({ gfm: true });
    marked.use({
        renderer: {
            heading({ tokens, depth, text }) {
                const inline = this.parser.parseInline(tokens);
                if (depth === 1) {
                    const m = text.match(/^(\d+)\.\s*(.*)$/);
                    chapter = { number: m ? Number(m[1]) : fileNumber, title: m ? m[2] : text, id: `c${fileNumber}` };
                    const title = m ? inline.replace(/^\s*\d+\.\s*/, '') : inline;

                    return `<h1 id="${chapter.id}">${mark(chapter.id)}<span class="num">${chapter.number}</span>${title}</h1>\n`;
                }
                let id = `${chapter.id}-${slug(text)}`;
                while (used.has(id)) id += '-x';
                used.add(id);
                if (depth === 2) headings.push({ id, title: text.replace(/`/g, '') });

                return `<h${depth} id="${id}">${depth === 2 ? mark(id) : ''}${inline}</h${depth}>\n`;
            },
            paragraph({ tokens }) {
                const meaningful = tokens.filter((t) => !(t.type === 'text' && t.raw.trim() === '') && t.type !== 'br');
                if (meaningful.length === 1 && meaningful[0].type === 'image') {
                    const img = meaningful[0];
                    const src = images.get(img.href);
                    const caption = img.text.replace(/^Gambar\s*[:.]?\s*/i, '');
                    const isDiagram = img.href.includes('diagrams/');
                    figure++;
                    const label = `Gambar ${chapter.number}.${figure}`;
                    if (!src) {
                        missing.add(img.href);

                        return `<figure class="missing"><div style="border:1px dashed #a11d1d;border-radius:10px;padding:12mm;color:#a11d1d;font-size:9pt">Belum tersedia: ${escape(img.href)}</div><figcaption><b>${label}</b>${escape(caption)}</figcaption></figure>\n`;
                    }

                    const scale = src.width && src.width < SHOT_WIDTH ? ` style="width:${((src.width / SHOT_WIDTH) * 100).toFixed(1)}%"` : '';
                    const art = src.svg ?? `<img src="${src.url}" alt="${escape(caption)}"${scale}>`;

                    return `<figure class="${isDiagram ? 'diagram' : 'shot'}">${art}<figcaption><b>${label}</b>${escape(caption)}</figcaption></figure>\n`;
                }

                return `<p>${this.parser.parseInline(tokens)}</p>\n`;
            },
            blockquote({ tokens, text }) {
                const head = text.trim().toLowerCase();
                const kind = head.startsWith('**aturan') ? 'aturan' : head.startsWith('**perhatian') ? 'perhatian' : head.startsWith('**tips') ? 'tips' : 'catatan';

                return `<blockquote class="callout-${kind}">${this.parser.parse(tokens)}</blockquote>\n`;
            },
            image({ href, text }) {
                const src = images.get(href);
                if (!src) {
                    missing.add(href);

                    return `[${escape(text)}]`;
                }

                return src.svg ?? `<img src="${src.url}" alt="${escape(text)}">`;
            },
        },
    });

    // A table whose header row is empty (the use-case cards: Aktor, Pemicu…) is set without one.
    const html = marked.parse(source).replace(/<thead>\s*<tr>(?:\s*<th[^>]*>\s*<\/th>)+\s*<\/tr>\s*<\/thead>/g, '');

    return { file, ...chapter, headings, html };
}

function partOf(number) {
    return parts.find((p) => number >= p.from && number <= p.to) ?? parts[parts.length - 1];
}

async function fontFaces() {
    // The static cuts, not the variable font: Chromium embeds a variable font in a PDF as Type 3 glyphs, several times larger.
    const face = (family, pkg, stem, weight) =>
        ['latin', 'latin-ext']
            .map((range) => `@font-face{font-family:"${family}";font-style:normal;font-weight:${weight};font-display:block;src:url("${pathToFileURL(path.join(root, 'node_modules', pkg, 'files', `${stem}-${range}-${weight}-normal.woff2`)).href}") format("woff2");}`)
            .join('\n');

    return [
        ...[400, 500, 600, 700].map((w) => face('Geist', '@fontsource/geist', 'geist', w)),
        ...[400, 500].map((w) => face('Geist Mono', '@fontsource/geist-mono', 'geist-mono', w)),
    ].join('\n');
}

async function buildDocument(withMarks, pages) {
    const files = (await fs.readdir(path.join(guide, 'src'))).filter((f) => /^\d+.*\.md$/.test(f)).sort();
    const chapters = [];
    for (const file of files) chapters.push(await renderChapter(file, withMarks, pages));

    const logo = pathToFileURL(path.join(root, 'public/images/logo-dark.svg')).href;
    const page = (id) => (pages[id] ? String(pages[id]) : '00');
    const today = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date());

    let toc = '<section class="toc"><h1>Daftar isi</h1>';
    let body = '';
    let current = null;
    for (const chapter of chapters) {
        const part = partOf(chapter.number);
        if (part !== current) {
            current = part;
            const partId = `part-${slug(part.label)}`;
            if (toc.endsWith('</ol>') === false && toc.includes('<ol>')) toc += '</ol>';
            toc += `<div class="toc-part">${escape(part.label === part.title ? part.label : `${part.label} · ${part.title}`)}</div><ol>`;
            const inPart = chapters.filter((c) => partOf(c.number) === part);
            body += `<section class="opener" id="${partId}"><h1>${part.label === part.title ? '' : `<span>${escape(part.label)}</span>`}${escape(part.title)}</h1><p>${escape(part.lede)}</p><ul>${inPart
                .map((c) => `<li>${c.number}. ${escape(c.title)}</li>`)
                .join('')}</ul></section>`;
        }
        toc += `<li class="toc-chapter"><a href="#${chapter.id}"><span class="toc-title">${chapter.number}. ${escape(chapter.title)}</span><span class="toc-dots"></span><span class="toc-page">${page(chapter.id)}</span></a></li>`;
        for (const h of chapter.headings) {
            toc += `<li class="toc-section"><a href="#${h.id}"><span class="toc-title">${escape(h.title)}</span><span class="toc-dots"></span><span class="toc-page">${page(h.id)}</span></a></li>`;
        }
        body += `<section class="chapter">${chapter.html}</section>`;
    }
    toc += '</ol></section>';

    const cover = `<section class="cover">
<img class="cover-mark" src="${logo}" alt="">
<h1>Panduan Central</h1>
<p class="cover-lede">Sistem perusahaan CV Javaindo, dari pesanan sampai uang masuk: siapa melakukan apa, langkah demi langkah di layar, dan kerangka yang menjaganya.</p>
<div class="cover-parts">
<div><strong>Gambaran sistem</strong>Peran, aturan bisnis, alur besar, istilah.</div>
<div><strong>Panduan penggunaan</strong>Kasus per kasus untuk setiap peran, dengan layar dari data demo.</div>
<div><strong>Kerangka teknis</strong>Arsitektur, aturan data, keamanan, operasi, pengembangan.</div>
</div>
<div class="cover-foot"><span>Untuk staf, pemilik dan pengembang Central</span><span>Edisi ${escape(today)}</span></div>
</section>`;

    const css = await fs.readFile(path.join(guide, 'guide.css'), 'utf8');

    return {
        chapters,
        html: `<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Panduan Central</title><style>${await fontFaces()}\n${css}</style></head><body>${cover}${toc}${body}</body></html>`,
    };
}

async function print(browser, html, file, final) {
    const htmlFile = path.join(work, 'guide.html');
    await fs.writeFile(htmlFile, html);
    const page = await browser.newPage();
    await page.goto(pathToFileURL(htmlFile).href, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.pdf({ path: file, preferCSSPageSize: true, printBackground: true, outline: final });
    await page.close();
}

await fs.mkdir(work, { recursive: true });
const executablePath = await exists('/opt/pw-browsers/chromium') ? '/opt/pw-browsers/chromium' : undefined;
const browser = await chromium.launch({ headless: true, executablePath });
try {
    // Pass 1: find the page of every heading.
    const first = await buildDocument(true, {});
    const pass1 = path.join(work, 'pass1.pdf');
    await print(browser, first.html, pass1, false);
    const text = execFileSync('pdftotext', ['-layout', pass1, '-'], { encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });
    const pages = {};
    text.split('\f').forEach((pageText, i) => {
        for (const m of pageText.matchAll(/QQMARK([\w-]+?)QQ/g)) pages[m[1]] ??= i + 1;
    });

    // Pass 2: the same document with the page numbers and without the marks.
    const second = await buildDocument(false, pages);
    await print(browser, second.html, output, true);

    const info = execFileSync('pdfinfo', [output], { encoding: 'utf8' });
    const count = info.match(/Pages:\s+(\d+)/)?.[1];
    const size = (await fs.stat(output)).size;
    const unplaced = second.chapters.filter((c) => !pages[c.id]).map((c) => c.file);
    console.log(`${path.relative(root, output)}: ${count} pages, ${(size / 1024 / 1024).toFixed(1)} MB, ${second.chapters.length} chapters`);
    if (unplaced.length) console.warn(`no page found for: ${unplaced.join(', ')}`);
    if (missing.size) {
        console.error(`missing images:\n  ${[...missing].join('\n  ')}`);
        if (!draft) process.exitCode = 1;
    }
} finally {
    await browser.close();
}
