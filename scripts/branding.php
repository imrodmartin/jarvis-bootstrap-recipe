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

// Jarvis ships its own logo; without a client logo yet, show the site name.
\Drupal::configFactory()->getEditable('jarvis.settings')
  ->set('logo.use_default', FALSE)
  ->set('logo.path', '')
  ->set('features.name', TRUE)
  ->set('features.slogan', TRUE)
  ->save();
echo "site identity set\n";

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
$menuRegion = $et->getStorage('page_region')->load('jarvis.primary_menu');
$menuTree = $menuRegion->get('component_tree');
foreach ($menuTree as $uuid => $component) {
  if ($component['component_id'] !== 'block.system_branding_block') {
    continue;
  }
  $menuTree[$uuid]['inputs']['use_site_logo'] = FALSE;
  $menuTree[$uuid]['inputs']['use_site_name'] = TRUE;
  $menuTree[$uuid]['inputs']['use_site_slogan'] = TRUE;
}
$menuRegion->set('component_tree', $menuTree)->save();

// Keep the block entity in step, so the block UI reads the same way.
$branding = $et->getStorage('block')->load('jarvis_site_branding');
$settings = $branding->get('settings');
$settings['use_site_logo'] = FALSE;
$settings['use_site_name'] = TRUE;
$settings['use_site_slogan'] = TRUE;
$branding->set('settings', $settings)->save();
echo "header shows the site name and tagline\n";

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
    . "}\n",
    'conditions' => [],
    'theme' => 'jarvis',
  ])->save();
  echo "document library stylesheet added\n";
}

echo "done\n";
