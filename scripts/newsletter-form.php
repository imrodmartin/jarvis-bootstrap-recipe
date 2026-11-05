<?php

/**
 * @file
 * The newsletter signup page, which was a Joomla form the crawl could not
 * carry across. Rebuilt as a Webform that owns its own URL.
 *
 *   ddev drush php:script scripts/newsletter-form.php
 *
 * Fields match the old form exactly: first name, last name, email, phone.
 * Re-runnable.
 *
 * Submissions are stored AND emailed. Change RECIPIENT below to send them
 * somewhere else; the handler is rewritten on every run, so editing it in the
 * admin UI will not survive a rebuild.
 *
 * The form is NOT a block on a page. Jarvis renders its regions from Canvas,
 * and a block placed in the "content" region is never output — the same trap
 * as the footer and the header branding. Nor is it a field on a node: Canvas
 * renders a node from its own components, so the node's view display is
 * ignored too. Both were tried. Webform can serve a path itself, which needs
 * neither.
 */

use Drupal\webform\Entity\Webform;

$id = 'newsletter_signup';
$path = '/join-us/newsletter-signup';

// The Communication Coordinator, who edits Trail Mail — the address the old
// site published for newsletter business.
const RECIPIENT = 'trailmail@flmsp.org';

$elements = <<<YAML
intro:
  '#type': processed_text
  '#format': jarvis_full_html
  '#text': |
    <p>Our newsletter carries trail notices, work-day dates and what the Friends have been up to. It arrives a few times a year, and we do not share your details with anyone.</p>
    <p><strong>Required fields are marked with an asterisk.</strong></p>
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
YAML;

$webform = Webform::load($id);
if (!$webform) {
  $webform = Webform::create([
    'id' => $id,
    'title' => 'Newsletter signup',
    'description' => 'Subscribe to the FLMSP newsletter.',
    'status' => 'open',
  ]);
  echo "webform $id created\n";
}
// The elements property is stored as YAML, so it is set as the string.
$webform->set('elements', $elements);

// Webform serves the page itself, at the old Joomla URL.
$settings = $webform->getSettings();
$settings['page'] = TRUE;
$settings['page_submit_path'] = $path;
$settings['confirmation_type'] = 'message';
$settings['confirmation_message'] = 'Thank you — you are on the list. The next newsletter will reach you at the address you gave.';
$webform->setSettings($settings);

// The form stored submissions and told nobody.
if ($webform->getHandlers()->has('notify')) {
  $webform->deleteWebformHandler($webform->getHandler('notify'));
}
$webform->addWebformHandler(
  \Drupal::service('plugin.manager.webform.handler')->createInstance('email', [
    'id' => 'email',
    'handler_id' => 'notify',
    'label' => 'Email the signup to the newsletter editor',
    'status' => TRUE,
    'weight' => 0,
    'settings' => [
      'states' => ['completed'],
      'to_mail' => RECIPIENT,
      // Whatever the site is configured to send as. A From of the
      // subscriber's own address would fail SPF at most mail hosts; their
      // address is the Reply-To instead, so a reply reaches them.
      'from_mail' => '[site:mail]',
      'from_name' => '[site:name]',
      'reply_to' => '[webform_submission:values:email:raw]',
      'subject' => 'Newsletter signup: [webform_submission:values:first_name] [webform_submission:values:last_name]',
      // [site:url] ends in a slash of its own.
      'body' => "[webform_submission:values]\n\nSent by the signup form at [site:url]" . ltrim($path, '/'),
      'html' => FALSE,
      'attachments' => FALSE,
      'excluded_elements' => [],
    ],
  ])
);
$webform->save();
echo "form serves $path, signups go to " . RECIPIENT . "\n";

// An earlier version of this script put the form on a node and in a block.
// Neither rendered; clear them out so the path is free for the webform.
$nodes = \Drupal::entityTypeManager()->getStorage('node')
  ->loadByProperties(['title' => 'Newsletter signup']);
foreach ($nodes as $node) {
  $node->delete();
  echo "removed the old signup node\n";
}
$block = \Drupal::entityTypeManager()->getStorage('block')->load('jarvis_newsletter_form');
if ($block) {
  $block->delete();
  echo "removed the old form block\n";
}

echo "done\n";
