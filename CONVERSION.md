# littlemiamistatepark.org — Joomla 3 → Drupal 11

A rebuild of the Friends of the Little Miami State Park site on Drupal 11 with
Drupal Canvas and the Jarvis theme. Everything on the site is produced by
scripts from crawled data, so the whole thing can be rebuilt from scratch:

```bash
./scripts/rebuild.sh
```

That drops the database, reinstalls Drupal, applies the Jarvis recipe and runs
the build scripts in order. No content is hand-entered through the UI.

Local URL: https://lmsp.ddev.site (admin / admin)

## What came across

| | Count |
|---|---|
| News articles | 58 |
| Safe Trails columns | 55 |
| History articles | 16 |
| Basic pages | 12 |
| Documents in the library | 55 |
| Meeting minutes (2014–2026) | 107 |
| Images | 348 |

Every PDF on the old site was captured — 165 document files in all, verified
against every document link in the crawled HTML (one, a fillable volunteer
agreement, was missing from the mirror and fetched directly).

## How it is put together

**Articles** are one content type (Jarvis `blog`) plus a `field_section` list
field with three values: News, Trail Safety, History. Three views filter on it:
`/news`, `/trail-safety`, `/history`. One content type, not three, because
nothing but the listing differs.

**Documents** are core Media of the `document` type with two added fields:
`field_doc_category` (a taxonomy, so the client can add categories) and
`field_doc_date`. No wrapper content type — Media already holds a file, has a
name, a canonical page and a library UI for adding more.

Two views read that one pool:

- `/documents` — a sortable table with a title search and a category filter.
- `/meeting-minutes` — the same documents filtered to the two Minutes
  categories, grouped by year, newest first.

**Displaying the PDFs.** The document title links straight to the file, which
the browser opens in its own PDF viewer — that already does zoom, text search,
print and download, on desktop and mobile, with no library to ship or maintain.
The table carries the file name, size and date so a reader knows what they are
about to open. Each file is stored under a name made from its title, so a saved
download reads `trail-adopters-guide-full-version.pdf` rather than the old
site's `trail_adopter_guide_v2.10_rev2015.11.21.pdf`.

If inline previews are ever wanted, the upgrade path is a field formatter
rendering an `<iframe>`; nothing here has to change for it.

**The front page** is a Canvas page built from Jarvis components, in the order
a visitor actually needs: trail conditions and closures first (the single most
common reason someone opens this site), then the scale of the thing, then
plan-a-visit cards, who the Friends are, the latest news, how to help, and the
volunteer tools. The old home page was one paragraph followed by a paginated
list of every news item ever posted.

Every number on it is sourced from the old site, not invented: 50 miles and
"all-volunteer" from the old home page copy, 1.3M trail visits from "2017 Trail
Usage Tops 1.3 Million", four Buckeye Trail Towns from the Morrow article.

**Old URLs still work.** Articles and pages carry their old Joomla path as a
second alias. The five listing pages became views, which cannot be reached by
an alias, so each view has a second page display at its old path. Verified: a
205-URL crawl of the local site returns zero failures, and the old
`/volunteers/documents-forms`, `/volunteers/meetings`,
`/park-and-trail/trail-safety`, `/park-and-trail/history-park-trail`,
`/volunteers/archive2` and `/293-morrow-a-buckeye-trail-town` all resolve.

## The build scripts

| File | What it does |
|---|---|
| `scripts/rebuild.sh` | The whole thing, start to finish |
| `scripts/setup.php` | Vocabulary, fields, the five views, date formats |
| `import/import.php` | Articles, pages, documents, media, aliases |
| `scripts/cleanup-and-menus.php` | Drops the Jarvis demo content, builds the menus |
| `scripts/newsletter-form.php` | The newsletter Webform and its page |
| `scripts/branding.php` | Site identity, footer, document-library CSS |
| `scripts/frontpage.php` | The Canvas front page |

Source data lives in `import/`: `sitedata.json` (pages and articles),
`documents.json`, `meetings.json`, `joomla-content.json` (the article table,
for dates and published state) and `assets/` (every file the old site served).
`documents.json` is curated by hand — see below.

`import/assets/` is **not** in git: it is 245 MB of the old site's PDFs and
photos. Rebuild it on a fresh clone before the first `rebuild.sh`:

```bash
cd import/crawl && ./mirror.sh
```

That re-crawls the live Joomla site and regenerates `sitedata.json` and
`meetings.json` along with the assets. It deliberately does not overwrite
`documents.json`.

## Things worth knowing

**The logo lives in the repo**, at `import/logo/flmsp-logo.png`, and
`branding.php` installs it. Replacing that file and rebuilding changes the
logo; no upload needed.

Uploading one through `/admin/appearance/settings/jarvis` alone does *not*
work, and the reason is worth knowing: Jarvis renders its header from a Canvas
`page_region`, and the branding component in that region carries its own
`use_site_logo` / `use_site_name` flags. The theme settings form sets
`logo.path` correctly and the header still shows the site name, because the
component — not the theme setting, and not the block entity — decides what is
used. Same for the footer, which is why a block placed in the "footer" region
never appears.

**Images are placeholders.** The hero and section photos are the best of the
old site's own pictures. The hero is currently an aerial of the Beechmont
connector construction, which is not what that band wants long term.

**Primary comes from the logo**, set in `scripts/branding.php`: the maroon
`#98012e` of its lettering. Secondary stays Jarvis's navy `#1b2a4a` — the
logo's orange was tried there and read badly at button and band size. Every
pair the theme checks clears 4.5:1 (lowest is 8.8:1). The footer is a very
dark maroon rather than Jarvis's stock black.

These are config, so **anything set by hand on
`/admin/appearance/settings/jarvis` is wiped by the next rebuild.** Change the
colours in `branding.php`.

Jarvis only ties link colour to Primary inside its coloured sections and
cards; plain content keeps Bootstrap's compiled blue. An asset_injector
stylesheet (`flmsp_links`) sets it on `.jarvis-content`, scoped so the dark
footer and the coloured sections keep the link colours they compute for
contrast.

**Imported bodies are cleaned on the way in** (`import/import.php`). Joomla's
editor wrote its headings as `<span style="font-size: 14pt; color: #008000">`
rather than as headings, so those paragraphs become real `<h2>`s and the
leftover colour, size, family and background declarations are stripped — they
fought the palette. Its `<p>&nbsp;</p>` spacers go too. A body that opens with
its picture gives that picture to the card banner; the first version of that
only matched a bare `<p>` wrapper, so articles wrapped in `<em>` kept the image
inline and their cards had none.

**Joomla cloaked every email address** behind a script that assembles the
`mailto:` link from entity-encoded fragments — without JavaScript the reader
got "This email address is being protected from spambots" and nothing else,
and it left `<script>` tags in body content. The importer decodes the twelve
addresses (all five board contacts among them) and writes ordinary links. The
fragments are read by scanning rather than by matching to the next semicolon,
since the encoded characters are entities like `&#97;` and so the statements
are full of semicolons. Two scripts remain, both third-party embeds that
belong there: the Volgistics application form and the donations page.

The contact list also arrived with a mailto anchor wrapped around a cloak
(a Gmail paste, going by the `class="im"` left behind) and an anchor with
nothing inside it. The decoder swallows a wrapping anchor so the address does
not end up as a link inside a link, and empty anchors are dropped.

**Body markup is cleaned generically**, so these hold for the whole import,
not the pages they were found on: a table with a single cell is Joomla boxing
a heading and is unwrapped, an `<h1>` inside a body becomes an `<h2>` (the
page title is the h1), and fixed pixel sizes come off tables — a two-column
plant list arrived at 308x590 and would not fit a phone.

**Core's align filter floats an image and sets nothing else**, so body text ran
straight into the pictures it wraps. The `flmsp_prose` stylesheet adds the
margins, stacks the image on phones, and styles the pager, which core renders
as a plain bulleted list of page numbers.

Those rules name **both `.jarvis-text` and `.jarvis-wysiwyg`**: an article's
body renders inside the first, a page's inside the second, and 49 bodies carry
a floated image. A rule written for one of them silently misses most of the
site.

**Media's image field label is hidden**, set in `setup.php`. It ships as
`visually_hidden`, the literal word "Image" — harmless on a page, but a views
teaser strips the tags and keeps the text, so cards for articles with embedded
pictures read "Image".

**Section archives are cards.** A views page gets no container from Jarvis —
`page.html.twig` goes edge-to-edge when a page has no sidebars so Canvas
columns can bleed — so News, Trail Safety and History ran flush against the
viewport edge, with each article as loose text and whatever size its hero
banner happened to be. `section_view()` now boxes the view and crops the
images, and the `flmsp_article_cards` stylesheet gives equal-height cards. The
"Read More" link lost the full article title from its visible text and keeps it
in a `visually-hidden` span, so screen readers can still tell a page full of
them apart. The document library is boxed the same way, in its own stylesheet,
with a wider maximum so the four-column table does not wrap.

**Dates come from the Joomla database.** The public pages exposed dates only
through the home-page RSS feed, which covers News alone — nothing at all for
Safe Trails or History. A query export of `ivgzl_content` (kept as
`import/joomla-content.json`, with the raw dump beside it) fills them in: all
129 articles are now dated, none inferred. The 47 dates the RSS feed had
already given agreed with the database exactly, which validates both.

Two articles are imported unpublished, because they were not published on the
old site either: "Anniversary Trail Ride" (archived) and the 404 page.

**85 published articles were deliberately left out.** The database holds 237
published articles; the public navigation linked 136 of them. The other 101
are live and load fine by direct URL — they were simply unreachable by
clicking, most of them linked from the Trail Mail email newsletter instead.
Of those, 16 turned out to be pages or duplicates already carried over. The
remaining 85 fall into two groups, and Rod's call on 2026-11-05 was to leave
both where they are:

- **48 feature articles**, 2015–2024, roughly seven a year: "Ghost on the
  Trail", "Wheelchair Racer", "Ten Years of Trail Mail". Importing them as
  News would roughly double that archive.
- **25 "Trail Taste Adventure" entries**, all 2017–18: an eat-and-drink guide
  to stops along the trail. Its menu item was trashed on the old site, so it
  was retired on purpose.

A further 36 articles are archived in Joomla (31 old homepage news, 5 in the
Archive category); those were skipped too.

Nothing was deleted on the Joomla side, so any of this can be pulled in later:
the ids are listed in `import/orphan-groups.json`, and the bodies are still at
`https://littlemiamistatepark.org/<id>-<alias>`.

**Defects in the source site, carried over or worked around:**

- The "Recommended Native Trees" plant list is a PNG, not a PDF, and its link
  on the old page was broken. It is in the library as an image.
- "Purchase Approval & Reimbursement" linked to the mileage policy PDF. The
  library points at the correctly named file.
- The word "Policies" on the Documents page had its first letter wrapped in a
  stray link to the park management plan.
- Seven news items were "Read more" teasers pointing at the real article. They
  are dropped; every target was checked to exist first.
- The Documents & Forms markup is damaged enough that no parser gets it right —
  titles sit before the link, the link text is the revision date, and category
  headings are coloured spans that are sometimes split mid-word. That page's
  48 links were therefore read by hand into `import/documents.json`, and the
  categories were taken from the folder each file lives in, which is clean.
  `import/documents.generated.json` is what the parser produced, kept for
  comparison only.

**The newsletter form stores submissions and emails them** to
`trailmail@flmsp.org`, the Communication Coordinator who edits Trail Mail —
the address the old site published for newsletter business. Change RECIPIENT
in `scripts/newsletter-form.php`; the handler is rewritten on every run, so an
edit made in the admin UI will not survive a rebuild. From is the site email,
since a From of the subscriber's own address would fail SPF at most hosts, and
their address is the Reply-To instead. Verified end to end against DDEV's
Mailpit.

**The form serves its own URL.** It is not a block and not a field on a node.
Both were tried and neither renders: Jarvis builds its regions from Canvas, so
a block in the "content" region is never output, and Canvas renders a node
from its own components, so the node's view display is ignored too. The block
plugin builds correctly in isolation, which is what makes that failure so
quiet — the page simply comes back without it. Webform can own a path
(`settings.page_submit_path`), which needs neither, and the intro paragraph
moved into the form as its first element.

**The Calendar page** keeps the old Google Calendar iframe unchanged.

## Deployed to dev

`https://dev.littlemiamistatepark.org`, replacing the Drupal 11 site that was
there. **The live Joomla site at `littlemiamistatepark.org` was not touched**
— it is a separate docroot (`~/public_html`) in the same cPanel account.

- Host: `ssh nti-root` (23.111.173.74, cPanel). The account's own key
  (`nti-littlemiamistate`) is not installed, so the work went through root.
- Docroot: `~/dev.littlemiamistatepark.org/public_html`, PHP 8.3 (the live
  site is still on 7.4). Database `littlemiamistate_2026drupal`.
- **Backup of what was replaced:** `~/pre-replace-20261105-151511/` — a 2.4 MB
  database dump and a 503 MB tarball of the whole docroot, plus the original
  `settings.php`.

What was shipped: `web/` to `public_html/`, and `vendor/`, `recipes/`,
`scripts/`, `composer.json`, `composer.lock` to the project root, then the
local database dump over the top. **Their `settings.php` was kept** — it holds
the database credentials and hash salt — so it is excluded from the rsync, as
is `sites/default/files`, which is synced separately.

Three things that bit, worth knowing before the next deploy:

- **The docroot is `public_html`, not `web`.** Our `vendor/composer/autoload_*`
  has `web/` compiled into it, so Drush died with "Failed opening
  web/core/includes/bootstrap.inc". A `web -> public_html` symlink in the
  project root fixes it and keeps our own `composer.json` consistent there.
- **macOS permissions travel.** rsync preserved 600/700, so Apache could not
  read a single static file — jQuery 404ed and the pages came back unstyled.
  The tree needs 755/644 afterwards, with `sites/default/files` at 775/664 and
  `settings.php` at 444.
- **The asset_injector CSS silently vanished.** Drupal built its aggregates
  while those files were still unreadable, dropped them without a word, and
  cached that. The archives rendered with no cards and blue links. Deleting
  `sites/default/files/asset_injector` and re-saving the four injectors brings
  them back; check an aggregate for `flmsp-cards` rather than trusting a
  cache clear.

Drush there, run from `public_html`:

```
/opt/cpanel/ea-php83/root/usr/bin/php ../vendor/drush/drush/drush.php --uri=https://dev.littlemiamistatepark.org <command>
```

**The admin password was rotated** to a random value that was not kept. Get in
with a one-time login link: `drush uli` as above.

**The dev site is noindexed** — `robots.txt` disallows everything and
`.htaccess` sends `X-Robots-Tag: noindex, nofollow`, so this copy cannot
compete with the real site in search. Both live in the docroot, so a redeploy
overwrites them.

**Core is 11.4.11**, updated from 11.4.5 along with the contrib the advisories
named: webform 6.3.1, ai 1.4.11, editoria11y 3.0.13. `composer audit` was
reporting 50 advisories across 12 packages and now reports none. The update
ran locally first — `updb`, then a full rebuild from an empty database — and
only then went to the server.

Canvas was deliberately **not** moved from 1.10.0 to 1.12.0. It renders every
page on the site, no advisory names it, and a page-builder upgrade is not
something to bundle into a security update. `canvas` 1.10.0, `gemini_provider`
1.0.1 and `save_edit` 2.1.0 are all flagged **revoked** — withdrawn by their
maintainers rather than vulnerable — so they are worth moving, separately and
with a look at each.

`composer.json` now pins `platform.php` to **8.3**, the server's version. The
laptop runs 8.4, so without it the resolver can pick packages the server
cannot run.

Two more things that bit on the second deploy:

- **`vendor/drush/drush/drush` needs its execute bit.** The blanket `chmod 644`
  over `vendor/` strips it, and `drush updb` then fails with "Permission
  denied" from inside its own launcher while `drush status` still works,
  because only the subprocess path goes through that script.
- **The Home menu item disappeared.** `core.menu.static_menu_link_overrides`
  on the server held `standard__front_page: enabled: false`, so every cache
  rebuild re-disabled the link that the imported database had enabled. Clearing
  that config's `definitions` and rebuilding the menu links fixes it for good.
  Worth checking after any database import: the symptom is a menu item that
  reappears when you set `menu_tree.enabled` by hand and vanishes again on the
  next `drush cr`.

There is deliberately **no deploy script**. The next change may well be made on
the server rather than here, and a one-button rsync would overwrite it.

**Not done:** no redirect module (old URLs are handled by aliases and second
view displays instead), no search page, no analytics, no production deploy.
