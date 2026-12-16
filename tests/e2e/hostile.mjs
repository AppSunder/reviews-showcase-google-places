// Run after tests/security/hostile.php: the page scripts build markup from the same data, and must not turn it into elements either.
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const base = 'http://localhost:8080';
const pages = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const browser = await chromium.launch();
const page = await browser.newPage();
const failures = [];
let where = '';
page.on('pageerror', (e) => failures.push(`${where}: script error: ${e.message}`));
page.on('dialog', async (d) => { failures.push('a dialog opened: ' + d.message()); await d.dismiss(); });

async function holes() {
    const found = await page.evaluate(() => [...document.querySelectorAll('*')].filter((e) =>
        e.tagName.startsWith('ZZX') || [...e.attributes].some((a) => a.name.includes('zzx') || ((a.name.startsWith('on') || a.name === 'href' || a.name === 'src') && /^\s*javascript:.*zzx|^zzx/i.test(a.value)))
    ).map((e) => e.outerHTML.slice(0, 120)));
    if (found.length) failures.push(where + ': ' + found.slice(0, 3).join(' | '));
}

for (const { layout, path } of pages) {
    where = layout;
    await page.goto(base + path, { waitUntil: 'load' });
    await page.waitForTimeout(1500);
    // Open whatever builds more markup on demand.
    const more = page.locator('.wp-more-toggle').first();
    if (await more.count()) await more.click({ timeout: 3000 });
    // A badge fetches its reviews when it is opened (an event, not a mouse: the hostile sizes may leave nothing to hit). One that does not open would pass without showing any.
    if (layout === 'badge') {
        const reviews = page.waitForResponse((r) => r.url().includes('action=grw_reviews'), { timeout: 8000 }).then((r) => r.text());
        const [text] = await Promise.all([reviews, page.locator('.rpi-badge-body').first().dispatchEvent('click', {}, { timeout: 5000 })]).catch((e) => [e.message.split('\n')[0]]);
        if (!text.includes('zzx')) failures.push('badge: the reviews did not open: ' + text.slice(0, 150));
        // The answer alone is not the markup: the page has to have built the popup from it.
        await page.locator('.grw-popup', { hasText: 'zzx' }).first().waitFor({ state: 'attached', timeout: 5000 }).catch(() => failures.push('badge: the popup does not show the reviews'));
    }
    await page.waitForTimeout(1000);
    await holes();
}
await browser.close();

if (failures.length) {
    console.log('FAIL hostile data in the browser\n  ' + failures.join('\n  '));
    process.exit(1);
}
console.log('PASS hostile data stays text after the page scripts have run');
