<?php

/**
 * @file
 * Import the old Joomla site into Drupal.
 *
 *   ddev drush php:script import/import.php
 *
 * Reads import/sitedata.json, documents.json and meetings.json, with every
 * referenced file already staged flat in import/assets/. Re-runnable: a node
 * or media item that already exists under the same title is left alone.
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\views\Entity\View;

const DIR = __DIR__;
const FORMAT = 'jarvis_full_html';
const FILEDIR = 'public://flmsp';
// Undated articles are ordered relative to this, newest first.
const ORDER_EPOCH = 1735689600;

$fileDir = FILEDIR;
\Drupal::service('file_system')->prepareDirectory($fileDir, FileSystemInterface::CREATE_DIRECTORY);

$site = json_decode(file_get_contents(DIR . '/sitedata.json'), TRUE);

// The Joomla content table, exported from the live site. The public pages
// published no dates for the Safe Trails and History sections, so this is the
// only source for them; it also carries each article's published state.
// Keyed by the Joomla article id, which is the number in every old URL.
$joomla = [];
foreach (json_decode(file_get_contents(DIR . '/joomla-content.json'), TRUE) ?: [] as $row) {
  $joomla[(int) $row['id']] = $row;
}
$documents = json_decode(file_get_contents(DIR . '/documents.json'), TRUE);
$meetings = json_decode(file_get_contents(DIR . '/meetings.json'), TRUE);

// The plant list that only exists as a PNG needs image extensions allowed.
$docField = FieldConfig::loadByName('media', 'document', 'field_media_document');
if (!str_contains($docField->getSetting('file_extensions'), 'png')) {
  $docField->setSetting('file_extensions', $docField->getSetting('file_extensions') . ' png jpg jpeg')->save();
}

$termId = function (string $name): int {
  $found = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
    ->loadByProperties(['vid' => 'document_category', 'name' => $name]);
  if (!$found) {
    throw new \RuntimeException("Missing document category: $name");
  }
  return (int) reset($found)->id();
};

$files = [];
$fileFor = function (string $asset, ?string $title = NULL) use (&$files, $fileDir): ?object {
  $key = $asset . '|' . ($title ?? '');
  if (array_key_exists($key, $files)) {
    return $files[$key];
  }
  $path = DIR . '/assets/' . $asset;
  if (!is_file($path)) {
    return $files[$key] = NULL;
  }
  $extension = strtolower(pathinfo($asset, PATHINFO_EXTENSION));
  if ($title !== NULL) {
    // A library document: name the download after the document, so a reader
    // who saves it ends up with something they can find again.
    $slug = strtolower(preg_replace(['/[^a-zA-Z0-9]+/', '/^-|-$/'], ['-', ''], $title));
    $clean = trim($slug, '-') . '.' . $extension;
  }
  else {
    // An inline asset: the old folders are noise, the tail is recognisable.
    $clean = preg_replace('/^images_(documents_|photos_|stories_)?/', '', $asset);
  }
  // Replace, not Rename: asset names and document slugs are both unique, and
  // Rename left a fresh copy (name_0, name_1 ...) behind on every rebuild.
  $files[$key] = \Drupal::service('file.repository')
    ->writeData(file_get_contents($path), $fileDir . '/' . $clean, FileExists::Replace);
  return $files[$key];
};

$imageMedia = [];
$imageFor = function (string $asset, string $alt) use (&$imageMedia, $fileFor): ?Media {
  if (isset($imageMedia[$asset])) {
    return $imageMedia[$asset];
  }
  $file = $fileFor($asset);
  if (!$file) {
    return NULL;
  }
  $alt = trim($alt) !== '' ? $alt : preg_replace('/[-_]+/', ' ', pathinfo($asset, PATHINFO_FILENAME));
  $media = Media::create([
    'bundle' => 'image',
    'name' => mb_substr($alt, 0, 255),
    'field_media_image' => ['target_id' => $file->id(), 'alt' => mb_substr($alt, 0, 512)],
    'uid' => 1,
    'status' => 1,
  ]);
  $media->save();
  return $imageMedia[$asset] = $media;
};

// -------------------------------------------------------------- path map
// Every old URL gets a clean new alias, and keeps the old one as a second
// alias so inbound links and search results still land.
$slug = fn(string $path): string => preg_replace('#^.*/(?:\d+-)?#', '', $path);
$aliases = [];
foreach ($site['news'] as $r) {
  $aliases[$r['path']] = '/news/' . $slug($r['path']);
}
foreach ($site['safety'] as $r) {
  $aliases[$r['path']] = '/trail-safety/' . $slug($r['path']);
}
foreach ($site['history'] as $r) {
  $aliases[$r['path']] = '/history/' . $slug($r['path']);
}
// Listing pages are views now.
$aliases['/park-and-trail/trail-safety'] = '/trail-safety';
$aliases['/park-and-trail/history-park-trail'] = '/history';
$aliases['/volunteers/documents-forms'] = '/documents';
$aliases['/volunteers/meetings'] = '/meeting-minutes';
$aliases['/volunteers/archive2'] = '/news';

// -------------------------------------------------------------- body rewrite
$rewrite = function (string $body) use ($imageFor, $fileFor, $aliases): array {
  $hero = NULL;

  // An <a> that only wraps an image (Joomla lightboxes) loses the link.
  $body = preg_replace('#<a[^>]*href="ASSET:[^"]+\.(?:jpg|jpeg|png|gif|webp)"[^>]*>(\s*<img[^>]*>\s*)</a>#i', '$1', $body);

  // Images become media embeds, so the client can manage them in the library.
  $body = preg_replace_callback('#<img\b[^>]*>#i', function ($m) use ($imageFor, &$hero) {
    $tag = $m[0];
    if (!preg_match('/src="ASSET:([^"]+)"/', $tag, $s)) {
      return $tag;
    }
    preg_match('/alt="([^"]*)"/i', $tag, $a);
    $media = $imageFor($s[1], $a[1] ?? '');
    if (!$media) {
      return '';
    }
    $hero ??= $media;
    $align = match (TRUE) {
      (bool) preg_match('/float:\s*left|align="left"/i', $tag) => 'left',
      (bool) preg_match('/float:\s*right|align="right"/i', $tag) => 'right',
      default => 'center',
    };
    return sprintf(
      '<drupal-media data-entity-type="media" data-entity-uuid="%s" data-view-mode="full" data-align="%s"></drupal-media>',
      $media->uuid(), $align
    );
  }, $body);

  // Document links point at the real file, and open in the browser's viewer.
  $body = preg_replace_callback('#<a\b([^>]*)href="ASSET:([^"]+)"([^>]*)>#i', function ($m) use ($fileFor) {
    $file = $fileFor($m[2]);
    if (!$file) {
      return '<a' . $m[1] . $m[3] . '>';
    }
    $url = \Drupal::service('file_url_generator')->generateString($file->getFileUri());
    $attrs = preg_replace('/\s*target="[^"]*"/i', '', $m[1] . $m[3]);
    return '<a' . $attrs . ' href="' . $url . '" target="_blank" rel="noopener">';
  }, $body);

  // Anything still pointing at an asset we could not stage.
  $body = preg_replace('/(href|src)="ASSET:[^"]*"/', '$1="#"', $body);

  // Old internal links follow the content to its new home.
  foreach ($aliases as $old => $new) {
    $body = str_replace(['href="' . $old . '"', 'href="https://littlemiamistatepark.org' . $old . '"'],
      'href="' . $new . '"', $body);
  }
  $body = str_replace('href="https://littlemiamistatepark.org/', 'href="/', $body);

  // Joomla cloaks email addresses behind a script that assembles the mailto
  // link from entity-encoded fragments. Without JavaScript the reader gets
  // "This email address is being protected from spambots" and nothing else,
  // and it leaves a <script> tag in body content. The address is assembled
  // here instead and written as an ordinary link.
  //
  // The fragments are read by scanning rather than by matching to the next
  // semicolon: the encoded characters are entities like &#97;, so a
  // statement's own text is full of semicolons.
  $joined = function (string $js, string $var): string {
    $out = '';
    $offset = 0;
    while (($at = strpos($js, $var, $offset)) !== FALSE) {
      $i = $at + strlen($var);
      // Only an assignment to this exact name, not a longer one.
      if (preg_match('/^\s*=/', substr($js, $i), $eq) !== 1) {
        $offset = $i;
        continue;
      }
      $i += strlen($eq[0]);
      $quote = FALSE;
      for (; $i < strlen($js); $i++) {
        $c = $js[$i];
        if ($quote) {
          if ($c === "'") {
            $quote = FALSE;
            continue;
          }
          $out .= $c;
        }
        elseif ($c === "'") {
          $quote = TRUE;
        }
        elseif ($c === ';') {
          break;
        }
      }
      $offset = $i;
    }
    return $out;
  };

  $body = preg_replace_callback(
    // The cloak is sometimes already wrapped in a mailto anchor of its own
    // (a Gmail paste, going by the class names left behind). That anchor is
    // swallowed here, so the decoded address does not end up as a link
    // nested inside a link.
    '#(?:<a\b[^>]*href="mailto:[^"]*"[^>]*>\s*)?<span id="cloak([0-9a-f]+)"[^>]*>.*?</span>'
    . '\s*<script\b[^>]*>(.*?)</script>(\s*<br\s*/?>)?(\s*</a>)?#is',
    function ($m) use ($joined) {
      $addy = html_entity_decode($joined($m[2], 'addy' . $m[1]), ENT_QUOTES, 'UTF-8');
      if (!filter_var($addy, FILTER_VALIDATE_EMAIL)) {
        // Not a shape we recognise: leave it exactly as it came over.
        return $m[0];
      }
      $text = html_entity_decode($joined($m[2], 'addy_text' . $m[1]), ENT_QUOTES, 'UTF-8');
      return sprintf(
        '<a href="mailto:%s">%s</a>%s',
        htmlspecialchars($addy, ENT_QUOTES),
        htmlspecialchars($text !== '' ? $text : $addy, ENT_QUOTES),
        $m[3] ?? ''
      );
    },
    $body
  );

  // An anchor with nothing in it draws a link icon and goes nowhere. The
  // contact list came over with one.
  $body = preg_replace('#<a\b[^>]*>\s*</a>#i', '', $body);

  // A table with one cell is Joomla's editor boxing a heading, not a table.
  // The cell must hold no table of its own: nesting is how the Constant
  // Contact mailing-list widget is built, and a lazy match would eat its
  // inner table and orphan the outer one.
  $body = preg_replace(
    '#<table\b[^>]*>\s*(?:<tbody>\s*)?<tr[^>]*>\s*<td[^>]*>'
    . '((?:(?!</td>|<table).)*)</td>\s*</tr>\s*(?:</tbody>\s*)?</table>#is',
    '$1', $body
  );

  // The page title is the h1. A second one inside the body is Joomla's.
  $body = preg_replace('#<(/?)h1\b#i', '<$1h2', $body);

  // Fixed pixel sizes on a real table (a two-column plant list came over at
  // 308x590) stop it from fitting a phone.
  $body = preg_replace_callback('#<(table|td|th)\b[^>]*>#i', function ($m) {
    $tag = preg_replace('/\s(?:width|height)="[^"]*"/i', '', $m[0]);
    $tag = preg_replace_callback('#\sstyle="([^"]*)"#i', function ($s) {
      $keep = [];
      foreach (explode(';', $s[1]) as $decl) {
        $decl = trim($decl);
        if ($decl !== '' && !preg_match('/^(?:width|height)\s*:/i', $decl)) {
          $keep[] = $decl;
        }
      }
      return $keep ? ' style="' . implode('; ', $keep) . '"' : '';
    }, $tag);
    return $tag;
  }, $body);

  // Joomla's editor coloured its own headings and sized them in points. That
  // styling fights the site palette, so a paragraph that is nothing but a
  // sized span becomes a real heading, and the leftover colour and size
  // declarations are dropped everywhere else.
  // The sized span often shares its paragraph with the illustration above it,
  // so the image is kept and only the span becomes the heading.
  $body = preg_replace(
    '#<p>(?:\s|&nbsp;)*((?:<drupal-media[^>]*></drupal-media>)?)(?:\s*<br\s*/?>)*(?:\s|&nbsp;)*'
    . '<span[^>]*style="[^"]*font-size:\s*(?:1[3-9]|[2-9]\d)pt[^"]*"[^>]*>(.*?)</span>(?:\s|&nbsp;)*</p>#is',
    '$1<h2>$2</h2>',
    $body
  );
  $body = preg_replace_callback('#\sstyle="([^"]*)"#i', function ($m) {
    $keep = [];
    foreach (explode(';', $m[1]) as $decl) {
      $decl = trim($decl);
      // Colour and type fight the palette. The rest is Word and Joomla paste
      // residue: pixel line-heights that override the theme, margin/border
      // resets, and justified text, which opens rivers in a narrow column.
      if ($decl === ''
        || preg_match('/^(?:color|font-size|font-family|background(?:-color)?'
          . '|line-height|margin|border|outline|font-weight|font-style)\s*:/i', $decl)
        || preg_match('/^text-align\s*:\s*justify$/i', $decl)) {
        continue;
      }
      $keep[] = $decl;
    }
    return $keep ? ' style="' . implode('; ', $keep) . '"' : '';
  }, $body);

  // Spacer paragraphs: Joomla's way of adding a blank line.
  $body = preg_replace('#<p>(?:\s|&nbsp;|<br\s*/?>)*</p>#i', '', $body);

  // A body that opens with its image: that image is the card banner instead.
  // The image is often wrapped in an <em> or a <strong>, which the first
  // version of this missed, so the article kept the picture inline, the card
  // had none, and the teaser was trimmed down to the image's own hidden
  // field label ("Image").
  $body = preg_replace(
    '#^\s*(?:<p>\s*)?(?:<(?:em|strong)>\s*)?<drupal-media[^>]*></drupal-media>(?:\s*</(?:em|strong)>)?(?:\s*<br\s*/?>)*(?:\s*</p>)?#i',
    '', $body, 1, $lifted
  );
  return [trim($body), $lifted ? $hero : NULL];
};

$alias = function (string $path, string $system) {
  $storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  if ($storage->loadByProperties(['alias' => $path])) {
    return;
  }
  $storage->create(['path' => $system, 'alias' => $path, 'langcode' => 'en'])->save();
};

$existing = function (string $type, string $title): bool {
  return (bool) \Drupal::entityQuery('node')->accessCheck(FALSE)
    ->condition('type', $type)->condition('title', $title)
    ->range(0, 1)->execute();
};

// -------------------------------------------------------------- documents
$made = ['doc' => 0, 'skip' => 0];
foreach ([...$documents, ...array_map(fn($m) => [
  'title' => $m['title'],
  'category' => $m['kind'] === 'Annual Meeting' ? 'Annual Meeting Minutes' : 'Board Meeting Minutes',
  'date' => $m['date'],
  'src' => $m['src'],
], $meetings)] as $d) {
  $dupe = \Drupal::entityQuery('media')->accessCheck(FALSE)
    ->condition('bundle', 'document')->condition('name', $d['title'])->range(0, 1)->execute();
  if ($dupe) {
    $made['skip']++;
    continue;
  }
  $file = $fileFor($d['src'], $d['title']);
  if (!$file) {
    echo "  missing file: {$d['src']}\n";
    continue;
  }
  Media::create([
    'bundle' => 'document',
    'name' => mb_substr($d['title'], 0, 255),
    'field_media_document' => ['target_id' => $file->id()],
    'field_doc_category' => ['target_id' => $termId($d['category'])],
    'field_doc_date' => $d['date'] ? ['value' => $d['date']] : NULL,
    'uid' => 1,
    'status' => 1,
  ])->save();
  $made['doc']++;
}
echo "documents: {$made['doc']} created, {$made['skip']} already there\n";

// -------------------------------------------------------------- articles
// The old site cross-filed some pieces under two categories, and also posted
// short "Read more" teasers that only point at the real article. Keep one
// node per title: a section listing beats news, and a full piece beats a
// teaser. (Joomla ids can't settle this — a path like
// /park-and-trail/trail-safety/2-uncategorised/204-x reads as id 2.)
$pick = [];
$teasers = [];
foreach (['safety', 'history', 'news'] as $key) {
  foreach ($site[$key] as $r) {
    if ($r['title'] === '' || str_contains(strtolower($r['title']), 'article sample')) {
      continue;
    }
    $text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('&nbsp;', ' ', $r['body']))));
    // A teaser: a couple of lines and a link to the piece it points at. Each
    // one's target was checked to exist, so dropping them loses no content.
    if (mb_strlen($text) < 220
      && preg_match('#href="/(?:\d+-|2-uncategorised/|park-and-trail/)#', $r['body'])) {
      $teasers[] = $r['title'];
      continue;
    }
    $r['section'] = $key;
    $r['weight'] = mb_strlen($text);
    if (!isset($pick[$r['title']]) || $r['weight'] > $pick[$r['title']]['weight']) {
      $pick[$r['title']] = $r;
    }
  }
}

$counts = ['news' => 0, 'safety' => 0, 'history' => 0];
$unpublished = [];
{
  foreach ($pick as $r) {
    $section = $r['section'];
    // One node per title, whatever type it already landed as.
    if ($existing('blog', $r['title']) || $existing('basic', $r['title'])) {
      continue;
    }
    [$body, $hero] = $rewrite($r['body']);
    $node = Node::create([
      'type' => 'blog',
      'title' => mb_substr($r['title'], 0, 255),
      'uid' => 1,
      'status' => 1,
      'field_section' => ['value' => $section],
      'field_body' => ['value' => $body, 'format' => FORMAT],
    ]);
    $row = $joomla[$r['legacy_id']] ?? NULL;
    $created = $row['created'] ?? '';
    if ($created === '' || str_starts_with($created, '0000')) {
      $created = $row['publish_up'] ?? '';
    }
    if ($created !== '' && !str_starts_with($created, '0000')) {
      $node->set('field_publication_date', ['value' => substr($created, 0, 10)]);
      $node->setCreatedTime(strtotime($created));
    }
    elseif ($r['date']) {
      $node->set('field_publication_date', ['value' => $r['date']]);
      $node->setCreatedTime(strtotime($r['date'] . ' 12:00:00'));
    }
    else {
      // No row and no feed date: fall back to the old listing page's order.
      $node->setCreatedTime(ORDER_EPOCH - ($r['order'] ?? 0) * 86400);
    }
    // Joomla state: 1 published, 0 unpublished, 2 archived, -2 trashed.
    if ($row && $row['state'] !== '1') {
      $node->setUnpublished();
      $unpublished[] = $r['title'];
    }
    if ($hero) {
      $node->set('field_hero_banner', ['target_id' => $hero->id()]);
    }
    $node->save();
    $alias($aliases[$r['path']], '/node/' . $node->id());
    if ($aliases[$r['path']] !== $r['path']) {
      $alias($r['path'], '/node/' . $node->id());
    }
    $counts[$section]++;
  }
}
foreach ($counts as $s => $n) {
  echo "$s articles: $n created\n";
}
if ($unpublished) {
  echo 'left unpublished (not published on the old site): ' . implode('; ', $unpublished) . "\n";
}
echo 'teasers skipped: ' . count($teasers) . ' (' . implode('; ', $teasers) . ")\n";

// -------------------------------------------------------------- pages
// Listing pages keep only their intro, which goes into the view header.
$introViews = [
  '/park-and-trail/trail-safety' => 'trail_safety',
  '/park-and-trail/history-park-trail' => 'park_history',
  '/volunteers/documents-forms' => 'documents',
  '/volunteers/meetings' => 'meeting_minutes',
];

// The Documents & Forms page carried no prose at all, only the links, so it
// needs an intro written for it rather than scraped.
$introText = [
  '/volunteers/documents-forms' => '<p>Everything the Friends publish: governing documents, policies, financial filings, '
  . 'volunteer forms, crew manuals, equipment inventories, plant lists and trail maps. '
  . 'Search by title or narrow the list by category.</p>',
];

$pageCount = 0;
foreach ($site['pages'] as $r) {
  $kind = $r['kind'] ?? 'page';
  if ($kind === 'home') {
    continue;
  }
  [$body, $hero] = $rewrite($r['body']);

  if (isset($introViews[$r['path']])) {
    // Keep prose only. These pages are mostly lists of links, and the links
    // are exactly what the view now renders, so anything containing one is
    // dropped rather than repeated above the table.
    $view = View::load($introViews[$r['path']]);
    $display = $view->get('display');
    $intro = $introText[$r['path']] ?? '';
    if ($intro === '' && preg_match_all('#<p\b[^>]*>.*?</p>#is', $body, $paras)) {
      $kept = 0;
      foreach ($paras[0] as $para) {
        if (str_contains($para, '<a ') || str_contains($para, 'ASSET:')) {
          continue;
        }
        $text = trim(html_entity_decode(strip_tags($para), ENT_QUOTES | ENT_HTML5));
        if (mb_strlen($text) < 40) {
          continue;
        }
        $intro .= '<p>' . $text . '</p>';
        if (++$kept === 2) {
          break;
        }
      }
    }
    $display['default']['display_options']['header']['area_text_custom'] = [
      'id' => 'area_text_custom',
      'table' => 'views',
      'field' => 'area_text_custom',
      'plugin_id' => 'text_custom',
      'empty' => TRUE,
      'content' => trim($intro),
    ];
    $view->set('display', $display)->save();
    continue;
  }
  if (str_starts_with($kind, 'listing:')) {
    continue;
  }
  if ($r['title'] === '' || $existing('basic', $r['title']) || $existing('blog', $r['title'])) {
    continue;
  }
  $node = Node::create([
    'type' => 'basic',
    'title' => mb_substr($r['title'], 0, 255),
    'uid' => 1,
    'status' => 1,
    'field_body' => ['value' => $body, 'format' => FORMAT],
  ]);
  if ($hero) {
    $node->set('field_hero_banner', ['target_id' => $hero->id()]);
  }
  $node->save();
  $alias($r['path'], '/node/' . $node->id());
  $pageCount++;
}
echo "pages: $pageCount created\n";

\Drupal::service('router.builder')->rebuild();
echo "images created: " . count(array_filter($imageMedia)) . "\n";
echo 'files written: ' . count(array_filter($files)) . "\n";
echo "done\n";
