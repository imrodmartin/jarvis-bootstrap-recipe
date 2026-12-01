<?php

/**
 * @file
 * Checks site alerts: AA contrast for every style, and which pages match.
 *
 * Run: ddev drush scr scripts/check-alerts.php
 *
 * Needs the alert type (recipes jarvis / jarvis-existing), one Canvas page and
 * two nodes. Builds unsaved alerts, so it writes nothing.
 */

use Drupal\jarvis_canvas\Hook\AlertHooks;
use Drupal\node\Entity\Node;

$failures = 0;
$fail = function (string $msg) use (&$failures) {
  $failures++;
  print "FAIL $msg\n";
};

// 1. Contrast, read from the shipped CSS.
$css = file_get_contents(\Drupal::service('extension.list.module')->getPath('jarvis_canvas') . '/css/alerts.css');
$lum = function (string $hex): float {
  $hex = ltrim($hex, '#');
  if (strlen($hex) === 3) {
    $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
  }
  $c = array_map(function ($v) {
    $v /= 255;
    return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
  }, array_map('hexdec', str_split($hex, 2)));
  return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
};
foreach (['red', 'yellow', 'green', 'blue'] as $style) {
  if (!preg_match('/\.jarvis-alert--' . $style . '\s*\{\s*background:\s*(#[0-9a-f]+);\s*color:\s*(#[0-9a-f]+);/i', $css, $m)) {
    $fail("no colours for $style");
    continue;
  }
  [$a, $b] = [$lum($m[1]), $lum($m[2])];
  $ratio = (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
  if ($ratio < 4.5) {
    $fail(sprintf('%s is %.2f:1, under AA', $style, $ratio));
  }
}

// 2. Matching.
$etm = \Drupal::entityTypeManager();
$page_ids = $etm->getStorage('canvas_page')->getQuery()->accessCheck(FALSE)->range(0, 1)->execute();
$node_ids = array_values($etm->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('type', 'alert', '<>')->range(0, 2)->execute());
if (!$page_ids || count($node_ids) < 2) {
  print "SKIP matching: needs a Canvas page and two nodes\n";
}
else {
  $page = $etm->getStorage('canvas_page')->load(reset($page_ids));
  [$node, $other] = array_values($etm->getStorage('node')->loadMultiple($node_ids));
  $alert = fn (array $v) => Node::create(['type' => 'alert', 'title' => 't', 'field_body' => 'x'] + $v);

  $cases = [
    // [label, alert values, current entity, is_front, expected]
    ['all, on a node', ['field_alert_show_on' => 'all'], $node, FALSE, TRUE],
    ['all, on a non-entity page', ['field_alert_show_on' => 'all'], NULL, FALSE, TRUE],
    ['front, on the front page', ['field_alert_show_on' => 'front'], $page, TRUE, TRUE],
    ['front, elsewhere', ['field_alert_show_on' => 'front'], $page, FALSE, FALSE],
    ['selected Canvas page, on it', ['field_alert_show_on' => 'selected', 'field_alert_canvas_pages' => [$page->id()]], $page, FALSE, TRUE],
    ['selected Canvas page, on the front page that IS it', ['field_alert_show_on' => 'selected', 'field_alert_canvas_pages' => [$page->id()]], $page, TRUE, TRUE],
    ['selected Canvas page, on a node', ['field_alert_show_on' => 'selected', 'field_alert_canvas_pages' => [$page->id()]], $node, FALSE, FALSE],
    ['selected node, on it', ['field_alert_show_on' => 'selected', 'field_alert_nodes' => [$node->id()]], $node, FALSE, TRUE],
    ['selected node, on another node', ['field_alert_show_on' => 'selected', 'field_alert_nodes' => [$node->id()]], $other, FALSE, FALSE],
    ['selected, nothing chosen', ['field_alert_show_on' => 'selected'], $node, TRUE, FALSE],
    ['selected deleted node id', ['field_alert_show_on' => 'selected', 'field_alert_nodes' => [999999]], $node, FALSE, FALSE],
  ];
  foreach ($cases as [$label, $values, $current, $front, $want]) {
    if (AlertHooks::matches($alert($values), $current, $front) !== $want) {
      $fail("$label: expected " . ($want ? 'shown' : 'hidden'));
    }
  }
}

print $failures ? "$failures FAILED\n" : "OK: alert contrast and matching\n";
