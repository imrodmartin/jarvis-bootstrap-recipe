<?php

declare(strict_types=1);

namespace Drupal\jarvis_canvas;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StreamWrapper\PublicStream;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Twig filter to apply an image style to a Canvas image src URL.
 *
 * The Jarvis image SDC receives its image as a resolved public URL
 * (canvas.module/image → src built with File::createFileUrl()). Image styles,
 * however, need the original stream-wrapper URI (public://…). Canvas never
 * populates a stream-wrapper prop on a plain component insert, so the built-in
 * |image_style filter has nothing to work with.
 *
 * This filter bridges the gap the same way Canvas's own ImageAndStyleAdapter
 * does: look the file up by basename, then build the styled URL from its URI.
 *
 * ponytail: basename lookup, exactly like ImageAndStyleAdapter. Collides only
 * if two managed files share a filename; upgrade to a fid-carrying prop if that
 * ever bites.
 */
final class JarvisCanvasTwigExtension extends AbstractExtension {

  /**
   * Resolved styled URLs, keyed by "$style|$path".
   *
   * The filter runs once per rendered image and the file lookup is an
   * unindexed property query, so without this a listing of N images issued N
   * queries for the same handful of files.
   */
  private array $cache = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly RendererInterface $renderer,
    private readonly FileSystemInterface $fileSystem,
    private readonly OverlayAlpha $overlayAlphaCalculator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFilters(): array {
    return [
      new TwigFilter('jarvis_image_style', [$this, 'imageStyle']),
      new TwigFilter('jarvis_focal_position', [$this, 'focalPosition']),
      new TwigFilter('jarvis_overlay_alpha', [$this, 'overlayAlpha']),
      new TwigFilter('jarvis_color', [$this, 'color']),
      new TwigFilter('jarvis_best_text', [$this, 'bestText']),
      new TwigFilter('jarvis_tint', [$this, 'tint']),
    ];
  }

  /**
   * Returns the styled, root-relative URL for an image, or NULL to fall back.
   *
   * @param string|null $src
   *   The image src as delivered to the component (a public file URL).
   * @param string $style
   *   The image style machine name.
   */
  public function imageStyle(?string $src, string $style): ?string {
    if (!$src) {
      return NULL;
    }
    // image.src maps to src_with_alternate_widths — a URL whose query string
    // ends in a different filename (…jarvis-banner.png.avif?itok=…). Strip the
    // query before basename or the file lookup matches nothing.
    $path = (string) parse_url($src, PHP_URL_PATH);
    $key = $style . '|' . $path;
    if (array_key_exists($key, $this->cache)) {
      $this->bubble($this->cache[$key]['cacheability']);
      return $this->cache[$key]['url'];
    }

    $cacheability = new CacheableMetadata();
    $url = NULL;

    $image_style = $this->entityTypeManager->getStorage('image_style')
      ->load($style);
    if ($image_style instanceof ImageStyleInterface) {
      // Editing the style must invalidate every page that rendered a
      // derivative through it.
      $cacheability->addCacheableDependency($image_style);

      $file = $this->resolveFile($path);
      if ($file !== NULL) {
        // Replacing the file must invalidate the same pages.
        $cacheability->addCacheableDependency($file);
        $uri = (string) $file->getFileUri();
        if ($image_style->supportsUri($uri)) {
          $url = $this->fileUrlGenerator->transformRelative($image_style->buildUrl($uri));
        }
      }
    }

    $this->cache[$key] = ['url' => $url, 'cacheability' => $cacheability];
    $this->bubble($cacheability);
    return $url;
  }

  /**
   * Returns an image's focal point as a CSS position, such as '50% 33%'.
   *
   * For images that CSS crops (object-fit or background-size: cover). A
   * centered focal point returns NULL, because CSS already centers and an
   * inline position would override a site's own stylesheet.
   *
   * A CSS position of 25% does not center the point 25% down; it only slides
   * the crop a quarter of the way. Centering it takes the shape of the box, so
   * pass $ratio wherever that is known. Without it the point stays in view but
   * off center.
   *
   * @param string|null $src
   *   The image src as delivered to the component (a public file URL).
   * @param float|null $ratio
   *   Width divided by height of the box the image is cropped to.
   */
  public function focalPosition(?string $src, ?float $ratio = NULL): ?string {
    $path = rawurldecode((string) parse_url((string) $src, PHP_URL_PATH));
    $parts = explode('/' . PublicStream::basePath() . '/', $path, 2);
    if (count($parts) !== 2 || !$this->entityTypeManager->hasDefinition('crop')) {
      return NULL;
    }
    $uri = 'public://' . $parts[1];
    $crops = $this->entityTypeManager->getStorage('crop')
      ->loadByProperties(['type' => 'focal_point', 'uri' => $uri]);
    $crop = reset($crops);

    // Moving the focal point, or setting the first one, must update the page.
    $cacheability = new CacheableMetadata();
    $crop ? $cacheability->addCacheableDependency($crop) : $cacheability->addCacheTags(['crop_list']);
    $this->bubble($cacheability);

    $size = $crop ? @getimagesize($uri) : FALSE;
    if (!$size || !$size[0] || !$size[1]) {
      return NULL;
    }
    $position = $crop->position();
    $x = $position['x'] / $size[0];
    $y = $position['y'] / $size[1];
    // Focal points are whole pixels, so a centered one can be a hair off.
    if (abs($x - 0.5) < 0.01 && abs($y - 0.5) < 0.01) {
      return NULL;
    }
    // How many times longer than the box the image is, on the axis that is cut.
    $scale = $ratio ? $size[0] / $size[1] / $ratio : 1;
    $percent = static function (float $point, float $scale): int {
      $point = $scale > 1 ? ($point * $scale - 0.5) / ($scale - 1) : $point;
      return (int) round(max(0, min(1, $point)) * 100);
    };
    return $percent($x, $scale) . '% ' . $percent($y, 1 / $scale) . '%';
  }

  /**
   * Looks up the permanent public file behind a rendered image path.
   *
   * A basename match can hit a temporary upload or a private-scheme file that
   * happens to share the name. Only permanent public files are valid here —
   * the src we were handed is a public URL by construction.
   */
  private function resolveFile(string $path): ?FileInterface {
    $files = $this->entityTypeManager->getStorage('file')
      ->loadByProperties(['filename' => urldecode(basename($path))]);
    foreach ($files as $candidate) {
      if ($candidate instanceof FileInterface
        && $candidate->isPermanent()
        && str_starts_with((string) $candidate->getFileUri(), 'public://')) {
        return $candidate;
      }
    }
    return NULL;
  }

  /**
   * Returns the overlay opacity that keeps text on this image at WCAG AA.
   *
   * Replaces the browser-side js/contrast.js pass. Doing it here means the
   * correct value is in the markup on first paint instead of being corrected
   * after the image loads, and the file is sampled off disk at a resolution
   * the old 16x16 canvas could not reach. See OverlayAlpha for why that
   * mattered.
   *
   * Anything we cannot read — a remote src, a Views-fed URL, a file that is
   * not a managed public file, a build without GD — falls back to the alpha
   * that passes against the worst image that could exist. That is darker than
   * such an image probably needs, and it is never wrong.
   *
   * @param string|null $src
   *   The image src as delivered to the component.
   * @param bool $light_overlay
   *   TRUE for a white overlay under dark text, FALSE for black under light.
   * @param float|int|string $floor
   *   The author's minimum opacity, 0..1. Only ever raised.
   *
   * @return string
   *   The opacity, to two decimals, for the style attribute.
   */
  public function overlayAlpha(?string $src, bool $light_overlay, float|int|string $floor = 0): string {
    $floor = max(0.0, min(1.0, (float) $floor));
    $fallback = static fn (float $value): string => number_format($value, 2, '.', '');

    $path = $src === NULL ? '' : (string) parse_url($src, PHP_URL_PATH);
    if ($path === '') {
      return $fallback(max($floor, $this->overlayAlphaCalculator->guaranteedFloor($light_overlay)));
    }

    $key = 'overlay|' . (int) $light_overlay . '|' . $path;
    if (!array_key_exists($key, $this->cache)) {
      $cacheability = new CacheableMetadata();
      $alpha = NULL;
      $file = $this->resolveFile($path);
      if ($file !== NULL) {
        // Replacing the file must invalidate every page that sampled it.
        $cacheability->addCacheableDependency($file);
        $uri = (string) $file->getFileUri();
        $real = $this->fileSystem->realpath($uri);
        if (is_string($real)) {
          // The cache id carries size and mtime so a replaced file resamples
          // without anyone having to clear anything.
          $identity = $uri . '|' . (int) @filesize($real) . '|' . (int) @filemtime($real);
          $alpha = $this->overlayAlphaCalculator->forFile($real, $light_overlay, 0.0, $identity);
        }
      }
      $this->cache[$key] = ['alpha' => $alpha, 'cacheability' => $cacheability];
    }

    $this->bubble($this->cache[$key]['cacheability']);
    $alpha = $this->cache[$key]['alpha']
      ?? $this->overlayAlphaCalculator->guaranteedFloor($light_overlay);
    return $fallback(max($floor, $alpha));
  }

  /**
   * Normalises a colour prop to 'rgb(r, g, b)', or '' when unset or unknown.
   *
   * Canvas hands a colour prop to the template as an array (cssColorValue,
   * cssVariable, ...); anything rendering the SDC directly passes a string.
   * Both land here so the templates never care which. Alpha is dropped: each
   * layer's opacity comes from its own slider.
   */
  public function color(mixed $value): string {
    $rgb = $this->overlayAlphaCalculator->parseColour($value);
    return $rgb === NULL ? '' : vsprintf('rgb(%d, %d, %d)', array_map('round', $rgb));
  }

  /**
   * 'light' or 'dark': the text colour that contrasts more with $value.
   *
   * Empty when the colour cannot be read, so templates can fall back.
   */
  public function bestText(mixed $value): string {
    $rgb = $this->overlayAlphaCalculator->parseColour($value);
    return $rgb === NULL ? '' : $this->overlayAlphaCalculator->bestText($rgb);
  }

  /**
   * Opacity a $colour layer needs over this image for $text to pass WCAG AA.
   *
   * The custom-colour counterpart of jarvis_overlay_alpha. $floor is the
   * author's slider value and is only ever raised. $under / $under_alpha is a
   * fixed layer between the image and this one (a hero's overlay under its
   * text card). With no readable image the worst case is solved instead: pure
   * black and pure white underneath, which is never wrong.
   *
   * @return string|null
   *   The opacity to two decimals, or NULL when no opacity of this colour can
   *   carry the text, so the template falls back to its stock colours.
   */
  public function tint(?string $src, mixed $colour, string $text, float|int|string $floor = 0, mixed $under = NULL, float|int|string $under_alpha = 0): ?string {
    $calc = $this->overlayAlphaCalculator;
    $rgb = $calc->parseColour($colour);
    if ($rgb === NULL) {
      return NULL;
    }
    $blocks = NULL;
    $path = $src === NULL ? '' : (string) parse_url($src, PHP_URL_PATH);
    if ($path !== '' && ($file = $this->resolveFile($path)) !== NULL) {
      $cacheability = new CacheableMetadata();
      $cacheability->addCacheableDependency($file);
      $this->bubble($cacheability);
      $uri = (string) $file->getFileUri();
      $real = $this->fileSystem->realpath($uri);
      if (is_string($real)) {
        $identity = $uri . '|' . (int) @filesize($real) . '|' . (int) @filemtime($real);
        $blocks = $calc->blocksForFile($real, $identity);
      }
    }
    $alpha = $calc->solveTint(
      $blocks ?? $calc->worstCaseBlocks(),
      $rgb,
      $text === 'dark' ? 'dark' : 'light',
      max(0.0, min(1.0, (float) $floor)),
      $calc->parseColour($under),
      max(0.0, min(1.0, (float) $under_alpha)),
    );
    return $alpha === NULL ? NULL : number_format($alpha, 2, '.', '');
  }

  /**
   * Bubbles cacheability into the surrounding render context.
   *
   * A Twig filter returns a bare string, so there is no render array to hang
   * metadata on. Rendering a metadata-only stub inside the active context is
   * the standard way to get it to bubble (twig_tweak does the same).
   */
  private function bubble(CacheableMetadata $cacheability): void {
    $build = [];
    $cacheability->applyTo($build);
    $this->renderer->render($build);
  }

}
