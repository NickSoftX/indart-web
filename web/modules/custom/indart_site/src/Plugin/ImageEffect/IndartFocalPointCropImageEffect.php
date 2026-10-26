<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\ImageEffect;

use Drupal\Core\Image\ImageInterface;
use Drupal\focal_point\Plugin\ImageEffect\FocalPointCropImageEffect;

/**
 * Focal-point crop effect with no-upscale dimension clamping.
 *
 * @ImageEffect(
 *   id = "indart_focal_point_crop",
 *   label = @Translation("INDART Focal Point Crop (No Upscale)"),
 *   description = @Translation("Crops image by focal point while clamping output size to source dimensions.")
 * )
 */
final class IndartFocalPointCropImageEffect extends FocalPointCropImageEffect {

  /**
   * {@inheritdoc}
   */
  public function applyEffect(ImageInterface $image): bool {
    $this->setOriginalImageSize($image->getWidth(), $image->getHeight());

    $effective = $this->resolveEffectiveDimensions($image->getWidth(), $image->getHeight());
    $crop = $this->getCrop($image);
    $crop->setSize($effective["width"], $effective["height"]);

    $original = $this->configuration;
    $this->configuration["width"] = $effective["width"];
    $this->configuration["height"] = $effective["height"];
    $result = $this->applyCrop($image, $crop);
    $this->configuration = $original;

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function transformDimensions(array &$dimensions, $uri): void {
    if (!isset($dimensions["width"], $dimensions["height"])) {
      return;
    }
    $effective = $this->resolveEffectiveDimensions((int) $dimensions["width"], (int) $dimensions["height"]);
    $dimensions["width"] = $effective["width"];
    $dimensions["height"] = $effective["height"];
  }

  /**
   * Clamp crop target to source bounds while preserving target ratio.
   *
   * @return array{width:int, height:int}
   *   Effective output dimensions.
   */
  private function resolveEffectiveDimensions(int $sourceWidth, int $sourceHeight): array {
    $targetWidth = (int) ($this->configuration["width"] ?? 0);
    $targetHeight = (int) ($this->configuration["height"] ?? 0);
    if ($sourceWidth <= 0 || $sourceHeight <= 0 || $targetWidth <= 0 || $targetHeight <= 0) {
      return [
        "width" => max(1, $sourceWidth),
        "height" => max(1, $sourceHeight),
      ];
    }

    $scale = min(
      1.0,
      $sourceWidth / $targetWidth,
      $sourceHeight / $targetHeight
    );
    $width = max(1, (int) floor($targetWidth * $scale));
    $height = max(1, (int) floor($targetHeight * $scale));

    // Keep ratio stable after integer rounding.
    $ratio = $targetWidth / $targetHeight;
    $currentRatio = $height > 0 ? ($width / $height) : $ratio;
    if ($currentRatio > $ratio) {
      $width = max(1, (int) floor($height * $ratio));
    }
    elseif ($currentRatio < $ratio) {
      $height = max(1, (int) floor($width / $ratio));
    }

    return [
      "width" => min($width, $sourceWidth),
      "height" => min($height, $sourceHeight),
    ];
  }

}
