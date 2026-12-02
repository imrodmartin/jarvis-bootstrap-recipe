# Jarvis News content type (sub-recipe)

Adds only the **News** content type to a site that **already runs Jarvis**:
the content type, its fields, and its form and view displays, and its Canvas full-page template.
Config the site already has is left alone, so applying it twice, or to a site
that already has News, is harmless.

It turns on the metatag module if the site does not have it yet (for the
per-page Meta tags field).
New sites do not need this: the main Jarvis recipe already includes News.

## Apply (ddev)

From the site's project folder (the one with `.ddev/`). If the site was built
with **jarvis-recipe** (the full install):

```bash
ddev composer require imrodmartin/jarvis-recipe:^4.1 -W
ddev drush cache:rebuild
ddev drush recipe /var/www/html/recipes/jarvis-recipe/recipes/jarvis_news
ddev drush cache:rebuild
```

If it was built with **jarvis-install-recipe** (Jarvis added to an existing
site):

```bash
ddev composer require imrodmartin/jarvis-install-recipe:^4.1 -W
ddev drush cache:rebuild
ddev drush recipe /var/www/html/recipes/jarvis-install-recipe/recipes/jarvis_news
ddev drush cache:rebuild
```

Step-by-step guide, with checks:
[docs/ADD-CONTENT-TYPE.md](https://github.com/imrodmartin/jarvis-bootstrap-recipe/blob/jarvis-bootstrap-recipe/docs/ADD-CONTENT-TYPE.md).

## Editing

The `config/` files are copies of the main recipe's. Edit them in
`recipes/jarvis/config/` in the bootstrap repository and run
`scripts/sync-subrecipes.sh`.
