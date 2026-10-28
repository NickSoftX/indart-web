<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\StyleOption;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormStateInterface;
use Drupal\style_options\Plugin\StyleOptionPluginBase;

/**
 * Text field that applies a sanitized HTML id on the component root.
 *
 * @StyleOption(
 *   id = "html_id",
 *   label = @Translation("HTML ID")
 * )
 */
final class HtmlId extends StyleOptionPluginBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $plugin_id = $this->getPluginId();
    $form[$plugin_id] = [
      '#type' => 'textfield',
      '#title' => $this->getLabel(),
      '#default_value' => $this->getValue($plugin_id) ?? $this->getDefaultValue(),
      '#description' => $this->getConfiguration('description') ?: $this->t('Optional anchor, e.g. faq. Letters, numbers, dash and underscore only.'),
      '#maxlength' => 64,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function build(array $build): array {
    $plugin_id = $this->getPluginId();
    $raw = trim((string) ($this->getValue($plugin_id) ?? ''));
    if ($raw === '') {
      return $build;
    }
    $build['#attributes']['id'] = Html::getId($raw);
    return $build;
  }

}
