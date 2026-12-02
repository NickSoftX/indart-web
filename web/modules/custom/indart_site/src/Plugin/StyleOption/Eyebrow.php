<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\StyleOption;

use Drupal\Core\Form\FormStateInterface;
use Drupal\style_options\Plugin\StyleOptionPluginBase;

/**
 * Short eyebrow label stored on the paragraph (e.g. "01").
 *
 * @StyleOption(
 *   id = "eyebrow",
 *   label = @Translation("Eyebrow number")
 * )
 */
final class Eyebrow extends StyleOptionPluginBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $plugin_id = $this->getPluginId();
    $form[$plugin_id] = [
      '#type' => 'textfield',
      '#title' => $this->getLabel(),
      '#default_value' => $this->getValue($plugin_id) ?? $this->getDefaultValue(),
      '#description' => $this->getConfiguration('description') ?: $this->t('Short label above the heading, e.g. 01.'),
      '#maxlength' => 32,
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
    $build['#indart_eyebrow'] = $raw;
    return $build;
  }

}
