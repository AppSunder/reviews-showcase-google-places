// Builds the shipped scripts in assets/dist from the readable sources in assets/src.
// The vendored rpi library (assets/src/vendor) is minified the same way, and loaded as its own script before ours.
// Styles: our CSS first, then the vendored rpi CSS, minified, with the RTL copy made by rtlcss.
// Run: npm run build. The build fails on any syntax error.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { transform } from 'esbuild';
import rtlcss from 'rtlcss';

const targets = [
    // Order matters: the files share one global scope, as they did in the upstream bundle.
    { out: 'assets/dist/js/admin-main.js', src: ['admin-main', 'admin-model', 'admin-steps', 'admin-badge', 'admin-themes'] },
    { out: 'assets/dist/js/public-main.js', src: ['public-main'] },
];

for (const t of targets) {
    const ours = t.src.map(name => readFileSync(`assets/src/js/${name}.js`, 'utf8')).join('\n;\n');
    const { code } = await transform(ours, { minify: true, target: 'es2017', legalComments: 'none' });
    writeFileSync(t.out, code + '\n');
    console.log(`${t.out}: ${code.length} bytes`);
}

mkdirSync('assets/dist/vendor', { recursive: true });
for (const name of ['rpi-admin', 'rpi-public']) {
    const src = readFileSync(`assets/src/vendor/${name}.js`, 'utf8');
    const { code } = await transform(src, { minify: true, target: 'es2017', legalComments: 'inline' });
    writeFileSync(`assets/dist/vendor/${name}.js`, code + '\n');
    console.log(`assets/dist/vendor/${name}.js: ${code.length} bytes`);
}

const styles = [
    { out: 'assets/dist/css/admin-main', src: 'admin-main', vendor: 'rpi-admin' },
    { out: 'assets/dist/css/public-main', src: 'public-main', vendor: 'rpi-public' },
];
for (const t of styles) {
    // Our rules first, the vendor rules after: the cascade order the stylesheets have always had.
    const css = readFileSync(`assets/src/css/${t.src}.css`, 'utf8') + '\n' + readFileSync(`assets/src/vendor/${t.vendor}.css`, 'utf8');
    const opts = { loader: 'css', minify: true, legalComments: 'inline' };
    const { code } = await transform(css, opts);
    // rtlcss reads its /*rtl:ignore*/ directives from comments, which minifying would drop: flip first, then minify.
    const rtl = await transform(rtlcss.process(css), opts);
    writeFileSync(`${t.out}.css`, code);
    writeFileSync(`${t.out}-rtl.css`, rtl.code);
    console.log(`${t.out}.css: ${code.length} bytes, -rtl.css: ${rtl.code.length} bytes`);
}
