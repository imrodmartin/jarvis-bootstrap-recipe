<?php

/**
 * @file
 * Check that Canvas agrees with the component config a recipe shipped.
 *
 *   php scripts/check-component-versions.php <web-root> <recipe-dir>
 *
 * Run after applying the recipe. Rebuilds caches, which makes Canvas regenerate
 * its components from the theme, then fails if a shipped Jarvis component got a
 * new version, a theme component is not shipped, or any config is invalid.
 */

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;

$web = realpath($argv[1]);
$recipe = realpath($argv[2]);
chdir($web);
$autoloader = require 'autoload.php';
$request = Request::create('/');
$kernel = DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->preHandle($request);
drupal_flush_all_caches($kernel);

// Do not name a variable $config here: at file scope it is Drupal's global
// settings override.

$prefix = 'canvas.component.sdc.jarvis.';
$problems = [];
$shipped = [];
foreach (glob("$recipe/config/canvas.{component.sdc.jarvis,pattern}.*.yml", GLOB_BRACE) as $file) {
  $name = basename($file, '.yml');
  $shipped[$name] = Yaml::decode(file_get_contents($file));
  $active = \Drupal::config($name);
  if ($active->isNew()) {
    $problems[] = "$name was not imported.";
    continue;
  }
  $expected = $shipped[$name]['active_version'] ?? NULL;
  if ($active->get('active_version') !== $expected) {
    $problems[] = "$name ships version $expected, the theme produces {$active->get('active_version')}.";
  }
  foreach (\Drupal::service('config.typed')->createFromNameAndData($name, $active->getRawData())->validate() as $violation) {
    $problems[] = "$name {$violation->getPropertyPath()}: {$violation->getMessage()}";
  }
}
foreach (array_diff(\Drupal::configFactory()->listAll($prefix), array_keys($shipped)) as $name) {
  $problems[] = "$name exists in the theme but the recipe does not ship it.";
}
if (!$shipped) {
  $problems[] = "No component config found in $recipe/config.";
}
foreach ($problems as $problem) {
  echo "::error::$problem\n";
}
echo count($shipped) . ' configs checked, ' . count($problems) . " problems.\n";
exit($problems ? 1 : 0);
