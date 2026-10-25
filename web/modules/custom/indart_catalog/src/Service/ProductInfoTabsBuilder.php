<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Builds translated product info-tabs payload from reusable block content.
 */
final class ProductInfoTabsBuilder {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Build product info tabs for one content language.
   *
   * @return array<int, array{id: string, label: string, content: array<string, mixed>}>
   *   Tabs payload for Twig.
   */
  public function build(string $langcode): array {
    $block = $this->loadInfoTabsBlock($langcode);
    if (!$block) {
      return [];
    }

    $tabs = [
      ["id" => "pay", "field" => "field_payment"],
      ["id" => "del", "field" => "field_delivery"],
      ["id" => "mnt", "field" => "field_assembly"],
    ];

    $payload = [];
    foreach ($tabs as $tab) {
      $fieldName = $tab["field"];
      if (!$block->hasField($fieldName)) {
        continue;
      }

      $item = $block->get($fieldName)->first();
      $text = trim((string) ($item?->value ?? ""));
      if ($text === "") {
        continue;
      }

      $payload[] = [
        "id" => $tab["id"],
        "label" => trim((string) $block->getFieldDefinition($fieldName)->getLabel()),
        "content" => [
          "#type" => "processed_text",
          "#text" => $text,
          "#format" => (string) ($item->format ?: "basic_html"),
        ],
      ];
    }

    return $payload;
  }

  /**
   * Resolve the reusable info tabs block for the requested language.
   */
  private function loadInfoTabsBlock(string $langcode): ?object {
    $storage = $this->entityTypeManager->getStorage("block_content");
    $ids = $storage->getQuery()
      ->condition("type", "info_tabs")
      ->condition("status", 1)
      ->sort("id", "ASC")
      ->range(0, 1)
      ->accessCheck(TRUE)
      ->execute();
    if ($ids === []) {
      return NULL;
    }

    $first = reset($ids);
    if (!is_scalar($first)) {
      return NULL;
    }
    $block = $storage->load((int) $first);
    if (!$block) {
      return NULL;
    }
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }

    return $block;
  }

}
