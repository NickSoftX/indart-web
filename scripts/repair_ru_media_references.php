<?php

declare(strict_types=1);

use Drupal\media\Entity\Media;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;

/**
 * Repairs RU translation media references that lost target_id values.
 */
final class IndartRepairRuMediaReferences {

  public function run(): void {
    $mediaFixed = $this->fixMediaImageTargetIds();
    $swatchesFixed = $this->fixFabricCollectionSwatches();
    $variantsFixed = $this->fixProductVariantImages();

    print sprintf(
      "repair_ru_media_references: media=%d, swatches=%d, variants=%d\n",
      $mediaFixed,
      $swatchesFixed,
      $variantsFixed
    );
  }

  private function fixMediaImageTargetIds(): int {
    $fixed = 0;
    $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
    $ids = \Drupal::entityQuery('media')
      ->condition('bundle', 'image')
      ->accessCheck(FALSE)
      ->execute();
    if ($ids === []) {
      return 0;
    }

    foreach ($mediaStorage->loadMultiple($ids) as $media) {
      if (!$media instanceof Media || !$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
        continue;
      }
      $ro = $media->hasTranslation('ro') ? $media->getTranslation('ro') : $media;
      $roItem = $ro->get('field_media_image')->first();
      $roTargetId = (int) ($roItem?->target_id ?? 0);
      if ($roTargetId <= 0 || !$media->hasTranslation('ru')) {
        continue;
      }

      $ru = $media->getTranslation('ru');
      $ruItem = !$ru->get('field_media_image')->isEmpty() ? $ru->get('field_media_image')->first() : NULL;
      $ruTargetId = (int) ($ruItem?->target_id ?? 0);
      if ($ruTargetId === $roTargetId) {
        continue;
      }

      $ruAlt = trim((string) ($ruItem?->alt ?? ''));
      if ($ruAlt === '') {
        $ruAlt = trim((string) ($roItem?->alt ?? ''));
      }
      $ru->set('field_media_image', [
        'target_id' => $roTargetId,
        'alt' => $ruAlt,
      ]);
      $ru->save();
      $fixed++;
    }

    return $fixed;
  }

  private function fixFabricCollectionSwatches(): int {
    $fixed = 0;
    $termStorage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $ids = \Drupal::entityQuery('taxonomy_term')
      ->condition('vid', 'fabric_collection')
      ->accessCheck(FALSE)
      ->execute();
    if ($ids === []) {
      return 0;
    }

    foreach ($termStorage->loadMultiple($ids) as $term) {
      if (!$term instanceof Term || !$term->hasField('field_swatches') || $term->get('field_swatches')->isEmpty() || !$term->hasTranslation('ru')) {
        continue;
      }
      $ru = $term->getTranslation('ru');
      $ruValues = $ru->hasField('field_swatches') ? $ru->get('field_swatches')->getValue() : [];
      $ruHasTargets = !empty(array_filter($ruValues, static fn(array $row): bool => !empty($row['target_id'])));
      if ($ruHasTargets) {
        continue;
      }

      $ru->set('field_swatches', $term->get('field_swatches')->getValue());
      $ru->save();
      $fixed++;
    }

    return $fixed;
  }

  private function fixProductVariantImages(): int {
    $fixed = 0;
    $paragraphStorage = \Drupal::entityTypeManager()->getStorage('paragraph');
    $ids = \Drupal::entityQuery('paragraph')
      ->condition('type', 'product_variant')
      ->accessCheck(FALSE)
      ->execute();
    if ($ids === []) {
      return 0;
    }

    foreach ($paragraphStorage->loadMultiple($ids) as $paragraph) {
      if (!$paragraph instanceof Paragraph || !$paragraph->hasField('field_image') || $paragraph->get('field_image')->isEmpty() || !$paragraph->hasTranslation('ru')) {
        continue;
      }
      $ru = $paragraph->getTranslation('ru');
      $ruValues = $ru->hasField('field_image') ? $ru->get('field_image')->getValue() : [];
      $ruHasTarget = !empty($ruValues) && !empty((int) ($ruValues[0]['target_id'] ?? 0));
      if ($ruHasTarget) {
        continue;
      }

      $ru->set('field_image', $paragraph->get('field_image')->getValue());
      $ru->save();
      $fixed++;
    }

    return $fixed;
  }

}

(new IndartRepairRuMediaReferences())->run();
