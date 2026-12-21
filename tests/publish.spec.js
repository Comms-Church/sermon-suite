// POST /sermon-suite/v1/sermons/publish — the single-sermon endpoint used by
// external automation. Covers the two behaviours that are easy to regress:
// calling it twice must update in place rather than duplicate, and a partial
// payload must not wipe fields the church edited in the admin afterwards.
const { test, expect } = require('@playwright/test');

async function nonceFor(page) {
  await page.goto('/wp-admin/admin.php?page=sermon-suite-import');
  const nonce = await page.evaluate(() => window.sermonSuiteAdmin?.restNonce);
  expect(nonce).toBeTruthy();
  return nonce;
}

const publish = (page, nonce, body) =>
  page.request.post('/wp-json/sermon-suite/v1/sermons/publish', {
    headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    data: body,
  });

const fetchSermon = async (page, id) => {
  const all = await (await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100')).json();
  return all.find((s) => s.id === id);
};

test('publishes a sermon, then updates it in place without duplicating', async ({ page }) => {
  test.setTimeout(120_000);
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const title = `Publish Probe ${runId}`;

  // ── create ────────────────────────────────────────────────────────────────
  const created = await publish(page, nonce, {
    sermon_title: title,
    series_name: `Publish Probe Series ${runId}`,
    speaker_name: 'Automation Speaker',
    // Deliberately back-dated: Playground's DB is shared across test projects,
    // and a recent date would hijack the [ss_latest_hero] slot the smoke suite
    // asserts on.
    date: '2019-02-03',
    scripture_reference: 'Romans 8:28',
    campus: 'Main Campus',
    youtube_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    short_description: 'Short blurb.',
    long_description: '<p>Long body from the automation.</p>',
    social_teaser: 'Teaser copy.',
    discussion_guide_url: 'https://docs.google.com/document/d/abc123/edit',
  });
  expect(created.ok(), `create failed: ${created.status()}`).toBe(true);
  const createdBody = await created.json();
  expect(createdBody.status).toBe('created');
  expect(createdBody.post_id).toBeGreaterThan(0);
  expect(createdBody.edit_link).toContain('page=ss-edit-sermon');

  const postId = createdBody.post_id;
  let sermon = await fetchSermon(page, postId);
  expect(sermon, 'created sermon not visible via REST').toBeTruthy();
  expect(sermon.speakers).toContain('Automation Speaker');
  expect(sermon.campuses).toContain('Main Campus');
  expect(sermon.scripture_ref).toBe('Romans 8:28');
  expect(sermon.scripture_url).toContain('biblegateway.com');
  expect(sermon.youtube_id).toBe('dQw4w9WgXcQ'); // stored as the bare id
  expect(sermon.series_title).toBe(`Publish Probe Series ${runId}`);
  expect(sermon.resources.some((r) => r.label === 'Discussion Guide')).toBe(true);

  // ── same payload again: update in place, no duplicate ────────────────────
  const again = await publish(page, nonce, {
    sermon_title: title,
    date: '2019-02-03',
    long_description: '<p>Long body from the automation.</p>',
    discussion_guide_url: 'https://docs.google.com/document/d/abc123/edit',
  });
  const againBody = await again.json();
  expect(againBody.status).toBe('updated');
  expect(againBody.post_id).toBe(postId);

  const all = await (await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100')).json();
  expect(all.filter((s) => s.title === title).length, 'duplicate sermon created').toBe(1);

  sermon = await fetchSermon(page, postId);
  expect(sermon.resources.filter((r) => r.label === 'Discussion Guide').length,
    'resource stacked a duplicate').toBe(1);

  // ── partial payload must not clobber untouched fields ────────────────────
  const partial = await publish(page, nonce, {
    sermon_title: title,
    date: '2019-02-03',
    social_teaser: 'Updated teaser only.',
  });
  expect((await partial.json()).status).toBe('updated');

  sermon = await fetchSermon(page, postId);
  expect(sermon.speakers, 'speaker wiped by partial payload').toContain('Automation Speaker');
  expect(sermon.scripture_ref, 'scripture wiped by partial payload').toBe('Romans 8:28');
  expect(sermon.youtube_id, 'youtube wiped by partial payload').toBe('dQw4w9WgXcQ');
  expect(sermon.series_title, 'series wiped by partial payload').toBe(`Publish Probe Series ${runId}`);
  expect(sermon.resources.length, 'resources wiped by partial payload').toBeGreaterThan(0);

  // ── body is write-once; a new date re-dates and reshuffles ───────────────
  const redated = await publish(page, nonce, {
    sermon_title: title,
    date: '2019-06-15',
    long_description: '<p>REWRITTEN BODY that must never land.</p>',
  });
  const redatedBody = await redated.json();
  expect(redatedBody.status).toBe('updated');
  expect(redatedBody.post_id).toBe(postId);

  sermon = await fetchSermon(page, postId);
  expect(sermon.date, '_ss_sermon_date did not follow the new date').toBe('2019-06-15');

  // post_date drives WordPress ordering, so it has to move too for the sermon
  // to actually reshuffle.
  const core = await (await page.request.get(`/wp-json/wp/v2/ss_sermon/${postId}`)).json();
  expect(core.date, 'post_date did not move, so the sermon would not reshuffle').toContain('2019-06-15');

  // The body was set at creation and must have survived the re-run.
  expect(core.content.rendered).toContain('Long body from the automation');
  expect(core.content.rendered, 'post_content was overwritten on update').not.toContain('REWRITTEN BODY');
});

test('rejects a payload with no sermon_title', async ({ page }) => {
  const nonce = await nonceFor(page);
  const res = await publish(page, nonce, { series_name: 'No Title Series' });
  expect(res.status()).toBe(400);
});

// Multi-campus churches publish each campus's version of a message as its own
// sermon (own notes, own description) into one shared series. The second
// campus must not overwrite the first, the versions cross-link, and a series
// reads as one campus's run of messages.
test('each campus publishes its own version, and the versions cross-link', async ({ page }) => {
  test.setTimeout(180_000);
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const north = `North ${runId}`, south = `South ${runId}`;
  const seriesName = `Campus Series ${runId}`;
  // Back-dated so the [ss_latest_hero] slot the smoke suite asserts on is untouched.
  // Week 1: identical titles. Week 2: the same message titled slightly differently.
  const plan = [
    { key: 'n1', campus: north, date: '2017-03-04', title: `Campus Probe ${runId}` },
    { key: 's1', campus: south, date: '2017-03-05', title: `Campus Probe ${runId}` },
    { key: 'n2', campus: north, date: '2017-03-11', title: `Campus Probe ${runId} – week two` },
    { key: 's2', campus: south, date: '2017-03-12', title: `The Campus Probe ${runId} Week Two` },
  ];
  const ids = {};
  for (const [i, p] of plan.entries()) {
    const res = await publish(page, nonce, { sermon_title: p.title, campus: p.campus, date: p.date,
      ...(i === 0 ? { series_name: seriesName } : {}) });
    const body = await res.json();
    expect(body.status, `${p.key} should be a new sermon`).toBe('created');
    ids[p.key] = body.post_id;
  }
  expect(ids.s1, 'South overwrote North\'s sermon of the same title').not.toBe(ids.n1);

  // Re-publishing North's week 1 still updates North's sermon in place.
  const again = await (await publish(page, nonce, { sermon_title: plan[0].title, campus: north,
    date: plan[0].date, short_description: 'North again' })).json();
  expect(again.status).toBe('updated');
  expect(again.post_id).toBe(ids.n1);

  // File the other three into the series; Bulk Edit numbers all four by date.
  const all = await (await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100')).json();
  const seriesId = all.find((s) => s.id === ids.n1).series_id;
  await page.goto(`/wp-admin/edit.php?post_type=ss_sermon&post_status=all&ss_series_filter=none&s=${runId}`);
  for (const p of plan.slice(1)) {
    await page.locator('#the-list tr', { has: page.locator('.row-title', { hasText: new RegExp(`^${p.title}$`) }) })
      .locator('input[type=checkbox]').check();
  }
  await page.locator('#bulk-action-selector-top').selectOption('edit');
  await page.locator('#doaction').click();
  await page.locator('#bulk-edit select[name="ss_bulk_series"]').selectOption(String(seriesId));
  await page.locator('#bulk-edit #bulk_edit').click();
  await page.waitForLoadState('networkidle');

  // Browse as a visitor would, in a fresh tab: after the Bulk Edit screen, or
  // after following a link, a headless tab stops producing animation frames,
  // which stalls every later click in it.
  const visitor = await page.context().newPage();

  // North's week 2: South's version linked, North's own run of the series.
  await visitor.goto(`/?p=${ids.n2}`);
  const sw = visitor.locator('.ss-campus-switch');
  await expect(sw.locator('.is-current')).toHaveText(north);
  const southLink = sw.locator('a.ss-campus-pill', { hasText: south });
  await expect(southLink).toHaveCount(1);
  await expect(visitor.locator('.ss-sermon-kicker')).toContainText('Message 2 of 2');
  await expect(visitor.locator('.ss-series-pos')).toHaveText('2/2');
  await expect(visitor.locator('.ss-nav-prev .ss-nav-title'), 'Previous should stay on North')
    .toHaveText(plan[0].title);
  expect(await visitor.locator('.ss-back-link').getAttribute('href')).toContain(`campus=${north.toLowerCase().replace(' ', '-')}`);

  // Following the link lands on South's own version, which links back.
  await southLink.click();
  await expect(visitor.locator('h1.ss-sermon-title')).toHaveText(plan[3].title);
  await expect(visitor.locator('.ss-campus-switch .is-current')).toHaveText(south);
  await expect(visitor.locator('.ss-campus-switch a.ss-campus-pill', { hasText: north })).toHaveCount(1);

  // The shared series lists all four, or one campus's two. In another fresh
  // tab: following a link stalls animation frames in this one too.
  const browse = await page.context().newPage();
  await browse.goto(`/?p=${seriesId}`);
  await expect(browse.locator('.sermon-suite-in-series .gcc-sermon-card')).toHaveCount(4);
  await browse.locator('.ss-campus-filter a', { hasText: south }).click();
  await expect(browse.locator('.ss-campus-filter a[aria-current="page"]')).toHaveText(south);
  await expect(browse.locator('.sermon-suite-in-series .gcc-sermon-card')).toHaveCount(2);
  await expect(browse.locator('.sermon-suite-in-series .gcc-card-campus').first()).toHaveText(south);

  // The editor shows the link too, so a wrong or missing match is visible there.
  await page.goto(`/wp-admin/admin.php?page=ss-edit-sermon&post_id=${ids.n2}`);
  await expect(page.locator('.ss-ed-campus-links')).toContainText(`${south}: ${plan[3].title}`);
});

// The everyday multi-campus flow: automation publishes every campus's version
// straight into the series, with an all-campus week in the middle. Nothing is
// filed by hand, so the series must list them all, and the all-campus week
// must keep a visitor on their own campus's run of the series.
test('a series filled through the API lists every message and keeps the visitor\'s campus', async ({ page }) => {
  test.setTimeout(120_000);
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const north = `North ${runId}`, south = `South ${runId}`;
  const seriesName = `Campus Run ${runId}`;
  // Week 3 is titled in Korean, punctuated differently per campus.
  const plan = [
    { key: 'n1', campus: north, date: '2017-04-01', title: `Campus Run ${runId}` },
    { key: 's1', campus: south, date: '2017-04-02', title: `Campus Run ${runId}` },
    { key: 'a2', campus: '',    date: '2017-04-09', title: `Campus Run ${runId} Together` },
    { key: 'n3', campus: north, date: '2017-04-15', title: `하나님의 영광 ${runId}` },
    { key: 's3', campus: south, date: '2017-04-16', title: `하나님의 영광 – ${runId}` },
  ];
  const ids = {};
  for (const p of plan) {
    const body = await (await publish(page, nonce, { sermon_title: p.title, date: p.date, series_name: seriesName,
      ...(p.campus ? { campus: p.campus } : {}) })).json();
    expect(body.status, `${p.key} should be a new sermon`).toBe('created');
    ids[p.key] = body.post_id;
  }
  const all = await (await page.request.get('/wp-json/sermon-suite/v1/sermons?per_page=100')).json();
  const seriesId = all.find((s) => s.id === ids.n1).series_id;
  const northSlug = north.toLowerCase().replace(' ', '-');

  await page.goto(`/?p=${seriesId}`);
  await expect(page.locator('.sermon-suite-in-series .gcc-sermon-card'), 'API-published sermons missing from their series')
    .toHaveCount(5);
  await page.goto(`/?p=${seriesId}&campus=${northSlug}`);
  await expect(page.locator('.sermon-suite-in-series .gcc-sermon-card')).toHaveCount(3);

  // North's week 3 pairs with South's despite the different punctuation.
  await page.goto(`/?p=${ids.n3}`);
  await expect(page.locator('.ss-campus-switch a.ss-campus-pill', { hasText: south })).toHaveCount(1);
  await expect(page.locator('.ss-sermon-kicker')).toContainText('Message 3 of 3');

  // Previous is the all-campus week, reached with North still in hand.
  const prev = page.locator('.ss-nav-prev');
  await expect(prev.locator('.ss-nav-title')).toHaveText(plan[2].title);
  expect(await prev.getAttribute('href')).toContain(`campus=${northSlug}`);
  await page.goto(await prev.getAttribute('href'));
  await expect(page.locator('h1.ss-sermon-title')).toHaveText(plan[2].title);
  await expect(page.locator('.ss-sermon-kicker')).toContainText('Message 2 of 3');
  await expect(page.locator('.ss-nav-prev .ss-nav-title')).toHaveText(plan[0].title);
  await expect(page.locator('.ss-nav-next .ss-nav-title')).toHaveText(plan[3].title);
  expect(await page.locator('.ss-back-link').getAttribute('href')).toContain(`campus=${northSlug}`);
});

// Campuses don't always title the week's message alike. Inside a shared series
// the same weekend is the same message, so the versions link anyway; outside
// it, a different title on the same weekend is a different message.
test('campus versions in one series link even when their titles differ', async ({ page }) => {
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const north = `North ${runId}`, south = `South ${runId}`, east = `East ${runId}`;
  const seriesName = `Renamed Run ${runId}`;
  const plan = [
    { key: 'n', campus: north, date: '2015-03-07', sermon_title: `Making Room ${runId}`, series_name: seriesName },
    { key: 's', campus: south, date: '2015-03-08', sermon_title: `Hospitality Starts Here ${runId}`, series_name: seriesName },
    { key: 'e', campus: east,  date: '2015-03-08', sermon_title: `A Word for Lent ${runId}` },
  ];
  const ids = {};
  for (const { key, ...payload } of plan) {
    const body = await (await publish(page, nonce, payload)).json();
    expect(body.status, `${key} should be a new sermon`).toBe('created');
    ids[key] = body.post_id;
  }

  await page.goto(`/?p=${ids.n}`);
  await expect(page.locator('.ss-campus-switch a.ss-campus-pill', { hasText: south }), 'same series and weekend should link')
    .toHaveCount(1);
  await expect(page.locator('.ss-campus-switch a.ss-campus-pill', { hasText: east }), 'a different message outside the series must not link')
    .toHaveCount(0);
  await page.goto(`/?p=${ids.s}`);
  await expect(page.locator('.ss-campus-switch a.ss-campus-pill', { hasText: north })).toHaveCount(1);
});

// A series the API creates for an undated sermon has no start date. Series are
// listed newest first by start date, and that sort used to drop any series
// without one, so it never reached the sermons page or the series endpoint.
test('a series with no start date still lists on the sermons page', async ({ page }) => {
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const seriesName = `Undated Series ${runId}`;
  const body = await (await publish(page, nonce, { sermon_title: `Undated ${runId}`, series_name: seriesName })).json();
  expect(body.status).toBe('created');

  await page.goto('/sermons/');
  await expect(page.locator('.gcc-archive-wrap .gcc-series-card', { hasText: seriesName })).toHaveCount(1);
  const series = await (await page.request.get('/wp-json/sermon-suite/v1/series?per_page=100')).json();
  expect(series.map((s) => s.title), 'the series endpoint lists it too').toContain(seriesName);
});

// The sermons page ([ss_latest_hero] + [ss_sermon_archive] in the fixture) gets
// one All / campus row. Picking a campus narrows the latest message and the
// series to what that campus heard, and the series links keep the campus.
test('the sermons page switches between campuses', async ({ page }) => {
  test.setTimeout(120_000);
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const hill = `Hill ${runId}`, vale = `Vale ${runId}`;
  const hillSlug = hill.toLowerCase().replace(' ', '-'), valeSlug = vale.toLowerCase().replace(' ', '-');
  const shared = `Shared Run ${runId}`, hillOnly = `Hill Only ${runId}`;
  const plan = [
    { campus: hill, date: '2013-05-04', sermon_title: `Shared Start ${runId}`, series_name: shared },
    { campus: vale, date: '2013-05-05', sermon_title: `Shared Start ${runId}`, series_name: shared },
    { campus: hill, date: '2013-05-11', sermon_title: `Hill Week ${runId}`, series_name: hillOnly },
    // Newer than the fixture's sermons, so it is Hill's latest message. Removed
    // at the end so the hero the other suites check is left as it was.
    { campus: hill, date: '2026-06-07', sermon_title: `Hill Latest ${runId}` },
  ];
  const ids = [];
  for (const body of plan) {
    const res = await (await publish(page, nonce, body)).json();
    expect(res.status).toBe('created');
    ids.push(res.post_id);
  }

  const hero = page.locator('.gcc-hero-title');
  const card = (name) => page.locator('.gcc-archive-wrap .gcc-series-card', { hasText: name });
  try {
    await page.goto('/sermons/');
    const row = page.locator('.ss-campus-tabs');
    await expect(row, 'one campus row for the hero and the archive together').toHaveCount(1);
    await expect(row.locator('.gcc-tag.active')).toHaveText('All');
    await expect(hero).toHaveText(plan[3].sermon_title);
    await expect(card(shared).locator('.gcc-series-card-count')).toHaveText('2 messages');

    // Vale: Hill's newer message and Hill's own series drop out.
    await row.locator('.gcc-tag', { hasText: vale }).click();
    await expect(page).toHaveURL(new RegExp(`campus=${valeSlug}`));
    await expect(page.locator('.ss-campus-tabs .gcc-tag.active')).toHaveText(vale);
    await expect(hero).not.toHaveText(plan[3].sermon_title);
    await expect(card(shared).locator('.gcc-series-card-count')).toHaveText('1 message');
    await expect(card(hillOnly)).toHaveCount(0);

    // Hill: its own series is back, and the shared series opens on Hill's run.
    await page.goto(`/sermons/?campus=${hillSlug}`);
    await expect(hero).toHaveText(plan[3].sermon_title);
    await expect(card(hillOnly)).toHaveCount(1);
    const href = await card(shared).getAttribute('href');
    expect(href).toContain(`campus=${hillSlug}`);
    await page.goto(href);
    await expect(page.locator('.sermon-suite-in-series .gcc-sermon-card')).toHaveCount(1);
    expect(await page.locator('.ss-back-link').getAttribute('href'), '"All Series" returns to Hill')
      .toContain(`campus=${hillSlug}`);
  } finally {
    await page.request.delete(`/wp-json/wp/v2/ss_sermon/${ids[3]}?force=true`, { headers: { 'X-WP-Nonce': nonce } });
  }
});

// A single-campus church can switch campuses off in Settings so the campus row,
// filters and editor field stay out of the way. Switching off must only hide
// campuses: saving a sermon meanwhile keeps the campus it already had.
test('campuses can be switched off in Settings without losing them', async ({ page }) => {
  test.setTimeout(120_000);
  const nonce = await nonceFor(page);
  const runId = Date.now();
  const east = `East ${runId}`, west = `West ${runId}`;
  const title = `Campus Toggle ${runId}`;
  const ids = [];
  for (const [campus, date] of [[east, '2016-05-07'], [west, '2016-05-08']]) {
    const body = await (await publish(page, nonce, { sermon_title: title, campus, date })).json();
    expect(body.status).toBe('created');
    ids.push(body.post_id);
  }

  // In its own tab: after a real form submit, a headless tab stops producing
  // animation frames, which stalls every later click in it.
  const setCampuses = async (on) => {
    const tab = await page.context().newPage();
    await tab.goto('/wp-admin/admin.php?page=sermon-suite-settings');
    await tab.locator('#ss-multi-campus').setChecked(on);
    await Promise.all([tab.waitForURL(/sermon-suite-settings/), tab.waitForLoadState('load'), tab.locator('#submit').click()]);
    await expect(tab.locator('.notice-success'), 'the save went through').toContainText('Settings saved');
    // The page that answers the save already has the menu right: it used to
    // lag one page behind, so a church that just switched campuses on saw no
    // Campuses item to set them up with.
    await expect(tab.locator('#adminmenu a[href*="taxonomy=ss_campus"]'), 'Campuses menu right after saving')
      .toHaveCount(on ? 1 : 0);
    // Switched on, the setting says where setup stands: here two campuses
    // already have sermons, so it's live.
    await expect(tab.locator('.ss-campus-setup')).toHaveCount(on ? 1 : 0);
    if (on) await expect(tab.locator('.ss-campus-setup')).toContainText('Campuses are live');
    await tab.goto('/wp-admin/admin.php?page=sermon-suite-settings');
    await expect(tab.locator('#ss-multi-campus')).toBeChecked({ checked: on });
    await expect(tab.locator('#adminmenu a[href*="taxonomy=ss_campus"]'), 'Campuses menu follows the setting')
      .toHaveCount(on ? 1 : 0);
    await tab.close();
    await page.bringToFront();
  };

  // On by default once two campuses are in use.
  await page.goto(`/?p=${ids[0]}`);
  await expect(page.locator('.ss-campus-switch .is-current')).toHaveText(east);

  try {
    await setCampuses(false);

    await page.goto(`/?p=${ids[0]}`);
    await expect(page.locator('h1.ss-sermon-title')).toHaveText(title);
    await expect(page.locator('.ss-campus-switch')).toHaveCount(0);

    // The editor hides the field, and saving leaves the stored campus alone.
    await page.goto(`/wp-admin/admin.php?page=ss-edit-sermon&post_id=${ids[0]}`);
    await expect(page.locator('#gcc-title')).toHaveValue(title);
    await expect(page.locator('#gcc-sermon-campus')).toHaveCount(0);
    const [saved] = await Promise.all([
      page.waitForResponse((r) => r.url().includes('admin-ajax.php') && r.request().method() === 'POST'),
      page.locator('#gcc-save-btn').click(),
    ]);
    expect((await saved.json()).success).toBe(true);
    // The save callback clears the unsaved-changes guard as it resets the
    // button; leaving before then gets the navigation held by beforeunload.
    await expect(page.locator('#gcc-save-btn')).toHaveText('Save Sermon');

    await page.goto('/wp-admin/admin.php?page=sermon-suite-shortcodes');
    await expect(page.locator('select[data-param="campus"]')).toHaveCount(0);
  } finally {
    await setCampuses(true);
  }

  // Back on: the campus survived the save, and the versions link up again.
  await page.goto(`/?p=${ids[0]}`);
  await expect(page.locator('.ss-campus-switch .is-current')).toHaveText(east);
  await expect(page.locator('.ss-campus-switch a.ss-campus-pill', { hasText: west })).toHaveCount(1);
  await page.goto(`/wp-admin/admin.php?page=ss-edit-sermon&post_id=${ids[0]}`);
  await expect(page.locator('#gcc-sermon-campus option:checked')).toHaveText(east);
});
