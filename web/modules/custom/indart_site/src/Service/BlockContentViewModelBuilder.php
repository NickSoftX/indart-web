<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Builds block/taxonomy view-model payloads for theme preprocessors.
 */
final class BlockContentViewModelBuilder {

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly PageContextResolver $pageContextResolver,
  ) {}

  /**
   * Build category-card media render array for taxonomy card view mode.
   */
  public function buildCategoryCardImage(TermInterface $term, string $langcode, bool $priority = FALSE): mixed {
    if ($term->hasTranslation($langcode)) {
      $term = $term->getTranslation($langcode);
    }
    $media = !$term->get("field_card_image")->isEmpty() ? $term->get("field_card_image")->entity : NULL;
    return $media ? $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "card", [
      "sizes" => "(max-width:680px) 50vw, (max-width:1100px) 33vw, 25vw",
      "alt" => (string) $term->label(),
      "loading" => $priority ? "eager" : "lazy",
      "fetchpriority" => $priority ? "high" : "",
    ]) : [];
  }

  /**
   * Build preprocess variables for supported reusable block bundles.
   *
   * @return array<string, mixed>
   *   Variables keyed by template variable name.
   */
  public function buildBlockVariables(object $entity, string $langcode): array {
    if (method_exists($entity, "hasTranslation") && $entity->hasTranslation($langcode)) {
      $entity = $entity->getTranslation($langcode);
    }

    $variables = [];

    if ($entity->bundle() === "hero_slider") {
      $variables["indart_slides"] = [];
      foreach ($entity->get("field_slides")->referencedEntities() as $paragraph) {
        $item = $this->entityRepository->getTranslationFromContext($paragraph, $langcode);
        $imageRender = [];
        $media = $item->get("field_slide_image")->entity ?? NULL;
        if ($media) {
          $translatedMedia = $this->entityRepository->getTranslationFromContext($media, $langcode);
          $imageRender = $this->entityTypeManager->getViewBuilder("media")->view($translatedMedia, "default");
        }

        $link = $item->get("field_slide_link")->first();
        $url = $this->pageContextResolver->linkItemUrl($link);
        $label = $link ? (string) ($link->title ?? "") : "";

        $variables["indart_slides"][] = [
          "title" => (string) ($item->get("field_slide_title")->value ?? ""),
          "text" => (string) ($item->get("field_slide_text")->value ?? ""),
          "theme" => (string) ($item->get("field_slide_theme")->value ?: "dark"),
          "image" => $imageRender,
          "link" => [
            "url" => $url,
            "label" => $label,
          ],
        ];
      }
    }

    if ($entity->bundle() === "icon_grid") {
      $variables["indart_icon_grid_variant"] = (string) ($entity->get("field_icon_variant")->value ?: "usp_row");
      $variables["indart_icon_grid_heading"] = (string) ($entity->get("field_icon_heading")->value ?? "");
      $intro = $entity->get("field_icon_intro")->first();
      $variables["indart_icon_grid_intro"] = $intro ? (string) $intro->processed : "";
      $variables["indart_icon_grid_items"] = [];

      foreach ($entity->get("field_icon_items")->referencedEntities() as $paragraph) {
        $item = $this->entityRepository->getTranslationFromContext($paragraph, $langcode);
        $iconRender = [];
        $media = $item->get("field_icon_media")->entity ?? NULL;
        if ($media) {
          $translatedMedia = $this->entityRepository->getTranslationFromContext($media, $langcode);
          $iconRender = $this->entityTypeManager->getViewBuilder("media")->view($translatedMedia, "default");
        }

        $variables["indart_icon_grid_items"][] = [
          "icon" => $iconRender,
          "title" => (string) ($item->get("field_icon_title")->value ?? ""),
          "text" => (string) ($item->get("field_icon_text")->value ?? ""),
        ];
      }
    }

    return $variables;
  }

}
