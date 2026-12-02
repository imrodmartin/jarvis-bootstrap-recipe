# Add a Jarvis content type to a site that already runs Jarvis

New Jarvis sites get every content type from the main recipe. A site you built
**before** a content type was added (for example Alert or News) does not get it
automatically, and you should not re-run the whole Jarvis recipe on a live site
just to pick it up.

Instead, each content type ships as its own small **sub-recipe**:

| Sub-recipe | What it adds |
|---|---|
| `jarvis_alert` | The Alert content type: a coloured bar above the header on the pages you choose, switched on and off by Scheduler. |
| `jarvis_news` | The News content type (body, hero banner, meta tags) and its Canvas full-page template. |

A sub-recipe only **adds what is missing**. Anything your site already has is
left exactly as it is, so running one twice does no harm.

## Before you start

- The site must already run Jarvis (built with `jarvis-recipe` or
  `jarvis-install-recipe`).
- Work on a **copy of the site first** (local ddev), not on production.
- Take a database backup, just in case:

  ```bash
  ddev export-db --file=before-subrecipe.sql.gz
  ```

## Step 1: Open a terminal in the site's folder

The folder that contains `.ddev/` and `composer.json`. For example:

```bash
cd ~/code/mysite
ddev start
```

## Step 2: Work out which Jarvis recipe the site uses

```bash
ls recipes
```

- You see `jarvis-recipe` → the site was built with the **full** recipe.
  Use `jarvis-recipe` in the commands below.
- You see `jarvis-install-recipe` → Jarvis was **added to an existing** site.
  Use `jarvis-install-recipe` in the commands below.

The examples use `jarvis-recipe`. Swap the name if yours is the other one.

## Step 3: Download the latest recipe files

```bash
ddev composer require imrodmartin/jarvis-recipe:^4.1 -W
```

Composer prints `imrodmartin/jarvis-recipe unpacked.` That is normal.

Check the sub-recipes arrived:

```bash
ls recipes/jarvis-recipe/recipes
```

You should see `jarvis_alert` and `jarvis_news`.

## Step 4: Clear the cache (do not skip)

```bash
ddev drush cache:rebuild
```

Composer may have downloaded new modules (Scheduler for Alert, Metatag for
News). Drupal does not see them until the cache is cleared, and the recipe
then fails with `"scheduler" is not a known module or theme`.

## Step 5: Apply the sub-recipe you want

Alert:

```bash
ddev drush recipe /var/www/html/recipes/jarvis-recipe/recipes/jarvis_alert
```

News:

```bash
ddev drush recipe /var/www/html/recipes/jarvis-recipe/recipes/jarvis_news
```

Use the full `/var/www/html/...` path exactly as shown. Inside ddev, that is
where your project folder lives.

It is safe to run the same recipe twice. Success looks like: `[OK] Jarvis News content type applied successfully`.

## Step 6: Clear the cache again

```bash
ddev drush cache:rebuild
```

## Step 7: Check it worked

1. Go to **Structure > Content types**. Alert or News is listed.
2. **Content > Add content > News**: create a test item and view it. It
   should use the Jarvis News layout (hero across the top, body beside the
   menu).
3. For Alert: create one, tick **Published**, choose where it shows, and view
   the front page. The coloured bar sits above the header.

## Step 8: Move it to production

Do the same on production after it has been deployed with the new
`composer.json` and `composer.lock`:

```bash
drush cache:rebuild
drush recipe /path/to/project/recipes/jarvis-recipe/recipes/jarvis_news
drush cache:rebuild
```

If you use config export (`drush config:export`), export on your local copy
after Step 6, commit the new `config/sync` files, and deploy them the usual way
instead of running the recipe on production.

## If something goes wrong

- **"Can not find the recipe" / "does not exist"**: the path is wrong. Re-check
  Step 2 and Step 3, and use the full `/var/www/html/...` path.
- **`"scheduler" (or "metatag") is not a known module or theme`**: you skipped
  Step 4. Run `ddev drush cache:rebuild` and apply the recipe again.
- **Still "not a known module" after clearing the cache**: composer did not
  download it. Run `ddev composer require imrodmartin/jarvis-recipe:^4.1 -W`
  again and read its output for errors.
- **Your site already had its own `news` (or `alert`) content type**: the
  sub-recipe leaves yours alone and only adds missing fields and displays.
  If that is not what you want, rename your content type's machine name first,
  or skip the sub-recipe.
- To undo everything, restore the backup:
  `ddev import-db --file=before-subrecipe.sql.gz`

## For maintainers: adding a new content type

1. Build and export the content type into `recipes/jarvis/config/` as usual
   (the main recipe stays the source of truth, so new installs get it).
2. Create `recipes/jarvis/recipes/jarvis_<type>/recipe.yml` and `README.md`
   (copy `jarvis_news` as a starting point).
3. Add the type's config files to the list in `scripts/sync-subrecipes.sh`.
4. Run `scripts/sync-subrecipes.sh`. It copies the files in and mirrors the
   sub-recipe into `recipes/jarvis-existing/recipes/`.
5. `scripts/sync-subrecipes.sh --check` must say "in sync" before you mirror
   the recipes into `jarvis-recipe` and `jarvis-install-recipe`.
