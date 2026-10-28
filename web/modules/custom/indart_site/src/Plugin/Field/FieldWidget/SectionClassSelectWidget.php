<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Select widget for section_heading layout classes (no free-text CSS).
 */
#[FieldWidget(
  id: 'indart_section_class_select',
  label: new TranslatableMarkup('Section layout select'),
  field_types: ['string'],
)]
final class SectionClassSelectWidget extends WidgetBase {

  /**
   * Allowed wrapper classes used by live landings.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Value => label.
   */
  public static function allowedValues(): array {
    return [
      '' => new TranslatableMarkup('Default (catalog heading)'),
      'c-steps-head' => new TranslatableMarkup('Custom furniture: steps'),
      'c-design-head' => new TranslatableMarkup('Custom furniture: design'),
      'c-proj-head' => new TranslatableMarkup('Custom furniture: projects'),
      'c-mat-head' => new TranslatableMarkup('Custom furniture: materials'),
      'c-show-head' => new TranslatableMarkup('Custom furniture: showroom'),
      'c-faq-head' => new TranslatableMarkup('Custom furniture: FAQ'),
      'ct-shops-head' => new TranslatableMarkup('Contact: store list'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $value = (string) ($items[$delta]->value ?? '');
    $options = self::allowedValues();
    unset($options['']);
    if ($value !== '' && !isset($options[$value])) {
      $options[$value] = $value;
    }

    $element['value'] = $element + [
      '#type' => 'select',
      '#options' => $options,
      '#empty_option' => $this->t('Default (catalog heading)'),
      '#empty_value' => '',
      '#default_value' => $value,
    ];
    return $element;
  }

}
