<?php

/**
 * @file
 * Stand up the FLMSP content model: one section field on Blog, a document
 * category vocabulary, two fields on the Document media type, and the five
 * views that list it all.
 *
 *   ddev drush php:script scripts/setup.php
 *
 * Re-runnable: anything that already exists is left alone.
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\views\Entity\View;

// The sections the old site kept as three separate Joomla categories.
const SECTIONS = [
  'news' => 'News',
  'safety' => 'Trail Safety',
  'history' => 'History',
];

// Document categories, in the order they should read on the library page.
// The two "... Minutes" terms are split off onto their own page.
const CATEGORIES = [
  'Trail Maps',
  'Governing Documents',
  'Policies',
  'Financial & Tax',
  'Volunteer Forms',
  'Manuals & Guides',
  'Equipment Inventories',
  'Native Plant Lists',
  'Invasive Plant Control',
  'Original Trail Plan Maps',
  'Reports & Studies',
  'Brochures',
  'Permits',
  'Board Meeting Minutes',
  'Annual Meeting Minutes',
];
const MINUTES = ['Board Meeting Minutes', 'Annual Meeting Minutes'];

$say = function (string $m) {
  echo $m . "\n";
};

// ---------------------------------------------------------------- vocabulary
if (!Vocabulary::load('document_category')) {
  Vocabulary::create([
    'vid' => 'document_category',
    'name' => 'Document category',
    'description' => 'Groups the document library.',
  ])->save();
  $say('vocabulary document_category created');
}

$terms = [];
foreach (CATEGORIES as $i => $name) {
  $found = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
    ->loadByProperties(['vid' => 'document_category', 'name' => $name]);
  if ($found) {
    $terms[$name] = reset($found);
    continue;
  }
  $t = Term::create(['vid' => 'document_category', 'name' => $name, 'weight' => $i]);
  $t->save();
  $terms[$name] = $t;
}
$say('document categories: ' . count($terms));

// ---------------------------------------------------------------- fields
/**
 * Create a field storage + instance if either is missing.
 */
function ensure_field(string $entity, string $bundle, string $name, string $type, string $label, array $storage = [], array $instance = []): void {
  if (!FieldStorageConfig::loadByName($entity, $name)) {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => $entity,
      'type' => $type,
    ] + $storage)->save();
  }
  if (!FieldConfig::loadByName($entity, $bundle, $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entity,
      'bundle' => $bundle,
      'label' => $label,
    ] + $instance)->save();
  }
}

// This build's config schema wants the legacy value => label map, not the
// newer list of {value, label} mappings (which fails validation here).
ensure_field('node', 'blog', 'field_section', 'list_string', 'Section', [
  'settings' => [
    'allowed_values_function' => '',
    'allowed_values' => SECTIONS,
  ],
  'cardinality' => 1,
], [
  'required' => TRUE,
  'default_value' => [['value' => 'news']],
  'description' => 'Which archive this post belongs to.',
]);

ensure_field('media', 'document', 'field_doc_category', 'entity_reference', 'Category', [
  'settings' => ['target_type' => 'taxonomy_term'],
  'cardinality' => 1,
], [
  'required' => TRUE,
  'settings' => [
    'handler' => 'default:taxonomy_term',
    'handler_settings' => [
      'target_bundles' => ['document_category' => 'document_category'],
      'auto_create' => FALSE,
    ],
  ],
]);

ensure_field('media', 'document', 'field_doc_date', 'datetime', 'Document date', [
  'settings' => ['datetime_type' => 'date'],
  'cardinality' => 1,
], [
  'description' => 'The date on the document itself: its revision date, or the month of the meeting.',
]);

$say('fields ensured');

// -------------------------------------------------- form + view displays
if ($form = EntityFormDisplay::load('media.document.default')) {
  $form->setComponent('field_doc_category', ['type' => 'options_select', 'weight' => 3])
    ->setComponent('field_doc_date', ['type' => 'datetime_default', 'weight' => 4])
    ->save();
}
if ($nodeForm = EntityFormDisplay::load('node.blog.default')) {
  $nodeForm->setComponent('field_section', ['type' => 'options_select', 'weight' => -3])->save();
}
if ($mediaView = EntityViewDisplay::load('media.document.default')) {
  $mediaView->setComponent('field_doc_category', [
    'type' => 'entity_reference_label',
    'weight' => 3,
    'label' => 'inline',
    'settings' => ['link' => TRUE],
  ])->setComponent('field_doc_date', [
    'type' => 'datetime_default',
    'weight' => 4,
    'label' => 'inline',
    'settings' => ['timezone_override' => '', 'format_type' => 'flmsp_doc_date'],
  ])->save();
}
$say('displays ensured');

// Media's image field ships with a visually-hidden label, the literal word
// "Image". Harmless on a page, but a views teaser strips the tags and keeps
// the text, so any article whose body embeds a picture had "Image" sitting in
// its card summary. A screen reader gains nothing from hearing "Image" before
// an image; the alt text is what carries the meaning.
$mediaDisplay = \Drupal::configFactory()
  ->getEditable('core.entity_view_display.media.image.default');
if ($mediaDisplay->get('content.field_media_image.label') === 'visually_hidden') {
  $mediaDisplay->set('content.field_media_image.label', 'hidden')->save();
  $say('media image label hidden');
}

// ------------------------------------------------------------ date formats
// The views below ask for these two, so create them first.
$formats = \Drupal::entityTypeManager()->getStorage('date_format');
foreach ([
  'flmsp_doc_date' => ['label' => 'Document date', 'pattern' => 'F j, Y'],
  'flmsp_doc_year' => ['label' => 'Document year', 'pattern' => 'Y'],
] as $fid => $def) {
  if (!$formats->load($fid)) {
    $formats->create(['id' => $fid, 'locked' => FALSE] + $def)->save();
  }
}
$say('date formats ensured');

// ---------------------------------------------------------------- views
/**
 * One section archive, cloned off the Jarvis blog view so the card markup,
 * grid style and "Read More" link all stay identical to the rest of the site.
 */
function section_view(string $id, string $label, string $section, string $path, int $perPage, ?string $legacy = NULL): void {
  if (View::load($id)) {
    return;
  }
  $blog = View::load('blog');
  if (!$blog) {
    throw new \RuntimeException('The Jarvis blog view is missing; apply the recipe first.');
  }
  $new = $blog->createDuplicate();
  $new->set('id', $id)->set('label', $label);
  $new->set('description', $label . ' archive.');

  $display = $new->get('display');
  $display['default']['display_options']['filters']['field_section_value'] = [
    'id' => 'field_section_value',
    'table' => 'node__field_section',
    'field' => 'field_section_value',
    'relationship' => 'none',
    'group_type' => 'group',
    'plugin_id' => 'list_field',
    'operator' => 'or',
    'value' => [$section => $section],
    'group' => 1,
  ];
  $display['default']['display_options']['title'] = $label;

  // The teaser trims the rendered body. Left as markup that cuts straight
  // through an <img src="...">, giving a truncated URL and a broken image, so
  // the card summary is plain text; the card's picture is the hero banner.
  if (isset($display['default']['display_options']['fields']['field_body'])) {
    $body = &$display['default']['display_options']['fields']['field_body'];
    // The formatter trims the MARKUP to this many characters before views
    // strips the tags, so a low value can leave nothing but the opening tag
    // of an embedded image. Views' own 180-character trim below is what
    // should decide the teaser's length.
    $body['settings']['trim_length'] = 600;
    $body['alter']['strip_tags'] = TRUE;
    $body['alter']['trim'] = TRUE;
    $body['alter']['max_length'] = 180;
    $body['alter']['word_boundary'] = TRUE;
    $body['alter']['ellipsis'] = TRUE;
    unset($body);
  }

  // page.html.twig goes edge-to-edge when a page has no sidebars, so Canvas
  // columns can bleed full width. A views page gets no container from that,
  // and the listing ran flush against the viewport edge. Box it here.
  // flmsp-cards is the hook for the card styling in branding.php.
  $display['default']['display_options']['css_class'] = 'container blog-block flmsp-cards';

  // Stock Jarvis drops a 220px thumbnail into a ~400px cell, so the archive
  // was a ragged mix of sizes. A larger source, cropped to one height in CSS,
  // makes the grid read as a row of cards. The picture links to the article
  // like the title does.
  if (isset($display['default']['display_options']['fields']['field_hero_banner'])) {
    $img = &$display['default']['display_options']['fields']['field_hero_banner'];
    $img['settings']['image_style'] = 'large';
    $img['settings']['image_link'] = 'content';
    unset($img);
  }

  // 'Read More - <the whole title>' under a card whose title is already a
  // link is noise, and the long ones wrapped to three lines. The title stays
  // for screen readers, which need more than 'Read More' to tell a page full
  // of these links apart.
  if (isset($display['default']['display_options']['fields']['view_node'])) {
    $more = &$display['default']['display_options']['fields']['view_node'];
    $more['alter']['text'] = '<strong>Read More</strong><span class="visually-hidden"> - {{ title_1 }}</span>';
    unset($more);
  }

  // Three columns at 200px minimum put cards edge to edge on a wide screen.
  $display['default']['display_options']['style']['options']['cell_min_width'] = 280;
  $display['default']['display_options']['style']['options']['grid_gutter'] = 32;

  // The teaser block keeps 3 items; the archive page gets a real pager.
  $display['page_1'] = [
    'id' => 'page_1',
    'display_title' => 'Page',
    'display_plugin' => 'page',
    'position' => 2,
    'display_options' => [
      'path' => ltrim($path, '/'),
      // Without this the page inherits the teaser block's 3-item pager and
      // the archive shows three articles.
      'defaults' => ['pager' => FALSE, 'title' => FALSE],
      'title' => $label,
      'pager' => [
        'type' => 'full',
        'options' => [
          'offset' => 0,
          'items_per_page' => $perPage,
          'total_pages' => NULL,
          'id' => 0,
          'tags' => [
            'next' => 'Next',
            'previous' => 'Previous',
            'first' => 'First',
            'last' => 'Last',
          ],
          'expose' => ['items_per_page' => FALSE],
          'quantity' => 9,
        ],
      ],
      'display_extenders' => [],
    ],
  ];
  $display['block_1']['display_options']['block_description'] = $label . ' - 3 column block';

  // The old Joomla URL keeps working: a view path is a route, so it cannot be
  // reached by a path alias the way a node can. A second page display can.
  if ($legacy) {
    $display['page_legacy'] = $display['page_1'];
    $display['page_legacy']['id'] = 'page_legacy';
    $display['page_legacy']['display_title'] = 'Page (old URL)';
    $display['page_legacy']['position'] = 3;
    $display['page_legacy']['display_options']['path'] = ltrim($legacy, '/');
  }
  $new->set('display', $display);
  $new->save();
}

section_view('news', 'News', 'news', '/news', 12, '/volunteers/archive2');
section_view('trail_safety', 'Trail Safety', 'safety', '/trail-safety', 24, '/park-and-trail/trail-safety');
section_view('park_history', 'History', 'history', '/history', 24, '/park-and-trail/history-park-trail');
$say('section views: news, trail_safety, park_history');

/**
 * A views field definition, with the boilerplate filled in.
 */
function doc_field(string $id, string $table, string $field, string $label, array $extra = []): array {
  $base = [
    'id' => $id,
    'table' => $table,
    'field' => $field,
    'relationship' => 'none',
    'group_type' => 'group',
    'admin_label' => '',
    'plugin_id' => 'field',
    'label' => $label,
    'exclude' => FALSE,
    'element_class' => '',
    'element_default_classes' => TRUE,
    'empty' => '',
    'hide_empty' => FALSE,
    'type' => 'string',
    'settings' => [],
  ];
  return $extra + $base;
}

/**
 * The document library and the meeting-minutes archive: same base, two shapes.
 *
 * ponytail: a table, not cards, and no embedded PDF viewer. People scan these
 * for a name and a date, then click through to the browser's own PDF viewer,
 * which already does zoom, text search, print and download. Upgrade path if
 * inline previews are ever wanted: a field formatter rendering an <iframe>.
 */
function media_view(string $id, string $label, string $path, array $termIds, bool $exclude, int $perPage, bool $groupByYear, string $legacy = ''): void {
  if (View::load($id)) {
    return;
  }
  $fields = [
    // First, so that {{ field_media_document_url }} is available as a token to
    // the title below it: Views only exposes tokens for earlier fields.
    'field_media_document_url' => doc_field('field_media_document_url', 'media__field_media_document', 'field_media_document', 'URL', [
      'id' => 'field_media_document_url',
      'type' => 'file_url_plain',
      'exclude' => TRUE,
    ]),
    'name' => doc_field('name', 'media_field_data', 'name', 'Document', [
      'entity_type' => 'media',
      'entity_field' => 'name',
      'settings' => ['link_to_entity' => FALSE],
      // The title is the link: one click from the list to the PDF itself,
      // which the browser opens in its own viewer.
      'alter' => [
        'make_link' => TRUE,
        'path' => '{{ field_media_document_url }}',
        'target' => '_blank',
        'rel' => 'noopener',
        'absolute' => FALSE,
      ],
    ]),
    'field_media_document' => doc_field('field_media_document', 'media__field_media_document', 'field_media_document', 'File', [
      'type' => 'file_default',
      'settings' => ['use_description_as_link_text' => FALSE],
    ]),
    'field_doc_date' => doc_field('field_doc_date', 'media__field_doc_date', 'field_doc_date', 'Date', [
      'type' => 'datetime_default',
      'settings' => ['timezone_override' => '', 'format_type' => 'flmsp_doc_date'],
      'empty' => '-',
    ]),
    'field_doc_category' => doc_field('field_doc_category', 'media__field_doc_category', 'field_doc_category', 'Category', [
      'type' => 'entity_reference_label',
      'settings' => ['link' => FALSE],
      'exclude' => $groupByYear,
    ]),
  ];

  if ($groupByYear) {
    // Grouping needs a field of its own: the year, rendered alone and hidden.
    // No label and no wrapper classes: the grouping key is this field's
    // rendered output, and datetime_default emits <time datetime="2026-07-01">
    // whose attribute is unique per row. Stripped below, it is just "2026".
    $fields['field_doc_date_1'] = doc_field('field_doc_date_1', 'media__field_doc_date', 'field_doc_date', '', [
      'type' => 'datetime_default',
      'settings' => ['timezone_override' => '', 'format_type' => 'flmsp_doc_year'],
      'exclude' => TRUE,
      'element_default_classes' => FALSE,
      'empty' => 'Undated',
    ]);
  }

  $filters = [
    'status' => [
      'id' => 'status',
      'table' => 'media_field_data',
      'field' => 'status',
      'entity_type' => 'media',
      'entity_field' => 'status',
      'plugin_id' => 'boolean',
      'value' => '1',
      'group' => 1,
    ],
    'bundle' => [
      'id' => 'bundle',
      'table' => 'media_field_data',
      'field' => 'bundle',
      'entity_type' => 'media',
      'entity_field' => 'bundle',
      'plugin_id' => 'bundle',
      'value' => ['document' => 'document'],
      'group' => 1,
    ],
    'field_doc_category_target_id' => [
      'id' => 'field_doc_category_target_id',
      'table' => 'media__field_doc_category',
      'field' => 'field_doc_category_target_id',
      'plugin_id' => 'taxonomy_index_tid',
      'operator' => $exclude ? 'not' : 'or',
      'value' => array_combine($termIds, $termIds),
      'group' => 1,
      'vid' => 'document_category',
      'type' => 'select',
    ],
    'name' => [
      'id' => 'name',
      'table' => 'media_field_data',
      'field' => 'name',
      'entity_type' => 'media',
      'entity_field' => 'name',
      'plugin_id' => 'string',
      'operator' => 'contains',
      'value' => '',
      'group' => 1,
      'exposed' => TRUE,
      'expose' => [
        'operator_id' => 'name_op',
        'label' => 'Search',
        'description' => 'Search by title.',
        'use_operator' => FALSE,
        'operator' => 'name_op',
        'identifier' => 'search',
        'required' => FALSE,
        'remember' => FALSE,
        'multiple' => FALSE,
      ],
    ],
  ];

  // The library page also gets a category dropdown; the minutes page does not,
  // since it is one category by definition.
  if (!$groupByYear) {
    $filters['field_doc_category_target_id_1'] = [
      'id' => 'field_doc_category_target_id_1',
      'table' => 'media__field_doc_category',
      'field' => 'field_doc_category_target_id',
      'plugin_id' => 'taxonomy_index_tid',
      'operator' => 'or',
      'value' => [],
      'group' => 1,
      'vid' => 'document_category',
      'type' => 'select',
      'limit' => TRUE,
      'exposed' => TRUE,
      'expose' => [
        'operator_id' => 'field_doc_category_target_id_1_op',
        'label' => 'Category',
        'use_operator' => FALSE,
        'operator' => 'field_doc_category_target_id_1_op',
        'identifier' => 'category',
        'required' => FALSE,
        'remember' => FALSE,
        'multiple' => FALSE,
        'reduce' => FALSE,
      ],
    ];
  }

  $sorts = $groupByYear
    ? [
      'field_doc_date_value' => [
        'id' => 'field_doc_date_value',
        'table' => 'media__field_doc_date',
        'field' => 'field_doc_date_value',
        'plugin_id' => 'datetime',
        'order' => 'DESC',
        'granularity' => 'second',
      ],
    ]
    : [
      'name' => [
        'id' => 'name',
        'table' => 'media_field_data',
        'field' => 'name',
        'entity_type' => 'media',
        'entity_field' => 'name',
        'plugin_id' => 'standard',
        'order' => 'ASC',
      ],
    ];

  $columns = $groupByYear
    ? ['field_doc_date', 'name', 'field_media_document']
    : ['name', 'field_doc_category', 'field_doc_date', 'field_media_document'];

  $info = [];
  foreach ($columns as $c) {
    $info[$c] = [
      'sortable' => in_array($c, ['name', 'field_doc_date'], TRUE),
      'default_sort_order' => $c === 'field_doc_date' ? 'desc' : 'asc',
      'align' => '',
      'separator' => '',
      'empty_column' => FALSE,
      'responsive' => $c === 'field_doc_category' ? 'priority-low' : '',
    ];
  }

  View::create([
    'id' => $id,
    'label' => $label,
    'module' => 'views',
    'description' => $label . '.',
    'base_table' => 'media_field_data',
    'base_field' => 'mid',
    'display' => [
      'default' => [
        'id' => 'default',
        'display_title' => 'Default',
        'display_plugin' => 'default',
        'position' => 0,
        'display_options' => [
          'title' => $label,
          'fields' => $fields,
          'filters' => $filters,
          'sorts' => $sorts,
          'pager' => [
            'type' => 'full',
            'options' => [
              'offset' => 0,
              'items_per_page' => $perPage,
              'quantity' => 9,
              'tags' => [
                'next' => 'Next',
                'previous' => 'Previous',
                'first' => 'First',
                'last' => 'Last',
              ],
            ],
          ],
          'exposed_form' => [
            'type' => 'basic',
            'options' => [
              'submit_button' => 'Filter',
              'reset_button' => TRUE,
              'reset_button_label' => 'Clear',
              'expose_sort_order' => TRUE,
            ],
          ],
          'access' => ['type' => 'perm', 'options' => ['perm' => 'access content']],
          'cache' => ['type' => 'tag', 'options' => []],
          'query' => ['type' => 'views_query', 'options' => []],
          'style' => [
            'type' => 'table',
            'options' => [
              'grouping' => $groupByYear
                ? [['field' => 'field_doc_date_1', 'rendered' => TRUE, 'rendered_strip' => TRUE]]
                : [],
              'columns' => array_combine($columns, $columns),
              'default' => $groupByYear ? 'field_doc_date' : 'name',
              'info' => $info,
              'order' => $groupByYear ? 'desc' : 'asc',
              'sticky' => TRUE,
              // No summary: Views renders it as a stray disclosure line under
              // the table, and the page already carries this heading.
              'summary' => '',
              'empty_table' => TRUE,
            ],
          ],
          'row' => ['type' => 'fields'],
          'empty' => [
            'area_text_custom' => [
              'id' => 'area_text_custom',
              'table' => 'views',
              'field' => 'area_text_custom',
              'plugin_id' => 'text_custom',
              'empty' => TRUE,
              'content' => 'Nothing matches that search.',
            ],
          ],
          'css_class' => 'doc-library',
        ],
      ],
      'page_1' => [
        'id' => 'page_1',
        'display_title' => 'Page',
        'display_plugin' => 'page',
        'position' => 1,
        'display_options' => ['path' => ltrim($path, '/'), 'display_extenders' => []],
      ],
      // Keeps the old Joomla URL alive; a view path is a route, so it cannot
      // be reached through a path alias.
      'page_legacy' => [
        'id' => 'page_legacy',
        'display_title' => 'Page (old URL)',
        'display_plugin' => 'page',
        'position' => 3,
        'display_options' => ['path' => ltrim($legacy, '/'), 'display_extenders' => []],
      ],
      'block_1' => [
        'id' => 'block_1',
        'display_title' => 'Block',
        'display_plugin' => 'block',
        'position' => 2,
        'display_options' => [
          'block_description' => $label . ' table',
          'display_extenders' => [],
        ],
      ],
    ],
  ])->save();
}

$minuteIds = array_map(fn($n) => $terms[$n]->id(), MINUTES);
media_view('documents', 'Documents & Forms', '/documents', $minuteIds, TRUE, 100, FALSE, '/volunteers/documents-forms');
media_view('meeting_minutes', 'Meeting Minutes', '/meeting-minutes', $minuteIds, FALSE, 50, TRUE, '/volunteers/meetings');
$say('media views: documents, meeting_minutes');

\Drupal::service('router.builder')->rebuild();
$say('done');
