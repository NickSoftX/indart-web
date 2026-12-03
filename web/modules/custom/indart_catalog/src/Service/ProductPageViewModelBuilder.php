<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\Component\Utility\Html;
use Drupal\taxonomy\TermInterface;
use Drupal\indart_site\Service\MediaRenderBuilder;
use Drupal\indart_site\Service\NavigationViewModelBuilder;
use Drupal\indart_site\Service\PageContextResolver;
use Drupal\indart_site\Service\ThemeContentBuilder;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Builds full product page view-model outside the theme layer.
 */
final class ProductPageViewModelBuilder {

  public function __construct(
    private readonly ProductContentBuilder $productContentBuilder,
    private readonly ProductSupportBuilder $productSupportBuilder,
    private readonly ProductInfoTabsBuilder $productInfoTabsBuilder,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly ThemeContentBuilder $themeContentBuilder,
    private readonly PageContextResolver $pageContextResolver,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TranslationInterface $stringTranslation,
    private readonly AliasManagerInterface $pathAliasManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly NavigationViewModelBuilder $navigationViewModelBuilder,
  ) {}

  /**
   * Build product payload consumed by `node--product--full.html.twig`.
   *
   * @return array<string, mixed>
   *   View-model for product page rendering.
   */
  public function build(NodeInterface $node, string $langcode): array {
    $sourceNode = $node->getUntranslated();
    $frontUrl = Url::fromRoute("<front>")->toString();
    $pathPrefix = trim($frontUrl, "/");
    $localizedBase = $pathPrefix === "" ? "" : "/" . $pathPrefix;

    $heroMedia = NULL;
    if ($sourceNode->hasField("field_hero_image") && !$sourceNode->get("field_hero_image")->isEmpty()) {
      $heroMedia = $sourceNode->get("field_hero_image")->entity;
    }
    if (!$heroMedia && $sourceNode->hasField("field_gallery") && !$sourceNode->get("field_gallery")->isEmpty()) {
      $heroMedia = $sourceNode->get("field_gallery")->entity;
    }

    $leadMarkup = $this->themeContentBuilder->nodeTextMarkup($node, "field_lead");
    if ($leadMarkup === []) {
      $leadMarkup = $this->themeContentBuilder->nodeTextMarkup($node, "field_intro");
    }

    $priceNote = $this->themeContentBuilder->nodeTextMarkup($node, "field_price_note");
    $gallery = $this->galleryWithoutHero(
      $this->mediaRenderBuilder->mediaItems($sourceNode, "field_gallery", $langcode, "product_gallery", "(max-width:750px) 99vw, (max-width:1000px) 99vw, 70vw", (string) $node->label()),
      $heroMedia,
    );
    $interior = $this->mediaRenderBuilder->mediaItems($sourceNode, "field_interior_gallery", $langcode, "gallery", "(max-width:750px) 100vw, 48vw", (string) $node->label());

    $messenger = [
      "whatsapp" => "",
      "telegram" => "",
      "viber" => "",
    ];
    foreach ((array) $this->configFactory->get("indart_site.settings")->get("messenger") as $key => $value) {
      if ($key === "whatsapp") {
        $phone = preg_replace("/[^0-9]/", "", (string) $value) ?? "";
        $messenger["whatsapp"] = $phone !== "" ? "https://wa.me/{$phone}" : "";
      }
      if ($key === "telegram") {
        $handle = trim((string) $value);
        if ($handle !== "") {
          $messenger["telegram"] = str_starts_with($handle, "http") ? $handle : "https://t.me/" . ltrim($handle, "@");
        }
      }
      if ($key === "viber") {
        $viber = preg_replace("/[^0-9+]/", "", (string) $value) ?? "";
        if ($viber !== "") {
          $messenger["viber"] = "viber://chat?number=" . rawurlencode($viber);
        }
      }
    }
    if ($messenger["viber"] === "") {
      $phoneLinks = $this->navigationViewModelBuilder->buildContactPhoneLinks($langcode);
      $primaryPhone = (string) ($phoneLinks[0]["href"] ?? "");
      $phoneDigits = preg_replace("/[^0-9+]/", "", str_replace("tel:", "", $primaryPhone)) ?? "";
      if ($phoneDigits !== "") {
        $messenger["viber"] = "viber://chat?number=" . rawurlencode($phoneDigits);
      }
    }

    $specRows = $this->productContentBuilder->buildSpecs($node, $langcode);
    if (!is_array($specRows)) {
      $specRows = [];
    }
    $specRows[] = [
      "label" => (string) $this->stringTranslation->translate("Garanție", [], ["context" => "indart", "langcode" => $langcode]),
      "values" => [
        [
          "text" => (string) $this->stringTranslation->translate("24 luni", [], ["context" => "indart", "langcode" => $langcode]),
          "is_default" => TRUE,
        ],
      ],
    ];

    $fabrics = [];
    $fabricGroups = $this->productContentBuilder->buildFabrics($sourceNode, $langcode);
    if (is_array($fabricGroups)) {
      foreach ($fabricGroups as $group) {
        $swatches = [];
        foreach ((array) ($group["swatches"] ?? []) as $swatch) {
          $swatchMedia = $swatch["media"] ?? NULL;
          if (!$swatchMedia) {
            continue;
          }
          $swatches[] = [
            "markup" => $this->mediaRenderBuilder->renderMediaMarkup($swatchMedia, $langcode, "thumbnail", [
              "sizes" => "80px",
              "loading" => "lazy",
              "alt" => (string) ($swatch["alt"] ?? ""),
            ]),
            "caption" => (string) ($swatch["caption"] ?? ""),
            "full" => (string) ($swatch["full"] ?? ""),
            "alt" => (string) ($swatch["alt"] ?? ""),
          ];
        }
        $fabrics[] = [
          "id" => (string) ($group["id"] ?? ""),
          "kicker" => (string) $this->stringTranslation->translate("Colecție", [], [
            "context" => "indart",
            "langcode" => $langcode,
          ]),
          "name" => (string) ($group["name"] ?? ""),
          "slug" => Html::getId((string) ($group["name"] ?? "")),
          "props" => is_array($group["props"] ?? NULL) ? $group["props"] : [],
          "swatches" => $swatches,
        ];
      }
    }

    $projects = [];
    $projectMedia = $this->productContentBuilder->buildProjectMedia($sourceNode, $langcode);
    if (is_array($projectMedia)) {
      foreach ($projectMedia as $item) {
        $media = $item["media"] ?? NULL;
        if (!$media) {
          continue;
        }
        $projects[] = [
          "thumb" => $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "project_portrait", [
            "sizes" => "330px",
            "loading" => "lazy",
          ]),
          "full" => (string) ($item["full"] ?? ""),
          "alt" => (string) ($item["alt"] ?? ""),
          "title" => (string) ($item["title"] ?? ""),
          "description" => (string) ($item["description"] ?? ""),
        ];
      }
    }

    $variants = [];
    $rawVariants = $this->productContentBuilder->buildVariants($node, $langcode);
    if (is_array($rawVariants)) {
      foreach ($rawVariants as $item) {
        $imageRender = [];
        $media = $item["image_media"] ?? NULL;
        if ($media) {
          $imageRender = $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "variant_card", [
            "sizes" => "(max-width:750px) 96vw, 48vw",
            "loading" => "lazy",
            "decoding" => "async",
            "alt" => (string) ($item["image_alt"] ?? ""),
            "alt_fallback" => (string) $node->label(),
          ]);
        }
        $imageUrl = "";
        if ($media && method_exists($media, "hasField") && $media->hasField("field_media_image") && !$media->get("field_media_image")->isEmpty()) {
          $file = $media->get("field_media_image")->entity;
          if ($file && method_exists($file, "getFileUri")) {
            $imageUrl = $this->fileUrlGenerator->generateString($file->getFileUri());
          }
        }
        $variantName = (string) ($item["name"] ?? "");
        $variantShortLabel = (string) ($item["short_label"] ?? "");
        if (str_starts_with($langcode, "ru")) {
          $variantName = preg_replace('/(\\d(?:\\.\\d)?)\\s*м\\b/u', '$1 m', $variantName) ?? $variantName;
          $variantShortLabel = preg_replace('/(\\d(?:\\.\\d)?)\\s*м\\b/u', '$1 m', $variantShortLabel) ?? $variantShortLabel;
        }
        $variants[] = [
          "variant_id" => (int) ($item["variant_id"] ?? 0),
          "name" => $variantName,
          "short_label" => $variantShortLabel,
          "option_label" => (string) ($item["option_label"] ?? ""),
          "dimensions" => (string) ($item["dimensions"] ?? ""),
          "price" => (float) ($item["price"] ?? 0),
          "old_price" => (float) ($item["old_price"] ?? 0),
          "discount" => isset($item["discount"]) ? (is_int($item["discount"]) ? $item["discount"] : NULL) : NULL,
          "image" => $imageRender,
          "image_url" => $imageUrl,
          "is_default" => !empty($item["is_default"]),
          "price_display" => (string) ($item["price_display"] ?? ""),
          "old_price_display" => (string) ($item["old_price_display"] ?? ""),
          "erp_item_code" => (string) ($item["erp_item_code"] ?? ""),
        ];
      }
    }

    $video = [
      "youtube_id" => "",
      "poster_url" => "",
      "title" => "",
    ];
    $videoPayload = $this->productSupportBuilder->buildVideoPayload($sourceNode, $langcode);
    if (is_array($videoPayload)) {
      $video = $videoPayload + $video;
    }

    $source = $this->pageContextResolver->sourceSlug($node);
    $orderForm = $this->productSupportBuilder->buildOrderForm($node, $langcode, $source);
    if (!is_array($orderForm)) {
      $orderForm = [];
    }

    $infoTabs = $this->infoTabs($langcode);
    if ($variants !== [] && !array_filter($variants, static fn (array $variant): bool => !empty($variant["is_default"]))) {
      $cheapest = 0;
      foreach ($variants as $index => $variant) {
        $price = (float) ($variant["price"] ?? 0);
        $best = (float) ($variants[$cheapest]["price"] ?? 0);
        if ($price > 0 && ($best <= 0 || $price < $best)) {
          $cheapest = $index;
        }
      }
      $variants[$cheapest]["is_default"] = TRUE;
    }
    $slides = $this->mediaRenderBuilder->mediaItems($sourceNode, "field_gallery", $langcode, "product_gallery", "(max-width: 680px) 100vw, 58vw", (string) $node->label());
    $usps = $this->configFactory->get("indart_site.settings")->get("product_usps");
    if (!is_array($usps) || $usps === []) {
      $usps = [
        (string) $this->stringTranslation->translate("Producție proprie INDART, Chișinău", [], ["context" => "indart", "langcode" => $langcode]),
        (string) $this->stringTranslation->translate("Termen de execuție 21–30 zile lucrătoare", [], ["context" => "indart", "langcode" => $langcode]),
        (string) $this->stringTranslation->translate("Garanție 24 de luni · livrare și montaj", [], ["context" => "indart", "langcode" => $langcode]),
        (string) $this->stringTranslation->translate("Vezi modelul în showroom, str. Miron Costin 7", [], ["context" => "indart", "langcode" => $langcode]),
      ];
    }

    $category = $this->primaryCategory($sourceNode, $langcode);
    return [
      "hero_image" => $heroMedia ? $this->mediaRenderBuilder->renderProductHeroMarkup($heroMedia, $langcode, (string) $node->label()) : [],
      "kicker" => $this->productKicker($sourceNode, $langcode),
      "title" => $node->label(),
      "lead" => $leadMarkup,
      "gallery" => $gallery,
      "slides" => $slides,
      "spec_rows" => $specRows,
      "fabrics" => $fabrics,
      "interior" => $interior,
      "video" => $video,
      "variants" => $variants,
      "variant_label" => $this->variantGroupLabel($node, $langcode),
      "price_note" => $priceNote,
      "info_tabs" => $infoTabs,
      "messenger" => $messenger,
      "projects" => $projects,
      "order_form" => $orderForm,
      "materials_url" => $this->materialsUrl($langcode, $localizedBase, $fabrics),
      "usps" => array_values(array_filter(array_map(static fn ($line): string => trim((string) $line), $usps))),
      "room" => $this->roomCards($sourceNode, $langcode),
      "related" => $this->relatedCards($sourceNode, $langcode),
      "lines" => $this->offerLines($langcode),
      "category_url" => $category["url"],
      "category_link_label" => $category["label"],
    ];
  }

  /**
   * Product eyebrow: product type + main category branch.
   */
  private function productKicker(NodeInterface $node, string $langcode): string {
    $productType = trim((string) ($node->get("field_kicker")->value ?? ""));
    if ($productType === "" && $node->hasTranslation("ro")) {
      $productType = trim((string) ($node->getTranslation("ro")->get("field_kicker")->value ?? ""));
    }
    if ($productType !== "" && $langcode !== "ro") {
      $productType = (string) $this->stringTranslation->translate($productType, [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]);
    }

    $category = $node->hasField("field_category") ? $node->get("field_category")->entity : NULL;
    if (!$category instanceof TermInterface) {
      return $productType;
    }
    if ($category->hasTranslation($langcode)) {
      $category = $category->getTranslation($langcode);
    }
    if ($category->hasField("parent") && !$category->get("parent")->isEmpty()) {
      $parent = $category->get("parent")->entity;
      if ($parent instanceof TermInterface) {
        $category = $parent->hasTranslation($langcode) ? $parent->getTranslation($langcode) : $parent;
      }
    }

    $categoryLabel = trim((string) $category->label());
    if ($productType !== "" && $categoryLabel !== "") {
      return $productType . " · " . $categoryLabel;
    }
    return $productType !== "" ? $productType : $categoryLabel;
  }

  /**
   * Title of the variant buttons, from the product field.
   */
  private function variantGroupLabel(NodeInterface $node, string $langcode): string {
    $label = trim((string) ($node->get("field_variant_label")->value ?? ""));
    if ($label === "" && $node->hasTranslation("ro")) {
      $label = trim((string) ($node->getTranslation("ro")->get("field_variant_label")->value ?? ""));
    }
    return $label !== "" ? $label : (string) $this->stringTranslation->translate("Variantă", [], ["context" => "indart", "langcode" => $langcode]);
  }

  /**
   * Localized /materiale URL, anchored on the first referenced collection.
   *
   * @param string $langcode
   *   Language code.
   * @param string $localizedBase
   *   Language prefix, e.g. "/ru", or empty for default.
   * @param array<int, array<string, mixed>> $fabrics
   *   Fabric groups already mapped for the product.
   */
  private function materialsUrl(string $langcode, string $localizedBase, array $fabrics): string {
    $internal = $this->pathAliasManager->getPathByAlias("/materiale", "ro");
    $path = "/materiale";
    if (str_starts_with($internal, "/node/")) {
      $alias = $this->pathAliasManager->getAliasByPath($internal, $langcode);
      $path = $alias !== "" ? $alias : $path;
    }
    elseif ($langcode === "ru") {
      $path = "/materialy";
    }
    $url = ($localizedBase !== "" ? $localizedBase : "") . $path;
    $anchor = (string) ($fabrics[0]["id"] ?? "");
    return $anchor !== "" ? $url . "#" . $anchor : $url;
  }

  /**
   * Drop the hero image from gallery slides; hide the slider below 2 extras.
   *
   * @param array<int, array<string, mixed>> $slides
   *   Gallery slides.
   * @param object|null $heroMedia
   *   Hero media entity.
   *
   * @return array<int, array<string, mixed>>
   *   Slides to render, or empty to skip the gallery.
   */
  private function galleryWithoutHero(array $slides, ?object $heroMedia): array {
    $heroMid = 0;
    $heroFid = 0;
    if ($heroMedia && method_exists($heroMedia, "id")) {
      $heroMid = (int) $heroMedia->id();
      if (method_exists($heroMedia, "hasField") && $heroMedia->hasField("field_media_image") && !$heroMedia->get("field_media_image")->isEmpty()) {
        $heroFid = (int) ($heroMedia->get("field_media_image")->target_id ?? 0);
      }
    }
    $filtered = [];
    foreach ($slides as $slide) {
      $mid = (int) ($slide["media_id"] ?? 0);
      $fid = (int) ($slide["fid"] ?? 0);
      if ($heroMid > 0 && $mid === $heroMid) {
        continue;
      }
      if ($heroFid > 0 && $fid === $heroFid) {
        continue;
      }
      $filtered[] = $slide;
    }
    return count($filtered) >= 2 ? array_values($filtered) : [];
  }

  /**
   * Sibling categories with a card image, for the room section.
   *
   * @return array<int, array{title: string, url: string, subtitle: string, image: mixed}>
   *   Up to three cards.
   */
  private function roomCards(NodeInterface $node, string $langcode): array {
    $termStorage = $this->entityTypeManager->getStorage("taxonomy_term");
    $beds = $termStorage->load(2);
    $wardrobes = $termStorage->load(3);
    if (!$beds instanceof TermInterface || !$wardrobes instanceof TermInterface) {
      return [];
    }

    $beds = $beds->hasTranslation($langcode) ? $beds->getTranslation($langcode) : $beds;
    $wardrobes = $wardrobes->hasTranslation($langcode) ? $wardrobes->getTranslation($langcode) : $wardrobes;

    $cards = [];
    foreach ([
      [
        "term" => $beds,
        "url_term" => $termStorage->load(24),
        "title" => (string) $this->stringTranslation->translate("Noptiere", [], ["context" => "indart", "langcode" => $langcode]),
        "subtitle" => (string) $this->stringTranslation->translate("În aceeași tapițerie și finisaj", [], ["context" => "indart", "langcode" => $langcode]),
      ],
      [
        "term" => $wardrobes,
        "url_term" => $termStorage->load(42),
        "title" => (string) $this->stringTranslation->translate("Dulapuri cupe", [], ["context" => "indart", "langcode" => $langcode]),
        "subtitle" => (string) $this->stringTranslation->translate("Pe dimensiunile dormitorului tău", [], ["context" => "indart", "langcode" => $langcode]),
      ],
    ] as $item) {
      $term = $item["term"];
      if (!$term instanceof TermInterface || !$term->hasField("field_card_image") || $term->get("field_card_image")->isEmpty()) {
        continue;
      }
      $urlTerm = $item["url_term"] ?? NULL;
      if (!$urlTerm instanceof TermInterface) {
        $urlTerm = $term;
      }
      $urlTerm = $urlTerm->hasTranslation($langcode) ? $urlTerm->getTranslation($langcode) : $urlTerm;
      $media = $term->get("field_card_image")->entity;
      if (!$media) {
        continue;
      }
      $cards[] = [
        "title" => $item["title"],
        "url" => $urlTerm->toUrl()->toString(),
        "subtitle" => $item["subtitle"],
        "image" => $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "card", [
          "sizes" => "(max-width:680px) 50vw, (max-width:1100px) 33vw, 25vw",
          "loading" => "lazy",
          "alt" => (string) $item["title"],
        ]),
      ];
    }
    return $cards;
  }

  /**
   * Three other products from the same category.
   *
   * @return array<int, array{title: string, url: string, kind: string, price: string, image: mixed}>
   *   Related cards.
   */
  private function relatedCards(NodeInterface $node, string $langcode): array {
    $tid = $node->hasField("field_category") ? (int) $node->get("field_category")->target_id : 0;
    if ($tid === 0) {
      return [];
    }
    $nids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->condition("type", "product")
      ->condition("status", 1)
      ->condition("field_category.target_id", $tid)
      ->condition("nid", (int) $node->id(), "<>")
      ->sort("field_weight", "ASC")
      ->range(0, 20)
      ->accessCheck(TRUE)
      ->execute();
    $cards = [];
    foreach ($this->entityTypeManager->getStorage("node")->loadMultiple($nids) as $related) {
      if (!$related instanceof NodeInterface) {
        continue;
      }
      $related = $related->hasTranslation($langcode) ? $related->getTranslation($langcode) : $related;
      $media = NULL;
      foreach (["field_hero_image", "field_gallery"] as $fieldName) {
        if ($related->hasField($fieldName) && !$related->get($fieldName)->isEmpty()) {
          $media = $related->get($fieldName)->entity;
          break;
        }
      }
      $imageSrc = "";
      if ($media && method_exists($media, "hasField") && $media->hasField("field_media_image") && !$media->get("field_media_image")->isEmpty()) {
        $file = $media->get("field_media_image")->entity;
        if ($file && method_exists($file, "getFileUri")) {
          $imageSrc = $this->fileUrlGenerator->generateString((string) $file->getFileUri());
        }
      }
      $amount = $this->productContentBuilder->minVariantPrice($related);
      $pricePrefix = "";
      $priceValue = "";
      $price = "";
      if ($amount > 0) {
        $pricePrefix = (string) $this->stringTranslation->translate($langcode === "ru" ? "от" : "de la", [], ["context" => "indart", "langcode" => $langcode]);
        $priceValue = number_format($amount, 0, ".", " ") . " " . ($langcode === "ru" ? "лей" : "lei");
      }
      else {
        $price = (string) $this->stringTranslation->translate($langcode === "ru" ? "Цена по запросу" : "Preț la cerere", [], ["context" => "indart", "langcode" => $langcode]);
      }
      $cards[] = [
        "title" => (string) $related->label(),
        "url" => $related->toUrl()->toString(),
        "kind" => trim((string) ($related->get("field_kicker")->value ?? "")),
        "price" => $price,
        "price_prefix" => $pricePrefix,
        "price_value" => $priceValue,
        "demo_key" => trim((string) ($related->get("field_demo_key")->value ?? "")),
        "image_src" => $imageSrc,
        "image" => $media ? $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "card", [
          "sizes" => "(max-width:680px) 50vw, (max-width:1100px) 33vw, 25vw",
          "loading" => "lazy",
        ]) : [],
      ];
    }
    $priority = ["eliza" => 0, "corina" => 1, "mona-liza" => 2];
    usort($cards, static function (array $a, array $b) use ($priority): int {
      $pa = $priority[$a["demo_key"] ?? ""] ?? 99;
      $pb = $priority[$b["demo_key"] ?? ""] ?? 99;
      if ($pa !== $pb) {
        return $pa <=> $pb;
      }
      return strcmp((string) ($a["title"] ?? ""), (string) ($b["title"] ?? ""));
    });
    $cards = array_slice($cards, 0, 3);
    foreach ($cards as &$card) {
      unset($card["demo_key"]);
    }
    unset($card);
    return $cards;
  }

  /**
   * Payment, delivery and assembly copy from site settings.
   *
   * @return array<int, array{id: string, label: string, content: array<string, mixed>}>
   *   Tabs for the product page.
   */
  private function infoTabs(string $langcode): array {
    $configured = $this->configFactory->get("indart_site.settings")->get("product_info_tabs");
    if (!is_array($configured) || $configured === []) {
      $fallback = $this->productInfoTabsBuilder->build($langcode);
      return is_array($fallback) ? $fallback : [];
    }
    $tabs = [];
    foreach ($configured as $tab) {
      if (!is_array($tab)) {
        continue;
      }
      $body = trim((string) ($tab["body"] ?? ""));
      if ($body === "") {
        continue;
      }
      $tabs[] = [
        "id" => (string) ($tab["id"] ?? "tab"),
        "label" => (string) ($tab["label"] ?? ""),
        "content" => [
          "#type" => "processed_text",
          "#text" => $body,
          "#format" => "basic_html",
        ],
      ];
    }
    return $tabs;
  }

  /**
   * Phone, email and showroom lines for the offer section.
   *
   * @return array<int, array{label: string, url: string}>
   *   Contact lines.
   */
  private function offerLines(string $langcode): array {
    $contact = $this->navigationViewModelBuilder->buildContactLines($langcode);
    $lines = [];
    $phone = $contact["phones"][0] ?? NULL;
    if (is_array($phone) && ($phone["label"] ?? "") !== "") {
      $lines[] = [
        "label" => (string) $phone["label"],
        "url" => (string) ($phone["href"] ?? ""),
      ];
    }
    $email = trim((string) ($contact["email"] ?? ""));
    if ($email !== "") {
      $lines[] = ["label" => $email, "url" => "mailto:" . $email];
    }
    $showroom = trim((string) $this->configFactory->get("indart_site.settings")->get("chrome.showroom_label"));
    if ($showroom !== "") {
      $lines[] = ["label" => $showroom, "url" => ""];
    }
    return $lines;
  }

  /**
   * Primary category is the first field value: URL and link label.
   *
   * @return array{url: string, label: string}
   *   Category link, or empty strings.
   */
  private function primaryCategory(NodeInterface $node, string $langcode): array {
    $term = $node->hasField("field_category") ? $node->get("field_category")->entity : NULL;
    if (!$term instanceof TermInterface) {
      return ["url" => "", "label" => ""];
    }
    if ($term->hasTranslation($langcode)) {
      $term = $term->getTranslation($langcode);
    }
    $name = mb_strtolower((string) $term->label());
    return [
      "url" => $term->toUrl()->toString(),
      "label" => (string) $this->stringTranslation->translate("Toate @name", [
        "@name" => $name,
      ], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
    ];
  }

}
