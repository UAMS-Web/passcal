/**
 * Loads the reproduced uams-2020 WordPress block markup in headless Chrome and
 * verifies the lwcw embed chain works end-to-end against PassCal:
 * script loads → data-options parsed → widget HTML fetched → events injected
 * with the lw_* class names the theme's CSS targets.
 *
 * Run: node tests/embed/verify-embed.mjs
 */
import puppeteer from 'puppeteer';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const page_path = join(dirname(fileURLToPath(import.meta.url)), 'wp-block.html');

const browser = await puppeteer.launch({ args: ['--no-sandbox'] });
try {
    const page = await browser.newPage();
    await page.goto('file://' + page_path);

    await page.waitForSelector('.lwcw .lw_events_item', { timeout: 10000 });

    const report = await page.evaluate(() => ({
        days: document.querySelectorAll('.lwcw .lw_events_day').length,
        items: document.querySelectorAll('.lwcw .lw_events_item').length,
        // the exact selector uams-2020 styles (type.scss:76-82)
        themeCssHook: !!document.querySelector('.lwcw .lw_events_day h4.lw_events_header_date'),
        firstEvent: document.querySelector('.lwcw .lw_events_title a')?.textContent.trim(),
        firstLink: document.querySelector('.lwcw .lw_events_title a')?.href,
    }));

    console.log(JSON.stringify(report, null, 2));

    if (report.items > 0 && report.themeCssHook) {
        console.log('EMBED VERIFICATION PASSED');
        process.exitCode = 0;
    } else {
        console.error('EMBED VERIFICATION FAILED');
        process.exitCode = 1;
    }
} finally {
    await browser.close();
}
