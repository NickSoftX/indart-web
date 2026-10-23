<?php

declare(strict_types=1);

use Drupal\node\Entity\Node;

$node = Node::load(12);
if (!$node) {
  print "Node 12 not found.\n";
  return;
}

$rows = [];

$addRow = static function (string $entity, string $ro, string $ru) use (&$rows): void {
  $ro = trim(preg_replace('/\s+/u', ' ', strip_tags($ro)) ?? '');
  $ru = trim(preg_replace('/\s+/u', ' ', strip_tags($ru)) ?? '');
  if ($ro === '') {
    return;
  }
  $rows[] = [
    'entity' => $entity,
    'ro' => $ro,
    'ru' => $ru,
    'same' => $ro === $ru,
    'ru_has_cyr' => (bool) preg_match('/\p{Cyrillic}/u', $ru),
  ];
};

foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
  $bundle = $paragraph->bundle();
  $ruParagraph = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : NULL;
  foreach (['field_title', 'field_subtitle', 'field_section_title'] as $field) {
    if (!$paragraph->hasField($field) || $paragraph->get($field)->isEmpty()) {
      continue;
    }
    $addRow(
      "paragraph:$bundle:{$paragraph->id()}:$field",
      (string) $paragraph->get($field)->value,
      $ruParagraph ? (string) $ruParagraph->get($field)->value : ''
    );
  }

  foreach (['field_lead', 'field_text', 'field_section_intro'] as $field) {
    if (!$paragraph->hasField($field) || $paragraph->get($field)->isEmpty()) {
      continue;
    }
    foreach ($paragraph->get($field) as $delta => $item) {
      $ruValue = '';
      if ($ruParagraph && $ruParagraph->hasField($field) && !$ruParagraph->get($field)->isEmpty()) {
        $ruItem = $ruParagraph->get($field)->get($delta);
        $ruValue = (string) ($ruItem->value ?? '');
      }
      $addRow(
        "paragraph:$bundle:{$paragraph->id()}:$field:$delta",
        (string) ($item->value ?? ''),
        $ruValue
      );
    }
  }

  if (in_array($bundle, ['accordion_gallery', 'accordion_steps', 'cta_buttons'], TRUE) && $paragraph->hasField('field_items')) {
    foreach ($paragraph->get('field_items')->referencedEntities() as $item) {
      $itemRu = $item->hasTranslation('ru') ? $item->getTranslation('ru') : NULL;
      foreach (['field_title', 'field_label'] as $field) {
        if (!$item->hasField($field) || $item->get($field)->isEmpty()) {
          continue;
        }
        $addRow(
          "paragraph:{$item->bundle()}:{$item->id()}:$field",
          (string) $item->get($field)->value,
          $itemRu ? (string) $itemRu->get($field)->value : ''
        );
      }
      foreach (['field_text'] as $field) {
        if (!$item->hasField($field) || $item->get($field)->isEmpty()) {
          continue;
        }
        $addRow(
          "paragraph:{$item->bundle()}:{$item->id()}:$field",
          (string) $item->get($field)->value,
          $itemRu ? (string) $itemRu->get($field)->value : ''
        );
      }
    }
  }
}

$faqIds = \Drupal::entityTypeManager()->getStorage('node')->getQuery()
  ->condition('type', 'faq')
  ->condition('status', 1)
  ->sort('nid', 'ASC')
  ->accessCheck(TRUE)
  ->execute();

foreach (Node::loadMultiple($faqIds) as $faq) {
  $faqRu = $faq->hasTranslation('ru') ? $faq->getTranslation('ru') : NULL;
  $addRow("faq:{$faq->id()}:title", (string) $faq->label(), $faqRu ? (string) $faqRu->label() : '');
  if ($faq->hasField('field_answer') && !$faq->get('field_answer')->isEmpty()) {
    $addRow(
      "faq:{$faq->id()}:answer",
      (string) $faq->get('field_answer')->value,
      ($faqRu && $faqRu->hasField('field_answer') && !$faqRu->get('field_answer')->isEmpty()) ? (string) $faqRu->get('field_answer')->value : ''
    );
  }
}

foreach ($rows as $row) {
  if ($row['same'] || !$row['ru_has_cyr']) {
    print "{$row['entity']}\nRO: {$row['ro']}\nRU: {$row['ru']}\n---\n";
  }
}

