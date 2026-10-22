<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Verifies Product schema image URLs never contain HTML-escaped entities.
 */
final class ProductSchemaImageUrlTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'field',
    'image',
    'node',
    'media',
    'indart_site',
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
    $this->installEntitySchema('node');
    $this->installEntitySchema('media');
    $this->installConfig(['node', 'media', 'image', 'indart_site']);
    $this->createProductMediaModel();
  }

  public function testSchemaImageUrlIsRawAndUnescaped(): void {
    if (!ImageStyle::load('indart_hero_og_1200x630')) {
      ImageStyle::create([
        'name' => 'indart_hero_og_1200x630',
        'label' => 'INDART OG test',
      ])->save();
    }

    $file = File::create([
      'uri' => 'public://schema-og-test.jpg',
      'filename' => 'schema-og-test.jpg',
      'status' => 1,
    ]);
    $file->save();

    $media = Media::create([
      'bundle' => 'image',
      'name' => 'Schema OG image',
      'status' => 1,
      'field_media_image' => [
        [
          'target_id' => $file->id(),
          'alt' => 'Schema image',
        ],
      ],
    ]);
    $media->save();

    $node = Node::create([
      'type' => 'product',
      'title' => 'Schema Product',
      'status' => 1,
      'field_hero_image' => [
        ['target_id' => $media->id()],
      ],
    ]);
    $node->save();

    $ogImage = \indart_site_product_og_image_url($node);
    $this->assertStringNotContainsString('&amp;', $ogImage);
    $this->assertStringContainsString('itok=', $ogImage);

    $schema = \indart_site_product_schema($node);
    $product = array_values(array_filter($schema, static fn(array $item): bool => ($item['@type'] ?? '') === 'Product'));
    $this->assertCount(1, $product);
    $this->assertArrayHasKey('image', $product[0]);
    $this->assertStringNotContainsString('&amp;', (string) $product[0]['image']);
    $this->assertStringContainsString('itok=', (string) $product[0]['image']);
  }

  private function createProductMediaModel(): void {
    if (!NodeType::load('product')) {
      NodeType::create([
        'type' => 'product',
        'name' => 'Product',
      ])->save();
    }

    $mediaType = MediaType::load('image');
    if (!$mediaType) {
      $mediaType = MediaType::create([
        'id' => 'image',
        'label' => 'Image',
        'source' => 'image',
        'source_configuration' => ['source_field' => 'field_media_image'],
        'new_revision' => FALSE,
      ]);
      $mediaType->save();
    }
    else {
      $sourceConfiguration = $mediaType->getSourceConfiguration();
      if (($sourceConfiguration['source_field'] ?? '') !== 'field_media_image') {
        $sourceConfiguration['source_field'] = 'field_media_image';
        $mediaType->setSourceConfiguration($sourceConfiguration);
        $mediaType->save();
      }
    }

    if (!FieldStorageConfig::loadByName('media', 'field_media_image')) {
      FieldStorageConfig::create([
        'field_name' => 'field_media_image',
        'entity_type' => 'media',
        'type' => 'image',
        'settings' => ['target_type' => 'file'],
        'cardinality' => 1,
        'translatable' => TRUE,
      ])->save();
    }
    if (!FieldConfig::loadByName('media', 'image', 'field_media_image')) {
      FieldConfig::create([
        'field_name' => 'field_media_image',
        'entity_type' => 'media',
        'bundle' => 'image',
        'label' => 'Image',
        'required' => TRUE,
      ])->save();
    }

    if (!FieldStorageConfig::loadByName('node', 'field_hero_image')) {
      FieldStorageConfig::create([
        'field_name' => 'field_hero_image',
        'entity_type' => 'node',
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'media'],
        'cardinality' => 1,
        'translatable' => TRUE,
      ])->save();
    }
    if (!FieldConfig::loadByName('node', 'product', 'field_hero_image')) {
      FieldConfig::create([
        'field_name' => 'field_hero_image',
        'entity_type' => 'node',
        'bundle' => 'product',
        'label' => 'Hero image',
        'settings' => [
          'handler' => 'default:media',
          'handler_settings' => [
            'target_bundles' => ['image' => 'image'],
          ],
        ],
      ])->save();
    }

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  }

}
