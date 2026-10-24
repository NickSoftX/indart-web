<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\media\Entity\MediaType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\taxonomy\Entity\Vocabulary;

final class IndartPhase7CustomFurnitureModel {

  public function run(): void {
    $this->ensureTaxonomy();
    $this->ensureMediaTypes();
    $this->ensureParagraphTypes();
    $this->ensureFields();
    $this->ensureDisplays();
    $this->ensureTranslation();
    $this->ensurePageFieldBundles();
    $this->ensureFaqFields();
  }

  private function ensureTaxonomy(): void {
    $vocabulary = Vocabulary::load('faq_category');
    if ($vocabulary) {
      return;
    }
    Vocabulary::create([
      'vid' => 'faq_category',
      'name' => 'FAQ category',
      'hierarchy' => 0,
      'weight' => 0,
    ])->save();
  }

  private function ensureMediaTypes(): void {
    $video = MediaType::load('video');
    if (!$video) {
      MediaType::create([
        'id' => 'video',
        'label' => 'Video',
        'description' => 'Local video file.',
        'source' => 'video_file',
        'new_revision' => FALSE,
      ])->save();
    }
  }

  private function ensureParagraphTypes(): void {
    $types = [
      'hero_banner' => 'Hero banner',
      'stat_item' => 'Stat item',
      'text_block' => 'Text block',
      'accordion_gallery' => 'Accordion gallery',
      'accordion_gallery_item' => 'Accordion gallery item',
      'accordion_steps' => 'Accordion steps',
      'accordion_step_item' => 'Accordion step item',
      'video' => 'Video section',
      'image_text' => 'Image + text',
      'image_grid' => 'Image grid',
      'cta_buttons' => 'CTA buttons',
      'cta_button_item' => 'CTA button item',
      'logo_grid' => 'Logo grid',
      'logo_item' => 'Logo item',
      'brand_list' => 'Brand list',
      'video_grid' => 'Video grid',
      'webform_block' => 'Webform block',
      'faq_tabs' => 'FAQ tabs',
      'cta_banner' => 'CTA banner',
    ];

    foreach ($types as $id => $label) {
      if (ParagraphsType::load($id)) {
        continue;
      }
      ParagraphsType::create([
        'id' => $id,
        'label' => $label,
      ])->save();
    }
  }

  private function ensureFields(): void {
    // Shared helper fields.
    $this->ensureField('paragraph', 'hero_banner', 'field_title', 'string', [], [], 'Title');
    $this->ensureField('paragraph', 'hero_banner', 'field_subtitle', 'string', [], [], 'Subtitle');
    $this->ensureField('paragraph', 'hero_banner', 'field_media', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Image', 1, FALSE, FALSE);
    $this->ensureField('paragraph', 'hero_banner', 'field_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['stat_item' => 'stat_item']],
    ], 'Stats', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'hero_banner', 'field_overlay', 'list_string', [
      'allowed_values' => [
        'none' => 'Fără overlay',
        'light' => 'Întunecare ușoară',
        'medium' => 'Întunecare medie',
        'strong' => 'Întunecare puternică',
        'gradient' => 'Gradient (jos → sus)',
      ],
    ], [], 'Overlay', 1, TRUE, FALSE);
    $overlayField = FieldConfig::loadByName('paragraph', 'hero_banner', 'field_overlay');
    if ($overlayField) {
      $overlayField->setDescription('Întunecă imaginea ca textul alb să fie lizibil.');
      $overlayField->setDefaultValue([['value' => 'none']]);
      $overlayField->setRequired(TRUE);
      $overlayField->save();
    }

    $this->ensureField('paragraph', 'stat_item', 'field_number', 'string', [], [], 'Number');
    $this->ensureField('paragraph', 'stat_item', 'field_label', 'string', [], [], 'Label');

    $this->ensureField('paragraph', 'text_block', 'field_title', 'string', [], [], 'Title');
    $this->ensureField('paragraph', 'text_block', 'field_lead', 'text_long', [], [], 'Lead text');

    $this->ensureField('paragraph', 'accordion_gallery', 'field_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['accordion_gallery_item' => 'accordion_gallery_item']],
    ], 'Items', -1, FALSE, FALSE);

    $this->ensureField('paragraph', 'accordion_gallery_item', 'field_title', 'string', [], [], 'Title');
    $this->ensureField('paragraph', 'accordion_gallery_item', 'field_text', 'text_long', [], [], 'Text');
    $this->ensureField('paragraph', 'accordion_gallery_item', 'field_gallery', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Gallery images', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'accordion_gallery_item', 'field_link', 'link', [], [], 'Link');

    $this->ensureField('paragraph', 'accordion_steps', 'field_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['accordion_step_item' => 'accordion_step_item']],
    ], 'Items', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'accordion_step_item', 'field_title', 'string', [], [], 'Title');
    $this->ensureField('paragraph', 'accordion_step_item', 'field_text', 'text_long', [], [], 'Text');

    $this->ensureField('paragraph', 'video', 'field_video_media', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['video' => 'video']],
    ], 'Video media', 1, FALSE, FALSE);

    $this->ensureField('paragraph', 'image_text', 'field_image', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Image', 1, FALSE, FALSE);
    $this->ensureField('paragraph', 'image_text', 'field_text', 'text_long', [], [], 'Paragraphs', -1);

    $this->ensureField('paragraph', 'image_grid', 'field_images', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Images', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'image_grid', 'field_title', 'string', [], [], 'Aria label');
    $this->ensureField('paragraph', 'image_grid', 'field_lightbox_group', 'string', [], [], 'Lightbox group');
    $this->ensureField('paragraph', 'image_grid', 'field_mobile_limit', 'integer', [], [], 'Mobile limit', 1, FALSE, FALSE);

    $this->ensureField('paragraph', 'cta_buttons', 'field_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['cta_button_item' => 'cta_button_item']],
    ], 'Buttons', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'cta_button_item', 'field_label', 'string', [], [], 'Label');
    $this->ensureField('paragraph', 'cta_button_item', 'field_link', 'link', [], [], 'Link');
    $this->ensureField('paragraph', 'cta_button_item', 'field_button_style', 'list_string', [
      'allowed_values' => [
        'dark' => 'dark',
        'light' => 'light',
      ],
    ], [], 'Button style');
    $this->ensureField('paragraph', 'cta_button_item', 'field_action', 'list_string', [
      'allowed_values' => [
        'link' => 'Link',
        'dialog' => 'Dialog consultanță',
      ],
    ], [], 'Action', 1, FALSE, FALSE);

    $this->ensureField('paragraph', 'logo_grid', 'field_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => ['logo_item' => 'logo_item']],
    ], 'Logo items', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'logo_item', 'field_media', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ], 'Logo image', 1, FALSE, FALSE);
    $this->ensureField('paragraph', 'logo_item', 'field_name', 'string', [], [], 'Fallback name');

    $this->ensureField('paragraph', 'brand_list', 'field_brand_names', 'string', [], [], 'Brand names', -1);

    $this->ensureField('paragraph', 'video_grid', 'field_videos', 'entity_reference', [
      'target_type' => 'media',
    ], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['video' => 'video']],
    ], 'Videos', -1, FALSE, FALSE);

    $this->ensureField('paragraph', 'webform_block', 'field_webform', 'entity_reference', [
      'target_type' => 'webform',
    ], [
      'handler' => 'default:webform',
      'handler_settings' => [],
    ], 'Webform', 1, FALSE, FALSE);
    $this->ensureField('paragraph', 'webform_block', 'field_title', 'string', [], [], 'Title');
    $this->ensureField('paragraph', 'webform_block', 'field_lead', 'text_long', [], [], 'Lead text');

    $this->ensureField('paragraph', 'faq_tabs', 'field_categories', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['faq_category' => 'faq_category']],
    ], 'FAQ categories', -1, FALSE, FALSE);
    $this->ensureField('paragraph', 'faq_tabs', 'field_limit', 'integer', [], [], 'Limit per tab', 1, FALSE, FALSE);

    $this->ensureField('paragraph', 'cta_banner', 'field_title', 'string_long', [], [], 'Heading');
    $this->ensureField('paragraph', 'cta_banner', 'field_link', 'link', [], [], 'Button link');
    $this->ensureField('paragraph', 'cta_banner', 'field_action', 'list_string', [
      'allowed_values' => [
        'link' => 'Link',
        'dialog' => 'Dialog consultanță',
      ],
    ], [], 'Action', 1, FALSE, FALSE);

    // Extend existing section_heading.
    $this->ensureField('paragraph', 'section_heading', 'field_intro_variant', 'list_string', [
      'allowed_values' => [
        'default' => 'Default',
        'lead_20' => 'Lead 20px',
      ],
    ], [], 'Intro style variant', 1, FALSE, FALSE);
    $this->ensureField('paragraph', 'section_heading', 'field_section_class', 'string', [], [], 'Wrapper class', 1, FALSE, FALSE);
  }

  private function ensureDisplays(): void {
    $paragraphBundles = [
      'hero_banner',
      'stat_item',
      'text_block',
      'accordion_gallery',
      'accordion_gallery_item',
      'accordion_steps',
      'accordion_step_item',
      'video',
      'image_text',
      'image_grid',
      'cta_buttons',
      'cta_button_item',
      'logo_grid',
      'logo_item',
      'brand_list',
      'video_grid',
      'webform_block',
      'faq_tabs',
      'cta_banner',
      'section_heading',
    ];
    foreach ($paragraphBundles as $bundle) {
      $this->ensureFormDisplay('paragraph', $bundle, 'default');
      $this->ensureViewDisplay('paragraph', $bundle, 'default');
    }
  }

  private function ensureTranslation(): void {
    $paragraphBundles = [
      'hero_banner',
      'stat_item',
      'text_block',
      'accordion_gallery',
      'accordion_gallery_item',
      'accordion_steps',
      'accordion_step_item',
      'video',
      'image_text',
      'image_grid',
      'cta_buttons',
      'cta_button_item',
      'logo_grid',
      'logo_item',
      'brand_list',
      'video_grid',
      'webform_block',
      'faq_tabs',
      'cta_banner',
      'section_heading',
    ];
    foreach ($paragraphBundles as $bundle) {
      $this->enableTranslation('paragraph', $bundle);
    }
    $this->enableTranslation('taxonomy_term', 'faq_category');
  }

  private function ensurePageFieldBundles(): void {
    $field = FieldConfig::loadByName('node', 'page', 'field_components');
    if (!$field) {
      return;
    }

    $targetBundles = (array) ($field->getSetting('handler_settings')['target_bundles'] ?? []);
    $required = [
      'hero_banner',
      'text_block',
      'accordion_gallery',
      'accordion_steps',
      'video',
      'image_text',
      'image_grid',
      'cta_buttons',
      'logo_grid',
      'brand_list',
      'video_grid',
      'webform_block',
      'faq_tabs',
      'cta_banner',
      'section_heading',
    ];
    foreach ($required as $bundle) {
      $targetBundles[$bundle] = $bundle;
    }

    $handlerSettings = (array) $field->getSetting('handler_settings');
    $handlerSettings['target_bundles'] = $targetBundles;
    $field->setSetting('handler_settings', $handlerSettings);
    $field->set('translatable', FALSE);
    $field->save();
  }

  private function ensureFaqFields(): void {
    $this->ensureField('node', 'faq', 'field_faq_category', 'entity_reference', [
      'target_type' => 'taxonomy_term',
    ], [
      'handler' => 'default:taxonomy_term',
      'handler_settings' => ['target_bundles' => ['faq_category' => 'faq_category']],
    ], 'FAQ category', 1, FALSE, FALSE);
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
      if ((bool) $field->isTranslatable() !== $translatable) {
        $field->set('translatable', $translatable);
        $field->save();
      }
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
    if (EntityFormDisplay::load($id)) {
      return;
    }
    EntityFormDisplay::create([
      'targetEntityType' => $entityType,
      'bundle' => $bundle,
      'mode' => $mode,
      'status' => TRUE,
    ])->save();
  }

  private function ensureViewDisplay(string $entityType, string $bundle, string $mode): void {
    $id = "{$entityType}.{$bundle}.{$mode}";
    if (EntityViewDisplay::load($id)) {
      return;
    }
    EntityViewDisplay::create([
      'targetEntityType' => $entityType,
      'bundle' => $bundle,
      'mode' => $mode,
      'status' => TRUE,
    ])->save();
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

(new IndartPhase7CustomFurnitureModel())->run();
print "Phase 7 custom furniture model setup complete.\n";
