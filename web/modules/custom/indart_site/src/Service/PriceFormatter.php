<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Formats product prices with the shared lei string.
 */
final class PriceFormatter {

  public function __construct(
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Format an amount as "21 840 lei".
   */
  public function amount(float $amount, string $langcode): string {
    if ($amount <= 0) {
      return '';
    }
    return (string) $this->stringTranslation->translate('@amount lei', [
      '@amount' => number_format($amount, 0, '.', ' '),
    ], [
      'context' => 'indart',
      'langcode' => $langcode,
    ]);
  }

  /**
   * Format a catalog card price as "de la <b>21 840 lei</b>".
   */
  public function fromAmount(float $amount, string $langcode): string {
    if ($amount <= 0) {
      return $this->onRequest($langcode);
    }
    return (string) $this->stringTranslation->translate('de la <b>@amount lei</b>', [
      '@amount' => number_format($amount, 0, '.', ' '),
    ], [
      'context' => 'indart',
      'langcode' => $langcode,
    ]);
  }

  /**
   * Localized "from" prefix used next to a separate amount.
   */
  public function fromPrefix(string $langcode): string {
    return (string) $this->stringTranslation->translate('de la', [], [
      'context' => 'indart',
      'langcode' => $langcode,
    ]);
  }

  /**
   * Localized on-request label.
   */
  public function onRequest(string $langcode): string {
    return (string) $this->stringTranslation->translate('Preț la cerere', [], [
      'context' => 'indart',
      'langcode' => $langcode,
    ]);
  }

}
