<?php

declare(strict_types=1);

use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$entityTypeManager = \Drupal::entityTypeManager();
$nodeStorage = $entityTypeManager->getStorage('node');
$paragraphStorage = $entityTypeManager->getStorage('paragraph');

$nodeIds = $nodeStorage->getQuery()
  ->condition('type', 'page')
  ->sort('nid', 'ASC')
  ->accessCheck(FALSE)
  ->execute();

$issues = [];
$checked = 0;
$languages = ['ro', 'ru'];

/** @var \Drupal\node\NodeInterface[] $nodes */
$nodes = $nodeStorage->loadMultiple($nodeIds);
foreach ($nodes as $node) {
  if (!$node instanceof NodeInterface || !$node->hasField('field_components')) {
    continue;
  }
  $sourceHasComponents = $node->getUntranslated()->get('field_components')->getValue() !== [];

  foreach ($languages as $langcode) {
    if (!$node->hasTranslation($langcode)) {
      continue;
    }
    $checked++;
    $translated = $node->getTranslation($langcode);
    $values = $translated->get('field_components')->getValue();
    if ($sourceHasComponents && $values === []) {
      $issues[] = [
        'type' => 'empty_components',
        'nid' => (int) $node->id(),
        'langcode' => $langcode,
        'title' => $translated->label(),
      ];
      continue;
    }
    if ($values === []) {
      continue;
    }

    foreach ($values as $delta => $value) {
      $targetId = (int) ($value['target_id'] ?? 0);
      $targetRevisionId = (int) ($value['target_revision_id'] ?? 0);
      if ($targetId <= 0) {
        $issues[] = [
          'type' => 'invalid_target_id',
          'nid' => (int) $node->id(),
          'langcode' => $langcode,
          'delta' => (int) $delta,
          'target_id' => $targetId,
          'target_revision_id' => $targetRevisionId,
        ];
        continue;
      }

      $paragraph = Paragraph::load($targetId);
      if (!$paragraph) {
        $issues[] = [
          'type' => 'missing_paragraph',
          'nid' => (int) $node->id(),
          'langcode' => $langcode,
          'delta' => (int) $delta,
          'target_id' => $targetId,
          'target_revision_id' => $targetRevisionId,
        ];
        continue;
      }

      if ($targetRevisionId > 0 && !$paragraphStorage->loadRevision($targetRevisionId)) {
        $issues[] = [
          'type' => 'missing_paragraph_revision',
          'nid' => (int) $node->id(),
          'langcode' => $langcode,
          'delta' => (int) $delta,
          'target_id' => $targetId,
          'target_revision_id' => $targetRevisionId,
        ];
      }

      $paragraphContext = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $parentType = (string) ($paragraphContext->get('parent_type')->value ?? '');
      $parentId = (int) ($paragraphContext->get('parent_id')->value ?? 0);
      $parentFieldName = (string) ($paragraphContext->get('parent_field_name')->value ?? '');
      if ($parentType !== 'node' || $parentId !== (int) $node->id() || $parentFieldName !== 'field_components') {
        $issues[] = [
          'type' => 'wrong_parent',
          'nid' => (int) $node->id(),
          'langcode' => $langcode,
          'delta' => (int) $delta,
          'target_id' => $targetId,
          'target_revision_id' => $targetRevisionId,
          'parent_type' => $parentType,
          'parent_id' => $parentId,
          'parent_field_name' => $parentFieldName,
        ];
      }
    }
  }
}

$result = [
  'checked_translations' => $checked,
  'issues_count' => count($issues),
  'issues' => $issues,
];

print json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
