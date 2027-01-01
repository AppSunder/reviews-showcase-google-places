// Browser smoke test: every widget layout as a visitor and every admin page as an administrator.
// Run with: scripts/ci e2e
import { mkdirSync, readFileSync } from 'node:fs';
import * as engines from 'playwright';

const BASE = 'http://localhost:8080';
const pages = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const GIF = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');
const SHOTS = new URL('../../out/e2e/', import.meta.url).pathname;
mkdirSync(SHOTS, { recursive: true });

const failures = [];
const browser = await engines[process.env.BROWSER || 'chromium'].launch();

// Nothing leaves the machine: other hosts get a blank image and are remembered.
async function open(external) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-AU' });
    await context.route(url => url.protocol.startsWith('http') && url.origin !== BASE, route => {
        external.add(new URL(route.request().url()).host);
        route.fulfill({ status: 200, contentType: 'image/gif', body: GIF });
    });
    return context;
}

function watch(page, label) {
    page.on('console', m => { if (m.type() === 'error') failures.push(`${label()}: console error: ${m.text()}`); });
    page.on('pageerror', e => {
        // Our public scripts do not use jQuery: an optimiser that loads a builder's scripts before it is not our failure.
        if (process.env.VISITOR_ONLY && e.message.includes('jQuery is not defined')) return console.log(`note ${label()}: ${e.message}`);
        failures.push(`${label()}: script error: ${e.message}`);
    });
    page.on('response', r => { if (r.url().startsWith(BASE) && r.status() >= 400) failures.push(`${label()}: HTTP ${r.status()} ${r.url()}`); });
}

async function step(name, page, fn) {
    const before = failures.length;
    try {
        await fn();
        const text = await page.locator('body').innerText();
        const bad = text.match(/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|critical error on this website)/);
        if (bad) failures.push(`${name}: the page shows "${bad[0]}"`);
    } catch (e) {
        failures.push(`${name}: ${e.message.split('\n')[0]}`);
    }
    if (failures.length > before) {
        const said = await page.locator('body').innerText().catch(() => '');
        failures.push(`${name}: the page says: ${said.trim().replace(/\s+/g, ' ').slice(0, 300)}`);
    }
    if (failures.length > before) await page.screenshot({ path: `${SHOTS}${name.replace(/\W+/g, '-')}.png`, fullPage: true }).catch(() => {});
    console.log(`${failures.length === before ? 'PASS' : 'FAIL'} ${name}`);
}

// ---- visitor
{
    const external = new Set();
    const context = await open(external);
    const page = await context.newPage();
    let current = '';
    watch(page, () => current);
    for (const { layout, path } of pages) {
        current = `visitor ${layout}`;
        await step(current, page, async () => {
            await page.goto(BASE + path, { waitUntil: 'load' });
            // The script marks each widget once it has set it up.
            await page.locator('.wp-gr[data-exec="true"]').first().waitFor({ state: 'attached', timeout: 10000 });
            if (['list', 'grid', 'slider'].includes(layout)) {
                await page.getByText('Would come again.').first().waitFor({ state: 'visible', timeout: 10000 });
            } else if (layout === 'rating') {
                await page.getByText('Example Test Cafe').first().waitFor({ state: 'visible', timeout: 10000 });
            } else {
                await page.locator('.rpi-badge').first().waitFor({ state: 'visible', timeout: 10000 });
            }
        });
    }
    // Reviewer photos come from Google when they are not stored locally. Nothing else may be contacted.
    const unexpected = [...external].filter(h => h !== 'lh3.googleusercontent.com' && h !== 'secure.gravatar.com');
    // With another theme or builder on the page it may be theirs, such as Elementor's fonts.
    if (unexpected.length && !process.env.VISITOR_ONLY) failures.push(`visitor pages contacted: ${unexpected.join(', ')}`);
    await context.close();
}

// ---- administrator: the plugin's own pages do not change with the theme or the browser of the visitor
if (!process.env.VISITOR_ONLY) {
    const context = await open(new Set());
    const page = await context.newPage();
    let current = 'log in';
    watch(page, () => current);
    await step(current, page, async () => {
        await page.goto(`${BASE}/wp-login.php`);
        await page.fill('#user_login', 'admin');
        await page.fill('#user_pass', 'test');
        await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    });
    // The block editor loads the plugin's block script: a file missing from the release breaks editing any page.
    for (const path of ['post-new.php', 'post-new.php?post_type=page']) {
        current = `editor ${path}`;
        await step(current, page, async () => {
            await page.goto(`${BASE}/wp-admin/${path}`, { waitUntil: 'load' });
            await page.waitForFunction(() => window.wp?.blocks?.getBlockType('appsunder-reviews-for-google-places/reviews')
                && window.wp.blocks.getBlockType('reviews-showcase-google-places/reviews')
                && window.wp.blocks.getBlockType('widget-google-reviews/reviews'), null, { timeout: 15000 });
        });
    }
    const admin = ['admin.php?page=grw', 'admin.php?page=grw-places', 'admin.php?page=grw-badge', 'admin.php?page=grw-widget',
        'admin.php?page=grw-settings', 'admin.php?page=grw-support', 'edit.php?post_type=rsgp_feed', 'widgets.php', 'plugins.php'];
    for (const path of admin) {
        current = `admin ${path}`;
        await step(current, page, async () => {
            await page.goto(`${BASE}/wp-admin/${path}`, { waitUntil: 'load' });
            // The widgets screen is a block editor, whose outer box has no height of its own.
            const ready = path === 'widgets.php' ? '#widgets-editor .interface-interface-skeleton' : '#wpbody-content';
            await page.locator(ready).first().waitFor({ state: 'visible', timeout: 15000 });
            const denied = await page.getByText('Sorry, you are not allowed').count();
            if (denied) throw new Error('access denied');
        });
    }
    // Both ways into an existing widget from the list must open that widget, not a blank new one.
    for (const [way, link] of [['its title', '#the-list tr:first-child .row-title'], ['its Edit action', '#the-list tr:first-child .row-actions .edit a']]) {
        current = `edit a widget by ${way}`;
        await step(current, page, async () => {
            await page.goto(`${BASE}/wp-admin/edit.php?post_type=rsgp_feed`, { waitUntil: 'load' });
            const id = (await page.locator('#the-list tr').first().getAttribute('id')).replace('post-', '');
            await page.locator('#the-list tr').first().hover();
            await Promise.all([page.waitForURL(/page=grw-widget/), page.locator(link).click()]);
            if (new URL(page.url()).searchParams.get('grw_feed_id') !== id) throw new Error(`opened ${page.url()} for widget ${id}`);
            await page.getByRole('button', { name: 'Save changes' }).first().waitFor({ state: 'attached', timeout: 20000 });
        });
    }
    await context.close();
}

await browser.close();
if (failures.length) {
    console.log(`\n${failures.length} failure(s):\n  ${failures.join('\n  ')}`);
    process.exit(1);
}
console.log('\nAll browser checks passed.');
