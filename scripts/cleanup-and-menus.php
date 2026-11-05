<?php

/**
 * @file
 * Clear out the Jarvis demo content and build the real FLMSP menus.
 *
 *   ddev drush php:script scripts/cleanup-and-menus.php
 *
 * The two "archive" articles came through as Basic pages because their old
 * Joomla path did not look like an article path; they are re-made as News and
 * the Basic copies are dropped. Re-runnable.
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;

$et = \Drupal::entityTypeManager();
$aliasManager = \Drupal::service('path_alias.manager');

// ------------------------------------------------- archive articles -> News
// Dates come from the old Archive listing page, which showed them.
const ARCHIVE = [
  'Case of the Missing Culvert' => '2015-08-26',
  'International Battle on Trail?' => '2015-06-17',
];

$moved = 0;
foreach (ARCHIVE as $title => $date) {
  $basic = $et->getStorage('node')->loadByProperties(['type' => 'basic', 'title' => $title]);
  if (!$basic) {
    continue;
  }
  $old = reset($basic);
  $already = $et->getStorage('node')->loadByProperties(['type' => 'blog', 'title' => $title]);
  $keep = $already ? reset($already) : NULL;
  if (!$keep) {
    $new = Node::create([
      'type' => 'blog',
      'title' => $title,
      'uid' => 1,
      'status' => 1,
      'field_section' => ['value' => 'news'],
      'field_body' => $old->get('field_body')->getValue(),
      'field_publication_date' => ['value' => $date],
    ]);
    if (!$old->get('field_hero_banner')->isEmpty()) {
      $new->set('field_hero_banner', $old->get('field_hero_banner')->getValue());
    }
    $new->setCreatedTime(strtotime($date . ' 12:00:00'));
    $new->save();
    $keep = $new;
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($title));
    $et->getStorage('path_alias')
      ->create(['path' => '/node/' . $new->id(), 'alias' => '/news/' . trim($slug, '-'), 'langcode' => 'en'])
      ->save();
  }
  // Point the old Joomla URL at whichever node now holds the article.
  foreach ($et->getStorage('path_alias')->loadByProperties(['path' => '/node/' . $old->id()]) as $alias) {
    $alias->set('path', '/node/' . $keep->id())->save();
  }
  $old->delete();
  $moved++;
}
echo "archive articles re-filed as News: $moved\n";

// ------------------------------------------------------------ demo content
$killTitles = [
  'About Jarvis',
  'Home',
  'Building Jarvis: One Source of Truth for Your Markup',
  'Inside the Jarvis Theme: Every Component, and How It Stays Accessible',
  'The Jarvis Components: Flexible by Design, Accessible by Default',
  'Creating a Drupal 11 Theme with Single Directory Components',
  'Jarvis Drupal Theme: Flexible SDC-Based Design with ADA Compliance Built In',
];

$gone = 0;
foreach ($et->getStorage('node')->loadMultiple() as $node) {
  if (in_array($node->label(), $killTitles, TRUE)) {
    echo '  node ' . $node->id() . ': ' . $node->label() . "\n";
    $node->delete();
    $gone++;
  }
}

$front = \Drupal::config('system.site')->get('page.front');
foreach ($et->getStorage('canvas_page')->loadMultiple() as $page) {
  if ($page->label() === 'Home' || '/page/' . $page->id() === $front) {
    continue;
  }
  echo '  canvas page ' . $page->id() . ': ' . $page->label() . "\n";
  $page->delete();
  $gone++;
}
echo "demo content removed: $gone\n";

// ---------------------------------------------------------------- menus
foreach ($et->getStorage('menu_link_content')->loadMultiple() as $link) {
  if ($link->getMenuName() === 'main') {
    $link->delete();
  }
}

// The old Joomla nav, with the listing pages pointed at their new views and
// the dead "Archive" item folded into News.
const MENU = [
  ['Park & Trail', 'internal:/park-and-trail/about', [
    ['About the park', 'internal:/park-and-trail/about'],
    ['Trail maps', 'internal:/park-and-trail/trail-maps'],
    ['Rules & etiquette', 'internal:/park-and-trail/rules-etiquette'],
    ['History', 'internal:/history'],
    ['Trail safety', 'internal:/trail-safety'],
  ]],
  ['News', 'internal:/news', []],
  ['Friends', 'internal:/volunteers/getting-started', [
    ['About us', 'internal:/volunteers/getting-started'],
    ['Documents & forms', 'internal:/documents'],
    ['Meeting minutes', 'internal:/meeting-minutes'],
    ['Record hours', 'internal:/volunteers/record-hours'],
    ['Calendar', 'internal:/volunteers/calendar'],
  ]],
  ['Join us', 'internal:/join-us/membership', [
    ['Volunteer', 'internal:/join-us/membership'],
    ['Donations & memberships', 'internal:/join-us/donations-memberships'],
    ['Newsletter signup', 'internal:/join-us/newsletter-signup'],
    ['Volunteer login (VicNet)', 'https://www.volgistics.com/vicnet/530551'],
  ]],
  ['Contact', 'internal:/contact/contact-list', [
    ['Contact list', 'internal:/contact/contact-list'],
    ['Links', 'internal:/contact/links'],
  ]],
];

$made = 0;
foreach (MENU as $weight => [$title, $uri, $children]) {
  $parent = MenuLinkContent::create([
    'title' => $title,
    'link' => ['uri' => $uri],
    'menu_name' => 'main',
    'weight' => $weight * 10,
    'expanded' => TRUE,
  ]);
  $parent->save();
  $made++;
  foreach ($children as $i => [$childTitle, $childUri]) {
    MenuLinkContent::create([
      'title' => $childTitle,
      'link' => ['uri' => $childUri],
      'menu_name' => 'main',
      'parent' => 'menu_link_content:' . $parent->uuid(),
      'weight' => $i,
    ])->save();
    $made++;
  }
}
echo "menu links: $made\n";

\Drupal::service('plugin.manager.menu.link')->rebuild();
\Drupal::service('router.builder')->rebuild();
echo "done\n";
