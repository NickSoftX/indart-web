<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\node\NodeInterface;
use Drupal\views\Views;

/**
 * Provides reusable content/view helpers for theme preprocess pipelines.
 */
final class ThemeContentBuilder {

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly PageContextResolver $pageContextResolver,
  ) {}

  /**
   * Resolve entity translation through Drupal translation context.
   */
  public function translateEntity(object $entity, string $langcode): object {
    return $this->entityRepository->getTranslationFromContext($entity, $langcode);
  }

  /**
   * Build a processed-text render array from a single-value field.
   */
  public function entityTextMarkup(object $entity, string $fieldName): array {
    if (!method_exists($entity, "hasField") || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
      return [];
    }
    $item = $entity->get($fieldName)->first();
    if (!$item) {
      return [];
    }
    $value = trim((string) ($item->value ?? ""));
    if ($value === "") {
      return [];
    }
    return [
      "#type" => "processed_text",
      "#text" => $value,
      "#format" => (string) ($item->format ?: "basic_html"),
    ];
  }

  /**
   * Build plain trimmed text from field value.
   */
  public function entityTextPlain(object $entity, string $fieldName): string {
    if (!method_exists($entity, "hasField") || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
      return "";
    }
    $item = $entity->get($fieldName)->first();
    if (!$item) {
      return "";
    }
    return trim(strip_tags((string) ($item->value ?? "")));
  }

  /**
   * Build processed-text rows from a multi-value text field.
   *
   * @return array<int, array<string, mixed>>
   *   Processed text rows.
   */
  public function entityMultivalueTextMarkup(object $entity, string $fieldName): array {
    if (!method_exists($entity, "hasField") || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
      return [];
    }
    $rows = [];
    foreach ($entity->get($fieldName) as $item) {
      $value = trim((string) ($item->value ?? ""));
      if ($value === "") {
        continue;
      }
      $rows[] = [
        "#type" => "processed_text",
        "#text" => $value,
        "#format" => (string) ($item->format ?: "basic_html"),
      ];
    }
    return $rows;
  }

  /**
   * Build a processed-text render array from the first node field item.
   */
  public function nodeTextMarkup(NodeInterface $node, string $fieldName): array {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return [];
    }
    $item = $node->get($fieldName)->first();
    if (!$item) {
      return [];
    }
    $text = trim((string) ($item->value ?? ""));
    if ($text === "") {
      return [];
    }
    return [
      "#type" => "processed_text",
      "#text" => $text,
      "#format" => (string) ($item->format ?: "basic_html"),
    ];
  }

  public function heroVideoSources(object $paragraph): array {
    return [
      "desktop" => $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_desktop"),
      "tablet" => $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_tablet"),
      "mobile" => $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_mobile"),
    ];
  }

  /**
   * Map an image-card paragraph into SDC properties.
   *
   * @return array{image: mixed, title: string, subtitle: string, cta_label: string, cta_url: string}
   *   Card payload.
   */
  public function mapImageCardParagraph(object $paragraph, string $langcode): array {
    $paragraph = $this->translateEntity($paragraph, $langcode);

    $link = $paragraph->get("field_card_link")->first();
    $url = $this->pageContextResolver->linkItemUrl($link);
    $label = $link ? (string) ($link->title ?? "") : "";

    $imageMarkup = [];
    $media = $paragraph->get("field_card_image_media")->entity ?? NULL;
    if ($media) {
      $imageMarkup = $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "promo_card");
    }

    return [
      "image" => $imageMarkup,
      "title" => (string) ($paragraph->get("field_card_title")->value ?? ""),
      "subtitle" => (string) ($paragraph->get("field_card_subtitle")->value ?? ""),
      "cta_label" => $label,
      "cta_url" => $url,
    ];
  }

  /**
   * Build category cards for the catalog and homepage displays.
   *
   * @param string $langcode
   *   Active language.
   * @param bool $tall
   *   TRUE for the catalog grid (4/4.6 media).
   *
   * @return array<int|string, mixed>
   *   Render array of category-card components.
   */
  public function buildHomeCategoryCards(string $langcode, bool $tall = FALSE): array {
    $query = $this->entityTypeManager->getStorage("taxonomy_term")->getQuery()
      ->condition("vid", "category")
      ->condition("status", 1)
      ->condition("parent", 0)
      ->condition("field_show_on_home.value", 1)
      ->sort("weight", "ASC")
      ->sort("tid", "ASC")
      ->accessCheck(TRUE);
    $ids = $query->execute();
    if ($ids === []) {
      return [];
    }

    $terms = $this->entityTypeManager->getStorage("taxonomy_term")->loadMultiple($ids);
    $cards = [];

    foreach ($terms as $term) {
      $item = $term->hasTranslation($langcode) ? $term->getTranslation($langcode) : $term;
      $media = !$item->get("field_card_image")->isEmpty() ? $item->get("field_card_image")->entity : NULL;
      $tag = "";
      if ($item->hasField("field_card_tag") && !$item->get("field_card_tag")->isEmpty()) {
        $tag = (string) $item->get("field_card_tag")->value;
      }
      elseif ($item->hasField("field_card_tagline") && !$item->get("field_card_tagline")->isEmpty()) {
        $tag = (string) $item->get("field_card_tagline")->value;
      }
      $image = [];
      if ($media) {
        $image = $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "category_card", [
          "sizes" => $tall
            ? "(max-width: 680px) 100vw, (max-width: 1100px) 50vw, 33vw"
            : "(max-width: 680px) 100vw, 33vw",
          "loading" => "lazy",
        ]);
      }
      $cards[] = [
        "#type" => "component",
        "#component" => "indart:category-card",
        "#props" => [
          "title" => (string) $item->label(),
          "subtitle" => (string) ($item->get("field_card_subtitle")->value ?? ""),
          "tag" => $tag,
          "url" => $item->toUrl()->toString(),
          "tall" => $tall,
        ],
        "#slots" => [
          "image" => $image,
        ],
        "#cache" => [
          "tags" => $item->getCacheTags(),
        ],
      ];
    }

    return $cards;
  }

  /**
   * Build a renderable View display without deprecated wrappers.
   */
  public function buildViewRenderable(string $viewId, string $displayId, array $args = []): array {
    $view = Views::getView($viewId);
    if (!$view || !$view->access($displayId)) {
      return [];
    }
    $build = $view->buildRenderable($displayId, $args);
    return is_array($build) ? $build : [];
  }

  /**
   * Resolve one local video source URL from a media-reference field.
   */
  private function heroVideoSourceFromMediaField(object $paragraph, string $fieldName): string {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField($fieldName) || $paragraph->get($fieldName)->isEmpty()) {
      return "";
    }

    $media = $paragraph->get($fieldName)->entity;
    if (!$media) {
      return "";
    }
    $media = $this->entityRepository->getTranslationFromContext($media);
    if (!$media->hasField("field_media_video_file") || $media->get("field_media_video_file")->isEmpty()) {
      return "";
    }

    $file = $media->get("field_media_video_file")->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return "";
    }

    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return "";
    }

    return $this->fileUrlGenerator->generateString($uri);
  }

}
