#!/usr/bin/env bash
#
# Keep the per-content-type sub-recipes in step with the main Jarvis recipe.
#
# The main recipe (recipes/jarvis/config) is the source of truth. Each
# sub-recipe under recipes/jarvis/recipes/<name>/ ships COPIES of the config it
# needs, so it can be applied on its own to a site that already runs Jarvis.
# The whole sub-recipe directory is then mirrored into
# recipes/jarvis-existing/recipes/, so both published packages
# (imrodmartin/jarvis-recipe and imrodmartin/jarvis-install-recipe) carry it.
#
# Run from the bootstrap repository root:
#   scripts/sync-subrecipes.sh           # copy files into place
#   scripts/sync-subrecipes.sh --check   # exit 1 if anything is out of date
#
# Adding a content type: add a block to FILES below, create
# recipes/jarvis/recipes/jarvis_<type>/recipe.yml + README.md, and run this.
set -euo pipefail

SRC="recipes/jarvis/config"
SUB="recipes/jarvis/recipes"
MIRROR="recipes/jarvis-existing/recipes"

declare -A FILES
FILES[jarvis_alert]="
node.type.alert.yml
field.storage.node.field_body.yml
field.storage.node.field_alert_canvas_pages.yml
field.storage.node.field_alert_nodes.yml
field.storage.node.field_alert_show_on.yml
field.storage.node.field_alert_style.yml
field.field.node.alert.field_alert_canvas_pages.yml
field.field.node.alert.field_alert_nodes.yml
field.field.node.alert.field_alert_show_on.yml
field.field.node.alert.field_alert_style.yml
field.field.node.alert.field_body.yml
core.entity_form_display.node.alert.default.yml
core.entity_view_display.node.alert.default.yml
"
FILES[jarvis_news]="
node.type.news.yml
field.storage.node.field_body.yml
field.storage.node.field_hero_banner.yml
field.storage.node.field_meta_tags.yml
field.field.node.news.field_body.yml
field.field.node.news.field_hero_banner.yml
field.field.node.news.field_meta_tags.yml
core.entity_form_display.node.news.default.yml
core.entity_view_display.node.news.default.yml
core.entity_view_display.node.news.full.yml
canvas.component.block.system_menu_block.main.yml
canvas.component.field_display.field_display.yml
canvas.component.sdc.jarvis.one-column.yml
canvas.component.sdc.jarvis.two-column.yml
canvas.content_template.node.news.full.yml
"

check=0
[[ "${1:-}" == "--check" ]] && check=1
[[ -d "$SRC" ]] || { echo "Run from the bootstrap repository root." >&2; exit 2; }

stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

for name in "${!FILES[@]}"; do
  [[ -f "$SUB/$name/recipe.yml" ]] || { echo "Missing $SUB/$name/recipe.yml" >&2; exit 2; }
  mkdir -p "$stage/$name/config"
  cp "$SUB/$name/recipe.yml" "$stage/$name/"
  [[ -f "$SUB/$name/README.md" ]] && cp "$SUB/$name/README.md" "$stage/$name/"
  for f in ${FILES[$name]}; do
    cp "$SRC/$f" "$stage/$name/config/$f"
  done
done

status=0
for dest in "$SUB" "$MIRROR"; do
  for name in "${!FILES[@]}"; do
    if ! diff -rq "$stage/$name" "$dest/$name" >/dev/null 2>&1; then
      if (( check )); then
        echo "Out of date: $dest/$name"
        status=1
      else
        rm -rf "${dest:?}/$name"
        mkdir -p "$dest"
        cp -R "$stage/$name" "$dest/$name"
        echo "Updated: $dest/$name"
      fi
    fi
  done
done

if (( check )) && (( status == 0 )); then echo "Sub-recipes are in sync."; fi
exit $status
