<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\taxonomy\Entity\Term;

/**
 * Migration helper: fabric_collection swatches media -> fabric_swatch paragraphs.
 */
final class FabricSwatchParagraphMigration {

  public function run(): void {
    $this->ensureFabricSwatchParagraphModel();
    $this->ensureProjectCaptionFields();
    $this->migrateFieldSwatchesStorage();
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
    print "Fabric swatch paragraph model ready.\n";
  }

  private function ensureFabricSwatchParagraphModel(): void {
    if (!ParagraphsType::load('fabric_swatch')) {
      ParagraphsType::create([
        'id' => 'fabric_swatch',
        'label' => 'Fabric swatch',
      ])->save();
    }

    if (!FieldStorageConfig::loadByName('paragraph', 'field_media')) {
      FieldStorageConfig::create([
        'field_name' => 'field_media',
        'entity_type' => 'paragraph',
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'media'],
        'cardinality' => 1,
        'translatable' => FALSE,
      ])->save();
    }
    $fieldMedia = FieldConfig::loadByName('paragraph', 'fabric_swatch', 'field_media');
    if (!$fieldMedia) {
      $fieldMedia = FieldConfig::create([
        'field_name' => 'field_media',
        'entity_type' => 'paragraph',
        'bundle' => 'fabric_swatch',
        'label' => 'Swatch image',
        'required' => TRUE,
        'translatable' => FALSE,
        'settings' => [
          'handler' => 'default:media',
          'handler_settings' => [
            'target_bundles' => ['image' => 'image'],
          ],
        ],
      ]);
      $fieldMedia->save();
    }

    $fieldName = FieldConfig::loadByName('paragraph', 'fabric_swatch', 'field_name');
    if (!$fieldName) {
      FieldConfig::create([
        'field_name' => 'field_name',
        'entity_type' => 'paragraph',
        'bundle' => 'fabric_swatch',
        'label' => 'Name',
        'required' => FALSE,
        'translatable' => TRUE,
      ])->save();
    }

    $formDisplay = EntityFormDisplay::load('paragraph.fabric_swatch.default');
    if (!$formDisplay) {
      $formDisplay = EntityFormDisplay::create([
        'targetEntityType' => 'paragraph',
        'bundle' => 'fabric_swatch',
        'mode' => 'default',
        'status' => TRUE,
      ]);
    }
    $formDisplay
      ->setComponent('field_media', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 0,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'match_limit' => 10,
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setComponent('field_name', [
        'type' => 'string_textfield',
        'weight' => 1,
        'settings' => [
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->save();

    $viewDisplay = EntityViewDisplay::load('paragraph.fabric_swatch.default');
    if (!$viewDisplay) {
      $viewDisplay = EntityViewDisplay::create([
        'targetEntityType' => 'paragraph',
        'bundle' => 'fabric_swatch',
        'mode' => 'default',
        'status' => TRUE,
      ]);
    }
    $viewDisplay
      ->setComponent('field_media', [
        'type' => 'entity_reference_entity_view',
        'label' => 'hidden',
        'weight' => 0,
        'settings' => [
          'view_mode' => 'default',
          'link' => FALSE,
        ],
      ])
      ->setComponent('field_name', [
        'type' => 'string',
        'label' => 'hidden',
        'weight' => 1,
        'settings' => ['link_to_entity' => FALSE],
      ])
      ->save();
  }

  private function ensureProjectCaptionFields(): void {
    if (!FieldStorageConfig::loadByName('media', 'field_proj_caption_title')) {
      FieldStorageConfig::create([
        'field_name' => 'field_proj_caption_title',
        'entity_type' => 'media',
        'type' => 'string',
        'cardinality' => 1,
        'translatable' => TRUE,
      ])->save();
    }
    if (!FieldConfig::loadByName('media', 'image', 'field_proj_caption_title')) {
      FieldConfig::create([
        'field_name' => 'field_proj_caption_title',
        'entity_type' => 'media',
        'bundle' => 'image',
        'label' => 'Project caption title',
        'required' => FALSE,
        'translatable' => TRUE,
      ])->save();
    }

    if (!FieldStorageConfig::loadByName('media', 'field_proj_caption_desc')) {
      FieldStorageConfig::create([
        'field_name' => 'field_proj_caption_desc',
        'entity_type' => 'media',
        'type' => 'string_long',
        'cardinality' => 1,
        'translatable' => TRUE,
      ])->save();
    }
    if (!FieldConfig::loadByName('media', 'image', 'field_proj_caption_desc')) {
      FieldConfig::create([
        'field_name' => 'field_proj_caption_desc',
        'entity_type' => 'media',
        'bundle' => 'image',
        'label' => 'Project caption description',
        'required' => FALSE,
        'translatable' => TRUE,
      ])->save();
    }

    $formDisplay = EntityFormDisplay::load('media.image.default');
    if ($formDisplay) {
      $formDisplay
        ->setComponent('field_proj_caption_title', [
          'type' => 'string_textfield',
          'weight' => 1,
          'settings' => ['size' => 60, 'placeholder' => ''],
        ])
        ->setComponent('field_proj_caption_desc', [
          'type' => 'string_textarea',
          'weight' => 2,
          'settings' => ['rows' => 3, 'placeholder' => ''],
        ])
        ->save();
    }
  }

  private function migrateFieldSwatchesStorage(): void {
    $storage = FieldStorageConfig::loadByName('taxonomy_term', 'field_swatches');
    $field = FieldConfig::loadByName('taxonomy_term', 'fabric_collection', 'field_swatches');

    if ($storage && $storage->getType() === 'entity_reference_revisions' && ($storage->getSetting('target_type') ?? '') === 'paragraph' && $field) {
      return;
    }

    $termStorage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $termIds = $termStorage->getQuery()
      ->condition('vid', 'fabric_collection')
      ->accessCheck(FALSE)
      ->execute();
    $terms = $termIds ? $termStorage->loadMultiple($termIds) : [];

    $legacyRefs = [];
    foreach ($terms as $term) {
      if (!$term instanceof Term || !$term->hasField('field_swatches') || $term->get('field_swatches')->isEmpty()) {
        continue;
      }
      $legacyRefs[(int) $term->id()] = array_map(static fn(array $item): int => (int) ($item['target_id'] ?? 0), $term->get('field_swatches')->getValue());
    }

    if ($field) {
      $field->delete();
    }
    if ($storage) {
      $storage->delete();
    }

    $storage = FieldStorageConfig::create([
      'field_name' => 'field_swatches',
      'entity_type' => 'taxonomy_term',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'module' => 'entity_reference_revisions',
      'cardinality' => -1,
      'translatable' => TRUE,
    ]);
    $storage->save();

    FieldConfig::create([
      'field_name' => 'field_swatches',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'fabric_collection',
      'label' => 'Swatches',
      'required' => FALSE,
      'translatable' => FALSE,
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => ['fabric_swatch' => 'fabric_swatch'],
          'target_bundles_drag_drop' => [
            'fabric_swatch' => ['enabled' => TRUE, 'weight' => 0],
          ],
        ],
      ],
    ])->save();

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

    foreach ($terms as $term) {
      if (!$term instanceof Term) {
        continue;
      }
      $legacy = $legacyRefs[(int) $term->id()] ?? [];
      $paragraphRefs = [];
      foreach ($legacy as $mediaId) {
        if ($mediaId <= 0) {
          continue;
        }
        $swatch = Paragraph::create([
          'type' => 'fabric_swatch',
          'langcode' => 'ro',
          'field_media' => ['target_id' => $mediaId],
          'field_name' => '',
        ]);
        $swatch->save();
        $ru = $swatch->addTranslation('ru', ['field_name' => '']);
        $ru->save();
        $paragraphRefs[] = [
          'target_id' => (int) $swatch->id(),
          'target_revision_id' => (int) $swatch->getRevisionId(),
        ];
      }
      $term->set('field_swatches', $paragraphRefs);
      $term->save();
      if ($term->hasTranslation('ru')) {
        $ruTerm = $term->getTranslation('ru');
        $ruTerm->set('field_swatches', $paragraphRefs);
        $ruTerm->save();
      }
    }
  }

}

(new FabricSwatchParagraphMigration())->run();
