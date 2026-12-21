# Sermon Suite

**By Comms.Church**

A modern WordPress sermon library plugin. Organize sermons by series, embed YouTube videos, filter by topic, link scripture to Bible Gateway, and manage downloadable resources — all from a purpose-built admin interface.

## Pay what's fair

This plugin is free so churches can spend less on their websites. If you use it in paid work — building or managing church websites for a fee — we ask that you [pay what you think is fair](https://buy.stripe.com/00w5kD8BF21R6SigP62B201). There are no license keys and no checks; it's the honor system. It keeps the plugins maintained and free for everyone else.

---

## Features

- Custom sermon and series post types with a clean, purpose-built editor
- YouTube video embedding with thumbnail preview
- Bible book/chapter/verse picker with auto-generated Bible Gateway links
- Topic filtering, speaker tagging, scripture indexing
- Multi-campus: each campus's version of a message cross-linked, campus views of a shared series
- Downloadable resources (PDFs, devotionals, notes, links) per sermon
- Series-first archive with grid and list layouts
- Latest Message hero banner — auto-updates every Sunday
- Related sermons (by series and topic) on single sermon pages
- Collapsible sermon notes/outline section
- YouTube playlist sync — paste a playlist URL, create sermon drafts automatically
- Series Engine CSV importer with dry-run and batch processing
- Full REST API at `/wp-json/sermon-suite/v1/`
- Gutenberg blocks for all display types
- Shortcode support for Bricks, Elementor, Divi, and any page builder
- Brand color customization in Settings

---

## Installation

1. Upload the `sermon-suite/` folder to `/wp-content/plugins/`
2. Activate in **Plugins → Installed Plugins**
3. Go to **Settings → Permalinks** and click Save
4. Go to **Sermons → Settings** to configure your sermons page and brand colors

---

## Gutenberg Blocks

Search **"Sermon Suite"** in the block inserter. Five blocks available:

| Block | Description |
|---|---|
| Sermon Archive | Series grid or list with topic filter |
| Latest Message Hero | Auto-updating cinematic banner |
| Series Grid | Standalone series card grid |
| Sermon Player | Single sermon embed |
| Related Sermons | More from series + topic |

---

## Shortcodes

| Shortcode | Description |
|---|---|
| `[ss_sermon_archive]` | Full archive (grid or list layout) |
| `[ss_latest_hero]` | Latest message hero banner |
| `[ss_series_grid columns="3"]` | Series card grid |
| `[ss_sermon_player id="X"]` | Single sermon embed |
| `[ss_related_sermons id="X"]` | Related sermons |

Use in any page builder via a Shortcode element, or in Gutenberg via the Shortcode block.

---

## REST API

Base URL: `https://yoursite.com/wp-json/sermon-suite/v1/`

| Endpoint | Description |
|---|---|
| `GET /series` | All series — params: `per_page`, `page`, `topic`, `featured` |
| `GET /series/{id}` | Single series with all sermons |
| `GET /sermons` | All sermons — params: `per_page`, `page`, `series_id`, `topic`, `speaker`, `search`, `year` |
| `GET /sermons/{id}` | Single sermon with full data |
| `GET /topics` | All topics with counts |
| `GET /speakers` | All speakers |

---

## Importing from Series Engine

1. In Series Engine: **Tools → Export**
2. In Sermon Suite: **Sermons → Import CSV**
3. Upload the CSV, run Dry Run to preview, then import for real

---

## Brand Colors

**Sermons → Settings → Brand Colors** — seven color pickers with a live preview card. Changes apply instantly to the front end via CSS variables.

---

## Multiple Campuses

Each campus publishes its own version of a message (own speaker, notes, description) as its own sermon, into one shared series. Versions are **cross-linked, not merged**: a sermon page shows a Campus row linking to the other campuses' versions.

**Setup:** tick Settings → "This church has more than one campus", add the campuses under Sermons → Campuses, then give each sermon its campus (or none, for a message every campus shares). Nothing changes for visitors until two campuses each have a sermon.

- **Matching is computed per request, never stored.** The dates must be within two days of each other, the campuses must differ, and either the titles match after `ss_title_key()` normalizes them (letters and digits in any script, lowercased, punctuation and a leading "The" dropped) or both sermons are in the same series, so a campus that titles the week's message its own way still links. A title match beats a series-only match, then the nearer date wins, one version per campus. The catch: a campus that preaches a one-off inside a shared series links to whatever the other campus preached that weekend. Fixing a title, date or series fixes the link. The editor's Campus box shows what matched ("Also at"), so a miss is visible there.
- **Shared series.** `?campus=` narrows a series to one campus plus all-campus sermons. Position, Previous/Next and "Message X of Y" come from that list, not the raw `_ss_series_order`. Links into all-campus sermons carry `?campus=`, so a simulcast week keeps the visitor on their campus.
- **Sermons page switch.** `[ss_latest_hero]` and `[ss_sermon_archive]` show an All / campus row (`.ss-campus-tabs`) once there are two campuses with sermons. Picking one reloads with `?campus=`: the hero shows that campus's latest (its own or an all-campus message), the archive lists only series that campus preached in, with that campus's counts, and series links keep `?campus=` (so does the series page's "All Series" link back). A page with both shortcodes gets one row, above whichever renders first; `[ss_campus_switch]` places it by hand, and `campus_switch="false"` turns it off on either. The once-per-page flag resets after `wp_head`, so an SEO plugin rendering the content for a description can't use it up. A series assigned to other campuses only counts the sermons explicitly at the picked one.
- **Publish API.** With `campus`, only that campus's sermon (or one with no campus yet) counts as the same sermon, so the second campus never overwrites the first. Sermons published into a series get numbered by date, and a series the API creates starts on its first sermon's date. Series lists keep series with no start date (sorted last) rather than dropping them, which is what hid API-made series from the sermons page before 3.5.
- **Settings → "This church has more than one campus".** Automatic by default: on once sermons sit at two or more campuses. When off, every campus option, filter and label is hidden, and nothing is deleted (saving a sermon keeps its campus). A choice that matches the automatic state is stored as automatic, so saving Settings before a second campus exists doesn't lock campuses off. While on, a note under the setting says where setup stands (add campuses → give sermons a campus → live) with each campus's sermon count. The Campuses menu reads a choice being saved straight from the request, since Settings saves inside its page, after the admin menu is built.

---

## YouTube Playlist Sync

On any series edit screen, paste a YouTube playlist URL and click **Sync Now**. New videos become sermon drafts automatically. Existing sermons and any edits you've made are never overwritten. Requires a free YouTube Data API v3 key (set in Settings).

---

## Requirements

- WordPress 6.0+
- PHP 7.4+
- Any theme or page builder

---

## By Comms.Church

Built for churches of all sizes. [comms.church](https://comms.church)
