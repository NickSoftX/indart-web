<?php

declare(strict_types=1);

namespace Drupal\indart_site\Text;

/**
 * HTML to plain text conversion that keeps block boundaries as spaces.
 *
 * A bare strip_tags() glues "</p><p>" neighbours ("sertare.Producție"), which
 * leaks into meta descriptions, JSON-LD and card subtitles.
 */
final class PlainText {

  /**
   * Converts an HTML fragment to single-line plain text.
   */
  public static function fromHtml(string $html): string {
    $spaced = preg_replace('#</(p|div|li|h[1-6]|blockquote|tr|td|th|dd|dt)>|<br\s*/?>#i', '$0 ', $html) ?? $html;
    $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
  }

}
