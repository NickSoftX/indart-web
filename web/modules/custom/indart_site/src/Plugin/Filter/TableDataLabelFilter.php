<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\Filter;

use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;

/**
 * Copies thead labels onto td[data-label] for stacked mobile tables.
 */
#[Filter(
  id: "indart_table_data_labels",
  title: new TranslatableMarkup("Table data-label from headers"),
  description: new TranslatableMarkup("Adds data-label on table cells from the matching header, used for mobile card tables."),
  type: FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
  weight: 0,
)]
final class TableDataLabelFilter extends FilterBase {

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode): FilterProcessResult {
    $text = (string) $text;
    if ($text === "" || !str_contains(strtolower($text), "<table")) {
      return new FilterProcessResult($text);
    }

    $dom = Html::load($text);
    $xpath = new \DOMXPath($dom);
    $tables = $xpath->query("//table");
    if (!$tables instanceof \DOMNodeList) {
      return new FilterProcessResult($text);
    }

    foreach ($tables as $table) {
      if (!$table instanceof \DOMElement) {
        continue;
      }
      $headers = $this->headerLabels($xpath, $table);
      if ($headers === []) {
        continue;
      }
      $cells = $xpath->query(".//td", $table);
      if (!$cells instanceof \DOMNodeList) {
        continue;
      }
      $column = 0;
      $row = NULL;
      foreach ($cells as $cell) {
        if (!$cell instanceof \DOMElement) {
          continue;
        }
        $parentRow = $cell->parentNode;
        if ($parentRow !== $row) {
          $row = $parentRow;
          $column = 0;
        }
        if (!$cell->hasAttribute("data-label") && isset($headers[$column]) && $headers[$column] !== "") {
          $cell->setAttribute("data-label", $headers[$column]);
        }
        $column++;
      }
    }

    return new FilterProcessResult(Html::serialize($dom));
  }

  /**
   * Collect header labels for a table, preferring thead cells.
   *
   * @param \DOMXPath $xpath
   *   XPath on the loaded HTML document.
   * @param \DOMElement $table
   *   The table element.
   *
   * @return array<int, string>
   *   Column labels keyed by column index.
   */
  private function headerLabels(\DOMXPath $xpath, \DOMElement $table): array {
    $headers = [];
    $nodes = $xpath->query(".//thead//th", $table);
    if (!$nodes instanceof \DOMNodeList || $nodes->length === 0) {
      $nodes = $xpath->query(".//tr[1]/th", $table);
    }
    if (!$nodes instanceof \DOMNodeList) {
      return [];
    }
    foreach ($nodes as $index => $node) {
      $headers[(int) $index] = trim(html_entity_decode($node->textContent ?? "", ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
    }
    return $headers;
  }

}
