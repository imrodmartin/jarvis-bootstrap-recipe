<?php

/**
 * @file
 * Build the new FLMSP front page as a Canvas page and make it the front page.
 *
 *   ddev drush php:script scripts/frontpage.php
 *
 * The old home page was one paragraph of prose followed by a paginated list of
 * every news item ever posted. This replaces it with the eight bands a trail
 * visitor or prospective volunteer actually comes for, in that order:
 * conditions first, then what the trail is, then how to help.
 *
 * Every number on the page is sourced from the old site, not invented:
 *   50 miles .......... home page copy
 *   1.3M visits ....... "2017 Trail Usage Tops 1.3 Million"
 *   all-volunteer ..... home page copy
 *   4 trail towns ..... "Morrow - a Buckeye Trail Town"
 *
 * Images are the best of the old site's own photos, as placeholders until the
 * client supplies replacements. Re-runnable: rebuilds the page in place.
 */

$pageTitle = 'Home';

/**
 * The media id of an imported image, found by the file name it came in under.
 */
function flmsp_image(string $needle): ?string {
  $ids = \Drupal::entityQuery('media')->accessCheck(FALSE)
    ->condition('bundle', 'image')->execute();
  foreach (\Drupal::entityTypeManager()->getStorage('media')->loadMultiple($ids) as $media) {
    $file = $media->get('field_media_image')->entity;
    if ($file && str_contains($file->getFilename(), $needle)) {
      return (string) $media->id();
    }
  }
  return NULL;
}

$heroImage = flmsp_image('KingBridge_drone');
$peopleImage = flmsp_image('trail_users-MEgan') ?? flmsp_image('ShareTheTrail-Loveland');

$versions = [];
$componentStorage = \Drupal::entityTypeManager()->getStorage('component');
$version = function (string $id) use (&$versions, $componentStorage): string {
  if (!isset($versions[$id])) {
    $component = $componentStorage->load($id);
    if (!$component) {
      throw new \RuntimeException("Canvas component not available: $id");
    }
    $versions[$id] = $component->getActiveVersion();
  }
  return $versions[$id];
};

$tree = [];

/**
 * Append one component to the tree; returns its uuid so it can take children.
 */
function flmsp_add(array &$tree, callable $version, string $component, array $inputs, ?string $parent = NULL, ?string $slot = NULL): string {
  $uuid = \Drupal::service('uuid')->generate();
  $tree[] = [
    'parent_uuid' => $parent,
    'slot' => $slot,
    'uuid' => $uuid,
    'component_id' => $component,
    'component_version' => $version($component),
    'inputs' => json_encode($inputs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    'label' => NULL,
  ];
  return $uuid;
}

// By reference: an arrow function would capture $tree by value and every
// component would be appended to a copy that is thrown away.
$add = function (string $c, array $i, ?string $p = NULL, ?string $s = NULL) use (&$tree, $version): string {
  return flmsp_add($tree, $version, $c, $i, $p, $s);
};

$SPACE = [
  'padding' => 'none',
  'padding_size' => 'medium',
  'margin' => 'none',
  'margin_size' => 'medium',
];

// ---------------------------------------------------------------- 1. hero
$add('sdc.jarvis.hero', [
  'heading' => '50 miles of trail, kept open by volunteers',
  'heading_level' => 'h1',
  'subheading' => 'The Friends of the Little Miami State Park maintain and improve the park\'s 50-mile paved trail, which runs beside the Little Miami — Ohio\'s first National Wild and Scenic River.',
  'cta_text' => 'Volunteer with us',
  'cta_href' => ['uri' => 'internal:/join-us/membership', 'options' => []],
  'overlay' => 55,
  'align' => 'start',
  'text_color' => 'light',
  'padding' => 'all',
  'padding_size' => 'large',
  'margin' => 'none',
  'margin_size' => 'medium',
  'vertical_padding' => TRUE,
] + ($heroImage ? ['image' => ['target_id' => $heroImage]] : []));

// ------------------------------------------------- 2. conditions first
// What people hit the home page for: is the trail open where I'm going?
$add('sdc.jarvis.cta', [
  'subtitle' => 'Before you head out',
  'heading' => 'Trail conditions and closures',
  'heading_level' => 'h2',
  'text' => 'Construction, flooding and bridge work close sections of the trail from time to time. Current notices are posted as news, and the Little Miami State Park office can confirm status by phone at (513) 897-3055.',
  'button_text' => 'Current trail notices',
  'button_href' => ['uri' => 'internal:/news', 'options' => []],
  'bg' => 'secondary',
  'padding' => 'all',
  'padding_size' => 'medium',
  'margin' => 'none',
  'margin_size' => 'medium',
  'vertical_padding' => TRUE,
]);

// ---------------------------------------------------------------- 3. stats
$stats = $add('sdc.jarvis.four-column', [
  'width' => 'boxed',
  'background' => 'none',
  'text_color' => 'inherit',
  'gap' => 'normal',
  'vertical_padding' => TRUE,
  'animation' => 'none',
] + $SPACE);

foreach ([
  ['first', '50', 'Miles of paved trail', 'primary'],
  ['second', '1.3M+', 'Trail visits a year (2017 count)', 'primary'],
  ['third', '100%', 'Volunteer-run nonprofit', 'secondary'],
  ['fourth', '4', 'Buckeye Trail Towns along the route', 'secondary'],
] as [$slot, $number, $body, $color]) {
  $add('sdc.jarvis.stat', [
    'title' => $number,
    'body' => $body,
    'number_color' => $color,
    'count_up' => FALSE,
    'decorative' => TRUE,
    'vertical_padding' => FALSE,
  ] + $SPACE, $stats, $slot);
}

// -------------------------------------------------------- 4. plan a visit
$visit = $add('sdc.jarvis.three-column', [
  'width' => 'boxed',
  'background' => 'light',
  'text_color' => 'inherit',
  'ratio' => 'even',
  'gap' => 'normal',
  'vertical_padding' => TRUE,
  'animation' => 'none',
] + $SPACE);

foreach ([
  ['first', 'Trail maps', 'Printable maps for the whole 50 miles, the Lebanon spur and the original park plans.', 'View trail maps', '/park-and-trail/trail-maps'],
  ['second', 'Rules and etiquette', 'Who yields to whom, what is allowed on the trail, and how to share it well.', 'Read the rules', '/park-and-trail/rules-etiquette'],
  ['third', 'Trail safety', 'The Safe Trails column: fifty-odd short pieces on riding, walking and running safely.', 'Browse Safe Trails', '/trail-safety'],
] as [$slot, $title, $body, $linkText, $href]) {
  $add('sdc.jarvis.card', [
    'variant' => 'image-top',
    'title' => $title,
    'heading_level' => 'h3',
    'body' => $body,
    'link_text' => $linkText,
    'link_href' => ['uri' => 'internal:' . $href, 'options' => []],
    'hover' => TRUE,
    'decorative' => TRUE,
    'vertical_padding' => FALSE,
  ] + $SPACE, $visit, $slot);
}

// ------------------------------------------------------------- 5. who we are
$about = $add('sdc.jarvis.two-column', [
  'width' => 'boxed',
  'background' => 'none',
  'text_color' => 'inherit',
  'ratio' => 'even',
  'gap' => 'large',
  'vertical_padding' => TRUE,
  'animation' => 'none',
] + $SPACE);

$add('sdc.jarvis.wysiwyg', [
  'body' => '<h2>An all-volunteer corps, working with ODNR</h2>'
  . '<p>The Friends of the Little Miami State Park is an all-volunteer nonprofit that maintains and improves the park\'s paved trail. We work alongside the Ohio Department of Natural Resources to keep the river corridor\'s natural setting intact while making the trail safe and enjoyable for everyone who uses it.</p>'
  . '<p>FLMSP holds itself to the standards applied to the strongest nonprofits, which is what qualifies us for grants and earns donor confidence. Our volunteers give their labour and their skills because they love this trail and want others to enjoy it as much as they do.</p>'
  . '<p><a href="/park-and-trail/about">More about the park and trail</a> &middot; <a href="/volunteers/getting-started">More about the Friends</a></p>',
  'measure' => 'readable',
  'align' => 'start',
  'vertical_padding' => FALSE,
] + $SPACE, $about, 'first');

$add('sdc.jarvis.image', [
  'image_style' => 'wide',
  'rounded' => TRUE,
  'full_width' => TRUE,
  'decorative' => FALSE,
  'alt_override' => TRUE,
  'alt_text' => 'Walkers and cyclists sharing the Little Miami Scenic Trail.',
  'caption' => '',
  'vertical_padding' => FALSE,
] + $SPACE + ($peopleImage ? ['image' => ['target_id' => $peopleImage]] : []), $about, 'second');

// ---------------------------------------------------------------- 6. news
$newsBand = $add('sdc.jarvis.section', [
  'width' => 'normal',
  'bg' => 'body-tertiary',
  'padding' => 'all',
  'padding_size' => 'large',
  'margin' => 'none',
  'margin_size' => 'medium',
  'vertical_padding' => TRUE,
  'no_padding' => FALSE,
]);
$add('sdc.jarvis.wysiwyg', [
  'body' => '<h2>Latest from the trail</h2>',
  'measure' => 'full',
  'align' => 'start',
  'vertical_padding' => FALSE,
] + $SPACE, $newsBand, 'content');
$add('block.views_block.news-block_1', [
  'label' => 'News',
  'label_display' => '0',
  'views_label' => '',
  'items_per_page' => '3',
], $newsBand, 'content');
$add('sdc.jarvis.wysiwyg', [
  'body' => '<p class="mt-4"><a class="btn btn-outline-primary" href="/news">All news</a></p>',
  'measure' => 'full',
  'align' => 'start',
  'vertical_padding' => FALSE,
] + $SPACE, $newsBand, 'content');

// ------------------------------------------------------------ 7. volunteer
$add('sdc.jarvis.large-call-to-action', [
  'eyebrow' => 'Lend a hand',
  'heading' => 'There is a job here that fits you',
  'heading_level' => 'h2',
  'text' => 'However much time you have is the right amount. Every hour on this trail was given by someone who decided to start.',
  'row1_icon' => 'fa-solid fa-people-group',
  'row1_text' => 'Adopt-a-Trail: take a stretch of trail and keep it clear of brush and litter.',
  'row2_icon' => 'fa-solid fa-star',
  'row2_text' => 'Special Ops: bring a skill or a piece of equipment to the jobs that need it.',
  'row3_icon' => 'fa-solid fa-heart',
  'row3_text' => 'Outreach: help tell people what the trail is and who keeps it open.',
  'button_text' => 'Become a volunteer',
  'button_href' => ['uri' => 'internal:/join-us/membership', 'options' => []],
  'link_text' => 'Or donate to the trail',
  'link_href' => ['uri' => 'internal:/join-us/donations-memberships', 'options' => []],
  'padding' => 'all',
  'padding_size' => 'large',
  'margin' => 'none',
  'margin_size' => 'medium',
  'vertical_padding' => TRUE,
]);

// ------------------------------------------------------- 8. for volunteers
$vols = $add('sdc.jarvis.three-column', [
  'width' => 'boxed',
  'background' => 'none',
  'text_color' => 'inherit',
  'ratio' => 'even',
  'gap' => 'normal',
  'vertical_padding' => TRUE,
  'animation' => 'none',
] + $SPACE);

foreach ([
  ['first', 'Documents and forms', 'Bylaws, policies, manuals, inventories, plant lists and volunteer forms, all searchable.', 'Open the document library', '/documents'],
  ['second', 'Meeting minutes', 'Board and annual meeting minutes back to 2014, grouped by year.', 'Read the minutes', '/meeting-minutes'],
  ['third', 'Record your hours', 'Log volunteer hours in VicNet, and see what the next work day needs.', 'Record hours', '/volunteers/record-hours'],
] as [$slot, $title, $body, $linkText, $href]) {
  $add('sdc.jarvis.card', [
    'variant' => 'image-top',
    'title' => $title,
    'heading_level' => 'h3',
    'body' => $body,
    'link_text' => $linkText,
    'link_href' => ['uri' => 'internal:' . $href, 'options' => []],
    'hover' => TRUE,
    'decorative' => TRUE,
    'vertical_padding' => FALSE,
  ] + $SPACE, $vols, $slot);
}

// ---------------------------------------------------------------- save
$storage = \Drupal::entityTypeManager()->getStorage('canvas_page');
$found = $storage->loadByProperties(['title' => $pageTitle]);
$page = $found ? reset($found) : $storage->create(['title' => $pageTitle]);
$page->set('components', $tree);
$page->set('status', TRUE);
$page->set('owner', 1);
$page->set('description', 'The FLMSP home page.');
$page->save();

\Drupal::configFactory()->getEditable('system.site')
  ->set('page.front', '/page/' . $page->id())
  ->save();

echo 'front page: /page/' . $page->id() . ' (' . count($tree) . " components)\n";
echo 'hero image: ' . ($heroImage ?: 'NONE FOUND') . "\n";
echo 'people image: ' . ($peopleImage ?: 'NONE FOUND') . "\n";
echo "done\n";
