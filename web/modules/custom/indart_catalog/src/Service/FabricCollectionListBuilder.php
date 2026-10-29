<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\indart_site\Service\MediaRenderBuilder;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Builds the materials-page fabric collection list from taxonomy.
 */
final class FabricCollectionListBuilder {

  /**
   * Constructs a FabricCollectionListBuilder object.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ProductContentBuilder $productContentBuilder,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Build materials-page fabric collection rows from taxonomy.
   *
   * Empty paragraph reference = all published collections.
   *
   * @param string $langcode
   *   Language code.
   * @param \Drupal\paragraphs\ParagraphInterface|null $paragraph
   *   Optional fabric_collection_list paragraph with an editor selection.
   *
   * @return array<int, array{
   *   id: string,
   *   kicker: string,
   *   name: string,
   *   props: array<int, string>,
   *   swatches: array<int, array{markup: mixed, caption: string, full: string, alt: string}>
   *   }>
   *   Collection rows with every referenced swatch.
   */
  public function build(string $langcode, ?ParagraphInterface $paragraph = NULL): array {
    $terms = $this->loadCollections($paragraph);
    if ($terms === []) {
      return [];
    }

    $items = [];
    $kicker = (string) $this->stringTranslation->translate("Colecție", [], [
      "context" => "indart",
      "langcode" => $langcode,
    ]);
    foreach ($terms as $term) {
      $mapped = $this->productContentBuilder->mapFabricCollection($term, $langcode);
      if ($mapped === []) {
        continue;
      }
      $swatches = [];
      foreach ((array) ($mapped["swatches"] ?? []) as $swatch) {
        $media = $swatch["media"] ?? NULL;
        if (!$media) {
          continue;
        }
        $swatches[] = [
          "markup" => $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "gallery", [
            "sizes" => "(max-width:750px) 30vw, (max-width:1000px) 22vw, 11.53vw",
            "loading" => "lazy",
            "alt" => (string) ($swatch["alt"] ?? ""),
          ]),
          "caption" => (string) ($swatch["caption"] ?? ""),
          "full" => (string) ($swatch["full"] ?? ""),
          "alt" => (string) ($swatch["alt"] ?? ""),
        ];
      }
      $items[] = [
        "id" => (string) ($mapped["id"] ?? ""),
        "kicker" => $kicker,
        "name" => (string) ($mapped["name"] ?? ""),
        "props" => is_array($mapped["props"] ?? NULL) ? $mapped["props"] : [],
        "swatches" => $swatches,
      ];
    }
    return $items;
  }

  /**
   * Load fabric_collection terms: editor selection, or all published.
   *
   * @return array<int, \Drupal\taxonomy\TermInterface>
   *   Terms in display order.
   */
  private function loadCollections(?ParagraphInterface $paragraph): array {
    if ($paragraph instanceof ParagraphInterface
      && $paragraph->hasField("field_fabric_collections")
      && !$paragraph->get("field_fabric_collections")->isEmpty()) {
      $terms = [];
      foreach ($paragraph->get("field_fabric_collections")->referencedEntities() as $term) {
        if ($term instanceof TermInterface && $term->isPublished()) {
          $terms[] = $term;
        }
      }
      return $terms;
    }

    $ids = $this->entityTypeManager->getStorage("taxonomy_term")->getQuery()
      ->condition("vid", "fabric_collection")
      ->condition("status", 1)
      ->sort("weight", "ASC")
      ->sort("tid", "ASC")
      ->accessCheck(TRUE)
      ->execute();
    if ($ids === []) {
      return [];
    }

    $terms = [];
    foreach ($this->entityTypeManager->getStorage("taxonomy_term")->loadMultiple($ids) as $term) {
      if ($term instanceof TermInterface) {
        $terms[] = $term;
      }
    }
    return $terms;
  }

}
