<?php

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\Entity\EntityViewMode;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;

/**
 * Phase 2.5: content model bootstrap.
 */
final class IndartContentModelSetup {

  public function run(): void {
    $this->ensureMediaTypes();
    $this->ensureTaxonomies();
    $this->ensureParagraphTypes();
    $this->ensureNodeTypes();
    $this->ensureReusableBlockTypes();
    $this->ensureFields();
    $this->ensureViewModes();
    $this->ensureDisplays();
    $this->ensureTranslationSettings();
  }

  private function ensureMediaTypes(): void {
    $types = [
      'image' => [
        'label' => 'Image',
        'source' => 'image',
      ],
      'remote_video' => [
        'label' => 'Remote video',
        'source' => 'oembed:video',
      ],
    ];

    foreach ($types as $id => $meta) {
      $type = MediaType::load($id);
      if (!$type) {
        MediaType::create([
          'id' => $id,
          'label' => $meta['label'],
          'source' => $meta['source'],
          'new_revision' => FALSE,
        ])->save();
      }
    }
  }

  private function ensureTaxonomies(): void {
    $vocabs = [
      'category' => ['name' => 'Category', 'hierarchy' => 1],
      'fabric_collection' => ['name' => 'Fabric collection', 'hierarchy' => 0],
      'faq_group' => ['name' => 'FAQ group', 'hierarchy' => 0],
    ];
    foreach ($vocabs as $vid => $meta) {
      $vocab = Vocabulary::load($vid);
      if (!$vocab) {
        Vocabulary::create([
          'vid' => $vid,
          'name' => $meta['name'],
          'hierarchy' => $meta['hierarchy'],
          'weight' => 0,
        ])->save();
      }
    }

    $this->seedTerms('category', [
      'Mobilier tapițat',
      'Dormitor',
      'Dulapuri',
      'Mobilier living',
      'Home office',
      'Mobilier comercial',
      'Bucătării',
      'Camera copiilor',
      'Hol de intrare',
    ]);
    $this->seedTerms('faq_group', [
      'Mobila la comandă',
      'Mobilă moale',
      'Soluții gata',
      'Bucătării la comandă',
    ]);
  }

  private function seedTerms(string $vocabulary, array $labels): void {
    $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $existing = [];
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', $vocabulary)
      ->execute();
    if ($ids) {
      /** @var \Drupal\taxonomy\TermInterface[] $terms */
      $terms = $storage->loadMultiple($ids);
      foreach ($terms as $term) {
        $existing[mb_strtolower($term->label())] = TRUE;
      }
    }

    foreach ($labels as $weight => $label) {
      if (isset($existing[mb_strtolower($label)])) {
        continue;
      }
      Term::create([
        'vid' => $vocabulary,
        'name' => $label,
        'weight' => $weight,
        'langcode' => 'ro',
      ])->save();
    }
  }

  private function ensureParagraphTypes(): void {
    $types = [
      'spec_row' => 'Spec row',
      'product_variant' => 'Product variant',
    ];
    foreach ($types as $id => $label) {
      $type = ParagraphsType::load($id);
      if (!$type) {
        ParagraphsType::create([
          'id' => $id,
          'label' => $label,
        ])->save();
      }
    }
  }

  private function ensureNodeTypes(): void {
    $types = [
      'product' => 'Product',
      'project' => 'Project',
      'faq' => 'FAQ',
      'showroom' => 'Showroom',
      'page' => 'Marketing page',
      'basic_page' => 'Basic page',
    ];

    foreach ($types as $type => $label) {
      $entity = NodeType::load($type);
      if (!$entity) {
        NodeType::create([
          'type' => $type,
          'name' => $label,
          'new_revision' => FALSE,
        ])->save();
      }
      else {
        $entity->set('name', $label);
        $entity->save();
      }
    }
  }

  private function ensureReusableBlockTypes(): void {
    $types = [
      'info_tabs' => 'Info tabs',
      'cta_banner' => 'CTA banner',
      'brand_logos' => 'Brand logos',
      'stats_counters' => 'Stats counters',
    ];
    foreach ($types as $id => $label) {
      $type = BlockContentType::load($id);
      if (!$type) {
        BlockContentType::create([
          'id' => $id,
          'label' => $label,
          'revision' => FALSE,
        ])->save();
      }
    }
  }

  private function ensureFields(): void {
    // Taxonomy: category.
    $this->ensureField('taxonomy_term', 'category', 'field_card_image', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Card image');
    $this->ensureField('taxonomy_term', 'category', 'field_card_subtitle', 'string_long', [], [], 'Card subtitle');
    $this->ensureField('taxonomy_term', 'category', 'field_card_tagline', 'string', [], [], 'Card tagline');
    $this->ensureField('taxonomy_term', 'category', 'field_intro', 'text_long', [], [], 'Intro');
    $this->ensureField('taxonomy_term', 'category', 'field_show_on_home', 'boolean', [], [], 'Show on home');

    // Taxonomy: fabric_collection.
    $this->ensureField('taxonomy_term', 'fabric_collection', 'field_martindale', 'integer', [], [], 'Martindale');
    $this->ensureField('taxonomy_term', 'fabric_collection', 'field_fabric_type', 'list_string', [
      'allowed_values' => [
        'velur' => 'velur',
        'jacquard' => 'jacquard',
        'boucle' => 'boucle',
        'chenille' => 'chenille',
      ],
    ], [], 'Fabric type');
    $this->ensureField('taxonomy_term', 'fabric_collection', 'field_properties', 'string', [], [], 'Properties', -1);
    $this->ensureField('taxonomy_term', 'fabric_collection', 'field_colors_count', 'integer', [], [], 'Colors count');
    $this->ensureField('taxonomy_term', 'fabric_collection', 'field_swatches', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Swatches', -1);

    // Product.
    $this->ensureField('node', 'product', 'field_category', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['category' => 'category']],
    ], 'Category');
    $this->ensureField('node', 'product', 'field_kicker', 'string', [], [], 'Kicker');
    $this->ensureField('node', 'product', 'field_intro', 'text_long', [], [], 'Intro');
    $this->ensureField('node', 'product', 'field_gallery', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Gallery', -1);
    $this->ensureField('node', 'product', 'field_specs', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['spec_row' => 'spec_row']],
    ], 'Specs', -1);
    $this->ensureField('node', 'product', 'field_fabric_collections', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['fabric_collection' => 'fabric_collection']],
    ], 'Fabric collections', -1);
    $this->ensureField('node', 'product', 'field_interior_gallery', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Interior gallery', -1);
    $this->ensureField('node', 'product', 'field_video', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['remote_video' => 'remote_video']],
    ], 'Video');
    $this->ensureField('node', 'product', 'field_variants', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['product_variant' => 'product_variant']],
    ], 'Variants', -1);
    $this->ensureField('node', 'product', 'field_price_note', 'string_long', [], [], 'Price note');
    $this->ensureField('node', 'product', 'field_projects', 'entity_reference', [
      'target_type' => 'node',
    ], [
      'handler' => 'default:node',
      'handler_settings' => ['target_bundles' => ['project' => 'project']],
    ], 'Projects', -1);

    // Project.
    $this->ensureField('node', 'project', 'field_category', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['category' => 'category']],
    ], 'Category');
    $this->ensureField('node', 'project', 'field_images', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Images', -1);
    $this->ensureField('node', 'project', 'field_video', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['remote_video' => 'remote_video']],
    ], 'Video');
    $this->ensureField('node', 'project', 'field_description', 'text_long', [], [], 'Description');

    // FAQ.
    $this->ensureField('node', 'faq', 'field_answer', 'text_long', [], [], 'Answer');
    $this->ensureField('node', 'faq', 'field_faq_group', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['faq_group' => 'faq_group']],
    ], 'FAQ group');
    $this->ensureField('node', 'faq', 'field_weight', 'integer', [], [], 'Weight');

    // Showroom.
    $this->ensureField('node', 'showroom', 'field_address', 'string_long', [], [], 'Address');
    $this->ensureField('node', 'showroom', 'field_geo', 'link', [], [], 'Geo / map link');
    $this->ensureField('node', 'showroom', 'field_phones', 'telephone', [], [], 'Phones', -1);
    $this->ensureField('node', 'showroom', 'field_emails', 'email', [], [], 'Emails', -1);
    $this->ensureField('node', 'showroom', 'field_hours', 'office_hours', [], [], 'Office hours');
    $this->ensureField('node', 'showroom', 'field_weight', 'integer', [], [], 'Weight');

    // Basic page body.
    $this->ensureFieldStorage('node', 'body', 'text_with_summary', []);
    $this->ensureFieldInstance('node', 'basic_page', 'body', 'Body', [], TRUE, TRUE);

    // Paragraph: spec_row.
    $this->ensureField('paragraph', 'spec_row', 'field_label', 'string', [], [], 'Label');
    $this->ensureField('paragraph', 'spec_row', 'field_value', 'string_long', [], [], 'Value');

    // Paragraph: product_variant.
    $this->ensureField('paragraph', 'product_variant', 'field_name', 'string', [], [], 'Name');
    $this->ensureField('paragraph', 'product_variant', 'field_dimensions', 'string', [], [], 'Dimensions');
    $this->ensureField('paragraph', 'product_variant', 'field_price', 'decimal', [
      'precision' => 12,
      'scale' => 2,
    ], [], 'Price');
    $this->ensureField('paragraph', 'product_variant', 'field_old_price', 'decimal', [
      'precision' => 12,
      'scale' => 2,
    ], [], 'Old price');
    $this->ensureField('paragraph', 'product_variant', 'field_image', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Image');
    $this->ensureField('paragraph', 'product_variant', 'field_erp_item_code', 'string', [], [], 'ERP item code');

    // Reusable block types.
    $this->ensureField('block_content', 'info_tabs', 'field_payment', 'text_long', [], [], 'Payment tab');
    $this->ensureField('block_content', 'info_tabs', 'field_delivery', 'text_long', [], [], 'Delivery tab');
    $this->ensureField('block_content', 'info_tabs', 'field_assembly', 'text_long', [], [], 'Assembly tab');
    $this->ensureField('block_content', 'cta_banner', 'field_text', 'text_long', [], [], 'Text');
    $this->ensureField('block_content', 'cta_banner', 'field_link', 'link', [], [], 'Link');
    $this->ensureField('block_content', 'cta_banner', 'field_image', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Image');
    $this->ensureField('block_content', 'brand_logos', 'field_logos', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Logos', -1);
    $this->ensureField('block_content', 'stats_counters', 'field_items', 'string_long', [], [], 'Items', -1);
  }

  private function ensureViewModes(): void {
    $viewModes = [
      ['id' => 'node.card', 'label' => 'Card', 'targetEntityType' => 'node'],
      ['id' => 'taxonomy_term.card', 'label' => 'Card', 'targetEntityType' => 'taxonomy_term'],
    ];
    foreach ($viewModes as $mode) {
      if (!EntityViewMode::load($mode['id'])) {
        EntityViewMode::create([
          'id' => $mode['id'],
          'label' => $mode['label'],
          'targetEntityType' => $mode['targetEntityType'],
          'status' => TRUE,
        ])->save();
      }
    }
  }

  private function ensureDisplays(): void {
    // Minimal displays so editors can use form/view modes immediately.
    $nodeBundles = ['product', 'project', 'faq', 'showroom', 'page', 'basic_page'];
    foreach ($nodeBundles as $bundle) {
      $this->ensureFormDisplay('node', $bundle, 'default');
      $this->ensureViewDisplay('node', $bundle, 'full');
      $this->ensureViewDisplay('node', $bundle, 'teaser');
      $this->ensureViewDisplay('node', $bundle, 'card');
    }
    foreach (['category', 'fabric_collection', 'faq_group'] as $bundle) {
      $this->ensureFormDisplay('taxonomy_term', $bundle, 'default');
      $this->ensureViewDisplay('taxonomy_term', $bundle, 'full');
      $this->ensureViewDisplay('taxonomy_term', $bundle, 'card');
    }
    foreach (['spec_row', 'product_variant'] as $bundle) {
      $this->ensureFormDisplay('paragraph', $bundle, 'default');
      $this->ensureViewDisplay('paragraph', $bundle, 'default');
    }
    foreach (['info_tabs', 'cta_banner', 'brand_logos', 'stats_counters'] as $bundle) {
      $this->ensureFormDisplay('block_content', $bundle, 'default');
      $this->ensureViewDisplay('block_content', $bundle, 'full');
    }
  }

  private function ensureTranslationSettings(): void {
    $this->enableTranslation('node', 'product');
    $this->enableTranslation('node', 'project');
    $this->enableTranslation('node', 'faq');
    $this->enableTranslation('node', 'showroom');
    $this->enableTranslation('node', 'page');
    $this->enableTranslation('node', 'basic_page');

    $this->enableTranslation('taxonomy_term', 'category');
    $this->enableTranslation('taxonomy_term', 'fabric_collection');
    $this->enableTranslation('taxonomy_term', 'faq_group');

    $this->enableTranslation('paragraph', 'spec_row');
    $this->enableTranslation('paragraph', 'product_variant');

    $this->enableTranslation('block_content', 'info_tabs');
    $this->enableTranslation('block_content', 'cta_banner');
    $this->enableTranslation('block_content', 'brand_logos');
    $this->enableTranslation('block_content', 'stats_counters');
  }

  private function ensureField(
    string $entityType,
    string $bundle,
    string $fieldName,
    string $storageType,
    array $storageSettings,
    array $instanceSettings,
    string $label,
    int $cardinality = 1,
    bool $required = FALSE,
    bool $translatable = TRUE,
  ): void {
    $this->ensureFieldStorage($entityType, $fieldName, $storageType, $storageSettings, $cardinality, $translatable);
    $this->ensureFieldInstance($entityType, $bundle, $fieldName, $label, $instanceSettings, $required, $translatable);
  }

  private function ensureFieldStorage(
    string $entityType,
    string $fieldName,
    string $type,
    array $settings = [],
    int $cardinality = 1,
    bool $translatable = TRUE,
  ): void {
    $storage = FieldStorageConfig::loadByName($entityType, $fieldName);
    if ($storage) {
      return;
    }

    FieldStorageConfig::create([
      'entity_type' => $entityType,
      'field_name' => $fieldName,
      'type' => $type,
      'settings' => $settings,
      'cardinality' => $cardinality,
      'translatable' => $translatable,
    ])->save();
  }

  private function ensureFieldInstance(
    string $entityType,
    string $bundle,
    string $fieldName,
    string $label,
    array $settings = [],
    bool $required = FALSE,
    bool $translatable = TRUE,
  ): void {
    $field = FieldConfig::loadByName($entityType, $bundle, $fieldName);
    if ($field) {
      return;
    }

    FieldConfig::create([
      'entity_type' => $entityType,
      'bundle' => $bundle,
      'field_name' => $fieldName,
      'label' => $label,
      'required' => $required,
      'settings' => $settings,
      'translatable' => $translatable,
    ])->save();
  }

  private function ensureFormDisplay(string $entityType, string $bundle, string $mode): void {
    $id = "{$entityType}.{$bundle}.{$mode}";
    if (!EntityFormDisplay::load($id)) {
      EntityFormDisplay::create([
        'targetEntityType' => $entityType,
        'bundle' => $bundle,
        'mode' => $mode,
        'status' => TRUE,
      ])->save();
    }
  }

  private function ensureViewDisplay(string $entityType, string $bundle, string $mode): void {
    $id = "{$entityType}.{$bundle}.{$mode}";
    if (!EntityViewDisplay::load($id)) {
      EntityViewDisplay::create([
        'targetEntityType' => $entityType,
        'bundle' => $bundle,
        'mode' => $mode,
        'status' => TRUE,
      ])->save();
    }
  }

  private function enableTranslation(string $entityType, string $bundle): void {
    $settings = ContentLanguageSettings::loadByEntityTypeBundle($entityType, $bundle);
    if (!$settings) {
      $settings = ContentLanguageSettings::create([
        'target_entity_type_id' => $entityType,
        'target_bundle' => $bundle,
        'default_langcode' => 'site_default',
        'language_alterable' => TRUE,
      ]);
    }
    $settings->setDefaultLangcode('site_default');
    $settings->setLanguageAlterable(TRUE);
    $settings->setThirdPartySetting('content_translation', 'enabled', TRUE);
    $settings->save();
  }

}

(new IndartContentModelSetup())->run();
print "Phase 2.5 content model setup complete.\n";
