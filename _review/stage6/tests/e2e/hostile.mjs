// Run after tests/security/hostile.php: the page scripts build markup from the same data, and must not turn it into elements either.
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const base = 'http://localhost:8080';
const pages = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const browser = await chromium.launch();
const page = await browser.newPage();
const failures = [];
page.on('dialog', async (d) => { failures.push('a dialog opened: ' + d.message()); await d.dismiss(); });

async function holes(where) {
    const found = await page.evaluate(() => [...document.querySelectorAll('*')].filter((e) =>
        e.tagName.startsWith('ZZX') || [...e.attributes].some((a) => a.name.includes('zzx') || ((a.name.startsWith('on') || a.name === 'href' || a.name === 'src') && /^\s*javascript:.*zzx|^zzx/i.test(a.value)))
    ).map((e) => e.outerHTML.slice(0, 120)));
    if (found.length) failures.push(where + ': ' + found.slice(0, 3).join(' | '));
}

for (const { layout, path } of pages) {
    await page.goto(base + path, { waitUntil: 'load' });
    await page.waitForTimeout(1500);
    // Open whatever builds more markup on demand.
    for (const selector of ['.wp-more-toggle', '.rpi-badge-body']) {
        const target = page.locator(selector).first();
        if (await target.count()) await target.click({ timeout: 3000 }).catch(() => {});
    }
    await page.waitForTimeout(1000);
    await holes(layout);
}
await browser.close();

if (failures.length) {
    console.log('FAIL hostile data in the browser\n  ' + failures.join('\n  '));
    process.exit(1);
}
console.log('PASS hostile data stays text after the page scripts have run');
