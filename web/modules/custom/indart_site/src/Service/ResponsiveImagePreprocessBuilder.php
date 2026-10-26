<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Template\Attribute;

/**
 * Builds responsive-image preprocess variables for INDART dual-format output.
 */
final class ResponsiveImagePreprocessBuilder {

  public function __construct(
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly ResponsiveImageSrcsetFilter $srcsetFilter,
  ) {}

  /**
   * Apply preprocess adjustments on responsive-image variables.
   *
   * @param array<string, mixed> $variables
   *   Responsive image preprocess variables.
   */
  public function preprocess(array &$variables): void {
    $elements = is_array($variables["elements"] ?? NULL) ? $variables["elements"] : [];
    $sourceUri = is_string($elements["#uri"] ?? NULL) ? (string) $elements["#uri"] : "";

    $pictureAttributes = is_array($elements["#picture_attributes"] ?? NULL) ? $elements["#picture_attributes"] : [];
    $variables["picture_attributes"] = new Attribute($pictureAttributes);
    $variables["has_picture_attributes"] = $pictureAttributes !== [];

    $sourcesWithAvif = [];
    $sources = is_array($variables["sources"] ?? NULL) ? $variables["sources"] : [];
    foreach ($sources as $sourceAttributes) {
      if (!$sourceAttributes instanceof Attribute) {
        $sourcesWithAvif[] = $sourceAttributes;
        continue;
      }

      $webpSource = clone $sourceAttributes;
      $webpSrcset = trim((string) ($webpSource["srcset"] ?? ""));
      if ($webpSrcset === "") {
        $sourcesWithAvif[] = $webpSource;
        continue;
      }
      $webpSrcset = $this->srcsetFilter->filterUndeliverableCandidates($webpSrcset, $sourceUri);
      if ($webpSrcset === "") {
        continue;
      }
      $webpSource->setAttribute("srcset", $webpSrcset);

      if (!$this->isConvertibleWebpStyleSrcset($webpSrcset)) {
        $sourcesWithAvif[] = $webpSource;
        continue;
      }

      $avifSrcset = $this->mediaRenderBuilder->buildAvifSrcsetFromWebp($webpSrcset, $sourceUri);
      $avifSrcset = $this->srcsetFilter->filterUndeliverableCandidates($avifSrcset, $sourceUri);
      if ($avifSrcset === "") {
        $sourcesWithAvif[] = $webpSource;
        continue;
      }

      $avifSource = clone $webpSource;
      $avifSource->setAttribute("srcset", $avifSrcset);
      $avifSource->setAttribute("type", "image/avif");
      $webpSource->setAttribute("type", "image/webp");
      $sourcesWithAvif[] = $avifSource;
      $sourcesWithAvif[] = $webpSource;
    }
    $variables["sources_with_avif"] = $sourcesWithAvif;
    $this->applySafeFallbackImgCandidate($variables, $sourcesWithAvif, $sourceUri, $elements);

    $variables["forced_picture_sources"] = FALSE;
    $variables["forced_webp_srcset"] = "";
    $variables["forced_avif_srcset"] = "";
    $variables["forced_sizes"] = "";

    if (empty($variables["output_image_tag"])) {
      return;
    }

    $webpSrcset = $this->extractImgSrcset($variables, $elements);
    if ($webpSrcset === "") {
      return;
    }
    $webpSrcset = $this->srcsetFilter->filterUndeliverableCandidates($webpSrcset, $sourceUri);
    if ($webpSrcset === "" || !$this->isConvertibleWebpStyleSrcset($webpSrcset)) {
      return;
    }

    $avifSrcset = $this->mediaRenderBuilder->buildAvifSrcsetFromWebp($webpSrcset, $sourceUri);
    $avifSrcset = $this->srcsetFilter->filterUndeliverableCandidates($avifSrcset, $sourceUri);
    if ($avifSrcset === "") {
      return;
    }

    $variables["forced_picture_sources"] = TRUE;
    $variables["forced_webp_srcset"] = $webpSrcset;
    $variables["forced_avif_srcset"] = $avifSrcset;
    $variables["forced_sizes"] = $this->extractImgSizes($variables, $elements);
  }

  /**
   * Read srcset from either #attributes array or fallback img markup string.
   *
   * @param array<string, mixed> $variables
   *   Responsive image preprocess variables.
   * @param array<string, mixed> $elements
   *   Responsive image render array.
   */
  private function extractImgSrcset(array $variables, array $elements): string {
    $attr = is_array($elements["#attributes"] ?? NULL) ? $elements["#attributes"] : [];
    if (isset($attr["srcset"])) {
      return trim(html_entity_decode($this->attributeValueToString($attr["srcset"]), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
    }

    $imgElement = $variables["img_element"] ?? NULL;
    if (is_array($imgElement)) {
      $imgAttributes = is_array($imgElement["#attributes"] ?? NULL) ? $imgElement["#attributes"] : [];
      if (isset($imgAttributes["srcset"])) {
        return trim(html_entity_decode($this->attributeValueToString($imgAttributes["srcset"]), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
      }
    }

    if (!is_array($variables["img_element"] ?? NULL)) {
      $imgMarkup = trim((string) ($variables["img_element"] ?? ""));
      if (preg_match('/\ssrcset="([^"]+)"/', $imgMarkup, $srcsetMatch)) {
        return trim(html_entity_decode((string) ($srcsetMatch[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
      }
    }

    return "";
  }

  /**
   * Read sizes from #attributes or fallback img markup string.
   *
   * @param array<string, mixed> $variables
   *   Responsive image preprocess variables.
   * @param array<string, mixed> $elements
   *   Responsive image render array.
   */
  private function extractImgSizes(array $variables, array $elements): string {
    $attr = is_array($elements["#attributes"] ?? NULL) ? $elements["#attributes"] : [];
    if (isset($attr["sizes"])) {
      return trim(html_entity_decode($this->attributeValueToString($attr["sizes"]), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
    }

    $imgElement = $variables["img_element"] ?? NULL;
    if (is_array($imgElement)) {
      $imgAttributes = is_array($imgElement["#attributes"] ?? NULL) ? $imgElement["#attributes"] : [];
      if (isset($imgAttributes["sizes"])) {
        return trim(html_entity_decode($this->attributeValueToString($imgAttributes["sizes"]), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
      }
    }

    if (!is_array($variables["img_element"] ?? NULL)) {
      $imgMarkup = trim((string) ($variables["img_element"] ?? ""));
      if (preg_match('/\ssizes="([^"]+)"/', $imgMarkup, $sizesMatch)) {
        return trim(html_entity_decode((string) ($sizesMatch[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
      }
    }

    return "";
  }

  /**
   * Check whether srcset belongs to one of INDART convertible WebP style groups.
   */
  private function isConvertibleWebpStyleSrcset(string $srcset): bool {
    if (!preg_match('#/styles/([^/]+)/#', $srcset, $matches)) {
      return FALSE;
    }
    $styleId = (string) ($matches[1] ?? "");
    if (!str_contains($styleId, "_webp")) {
      return FALSE;
    }

    return preg_match('/^indart_(cf_|product_hero_|hero_poster_|project_portrait_|variant_card_|promo_card_|category_card_|gallery_|product_gallery_|thumbnail_)/', $styleId) === 1;
  }

  /**
   * Ensure fallback <img> never points to an undeliverable upscaled derivative.
   *
   * @param array<string, mixed> $variables
   *   Responsive image preprocess variables.
   * @param array<int, mixed> $sourcesWithAvif
   *   Prepared source attributes with AVIF/WebP candidates.
   * @param string $sourceUri
   *   Source file URI.
   * @param array<string, mixed> $elements
   *   Responsive image render array.
   */
  private function applySafeFallbackImgCandidate(array &$variables, array $sourcesWithAvif, string $sourceUri, array $elements): void {
    $webpSrcsets = [];
    foreach ($sourcesWithAvif as $sourceAttributes) {
      if (!$sourceAttributes instanceof Attribute) {
        continue;
      }
      $type = trim((string) ($sourceAttributes["type"] ?? ""));
      if ($type !== "" && $type !== "image/webp") {
        continue;
      }
      $srcset = trim((string) ($sourceAttributes["srcset"] ?? ""));
      if ($srcset !== "") {
        $webpSrcsets[] = $srcset;
      }
    }

    if ($webpSrcsets === []) {
      return;
    }
    $fallbackSrcset = implode(", ", $webpSrcsets);
    $fallbackSrcset = $this->srcsetFilter->filterUndeliverableCandidates($fallbackSrcset, $sourceUri);
    if ($fallbackSrcset === "") {
      return;
    }
    $fallbackSrc = $this->maxCandidateUrl($fallbackSrcset);
    if ($fallbackSrc === "") {
      return;
    }
    $sizes = $this->extractImgSizes($variables, $elements);

    $imgElement = $variables["img_element"] ?? NULL;
    if (is_array($imgElement)) {
      $imgAttributes = is_array($imgElement["#attributes"] ?? NULL) ? $imgElement["#attributes"] : [];
      $imgAttributes["srcset"] = $fallbackSrcset;
      $imgAttributes["src"] = $fallbackSrc;
      if ($sizes !== "") {
        $imgAttributes["sizes"] = $sizes;
      }
      $imgElement["#attributes"] = $imgAttributes;
      $variables["img_element"] = $imgElement;
      return;
    }

    $markup = trim((string) $imgElement);
    if ($markup === "") {
      return;
    }

    $internalErrors = libxml_use_internal_errors(TRUE);
    $dom = new \DOMDocument("1.0", "UTF-8");
    $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $markup, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    if ($loaded !== FALSE) {
      $img = $dom->getElementsByTagName("img")->item(0);
      if ($img instanceof \DOMElement) {
        $img->setAttribute("srcset", $fallbackSrcset);
        $img->setAttribute("src", $fallbackSrc);
        if ($sizes !== "") {
          $img->setAttribute("sizes", $sizes);
        }
        $html = $dom->saveHTML($img);
        if (is_string($html) && $html !== "") {
          $variables["img_element"] = $html;
        }
      }
    }
    libxml_clear_errors();
    libxml_use_internal_errors($internalErrors);
  }

  /**
   * Pick the widest candidate URL from a srcset string.
   */
  private function maxCandidateUrl(string $srcset): string {
    $maxWidth = 0;
    $maxUrl = "";
    foreach (array_filter(array_map("trim", explode(",", $srcset))) as $candidate) {
      if (!preg_match('/^(\S+)(?:\s+(\d+)w)?(?:\s+.+)?$/', $candidate, $matches)) {
        continue;
      }
      $url = html_entity_decode((string) ($matches[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
      $width = (int) ($matches[2] ?? 0);
      if ($width >= $maxWidth) {
        $maxWidth = $width;
        $maxUrl = $url;
      }
    }
    return $maxUrl;
  }

  /**
   * Normalize mixed attribute values into a scalar string.
   */
  private function attributeValueToString(mixed $value): string {
    if (is_string($value)) {
      return $value;
    }
    if (is_array($value)) {
      $parts = array_map(static fn(mixed $item): string => is_scalar($item) ? (string) $item : "", $value);
      return implode(" ", array_filter($parts, static fn(string $item): bool => $item !== ""));
    }
    if (is_scalar($value)) {
      return (string) $value;
    }
    return "";
  }

}

