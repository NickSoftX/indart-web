<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Entity\EntityFormBuilderInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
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
    if ($poster === "" && $youtubeId !== "") {
      $poster = "https://i.ytimg.com/vi/{$youtubeId}/hqdefault.jpg";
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
    ]);
    $submission->setData([
      "variant_id" => "",
      "product" => $node->label(),
      "variant_name" => "",
      "erp_item_code" => "",
      "price" => "",
      "language" => $langcode,
      "page_url" => Url::fromRoute("<current>", [], ["absolute" => TRUE])->toString(),
      "source" => $source,
    ]);

    $form = $this->entityFormBuilder->getForm($submission, "add");
    if (!is_array($form)) {
      return [];
    }

    $elements =& $form;
    if (isset($form["elements"]) && is_array($form["elements"])) {
      $elements =& $form["elements"];
    }
    if (isset($elements["company_website"]) && is_array($elements["company_website"])) {
      $elements["company_website"]["#title"] = "";
      $elements["company_website"]["#title_display"] = "invisible";
      $elements["company_website"]["#wrapper_attributes"] = array_merge(
        $elements["company_website"]["#wrapper_attributes"] ?? [],
        [
          "class" => array_merge($elements["company_website"]["#wrapper_attributes"]["class"] ?? [], ["visually-hidden", "indart-hp"]),
          "aria-hidden" => "true",
          "hidden" => "hidden",
        ]
      );
      $elements["company_website"]["#attributes"] = array_merge(
        $elements["company_website"]["#attributes"] ?? [],
        [
          "autocomplete" => "off",
          "tabindex" => "-1",
          "aria-hidden" => "true",
        ]
      );
      $elements["company_website"]["#weight"] = 999;
    }

    $form["#attributes"]["class"] = array_merge($form["#attributes"]["class"] ?? [], ["order__webform"]);
    $form["source"] = [
      "#type" => "hidden",
      "#value" => $source,
    ];
    $form["actions"]["submit"]["#value"] = (string) $this->stringTranslation->translate("Trimite");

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
