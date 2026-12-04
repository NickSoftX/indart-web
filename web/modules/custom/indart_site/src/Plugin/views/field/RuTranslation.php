<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\views\field;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Shows whether a page has a Russian translation.
 */
#[ViewsField('indart_ru_translation')]
final class RuTranslation extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): array {
    $node = $this->getEntity($values);
    if (!$node instanceof NodeInterface || $node->bundle() !== 'page') {
      return [];
    }
    $source = $node->getUntranslated();
    if ($source->hasTranslation('ru')) {
      return ['#markup' => (string) new TranslatableMarkup('RU', [], ['context' => 'indart'])];
    }
    return [
      '#markup' => '<strong>' . (string) new TranslatableMarkup('Fără RU', [], ['context' => 'indart']) . '</strong>',
    ];
  }

}
