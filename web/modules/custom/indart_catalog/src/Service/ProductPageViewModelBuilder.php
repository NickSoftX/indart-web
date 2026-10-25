<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\indart_site\Service\MediaRenderBuilder;
use Drupal\indart_site\Service\PageContextResolver;
use Drupal\indart_site\Service\ThemeContentBuilder;
use Drupal\node\NodeInterface;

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
    $gallery = $this->mediaRenderBuilder->mediaItems($sourceNode, "field_gallery", $langcode, "product_gallery", "(max-width:750px) 99vw, (max-width:1000px) 99vw, 70vw");
    $interior = $this->mediaRenderBuilder->mediaItems($sourceNode, "field_interior_gallery", $langcode, "gallery", "(max-width:750px) 100vw, 48vw");

    $messenger = [
      "whatsapp" => "",
      "telegram" => "",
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
    }

    $specRows = $this->productContentBuilder->buildSpecs($node, $langcode);
    if (!is_array($specRows)) {
      $specRows = [];
    }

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
            "markup" => $this->mediaRenderBuilder->renderMediaMarkup($swatchMedia, $langcode, "gallery", [
              "sizes" => "(max-width:750px) 48vw, 26vw",
              "loading" => "lazy",
              "alt" => (string) ($swatch["alt"] ?? ""),
            ]),
            "caption" => (string) ($swatch["caption"] ?? ""),
          ];
        }
        $fabrics[] = [
          "kicker" => (string) $this->stringTranslation->translate("Colecție", [], [
            "context" => "indart",
            "langcode" => $langcode,
          ]),
          "name" => (string) ($group["name"] ?? ""),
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
          ]);
        }
        $variants[] = [
          "variant_id" => (int) ($item["variant_id"] ?? 0),
          "name" => (string) ($item["name"] ?? ""),
          "dimensions" => (string) ($item["dimensions"] ?? ""),
          "price" => (float) ($item["price"] ?? 0),
          "old_price" => (float) ($item["old_price"] ?? 0),
          "discount" => isset($item["discount"]) ? (is_int($item["discount"]) ? $item["discount"] : NULL) : NULL,
          "image" => $imageRender,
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

    $infoTabs = $this->productInfoTabsBuilder->build($langcode);
    if (!is_array($infoTabs)) {
      $infoTabs = [];
    }

    return [
      "hero_image" => $heroMedia ? $this->mediaRenderBuilder->renderProductHeroMarkup($heroMedia, $langcode) : [],
      "breadcrumb" => $this->pageContextResolver->buildProductBreadcrumb($node, $langcode),
      "kicker" => trim((string) ($node->get("field_kicker")->value ?? "")),
      "title" => $node->label(),
      "lead" => $leadMarkup,
      "gallery" => $gallery,
      "spec_rows" => $specRows,
      "fabrics" => $fabrics,
      "interior" => $interior,
      "video" => $video,
      "variants" => $variants,
      "price_note" => $priceNote,
      "info_tabs" => $infoTabs,
      "messenger" => $messenger,
      "projects" => $projects,
      "order_form" => $orderForm,
      "materials_url" => $localizedBase . "/materiale",
    ];
  }

}
