#!/usr/bin/env bash
#
# Install a blank Drupal site on SQLite, apply one recipe, and check the result.
#
# The recipes ship Canvas component config that must match the installed theme.
# A theme release that adds or changes a prop or slot makes them abort, so this
# runs in CI (.github/workflows/recipe-check.yml) before that reaches a site.
#
#   scripts/check-recipe-applies.sh <web-root> <recipe-dir>
#
# For throwaway sites only: it refuses to run where a site is already installed.
set -euo pipefail

web=$(cd "$1" && pwd)
recipe=$(cd "$2" && pwd)
here=$(cd "$(dirname "$0")" && pwd)

if [[ -e "$web/sites/default/settings.php" || -e "$web/sites/default/files" ]]; then
  echo "A site is already installed in $web. Use a fresh checkout." >&2
  exit 2
fi

cd "$web"
php core/scripts/drupal install standard --site-name="Recipe check" --no-interaction
if ! php core/scripts/drupal recipe "$recipe" --no-interaction; then
  echo "::error::$(basename "$recipe") does not apply. If the error names canvas.component.sdc.jarvis.*, a theme component changed: re-export it with scripts/reexport-components.php."
  exit 1
fi
php "$here/check-component-versions.php" "$web" "$recipe"
