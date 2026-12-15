// Builds dist/: scripts (bundled, minified), styles, the icon sprite and a manifest of content hashes.
import { build } from 'esbuild';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, readdirSync, mkdirSync, rmSync } from 'node:fs';

const src = 'resources/assets';
const out = 'dist';
rmSync(out, { recursive: true, force: true });
mkdirSync(out);

await build({
    entryPoints: { reader: `${src}/reader.js`, editor: `${src}/editor.js`, manager: `${src}/manager.js`, settings: `${src}/settings.js` },
    bundle: true,
    minify: true,
    format: 'iife',
    target: ['es2022'],
    outdir: out,
    legalComments: 'external',
    logLevel: 'warning',
});

// Styles: base (scoped reset and controls) + reader; the editor and manager add theirs
writeFileSync(`${out}/guide.css`, [`${src}/base.css`, `${src}/reader.css`].map((f) => readFileSync(f, 'utf8')).join('\n'));
writeFileSync(`${out}/editor.css`, readFileSync(`${src}/editor.css`, 'utf8'));
writeFileSync(`${out}/app-pages.css`, readFileSync(`${src}/app-pages.css`, 'utf8'));

// Icons: only the ones the guide uses, as one SVG sprite (Bootstrap Icons, MIT)
const used = new Set();
for (const dir of ['resources/views', src]) {
    const walk = (d) => readdirSync(d, { withFileTypes: true }).forEach((e) => {
        const p = `${d}/${e.name}`;
        if (e.isDirectory()) return walk(p);
        for (const m of readFileSync(p, 'utf8').matchAll(/(?:bi-|icon name="|icon\(')([a-z0-9-]+)/g)) used.add(m[1].replace(/^bi-/, ''));
    });
    walk(dir);
}
const symbols = [...used].sort().flatMap((name) => {
    let svg;
    try {
        svg = readFileSync(`node_modules/bootstrap-icons/icons/${name}.svg`, 'utf8');
    } catch {
        console.warn(`icon not found: ${name}`);
        return [];
    }
    const body = svg.replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '');
    return [`<symbol id="${name}" viewBox="0 0 16 16">${body.trim()}</symbol>`];
});
writeFileSync(`${out}/icons.svg`, `<svg xmlns="http://www.w3.org/2000/svg">${symbols.join('')}</svg>`);
// One notice file for the bundled open-source code and icons
const legal = readdirSync(out).filter((f) => f.endsWith('.LEGAL.txt'));
writeFileSync(`${out}/LICENSES.txt`, ['Bootstrap Icons (https://icons.getbootstrap.com), MIT License, Copyright (c) 2019-2024 The Bootstrap Authors',
    ...new Set(legal.map((f) => readFileSync(`${out}/${f}`, 'utf8').trim()))].join('\n\n') + '\n');
legal.forEach((f) => rmSync(`${out}/${f}`));

const manifest = {};
for (const file of readdirSync(out)) {
    manifest[file] = createHash('sha256').update(readFileSync(`${out}/${file}`)).digest('hex').slice(0, 12);
}
writeFileSync(`${out}/manifest.json`, JSON.stringify(manifest, null, 2));
console.log(`dist: ${Object.keys(manifest).length} files, ${symbols.length} icons`);
