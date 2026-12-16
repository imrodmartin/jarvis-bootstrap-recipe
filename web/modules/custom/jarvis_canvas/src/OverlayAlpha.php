<?php

declare(strict_types=1);

namespace Drupal\jarvis_canvas;

use Drupal\Core\Cache\CacheBackendInterface;

/**
 * Works out how opaque a component's image overlay has to be to pass WCAG AA.
 *
 * This is the server-side half of what js/contrast.js used to do in the
 * browser, and it exists because the browser version could not be trusted:
 *
 * - It downsampled every image to 16x16 and scored 4x4 blocks, so each block
 *   averaged a quarter of the image's width — far wider than a glyph. Two of
 *   the theme's own demo images came back needing *no* overlay when they
 *   actually needed ~0.48.
 * - It only ran after the image had loaded, so inaccessible text was painted
 *   first and corrected afterwards.
 * - A cross-origin image tainted the canvas and it could not sample at all.
 *
 * Computing it here fixes all three: the right opacity is in the markup on
 * first paint, the file is read directly off disk at whatever resolution we
 * like, and there is no canvas to taint. When the image cannot be read at all
 * we fall back to guaranteedFloor(), which is solved against the worst image
 * that could possibly exist rather than being a hand-picked constant.
 *
 * The solver mirrors js/wcag.js step for step so the editor badge and the
 * rendered page cannot disagree; JarvisOverlayAlphaTest pins them together.
 */
final class OverlayAlpha {

  /**
   * WCAG AA contrast ratio for body text.
   */
  public const NEED = 4.5;

  /**
   * Edge length, in pixels, the image is sampled down to.
   *
   * 64 with a 4px block makes each scored block 1/16 of the sampled edge —
   * about 6% of the image's width, which is glyph-scale. The old 16px sample
   * made each block a quarter of the width and averaged bright patches away.
   */
  private const SAMPLE = 64;

  /**
   * Edge length, in sampled pixels, of one scored block.
   */
  private const BLOCK = 4;

  /**
   * Relative luminance of white (#fff) — the light text colour.
   */
  private const TEXT = 1.0;

  public function __construct(
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * Relative luminance of #212529, the dark text colour.
   *
   * Computed rather than pasted: a hand-copied value shipped once in wcag.js
   * and every light overlay stopped raising short of AA.
   */
  public function darkText(): float {
    return $this->luminance([0x21, 0x25, 0x29]);
  }

  /**
   * The alpha that passes against the worst image that could exist.
   *
   * Pure white under a black overlay, pure black under a white one. Used
   * whenever the real image cannot be read, so the fallback is derived from
   * the same solver as everything else instead of being a magic number.
   */
  public function guaranteedFloor(bool $light_overlay): float {
    return $this->solve($light_overlay ? [0, 0, 0] : [255, 255, 255], $light_overlay, 0.0);
  }

  /**
   * The alpha needed over a real image file, at or above the author's floor.
   *
   * @param string $path
   *   An absolute, readable path to the image.
   * @param bool $light_overlay
   *   TRUE for a white overlay under dark text, FALSE for black under light.
   * @param float $floor
   *   The author's minimum, 0..1. Never lowered.
   * @param string $cache_key
   *   Identity of the file's current contents, so a replaced file resamples.
   *
   * @return float|null
   *   The alpha, or NULL when the file could not be sampled.
   */
  public function forFile(string $path, bool $light_overlay, float $floor, string $cache_key): ?float {
    $cid = 'jarvis_canvas:overlay_alpha:' . $cache_key . ':' . (int) $light_overlay;
    $cached = $this->cache->get($cid);
    if ($cached) {
      // Cached without the floor applied, so moving the slider does not
      // re-sample the image.
      return $cached->data === NULL ? NULL : max($floor, (float) $cached->data);
    }
    $extreme = $this->extremeBlock($path, $light_overlay);
    $needed = $extreme === NULL ? NULL : $this->solve($extreme, $light_overlay, 0.0);
    // Permanent: the key already carries the file's identity, so a changed
    // file lands on a different entry rather than needing invalidation.
    $this->cache->set($cid, $needed, CacheBackendInterface::CACHE_PERMANENT);
    return $needed === NULL ? NULL : max($floor, $needed);
  }

  /**
   * Smallest alpha at or above $floor that clears NEED over $colour.
   *
   * Steps by 0.02 exactly as js/wcag.js does; the two must agree.
   */
  public function solve(array $colour, bool $light_overlay, float $floor): float {
    $text = $light_overlay ? $this->darkText() : self::TEXT;
    $a = $floor;
    while ($a < 0.95) {
      $blended = $light_overlay ? $this->lighten($colour, $a) : $this->darken($colour, $a);
      if ($this->contrast($text, $this->luminance($blended)) >= self::NEED) {
        break;
      }
      $a += 0.02;
    }
    return $a;
  }

  /**
   * Every scored block of an image, as [r, g, b] averages, or NULL.
   *
   * A custom overlay or card colour has no single "worst" block the way black
   * and white do, so the tint solver scores all of them. Same 64px / 4px grid
   * as extremeBlock() and js/canvas-overlay.js.
   */
  public function blocksForFile(string $path, string $cache_key): ?array {
    $cid = 'jarvis_canvas:overlay_blocks:' . $cache_key;
    if ($cached = $this->cache->get($cid)) {
      return $cached->data;
    }
    $blocks = $this->sampleBlocks($path);
    $this->cache->set($cid, $blocks, CacheBackendInterface::CACHE_PERMANENT);
    return $blocks;
  }

  /**
   * The two extremes any frame of a video, or any unreadable image, can hold.
   *
   * Contrast against a fixed text colour is monotone in each channel of what
   * lies underneath, so passing over pure black AND pure white means passing
   * over every possible pixel. That is what lets Video Background be scored
   * at all: "passes on any frame", without sampling a single one.
   */
  public function worstCaseBlocks(): array {
    return [[0, 0, 0], [255, 255, 255]];
  }

  /**
   * Parses a colour into [r, g, b] (0-255), ignoring any alpha.
   *
   * Accepts what a Canvas colour prop hands a template (an array carrying
   * cssColorValue: rgb()/rgba()/hsl()/hsla()) and what a plain SDC caller
   * would pass (#rgb, #rrggbb, #rrggbbaa or the same functional forms). The
   * layer's opacity comes from its own slider, never from the colour.
   */
  public function parseColour(mixed $value): ?array {
    if (is_array($value)) {
      $value = $value['cssColorValue'] ?? '';
    }
    if (!is_string($value)) {
      return NULL;
    }
    $value = strtolower(trim($value));
    if (preg_match('/^#([0-9a-f]{3})$/', $value, $m)) {
      return array_map(static fn ($c) => hexdec($c . $c), str_split($m[1]));
    }
    if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $value, $m)) {
      return array_map('hexdec', str_split($m[1], 2));
    }
    if (preg_match('/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/', $value, $m)) {
      return [min(255, (float) $m[1]), min(255, (float) $m[2]), min(255, (float) $m[3])];
    }
    if (preg_match('/^hsla?\(\s*([\d.]+)(?:deg)?[\s,]+([\d.]+)%[\s,]+([\d.]+)%/', $value, $m)) {
      return $this->hslToRgb((float) $m[1], (float) $m[2] / 100, (float) $m[3] / 100);
    }
    return NULL;
  }

  /**
   * 'light' (#fff) or 'dark' (#212529), whichever contrasts more with $rgb.
   */
  public function bestText(array $rgb): string {
    $l = $this->luminance($rgb);
    return $this->contrast(self::TEXT, $l) >= $this->contrast($this->darkText(), $l) ? 'light' : 'dark';
  }

  /**
   * Smallest alpha at or above $floor at which a $colour layer passes.
   *
   * The general form of solve(): the layer can be any colour, the text either
   * light or dark, and an optional fixed layer ($under at $under_alpha) can
   * sit between the background and this one, as a hero's image overlay sits
   * under its text card. Every block must pass, not just one extreme.
   *
   * Steps by 0.02 from the floor, like solve(). The editor badge scores the
   * same blend with jarvisWcag.blend().
   *
   * @return float|null
   *   The alpha, or NULL when even a solid layer of this colour cannot carry
   *   the text. The caller then falls back to a colour that can.
   */
  public function solveTint(array $blocks, array $colour, string $text, float $floor, ?array $under = NULL, float $under_alpha = 0.0): ?float {
    $text_l = $text === 'dark' ? $this->darkText() : self::TEXT;
    $a = max(0.0, min(1.0, $floor));
    while (TRUE) {
      $pass = TRUE;
      foreach ($blocks as $block) {
        $base = $under === NULL ? $block : $this->blend($block, $under, $under_alpha);
        if ($this->contrast($text_l, $this->luminance($this->blend($base, $colour, $a))) < self::NEED) {
          $pass = FALSE;
          break;
        }
      }
      if ($pass) {
        return round($a, 2);
      }
      if ($a >= 1.0) {
        return NULL;
      }
      $a = min(1.0, $a + 0.02);
    }
  }

  /**
   * A layer of $colour at alpha $a over $c, per sRGB channel.
   */
  private function blend(array $c, array $colour, float $a): array {
    return [
      $c[0] + ($colour[0] - $c[0]) * $a,
      $c[1] + ($colour[1] - $c[1]) * $a,
      $c[2] + ($colour[2] - $c[2]) * $a,
    ];
  }

  private function hslToRgb(float $h, float $s, float $l): array {
    $k = static fn (float $n): float => fmod($n + $h / 30, 12);
    $a = $s * min($l, 1 - $l);
    $f = static fn (float $n): float => $l - $a * max(-1, min($k($n) - 3, 9 - $k($n), 1));
    return [round($f(0) * 255), round($f(8) * 255), round($f(4) * 255)];
  }

  /**
   * Per-block averages of the image on a white backing, or NULL.
   */
  private function sampleBlocks(string $path): ?array {
    if (!function_exists('imagecreatetruecolor') || !is_readable($path)) {
      return NULL;
    }
    $source = @imagecreatefromstring((string) file_get_contents($path));
    if ($source === FALSE) {
      return NULL;
    }
    $canvas = imagecreatetruecolor(self::SAMPLE, self::SAMPLE);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagealphablending($canvas, TRUE);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, self::SAMPLE, self::SAMPLE, imagesx($source), imagesy($source));
    imagedestroy($source);
    $blocks = [];
    for ($by = 0; $by < self::SAMPLE; $by += self::BLOCK) {
      for ($bx = 0; $bx < self::SAMPLE; $bx += self::BLOCK) {
        $r = $g = $b = 0;
        for ($y = $by; $y < $by + self::BLOCK; $y++) {
          for ($x = $bx; $x < $bx + self::BLOCK; $x++) {
            $rgb = imagecolorat($canvas, $x, $y);
            $r += ($rgb >> 16) & 0xFF;
            $g += ($rgb >> 8) & 0xFF;
            $b += $rgb & 0xFF;
          }
        }
        $n = self::BLOCK ** 2;
        $blocks[] = [$r / $n, $g / $n, $b / $n];
      }
    }
    imagedestroy($canvas);
    return $blocks;
  }

  /**
   * The worst-case block in the image: brightest for light text, darkest for
   * dark text. Scoring the extreme rather than the whole-image average is the
   * point — text can cross a bright patch an average would hide.
   *
   * @return array|null
   *   An [r, g, b] average, or NULL when the image could not be decoded.
   */
  private function extremeBlock(string $path, bool $light_overlay): ?array {
    $best = NULL;
    $best_luminance = $light_overlay ? 2.0 : -1.0;
    foreach ($this->sampleBlocks($path) ?? [] as $colour) {
      $luminance = $this->luminance($colour);
      if ($light_overlay ? $luminance < $best_luminance : $luminance > $best_luminance) {
        $best_luminance = $luminance;
        $best = $colour;
      }
    }
    return $best;
  }

  /**
   * A black overlay at alpha $a scales each sRGB channel by (1 - a).
   */
  private function darken(array $c, float $a): array {
    return [$c[0] * (1 - $a), $c[1] * (1 - $a), $c[2] * (1 - $a)];
  }

  /**
   * A white overlay at alpha $a blends each channel toward 255.
   */
  private function lighten(array $c, float $a): array {
    return [
      $c[0] + (255 - $c[0]) * $a,
      $c[1] + (255 - $c[1]) * $a,
      $c[2] + (255 - $c[2]) * $a,
    ];
  }

  private function channel(float $c): float {
    $c /= 255;
    return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
  }

  private function luminance(array $c): float {
    return 0.2126 * $this->channel($c[0])
      + 0.7152 * $this->channel($c[1])
      + 0.0722 * $this->channel($c[2]);
  }

  private function contrast(float $a, float $b): float {
    $hi = max($a, $b);
    $lo = min($a, $b);
    return ($hi + 0.05) / ($lo + 0.05);
  }

}
