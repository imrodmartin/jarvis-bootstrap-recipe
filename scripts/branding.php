<?php

/**
 * @file
 * Site identity and footer: take the Jarvis demo branding off, put FLMSP's on,
 * and drop the teaser stubs the old site used to point at its own articles.
 *
 *   ddev drush php:script scripts/branding.php
 *
 * Re-runnable.
 */

use Drupal\block_content\Entity\BlockContent;

$et = \Drupal::entityTypeManager();

// ------------------------------------------------------------ junk content
// The 404 page came across as an article, and seven "Read more" stubs
// duplicate the real pieces they link to.
// Only the 404 page, which the crawl picked up as an article. The short
// "Read more" teasers are already dropped by the importer, which compares
// each title's candidates and keeps the fullest one.
$removed = 0;
foreach ($et->getStorage('node')->loadByProperties(['title' => '404 Error Message']) as $node) {
  $node->delete();
  $removed++;
}
echo "404 article removed: $removed\n";

// ---------------------------------------------------------------- identity
\Drupal::configFactory()->getEditable('system.site')
  ->set('name', 'Friends of the Little Miami State Park')
  ->set('slogan', 'Caring for 50 miles of Ohio\'s finest trail')
  ->set('mail', 'info@littlemiamistatepark.org')
  ->save();

// The client logo, kept in the repo so a rebuild does not lose it. Dropping a
// new file at import/logo/flmsp-logo.png is all it takes to change it.
$logoSource = dirname(__DIR__) . '/import/logo/flmsp-logo.png';
$hasLogo = is_file($logoSource);
if ($hasLogo) {
  $logo = \Drupal::service('file.repository')->writeData(
    file_get_contents($logoSource),
    'public://flmsp-logo.png',
    \Drupal\Core\File\FileExists::Replace
  );
  \Drupal::configFactory()->getEditable('jarvis.settings')
    ->set('logo.use_default', FALSE)
    ->set('logo.path', $logo->getFileUri())
    ->save();
  echo "logo installed: " . $logo->getFileUri() . "\n";
}
else {
  // No logo: fall back to the site name, so the header is never empty.
  \Drupal::configFactory()->getEditable('jarvis.settings')
    ->set('logo.use_default', FALSE)
    ->set('logo.path', '')
    ->save();
  echo "no logo at import/logo/flmsp-logo.png; showing the site name\n";
}
echo "site identity set\n";

// ----------------------------------------------------------------- palette
// Primary is the logo's lettering, #98012e. Secondary stays Jarvis's navy:
// the logo's orange was tried here and read badly at button and band size.
// Navy clears white text by 14.2:1, and every pair below was checked the same
// way; the theme's settings form shows the same figures live.
//
// These live in config, so a rebuild wipes anything set by hand on
// /admin/appearance/settings/jarvis. Change the colours here, not there.
\Drupal::configFactory()->getEditable('jarvis.settings')
  ->set('jarvis_color_primary', '#98012e')
  ->set('jarvis_color_secondary', '#1b2a4a')
  ->set('jarvis_color_heading', '#98012e')
  ->set('jarvis_color_title_bg', '#98012e')
  ->set('jarvis_color_title_text', '#ffffff')
  // The logo sits on white, so the header band stays white and its links
  // carry the maroon instead.
  ->set('jarvis_color_header_bg', '#ffffff')
  ->set('jarvis_color_header_text', '#1a1a1a')
  ->set('jarvis_color_header_link', '#98012e')
  // Stock Jarvis ships a black footer; a very dark maroon ties it to the logo
  // and still clears white text by 16:1.
  ->set('jarvis_color_footer_bg', '#4a0117')
  ->set('jarvis_color_footer_text', '#ffffff')
  // Section background options, unused by the current pages but left as quiet
  // tints of the two brand colours rather than the stock fluorescent orange
  // and green.
  ->set('jarvis_color_bg_1', '#eef1f6')
  ->set('jarvis_color_bg_2', '#faeef1')
  ->save();
echo "palette set from the logo\n";


// ---------------------------------------------------------------- footer
// Jarvis renders the footer from a Canvas page_region, not from blocks, so a
// block placed in the "footer" region is simply never output. The region's
// own component tree is what has to change.
$region = $et->getStorage('page_region')->load('jarvis.footer');
$tree = $region->get('component_tree');

// Jarvis components strip class attributes, so Bootstrap grid markup inside a
// single rich-text block does nothing. The columns have to be the real
// component.
$componentStorage = $et->getStorage('component');
$columnsUuid = 'f1m5p000-0000-4000-8000-00000000f000';
$footer = [
  $columnsUuid => [
    'uuid' => $columnsUuid,
    'component_id' => 'sdc.jarvis.three-column',
    'component_version' => $componentStorage->load('sdc.jarvis.three-column')->getActiveVersion(),
    'inputs' => [
      'width' => 'boxed',
      'background' => 'none',
      'text_color' => 'inherit',
      'ratio' => 'even',
      'gap' => 'normal',
      'vertical_padding' => TRUE,
    ],
  ],
];

$columns = [
  ['first', '<h3>Friends of the Little Miami State Park</h3>'
    . '<p>An all-volunteer nonprofit maintaining the Little Miami State Park trail in partnership with the Ohio Department of Natural Resources.</p>'
    . '<p><a href="/join-us/donations-memberships">Donate</a> &middot; <a href="/join-us/membership">Volunteer</a> &middot; <a href="/join-us/newsletter-signup">Newsletter</a></p>'],
  ['second', '<h3>Trail status</h3>'
    . '<p>Little Miami State Park office:<br><a href="tel:+15138973055">(513) 897-3055</a></p>'
    . '<p><a href="/news">Current trail notices</a><br><a href="/park-and-trail/trail-maps">Trail maps</a></p>'],
  ['third', '<h3>For volunteers</h3>'
    . '<p><a href="/documents">Documents &amp; forms</a><br>'
    . '<a href="/meeting-minutes">Meeting minutes</a><br>'
    . '<a href="/volunteers/record-hours">Record hours</a><br>'
    . '<a href="https://www.volgistics.com/vicnet/530551" rel="noopener" target="_blank">Volunteer login (VicNet)</a></p>'],
];
foreach ($columns as $i => [$slot, $html]) {
  $uuid = sprintf('f1m5p000-0000-4000-8000-00000000f0%02d', $i + 1);
  $footer[$uuid] = [
    'parent_uuid' => $columnsUuid,
    'slot' => $slot,
    'uuid' => $uuid,
    'component_id' => 'sdc.jarvis.wysiwyg',
    'component_version' => $componentStorage->load('sdc.jarvis.wysiwyg')->getActiveVersion(),
    'inputs' => ['body' => $html, 'measure' => 'full', 'align' => 'start'],
  ];
}

// Keep whatever Jarvis already had below it (powered-by, account menu).
$region->set('component_tree', $footer + array_diff_key($tree, $footer))->save();
echo "footer region rebuilt\n";

// Branding is a Canvas page_region component too, for the same reason: the
// block entity's settings are not what the header renders. Ships logo-only,
// and with no client logo yet that renders an empty header.
// Branding is a Canvas page_region component, and THAT is what the header
// renders — not the block entity, and not the theme settings form. Uploading a
// logo on /admin/appearance/settings/jarvis sets logo.path correctly and still
// shows nothing, because this component decides whether a logo is used at all.
$shown = $hasLogo
  ? ['use_site_logo' => TRUE, 'use_site_name' => FALSE, 'use_site_slogan' => FALSE]
  : ['use_site_logo' => FALSE, 'use_site_name' => TRUE, 'use_site_slogan' => TRUE];

$menuRegion = $et->getStorage('page_region')->load('jarvis.primary_menu');
$menuTree = $menuRegion->get('component_tree');
foreach ($menuTree as $uuid => $component) {
  if ($component['component_id'] !== 'block.system_branding_block') {
    continue;
  }
  $menuTree[$uuid]['inputs'] = $shown + $menuTree[$uuid]['inputs'];
}
$menuRegion->set('component_tree', $menuTree)->save();

// Keep the block entity in step, so the block UI reads the same way.
$branding = $et->getStorage('block')->load('jarvis_site_branding');
$branding->set('settings', $shown + $branding->get('settings'))->save();
echo $hasLogo ? "header shows the logo\n" : "header shows the site name and tagline\n";

// ---------------------------------------------------------------- styles
// Bootstrap puts <caption> under the table, which drops each year heading
// below the rows it labels. asset_injector keeps this out of the Jarvis theme,
// which is a git submodule and should stay untouched.
$injector = $et->getStorage('asset_injector_css');
if (!$injector->load('flmsp_document_library')) {
  $injector->create([
    'id' => 'flmsp_document_library',
    'label' => 'FLMSP document library',
    'code' => ".doc-library table > caption {\n"
    . "  caption-side: top;\n"
    . "  font-size: 1.35rem;\n"
    . "  font-weight: 700;\n"
    . "  color: inherit;\n"
    . "  padding: 1.75rem 0 0.5rem;\n"
    . "}\n"
    . ".doc-library table > caption:first-of-type {\n"
    . "  padding-top: 0.25rem;\n"
    . "}\n"
    // A views page gets no container from the theme (page.html.twig goes
    // edge-to-edge without sidebars), so the library ran flush against the
    // viewport edge. Bootstrap's .container would cut the four-column table
    // down until every category wrapped onto two lines, so it gets its own
    // wider box instead.
    . ".doc-library {\n"
    . "  max-width: 1600px;\n"
    . "  margin-inline: auto;\n"
    . "  padding-inline: 1.5rem;\n"
    . "}\n"
    // The exposed filter's submit button is a bare core input, which renders
    // as an unstyled grey box next to the theme's own buttons.
    . ".doc-library .form-submit {\n"
    . "  background: var(--bs-primary);\n"
    . "  border: 1px solid var(--bs-primary);\n"
    . "  color: #fff;\n"
    . "  border-radius: 0.375rem;\n"
    . "  padding: 0.375rem 0.75rem;\n"
    . "}\n",
    'conditions' => [],
    'theme' => 'jarvis',
  ])->save();
  echo "document library stylesheet added\n";
}

// The section archives (News, Trail Safety, History) are views pages, and a
// views page gets no card chrome: every article was loose text in a grid cell,
// with whatever size its hero banner happened to be. Equal-height cards and
// one cropped image height turn that into a readable listing. The class comes
// from section_view() in setup.php.
if (!$injector->load('flmsp_article_cards')) {
  $injector->create([
    'id' => 'flmsp_article_cards',
    'label' => 'FLMSP article cards',
    'code' => ".flmsp-cards .views-view-responsive-grid__item-inner {\n  height: 100%;\n  display: flex;\n  flex-direction: column;\n  gap: 0.5rem;\n  padding: 1rem;\n  border: 1px solid rgba(0, 0, 0, 0.125);\n  border-radius: 0.5rem;\n  background: #fff;\n}\n.flmsp-cards .views-field-field-hero-banner {\n  margin: -1rem -1rem 0;\n}\n.flmsp-cards .views-field-field-hero-banner img {\n  display: block;\n  width: 100%;\n  height: 190px;\n  object-fit: cover;\n  border-radius: 0.5rem 0.5rem 0 0;\n}\n.flmsp-cards .views-field-title {\n  font-size: 1.15rem;\n  font-weight: 700;\n  line-height: 1.3;\n}\n.flmsp-cards .views-field-field-body {\n  flex: 1 1 auto;\n}\n.flmsp-cards .views-field-view-node {\n  margin-top: auto;\n}\n",
    'conditions' => [],
    'theme' => 'jarvis',
  ])->save();
  echo "article card stylesheet added\n";
}

// Pagers, floated images in imported bodies, and embedded forms.
if (!$injector->load('flmsp_prose')) {
  $injector->create([
    'id' => 'flmsp_prose',
    'label' => 'FLMSP pager and prose',
    'code' => "/* Core's pager markup carries no Bootstrap classes, so it rendered as a\n   bulleted list of page numbers under the archives. */\n.pager__items {\n  display: flex;\n  flex-wrap: wrap;\n  gap: 0.25rem;\n  justify-content: center;\n  list-style: none;\n  margin: 2rem 0 0;\n  padding: 0;\n}\n.pager__item a {\n  display: block;\n  padding: 0.375rem 0.75rem;\n  border: 1px solid rgba(0, 0, 0, 0.15);\n  border-radius: 0.375rem;\n}\n.pager__item.is-active a,\n.pager__item a:hover,\n.pager__item a:focus {\n  background: var(--bs-primary);\n  border-color: var(--bs-primary);\n  color: #fff;\n}\n\n/* Core's align filter floats an image and stops there, so body text ran\n   straight into the picture it wraps. flow-root keeps a float from\n   escaping the bottom of its article. */\n.jarvis-text,\n.jarvis-wysiwyg {\n  display: flow-root;\n  overflow-wrap: break-word;\n}\n.jarvis-text .align-left,\n.jarvis-wysiwyg .align-left {\n  margin: 0.25rem 1.5rem 1rem 0;\n  max-width: 45%;\n}\n.jarvis-text .align-right,\n.jarvis-wysiwyg .align-right {\n  margin: 0.25rem 0 1rem 1.5rem;\n  max-width: 45%;\n}\n@media (max-width: 575.98px) {\n  .jarvis-text .align-left,\n.jarvis-wysiwyg .align-left,\n  .jarvis-text .align-right,\n.jarvis-wysiwyg .align-right {\n    float: none;\n    max-width: 100%;\n    margin: 0 0 1rem;\n  }\n}\n\n/* Imported bodies carry a few real data tables, and the fixed pixel\n   sizes Joomla put on them are stripped on the way in. */\n.jarvis-text table,\n.jarvis-wysiwyg table {\n  max-width: 100%;\n  margin-bottom: 1rem;\n}\n.jarvis-text table td,\n.jarvis-text table th,\n.jarvis-wysiwyg table td,\n.jarvis-wysiwyg table th {\n  padding: 0.4rem 0.75rem 0.4rem 0;\n  vertical-align: top;\n}\n.jarvis-text table p:last-child,\n.jarvis-wysiwyg table p:last-child {\n  margin-bottom: 0;\n}\n\n/* A Webform that serves its own path gets no container from the theme,\n   for the same reason the views pages did not: page.html.twig goes\n   edge-to-edge when a page has no sidebars. */\n.jarvis-content--full > div > .webform-submission-form {\n  max-width: 820px;\n  margin-inline: auto;\n  padding-inline: 1.5rem;\n}\n\n/* Embedded third-party forms (the Volgistics volunteer application) come\n   over from Joomla with no width of their own. */\n.jarvis-text iframe,\n.jarvis-wysiwyg iframe {\n  max-width: 100%;\n  border: 0;\n}\n",
    'conditions' => [],
    'theme' => 'jarvis',
  ])->save();
  echo "pager and prose stylesheet added\n";
}

if (!$injector->load('flmsp_links')) {
  $injector->create([
    'id' => 'flmsp_links',
    'label' => 'FLMSP link colour',
    'code' => "/* Jarvis ties link colour to Primary only inside coloured sections and\n   cards; plain content keeps Bootstrap's compiled blue, which is why every\n   listing read blue against a maroon site. Scoped to the content wrapper so\n   the dark footer and the coloured sections, which set their own link colour\n   for contrast, are left alone. */\n.jarvis-content {\n  --bs-link-color: #98012e;\n  --bs-link-color-rgb: 152, 1, 46;\n  --bs-link-hover-color: #6f0122;\n}\n",
    'conditions' => [],
    'theme' => 'jarvis',
  ])->save();
  echo "link colour stylesheet added\n";
}

echo "done\n";
