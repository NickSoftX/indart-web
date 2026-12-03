<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Entity\EntityFormBuilderInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;

/**
 * Builds reusable product support payloads (video/order form).
 */
final class ProductSupportBuilder {

  public function __construct(
    private readonly EntityFormBuilderInterface $entityFormBuilder,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly FileSystemInterface $fileSystem,
    private readonly TranslationInterface $stringTranslation,
  ) {}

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

    $submission->setData([
      "product" => $productLabel,
      "variant_id" => "",
      "fabric" => "",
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

}
