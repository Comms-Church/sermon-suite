// Regression tests for the 3.0.1 security fixes. Each one reproduces an
// attack that worked in 3.0.0 and asserts it is now refused.
const { test, expect } = require('@playwright/test');

// A Contributor has edit_posts — enough to open the plugin's editors — but may
// not publish, edit pages, or touch other people's content.
async function loginAsVolunteer(browser, baseURL) {
  const context = await browser.newContext({ baseURL });
  const page = await context.newPage();
  await page.goto('/wp-login.php');
  const login = page.locator('#user_login');
  // 200ms after the form loads, WordPress moves the cursor to one of the boxes, and when it
  // picks the password box it empties it. Wait for that before typing (see auth.setup.js).
  await page.waitForFunction(
    () => ['user_login', 'user_pass'].includes(document.activeElement?.id), null, { timeout: 10_000 });
  await login.fill('volunteer');
  await page.locator('#user_pass').fill('volunteerpw');
  await expect(login).toHaveValue('volunteer');
  await expect(page.locator('#user_pass')).toHaveValue('volunteerpw');
  await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
  return { context, page };
}

async function editorNonce(page) {
  await page.goto('/wp-admin/admin.php?page=ss-add-sermon');
  const m = (await page.content()).match(/action:'ss_save_sermon',\s*nonce:'([a-f0-9]+)'/)
         || (await page.content()).match(/nonce:'([a-f0-9]+)'/);
  expect(m, 'no editor nonce for the Contributor').toBeTruthy();
  return m[1];
}

const saveSermon = (page, fields) =>
  page.request.post('/wp-admin/admin-ajax.php', { form: { action: 'ss_save_sermon', ...fields } });

test('a Contributor cannot convert and overwrite a page through the sermon editor', async ({ browser, baseURL, page: admin }) => {
  test.setTimeout(120_000);
  const pages = await (await admin.request.get('/wp-json/wp/v2/pages?slug=sermons')).json();
  const target = pages[0];
  expect(target, 'seeded Sermons page missing').toBeTruthy();

  const { context, page } = await loginAsVolunteer(browser, baseURL);
  const nonce = await editorNonce(page);
  const res = await saveSermon(page, {
    nonce, post_id: String(target.id), title: 'DEFACED BY A CONTRIBUTOR',
    content: '<p>overwritten</p>', status: 'publish',
  });
  const body = await res.json();
  expect(body.success, 'the attack should be refused').toBe(false);

  // And the page is untouched: still a page, still titled Sermons.
  const after = await (await admin.request.get(`/wp-json/wp/v2/pages/${target.id}`)).json();
  expect(after.id).toBe(target.id);
  expect(after.title.rendered).toBe('Sermons');
  await context.close();
});

test('a Contributor’s new sermon goes to review instead of publishing', async ({ browser, baseURL, page: admin }) => {
  test.setTimeout(120_000);
  const { context, page } = await loginAsVolunteer(browser, baseURL);
  const nonce = await editorNonce(page);
  const title = `Contributor Draft ${Date.now()}`;
  const res = await saveSermon(page, { nonce, post_id: '0', title, status: 'publish' });
  const body = await res.json();
  expect(body.success, JSON.stringify(body)).toBe(true);
  await context.close();

  // Not publicly listed…
  const pub = await (await admin.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100')).json();
  expect(pub.some((s) => s.title === title), 'Contributor managed to publish').toBe(false);

  // …but saved, pending review.
  await admin.goto('/wp-admin/admin.php?page=sermon-suite-import');
  const rest = await admin.evaluate(() => window.sermonSuiteAdmin?.restNonce);
  const pending = await (await admin.request.get(
    `/wp-json/wp/v2/ss_sermon/${body.data.post_id}?context=edit`, { headers: { 'X-WP-Nonce': rest } }
  )).json();
  expect(pending.status).toBe('pending');
});

test('the sermon editor refuses to save onto a non-sermon post id', async ({ page }) => {
  // Even an administrator must not be able to turn a page into a sermon —
  // the fix is a type check, not only a permission check.
  const pages = await (await page.request.get('/wp-json/wp/v2/pages?slug=sermons')).json();
  const nonce = await editorNonce(page);
  const res = await saveSermon(page, { nonce, post_id: String(pages[0].id), title: 'Should not land', status: 'draft' });
  expect((await res.json()).success).toBe(false);
});

test('the public sermons endpoint caps page size', async ({ page }) => {
  const res = await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100000');
  expect(res.status()).toBe(200);
  expect((await res.json()).length).toBeLessThanOrEqual(100);

  const one = await (await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=1')).json();
  expect(one.length).toBe(1);
});

test('an unpublished sermon is not readable through the public single-sermon route', async ({ browser, baseURL, page }) => {
  // The list route always filtered on post_status, but /sermons/{id} looked the
  // post up by id alone — so counting upwards through the ids handed anonymous
  // callers every draft and pending sermon on the site.
  const title = `Unannounced Series Reveal ${Date.now()}`;
  const nonce = await editorNonce(page);
  const saved = await (await saveSermon(page, { nonce, post_id: '0', title, status: 'draft' })).json();
  expect(saved.success, JSON.stringify(saved)).toBe(true);
  const id = saved.data.post_id;

  // An administrator can still see it through WordPress's own edit context…
  await page.goto('/wp-admin/admin.php?page=sermon-suite-import');
  const rest = await page.evaluate(() => window.sermonSuiteAdmin?.restNonce);
  const draft = await (await page.request.get(
    `/wp-json/wp/v2/ss_sermon/${id}?context=edit`, { headers: { 'X-WP-Nonce': rest } }
  )).json();
  expect(draft.status).toBe('draft');

  // …but a logged-out visitor gets a flat 404, which also keeps the response
  // from confirming that something exists at that id.
  const anon = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
  const res = await anon.request.get(`/wp-json/sermon-suite/v1/sermons/${id}`);
  expect(res.status()).toBe(404);
  expect(JSON.stringify(await res.json())).not.toContain(title);
  await anon.close();
});
