<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\node\NodeInterface;

/**
 * Builds media render arrays used by theme preprocessors.
 */
final class MediaRenderBuilder {

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * Build image media render array in current language.
   */
  public function renderMediaMarkup(object $media, string $langcode, ?string $preset = NULL, array $options = []): mixed {
    $media = $this->entityRepository->getTranslationFromContext($media, $langcode);

    if ($preset === NULL || $preset === "") {
      return $this->entityTypeManager->getViewBuilder("media")->view($media, "default");
    }

    $responsiveStyleId = $this->responsiveStyleForPreset($preset);
    if ($responsiveStyleId === NULL) {
      return $this->entityTypeManager->getViewBuilder("media")->view($media, "default");
    }

    $classes = trim((string) ($options["class"] ?? ""));
    return $this->renderResponsiveImageMarkup($media, $langcode, $responsiveStyleId, [
      "picture_class" => trim("indart-media--{$preset} " . $classes),
      "alt" => $options["alt"] ?? NULL,
      "loading" => $options["loading"] ?? "lazy",
      "decoding" => $options["decoding"] ?? "async",
      "fetchpriority" => $options["fetchpriority"] ?? "",
      "img_style" => $options["img_style"] ?? "",
    ]);
  }

  /**
   * Render product hero image with focal-point object-position.
   */
  public function renderProductHeroMarkup(object $media, string $langcode): mixed {
    $media = $this->entityRepository->getTranslationFromContext($media, $langcode);
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return [];
    }
    $item = $media->get("field_media_image")->first();

    $focalPoint = trim((string) ($item->focal_point ?? "50,71"));
    if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)\s*$/', $focalPoint, $matches)) {
      $matches = [0, "50", "71"];
    }
    $posX = max(0, min(100, (float) $matches[1]));
    $posY = max(0, min(100, (float) $matches[2]));

    $markup = $this->renderResponsiveImageMarkup($media, $langcode, "indart_product_hero", [
      "picture_class" => "indart-media--product-hero",
      "loading" => "eager",
      "decoding" => "async",
      "fetchpriority" => "high",
      "img_style" => "object-position:{$posX}% {$posY}%",
    ]);
    if ($markup === []) {
      return $this->renderMediaMarkup($media, $langcode, "product_gallery", [
        "loading" => "eager",
        "fetchpriority" => "high",
        "class" => "indart-media--product-hero",
        "img_style" => "object-position:{$posX}% {$posY}%",
      ]);
    }
    return $markup;
  }

  /**
   * Render hero poster art-direction image.
   */
  public function renderHeroPosterMarkup(object $media, string $langcode): mixed {
    return $this->renderResponsiveImageMarkup($media, $langcode, "indart_hero_poster", [
      "picture_class" => "hero__poster indart-media--hero-poster",
      "loading" => "eager",
      "decoding" => "async",
      "fetchpriority" => "high",
    ]);
  }

  /**
   * Build image payload for media-reference fields.
   *
   * @return array<int, array{markup: mixed, src: string, alt: string}>
   *   Prepared image slides.
   */
  public function mediaItems(NodeInterface $node, string $fieldName, string $langcode, string $preset, string $sizes): array {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return [];
    }

    $items = [];
    foreach ($node->get($fieldName)->referencedEntities() as $delta => $media) {
      $entity = $this->entityRepository->getTranslationFromContext($media, $langcode);
      if (!$entity->hasField("field_media_image") || $entity->get("field_media_image")->isEmpty()) {
        continue;
      }
      $imageItem = $entity->get("field_media_image")->first();
      $file = $imageItem?->entity;
      if (!$file) {
        continue;
      }
      if (!$this->fileEntityExistsLocally($file)) {
        continue;
      }
      $fullUrl = $this->fileUrlGenerator->generateString($file->getFileUri());
      $items[] = [
        "markup" => $this->renderMediaMarkup($entity, $langcode, $preset, [
          "sizes" => $sizes,
          "loading" => $delta === 0 ? "eager" : "lazy",
          "fetchpriority" => $delta === 0 ? "high" : "",
        ]),
        "src" => $fullUrl,
        "alt" => trim((string) ($imageItem->alt ?? "")),
      ];
    }

    return $items;
  }

  /**
   * Build AVIF srcset by mapping WebP style URLs to sibling AVIF styles.
   */
  public function buildAvifSrcsetFromWebp(string $webpSrcset, string $sourceUri): string {
    if ($webpSrcset === "") {
      return "";
    }

    $styleStorage = $this->entityTypeManager->getStorage("image_style");
    $candidates = array_filter(array_map("trim", explode(",", $webpSrcset)));
    $rebuilt = [];

    foreach ($candidates as $candidate) {
      if (!preg_match('/^(\S+)(?:\s+(.+))?$/', $candidate, $match)) {
        continue;
      }
      $url = html_entity_decode((string) ($match[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
      $descriptor = trim((string) ($match[2] ?? ""));
      if ($url === "" || !preg_match('#/styles/([^/]+)/#', $url, $styleMatch)) {
        continue;
      }
      $webpStyleId = (string) ($styleMatch[1] ?? "");
      if (!str_contains($webpStyleId, "_webp")) {
        continue;
      }
      $avifStyleId = str_replace("_webp", "_avif", $webpStyleId);
      $effectiveSourceUri = $sourceUri !== "" ? $sourceUri : $this->sourceUriFromStyledUrl($url);
      if ($effectiveSourceUri === "") {
        continue;
      }
      $avifStyle = $styleStorage->load($avifStyleId);
      if (!$avifStyle || !method_exists($avifStyle, "buildUrl")) {
        continue;
      }
      $avifUrl = (string) $avifStyle->buildUrl($effectiveSourceUri);
      if ($avifUrl === "") {
        continue;
      }
      $avifUrl = $this->normalizeLocalUrl($avifUrl);
      $rebuilt[] = $descriptor !== "" ? "{$avifUrl} {$descriptor}" : $avifUrl;
    }

    return implode(", ", $rebuilt);
  }

  /**
   * Remove srcset candidates that would require upscaling beyond source width.
   */
  public function filterSrcsetBySourceWidth(string $srcset, string $sourceUri): string {
    $srcset = trim($srcset);
    if ($srcset === "") {
      return "";
    }

    if (trim($sourceUri) === "") {
      $firstCandidate = trim((string) explode(",", $srcset)[0]);
      if ($firstCandidate !== "" && preg_match('/^(\S+)/', $firstCandidate, $match)) {
        $derivedSourceUri = $this->sourceUriFromStyledUrl(html_entity_decode((string) ($match[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
        if ($derivedSourceUri !== "") {
          $sourceUri = $derivedSourceUri;
        }
      }
    }

    $sourceWidth = $this->imageWidthFromUri($sourceUri);
    if ($sourceWidth <= 0) {
      return $srcset;
    }

    $candidates = array_filter(array_map("trim", explode(",", $srcset)));
    $filtered = [];
    foreach ($candidates as $candidate) {
      if (!preg_match('/^(\S+)(?:\s+(.+))?$/', $candidate, $match)) {
        continue;
      }
      $url = html_entity_decode((string) ($match[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
      $descriptor = trim((string) ($match[2] ?? ""));
      $descriptorWidth = 0;
      if ($descriptor !== "" && preg_match('/^(\d+)w$/i', $descriptor, $descriptorMatch)) {
        $descriptorWidth = (int) ($descriptorMatch[1] ?? 0);
      }

      if ($descriptorWidth > 0 && $descriptorWidth > $sourceWidth) {
        continue;
      }

      $filtered[] = $descriptor !== "" ? "{$url} {$descriptor}" : $url;
    }

    if ($filtered === []) {
      return "";
    }

    return implode(", ", array_values(array_unique($filtered)));
  }

  /**
   * Resolve the largest-width candidate URL from a srcset string.
   */
  public function maxCandidateUrlFromSrcset(string $srcset): string {
    $srcset = trim($srcset);
    if ($srcset === "") {
      return "";
    }

    $selectedUrl = "";
    $selectedWidth = 0;
    foreach (array_filter(array_map("trim", explode(",", $srcset))) as $candidate) {
      if (!preg_match('/^(\S+)(?:\s+(.+))?$/', $candidate, $match)) {
        continue;
      }
      $url = html_entity_decode((string) ($match[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
      if ($url === "") {
        continue;
      }
      $descriptor = trim((string) ($match[2] ?? ""));
      $width = 0;
      if ($descriptor !== "" && preg_match('/^(\d+)w$/i', $descriptor, $descriptorMatch)) {
        $width = (int) ($descriptorMatch[1] ?? 0);
      }
      if ($width >= $selectedWidth) {
        $selectedWidth = $width;
        $selectedUrl = $url;
      }
      elseif ($selectedUrl === "") {
        $selectedUrl = $url;
      }
    }

    return $selectedUrl;
  }

  /**
   * Build a normalized relative URL from a local stream-wrapper URI.
   */
  public function sourceUrlFromUri(string $uri): string {
    $uri = trim($uri);
    if ($uri === "") {
      return "";
    }
    try {
      $url = $this->fileUrlGenerator->generateString($uri);
    }
    catch (\Throwable) {
      return "";
    }
    return $this->normalizeLocalUrl($url);
  }

  /**
   * Expose styled-URL to source URI derivation for preprocess consumers.
   */
  public function sourceUriFromStyledCandidate(string $styledUrl): string {
    return $this->sourceUriFromStyledUrl($styledUrl);
  }

  /**
   * Resolve intrinsic width for a local source URI.
   */
  public function sourceWidthFromUri(string $uri): int {
    return $this->imageWidthFromUri($uri);
  }

  /**
   * Resolve responsive image style id by logical preset.
   */
  private function responsiveStyleForPreset(string $preset): ?string {
    static $map = [
      "promo_card" => "indart_promo_card",
      "category_card" => "indart_category_card",
      "gallery" => "indart_gallery",
      "product_gallery" => "indart_product_gallery",
      "cf_slider" => "indart_cf_slider",
      "cf_grid" => "indart_cf_grid",
      "cf_image_text" => "indart_cf_image_text",
      "variant_card" => "indart_variant_card",
      "project_portrait" => "indart_project_portrait",
      "thumbnail" => "indart_thumbnail",
      "logo" => "indart_logo",
      "hero_poster" => "indart_hero_poster",
      "product_hero" => "indart_product_hero",
    ];
    return $map[$preset] ?? NULL;
  }

  /**
   * Render responsive image markup for media image fields.
   */
  private function renderResponsiveImageMarkup(object $media, string $langcode, string $responsiveStyleId, array $options = []): array {
    $media = $this->entityRepository->getTranslationFromContext($media, $langcode);
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return [];
    }
    $item = $media->get("field_media_image")->first();
    $file = $item?->entity;
    if (!$file) {
      return [];
    }

    $externalFallbackStyles = [
      "indart_gallery",
      "indart_product_gallery",
      "indart_project_portrait",
      "indart_product_hero",
      "indart_variant_card",
    ];
    if (in_array($responsiveStyleId, $externalFallbackStyles, TRUE) && !$this->fileEntityExistsLocally($file)) {
      return [];
    }

    $alt = trim((string) ($options["alt"] ?? (string) ($item->alt ?? "")));
    $attributes = [
      "class" => ["indart-media__img"],
      "alt" => $alt,
      "loading" => (string) ($options["loading"] ?? "lazy"),
      "decoding" => (string) ($options["decoding"] ?? "async"),
    ];
    $fetchpriority = trim((string) ($options["fetchpriority"] ?? ""));
    if ($fetchpriority !== "") {
      $attributes["fetchpriority"] = $fetchpriority;
    }
    $imgStyle = trim((string) ($options["img_style"] ?? ""));
    if ($imgStyle !== "") {
      $attributes["style"] = $imgStyle;
    }

    $pictureClass = trim("indart-media " . (string) ($options["picture_class"] ?? ""));
    $build = [
      "#type" => "responsive_image",
      "#responsive_image_style_id" => $responsiveStyleId,
      "#uri" => $file->getFileUri(),
      "#attributes" => $attributes,
    ];
    if ($pictureClass === "") {
      return $build;
    }

    return [
      "#type" => "container",
      "#attributes" => [
        "class" => preg_split('/\s+/', $pictureClass, -1, PREG_SPLIT_NO_EMPTY) ?: [],
      ],
      "image" => $build,
    ];
  }

  /**
   * Check if file entity points to locally available file.
   */
  private function fileEntityExistsLocally(object $file): bool {
    if (!method_exists($file, "getFileUri")) {
      return FALSE;
    }
    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return FALSE;
    }
    $realpath = $this->fileSystem->realpath($uri);
    return is_string($realpath) && is_file($realpath);
  }

  /**
   * Rebuild source file URI from a styled image URL candidate.
   */
  private function sourceUriFromStyledUrl(string $styledUrl): string {
    if (!preg_match('#/public/(.+?)(?:\?(?:.*))?$#', $styledUrl, $match)) {
      return "";
    }
    $rawPath = html_entity_decode((string) ($match[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    if ($rawPath === "") {
      return "";
    }

    $withoutDerivativeExt = preg_replace('/\.(webp|avif)$/i', "", $rawPath);
    $candidates = array_values(array_unique(array_filter([
      $rawPath,
      is_string($withoutDerivativeExt) ? $withoutDerivativeExt : "",
    ])));
    foreach ($candidates as $candidatePath) {
      $uri = "public://{$candidatePath}";
      if ($this->publicUriExists($uri)) {
        return $uri;
      }
    }

    if (is_string($withoutDerivativeExt) && $withoutDerivativeExt !== "") {
      return "public://{$withoutDerivativeExt}";
    }
    return "";
  }

  /**
   * Check whether a public URI resolves to a local file.
   */
  private function publicUriExists(string $uri): bool {
    if ($uri === "") {
      return FALSE;
    }
    $realpath = $this->fileSystem->realpath($uri);
    return is_string($realpath) && is_file($realpath);
  }

  /**
   * Resolve intrinsic image width from local URI.
   */
  private function imageWidthFromUri(string $uri): int {
    $uri = trim($uri);
    if ($uri === "") {
      return 0;
    }
    $realpath = $this->fileSystem->realpath($uri);
    if (!is_string($realpath) || !is_file($realpath)) {
      return 0;
    }
    $info = @getimagesize($realpath);
    if (!is_array($info)) {
      return 0;
    }
    $width = isset($info[0]) ? (int) $info[0] : 0;
    return $width > 0 ? $width : 0;
  }

  /**
   * Normalize generated internal URLs to relative paths for CDN/proxy safety.
   */
  private function normalizeLocalUrl(string $url): string {
    $url = trim($url);
    if ($url === "" || str_starts_with($url, "/")) {
      return $url;
    }
    if (!preg_match('#^https?://#i', $url)) {
      return $url;
    }

    try {
      return $this->fileUrlGenerator->transformRelative($url);
    }
    catch (\Throwable) {
      return $url;
    }
  }

}
