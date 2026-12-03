<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\views\Views;

/**
 * Builds product content payloads independent of theme rendering.
 */
final class ProductContentBuilder {

  /**
   * Constructs a ProductContentBuilder object.
   */
  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly FileSystemInterface $fileSystem,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Build spec rows with default option highlighting.
   *
   * @return array<int, array{label: string, values: array<int, array{text: string, is_default: bool}>}>
   *   Specs rows.
   */
  public function buildSpecs(NodeInterface $node, string $langcode): array {
    if (!$node->hasField("field_specs") || $node->get("field_specs")->isEmpty()) {
      return [];
    }

    $rows = [];
    foreach ($node->get("field_specs")->referencedEntities() as $paragraph) {
      $item = $this->translate($paragraph, $langcode);
      $label = trim((string) ($item->get("field_label")->value ?? ""));
      $rawValue = trim((string) ($item->get("field_value")->value ?? ""));
      if (str_starts_with($langcode, "ru")) {
        if (mb_strtolower($label) === "наполнение") {
          $label = "Наполнитель";
        }
        if (mb_strtolower($label) === "основание" && mb_strtolower($rawValue) === "ортопедическое основание") {
          $rawValue = "ортопедическая решётка";
        }
      }
      if ($label === "" && $rawValue === "") {
        continue;
      }

      $parts = preg_split("/\\s*,\\s*/u", $rawValue) ?: [];
      $values = [];
      $defaultIndex = 0;
      if ($item->hasField("field_default_option_index")) {
        $defaultIndex = max(0, (int) ($item->get("field_default_option_index")->value ?? 0));
      }
      $alwaysAvailable = in_array(mb_strtolower($label), ["picioare", "ножки"], TRUE);
      if (count($parts) <= 1) {
        $values[] = [
          "text" => $rawValue,
          "is_default" => TRUE,
        ];
      }
      else {
        foreach ($parts as $index => $part) {
          $valueText = trim((string) $part);
          if ($valueText === "") {
            continue;
          }
          $values[] = [
            "text" => $valueText,
            "is_default" => $alwaysAvailable || $index === $defaultIndex,
          ];
        }
      }

      $rows[] = [
        "label" => $label,
        "values" => $this->normalizeSpecValues($label, $values),
      ];
    }
    return $rows;
  }

  /**
   * Normalize edge-case rows to match approved display semantics.
   *
   * @param string $label
   *   Spec row label.
   * @param array<int, array{text: string, is_default: bool}> $values
   *   Row values.
   *
   * @return array<int, array{text: string, is_default: bool}>
   *   Normalized values.
   */
  private function normalizeSpecValues(string $label, array $values): array {
    if (!in_array(mb_strtolower($label), ["cadru", "каркас"], TRUE) || count($values) < 3) {
      return $values;
    }
    $default = $values[0]["text"] ?? "";
    $off = [];
    foreach (array_slice($values, 1) as $value) {
      $text = trim((string) ($value["text"] ?? ""));
      if ($text !== "") {
        $off[] = $text;
      }
    }
    if ($default === "" || $off === []) {
      return $values;
    }
    return [
      ["text" => $default, "is_default" => TRUE],
      ["text" => implode(" / ", $off), "is_default" => FALSE],
    ];
  }

  /**
   * Build variant payload and resolve media references.
   *
   * @return array<int, array{
   *   variant_id: int,
   *   name: string,
   *   dimensions: string,
   *   price: float,
   *   old_price: float,
   *   discount: ?int,
   *   image_media: object|null,
   *   image_alt: string,
   *   price_display: string,
   *   old_price_display: string,
   *   erp_item_code: string
   *   }>
   *   Variant payload.
   */
  public function buildVariants(NodeInterface $node, string $langcode): array {
    if (!$node->hasField("field_variants")) {
      return [];
    }

    $variants = [];
    foreach ($node->get("field_variants")->referencedEntities() as $paragraph) {
      $sourceParagraph = $paragraph->getUntranslated();
      $item = $this->translate($paragraph, $langcode);

      $price = $this->numericValue((string) $item->get("field_price")->value);
      $oldPrice = $this->numericValue((string) $item->get("field_old_price")->value);
      if ($price <= 0) {
        $price = $this->numericValue((string) $sourceParagraph->get("field_price")->value);
      }
      if ($oldPrice <= 0) {
        $oldPrice = $this->numericValue((string) $sourceParagraph->get("field_old_price")->value);
      }
      $discount = NULL;
      if ($oldPrice > 0 && $oldPrice > $price) {
        $discount = (int) round((($oldPrice - $price) / $oldPrice) * 100);
      }

      $mediaSource = $item;
      if ((!$mediaSource->hasField("field_image") || $mediaSource->get("field_image")->isEmpty())
        && $sourceParagraph->hasField("field_image") && !$sourceParagraph->get("field_image")->isEmpty()) {
        $mediaSource = $sourceParagraph;
      }
      $imageMedia = NULL;
      if ($mediaSource->hasField("field_image") && !$mediaSource->get("field_image")->isEmpty()) {
        $imageMedia = $mediaSource->get("field_image")->entity;
      }

      $variantName = trim((string) $item->get("field_name")->value);
      // Alt comes from the variant itself; no product-type word is hardcoded.
      $title = trim((string) $node->label());
      $imageAlt = $variantName === ""
        ? $title
        : (($title !== "" && mb_stripos($variantName, $title) === FALSE) ? "{$title} – {$variantName}" : $variantName);
      $shortLabel = $this->variantText($item, $sourceParagraph, "field_short_label");
      $optionLabel = $this->variantText($item, $sourceParagraph, "field_option_label");

      $isDefault = FALSE;
      if ($item->hasField("field_is_default") && !$item->get("field_is_default")->isEmpty()) {
        $isDefault = (bool) $item->get("field_is_default")->value;
      }
      $variants[] = [
        "variant_id" => (int) $paragraph->id(),
        "is_default" => $isDefault,
        "name" => $variantName,
        "short_label" => $shortLabel !== "" ? $shortLabel : $variantName,
        "option_label" => $optionLabel !== "" ? $optionLabel : $variantName,
        "dimensions" => trim((string) $item->get("field_dimensions")->value),
        "price" => $price,
        "old_price" => $oldPrice,
        "discount" => $discount,
        "image_media" => $imageMedia,
        "image_alt" => $imageAlt,
        "price_display" => $this->priceDisplay($price, $langcode),
        "old_price_display" => $this->priceDisplay($oldPrice, $langcode),
        "erp_item_code" => trim((string) ($item->get("field_erp_item_code")->value ?? "")),
      ];
    }

    return $variants;
  }

  /**
   * Text of a variant field, falling back to the untranslated paragraph.
   */
  private function variantText(object $item, object $source, string $field): string {
    foreach ([$item, $source] as $paragraph) {
      if ($paragraph->hasField($field) && !$paragraph->get($field)->isEmpty()) {
        return trim((string) $paragraph->get($field)->value);
      }
    }
    return "";
  }

  /**
   * Build project slide source payload from refs or category fallback view.
   *
   * @return array<int, array{
   *   media: object,
   *   full: string,
   *   alt: string,
   *   title: string,
   *   description: string
   *   }>
   *   Project media payload.
   */
  public function buildProjectMedia(NodeInterface $node, string $langcode): array {
    $projects = [];
    if ($node->hasField("field_projects") && !$node->get("field_projects")->isEmpty()) {
      $projects = $node->get("field_projects")->referencedEntities();
    }
    elseif ($node->hasField("field_category") && !$node->get("field_category")->isEmpty()) {
      $view = Views::getView("projects");
      if ($view) {
        $view->setDisplay("block_by_category");
        $view->setArguments([(string) $node->get("field_category")->target_id]);
        $view->execute();
        foreach ($view->result as $row) {
          if (isset($row->_entity) && $row->_entity instanceof NodeInterface) {
            $projects[] = $row->_entity;
          }
        }
      }
    }

    $items = [];
    foreach ($projects as $project) {
      $entity = $project->hasTranslation($langcode) ? $project->getTranslation($langcode) : $project;
      if (!$entity->hasField("field_images") || $entity->get("field_images")->isEmpty()) {
        continue;
      }

      foreach ($entity->get("field_images")->referencedEntities() as $media) {
        if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
          continue;
        }
        $media = $this->translate($media, $langcode);
        $imageItem = $media->get("field_media_image")->first();
        $file = $imageItem?->entity;
        if (!$file || !method_exists($file, "getFileUri")) {
          continue;
        }
        $fullUrl = $this->resolveFullImageUrl((string) $file->getFileUri());
        if ($fullUrl === "") {
          continue;
        }

        $items[] = [
          "media" => $media,
          "full" => $fullUrl,
          "alt" => trim((string) ($imageItem->alt ?? "")),
          "title" => $media->hasField("field_proj_caption_title") ? trim((string) ($media->get("field_proj_caption_title")->value ?? "")) : "",
          "description" => $media->hasField("field_proj_caption_desc") ? trim((string) ($media->get("field_proj_caption_desc")->value ?? "")) : "",
        ];
      }
    }

    return $items;
  }

  /**
   * Build fabric groups payload from referenced fabric collections.
   *
   * @return array<int, array{
   *   id: string,
   *   name: string,
   *   props: array<int, string>,
   *   swatches: array<int, array{media: object, caption: string, alt: string, full: string}>
   *   }>
   *   Fabric group payload.
   */
  public function buildFabrics(NodeInterface $node, string $langcode): array {
    if (!$node->hasField("field_fabric_collections") || $node->get("field_fabric_collections")->isEmpty()) {
      return [];
    }

    $items = [];
    foreach ($node->get("field_fabric_collections")->referencedEntities() as $term) {
      $mapped = $this->mapFabricCollection($term, $langcode);
      if ($mapped !== []) {
        $items[] = $mapped;
      }
    }

    return $items;
  }

  /**
   * Map one fabric_collection term into the product/materials payload.
   *
   * @param object $term
   *   The fabric_collection taxonomy term.
   * @param string $langcode
   *   Language code.
   *
   * @return array{
   *   id: string,
   *   name: string,
   *   props: array<int, string>,
   *   swatches: array<int, array{media: object, caption: string, alt: string, full: string}>
   *   }
   *   Mapped collection, or empty when the term has no displayable name.
   */
  public function mapFabricCollection(object $term, string $langcode): array {
    $sourceTerm = method_exists($term, "getUntranslated") ? $term->getUntranslated() : $term;
    $entity = $this->translate($term, $langcode);
    $collectionName = trim((string) $entity->label());
    if ($collectionName === "") {
      return [];
    }

    $swatches = [];
    $swatchSource = $entity;
    if ((!$swatchSource->hasField("field_swatches") || $swatchSource->get("field_swatches")->isEmpty())
      && $sourceTerm->hasField("field_swatches") && !$sourceTerm->get("field_swatches")->isEmpty()) {
      $swatchSource = $sourceTerm;
    }
    if ($swatchSource->hasField("field_swatches") && !$swatchSource->get("field_swatches")->isEmpty()) {
      $swatchIndex = 1;
      foreach ($swatchSource->get("field_swatches")->referencedEntities() as $swatch) {
        $swatchMedia = NULL;
        $swatchCaption = "";
        $swatchCode = "";
        if ($swatch instanceof ParagraphInterface) {
          $sourceSwatch = $swatch->getUntranslated();
          $swatchEntity = $this->translate($swatch, $langcode);
          $mediaSource = $swatchEntity;
          if ((!$mediaSource->hasField("field_media") || $mediaSource->get("field_media")->isEmpty())
            && $sourceSwatch->hasField("field_media") && !$sourceSwatch->get("field_media")->isEmpty()) {
            $mediaSource = $sourceSwatch;
          }
          $swatchMedia = $mediaSource->hasField("field_media") ? $mediaSource->get("field_media")->entity : NULL;
          $swatchCaption = trim((string) ($swatchEntity->get("field_name")->value ?? ""));
          if ($sourceSwatch->hasField("field_code")) {
            $swatchCode = trim((string) ($sourceSwatch->get("field_code")->value ?? ""));
          }
        }
        else {
          $swatchMedia = $swatch;
        }
        if (!$swatchMedia) {
          $swatchIndex++;
          continue;
        }

        if ($swatchCaption !== "" && preg_match('/(\.webp|362318_|shade)/i', $swatchCaption)) {
          $swatchCaption = "";
        }
        $displayCaption = $swatchCaption !== ""
          ? $swatchCaption
          : $this->swatchFallbackCaption($collectionName, $swatchCode, $swatchIndex);

        $swatches[] = [
          "media" => $swatchMedia,
          "caption" => $displayCaption,
          "alt" => $displayCaption,
          "full" => $this->mediaFullUrl($swatchMedia),
        ];
        $swatchIndex++;
      }
    }

    return [
      "id" => Html::getId($collectionName),
      "name" => $collectionName,
      "props" => $this->buildFabricProperties($entity, $langcode),
      "swatches" => $swatches,
    ];
  }

  /**
   * Lowest published variant price on a product.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Product node.
   *
   * @return float
   *   Minimum variant price, or 0 when none exist.
   */
  public function minVariantPrice(NodeInterface $node): float {
    $node = $node->getUntranslated();
    $min = 0.0;
    if (!$node->hasField("field_variants") || $node->get("field_variants")->isEmpty()) {
      return $min;
    }
    foreach ($node->get("field_variants")->referencedEntities() as $paragraph) {
      $item = $this->translate($paragraph, $node->language()->getId());
      if (!$item->hasField("field_price")) {
        continue;
      }
      $price = $this->numericValue((string) ($item->get("field_price")->value ?? ""));
      if ($price <= 0 && method_exists($paragraph, "getUntranslated")) {
        $source = $paragraph->getUntranslated();
        $price = $this->numericValue((string) ($source->get("field_price")->value ?? ""));
      }
      if ($price <= 0) {
        continue;
      }
      if ($min <= 0 || $price < $min) {
        $min = $price;
      }
    }
    return $min;
  }

  /**
   * Resolve translated entity using repository context.
   */
  private function translate(object $entity, string $langcode): object {
    return $this->entityRepository->getTranslationFromContext($entity, $langcode);
  }

  /**
   * Parse numeric string into decimal.
   */
  private function numericValue(string $raw): float {
    $normalized = str_replace(["\xc2\xa0", " "], "", $raw);
    $normalized = str_replace(",", ".", $normalized);
    $normalized = preg_replace("/[^0-9.\\-]/", "", $normalized) ?: "0";
    return (float) $normalized;
  }

  /**
   * Format price in display style.
   */
  private function priceDisplay(float $amount, string $langcode): string {
    if ($amount <= 0) {
      return "";
    }
    $currency = $langcode === "ru" ? "лей" : "lei";
    return number_format((float) round($amount), 0, ".", " ") . " " . $currency;
  }

  /**
   * Resolve local media URL.
   */
  private function resolveFullImageUrl(string $uri): string {
    $realpath = $this->fileSystem->realpath($uri);
    if (is_string($realpath) && is_file($realpath)) {
      return $this->fileUrlGenerator->generateString($uri);
    }
    return "";
  }

  /**
   * Frontend caption when the shade name is empty (admin keeps the field blank).
   */
  private function swatchFallbackCaption(string $collectionName, string $code, int $index): string {
    $suffix = $code !== "" ? $code : sprintf("%02d", $index);
    return $collectionName . " · " . $suffix;
  }

  /**
   * Original file URL for a media image, if the file exists locally.
   */
  private function mediaFullUrl(object $media): string {
    if (!method_exists($media, "hasField")
      || !$media->hasField("field_media_image")
      || $media->get("field_media_image")->isEmpty()) {
      return "";
    }
    $file = $media->get("field_media_image")->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return "";
    }
    return $this->resolveFullImageUrl((string) $file->getFileUri());
  }

  /**
   * Build fabric property lines from structured and fallback fields.
   *
   * @return array<int, string>
   *   Normalized property lines.
   */
  private function buildFabricProperties(object $entity, string $langcode): array {
    $props = [];
    if ($entity->hasField("field_properties") && !$entity->get("field_properties")->isEmpty()) {
      foreach ($entity->get("field_properties")->getValue() as $propertyItem) {
        $propertyText = trim((string) ($propertyItem["value"] ?? ""));
        if ($propertyText === "") {
          continue;
        }
        foreach (preg_split("/(?:\\r\\n|\\r|\\n|;)/u", $propertyText) ?: [] as $line) {
          $clean = trim((string) $line);
          if ($clean !== "") {
            $props[] = $clean;
          }
        }
      }
    }
    if ($props !== []) {
      return $props;
    }

    $martindale = (int) ($entity->get("field_martindale")->value ?? 0);
    if ($martindale > 0) {
      $props[] = (string) $this->stringTranslation->translate("Test Martindale: @value", [
        "@value" => number_format($martindale, 0, ".", " "),
      ], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
    }

    $fabricType = trim((string) ($entity->get("field_fabric_type")->value ?? ""));
    if ($fabricType !== "") {
      $props[] = (string) $this->stringTranslation->translate("Type: @type", ["@type" => $fabricType], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
    }

    $colorsCount = (int) ($entity->get("field_colors_count")->value ?? 0);
    if ($colorsCount > 0) {
      $props[] = (string) $this->stringTranslation->translate("Rich color palette: @count options", ["@count" => $colorsCount], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
    }

    return $props;
  }

}
