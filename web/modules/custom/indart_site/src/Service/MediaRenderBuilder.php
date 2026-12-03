<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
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
    private readonly TranslationInterface $stringTranslation,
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
      "alt_fallback" => $options["alt_fallback"] ?? "",
      "loading" => $options["loading"] ?? "lazy",
      "decoding" => $options["decoding"] ?? "async",
      "fetchpriority" => $options["fetchpriority"] ?? "",
      "img_style" => $options["img_style"] ?? "",
      "sizes" => $options["sizes"] ?? "",
    ]);
  }

  /**
   * Render product hero image with focal-point object-position.
   */
  public function renderProductHeroMarkup(object $media, string $langcode, string $altFallback = ""): mixed {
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
      "alt_fallback" => $altFallback,
      "img_style" => "object-position:{$posX}% {$posY}%",
    ]);
    if ($markup === []) {
      return $this->renderMediaMarkup($media, $langcode, "product_gallery", [
        "alt_fallback" => $altFallback,
        "loading" => "eager",
        "fetchpriority" => "high",
        "class" => "indart-media--product-hero",
        "img_style" => "object-position:{$posX}% {$posY}%",
      ]);
    }
    return $markup;
  }

  /**
   * Render a single <img> (no picture wrapper) so pixel-diff matches the prototype.
   *
   * @return array<string, mixed>
   *   Render array for a plain img, or empty array.
   */
  public function renderPlainImageMarkup(object $media, string $langcode, array $options = []): array {
    $media = $this->entityRepository->getTranslationFromContext($media, $langcode);
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return [];
    }
    $item = $media->get("field_media_image")->first();
    $file = $item?->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return [];
    }
    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return [];
    }

    $alt = trim((string) ($options["alt"] ?? (string) ($item->alt ?? "")));
    if ($alt === "") {
      $alt = trim((string) ($options["alt_fallback"] ?? ""));
    }
    if ($alt === "") {
      $alt = trim((string) $media->label());
    }

    $attributes = [
      "src" => $this->fileUrlGenerator->generateString($uri),
      "alt" => $alt,
      "class" => ["indart-media__img"],
      "loading" => (string) ($options["loading"] ?? "lazy"),
      "decoding" => (string) ($options["decoding"] ?? "async"),
    ];
    $fetchpriority = trim((string) ($options["fetchpriority"] ?? ""));
    if ($fetchpriority !== "") {
      $attributes["fetchpriority"] = $fetchpriority;
    }

    return [
      "#type" => "html_tag",
      "#tag" => "img",
      "#attributes" => $attributes,
    ];
  }

  /**
   * Render a compact icon image from media, without responsive-image wrappers.
   *
   * @return array<string, mixed>
   *   Render array for a small inline img, or empty array.
   */
  public function renderIconMarkup(object $media, string $langcode): array {
    $media = $this->entityRepository->getTranslationFromContext($media, $langcode);
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return [];
    }
    $item = $media->get("field_media_image")->first();
    $file = $item?->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return [];
    }
    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return [];
    }

    $alt = trim((string) ($item->alt ?? ""));
    if ($alt === "") {
      $alt = trim((string) $media->label());
    }

    return [
      "#type" => "html_tag",
      "#tag" => "img",
      "#attributes" => [
        "src" => $this->fileUrlGenerator->generateString($uri),
        "alt" => $alt,
        "class" => ["indart-icon"],
        "loading" => "lazy",
        "decoding" => "async",
      ],
    ];
  }

  /**
   * Render hero poster art-direction image.
   */
  public function renderHeroPosterMarkup(object $media, string $langcode, string $pictureClass = "hero__poster indart-media--hero-poster", array $overrides = []): mixed {
    return $this->renderResponsiveImageMarkup($media, $langcode, "indart_hero_poster", [
      "picture_class" => $pictureClass,
      "loading" => (string) ($overrides["loading"] ?? "eager"),
      "decoding" => "async",
      "fetchpriority" => (string) ($overrides["fetchpriority"] ?? "high"),
    ]);
  }

  /**
   * Build image payload for media-reference fields.
   *
   * @return array<int, array{markup: mixed, src: string, alt: string}>
   *   Prepared image slides.
   */
  public function mediaItems(NodeInterface $node, string $fieldName, string $langcode, string $preset, string $sizes, string $altBase = ""): array {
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
      $uri = (string) $file->getFileUri();
      $fullUrl = $this->fileUrlGenerator->generateString($uri);
      $displaySrc = $fullUrl;
      $displaySrcset = "";
      if ($preset === "product_gallery") {
        $candidates = [];
        foreach ([400, 600, 800, 1200] as $width) {
          $style = $this->entityTypeManager->getStorage("image_style")->load("indart_product_gallery_{$width}_webp");
          if (!$style || !method_exists($style, "buildUrl")) {
            continue;
          }
          $url = $style->buildUrl($uri);
          $candidates[] = $url . " " . $width . "w";
          if ($width === 800) {
            $displaySrc = $url;
          }
        }
        $displaySrcset = implode(", ", $candidates);
      }
      // Content images never ship an empty alt: "{title} – imaginea {n}".
      $alt = trim((string) ($imageItem->alt ?? ""));
      $fallback = $altBase !== "" ? (string) $this->stringTranslation->translate("@title – imaginea @n", [
        "@title" => $altBase,
        "@n" => (string) ($delta + 1),
      ], [
        "context" => "indart",
        "langcode" => $langcode,
      ]) : "";
      if ($alt === "") {
        $alt = $fallback;
      }
      $items[] = [
        "media_id" => (int) $entity->id(),
        "fid" => (int) $file->id(),
        "markup" => $this->renderMediaMarkup($entity, $langcode, $preset, [
          "sizes" => $sizes,
          "loading" => $delta === 0 ? "eager" : "lazy",
          "fetchpriority" => $delta === 0 ? "high" : "",
          "alt_fallback" => $fallback,
        ]),
        "thumb" => $preset === "product_gallery" ? $this->renderMediaMarkup($entity, $langcode, "thumbnail", [
          "sizes" => "100px",
          "loading" => "lazy",
          "alt_fallback" => $fallback,
        ]) : [],
        "src" => $fullUrl,
        "display_src" => $displaySrc,
        "display_srcset" => $displaySrcset,
        "alt" => $alt,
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
   * Resolve responsive image style id by logical preset.
   */
  private function responsiveStyleForPreset(string $preset): ?string {
    static $map = [
      "promo_card" => "indart_promo_card",
      "category_card" => "indart_category_card",
      "card" => "indart_card",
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
    if ($alt === "") {
      $alt = trim((string) ($options["alt_fallback"] ?? ""));
    }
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
    $sizes = trim((string) ($options["sizes"] ?? ""));
    if ($sizes !== "") {
      $attributes["sizes"] = $sizes;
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
