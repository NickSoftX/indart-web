<?php

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContentType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Phase 3: homepage content model for repeatable sections.
 */
final class Phase3HomeModelSetup {

  public function run(): void {
    $this->ensureParagraphTypes();
    $this->ensureBlockTypes();
    $this->ensureParagraphFieldStorages();
    $this->ensureBlockFieldStorages();
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
    $this->ensureParagraphFieldConfigs();
    $this->ensureBlockFieldConfigs();
    $this->ensureTranslationSettings();
  }

  private function ensureParagraphTypes(): void {
    $this->ensureParagraphType('slide', 'Slide');
    $this->ensureParagraphType('icon_item', 'Icon item');
  }

  private function ensureBlockTypes(): void {
    $this->ensureBlockType('hero_slider', 'Hero slider');
    $this->ensureBlockType('icon_grid', 'Icon grid');
  }

  private function ensureParagraphFieldStorages(): void {
    $this->ensureFieldStorage('paragraph', 'field_slide_title', 'string', [
      'max_length' => 255,
    ], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_slide_text', 'text_long', [], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_slide_link', 'link', [], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_slide_theme', 'list_string', [
      'allowed_values' => [
        'light' => 'Light',
        'dark' => 'Dark',
      ],
    ], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_slide_image', 'entity_reference', [
      'target_type' => 'media',
    ], TRUE);

    $this->ensureFieldStorage('paragraph', 'field_icon_title', 'string', [
      'max_length' => 255,
    ], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_icon_text', 'text_long', [], TRUE);
    $this->ensureFieldStorage('paragraph', 'field_icon_media', 'entity_reference', [
      'target_type' => 'media',
    ], TRUE);
  }

  private function ensureParagraphFieldConfigs(): void {
    $this->ensureField('paragraph', 'slide', 'field_slide_title', 'Slide title', TRUE);
    $this->ensureField('paragraph', 'slide', 'field_slide_text', 'Slide text', TRUE);
    $this->ensureField('paragraph', 'slide', 'field_slide_link', 'Slide link', TRUE);
    $this->ensureField('paragraph', 'slide', 'field_slide_theme', 'Slide theme', TRUE);
    $this->ensureField('paragraph', 'slide', 'field_slide_image', 'Slide image', TRUE, [
      'handler' => 'default:media',
      'handler_settings' => [
        'target_bundles' => ['image' => 'image'],
        'sort' => ['field' => '_none'],
      ],
    ]);

    $this->ensureField('paragraph', 'icon_item', 'field_icon_title', 'Icon title', TRUE);
    $this->ensureField('paragraph', 'icon_item', 'field_icon_text', 'Icon text', TRUE);
    $this->ensureField('paragraph', 'icon_item', 'field_icon_media', 'Icon image', TRUE, [
      'handler' => 'default:media',
      'handler_settings' => [
        'target_bundles' => ['image' => 'image'],
        'sort' => ['field' => '_none'],
      ],
    ]);
  }

  private function ensureBlockFieldStorages(): void {
    $this->ensureFieldStorage('block_content', 'field_slides', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], TRUE, -1);

    $this->ensureFieldStorage('block_content', 'field_icon_variant', 'list_string', [
      'allowed_values' => [
        'usp_row' => 'USP row',
        'why_us_grid' => 'Why us grid',
      ],
    ], TRUE);
    $this->ensureFieldStorage('block_content', 'field_icon_heading', 'string', [
      'max_length' => 255,
    ], TRUE);
    $this->ensureFieldStorage('block_content', 'field_icon_intro', 'text_long', [], TRUE);

    $this->ensureFieldStorage('block_content', 'field_icon_items', 'entity_reference_revisions', [
      'target_type' => 'paragraph',
    ], TRUE, -1);
  }

  private function ensureBlockFieldConfigs(): void {
    $this->ensureField('block_content', 'hero_slider', 'field_slides', 'Slides', TRUE, [
      'handler' => 'default:paragraph',
      'handler_settings' => [
        'target_bundles' => ['slide' => 'slide'],
        'sort' => ['field' => '_none'],
      ],
    ]);

    $this->ensureField('block_content', 'icon_grid', 'field_icon_variant', 'Variant', TRUE);
    $this->ensureField('block_content', 'icon_grid', 'field_icon_heading', 'Heading', TRUE);
    $this->ensureField('block_content', 'icon_grid', 'field_icon_intro', 'Intro text', TRUE);
    $this->ensureField('block_content', 'icon_grid', 'field_icon_items', 'Items', TRUE, [
      'handler' => 'default:paragraph',
      'handler_settings' => [
        'target_bundles' => ['icon_item' => 'icon_item'],
        'sort' => ['field' => '_none'],
      ],
    ]);
  }

  private function ensureTranslationSettings(): void {
    $this->ensureLanguageSettings('paragraph', 'slide');
    $this->ensureLanguageSettings('paragraph', 'icon_item');
    $this->ensureLanguageSettings('block_content', 'hero_slider');
    $this->ensureLanguageSettings('block_content', 'icon_grid');
  }

  private function ensureParagraphType(string $id, string $label): void {
    $type = ParagraphsType::load($id) ?? ParagraphsType::create([
      'id' => $id,
    ]);
    $type->set('label', $label);
    $type->save();
  }

  private function ensureBlockType(string $id, string $label): void {
    $type = BlockContentType::load($id) ?? BlockContentType::create([
      'id' => $id,
    ]);
    $type->set('label', $label);
    $type->set('revision', FALSE);
    $type->save();
  }

  private function ensureFieldStorage(
    string $entityType,
    string $fieldName,
    string $type,
    array $settings,
    bool $translatable,
    int $cardinality = 1,
  ): void {
    $storage = FieldStorageConfig::loadByName($entityType, $fieldName);
    if (!$storage) {
      $storage = FieldStorageConfig::create([
        'entity_type' => $entityType,
        'field_name' => $fieldName,
        'type' => $type,
        'settings' => $settings,
        'translatable' => $translatable,
        'cardinality' => $cardinality,
      ]);
    }
    else {
      $storage->set('type', $type);
      $storage->set('settings', $settings);
      $storage->set('translatable', $translatable);
      $storage->set('cardinality', $cardinality);
    }
    $storage->save();
  }

  private function ensureField(
    string $entityType,
    string $bundle,
    string $fieldName,
    string $label,
    bool $translatable,
    array $settings = [],
  ): void {
    $field = FieldConfig::loadByName($entityType, $bundle, $fieldName);
    if (!$field) {
      $field = FieldConfig::create([
        'entity_type' => $entityType,
        'bundle' => $bundle,
        'field_name' => $fieldName,
      ]);
    }
    $field->set('label', $label);
    $field->set('translatable', $translatable);
    $field->set('settings', $settings);
    $field->save();
  }

  private function ensureLanguageSettings(string $entityType, string $bundle): void {
    $settings = ContentLanguageSettings::loadByEntityTypeBundle($entityType, $bundle)
      ?? ContentLanguageSettings::create([
        'target_entity_type_id' => $entityType,
        'target_bundle' => $bundle,
      ]);

    $settings->setDefaultLangcode('site_default');
    $settings->setLanguageAlterable(TRUE);
    $settings->setThirdPartySetting('content_translation', 'enabled', TRUE);
    $settings->save();
  }

}

(new Phase3HomeModelSetup())->run();
print "Phase 3 home content model setup complete.\n";
