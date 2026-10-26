<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Image\ImageFactory;

/**
 * Filters responsive image candidates that cannot be delivered without upscale.
 */
final class ResponsiveImageSrcsetFilter {

  /**
   * @var array<string, array{width:int,height:int}|null>
   */
  private array $styleCropConstraints = [];

  /**
   * @var array<string, array{width:int,height:int}|null>
   */
  private array $sourceDimensions = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ImageFactory $imageFactory,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * Remove non-deliverable srcset candidates for a given source file.
   */
  public function filterUndeliverableCandidates(string $srcset, string $sourceUri = ""): string {
    $srcset = trim($srcset);
    if ($srcset === "") {
      return "";
    }

    $candidates = $this->parseCandidates($srcset);
    if ($candidates === []) {
      return "";
    }

    $effectiveSourceUri = $sourceUri !== "" ? $sourceUri : $this->sourceUriFromStyledUrl((string) ($candidates[0]["url"] ?? ""));
    $dimensions = $this->sourceDimensions($effectiveSourceUri);
    if ($dimensions === NULL) {
      return $srcset;
    }

    $kept = [];
    $seenWidths = [];
    $smallestCandidate = NULL;
    foreach ($candidates as $candidate) {
      $url = (string) ($candidate["url"] ?? "");
      $styleId = $this->styleIdFromUrl($url);
      if ($styleId === "") {
        continue;
      }

      $deliverableWidth = $this->deliverableWidth($styleId, $dimensions["width"], $dimensions["height"]);
      if ($deliverableWidth === NULL) {
        $kept[] = $candidate["raw"];
        continue;
      }

      $candidateWidth = (int) ($candidate["width"] ?? 0);
      if ($candidateWidth <= 0) {
        $constraints = $this->cropConstraints($styleId);
        $candidateWidth = (int) (($constraints["width"] ?? 0));
      }
      if ($candidateWidth > 0 && ($smallestCandidate === NULL || $candidateWidth < (int) ($smallestCandidate["width"] ?? 0))) {
        $smallestCandidate = [
          "raw" => (string) $candidate["raw"],
          "width" => $candidateWidth,
        ];
      }
      if ($candidateWidth <= 0 || $candidateWidth > $deliverableWidth + 2) {
        continue;
      }
      if (isset($seenWidths[$candidateWidth])) {
        continue;
      }
      $seenWidths[$candidateWidth] = TRUE;
      $kept[] = (string) $candidate["raw"];
    }

    // Keep the smallest style candidate so each <source> remains usable at its
    // breakpoint, even when original assets are slightly narrower than target.
    if ($kept === [] && is_array($smallestCandidate)) {
      $kept[] = (string) ($smallestCandidate["raw"] ?? "");
    }

    return implode(", ", $kept);
  }

  /**
   * @return array<int, array{raw:string,url:string,width:int}>
   */
  private function parseCandidates(string $srcset): array {
    $rows = [];
    foreach (array_filter(array_map("trim", explode(",", $srcset))) as $candidate) {
      if (!preg_match('/^(\S+)(?:\s+(\d+)w)?(?:\s+.+)?$/', $candidate, $matches)) {
        continue;
      }
      $rows[] = [
        "raw" => $candidate,
        "url" => html_entity_decode((string) ($matches[1] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"),
        "width" => (int) ($matches[2] ?? 0),
      ];
    }
    return $rows;
  }

  /**
   * Return style target crop constraints (width/height), if any.
   *
   * @return array{width:int,height:int}|null
   */
  private function cropConstraints(string $styleId): ?array {
    if (array_key_exists($styleId, $this->styleCropConstraints)) {
      return $this->styleCropConstraints[$styleId];
    }

    $style = $this->entityTypeManager->getStorage("image_style")->load($styleId);
    if (!$style || !method_exists($style, "getEffects")) {
      $this->styleCropConstraints[$styleId] = NULL;
      return NULL;
    }

    $effects = $style->getEffects()->getConfiguration();
    uasort($effects, static fn(array $a, array $b): int => ((int) ($a["weight"] ?? 0)) <=> ((int) ($b["weight"] ?? 0)));
    foreach ($effects as $effect) {
      $effectId = (string) ($effect["id"] ?? "");
      if (!in_array($effectId, ["image_scale_and_crop", "focal_point_scale_and_crop", "indart_focal_point_crop", "focal_point_crop"], TRUE)) {
        continue;
      }
      $data = is_array($effect["data"] ?? NULL) ? $effect["data"] : [];
      $width = (int) ($data["width"] ?? 0);
      $height = (int) ($data["height"] ?? 0);
      if ($width > 0 && $height > 0) {
        $this->styleCropConstraints[$styleId] = ["width" => $width, "height" => $height];
        return $this->styleCropConstraints[$styleId];
      }
    }

    $this->styleCropConstraints[$styleId] = NULL;
    return NULL;
  }

  /**
   * Compute max deliverable width for source/style pair without upscale.
   */
  private function deliverableWidth(string $styleId, int $sourceWidth, int $sourceHeight): ?int {
    $constraints = $this->cropConstraints($styleId);
    if ($constraints === NULL) {
      return NULL;
    }
    if ($sourceWidth <= 0 || $sourceHeight <= 0) {
      return NULL;
    }

    $ratio = $constraints["width"] / $constraints["height"];
    $maxByRatio = (int) floor($sourceHeight * $ratio);
    return max(1, min($sourceWidth, $maxByRatio));
  }

  /**
   * Resolve source dimensions for a file URI.
   *
   * @return array{width:int,height:int}|null
   */
  private function sourceDimensions(string $uri): ?array {
    $uri = trim($uri);
    if ($uri === "") {
      return NULL;
    }
    if (array_key_exists($uri, $this->sourceDimensions)) {
      return $this->sourceDimensions[$uri];
    }

    $image = $this->imageFactory->get($uri);
    if (!$image->isValid()) {
      $this->sourceDimensions[$uri] = NULL;
      return NULL;
    }

    $dimensions = [
      "width" => (int) $image->getWidth(),
      "height" => (int) $image->getHeight(),
    ];
    if ($dimensions["width"] <= 0 || $dimensions["height"] <= 0) {
      $this->sourceDimensions[$uri] = NULL;
      return NULL;
    }

    $this->sourceDimensions[$uri] = $dimensions;
    return $dimensions;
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
      $realpath = $this->fileSystem->realpath($uri);
      if (is_string($realpath) && is_file($realpath)) {
        return $uri;
      }
    }

    if (is_string($withoutDerivativeExt) && $withoutDerivativeExt !== "") {
      return "public://{$withoutDerivativeExt}";
    }
    return "";
  }

  /**
   * Extract style id from a style-derivative URL.
   */
  private function styleIdFromUrl(string $url): string {
    if (!preg_match('#/styles/([^/]+)/#', $url, $matches)) {
      return "";
    }
    return (string) ($matches[1] ?? "");
  }

}

