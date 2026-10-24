// Builds the shipped scripts in assets/7.2 from the readable sources in assets/src.
// The vendored rpi library (assets/src/vendor) is minified the same way, and loaded as its own script before ours.
// Run: npm run build. The build fails on any syntax error.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { transform } from 'esbuild';

const targets = [
    // Order matters: the files share one global scope, as they did in the 7.2 bundle.
    { out: 'assets/7.2/js/admin-main.js', src: ['admin-main', 'admin-model', 'admin-steps', 'admin-badge', 'admin-themes'] },
    { out: 'assets/7.2/js/public-main.js', src: ['public-main'] },
];

for (const t of targets) {
    const ours = t.src.map(name => readFileSync(`assets/src/js/${name}.js`, 'utf8')).join('\n;\n');
    const { code } = await transform(ours, { minify: true, target: 'es2017', legalComments: 'none' });
    writeFileSync(t.out, code + '\n');
    console.log(`${t.out}: ${code.length} bytes`);
}

mkdirSync('assets/7.2/vendor', { recursive: true });
for (const name of ['rpi-admin', 'rpi-public']) {
    const src = readFileSync(`assets/src/vendor/${name}.js`, 'utf8');
    const { code } = await transform(src, { minify: true, target: 'es2017', legalComments: 'inline' });
    writeFileSync(`assets/7.2/vendor/${name}.js`, code + '\n');
    console.log(`assets/7.2/vendor/${name}.js: ${code.length} bytes`);
}
