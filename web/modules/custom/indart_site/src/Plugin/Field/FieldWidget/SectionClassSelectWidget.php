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
      '' => new TranslatableMarkup('Ca în catalog', [], ['context' => 'indart']),
      'c-steps-head' => new TranslatableMarkup('Pași, mobilier la comandă', [], ['context' => 'indart']),
      'c-design-head' => new TranslatableMarkup('Proiectare', [], ['context' => 'indart']),
      'c-proj-head' => new TranslatableMarkup('Proiecte', [], ['context' => 'indart']),
      'c-mat-head' => new TranslatableMarkup('Materiale', [], ['context' => 'indart']),
      'c-show-head' => new TranslatableMarkup('Showroom', [], ['context' => 'indart']),
      'c-faq-head' => new TranslatableMarkup('Întrebări', [], ['context' => 'indart']),
      'ct-shops-head' => new TranslatableMarkup('Lista de showroom-uri', [], ['context' => 'indart']),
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
      $options[$value] = new TranslatableMarkup('Aranjare salvată', [], ['context' => 'indart']);
    }

    $element['value'] = $element + [
      '#type' => 'select',
      '#options' => $options,
      '#empty_option' => $this->t('Ca în catalog', [], ['context' => 'indart']),
      '#empty_value' => '',
      '#default_value' => $value,
    ];
    return $element;
  }

}
