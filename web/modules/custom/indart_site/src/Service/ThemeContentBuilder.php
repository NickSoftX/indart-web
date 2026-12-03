<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\indart_site\Text\PlainText;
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
    private readonly FileSystemInterface $fileSystem,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly PageContextResolver $pageContextResolver,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
    private readonly TranslationInterface $stringTranslation,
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
    return PlainText::fromHtml((string) ($item->value ?? ""));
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
    $desktop = $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_desktop");
    $tablet = $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_tablet");
    $mobile = $this->heroVideoSourceFromMediaField($paragraph, "field_hero_video_mobile");
    return [
      "desktop" => $desktop["mp4"],
      "desktop_webm" => $desktop["webm"],
      "tablet" => $tablet["mp4"],
      "tablet_webm" => $tablet["webm"],
      "mobile" => $mobile["mp4"],
      "mobile_webm" => $mobile["webm"],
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
  public function buildHomeCategoryCards(string $langcode, bool $tall = FALSE, bool $lead = FALSE): array {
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
    $leadUsed = FALSE;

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
      $priority = $lead && !$leadUsed && $media;
      if ($priority) {
        $leadUsed = TRUE;
      }
      if ($media) {
        $image = $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "card", [
          "sizes" => "(max-width:680px) 50vw, (max-width:1100px) 33vw, 25vw",
          "loading" => $priority ? "eager" : "lazy",
          "fetchpriority" => $priority ? "high" : "",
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
   * Resolve the H.264 URL and a sibling AV1 WebM when that file exists.
   *
   * @return array{mp4: string, webm: string}
   *   Public URLs. webm is empty until the derivative is on disk.
   */
  private function heroVideoSourceFromMediaField(object $paragraph, string $fieldName): array {
    $empty = ["mp4" => "", "webm" => ""];
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField($fieldName) || $paragraph->get($fieldName)->isEmpty()) {
      return $empty;
    }

    $media = $paragraph->get($fieldName)->entity;
    if (!$media) {
      return $empty;
    }
    $media = $this->entityRepository->getTranslationFromContext($media);
    if (!$media->hasField("field_media_video_file") || $media->get("field_media_video_file")->isEmpty()) {
      return $empty;
    }

    $file = $media->get("field_media_video_file")->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return $empty;
    }

    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return $empty;
    }

    $webm = "";
    $webmUri = preg_replace('/\.mp4$/i', '.webm', $uri) ?? "";
    if ($webmUri !== "" && $webmUri !== $uri) {
      $real = $this->fileSystem->realpath($webmUri);
      if (is_string($real) && is_file($real)) {
        $webm = $this->fileUrlGenerator->generateString($webmUri);
      }
    }

    return [
      "mp4" => $this->fileUrlGenerator->generateString($uri),
      "webm" => $webm,
    ];
  }

  /**
   * Portfolio space types ordered by weight, with published project counts.
   *
   * @return array{total: int, items: list<array{id: int, label: string, count: int}>}
   *   Terms and the total of projects that have a space type.
   */
  public function spaceTypes(string $langcode): array {
    $storage = $this->entityTypeManager->getStorage("taxonomy_term");
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition("vid", "space_type")
      ->sort("weight")
      ->sort("name")
      ->execute();
    $items = [];
    $total = 0;
    $node_storage = $this->entityTypeManager->getStorage("node");
    foreach ($storage->loadMultiple($ids) as $term) {
      $term = $this->entityRepository->getTranslationFromContext($term, $langcode);
      $count = (int) $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition("type", "project")
        ->condition("status", 1)
        ->condition("field_space", $term->id())
        ->count()
        ->execute();
      $total += $count;
      $items[] = [
        "id" => (int) $term->id(),
        "label" => $term->label(),
        "count" => $count,
      ];
    }
    return ["total" => $total, "items" => $items];
  }

  /**
   * Legal rows from structured site settings keys.
   *
   * @return list<array{label: string, value: string}>
   *   Label and value pairs. Labels go through t(); values come from config.
   */
  public function legalRows(string $langcode): array {
    $language = $this->languageManager->getLanguage($langcode);
    $previous = $this->languageManager->getConfigOverrideLanguage();
    if ($language) {
      $this->languageManager->setConfigOverrideLanguage($language);
    }
    $legal = $this->configFactory->get("indart_site.settings")->get("legal") ?? [];
    $this->languageManager->setConfigOverrideLanguage($previous);
    if (!is_array($legal)) {
      return [];
    }

    $out = [];
    foreach ($this->legalFieldLabels() as $key => $sourceLabel) {
      $value = trim((string) ($legal[$key] ?? ""));
      if ($value === "") {
        continue;
      }
      $out[] = [
        "label" => (string) $this->stringTranslation->translate($sourceLabel, [], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
        "value" => $value,
      ];
    }
    return $out;
  }

  /**
   * Display labels for legal.* keys. Source language is always Romanian.
   *
   * @return array<string, string>
   *   Setting key to t() source string.
   */
  private function legalFieldLabels(): array {
    return [
      "company_name" => "Compania",
      "tax_id" => "Cod fiscal",
      "vat_id" => "Cod TVA",
      "address" => "Adresa",
      "legal_address" => "Adresa juridică",
      "bank" => "Banca",
      "iban" => "IBAN",
      "bank_code" => "Codul băncii",
    ];
  }

}
