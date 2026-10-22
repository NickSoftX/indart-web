<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Verifies product variant image reference is shared across translations.
 */
final class ProductVariantImageTranslationSyncTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'image',
    'field',
    'media',
    'language',
    'content_translation',
    'paragraphs',
    'entity_reference_revisions',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('system', ['sequences']);
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('configurable_language');
    $this->installConfig(['field', 'media', 'image', 'language', 'content_translation']);

    foreach (['ro', 'ru'] as $langcode) {
      if (!ConfigurableLanguage::load($langcode)) {
        ConfigurableLanguage::createFromLangcode($langcode)->save();
      }
    }
    $this->config('system.site')->set('default_langcode', 'ro')->save();
    \Drupal::languageManager()->reset();

    $this->ensureImageMediaBundle();
    $this->ensureProductVariantModel();
  }

  public function testVariantImageReferenceStaysSharedAcrossRuTranslation(): void {
    $mediaOne = $this->createImageMedia('public://variant-image-1.jpg', 'Variant 1', 'Вариант 1');
    $mediaTwo = $this->createImageMedia('public://variant-image-2.jpg', 'Variant 2', 'Вариант 2');

    $variant = Paragraph::create([
      'type' => 'product_variant',
      'langcode' => 'ro',
      'field_name' => [['value' => 'Venezia 1.4']],
      'field_image' => [['target_id' => $mediaOne->id()]],
    ]);
    $variant->save();

    $variant->addTranslation('ru', [
      'field_name' => [['value' => 'Venezia 1.4 RU']],
    ])->save();

    $variant = Paragraph::load($variant->id());
    self::assertNotNull($variant);
    self::assertSame((int) $mediaOne->id(), $this->resolvedVariantImageTargetId($variant, 'ru'));

    $variant->set('field_image', [['target_id' => $mediaTwo->id()]]);
    $variant->save();

    /** @var \Drupal\paragraphs\Entity\Paragraph|null $reloaded */
    $reloaded = Paragraph::load($variant->id());
    self::assertNotNull($reloaded);
    self::assertSame((int) $mediaTwo->id(), $this->resolvedVariantImageTargetId($reloaded, 'ru'));

    $field = FieldConfig::loadByName('paragraph', 'product_variant', 'field_image');
    self::assertNotNull($field);
    self::assertFalse((bool) $field->isTranslatable());
  }

  private function resolvedVariantImageTargetId(Paragraph $paragraph, string $langcode): int {
    $localized = \Drupal::service('entity.repository')->getTranslationFromContext($paragraph, $langcode);
    if ($localized->hasField('field_image') && !$localized->get('field_image')->isEmpty()) {
      return (int) ($localized->get('field_image')->target_id ?? 0);
    }
    $source = $paragraph->getUntranslated();
    if ($source->hasField('field_image') && !$source->get('field_image')->isEmpty()) {
      return (int) ($source->get('field_image')->target_id ?? 0);
    }
    return 0;
  }

  private function ensureImageMediaBundle(): void {
    $mediaType = MediaType::load('image');
    if (!$mediaType) {
      $mediaType = MediaType::create([
        'id' => 'image',
        'label' => 'Image',
        'source' => 'image',
        'source_configuration' => ['source_field' => 'field_media_image'],
      ]);
      $mediaType->save();
    }

    $storage = FieldStorageConfig::loadByName('media', 'field_media_image');
    if (!$storage) {
      FieldStorageConfig::create([
        'field_name' => 'field_media_image',
        'entity_type' => 'media',
        'type' => 'image',
        'settings' => ['target_type' => 'file'],
        'translatable' => TRUE,
        'cardinality' => 1,
      ])->save();
    }

    $field = FieldConfig::loadByName('media', 'image', 'field_media_image');
    if (!$field) {
      FieldConfig::create([
        'field_name' => 'field_media_image',
        'entity_type' => 'media',
        'bundle' => 'image',
        'label' => 'Image',
        'required' => TRUE,
        'translatable' => TRUE,
        'settings' => [
          'file_extensions' => 'png gif jpg jpeg webp',
          'alt_field' => TRUE,
          'alt_field_required' => TRUE,
        ],
      ])->save();
    }
  }

  private function ensureProductVariantModel(): void {
    if (!ParagraphsType::load('product_variant')) {
      ParagraphsType::create([
        'id' => 'product_variant',
        'label' => 'Product variant',
      ])->save();
    }

    $langSettings = ContentLanguageSettings::loadByEntityTypeBundle('paragraph', 'product_variant')
      ?: ContentLanguageSettings::create([
        'target_entity_type_id' => 'paragraph',
        'target_bundle' => 'product_variant',
      ]);
    $langSettings->setDefaultLangcode('site_default');
    $langSettings->setLanguageAlterable(TRUE);
    $langSettings->setThirdPartySetting('content_translation', 'enabled', TRUE);
    $langSettings->save();

    if (!FieldStorageConfig::loadByName('paragraph', 'field_name')) {
      FieldStorageConfig::create([
        'field_name' => 'field_name',
        'entity_type' => 'paragraph',
        'type' => 'string',
        'translatable' => TRUE,
        'cardinality' => 1,
      ])->save();
    }
    if (!FieldConfig::loadByName('paragraph', 'product_variant', 'field_name')) {
      FieldConfig::create([
        'field_name' => 'field_name',
        'entity_type' => 'paragraph',
        'bundle' => 'product_variant',
        'label' => 'Name',
        'translatable' => TRUE,
      ])->save();
    }

    if (!FieldStorageConfig::loadByName('paragraph', 'field_image')) {
      FieldStorageConfig::create([
        'field_name' => 'field_image',
        'entity_type' => 'paragraph',
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'media'],
        'translatable' => FALSE,
        'cardinality' => 1,
      ])->save();
    }
    $field = FieldConfig::loadByName('paragraph', 'product_variant', 'field_image');
    if (!$field) {
      FieldConfig::create([
        'field_name' => 'field_image',
        'entity_type' => 'paragraph',
        'bundle' => 'product_variant',
        'label' => 'Image',
        'translatable' => FALSE,
        'settings' => [
          'handler' => 'default:media',
          'handler_settings' => [
            'target_bundles' => ['image' => 'image'],
          ],
        ],
      ])->save();
    }
    else {
      $field->setTranslatable(FALSE)->save();
    }

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  }

  private function createImageMedia(string $uri, string $altRo, string $altRu): Media {
    $directory = 'public://';
    $this->container->get('file_system')->prepareDirectory($directory, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
    if (!file_exists($this->container->get('file_system')->realpath($uri))) {
      file_put_contents($this->container->get('file_system')->realpath($uri), 'variant-image');
    }

    $file = File::create([
      'uri' => $uri,
      'status' => 1,
    ]);
    $file->save();

    $media = Media::create([
      'bundle' => 'image',
      'langcode' => 'ro',
      'name' => basename($uri),
      'status' => 1,
      'field_media_image' => [
        ['target_id' => $file->id(), 'alt' => $altRo],
      ],
    ]);
    $media->save();

    $media->addTranslation('ru', [
      'field_media_image' => [
        ['target_id' => $file->id(), 'alt' => $altRu],
      ],
    ])->save();

    return $media;
  }

}
