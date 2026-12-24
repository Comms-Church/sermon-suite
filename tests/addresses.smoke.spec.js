// Public addresses: every speaker, topic, book, category and campus page opens.
// They sit under /sermons/ like the sermons do, so if WordPress tries the sermon
// address rules first it takes /sermons/speaker/jane/ for a file attached to a
// sermon called "speaker" and answers 404.
// Runs with the smoke project (the file name matches its pattern).
const { test, expect } = require('@playwright/test');

const PHP_ERRORS = /Fatal error|Parse error|Warning: |Notice: |Deprecated: /;
const RUN = Date.now();
const SERMON = `Address Probe ${RUN}`;
const SERIES = `Address Probe Series ${RUN}`;

const PAGES = [
  { taxonomy: 'ss_speaker', base: 'speaker', on: 'ss_sermon', lists: SERMON },
  { taxonomy: 'ss_topic', base: 'topic', on: 'ss_sermon', lists: SERMON },
  { taxonomy: 'ss_scripture_book', base: 'book', on: 'ss_sermon', lists: SERMON },
  { taxonomy: 'ss_campus', base: 'campus', on: 'ss_sermon', lists: SERMON },
  { taxonomy: 'ss_series_category', base: 'category', on: 'ss_series', lists: SERIES },
];

test.describe('Public addresses', () => {
  const made = []; // REST paths to delete afterwards
  const links = {};
  let headers;

  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage({ storageState: 'test-results/.auth/admin.json' });
    await page.goto('/wp-admin/admin.php?page=sermon-suite-import');
    headers = { 'X-WP-Nonce': await page.evaluate(() => window.sermonSuiteAdmin?.restNonce) };

    const create = async (route, data) => {
      const res = await page.request.post(`/wp-json/wp/v2/${route}`, { headers, data });
      expect(res.status(), `${route}: ${await res.text()}`).toBe(201);
      const item = await res.json();
      made.push(`${route}/${item.id}`);
      return item;
    };

    const terms = { ss_sermon: {}, ss_series: {} };
    for (const { taxonomy, base, on } of PAGES) {
      const term = await create(taxonomy, { name: `Probe ${base} ${RUN}` });
      terms[on][taxonomy] = [term.id];
      links[taxonomy] = term.link;
    }
    links.sermon = (await create('ss_sermon', { title: SERMON, status: 'publish', ...terms.ss_sermon })).link;
    links.series = (await create('ss_series', { title: SERIES, status: 'publish', ...terms.ss_series })).link;
    await page.close();
  });

  test.afterAll(async ({ browser }) => {
    const page = await browser.newPage({ storageState: 'test-results/.auth/admin.json' });
    for (const path of made) await page.request.delete(`/wp-json/wp/v2/${path}?force=true`, { headers });
    await page.close();
  });

  for (const { taxonomy, base, lists } of PAGES) {
    test(`/sermons/${base}/… opens and lists what's in it`, async ({ page }) => {
      expect(new URL(links[taxonomy]).pathname).toMatch(new RegExp(`^/sermons/${base}/[^/]+/$`));
      const res = await page.goto(links[taxonomy]);
      expect(res.status()).toBe(200);
      await expect(page.locator('h1.ss-tax-title')).toHaveText(`Probe ${base} ${RUN}`);
      await expect(page.locator('.ss-tax-list')).toContainText(lists);
      expect(await page.locator('body').innerText()).not.toMatch(PHP_ERRORS);
    });
  }

  test('sermon, series and library addresses still open their own pages', async ({ page }) => {
    for (const [url, title] of [[links.sermon, SERMON], [links.series, SERIES], ['/sermons/', 'Sermons']]) {
      const res = await page.goto(url);
      expect(res.status(), url).toBe(200);
      await expect(page).toHaveTitle(new RegExp(title));
    }
  });

  // Some hosts serve the old files for a while after an update. The plugin must not call its
  // address rules rebuilt until they really are, or these pages stay 404 for good.
  test('pages open again after an update that first ran on old files', async ({ page, request }) => {
    expect((await request.get('/?smoke_stale=1')).status()).toBe(200);
    for (const { taxonomy } of PAGES) {
      expect((await page.goto(links[taxonomy])).status(), taxonomy).toBe(200);
    }
  });

  test('a made-up speaker is still a 404', async ({ request }) => {
    expect((await request.get(`/sermons/speaker/nobody-${RUN}/`)).status()).toBe(404);
  });
});
