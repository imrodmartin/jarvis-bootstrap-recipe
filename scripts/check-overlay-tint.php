<?php

/**
 * Self-check for OverlayAlpha's custom-colour solver.
 *
 * Run: ddev drush php:script scripts/check-overlay-tint.php
 * Mirrors the tint cases in web/themes/custom/jarvis/js/wcag.test.js.
 */

$c = \Drupal::service('jarvis_canvas.overlay_alpha');
$fails = 0;
$ok = function (bool $cond, string $what) use (&$fails) {
  echo ($cond ? 'ok   ' : 'FAIL ') . $what . "\n";
  $fails += $cond ? 0 : 1;
};

$ok($c->parseColour('#123') === [0x11, 0x22, 0x33], '#rgb');
$ok($c->parseColour('#1a2b3cff') === [0x1a, 0x2b, 0x3c], '#rrggbbaa drops alpha');
$ok($c->parseColour(['cssColorValue' => 'rgba(10, 20, 30, 0.50)']) === [10.0, 20.0, 30.0], 'Canvas array, rgba');
$ok($c->parseColour('hsl(0, 100%, 50%)') == [255, 0, 0], 'hsl red');
$ok($c->parseColour('var(--x)') === NULL, 'var() is unreadable');
$ok($c->parseColour(NULL) === NULL, 'NULL');

$ok($c->bestText([0, 0, 0]) === 'light', 'black -> light text');
$ok($c->bestText([255, 255, 0]) === 'dark', 'yellow -> dark text');

$worst = $c->worstCaseBlocks();
// Black over the worst case: must darken white far enough for white text.
$a = $c->solveTint($worst, [0, 0, 0], 'light', 0.3);
$ok($a !== NULL && $a > 0.5 && $a < 0.6, "black over worst case needs ~0.54 (got $a)");
// Floor above the need is kept.
$ok($c->solveTint($worst, [0, 0, 0], 'light', 0.9) === 0.9, 'floor kept');
// A mid grey cannot carry either text colour even solid.
$ok($c->solveTint($worst, [0x77, 0x77, 0x77], 'light', 0) === NULL, 'mid grey, light text: unreachable');
$ok($c->solveTint($worst, [0x77, 0x77, 0x77], 'dark', 0) === NULL, 'mid grey, dark text: unreachable');
// Navy carries white text.
$ok($c->solveTint($worst, [0, 0, 0x80], 'light', 0) !== NULL, 'navy, light text: reachable');
// An under layer counts: a solid black overlay under the card means no card is needed.
$ok($c->solveTint($worst, [0x33, 0x66, 0x99], 'light', 0, [0, 0, 0], 1.0) === 0.0, 'solid black under layer');

echo $fails ? "$fails FAILED\n" : "all passed\n";
