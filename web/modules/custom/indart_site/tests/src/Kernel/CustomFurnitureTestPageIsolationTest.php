<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Ensures test-page cloning never mutates production paragraph trees.
 */
final class CustomFurnitureTestPageIsolationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity_reference_revisions',
    'file',
    'field',
    'node',
    'paragraphs',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('system', ['sequences']);
    $this->installSchema('node', ['node_access']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['field', 'node']);
  }

  public function testCloneDeleteTestPageKeepsSourceParagraphTreeIntact(): void {
    NodeType::create([
      'type' => 'page',
      'name' => 'Page',
    ])->save();

    ParagraphsType::create([
      'id' => 'cf_parent',
      'label' => 'CF parent',
    ])->save();
    ParagraphsType::create([
      'id' => 'cf_child',
      'label' => 'CF child',
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_components',
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_components',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Components',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => ['cf_parent' => 'cf_parent'],
        ],
      ],
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_items',
      'entity_type' => 'paragraph',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_items',
      'entity_type' => 'paragraph',
      'bundle' => 'cf_parent',
      'label' => 'Items',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => ['cf_child' => 'cf_child'],
        ],
      ],
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'paragraph',
      'type' => 'string',
      'cardinality' => 1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'paragraph',
      'bundle' => 'cf_child',
      'label' => 'Title',
    ])->save();

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

    $childOne = Paragraph::create([
      'type' => 'cf_child',
      'field_title' => 'One',
    ]);
    $childOne->save();
    $childTwo = Paragraph::create([
      'type' => 'cf_child',
      'field_title' => 'Two',
    ]);
    $childTwo->save();

    $parent = Paragraph::create([
      'type' => 'cf_parent',
      'field_items' => [
        [
          'target_id' => $childOne->id(),
          'target_revision_id' => $childOne->getRevisionId(),
        ],
        [
          'target_id' => $childTwo->id(),
          'target_revision_id' => $childTwo->getRevisionId(),
        ],
      ],
    ]);
    $parent->save();

    $sourceNode = Node::create([
      'type' => 'page',
      'title' => 'Source page',
      'field_components' => [
        [
          'target_id' => $parent->id(),
          'target_revision_id' => $parent->getRevisionId(),
        ],
      ],
    ]);
    $sourceNode->save();

    $sourceParent = Paragraph::load((int) $parent->id());
    $this->assertNotNull($sourceParent);
    $sourceChildrenBefore = $sourceParent->get('field_items')->referencedEntities();
    $this->assertCount(2, $sourceChildrenBefore);

    $clone = $this->cloneParagraphTree($sourceParent);
    $testNode = Node::create([
      'type' => 'page',
      'title' => 'Temporary components page',
      'field_components' => [
        [
          'target_id' => $clone->id(),
          'target_revision_id' => $clone->getRevisionId(),
        ],
      ],
    ]);
    $testNode->save();
    $testNode->delete();

    $sourceNodeReloaded = Node::load((int) $sourceNode->id());
    $this->assertNotNull($sourceNodeReloaded);
    $sourceComponentsAfter = $sourceNodeReloaded->get('field_components')->referencedEntities();
    $this->assertCount(1, $sourceComponentsAfter);

    $sourceParentAfter = Paragraph::load((int) $sourceParent->id());
    $this->assertNotNull($sourceParentAfter);
    $sourceChildrenAfter = $sourceParentAfter->get('field_items')->referencedEntities();
    $this->assertCount(2, $sourceChildrenAfter);
    $this->assertSame((int) $sourceNode->id(), (int) $sourceParentAfter->get('parent_id')->value);
  }

  private function cloneParagraphTree(Paragraph $paragraph): Paragraph {
    $clone = $paragraph->createDuplicate();

    foreach ($paragraph->getFieldDefinitions() as $fieldName => $definition) {
      if (!$paragraph->hasField($fieldName) || $paragraph->get($fieldName)->isEmpty()) {
        continue;
      }
      if ($definition->getType() !== 'entity_reference_revisions') {
        continue;
      }
      $settings = $definition->getSettings();
      if (($settings['target_type'] ?? '') !== 'paragraph') {
        continue;
      }

      $references = [];
      foreach ($paragraph->get($fieldName)->referencedEntities() as $child) {
        if (!$child instanceof Paragraph) {
          continue;
        }
        $childClone = $this->cloneParagraphTree($child);
        $childClone->save();
        $references[] = [
          'target_id' => $childClone->id(),
          'target_revision_id' => $childClone->getRevisionId(),
        ];
      }
      $clone->set($fieldName, $references);
    }

    $clone->save();
    return $clone;
  }

}

