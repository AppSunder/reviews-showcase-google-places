// Fixes brought over from the original plugin, checked in a browser. Run by: scripts/ci e2e
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
mkdirSync('out/e2e', { recursive: true });
import { chromium } from 'playwright';

const BASE = 'http://localhost:8080';
const seed = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const GIF = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');
const browser = await chromium.launch();
const failures = [];

async function open(options) {
    const context = await browser.newContext(options);
    await context.route(url => url.protocol.startsWith('http') && url.origin !== BASE, route => route.fulfill({ status: 200, contentType: 'image/gif', body: GIF }));
    return context.newPage();
}
const ready = page => page.waitForSelector('.wp-gr[data-exec="true"]', { timeout: 15000 });

async function moves(page) {
    const seen = new Set();
    for (let i = 0; i < 8; i++) {
        seen.add(await page.$$eval('.wp-gr .grw-review', cards => cards.map(c => Math.round(c.getBoundingClientRect().left)).join(',')));
        await page.waitForTimeout(500);
    }
    return seen.size > 1;
}

// Clicks save and insists the server said it saved.
async function saved(page, button, action) {
    const [response] = await Promise.all([page.waitForResponse(r => (r.request().postData() || '').includes(action), { timeout: 20000 }), button.click()]);
    const answer = await response.json();
    if (answer.status !== 'success') throw new Error(`${action} answered ${JSON.stringify(answer).slice(0, 150)}`);
    return response.request();
}

async function test(name, fn) {
    const before = failures.length;
    try { await fn(); } catch (e) { failures.push(`${name}: ${e.message.split('\n')[0]}`); }
    console.log(`${failures.length === before ? 'PASS' : 'FAIL'} ${name}`);
}

await test('no design squeezes its header text on a phone', async () => {
    for (const width of [320, 375]) {
        const page = await open({ viewport: { width, height: 800 } });
        for (const { design, path } of seed.designs) {
            await page.goto(BASE + path, { waitUntil: 'load' });
            await ready(page);
            const squeezed = await page.$$eval('.wp-gr .grw-header', heads => heads.flatMap(head =>
                // "powered by Google" is a few words: on two lines while its row has room to spare, its column has been squeezed.
                [...head.querySelectorAll('.wp-google-powered')].filter(el => {
                    const box = el.getBoundingClientRect(), line = parseFloat(getComputedStyle(el).lineHeight) || 20;
                    // The large Google mark of the "top rated" designs shares the class and has no words.
                    const column = el.parentElement, row = column.parentElement;
                    const spare = row.getBoundingClientRect().right - parseFloat(getComputedStyle(row).paddingRight) - column.getBoundingClientRect().right;
                    return /powered by/i.test(el.innerText) && box.height > line * 1.7 && spare > 20;
                }).map(el => `"powered by" wraps in a column ${Math.round(el.getBoundingClientRect().width)}px wide`)));
            await page.locator('.wp-gr .grw-header').first().screenshot({ path: `out/e2e/head-${width}-${design.replace(/\W+/g, '-')}.png` }).catch(() => {});
            if (squeezed.length) writeFileSync(`out/e2e/head-${width}-${design.replace(/\W+/g, '-')}.html`, await page.$eval('.wp-gr', el => el.outerHTML));
            if (squeezed.length) failures.push(`${design} at ${width}px: ${squeezed.slice(0, 2).join(', ')}`);
        }
        await page.context().close();
    }
});

await test('the slider moves again after a tap on a phone', async () => {
    const page = await open({ viewport: { width: 375, height: 700 }, hasTouch: true, isMobile: true });
    await page.goto(BASE + seed.slider.path, { waitUntil: 'load' });
    await ready(page);
    if (!await moves(page)) throw new Error('it does not move even before the tap, so this proves nothing');
    await page.locator('.wp-gr .wp-google-time').filter({ visible: true }).first().tap();
    await page.waitForTimeout(1000);
    if (!await moves(page)) failures.push('the slider stayed paused after the tap');
    await page.context().close();
});

await test('the slider works with its buttons, its dots and the keyboard, and keeps still for who asked for that', async () => {
    const page = await open({ viewport: { width: 375, height: 700 }, reducedMotion: 'reduce' });
    await page.goto(BASE + seed.slider.path, { waitUntil: 'load' });
    await ready(page);
    if (await moves(page)) failures.push('it moves by itself although the visitor asked for reduced motion');
    const dots = page.locator('.wp-gr .rpi-dot');
    const at = async (n, how) => {
        await page.waitForTimeout(600);
        const current = await dots.evaluateAll(ds => ds.findIndex(d => d.getAttribute('aria-current') === 'true'));
        const first = await page.$eval('.wp-gr .rpi-slides', t => { const c = t.children, x = t.getBoundingClientRect().left; return [...c].findIndex(e => Math.abs(e.getBoundingClientRect().left - x) < e.offsetWidth / 2); });
        if (current !== n || first !== n) failures.push(`${how}: dot ${current} and card ${first} instead of ${n}`);
    };
    if (await dots.count() < 3) throw new Error('fewer than three pages, so this proves nothing');
    await at(0, 'at first');
    await page.locator('.wp-gr .grw-next').click();
    await at(1, 'next');
    await page.locator('.wp-gr .grw-prev').click();
    await at(0, 'previous');
    await dots.nth(2).click();
    await at(2, 'the third dot');
    await page.keyboard.press('ArrowLeft');
    await page.keyboard.press('Enter');
    await at(1, 'arrow and Enter on the dots');
    await page.locator('.wp-gr .grw-next').focus();
    await page.keyboard.press('Space');
    await at(2, 'Space on the next button');
    await page.context().close();
});

await test('a tap does not restart a slider the mouse is still over', async () => {
    const page = await open({ viewport: { width: 1000, height: 700 }, hasTouch: true });
    await page.goto(BASE + seed.slider.path, { waitUntil: 'load' });
    await ready(page);
    const when = page.locator('.wp-gr .wp-google-time').filter({ visible: true }).first();
    await when.hover();
    await when.tap();
    await page.waitForTimeout(1500);
    if (await moves(page)) failures.push('the slider moved under the mouse after a tap');
    await page.context().close();
});

await test('a change of design in the editor can be saved', async () => {
    const page = await open({ viewport: { width: 1280, height: 900 } });
    await page.goto(BASE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    await page.goto(`${BASE}/wp-admin/admin.php?page=grw-widget&grw_feed_id=${seed.settings.feed}`, { waitUntil: 'load' });
    // Slider to list is a change of design: the list brings its own look, and everything that is not a look has to stay.
    await page.locator('select.grw-pl-select:has(option[value="rating"])').first().selectOption('list', { timeout: 20000 });
    await page.waitForTimeout(1000);
    const save = page.getByRole('button', { name: 'Save changes' }).first();
    await saved(page, save, 'grw_theme_save');
    // And on to a floating badge, which the server saves by another road.
    await page.waitForTimeout(1000);
    await page.locator('select.grw-pl-select:has(option[value="rating"])').first().selectOption('badge');
    await page.waitForTimeout(1000);
    const request = await saved(page, save, 'grw_badge_save');
    // The same save with no settings in it, as an editor that does not know them would send: the stored ones stay.
    // The editor posts multipart form data.
    const form = Object.fromEntries([...request.postData().matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g)].map(m => [m[1], m[2]]));
    const options = JSON.parse(form.options);
    for (const key of ['reviews_limit', 'nofollow_link', 'open_link', 'short_last_name', 'aria_label']) delete options[key];
    const answer = await (await page.request.post(request.url(), { form: { ...form, options: JSON.stringify(options) } })).json();
    if (answer.status !== 'success') throw new Error(`the bare save answered ${JSON.stringify(answer).slice(0, 150)}`);
    await page.context().close();
});

for (const side of ['left', 'right']) {
    await test(`a badge on the ${side} stays in its corner on a phone`, async () => {
        const page = await open({ viewport: { width: 375, height: 800 }, isMobile: true, hasTouch: true });
        await page.goto(BASE + seed.corners[side].path);
        const badge = page.locator(`.rpi-badge-${side} .rpi-badge`).first();
        await badge.waitFor({ state: 'visible', timeout: 15000 });
        const box = await badge.boundingBox();
        if (box.width > 250) throw new Error(`the badge is ${Math.round(box.width)}px wide on a 375px screen`);
        // Level with the badge, on the other side of the screen: a tap there must reach the page, not the badge's box.
        const blocked = await page.evaluate(([x, y]) => !!document.elementFromPoint(x, y)?.closest('.rpi-badge-cnt'), [side === 'left' ? 355 : 20, box.y + box.height / 2]);
        if (blocked) throw new Error('the empty space beside the badge takes taps');
        await page.context().close();
    });
}

await test('one slider twice on a page keeps its columns for each width', async () => {
    const page = await open({ viewport: { width: 1280, height: 900 } });
    await page.goto(BASE + seed.twice, { waitUntil: 'load' });
    await page.waitForFunction(() => document.querySelectorAll('.wp-gr[data-exec="true"]').length === 2, null, { timeout: 15000 });
    await page.waitForTimeout(500);
    const cols = await page.$$eval('.wp-gr', roots => roots.map(r => getComputedStyle(r.querySelector('.grw-review')).getPropertyValue('--col').trim()));
    if (cols[0] !== '3' || cols[1] !== '1') throw new Error(`columns are ${cols.join(' and ')}, not 3 and 1`);
    // A photo in a review opens and pages by keyboard.
    const thumb = page.locator('.wp-gr .rpi-thumb').first();
    await thumb.focus();
    await page.keyboard.press('Enter');
    await page.locator('.rpi-lightbox-media').waitFor({ state: 'visible', timeout: 5000 });
    const before = await page.locator('.rpi-lightbox-media img').getAttribute('src');
    await page.locator('.rpi-lightbox-next').focus();
    await page.keyboard.press('Enter');
    if (await page.locator('.rpi-lightbox-media img').getAttribute('src') === before) throw new Error('the next photo does not open by keyboard');
    await page.context().close();
});

await test('the editor reads nested groups as PHP does, keeps an old card colour, and has its message area ready', async () => {
    const page = await open({ viewport: { width: 1280, height: 900 } });
    await page.goto(BASE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    await page.goto(`${BASE}/wp-admin/admin.php?page=grw-widget&grw_feed_id=${seed.settings.feed}`, { waitUntil: 'load' });
    for (const [src, want] of Object.entries(seed.layouts)) {
        const got = await page.evaluate(s => rpi.Card.serialize(rpi.Card.parse(s)), src);
        if (got !== want) failures.push(`${src} is ${got} in the editor and ${want} in PHP`);
    }
    if (!await page.locator('.rpi-toast[aria-live]').count()) failures.push('there is no live region before the first message');
    await page.context().close();
});

await test('a setting changed in the editor is saved, is there after a reload, and reaches the visitor', async () => {
    const page = await open({ viewport: { width: 1280, height: 900 }, permissions: ['clipboard-read', 'clipboard-write'] });
    await page.goto(BASE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    const edit = `${BASE}/wp-admin/admin.php?page=grw-widget&grw_feed_id=${seed.slider.feed}`;
    await page.goto(edit, { waitUntil: 'load' });
    const dark = page.locator('.grw-pl-toggle', { hasText: 'Dark site background' }).locator('input');
    const note = page.locator('.grw-themes-darknote');
    await dark.waitFor({ state: 'attached', timeout: 20000 });
    if (await dark.isChecked()) throw new Error('the widget is dark to begin with, so this proves nothing');
    // The note about a light widget on a dark page, and the way out it offers.
    if (await note.isVisible()) failures.push('the dark page note shows on a white page');
    await page.getByRole('group', { name: 'Page background' }).getByRole('button', { name: 'Dark' }).click();
    await note.waitFor({ state: 'visible', timeout: 5000 });
    await note.getByRole('button', { name: 'Use the dark look' }).click();
    await note.waitFor({ state: 'hidden', timeout: 5000 });
    if (!await dark.isChecked()) failures.push('the dark look was not switched on');
    await saved(page, page.getByRole('button', { name: 'Save changes' }).first(), 'grw_theme_save');
    await page.goto(edit, { waitUntil: 'load' });
    await dark.waitFor({ state: 'attached', timeout: 20000 });
    if (!await dark.isChecked()) failures.push('the setting is gone after a reload');
    // The shortcode on the Publish step.
    await page.goto(edit + '&step=3', { waitUntil: 'load' });
    await page.getByRole('button', { name: 'Copy', exact: true }).click({ timeout: 20000 });
    await page.getByRole('button', { name: 'Copied' }).waitFor({ timeout: 5000 });
    const copied = await page.evaluate(() => navigator.clipboard.readText());
    if (copied !== `[rsgp_reviews id=${seed.slider.feed}]`) failures.push('the button copied ' + copied);
    await page.context().close();
    const visitor = await open();
    await visitor.goto(BASE + seed.slider.path, { waitUntil: 'load' });
    await ready(visitor);
    if (!await visitor.locator('.wp-gr.wp-dark').count()) failures.push('a visitor still sees the light look');
    await visitor.context().close();
});

await test('the Places page exports the reviews and takes the file back', async () => {
    const page = await open({ viewport: { width: 375, height: 800 }, acceptDownloads: true });
    await page.goto(BASE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
    await page.goto(BASE + '/wp-admin/admin.php?page=grw-places');
    if (await page.evaluate(() => document.querySelector('.grw-places-transfer').scrollWidth > innerWidth)) failures.push('the export section is wider than a phone');
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Export reviews' }).click()]);
    if (!/^google-reviews-.*\.json$/.test(file.suggestedFilename())) failures.push('the file is called ' + file.suggestedFilename());
    const path = await file.path();
    const data = JSON.parse(readFileSync(path, 'utf8'));
    if (!data.places?.[0]?.reviews?.length) throw new Error('the file has no reviews');
    for (const [body, want] of [[readFileSync(path), /Imported 0 reviews.*already here/], [Buffer.from('not json'), /not a reviews file/]]) {
        await page.setInputFiles('#rsgp-import-file', { name: 'reviews.json', mimeType: 'application/json', buffer: body });
        await Promise.all([page.waitForURL(/grw_notice=custom_msg/), page.waitForEvent('load'), page.getByRole('button', { name: 'Import reviews' }).click()]);
        const notice = await page.locator('.notice', { hasText: want }).count();
        if (!notice) failures.push(`no notice like ${want}: ` + (await page.locator('.notice').allInnerTexts()).join(' / ').slice(0, 200));
    }
    await page.context().close();
});

await browser.close();
if (failures.length) {
    console.log('\n' + failures.length + ' failure(s):\n  ' + failures.join('\n  '));
    process.exit(1);
}
