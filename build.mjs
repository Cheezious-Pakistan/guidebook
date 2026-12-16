// Builds dist/: scripts (bundled, minified), styles, the icon sprite and a manifest of content hashes.
import { build } from 'esbuild';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, readdirSync, mkdirSync, rmSync } from 'node:fs';

const src = 'resources/assets';
const out = 'dist';
rmSync(out, { recursive: true, force: true });
mkdirSync(out);

const result = await build({
    entryPoints: { reader: `${src}/reader.js`, editor: `${src}/editor.js`, manager: `${src}/manager.js`, settings: `${src}/settings.js` },
    bundle: true,
    minify: true,
    format: 'iife',
    target: ['es2022'],
    outdir: out,
    // Notices stay inside the bundles: some Dockerfiles delete every *.txt
    legalComments: 'eof',
    metafile: true,
    logLevel: 'warning',
});

/*
 * Size rules: a block marked "/* fit: phone narrow *\/" before its @media also applies when the
 * guide itself is that size (measured by fitLayout in ui.js), so a guide squeezed by an app's wide
 * sidebar gets the narrow layout even on a wide screen. The @media stays for the first paint.
 */
function withSizeRules(css) {
    const marker = /\/\* fit: ([a-z ]+) \*\/\s*@media[^{]+\{/g;
    let out = '';
    let last = 0;
    let match;

    while ((match = marker.exec(css))) {
        let depth = 1;
        let end = match.index + match[0].length;
        for (; end < css.length && depth > 0; end++) depth += css[end] === '{' ? 1 : css[end] === '}' ? -1 : 0;

        const sizes = match[1].trim().split(/\s+/);
        const prefixes = sizes.map((size) => `.guide-root[data-guide-size="${size}"]`);
        const body = css.slice(match.index + match[0].length, end - 1).replace(/\/\*[\s\S]*?\*\//g, '');
        if (/@/.test(body)) throw new Error('fit blocks cannot hold other at-rules');
        const copy = body.replace(/([^{}]+)\{([^{}]*)\}/g, (rule, selectors, decls) =>
            `${selectors.split(',').map((sel) => sel.trim()).filter(Boolean).flatMap((sel) => prefixes.map((p) => `${p} ${sel}`)).join(',\n')} {${decls}}\n\n`);

        out += `${css.slice(last, end)}\n\n/* The same, when the guide itself is ${sizes.join(' or ')} sized */\n${copy.trim()}\n`;
        last = end;
        marker.lastIndex = end;
    }

    return out + css.slice(last);
}

// Styles: base (scoped reset and controls) + reader; the editor and manager add theirs
writeFileSync(`${out}/guide.css`, withSizeRules([`${src}/base.css`, `${src}/reader.css`].map((f) => readFileSync(f, 'utf8')).join('\n')));
writeFileSync(`${out}/editor.css`, withSizeRules(readFileSync(`${src}/editor.css`, 'utf8')));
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
writeFileSync(`${out}/icons.svg`, `<svg xmlns="http://www.w3.org/2000/svg"><!-- Bootstrap Icons (https://icons.getbootstrap.com), MIT License, Copyright (c) 2019-2024 The Bootstrap Authors -->${symbols.join('')}</svg>`);

/*
 * THIRD-PARTY-NOTICES.md: the license of every package that ended up in the bundles (from
 * esbuild's metafile) and of the icons, so the notices travel with the built files.
 */
const bundled = new Set(['bootstrap-icons']);
for (const input of Object.keys(result.metafile.inputs)) {
    const match = input.match(/node_modules\/((?:@[^/]+\/)?[^/]+)\//);
    if (match) bundled.add(match[1]);
}
const notices = [...bundled].sort().map((name) => {
    const dir = `node_modules/${name}`;
    const meta = JSON.parse(readFileSync(`${dir}/package.json`, 'utf8'));
    const file = readdirSync(dir).find((f) => /^(licen[cs]e|copying)(\.(md|txt))?$/i.test(f));
    const text = file ? readFileSync(`${dir}/${file}`, 'utf8').trim() : `License: ${meta.license}`;
    return `## ${name} ${meta.version} (${meta.license})\n\n\`\`\`\n${text}\n\`\`\`\n`;
});
writeFileSync('THIRD-PARTY-NOTICES.md', `# Third-party notices\n\nThe built files in dist/ include the following open-source packages.\n\n${notices.join('\n')}`);

const manifest = {};
for (const file of readdirSync(out)) {
    manifest[file] = createHash('sha256').update(readFileSync(`${out}/${file}`)).digest('hex').slice(0, 12);
}
writeFileSync(`${out}/manifest.json`, JSON.stringify(manifest, null, 2));
console.log(`dist: ${Object.keys(manifest).length} files, ${symbols.length} icons`);
