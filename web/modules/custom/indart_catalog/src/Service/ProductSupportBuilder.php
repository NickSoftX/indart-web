<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityFormBuilderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;

/**
 * Builds reusable product support payloads (video/order form).
 */
final class ProductSupportBuilder implements TrustedCallbackInterface {

  public function __construct(
    private readonly EntityFormBuilderInterface $entityFormBuilder,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly FileSystemInterface $fileSystem,
    private readonly TranslationInterface $stringTranslation,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['buildOrderFormLazy'];
  }

  /**
   * Build local payload for product video media.
   *
   * @return array{youtube_id: string, poster_url: string, title: string}
   *   Video payload.
   */
  public function buildVideoPayload(NodeInterface $node, string $langcode): array {
    if (!$node->hasField("field_video") || $node->get("field_video")->isEmpty()) {
      return $this->emptyVideoPayload();
    }

    $media = $node->get("field_video")->entity;
    if (!$media) {
      return $this->emptyVideoPayload();
    }
    if ($media->hasTranslation($langcode)) {
      $media = $media->getTranslation($langcode);
    }

    $videoUrl = trim((string) ($media->get("field_media_oembed_video")->value ?? ""));
    $youtubeId = $this->extractYoutubeId($videoUrl);
    $poster = "";

    if ($media->hasField("thumbnail") && !$media->get("thumbnail")->isEmpty()) {
      $thumbFile = $media->get("thumbnail")->entity;
      $thumbUri = is_object($thumbFile) && method_exists($thumbFile, "getFileUri") ? (string) $thumbFile->getFileUri() : "";
      if ($thumbUri !== "" && $this->fileExistsLocally($thumbUri)) {
        $poster = $this->fileUrlGenerator->generateString($thumbUri);
      }
    }
    return [
      "youtube_id" => $youtubeId,
      "poster_url" => $poster,
      "title" => (string) $this->stringTranslation->translate("Video review"),
    ];
  }

  /**
   * Build order webform render array prefilled with page context.
   */
  public function buildOrderForm(NodeInterface $node, string $langcode, string $source): array {
    return [
      '#lazy_builder' => [
        'indart_catalog.product_support_builder:buildOrderFormLazy',
        [(string) $node->id(), $langcode, $source],
      ],
      '#create_placeholder' => TRUE,
      '#cache' => [
        'tags' => [
          'node:' . $node->id(),
          'webform:comanda',
          'config:webform.webform.comanda',
        ],
        'contexts' => ['languages:language_interface', 'user.roles:authenticated'],
        'max-age' => Cache::PERMANENT,
      ],
    ];
  }

  /**
   * Build the order form outside the cacheable page shell.
   *
   * @return array<string, mixed>
   *   Form render array.
   */
  public function buildOrderFormLazy(string $nodeId, string $langcode, string $source): array {
    $node = $this->entityTypeManager->getStorage('node')->load($nodeId);
    if (!$node instanceof NodeInterface) {
      return [];
    }
    if ($node->hasTranslation($langcode)) {
      $node = $node->getTranslation($langcode);
    }
    return $this->buildOrderFormNow($node, $langcode, $source);
  }

  /**
   * @return array<string, mixed>
   *   Form render array.
   */
  private function buildOrderFormNow(NodeInterface $node, string $langcode, string $source): array {
    $webform = Webform::load("comanda");
    if (!$webform) {
      return [];
    }

    $submission = WebformSubmission::create([
      "webform_id" => "comanda",
      "langcode" => $langcode,
      "entity_type" => $node->getEntityTypeId(),
      "entity_id" => $node->id(),
    ]);
    $typeLabel = "";
    if ($node->hasField("field_product_type") && !$node->get("field_product_type")->isEmpty()) {
      $typeEntity = $node->get("field_product_type")->entity;
      if ($typeEntity && $typeEntity->hasTranslation($langcode)) {
        $typeEntity = $typeEntity->getTranslation($langcode);
      }
      $typeLabel = trim((string) ($typeEntity?->label() ?? ""));
    }
    $productTitle = trim((string) $node->label());
    $productLabel = trim($typeLabel !== "" ? $typeLabel . " " . $productTitle : $productTitle);

    $defaultVariant = $this->defaultVariant($node, $langcode);
    $defaultFabric = $this->defaultFabric($node, $langcode);
    $summary = $this->productSummary($productTitle, $defaultVariant["label"], $defaultFabric, $defaultVariant["price_display"]);

    $submission->setData([
      "product" => $summary !== "" ? $summary : $productLabel,
      "variant_id" => $defaultVariant["id"],
      "fabric" => $defaultFabric,
    ]);

    $form = $this->entityFormBuilder->getForm($submission, "add");
    if (!is_array($form)) {
      return [];
    }

    indart_site_normalize_lead_webform_form($form, "comanda", $langcode, $source);
    $form["#attributes"] = is_array($form["#attributes"] ?? NULL) ? $form["#attributes"] : [];
    $form["#attributes"]["class"] = array_values(array_unique(array_merge(
      $form["#attributes"]["class"] ?? [],
      ["order__webform"]
    )));
    indart_site_strip_nameless_hidden_inputs($form);

    return $form;
  }

  /**
   * Build empty video payload structure.
   *
   * @return array{youtube_id: string, poster_url: string, title: string}
   *   Empty payload.
   */
  private function emptyVideoPayload(): array {
    return [
      "youtube_id" => "",
      "poster_url" => "",
      "title" => "",
    ];
  }

  /**
   * Extract YouTube identifier from URL variants.
   */
  private function extractYoutubeId(string $url): string {
    if ($url === "") {
      return "";
    }
    if (preg_match("#(?:youtube\\.com/watch\\?v=|youtu\\.be/|youtube\\.com/embed/)([A-Za-z0-9_-]{6,})#", $url, $matches)) {
      return (string) ($matches[1] ?? "");
    }
    return "";
  }

  /**
   * Verify source file exists for a local file URI.
   */
  private function fileExistsLocally(string $uri): bool {
    $realPath = $this->fileSystem->realpath($uri);
    return is_string($realPath) && $realPath !== "" && is_file($realPath);
  }

  /**
   * Resolve default variant payload for server-side form prefill.
   *
   * @return array{id: string, label: string, price_display: string}
   *   Default variant id, option label and formatted price.
   */
  private function defaultVariant(NodeInterface $node, string $langcode): array {
    $fallback = ["id" => "", "label" => "", "price_display" => ""];
    if (!$node->hasField("field_variants") || $node->get("field_variants")->isEmpty()) {
      return $fallback;
    }
    $candidates = [];
    foreach ($node->get("field_variants")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== "product_variant") {
        continue;
      }
      $variant = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $isDefault = (bool) ($variant->get("field_is_default")->value ?? FALSE);
      $name = trim((string) ($variant->get("field_name")->value ?? ""));
      $label = trim((string) ($variant->get("field_option_label")->value ?? ""));
      if ($label === "") {
        $label = $name;
      }
      $priceRaw = str_replace(",", ".", trim((string) ($variant->get("field_price")->value ?? "")));
      $price = (float) preg_replace('/[^0-9.\-]/', "", $priceRaw);
      $priceDisplay = $price > 0
        ? (string) $this->stringTranslation->translate("@amount lei", [
          "@amount" => number_format($price, 0, ".", " "),
        ], ["context" => "indart", "langcode" => $langcode])
        : "";
      $candidates[] = [
        "id" => (string) $paragraph->id(),
        "label" => $label,
        "price_display" => $priceDisplay,
        "price_value" => $price > 0 ? $price : PHP_FLOAT_MAX,
        "is_default" => $isDefault,
      ];
    }
    if ($candidates === []) {
      return $fallback;
    }
    foreach ($candidates as $candidate) {
      if (!empty($candidate["is_default"])) {
        return [
          "id" => (string) $candidate["id"],
          "label" => (string) $candidate["label"],
          "price_display" => (string) $candidate["price_display"],
        ];
      }
    }
    usort($candidates, static fn(array $a, array $b): int => ($a["price_value"] <=> $b["price_value"]));
    $first = $candidates[0];
    return [
      "id" => (string) $first["id"],
      "label" => (string) $first["label"],
      "price_display" => (string) $first["price_display"],
    ];
  }

  /**
   * Resolve default fabric label from the first collection / last swatch.
   */
  private function defaultFabric(NodeInterface $node, string $langcode): string {
    if (!$node->hasField("field_fabric_collections") || $node->get("field_fabric_collections")->isEmpty()) {
      return "";
    }
    $term = $node->get("field_fabric_collections")->entity;
    if (!$term instanceof TermInterface) {
      return "";
    }
    $term = $term->hasTranslation($langcode) ? $term->getTranslation($langcode) : $term;
    if (!$term->hasField("field_swatches") || $term->get("field_swatches")->isEmpty()) {
      return "";
    }
    $swatches = $term->get("field_swatches")->referencedEntities();
    $swatch = end($swatches);
    if (!$swatch instanceof ParagraphInterface) {
      $swatch = reset($swatches);
    }
    if (!$swatch instanceof ParagraphInterface) {
      return "";
    }
    $swatch = $swatch->hasTranslation($langcode) ? $swatch->getTranslation($langcode) : $swatch;
    $name = trim((string) ($swatch->get("field_name")->value ?? ""));
    $group = trim((string) $term->label());
    if ($name === "") {
      return $group;
    }
    if ($group !== "" && mb_stripos($name, $group) !== 0) {
      return $group . " " . $name;
    }
    return $name;
  }

  private function productSummary(string $title, string $variantLabel, string $fabric, string $priceDisplay): string {
    return implode(" · ", array_values(array_filter([
      trim($title),
      trim($variantLabel),
      trim($fabric),
      trim($priceDisplay),
    ], static fn(string $value): bool => $value !== "")));
  }

}
