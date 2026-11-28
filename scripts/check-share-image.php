<?php

/**
 * @file
 * Checks the share-image rule: hero banner, else first body image, else logo.
 *
 * Run: ddev drush scr scripts/check-share-image.php
 *
 * Feeds synthetic pages through ShareImageSubscriber and asserts the og:image
 * it writes into the head.
 */

use Drupal\Core\Render\HtmlResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

$subscriber = \Drupal::service('jarvis_canvas.share_image_subscriber');
$logo = theme_get_setting('logo.url');
$header = '<header><img src="/themes/custom/jarvis/logo.png" width="300"></header>';

$cases = [
  'hero background wins over a later body image' => [
    "<main><section style=\"background-image: url('/sites/default/files/hero.jpg?alternateWidths=/x/%7Bwidth%7D');\"></section><p><img src=\"/sites/default/files/body.jpg\" width=\"800\"></p></main>",
    '/sites/default/files/hero.jpg',
  ],
  'banner in the hero region (outside <main>) wins' => [
    "<div class=\"jarvis-region jarvis-region--full jarvis-hero\"><section style=\"background-image: url('/sites/default/files/region-hero.jpg');\"></section></div><main><img src=\"/sites/default/files/body.jpg\" width=\"800\"></main><footer><img src=\"/sites/default/files/footer.jpg\" width=\"800\"></footer>",
    '/sites/default/files/region-hero.jpg',
  ],
  'image-style AVIF resolves to the original upload' => [
    '<main><img src="/sites/default/files/styles/jarvis_hero_banner/public/a/b%20c.jpg.avif?itok=xyz" width="1600"></main>',
    '/sites/default/files/a/b%20c.jpg',
  ],
  'tiny icons and SVGs are skipped' => [
    '<main><img src="/i.png" width="32"><img src="/x.svg"><img src="/sites/default/files/real.png" width="900"></main>',
    '/sites/default/files/real.png',
  ],
  'no image in main falls back to the logo, never the header image' => [
    '<main><p>Text only</p></main>',
    $logo,
  ],
];

$failures = 0;
foreach ($cases as $label => [$main, $want]) {
  $request = Request::create('https://example.test/page');
  $response = new HtmlResponse("<html><head><title>t</title></head><body>$header$main</body></html>");
  $event = new ResponseEvent(\Drupal::service('http_kernel'), $request, HttpKernelInterface::MAIN_REQUEST, $response);
  $subscriber->onResponse($event);
  preg_match('/<meta property="og:image" content="([^"]*)"/', $response->getContent(), $m);
  $got = $m[1] ?? '(none)';
  $want_abs = str_starts_with((string) $want, '/') ? 'https://example.test' . $want : $want;
  if ($got !== $want_abs || !str_contains($response->getContent(), 'twitter:card')) {
    $failures++;
    print "FAIL $label: got $got, want $want_abs\n";
  }
}

// An author's own og:image is left alone.
$response = new HtmlResponse('<html><head><meta property="og:image" content="https://example.test/mine.jpg" /></head><body><main><img src="/other.jpg"></main></body></html>');
$subscriber->onResponse(new ResponseEvent(\Drupal::service('http_kernel'), Request::create('https://example.test/'), HttpKernelInterface::MAIN_REQUEST, $response));
if (substr_count($response->getContent(), 'og:image') !== 1) {
  $failures++;
  print "FAIL existing og:image was not respected\n";
}

print $failures ? "$failures FAILED\n" : 'OK: ' . (count($cases) + 1) . " share-image cases\n";
