<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Builds custom-furniture paragraph payloads for theme preprocessors.
 */
final class CustomFurnitureViewModelBuilder {

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly PageContextResolver $pageContextResolver,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Build CTA buttons payload.
   *
   * @param object $paragraph
   *   CTA buttons paragraph.
   * @param string $langcode
   *   Active content language.
   *
   * @return array<int, array{label: string, url: string, style: string, action: string}>
   *   CTA button items.
   */
  public function buildCtaButtons(object $paragraph, string $langcode): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_items")) {
      return [];
    }

    $buttons = [];
    foreach ($paragraph->get("field_items")->referencedEntities() as $item) {
      $entity = $this->entityRepository->getTranslationFromContext($item, $langcode);
      $link = $entity->get("field_link")->first();
      if (!$link) {
        continue;
      }

      $url = $this->pageContextResolver->linkItemUrl($link);
      $action = $this->pageContextResolver->actionMode($entity, $url);
      if ($url === "" && $action !== "dialog") {
        continue;
      }
      $buttons[] = [
        "label" => trim((string) ($entity->get("field_label")->value ?? "")) ?: trim((string) ($link->title ?? "")),
        "url" => $url,
        "style" => (string) ($entity->get("field_button_style")->value ?? "dark"),
        "action" => $action,
      ];
    }

    return $buttons;
  }

  /**
   * Build one video paragraph payload.
   *
   * @param object $paragraph
   *   Video paragraph.
   *
   * @return array{url: string, poster: string}
   *   Video source + poster URLs.
   */
  public function buildVideoPayload(object $paragraph): array {
    $media = method_exists($paragraph, "get") ? ($paragraph->get("field_video_media")->entity ?? NULL) : NULL;
    if (!$media || !$media->hasField("field_media_video_file") || $media->get("field_media_video_file")->isEmpty()) {
      return ["url" => "", "poster" => ""];
    }
    $file = $media->get("field_media_video_file")->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return ["url" => "", "poster" => ""];
    }

    $poster = "";
    if ($media->hasField("thumbnail") && !$media->get("thumbnail")->isEmpty()) {
      $posterFile = $media->get("thumbnail")->entity;
      if ($posterFile && method_exists($posterFile, "getFileUri")) {
        $poster = $this->fileUrlGenerator->generateString($posterFile->getFileUri());
      }
    }

    return [
      "url" => $this->fileUrlGenerator->generateString($file->getFileUri()),
      "poster" => $poster,
    ];
  }

  /**
   * Build video-grid payload.
   *
   * @param object $paragraph
   *   Video-grid paragraph.
   *
   * @return array<int, array{url: string, poster: string}>
   *   Video entries.
   */
  public function buildVideoGridItems(object $paragraph): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_videos")) {
      return [];
    }

    $items = [];
    foreach ($paragraph->get("field_videos")->referencedEntities() as $media) {
      if (!$media->hasField("field_media_video_file") || $media->get("field_media_video_file")->isEmpty()) {
        continue;
      }
      $file = $media->get("field_media_video_file")->entity;
      if (!$file || !method_exists($file, "getFileUri")) {
        continue;
      }

      $poster = "";
      if ($media->hasField("thumbnail") && !$media->get("thumbnail")->isEmpty()) {
        $posterFile = $media->get("thumbnail")->entity;
        if ($posterFile && method_exists($posterFile, "getFileUri")) {
          $poster = $this->fileUrlGenerator->generateString($posterFile->getFileUri());
        }
      }

      $items[] = [
        "url" => $this->fileUrlGenerator->generateString($file->getFileUri()),
        "poster" => $poster,
      ];
    }

    return $items;
  }

  /**
   * Build accordion-gallery payload.
   *
   * @param object $paragraph
   *   Accordion gallery paragraph.
   * @param string $langcode
   *   Active language.
   * @param callable $renderMedia
   *   Renderer callback: fn(object $media, string $langcode, string $preset, array $options): mixed.
   * @param callable $renderText
   *   Renderer callback: fn(object $entity, string $fieldName): array.
   *
   * @return array<int, array{id: string, title: string, text: array<string, mixed>, images: array<int, array{markup: mixed, full: string}>, link_url: string, link_label: string, group: string}>
   *   Accordion items.
   */
  public function buildAccordionGalleryItems(object $paragraph, string $langcode, callable $renderMedia, callable $renderText): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_items")) {
      return [];
    }

    $items = [];
    foreach ($paragraph->get("field_items")->referencedEntities() as $delta => $item) {
      $entity = $this->entityRepository->getTranslationFromContext($item, $langcode);
      $title = trim((string) ($entity->get("field_title")->value ?? ""));
      $group = trim((string) preg_replace("/[^a-z0-9]+/i", "-", mb_strtolower($title)));
      if ($group === "") {
        $group = "gallery-" . $paragraph->id() . "-" . $delta;
      }
      $link = $entity->get("field_link")->first();
      $images = [];
      foreach ($entity->get("field_gallery")->referencedEntities() as $media) {
        $mediaEntity = $this->entityRepository->getTranslationFromContext($media, $langcode);
        if (!$mediaEntity->hasField("field_media_image") || $mediaEntity->get("field_media_image")->isEmpty()) {
          continue;
        }
        $imageItem = $mediaEntity->get("field_media_image")->first();
        $file = $imageItem?->entity;
        if (!$file || !method_exists($file, "getFileUri")) {
          continue;
        }
        $images[] = [
          "markup" => $renderMedia($mediaEntity, $langcode, "cf_slider", [
            "sizes" => "(max-width:750px) 100vw, 490px",
            "loading" => "lazy",
          ]),
          "full" => $this->fileUrlGenerator->generateString($file->getFileUri()),
        ];
      }

      $items[] = [
        "id" => (string) ($paragraph->id() . "-" . $delta),
        "title" => $title,
        "text" => $renderText($entity, "field_text"),
        "images" => $images,
        "link_url" => $this->pageContextResolver->linkItemUrl($link),
        "link_label" => trim((string) ($link?->title ?? "")) ?: (string) $this->stringTranslation->translate("Vezi toate proiectele", [], ["context" => "indart"]),
        "group" => $group,
      ];
    }

    return $items;
  }

  /**
   * Build accordion-step payload.
   *
   * @param object $paragraph
   *   Steps paragraph.
   * @param string $langcode
   *   Active language.
   * @param callable $renderText
   *   Renderer callback: fn(object $entity, string $fieldName): array.
   *
   * @return array<int, array{id: string, title: string, text: array<string, mixed>}>
   *   Step rows.
   */
  public function buildAccordionStepItems(object $paragraph, string $langcode, callable $renderText): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_items")) {
      return [];
    }

    $items = [];
    foreach ($paragraph->get("field_items")->referencedEntities() as $delta => $item) {
      $entity = $this->entityRepository->getTranslationFromContext($item, $langcode);
      $items[] = [
        "id" => (string) ($paragraph->id() . "-" . $delta),
        "title" => trim((string) ($entity->get("field_title")->value ?? "")),
        "text" => $renderText($entity, "field_text"),
      ];
    }

    return $items;
  }

  /**
   * Build image-grid payload.
   *
   * @param object $paragraph
   *   Image-grid paragraph.
   * @param string $langcode
   *   Active language.
   * @param callable $renderMedia
   *   Renderer callback: fn(object $media, string $langcode, string $preset, array $options): mixed.
   *
   * @return array<int, array{markup: mixed}>
   *   Grid image items.
   */
  public function buildImageGridItems(object $paragraph, string $langcode, callable $renderMedia): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_images")) {
      return [];
    }

    $captionMap = [];
    $headingEyebrow = '';
    if (method_exists($paragraph, 'hasField') && $paragraph->hasField('field_heading') && !$paragraph->get('field_heading')->isEmpty()) {
      $heading = $paragraph->get('field_heading')->entity;
      if ($heading) {
        $heading = $this->entityRepository->getTranslationFromContext($heading, $langcode);
        $headingEyebrow = mb_strtolower(trim((string) ($heading->get('field_eyebrow')->value ?? '')));
      }
    }
    if (str_contains($headingEyebrow, 'inspira')) {
      $captionMap = ['PROIECT 3D', 'LIVING', 'PROIECT 3D', 'DRESSING', 'COMERCIAL'];
    }
    elseif (str_contains($headingEyebrow, 'вдохнов')) {
      $captionMap = ['3D-ПРОЕКТ', 'ГОСТИНАЯ', '3D-ПРОЕКТ', 'ГАРДЕРОБНАЯ', 'КОММЕРЦИЯ'];
    }

    $items = [];
    foreach ($paragraph->get("field_images")->referencedEntities() as $index => $media) {
      $media = $this->entityRepository->getTranslationFromContext($media, $langcode);
      $wide = $index === 0;
      $caption = trim((string) ($captionMap[$index] ?? ''));
      if ($caption === '') {
        $caption = trim((string) $media->label());
      }
      $items[] = [
        "markup" => $renderMedia($media, $langcode, "cf_grid", [
          "sizes" => $wide
            ? "(max-width: 1100px) 100vw, 66vw"
            : "(max-width: 680px) 50vw, (max-width: 1100px) 50vw, 33vw",
          "loading" => "lazy",
        ]),
        "caption" => $caption,
      ];
    }

    return $items;
  }

  /**
   * Build logo-grid payload.
   *
   * @param object $paragraph
   *   Logo-grid paragraph.
   * @param string $langcode
   *   Active language.
   * @param callable $renderMedia
   *   Renderer callback: fn(object $media, string $langcode, string $preset, array $options): mixed.
   *
   * @return array<int, array{logo: mixed, name: string}>
   *   Logo rows.
   */
  public function buildLogoItems(object $paragraph, string $langcode, callable $renderMedia): array {
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_items")) {
      return [];
    }

    $items = [];
    foreach ($paragraph->get("field_items")->referencedEntities() as $item) {
      $entity = $this->entityRepository->getTranslationFromContext($item, $langcode);
      $media = $entity->get("field_media")->entity ?? NULL;
      $items[] = [
        "logo" => $media ? $renderMedia($media, $langcode, "logo", [
          "sizes" => "(max-width:750px) 95px, (max-width:1000px) 150px, 10.9vw",
        ]) : "",
        "name" => trim((string) ($entity->get("field_name")->value ?? "")),
      ];
    }

    return $items;
  }

  /**
   * Build FAQ tabs payload from category terms and FAQ nodes.
   *
   * @param object $paragraph
   *   FAQ tabs paragraph.
   * @param string $langcode
   *   Active language.
   * @param callable $renderText
   *   Renderer callback: fn(object $entity, string $fieldName): array.
   *
   * @return array<int, array{id: string, title: string, items: array<int, array{question: string, answer: array<string, mixed>}>}>
   *   Tabs payload.
   */
  public function buildFaqTabsPayload(object $paragraph, string $langcode, callable $renderText): array {
    $tabs = [];
    $categories = method_exists($paragraph, "hasField") && $paragraph->hasField("field_categories")
      ? $paragraph->get("field_categories")->referencedEntities()
      : [];
    if ($categories === []) {
      $ids = $this->entityTypeManager->getStorage("taxonomy_term")->getQuery()
        ->condition("vid", "faq_category")
        ->sort("weight", "ASC")
        ->sort("tid", "ASC")
        ->accessCheck(TRUE)
        ->execute();
      $categories = $this->entityTypeManager->getStorage("taxonomy_term")->loadMultiple($ids);
    }

    $limit = 0;
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_limit") && !$paragraph->get("field_limit")->isEmpty()) {
      $limit = max(0, (int) $paragraph->get("field_limit")->value);
    }

    foreach ($categories as $index => $term) {
      $category = $this->entityRepository->getTranslationFromContext($term, $langcode);
      $query = $this->entityTypeManager->getStorage("node")->getQuery()
        ->condition("type", "faq")
        ->condition("status", 1)
        ->condition("field_faq_category.target_id", (int) $term->id())
        ->sort("field_weight.value", "ASC")
        ->sort("nid", "ASC")
        ->accessCheck(TRUE);
      if ($limit > 0) {
        $query->range(0, $limit);
      }
      $ids = $query->execute();
      $items = [];
      foreach ($this->entityTypeManager->getStorage("node")->loadMultiple($ids) as $node) {
        $entity = $this->entityRepository->getTranslationFromContext($node, $langcode);
        $items[] = [
          "question" => (string) $entity->label(),
          "answer" => $renderText($entity, "field_answer"),
        ];
      }
      $tabs[] = [
        "id" => (string) ($index + 1),
        "title" => $category->label(),
        "items" => $items,
      ];
    }

    return $tabs;
  }

}
