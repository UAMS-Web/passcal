/**
 * Drives the Filament admin in headless Chrome with the dev login:
 * login → events list → an event edit page, asserting each renders with data.
 *
 * Run: php artisan passcal:dev-user && node tests/embed/verify-admin.mjs
 */
import puppeteer from 'puppeteer';

const BASE = 'http://passcal.test';
const browser = await puppeteer.launch({ args: ['--no-sandbox'] });

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(20000);

    // Login
    await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle0' });
    await page.type('input[type=email]', 'dev@passcal.test');
    await page.type('input[type=password]', 'dev-passcal');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
        page.click('button[type=submit]'),
    ]);
    if (!page.url().includes('/admin')) throw new Error('login failed: ' + page.url());
    console.log('✓ logged in, dashboard at ' + page.url());

    // Events list
    await page.goto(BASE + '/admin/events', { waitUntil: 'networkidle0' });
    await page.waitForSelector('table');
    const rows = await page.$$eval('table tbody tr', (r) => r.length);
    const errorText = await page.$('body') && (await page.content()).match(/Internal Server Error|ErrorException/);
    if (errorText) throw new Error('events list rendered an error');
    if (rows === 0) throw new Error('events list is empty');
    console.log(`✓ events list renders (${rows} rows on page 1)`);

    // First edit page
    const editHref = await page.$$eval('table tbody tr a[href*="/edit"]', (a) => a[0]?.href);
    if (!editHref) throw new Error('no edit link found');
    await page.goto(editHref, { waitUntil: 'networkidle0' });
    await page.waitForSelector('form input, form textarea, form select');
    const title = await page.$eval('input[id*="title"], input[name*="title"]', (i) => i.value).catch(() => null);
    console.log('✓ event edit form renders' + (title ? ` (title: "${title.slice(0, 50)}")` : ''));

    // Groups + widgets lists as spot checks
    for (const path of ['/admin/groups', '/admin/widgets']) {
        await page.goto(BASE + path, { waitUntil: 'networkidle0' });
        const n = await page.$$eval('table tbody tr', (r) => r.length).catch(() => 0);
        if (n === 0) throw new Error(path + ' is empty or failed');
        console.log(`✓ ${path} renders (${n} rows)`);
    }

    // Group edit page → Members relation manager (membership management UI).
    // Relation managers lazy-load over Livewire, so the long-poll never lets the
    // page reach networkidle0 — wait for DOM + the panel heading instead.
    await page.goto(BASE + '/admin/groups', { waitUntil: 'networkidle0' });
    const groupEditHref = await page.$$eval('table tbody tr a[href*="/edit"]', (a) => a[0]?.href);
    if (!groupEditHref) throw new Error('no group edit link found');
    await page.goto(groupEditHref, { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('form input, form select');
    // The Members relation manager lazy-loads on viewport intersection — scroll
    // it into view so the headless run triggers the Livewire fetch.
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await page.waitForFunction(() => document.body.innerText.includes('Members'));
    const groupHtml = await page.content();
    if (/Internal Server Error|ErrorException/.test(groupHtml)) throw new Error('group edit rendered an error');
    if (!/Attach/i.test(groupHtml)) throw new Error('Attach action missing on Members panel');
    console.log('✓ group edit renders Members panel (attach/role UI present)');

    // Linked calendars list + create form (empty DB tolerated)
    await page.goto(BASE + '/admin/linked-calendars', { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('table, [class*="empty"]');
    const lcHtml = await page.content();
    if (/Internal Server Error|ErrorException/.test(lcHtml)) throw new Error('linked-calendars list rendered an error');
    const lcRows = await page.$$eval('table tbody tr', (r) => r.length).catch(() => 0);
    console.log(`✓ /admin/linked-calendars renders (${lcRows} rows)`);

    await page.goto(BASE + '/admin/linked-calendars/create', { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('form input, form select');
    const lcFormHtml = await page.content();
    if (/Internal Server Error|ErrorException/.test(lcFormHtml)) throw new Error('linked-calendar create rendered an error');
    if (!/Feed URL/.test(lcFormHtml)) throw new Error('linked-calendar create form missing expected fields');
    console.log('✓ linked-calendar create form renders');

    console.log('ADMIN VERIFICATION PASSED');
} catch (err) {
    console.error('ADMIN VERIFICATION FAILED: ' + err.message);
    process.exitCode = 1;
} finally {
    await browser.close();
}
