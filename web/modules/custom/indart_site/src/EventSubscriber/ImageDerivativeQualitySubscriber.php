<?php

declare(strict_types=1);

namespace Drupal\indart_site\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\imagemagick\ArgumentMode;
use Drupal\imagemagick\Event\ImagemagickExecutionEvent;
use Drupal\imagemagick\ImagemagickExecArguments;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Applies format-specific quality values for image derivatives.
 */
final class ImageDerivativeQualitySubscriber implements EventSubscriberInterface {

  private const DEFAULT_WEBP_QUALITY = 85;
  private const DEFAULT_AVIF_QUALITY = 88;

  /**
   * Constructs the image derivative quality subscriber.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // Run after the ImageMagick module sets its default quality argument.
      ImagemagickExecutionEvent::PRE_CONVERT_EXECUTE => [
        ["overrideDerivativeQuality", -50],
      ],
    ];
  }

  /**
   * Overrides -quality for AVIF/WEBP derivatives using site config values.
   */
  public function overrideDerivativeQuality(ImagemagickExecutionEvent $event): void {
    $arguments = $event->getExecArguments();
    $destinationFormat = strtoupper((string) $arguments->getDestinationFormat());
    if ($destinationFormat === "") {
      return;
    }

    $quality = $this->resolveQuality($destinationFormat);
    if ($quality === NULL) {
      return;
    }

    $this->removeQualityArgumentPair($arguments);
    $arguments->add(["-quality", (string) $quality], ArgumentMode::PostSource);
  }

  /**
   * Resolves quality value for a destination format.
   */
  private function resolveQuality(string $destinationFormat): ?int {
    $config = $this->configFactory->get("indart_site.settings");
    return match ($destinationFormat) {
      "WEBP" => $this->sanitizeQuality(
        $config->get("image_quality.webp"),
        self::DEFAULT_WEBP_QUALITY,
      ),
      "AVIF" => $this->sanitizeQuality(
        $config->get("image_quality.avif"),
        self::DEFAULT_AVIF_QUALITY,
      ),
      default => NULL,
    };
  }

  /**
   * Remove all existing "-quality <value>" pairs before setting our override.
   *
   * @param \Drupal\imagemagick\ImagemagickExecArguments $arguments
   *   The Imagemagick execution arguments.
   */
  private function removeQualityArgumentPair(ImagemagickExecArguments $arguments): void {
    $qualityIndexes = array_keys($arguments->find('/^\-quality$/', ArgumentMode::PostSource));
    rsort($qualityIndexes, SORT_NUMERIC);
    foreach ($qualityIndexes as $qualityIndex) {
      $arguments->remove($qualityIndex + 1);
      $arguments->remove($qualityIndex);
    }
  }

  /**
   * Normalizes quality value to valid integer range.
   *
   * @param mixed $value
   *   The quality value to sanitize.
   * @param int $default
   *   The default quality value.
   *   Used when the supplied value is non-numeric or out of range.
   *
   * @return int
   *   The sanitized quality value.
   */
  private function sanitizeQuality(mixed $value, int $default): int {
    if (!is_numeric($value)) {
      return $default;
    }
    $quality = (int) $value;
    if ($quality < 0 || $quality > 100) {
      return $default;
    }
    return $quality;
  }

}
