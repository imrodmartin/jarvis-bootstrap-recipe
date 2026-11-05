<?php

/**
 * @file
 * The newsletter signup page, which was a Joomla form the crawl could not
 * carry across. Rebuilt as a Webform plus a page that embeds it.
 *
 *   ddev drush php:script scripts/newsletter-form.php
 *
 * Fields match the old form exactly: first name, last name, email, phone.
 * Re-runnable.
 */

use Drupal\node\Entity\Node;
use Drupal\webform\Entity\Webform;

$id = 'newsletter_signup';

if (!Webform::load($id)) {
  Webform::create([
    'id' => $id,
    'title' => 'Newsletter signup',
    'description' => 'Subscribe to the FLMSP newsletter.',
    'status' => 'open',
    'elements' => <<<YAML
first_name:
  '#type': textfield
  '#title': 'First name'
  '#required': true
  '#autocomplete': 'given-name'
last_name:
  '#type': textfield
  '#title': 'Last name'
  '#required': true
  '#autocomplete': 'family-name'
email:
  '#type': email
  '#title': 'Email address'
  '#required': true
  '#autocomplete': email
phone:
  '#type': tel
  '#title': 'Phone'
  '#description': 'Optional.'
  '#autocomplete': tel
actions:
  '#type': webform_actions
  '#title': 'Submit button'
  '#submit__label': 'Subscribe'
YAML,
  ])->save();
  echo "webform $id created\n";
}
else {
  echo "webform $id already there\n";
}

$storage = \Drupal::entityTypeManager()->getStorage('node');
$found = $storage->loadByProperties(['title' => 'Newsletter signup']);
if ($found) {
  echo "page already there\n";
}
else {
  $node = Node::create([
    'type' => 'basic',
    'title' => 'Newsletter signup',
    'uid' => 1,
    'status' => 1,
    'field_body' => [
      'value' => '<p>Our newsletter carries trail notices, work-day dates and what the Friends have been up to. It arrives a few times a year, and we do not share your details with anyone.</p>'
      . '<p><strong>Required fields are marked with an asterisk.</strong></p>',
      'format' => 'jarvis_full_html',
    ],
  ]);
  $node->save();
  \Drupal::entityTypeManager()->getStorage('path_alias')->create([
    'path' => '/node/' . $node->id(),
    'alias' => '/join-us/newsletter-signup',
    'langcode' => 'en',
  ])->save();
  echo 'page created: node ' . $node->id() . "\n";

  // The form itself goes in a block under the page content, scoped to that
  // page only — simpler than a Webform node type for one form.
  \Drupal::entityTypeManager()->getStorage('block')->create([
    'id' => 'jarvis_newsletter_form',
    'theme' => 'jarvis',
    'region' => 'content',
    'plugin' => 'webform_block',
    'weight' => 10,
    'settings' => [
      'id' => 'webform_block',
      'label' => 'Newsletter signup form',
      'label_display' => '0',
      'webform_id' => $id,
      'default_data' => '',
    ],
    'visibility' => [
      'request_path' => [
        'id' => 'request_path',
        'negate' => FALSE,
        'pages' => '/join-us/newsletter-signup',
      ],
    ],
  ])->save();
  echo "form block placed\n";
}

echo "done\n";
