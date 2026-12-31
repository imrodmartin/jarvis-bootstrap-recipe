# Jarvis — a complete Drupal site, one recipe

Jarvis is a component-driven Drupal theme (Bootstrap 5, Single Directory
Components, WCAG 2.2 AA safeguards built in) plus a Drupal recipe that stands
up a **fully functional site** around it: Drupal Canvas visual editing, demo
content, forms, editorial workflow, SEO defaults, an accessibility checker,
and a configured AI stack. One apply, working site.

## What you get

- **The Jarvis theme** — 23 SDC components (hero, cards, CTA, stats, people,
  video, maps, 1/2/3/4-column layouts, rich text …) with automatic WCAG
  contrast enforcement: image overlays darken until text passes AA, unsafe
  colour picks fall back to safe ones, and the theme settings form shows live
  contrast badges with one-click fixes.
- **Drupal Canvas**, wired: components organised into folders, 5 reusable
  patterns, content templates for the Blog/Basic content types, and
  two editable demo Canvas pages (a component showcase and a Component
  Examples page).
- **Demo content** — home page, about page, accessibility statement, four
  blog posts, media, menus. The front page is the Canvas component
  showcase (`/page/2`).
- **A real admin experience** — Claro admin theme, the core Navigation
  sidebar with working Content/Media/Files/People listings, shortcuts,
  field & views UIs.
- **Site features** — Webform (contact form included), editorial workflow
  (ships unassigned; opt content types in), Metatag with sane defaults,
  Editoria11y accessibility checker, antibot, social sharing, and more.
- **The AI stack, configured** — providers (OpenAI/Anthropic/Gemini/
  ElevenLabs), nine Canvas AI agents, CKEditor AI, automatic image alt text.
  **No API keys ship in this repo** — see [AI keys](#ai-keys-optional).

> **In a hurry?** [docs/CHEATSHEET.md](docs/CHEATSHEET.md) — copy-paste ddev
> commands for the two common cases, plus a gotchas table.
> [docs/INSTALL.md](docs/INSTALL.md) is the same ground with the reasoning, the
> existing-site recipe, and updating. The sections below add the submodule and
> by-hand routes.

## Requirements

- Docker + [ddev](https://ddev.com) (or your own PHP 8.3+ / MariaDB stack)
- git, with submodule support
- Drupal 11.5 or later. The recipes install `text_with_summary`, which became
  its own core module in 11.5 and does not exist in 11.4. A site on 11.4 must
  update core before applying any Jarvis recipe.

## Create a site (the supported path)

The theme lives in its own repository as a git submodule, so the
`--recurse-submodules` flag is **required**:

### This also changes the path to public_html instead of web.

```bash
git clone --recurse-submodules https://github.com/imrodmartin/jarvis-bootstrap-recipe.git mysite
cd mysite && git mv web public_html && sed -i '' 's|"web/|"public_html/|g' composer.json && sed -i '' 's|^docroot: web$|docroot: public_html|' .ddev/config.yaml
ddev start -y && ddev composer install
ddev drush site:install standard --account-name=admin -y && ddev drush recipe /var/www/html/recipes/jarvis && ddev drush cr
```

Install with the **standard** profile — the tested, supported path.
On a standard-profile site, what Jarvis adds is namespaced
(`jarvis_html`, `jarvis_full_html`, …) so the site's own Basic HTML format and
block types are left untouched — Jarvis ships no block types of its own. Media types are the deliberate exception:
Jarvis uses core's own `image`, `remote_video`, `video` and `document`
bundles rather than namespaced copies, because contrib widely assumes those
names. Media types the site already has are left as they are.

Cloned without submodules by accident? `git submodule update --init` fixes it.

## Add Jarvis to an existing Drupal project (composer package — recommended)

The recipe is published as a composer `drupal-recipe` package that pulls in
the theme, the custom modules, and every contrib module. From your project
root (any docroot name — `web`, `public_html`, whatever your installer-paths
say):

```bash
composer config repositories.jarvis-recipe '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis-recipe","no-api":true}'
composer config repositories.jarvis-theme '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis","no-api":true}'
composer config repositories.jarvis-modules '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis-modules","no-api":true}'
composer require imrodmartin/jarvis-recipe drupal/ckeditor5_markdown \
  drupal/default_content:^2.0@beta drupal/ai_media_image:^1.0@alpha

drush cache:rebuild
drush recipe recipes/jarvis-recipe
drush cache:rebuild
```

Run the first `drush cache:rebuild` whenever the site was installed before the
`composer require`. Drupal caches its list of modules and themes, and without
the rebuild the recipe fails validation with *"jarvis" is not a known module
or theme*.

`"no-api": true` matters: all three repositories are public, but without it
composer calls `api.github.com` to read them, and on a host that cannot reach
it — shared hosting often can't, failing with `curl error 92 … HTTP/2` —
composer falls back to prompting for a GitHub token. None is needed. With
`no-api` it clones over plain HTTPS instead and the prompt never appears.
Under **ddev**, pass the absolute in-container path to the last two commands
(`ddev drush recipe /var/www/html/recipes/jarvis-recipe`): drush's working
directory is the docroot, while `recipes/` sits at the project root.

Last verified end-to-end on a blank `drupal/recommended-project` with the
standard profile (2026-07-29, released tags only — recipe v1.1.0, theme
v2.1.0, modules v1.1.0): theme lands in `themes/contrib/jarvis`, the
custom modules in `modules/custom/jarvis-modules` (Drupal discovers both
nested modules), the recipe in `recipes/jarvis-recipe`, and the apply produces
the full site. Notes:

- `drupal/ckeditor5_markdown` is spelled out because nothing else depends on
  it: it supplies the `markdownPaste` toolbar item that
  `editor.editor.jarvis_html` references, and without it the apply aborts with
  *"The provided toolbar item markdownPaste is not valid."*
- The two `@beta`/`@alpha` packages carry stability flags that only work in the
  root `composer.json` — that's why they're spelled out too.
- No drush yet? Add `drush/drush` to the same require.
- The three `repositories` lines disappear once the packages are on
  Packagist.

## Installing Drupal 11 with Jarvis on a Webserver Using `public_html` as the Docroot

### 1. Verify PHP configuration

Make sure PHP is updated and `memory_limit` is high enough for Composer.

### 2. Scaffold a fresh Drupal 11 project

```bash
composer create-project drupal/recommended-project:^11.5 tmp --no-install \
  && mv tmp/composer.json . \
  && rm -rf tmp
```

### 3. Point the docroot at `public_html` instead of `web`

```bash
sed -i 's|"web/|"public_html/|g; s|: "web"|: "public_html"|g' composer.json \
  && grep -n "public_html" composer.json | head
```

> **Check the output.** Every path in `composer.json` should now read `public_html/...`.
> If any still say `web/`, stop and paste the output before continuing.

### 4. Install Drupal core and Jarvis

Register the repositories:

```bash
composer config repositories.jarvis-recipe '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis-recipe","no-api":true}'
composer config repositories.jarvis-theme '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis","no-api":true}'
composer config repositories.jarvis-modules '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis-modules","no-api":true}'
```

Then require the packages:

```bash
composer require \
  imrodmartin/jarvis-recipe \
  drupal/ckeditor5_markdown \
  drupal/default_content:^2.0@beta \
  drupal/ai_media_image:^1.0@alpha \
  drush/drush
```

Composer places files as follows:

| Component | Destination |
| --- | --- |
| Theme | `public_html/themes/contrib/jarvis` |
| Custom modules | `public_html/modules/custom/jarvis-modules` |
| Recipe | `recipes/jarvis-recipe` |

> **Don't clone or copy any of those by hand.** That's what broke the last attempt.

### 5. Install the site

Fill in your real database credentials. This drops and recreates those tables.

```bash
vendor/bin/drush --root=public_html site:install standard \
  --db-url=mysql://DBUSER:DBPASS@localhost/DBNAME \
  --account-name=admin \
  -y
```

### 6. Apply the recipe

Use an absolute path. A relative path resolves against the docroot and fails.

```bash
vendor/bin/drush --root=public_html recipe "$(pwd)/recipes/jarvis-recipe" \
  && vendor/bin/drush --root=public_html cr \
  && vendor/bin/drush --root=public_html uli
```
## The theme is not standalone

`drupal/jarvis` requires `imrodmartin/jarvis-modules` (the `jarvis_canvas`
module) and declares it in both `composer.json` and `jarvis.info.yml`. This is
a hard dependency, not a nice-to-have: four templates call Twig filters that
module provides, and Twig raises `Unknown "…" filter` at compile time when they
are absent, so the theme white-screens rather than losing a feature.

| Template | Filter | Provides |
|---|---|---|
| `components/hero/hero.twig` | `jarvis_overlay_alpha` | Server-side WCAG overlay contrast |
| `components/card/card.twig` | `jarvis_overlay_alpha` | Server-side WCAG overlay contrast |
| `templates/jarvis-columns-shell.html.twig` | `jarvis_overlay_alpha` | Server-side WCAG overlay contrast |
| `components/image/image.twig` | `jarvis_image_style` | Named image styles on a Canvas image prop |

The module also supplies things that *do* degrade quietly rather than break:
the Remote video media picker on the video components (`x-jarvis-remote-video`
— without it Canvas falls back to an entity-reference autocomplete, so you can
only pick media you can already name), the Basic/Full HTML formats on rich-text
props (`x-jarvis-html-format`), and the auto-created Canvas template per
content type.

Because the theme now declares the dependency, Drupal refuses to install it
without the module and names what is missing, instead of failing at render
time. It also refuses to uninstall `jarvis_canvas` while Jarvis is installed.

Installing the theme on its own still means adding the modules repository —
the packages are VCS, not Packagist:

```bash
composer config repositories.jarvis-theme '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis","no-api":true}'
composer config repositories.jarvis-modules '{"type":"vcs","url":"https://github.com/imrodmartin/jarvis-modules","no-api":true}'
composer require drupal/jarvis
```

## Add Jarvis by hand (no composer package)

Prefer to vendor the pieces yourself? Assemble the four pieces, then apply:

```bash
# 1. Theme (its own repository)
git clone https://github.com/imrodmartin/jarvis.git web/themes/custom/jarvis

# 2. Recipe + custom modules, copied out of this repo
git clone --depth 1 https://github.com/imrodmartin/jarvis-bootstrap-recipe.git /tmp/jarvis-src
mkdir -p recipes web/modules/custom
cp -r /tmp/jarvis-src/recipes/jarvis recipes/
cp -r /tmp/jarvis-src/recipes/jarvis_ai recipes/
cp -r /tmp/jarvis-src/web/modules/custom/jarvis_canvas web/modules/custom/
rm -rf /tmp/jarvis-src

# 3. Contrib dependencies
composer require drupal/canvas drupal/canvas_field_component \
  drupal/twig_tweak drupal/linkit drupal/token_filter drupal/focal_point \
  drupal/ckeditor5_markdown \
  drupal/backup_migrate drupal/asset_injector drupal/simple_gmap \
  drupal/default_content drupal/editoria11y drupal/key drupal/ai \
  drupal/ai_agents drupal/ai_image_alt_text drupal/ai_media_image \
  drupal/ai_provider_anthropic drupal/ai_provider_openai \
  drupal/gemini_provider drupal/canvas_ai drupal/elevenlabs \
  drupal/webform drupal/webform_ui drupal/metatag drupal/antibot \
  drupal/extlink drupal/back_to_top drupal/coffee drupal/save_edit \
  drupal/better_exposed_filters drupal/better_social_sharing_buttons

# 4. Apply to a fresh/blank site (rebuild first so Drupal sees the new code)
drush cache:rebuild
drush recipe recipes/jarvis
drush cache:rebuild
```

**Different docroot?** Many hosts use `public_html` (or `docroot`) instead of
`web`. Nothing in the recipe cares — just aim the theme and custom-module
copies at *your* docroot (`public_html/themes/custom/jarvis`,
`public_html/modules/custom/…`). Composer places contrib wherever your
project's installer-paths already point, and `recipes/` lives at the project
root next to `composer.json`, not inside the docroot.

**Why isn't this one command?** Drupal recipes enable and configure modules —
they never download code; that is Composer's job by design. The clone flow
above is effectively two commands only because this repo's `composer.json`
already lists everything. On an existing project the `composer require` is a
one-time step; from then on it's `drush recipe` + `drush cache:rebuild`.

## Applying to a site that already has config

The recipe is built for a **blank site**, and applying it is an opinionated
takeover: default theme → Jarvis, admin theme → Claro, front page → the demo
Canvas page (`/page/2`), demo content imported. It will apply to a site that
already has content and config, but know what it does and does not touch:

- **Config the site already has is left exactly as it is.** The recipe ships
  `strict: false`, so it creates only the config names your site does not
  already own. Nothing of yours is overwritten.
- **The flip side is silence.** Where your site owns a drifted copy of
  something the recipe ships — a customised `views.view.content`, your own
  `image.style.large`, an existing `workflows.workflow.editorial` — the
  recipe's version simply never lands, and you get no warning. Expect to
  reconcile those by hand afterwards.
- **Watch for name collisions.** The recipe ships generic names that an
  existing site may already use for something else:
  `field.storage.node.field_body`, the `card`/`hero`/`image`/`text`/`video`
  block content types and their fields. Yours win; the components that expect
  the recipe's shape may not find what they need. The hero banner image style
  used to be on that list; it is now namespaced as
  `image.style.jarvis_hero_banner` so it can never be shadowed. The `document`
  and `video` media types go the other way on purpose — they keep core's names
  precisely so a standard-profile site reuses the ones it already has.
- **Config *actions* still run regardless** — they are what set the default
  theme, the front page and the text-format permissions, and they act on
  whatever config is there.

Want the recipe to stop rather than silently skip? Set `strict: true` in
`recipes/jarvis/recipe.yml` (core's default). Every config name the recipe can
supply — the ~217 files in `config/` plus the ~133 it pulls from other
extensions via `import:` — must then be absent or byte-identical, or the apply
throws `RecipePreExistingConfigException` before changing anything. That is a
clean abort with a named config, and on any real site it will almost certainly
trigger.

## AI keys (optional)

The AI stack installs fully configured but keyless — providers idle until
keys exist. Put your gitignored `key.key.*.yml` files (ids `openai`,
`claude`, `gemini`, `elevenlabs`) in `recipes/jarvis_ai/config/`, then:

```bash
ddev drush recipe /var/www/html/recipes/jarvis_ai
ddev drush cache:rebuild
```

No key files? The overlay is a harmless no-op. Key file shape and details:
[recipes/jarvis_ai/README.md](recipes/jarvis_ai/README.md).

## After install — worth knowing

- **Canvas component folders** are organised on cache rebuild (idempotent) —
  if the library ever shows everything under "Other", run `drush cr`.
- **Editing a Canvas content template**: enter through the Canvas app
  (`/canvas` → Templates panel → Content types). Deep links to the template
  editor 500 in Canvas 1.8 (upstream: [#3551708](https://www.drupal.org/i/3551708)).
- **AI in CKEditor** works on node/block forms. Inside the Canvas settings
  tray the AI button is inert (upstream gap in ai_ckeditor ↔ Canvas); use
  the Canvas **AI Panel** there instead.
- **Editoria11y** flags content accessibility issues on every page for
  logged-in editors — publish with zero flags.
- **Accessibility statement** ships at `/accessibility-statement` — replace
  the contact placeholder and review date before launch.
- Re-applying the recipe to the same site is not supported. It no longer stops
  at the config check (that was `strict`, now false — a re-apply validates and
  finds nothing new to create), but the config actions and the demo-content
  import run again, which is untested. Reinstall instead.

## Repository layout

| Path | What it is |
|------|------------|
| `recipes/jarvis/` | The site recipe: config, demo content, README |
| `recipes/jarvis_ai/` | Private keys-only overlay (key files gitignored) |
| `web/themes/custom/jarvis/` | The theme — git submodule of [imrodmartin/jarvis](https://github.com/imrodmartin/jarvis) |
| `web/modules/custom/jarvis_canvas` | **Required by the theme.** Canvas glue: overlay-contrast + image-style Twig filters, text formats on props, template CTA, folder organiser |

Deeper recipe details and known limitations:
[recipes/jarvis/README.md](recipes/jarvis/README.md).

## Cutting a release (maintainers)

This repository is the source of truth, but **composer installs from four
other repositories**, none of which update themselves:

| Composer package | Mirror repo | Source of truth here |
|---|---|---|
| `drupal/jarvis` | [imrodmartin/jarvis](https://github.com/imrodmartin/jarvis) | `web/themes/custom/jarvis/` (a submodule — already the real repo) |
| `imrodmartin/jarvis-modules` | [imrodmartin/jarvis-modules](https://github.com/imrodmartin/jarvis-modules) | `web/modules/custom/jarvis_canvas` |
| `imrodmartin/jarvis-recipe` | [imrodmartin/jarvis-recipe](https://github.com/imrodmartin/jarvis-recipe) | `recipes/jarvis/` |
| `imrodmartin/jarvis-install-recipe` | [imrodmartin/jarvis-install-recipe](https://github.com/imrodmartin/jarvis-install-recipe) | `recipes/jarvis-existing/` |

**Release the whole set together, or not at all.** These pieces are coupled: an
SDC prop can need a module hook to become editable, and a component can depend
on config the recipe ships. Publishing one without the others is how you get a
site where Canvas silently disables components — a theme-only bump would have
done exactly that when the Remote video picker landed (theme v2.2.0 needs
modules v1.2.0).

Untagged work is invisible to composer. A site pinned to `^2.1` keeps resolving
the old tag no matter how many commits sit on `master`.

The theme's own `composer.json` requires `imrodmartin/jarvis-modules` too, so a
**major** modules bump means editing that constraint in the theme repo before
tagging it — otherwise the theme resolves the previous major and its Twig
filters go missing.

```bash
# 0. If any SDC prop changed, update the component reference FIRST — it is
#    hand-written, nothing regenerates it, so it drifts silently.
#    web/themes/custom/jarvis/docs/components.html
#    Each component has a prop table AND an embedded copy of its .component.yml
#    in a <details class="src"> dropdown; both have to change.

# 0b. Pre-tag checks. Neither implies the other, and a green hashcheck does
#     NOT mean the recipe installs — jarvis-recipe v3.0.0 passed it and
#     fataled on every install.
ddev drush php:script scripts/check-content-import-order.php   # content import order
ddev drush php:script hashcheck                                # component active_version drift

# 1. Theme — the submodule IS the package repo, so just tag it.
cd web/themes/custom/jarvis && git tag -a vX.Y.Z -m "…" && git push origin master vX.Y.Z && cd -

# 2. Modules — mirror, then tag. --delete so removed files actually go away.
#    The mirror carries jarvis_canvas only; jarvis_blocks was retired and
#    dropped from the package at v2.0.0.
git clone https://github.com/imrodmartin/jarvis-modules /tmp/jm
rsync -a --delete web/modules/custom/jarvis_canvas/ /tmp/jm/jarvis_canvas/
cd /tmp/jm && git add -A && git commit -m "Sync from jarvis-bootstrap-recipe: …" \
  && git tag -a vX.Y.Z -m "…" && git push origin master vX.Y.Z && cd -

# 3. Recipes — same shape, whenever config/ or content/ changed. TWO of them:
#    recipes/jarvis -> jarvis-recipe, recipes/jarvis-existing -> jarvis-install-recipe.
#    They share config files, so a config change usually means BOTH.
git clone https://github.com/imrodmartin/jarvis-recipe /tmp/jr
rsync -a --delete --exclude '.git' --exclude 'composer.json' --exclude '.gitignore' \
  --exclude 'export.sh' --exclude '.DS_Store' recipes/jarvis/ /tmp/jr/
cd /tmp/jr && git add -A && git commit -m "Sync from jarvis-bootstrap-recipe: …" \
  && git tag -a vX.Y.Z -m "…" && git push origin master vX.Y.Z && cd -

git clone https://github.com/imrodmartin/jarvis-install-recipe /tmp/jir
rsync -a --delete --exclude '.git' --exclude 'composer.json' --exclude '.gitignore' \
  --exclude 'export.sh' --exclude '.DS_Store' recipes/jarvis-existing/ /tmp/jir/
cd /tmp/jir && git add -A && git commit -m "Sync from jarvis-bootstrap-recipe: …" \
  && git tag -a vX.Y.Z -m "…" && git push origin master vX.Y.Z && cd -
```

### The component reference has two homes

`web/themes/custom/jarvis/docs/components.html` is published twice: as the
theme's GitHub Pages reference, and mirrored as a claude.ai artifact
(`d4aaaffd-1ae5-44d2-bccd-931b4f53dfad`). **Republish both together** — a stale
mirror is worse than an obviously old one, because it looks current.

Nothing generates that file. It went a whole release cycle describing a `video`
prop that had been replaced and an `image_style` value that had been renamed,
because an SDC edit does not touch it. Treat it as source, not output: if you
changed a prop, changed a `meta:enum`, added or removed a component, it needs
editing by hand.

Sanity-check before publishing — this parses each component card and lists its
props, which catches a table you edited but a source dropdown you forgot:

```bash
python3 -c "
import re,pathlib
s=pathlib.Path('web/themes/custom/jarvis/docs/components.html').read_text()
for m in re.finditer(r'<article class=\"comp\" id=\"([^\"]+)\">(.*?)</article>', s, re.S):
    t=re.search(r'<tbody>(.*?)</tbody>', m.group(2), re.S)
    print(m.group(1), '->', ', '.join(re.findall(r'class=\"pname\">([^<]+)<', t.group(1))) if t else '(no props)')
print('cards:', len(re.findall(r'<article class=\"comp\"', s)))
print('unclosed <code>:', s.count('<code>')-s.count('</code>'))"
```

The excludes are not optional. Each mirror keeps its own `composer.json` (that
is what makes it a package) and the recipe mirror also carries a `.gitignore`;
a bare `--delete` deletes both, and would go for `.git` too. `export.sh` is a
maintainer script that shells out to `ddev` — it has no business in a
distributed recipe. And `rsync` will cheerfully carry `.DS_Store` into a mirror.

Bump the version constraints in the recipe mirror's `composer.json` whenever the
coupling tightens — it requires `drupal/jarvis` and `imrodmartin/jarvis-modules`,
and leaving those loose lets composer resolve a mismatched set. Recipe v3.0.0
requires theme `^3.0` and modules `^2.1` for exactly that reason — the theme
calls `jarvis_overlay_alpha`, which only exists from modules 2.1.0, so a looser
floor would let composer resolve a modules version whose Twig extension has no
such filter and white-screen every hero, card, column and image.

Then on a consuming site. Run the video check FIRST if it is coming from
before theme 3.0 — `video_url` became files-only, so any placement holding a
pasted player URL renders nothing afterwards, silently:

```bash
drush php:script scripts/check-video-placements.php
composer update drupal/jarvis imrodmartin/jarvis-modules imrodmartin/jarvis-recipe
drush updatedb && drush cr
```

`update`, not `require`: `require` rewrites the version constraint in your
`composer.json`; `update` moves within the one you already have.

That holds inside one major version. A site installed from a 3.x recipe holds
`drupal/jarvis ^3.5.2` in its root `composer.json` (recipe unpacking put it
there), so `update` finishes without an error and leaves the theme on 3.x. To
cross to 4.0, raise the constraints:

```bash
composer require drupal/jarvis:^4.0 imrodmartin/jarvis-modules:^2.2
drush updatedb && drush cr
```

See [docs/INSTALL.md](docs/INSTALL.md), "Upgrading from 3.x to 4.0".

`drush cr` is not optional — `hook_rebuild` is what makes Canvas re-read the
SDCs and regenerate component config. Afterwards check nothing was switched
off, because Canvas disables a component whose props it cannot populate and
**never re-enables it**:

```bash
drush ev 'foreach (\Drupal::service("keyvalue")->get("canvas:component:reasons")->getAll() as $k => $v) { print "$k\n"; foreach ((array) $v as $r) print "   - " . strip_tags($r) . "\n"; }'
```

Empty output means everything survived. Anything listed names the component and
the prop Canvas could not shape; fix that, then re-enable it explicitly — a
cache rebuild alone will not bring it back.

Config changes (new media types, fields, image styles) reach an existing site
only by applying a recipe, never by a composer update on its own. For a site
that already has its own config, use `recipes/jarvis-existing`.
