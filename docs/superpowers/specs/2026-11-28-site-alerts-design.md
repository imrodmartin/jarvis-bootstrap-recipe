# Site alerts for Jarvis

Date: 2026-11-28. Status: proposed, awaiting Rod's approval.

## Intent

Editors post a short alert ("New Government Sites - ALERT!") that shows as a
full-width coloured bar at the very top of chosen pages, above the header, and
switches itself on and off on a schedule. This existed on the old Layout
Builder / DXPR build (gov.drupalhelps.com), but page placement lived on the
block (front page only) instead of on each alert, and Rod wants it per alert.
Every Jarvis implementation gets it.

## Goals

- An **Alert** content type: title (admin only), message (body), style, where
  it shows, and Scheduler publish / unpublish dates.
- **Style**: Red, Yellow, Green, Blue. Every colour passes WCAG AA for its
  text.
- **Where it shows** (Rod picked option 1): *All pages*, *Front page*, or
  *Selected pages*. With *Selected pages*, two autocomplete lists appear:
  **Canvas pages** and **Content** (nodes). One Drupal reference field can
  only point at one entity type, hence two.
- Published alerts that match the current page print as a bar at the top of
  the page, newest first. Unpublished or scheduled-later alerts never show.
- Ships in the `jarvis` recipe (fresh installs), the `jarvis-existing` recipe
  (existing sites), and the published packages.

## Non-goals

- No dismiss button, no cookie memory. Add when asked.
- No path patterns or wildcards (option 3, not chosen).
- No per-alert icons or custom colours beyond the four styles.

## Anti-goals

- An alert that fails colour contrast (the old #ff0000 with white text is
  4.0:1 and fails AA).
- An alert that needs block layout to appear: Canvas ignores block placement
  outside the footer, so a block-based alert would silently never show on
  Canvas pages.
- Announcing the alert to screen readers like an error on every page load
  (`role="alert"` would do that).

## Approaches considered

1. **Render from `jarvis_canvas` via `hook_page_top` (chosen).** Core's
   `html.html.twig` prints `page_top` outside the Canvas page variant, so the
   bar appears on Canvas pages, nodes, Views and Layout Builder pages alike.
   One code path, no block placement to configure.
2. **A View block placed in a region** (the old way). Fails on Canvas pages,
   which render regions from the page variant, not block layout.
3. **An SDC the editor drops into the header region.** Per-site manual work,
   and it can't vary by page.

## Design

**Config (recipe `config/`):**
- `node.type.alert` with Scheduler third-party settings (publish and
  unpublish enabled, neither required). Not added to the editorial workflow,
  so Scheduler publishes it directly.
- Fields: `body` (message), `field_alert_style` (list: red, yellow, green,
  blue; default red), `field_alert_show_on` (list: all, front, selected;
  default all), `field_alert_canvas_pages` (entity reference to canvas_page,
  unlimited), `field_alert_nodes` (entity reference to node, unlimited).
- Form display: the two page lists only appear when *Selected pages* is
  picked (`#states`, added from the module's form alter).
- View display: not needed for the bar. The alert node's own page is not
  meant to be visited (no path alias, excluded from search and sitemap if
  present).

**Module (`jarvis_canvas`):** `hook_page_top` loads published alerts (an
entity query, newest first), keeps those matching the current route (front
page check via `path.matcher`; selected Canvas page or node via the route's
entity parameter), and renders each as:

```html
<aside class="jarvis-alert jarvis-alert--red" aria-label="Site alert">
  <div class="container">…message…</div>
</aside>
```

Cache metadata: tag `node_list:alert`, contexts `url.path` and
`url.path.is_front`. Scheduler publishes and unpublishes by saving the node,
which invalidates the tag, so no max-age is needed (cron must run; Jarvis
already enables automated_cron).

**Theme (`jarvis`):** colours for `.jarvis-alert--{red,yellow,green,blue}`,
each checked against AA: dark red, green and blue with white text, yellow
with black text. Links inside inherit and are underlined.

**Dependency:** `drupal/scheduler` added to composer and to both recipes'
`install:` lists.

## Left to the builder

Exact hex values (must pass 4.5:1), label wording on the form, and the
check script (render alerts for each "show on" mode against a front page, a
Canvas page and a node, assert which bars appear).
