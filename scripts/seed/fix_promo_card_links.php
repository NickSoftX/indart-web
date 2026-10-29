<?php

/**
 * @file
 * Point homepage promo image-cards at entity destinations instead of front.
 */

use Drupal\paragraphs\Entity\Paragraph;

$nodeUri = NULL;
$path = \Drupal::service('path_alias.manager')->getPathByAlias('/mobila-la-comanda', 'ro');
if (preg_match('#^/node/(\d+)$#', (string) $path, $matches)) {
  $nodeUri = 'entity:node/' . (int) $matches[1];
}

$termUri = NULL;
$termPath = \Drupal::service('path_alias.manager')->getPathByAlias('/catalog/mobilier-tapitat', 'ro');
if (preg_match('#^/taxonomy/term/(\d+)$#', (string) $termPath, $matches)) {
  $termUri = 'entity:taxonomy_term/' . (int) $matches[1];
}
if (!$termUri) {
  $termIds = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->getQuery()
    ->condition('vid', 'category')
    ->condition('name', 'Mobilier tapițat')
    ->accessCheck(FALSE)
    ->range(0, 1)
    ->execute();
  $termId = (int) reset($termIds);
  if ($termId > 0) {
    $termUri = 'entity:taxonomy_term/' . $termId;
  }
}

$map = [
  'mobilier personalizat' => $nodeUri,
  'мебель на заказ' => $nodeUri,
  'мебель под заказ' => $nodeUri,
  'индивидуальная мебель' => $nodeUri,
  'mobilier la comandă' => $nodeUri,
  'mobilă la comandă' => $nodeUri,
  'mobilier tapițat' => $termUri,
  'мягкая мебель' => $termUri,
  'мобильная мебель' => $termUri,
  'mobilă tapițată' => $termUri,
];

$updated = 0;
$storage = \Drupal::entityTypeManager()->getStorage('paragraph');
$ids = $storage->getQuery()
  ->condition('type', 'image_card')
  ->accessCheck(FALSE)
  ->execute();

foreach ($storage->loadMultiple($ids) as $paragraph) {
  if (!$paragraph instanceof Paragraph) {
    continue;
  }
  $uri = NULL;
  foreach (['ro', 'ru'] as $langcode) {
    if (!$paragraph->hasTranslation($langcode)) {
      continue;
    }
    $translation = $paragraph->getTranslation($langcode);
    $title = mb_strtolower(trim((string) ($translation->get('field_card_title')->value ?? '')));
    $linkTitle = mb_strtolower(trim((string) ($translation->get('field_card_link')->first()?->title ?? '')));
    $uri = $map[$title] ?? $map[$linkTitle] ?? $uri;
  }
  if (!$uri) {
    continue;
  }
  foreach (['ro', 'ru'] as $langcode) {
    if (!$paragraph->hasTranslation($langcode)) {
      continue;
    }
    $translation = $paragraph->getTranslation($langcode);
    $link = $translation->get('field_card_link')->first();
    $titleAttr = $link ? (string) ($link->title ?? '') : '';
    $translation->set('field_card_link', [
      'uri' => $uri,
      'title' => $titleAttr,
    ]);
    $translation->save();
    $updated++;
    $title = mb_strtolower(trim((string) ($translation->get('field_card_title')->value ?? '')));
    echo "image_card {$paragraph->id()} {$langcode} {$title} -> {$uri}\n";
  }
}

$blockStorage = \Drupal::entityTypeManager()->getStorage('block_content');
foreach (['Homepage promo left', 'Homepage promo right'] as $info) {
  $blocks = $blockStorage->loadByProperties([
    'type' => 'cta_banner',
    'info' => $info,
  ]);
  foreach ($blocks as $block) {
    $uri = NULL;
    foreach (['ro', 'ru'] as $langcode) {
      if (!$block->hasTranslation($langcode)) {
        continue;
      }
      $title = mb_strtolower(trim((string) ($block->getTranslation($langcode)->get('field_link')->first()?->title ?? '')));
      $uri = $map[$title] ?? $uri;
    }
    if (!$uri) {
      continue;
    }
    foreach (['ro', 'ru'] as $langcode) {
      if (!$block->hasTranslation($langcode)) {
        continue;
      }
      $translation = $block->getTranslation($langcode);
      $link = $translation->get('field_link')->first();
      $title = mb_strtolower(trim((string) ($link?->title ?? '')));
      $translation->set('field_link', [
        'uri' => $uri,
        'title' => (string) ($link?->title ?? ''),
      ]);
      $translation->save();
      $updated++;
      echo "block {$info} {$langcode} {$title} -> {$uri}\n";
    }
  }
}

echo "updated {$updated}\n";
unset($nodeUri, $termUri, $map, $updated, $ids);
