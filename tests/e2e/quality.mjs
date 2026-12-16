// What a visitor gets besides the reviews: accessibility, what is stored and loaded, and how each layout looks.
// Run by: scripts/ci e2e. After a change meant to alter the look, take the new pictures from the failed run's artifact
// (out/e2e/look/new) into tests/e2e/look, and look at every one of them.
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { chromium } from 'playwright';
import { PNG } from 'pngjs';
import pixelmatch from 'pixelmatch';

const BASE = 'http://localhost:8080';
const seed = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const budget = JSON.parse(readFileSync(new URL('../budgets.json', import.meta.url), 'utf8')).page;
const axe = readFileSync(new URL('node_modules/axe-core/axe.min.js', import.meta.url), 'utf8');
const LOOK = new URL('look/', import.meta.url).pathname;
const NEW = 'out/e2e/look/new/', DIFF = 'out/e2e/look/diff/';
mkdirSync(NEW, { recursive: true });
mkdirSync(DIFF, { recursive: true });
const GIF = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');
const browser = await chromium.launch();
const failures = [];

async function open(width, hosts) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
    await context.route(url => url.protocol.startsWith('http') && url.origin !== BASE, route => {
        hosts?.add(new URL(route.request().url()).host);
        route.fulfill({ status: 200, contentType: 'image/gif', body: GIF });
    });
    return context.newPage();
}
async function show(page, path) {
    await page.goto(BASE + path, { waitUntil: 'load' });
    await page.waitForSelector('.wp-gr[data-exec="true"]', { state: 'attached', timeout: 15000 });
    await page.waitForTimeout(700);
}
async function test(name, fn) {
    const before = failures.length;
    try { await fn(); } catch (e) { failures.push(`${name}: ${e.message.split('\n')[0]}`); }
    console.log(`${failures.length === before ? 'PASS' : 'FAIL'} ${name}`);
}
// Serious and critical findings of axe inside one element: the rest of the page is the theme's.
async function accessible(page, where, inside) {
    await page.evaluate(axe);
    const found = await page.evaluate(sel => window.axe.run({ include: [[sel]] }, { resultTypes: ['violations'] }), inside);
    for (const v of found.violations.filter(v => v.impact === 'serious' || v.impact === 'critical')) {
        failures.push(`${where}: ${v.id} (${v.help}), ${v.nodes.length} times, first: ${v.nodes[0].html.slice(0, 160)} ${(v.nodes[0].any[0]?.message || '').slice(0, 160)}`);
    }
}

await test('widgets have no serious accessibility problem', async () => {
    const page = await open(1280);
    for (const { layout, look, path } of seed.pages) {
        await show(page, path);
        await accessible(page, `${layout} ${look}`, '.wp-gr');
    }
    await page.context().close();
});

await test('a visitor gets no cookie, nothing in local storage, and only Google photos from elsewhere', async () => {
    const hosts = new Set();
    const page = await open(1280, hosts);
    for (const { path } of seed.pages) await show(page, path);
    const cookies = await page.context().cookies();
    if (cookies.length) failures.push('cookies: ' + cookies.map(c => c.name).join(', '));
    const kept = await page.evaluate(() => Object.keys(localStorage));
    if (kept.length) failures.push('local storage: ' + kept.join(', '));
    const others = [...hosts].filter(h => h !== 'lh3.googleusercontent.com' && h !== 'secure.gravatar.com');
    if (others.length) failures.push('contacted: ' + others.join(', '));
    await page.context().close();
});

await test('a page loads what its widget needs, and nothing without one', async () => {
    const page = await open(1280);
    let ours = [];
    page.on('response', r => { if (r.url().includes('/plugins/reviews-showcase-google-places/')) ours.push(r); });
    await page.goto(BASE + seed.plain, { waitUntil: 'load' });
    if (ours.length) failures.push('a page without a widget loads ' + ours.map(r => new URL(r.url()).pathname.split('/').pop()).join(', '));
    for (const { layout, look, path } of seed.pages.filter(p => p.look === 'light')) {
        ours = [];
        // A layout shift is counted from the first paint on.
        await page.addInitScript(() => { window.shift = 0; new PerformanceObserver(l => l.getEntries().forEach(e => { window.shift += e.value; })).observe({ type: 'layout-shift', buffered: true }); });
        await show(page, path);
        let bytes = 0;
        for (const r of ours) if (/\.(js|css)(\?|$)/.test(r.url())) bytes += (await r.body()).length;
        const shift = await page.evaluate(() => window.shift);
        console.log(`  ${layout}: ${ours.length} files, ${bytes} bytes of scripts and styles, layout shift ${shift.toFixed(3)}`);
        if (bytes > budget.bytes) failures.push(`${layout} loads ${bytes} bytes of scripts and styles, the budget is ${budget.bytes}`);
        if (ours.length > budget.files) failures.push(`${layout} loads ${ours.length} files, the budget is ${budget.files}`);
        if (shift > budget.shift) failures.push(`${layout} moves the page while it loads: ${shift.toFixed(3)}, the budget is ${budget.shift}`);
    }
    await page.context().close();
});

await test('every layout looks as it did', async () => {
    const shots = [];
    for (const p of seed.pages) {
        for (const width of p.look === 'light' ? [375, 768, 1280] : [375, 1280]) shots.push({ ...p, width, dir: 'ltr' });
        if (p.look === 'light') for (const width of [375, 1280]) shots.push({ ...p, width, dir: 'rtl' });
    }
    for (const { layout, look, path, width, dir } of shots) {
        const name = `${layout}-${look}-${width}${dir === 'rtl' ? '-rtl' : ''}.png`;
        const page = await open(width);
        await page.goto(BASE + path + (dir === 'rtl' ? '&rsgp_test_rtl=1' : ''), { waitUntil: 'load' });
        await page.waitForSelector('.wp-gr[data-exec="true"]', { state: 'attached', timeout: 15000 });
        // One font whatever the theme, and the badge's phrases, which change by themselves, left blank.
        await page.addStyleTag({ content: '*{font-family:Arial,"Liberation Sans",sans-serif!important} .rpi-badge-feed{visibility:hidden!important}' });
        // Whatever the theme draws beside or over the widget, such as its search button, is not ours.
        await page.evaluate(sel => {
            for (let e = document.querySelector(sel); e && e !== document.body; e = e.parentElement) {
                for (const other of e.parentElement.children) if (other !== e) other.style.setProperty('opacity', '0', 'important');
            }
        }, layout === 'badge' ? '.rpi-badge' : '.wp-gr');
        await page.waitForTimeout(1000);
        const got = await page.locator(layout === 'badge' ? '.rpi-badge' : '.wp-gr').first().screenshot({ animations: 'disabled' });
        await page.context().close();
        if (!existsSync(LOOK + name)) {
            writeFileSync(NEW + name, got);
            failures.push(`${name} has no picture to compare with`);
            continue;
        }
        const a = PNG.sync.read(readFileSync(LOOK + name)), b = PNG.sync.read(got);
        if (a.width !== b.width || a.height !== b.height) {
            writeFileSync(NEW + name, got);
            failures.push(`${name} is ${b.width} by ${b.height}, was ${a.width} by ${a.height}`);
            continue;
        }
        const diff = new PNG({ width: a.width, height: a.height });
        const off = pixelmatch(a.data, b.data, diff.data, a.width, a.height, { threshold: 0.15 }) / (a.width * a.height);
        if (off > 0.002) {
            writeFileSync(NEW + name, got);
            writeFileSync(DIFF + name, PNG.sync.write(diff));
            failures.push(`${name} looks different in ${(off * 100).toFixed(2)}% of its pixels`);
        }
    }
});

await test('the admin pages have no serious accessibility problem', async () => {
    const page = await open(1280);
    await page.goto(BASE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    for (const path of ['page=grw', 'page=grw-places', 'page=grw-badge', 'page=grw-widget', 'page=grw-settings', 'page=grw-settings&grw_tab=google', 'page=grw-settings&grw_tab=advance', 'page=grw-support']) {
        await page.goto(`${BASE}/wp-admin/admin.php?${path}`, { waitUntil: 'load' });
        await page.waitForTimeout(2500);
        await accessible(page, path, '#wpbody-content');
    }
    await page.context().close();
});

await browser.close();
if (failures.length) {
    console.log('\n' + failures.length + ' failure(s):\n  ' + failures.join('\n  '));
    process.exit(1);
}
