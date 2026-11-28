# Site Alerts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An Alert content type whose published items print as a coloured bar at the top of chosen pages, switched on and off by Scheduler, on every Jarvis site.

**Architecture:** Config (content type + fields) ships in the `jarvis` and `jarvis-existing` recipes. Rendering lives in `jarvis_canvas`: `hook_page_top` builds the bars (core `html.html.twig` prints `page_top` outside the Canvas page variant), and a form alter adds `#states` to the page pickers. CSS ships as a module library so existing sites only need a jarvis-modules release (deliberate change from the spec's "theme" line).

**Tech Stack:** Drupal 11.4, Canvas 1.13, `drupal/scheduler` ^2, OOP `#[Hook]` classes.

**Spec:** `docs/superpowers/specs/2026-11-28-site-alerts-design.md`

## Global Constraints

- Machine names: type `alert`; fields `field_alert_style` (red|yellow|green|blue, default red), `field_alert_show_on` (all|front|selected, default all), `field_alert_canvas_pages` (→ canvas_page, unlimited), `field_alert_nodes` (→ node, unlimited); message is `body`.
- Markup: `<aside class="jarvis-alert jarvis-alert--{style}" aria-label="Site alert">`, never `role="alert"`.
- Every style ≥ 4.5:1 for its text (white on red/green/blue, black on yellow).
- Cache: tag `node_list:alert`; contexts `url.path`, `url.path.is_front`.
- Alert type stays out of the editorial workflow.

## Review Focus

1. Scheduled-later alert (unpublished) must not show; after Scheduler publishes it on cron it must show without a manual cache clear. Check: script asserts unpublished never renders; tag invalidation is core behaviour on save.
2. *Selected pages* with both lists empty shows nowhere (not everywhere).
3. Alert whose selected Canvas page/node was deleted: no error, just no match.
4. Anonymous page cache: front-page-only alert must not leak onto other paths (`url.path.is_front` context).
5. Admin pages: no bar (`router.admin_context`).

---

### Task 1: Config (content type, fields, displays, scheduler)

**Files:** create in `recipes/jarvis/config/` and `recipes/jarvis-existing/config/`: `node.type.alert.yml`, `field.storage.node.field_alert_{style,show_on,canvas_pages,nodes}.yml`, `field.field.node.alert.{body,field_alert_style,field_alert_show_on,field_alert_canvas_pages,field_alert_nodes}.yml`, `core.entity_form_display.node.alert.default.yml`, `core.entity_view_display.node.alert.default.yml`. Modify: both `recipe.yml` (`scheduler` in install), `composer.json` (`drupal/scheduler`).

- [ ] Build the type on the scratch site (`jr443`) by script with `drupal/scheduler` installed, export the 13 config files, strip `uuid`/`_core`.
- [ ] Verify: import the files into a site without them (`config:import --partial`), `drush php:eval` lists the 5 fields on `alert`.
- [ ] Commit.

### Task 2: Render + form states (`jarvis_canvas`)

**Files:** create `web/modules/custom/jarvis_canvas/src/Hook/AlertHooks.php`, `css/alerts.css`; modify `jarvis_canvas.libraries.yml`; create `scripts/check-alerts.php`.

**Interfaces:** `AlertHooks::pageTop(array &$page_top): void` (`#[Hook('page_top')]`), `AlertHooks::matches(NodeInterface $alert, ?EntityInterface $current, bool $is_front): bool` (public static, used by the check script), `#[Hook('form_node_alert_form_alter')]` and `form_node_alert_edit_form_alter` adding `#states` visible when `field_alert_show_on` = `selected`.

- [ ] Write `scripts/check-alerts.php`: creates temp alerts (all / front / selected→canvas page / selected→node / selected-empty / unpublished), asserts `matches()` for front, that canvas page, that node, another node; asserts unpublished excluded by the query; deletes temp alerts.
- [ ] Run it: FAIL (class missing).
- [ ] Implement; current entity from route params `canvas_page` / `node`.
- [ ] Run check: `OK`. Render the front page and a selected page on a local site, confirm bars and computed contrast.
- [ ] Commit.

### Task 3: Ship

- [ ] PR on jarvis-bootstrap-recipe; on merge, release jarvis-modules (next patch) and sync both recipe packages (+ `drupal/scheduler` in their composer.json), tag.
- [ ] Fresh install of the package recipe: alert type exists, scheduler enabled, an alert renders.
