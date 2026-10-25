<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Builds paragraph preprocess payloads outside the theme layer.
 */
final class ParagraphViewModelBuilder {

  /**
   * Bundles that require the custom-furniture library in CF context.
   *
   * @var array<int, string>
   */
  private const CUSTOM_FURNITURE_BUNDLES = [
    "hero_banner",
    "text_block",
    "section_heading",
    "accordion_gallery",
    "accordion_steps",
    "video",
    "image_text",
    "image_grid",
    "cta_buttons",
    "logo_grid",
    "brand_list",
    "video_grid",
    "webform_block",
    "faq_tabs",
    "cta_banner",
  ];

  public function __construct(
    private readonly PageContextResolver $pageContextResolver,
    private readonly ContactParagraphViewModelBuilder $contactParagraphViewModelBuilder,
    private readonly LeadWebformViewBuilder $leadWebformViewBuilder,
    private readonly CustomFurnitureViewModelBuilder $customFurnitureViewModelBuilder,
    private readonly ThemeContentBuilder $themeContentBuilder,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Build all paragraph variables/libraries for a rendered paragraph entity.
   *
   * @return array{variables: array<string, mixed>, libraries: array<int, string>}
   *   Structured preprocess payload.
   */
  public function build(object $paragraph, string $langcode, ?NodeInterface $contextNode): array {
    $variables = [];
    $libraries = [];

    $bundle = method_exists($paragraph, "bundle") ? (string) $paragraph->bundle() : "";

    if ($bundle === "section_heading") {
      $variables["indart_section_heading_title"] = (string) ($paragraph->get("field_section_title")->value ?? "");
      $variables["indart_section_heading_intro"] = (string) ($paragraph->get("field_section_intro")->value ?? "");
    }

    if ($bundle === "image_card") {
      $mapped = $this->themeContentBuilder->mapImageCardParagraph($paragraph, $langcode);
      $variables["indart_image_card_title"] = $mapped["title"] ?? "";
      $variables["indart_image_card_subtitle"] = $mapped["subtitle"] ?? "";
      $variables["indart_image_card_url"] = $mapped["cta_url"] ?? "";
      $variables["indart_image_card_label"] = $mapped["cta_label"] ?? "";
      $variables["indart_image_card_image"] = $mapped["image"] ?? [];
    }

    if ($bundle === "hero_video") {
      $posterMedia = $paragraph->get("field_hero_image_media")->entity ?? NULL;
      $variables["indart_hero_video_poster"] = $posterMedia ? $this->mediaRenderBuilder->renderHeroPosterMarkup($posterMedia, $langcode) : [];
      $variables["indart_hero_video_sources"] = $this->themeContentBuilder->heroVideoSources($paragraph);
      $variables["indart_home_h1"] = $this->pathMatcher->isFrontPage()
        ? $this->pageContextResolver->frontPageTitle($langcode)
        : "";
    }

    if ($bundle === "icon_grid") {
      $variables["indart_icon_grid_variant"] = (string) ($paragraph->get("field_grid_variant")->value ?: "usp_row");
      $variables["indart_icon_grid_heading"] = (string) ($paragraph->get("field_grid_heading")->value ?? "");
      $intro = $paragraph->get("field_grid_intro")->first();
      $variables["indart_icon_grid_intro"] = $intro ? (string) $intro->processed : "";
      $variables["indart_icon_grid_items"] = [];

      foreach ($paragraph->get("field_grid_items")->referencedEntities() as $item) {
        $entity = $this->themeContentBuilder->translateEntity($item, $langcode);
        $showIcon = !$entity->hasField("field_show_icon") || (bool) $entity->get("field_show_icon")->value;
        $iconRender = [];
        $media = $entity->get("field_icon_media")->entity ?? NULL;
        if ($media && $showIcon) {
          $iconRender = $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode);
        }
        $variables["indart_icon_grid_items"][] = [
          "icon" => $iconRender,
          "title" => (string) ($entity->get("field_icon_title")->value ?? ""),
          "text" => (string) ($entity->get("field_icon_text")->value ?? ""),
        ];
      }
    }

    if ($bundle === "image_card_pair") {
      $cards = [];
      foreach ($paragraph->get("field_pair_cards")->referencedEntities() as $card) {
        $cards[] = $this->themeContentBuilder->mapImageCardParagraph($card, $langcode);
      }
      $variables["indart_image_card_pair_cards"] = $cards;
    }

    if ($bundle === "views_block") {
      $viewId = trim((string) ($paragraph->get("field_view_machine_name")->value ?? ""));
      $displayId = trim((string) ($paragraph->get("field_view_display_id")->value ?? ""));
      $variables["indart_views_block_content"] = [];
      if ($viewId === "category_cards" && $displayId === "block_home") {
        $variables["indart_views_block_content"] = $this->themeContentBuilder->buildHomeCategoryCards($langcode);
      }
      elseif ($viewId !== "" && $displayId !== "") {
        $variables["indart_views_block_content"] = $this->themeContentBuilder->buildViewRenderable($viewId, $displayId);
      }
    }

    $isContactContext = $contextNode instanceof NodeInterface
      && $contextNode->bundle() === "page"
      && $this->pageContextResolver->isContactPage($contextNode);
    $isCustomFurnitureContext = $contextNode instanceof NodeInterface
      && $contextNode->bundle() === "page"
      && $this->pageContextResolver->isCustomFurniturePage($contextNode);

    if ($isContactContext) {
      $contactViewModel = $this->contactParagraphViewModelBuilder->build($paragraph, $langcode);
      if (is_array($contactViewModel) && $contactViewModel !== []) {
        foreach ($contactViewModel as $key => $value) {
          $variables[$key] = $value;
        }
      }

      if ($bundle === "lead_form") {
        $variables["indart_contact_form_title"] = trim((string) ($paragraph->get("field_title")->value ?? ""));
        $variables["indart_contact_form_lead"] = $this->themeContentBuilder->entityTextMarkup($paragraph, "field_lead");
        $variables["indart_contact_form"] = $this->leadWebformViewBuilder->buildContactWebform($paragraph, $langcode, $contextNode);
      }
    }

    if (!$isCustomFurnitureContext) {
      return [
        "variables" => $variables,
        "libraries" => $libraries,
      ];
    }

    if (in_array($bundle, self::CUSTOM_FURNITURE_BUNDLES, TRUE)) {
      $libraries[] = "indart/custom-furniture";
    }

    if ($bundle === "hero_banner") {
      $heroMedia = $paragraph->get("field_media")->entity ?? NULL;
      $overlay = trim((string) ($paragraph->hasField("field_overlay") ? $paragraph->get("field_overlay")->value : "none"));
      if (!in_array($overlay, ["none", "light", "medium", "strong", "gradient"], TRUE)) {
        $overlay = "none";
      }
      $variables["indart_cf_hero_image"] = $heroMedia ? $this->mediaRenderBuilder->renderProductHeroMarkup($heroMedia, $langcode) : [];
      $variables["indart_cf_hero_overlay"] = $overlay;
      $variables["indart_cf_hero_title"] = trim((string) ($paragraph->get("field_title")->value ?? ""));
      $variables["indart_cf_hero_subtitle"] = trim((string) ($paragraph->get("field_subtitle")->value ?? ""));
      $variables["indart_cf_hero_stats"] = [];
      foreach ($paragraph->get("field_items")->referencedEntities() as $item) {
        $entity = $this->themeContentBuilder->translateEntity($item, $langcode);
        $variables["indart_cf_hero_stats"][] = [
          "number" => trim((string) ($entity->get("field_number")->value ?? "")),
          "label" => trim((string) ($entity->get("field_label")->value ?? "")),
        ];
      }
    }

    if ($bundle === "text_block") {
      $variables["indart_cf_text"] = $this->themeContentBuilder->entityTextPlain($paragraph, "field_lead");
      $variables["indart_cf_text_heading"] = $paragraph->hasField("field_title")
        ? trim((string) ($paragraph->get("field_title")->value ?? ""))
        : "";
      $variables["indart_cf_breadcrumb"] = $this->pageContextResolver->buildCustomFurnitureBreadcrumb($contextNode, $langcode);
    }

    if ($bundle === "section_heading") {
      $variables["indart_cf_section_heading"] = [
        "title" => trim((string) ($paragraph->get("field_section_title")->value ?? "")),
        "intro" => $this->themeContentBuilder->entityTextPlain($paragraph, "field_section_intro"),
        "tight" => (bool) ($paragraph->get("field_tight_letter_spacing")->value ?? FALSE),
        "intro_variant" => (string) ($paragraph->get("field_intro_variant")->value ?? "default"),
        "wrapper_class" => trim((string) ($paragraph->get("field_section_class")->value ?? "c-steps-head")),
      ];
    }

    if ($bundle === "accordion_gallery") {
      $variables["indart_cf_accordion_gallery_items"] = $this->customFurnitureViewModelBuilder->buildAccordionGalleryItems(
        $paragraph,
        $langcode,
        fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options),
        fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName)
      );
    }

    if ($bundle === "accordion_steps") {
      $variables["indart_cf_accordion_step_items"] = $this->customFurnitureViewModelBuilder->buildAccordionStepItems(
        $paragraph,
        $langcode,
        fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName)
      );
    }

    if ($bundle === "video") {
      $videoPayload = $this->customFurnitureViewModelBuilder->buildVideoPayload($paragraph);
      $variables["indart_cf_video_url"] = (string) ($videoPayload["url"] ?? "");
      $variables["indart_cf_video_poster"] = (string) ($videoPayload["poster"] ?? "");
      $variables["indart_cf_video_aria"] = (string) $this->stringTranslation->translate("Video prezentare", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
    }

    if ($bundle === "image_text") {
      $media = $paragraph->get("field_image")->entity ?? NULL;
      $variables["indart_cf_image_text_image"] = $media ? $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "cf_image_text", [
        "sizes" => "(max-width:750px) 100vw, 56.25vw",
        "loading" => "lazy",
      ]) : [];
      $variables["indart_cf_image_text_paragraphs"] = $this->themeContentBuilder->entityMultivalueTextMarkup($paragraph, "field_text");
    }

    if ($bundle === "image_grid") {
      $group = trim((string) ($paragraph->get("field_lightbox_group")->value ?? ""));
      $variables["indart_cf_image_grid_group"] = $group !== "" ? $group : "grid-" . $paragraph->id();
      $variables["indart_cf_image_grid_mobile_limit"] = max(0, (int) ($paragraph->get("field_mobile_limit")->value ?? 0));
      $variables["indart_cf_image_grid_images"] = $this->customFurnitureViewModelBuilder->buildImageGridItems(
        $paragraph,
        $langcode,
        fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options)
      );
      $variables["indart_cf_image_grid_more_label"] = (string) $this->stringTranslation->translate("Vezi toate imaginile", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
      $variables["indart_cf_image_grid_aria"] = $paragraph->hasField("field_title")
        ? trim((string) ($paragraph->get("field_title")->value ?? ""))
        : "";
    }

    if ($bundle === "cta_buttons") {
      $variables["indart_cf_cta_buttons"] = $this->customFurnitureViewModelBuilder->buildCtaButtons($paragraph, $langcode);
      $variables["indart_cf_contact_url"] = $this->pageContextResolver->contactUrl($langcode);
    }

    if ($bundle === "logo_grid") {
      $variables["indart_cf_logo_items"] = $this->customFurnitureViewModelBuilder->buildLogoItems(
        $paragraph,
        $langcode,
        fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options)
      );
    }

    if ($bundle === "brand_list") {
      $fieldName = $paragraph->hasField("field_brand_names") ? "field_brand_names" : "field_items";
      $variables["indart_cf_brands"] = array_map(
        static fn(array $item): string => trim((string) ($item["value"] ?? "")),
        $paragraph->get($fieldName)->getValue()
      );
      $variables["indart_cf_brands"] = array_values(array_filter($variables["indart_cf_brands"], static fn(string $value): bool => $value !== ""));
    }

    if ($bundle === "video_grid") {
      $variables["indart_cf_video_grid"] = $this->customFurnitureViewModelBuilder->buildVideoGridItems($paragraph);
    }

    if ($bundle === "webform_block") {
      $variables["indart_cf_webform_title"] = trim((string) ($paragraph->get("field_title")->value ?? ""));
      $variables["indart_cf_webform_lead"] = $this->themeContentBuilder->entityTextMarkup($paragraph, "field_lead");
      $variables["indart_cf_webform"] = $this->leadWebformViewBuilder->buildCustomFurnitureWebform($paragraph, $langcode, $contextNode);
    }

    if ($bundle === "faq_tabs") {
      $variables["indart_cf_faq_tabs"] = $this->customFurnitureViewModelBuilder->buildFaqTabsPayload(
        $paragraph,
        $langcode,
        fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName)
      );
    }

    if ($bundle === "cta_banner") {
      $variables["indart_cf_cta_banner_title"] = trim((string) ($paragraph->get("field_title")->value ?? ""));
      $link = $paragraph->get("field_link")->first();
      $rawCtaBannerUrl = $link ? $link->getUrl()->toString() : "";
      $normalizedUrl = $this->pageContextResolver->normalizeAnchorUrl($rawCtaBannerUrl);
      $variables["indart_cf_cta_banner_url"] = $normalizedUrl;
      $variables["indart_cf_cta_banner_label"] = trim((string) ($link?->title ?? "")) ?: (string) $this->stringTranslation->translate("Contactați-ne", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
      $variables["indart_cf_cta_banner_action"] = $this->pageContextResolver->actionMode($paragraph, $normalizedUrl);
      $variables["indart_cf_contact_url"] = $this->pageContextResolver->contactUrl($langcode);
      $variables["indart_cf_consult_dialog_title"] = $langcode === "ru" ? "Заказать консультацию" : "Solicită o consultanță";
      $variables["indart_cf_consult_dialog_intro"] = $langcode === "ru"
        ? "Оставьте контакты, и менеджер INDART свяжется с вами, чтобы обсудить проект."
        : "Lăsați datele și un manager INDART vă sună pentru a discuta proiectul.";
      $variables["indart_cf_close_label"] = $langcode === "ru" ? "Закрыть" : "Închide";
      $variables["indart_cf_consult_form"] = $this->leadWebformViewBuilder->buildConsultationWebform($contextNode, $langcode);
    }

    return [
      "variables" => $variables,
      "libraries" => $libraries,
    ];
  }

}
