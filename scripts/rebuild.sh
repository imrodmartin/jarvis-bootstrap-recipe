#!/usr/bin/env bash
# Rebuild the whole site from the crawled data in import/.
#
#   ./scripts/rebuild.sh
#
# Drops the database, reinstalls Drupal, applies the Jarvis recipe, then runs
# the five build scripts in order. Everything the site holds comes from
# import/sitedata.json, import/documents.json, import/meetings.json and
# import/assets/ — nothing is hand-entered in the UI.
set -euo pipefail
cd "$(dirname "$0")/.."

# site:install drops the database but leaves the files directory, so clear the
# imported files too: otherwise every rebuild stacks another copy of each one.
rm -rf web/sites/default/files/flmsp
ddev drush sql:drop -y
ddev drush site:install standard --account-name=admin --account-pass=admin \
  --site-name="Friends of the Little Miami State Park" -y
ddev drush recipe /var/www/html/recipes/jarvis
ddev drush cr

ddev drush php:script scripts/setup.php
ddev drush cr
ddev drush php:script import/import.php
ddev drush php:script scripts/cleanup-and-menus.php
ddev drush php:script scripts/newsletter-form.php
ddev drush php:script scripts/branding.php
ddev drush cr
ddev drush php:script scripts/frontpage.php
ddev drush cr

echo "REBUILD DONE"
