<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\views\field;

use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Drupal\webform\WebformSubmissionInterface;

/**
 * One value from a lead, without the visitor IP.
 */
#[ViewsField('indart_lead_value')]
final class LeadValue extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['data_key'] = ['default' => 'name'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): array {
    $submission = $values->_entity ?? $this->getEntity($values);
    if (!$submission instanceof WebformSubmissionInterface) {
      return ['#markup' => ''];
    }
    $key = (string) ($this->options['data_key'] ?? 'name');
    $text = '';
    if ($key === 'status') {
      $text = $submission->hasField('indart_lead_status')
        ? (string) $submission->get('indart_lead_status')->value
        : 'new';
    }
    elseif ($key === 'product') {
      $data = $submission->getData();
      $product = trim((string) ($data['product'] ?? ''));
      $variant = trim((string) ($data['variant'] ?? $data['variant_name'] ?? ''));
      $text = trim($product . ($variant !== '' ? ' / ' . $variant : ''));
    }
    else {
      $data = $submission->getData();
      $text = trim((string) ($data[$key] ?? ''));
    }
    return ['#markup' => $text];
  }

}
