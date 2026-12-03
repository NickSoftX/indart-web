<?php

declare(strict_types=1);

namespace Drupal\indart_seo\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\indart_site\Text\PlainText;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds INDART JSON-LD payloads from editable content/components.
 */
final class SeoSchemaBuilder {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Check whether a node is the configured contact page.
   */
  public function isContactPage(NodeInterface $node): bool {
    if ($node->bundle() !== "page") {
      return FALSE;
    }
    $configuredNodeId = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($configuredNodeId <= 0) {
      return FALSE;
    }
    return (int) $node->getUntranslated()->id() === $configuredNodeId;
  }

  /**
   * Build contact-page schema graph and cache metadata.
   *
   * @return array{graph: array<int, array<string, mixed>>, cache_tags: array<int, string>}
   *   Graph payload and cache tags.
   */
  public function buildContactGraph(NodeInterface $node, string $langcode): array {
    $contactNode = $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
    $organization = $this->buildOrganization($contactNode, $langcode);
    $graph = [];
    if ($organization !== []) {
      $graph[] = $organization;
    }
    $graph = array_merge($graph, $this->buildStores($contactNode, $langcode, (string) ($organization["@id"] ?? "")));

    $cacheTags = $contactNode->getCacheTags();
    $footerBlock = $this->loadFooterContactsBlock($langcode);
    if ($footerBlock instanceof EntityInterface) {
      $cacheTags = array_merge($cacheTags, $footerBlock->getCacheTags());
    }
    $cacheTags = array_merge($cacheTags, ["config:system.menu.indart_social", "config:block.block.indart_footer_contacts"]);

    return [
      "graph" => $graph,
      "cache_tags" => array_values(array_unique($cacheTags)),
    ];
  }

  /**
   * Build Product JSON-LD graph for product detail pages.
   *
   * @return array{graph: array<int, array<string, mixed>>, cache_tags: array<int, string>}
   *   Product graph payload and cache metadata.
   */
  public function buildProductGraph(NodeInterface $node, string $langcode): array {
    $productNode = $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
    $url = $productNode->toUrl("canonical", ["absolute" => TRUE])->toString();
    $description = "";
    if ($productNode->hasField("field_lead") && !$productNode->get("field_lead")->isEmpty()) {
      $description = PlainText::fromHtml((string) ($productNode->get("field_lead")->value ?? ""));
    }
    if ($description === "" && $productNode->hasField("field_intro") && !$productNode->get("field_intro")->isEmpty()) {
      $description = PlainText::fromHtml((string) ($productNode->get("field_intro")->value ?? ""));
    }

    $graph = [[
      "@context" => "https://schema.org",
      "@type" => "Product",
      "name" => $productNode->label(),
      "description" => $description,
      "url" => $url,
      "brand" => [
        "@type" => "Brand",
        "name" => "INDART",
      ],
    ]];

    $imageUrls = $this->productImageUrls($productNode);
    if ($imageUrls !== []) {
      $graph[0]["image"] = $imageUrls;
    }

    $offers = $this->buildProductOffers($productNode, $url, $langcode);
    if ($offers !== []) {
      $prices = array_values(array_filter(array_map(static function (array $offer): float {
        return isset($offer["price"]) ? (float) $offer["price"] : 0.0;
      }, $offers), static fn(float $price): bool => $price > 0));
      if ($prices !== []) {
        $graph[0]["offers"] = [
          "@type" => "AggregateOffer",
          "priceCurrency" => "MDL",
          "offerCount" => count($offers),
          "lowPrice" => number_format(min($prices), 2, ".", ""),
          "highPrice" => number_format(max($prices), 2, ".", ""),
          "offers" => $offers,
        ];
      }
    }

    return [
      "graph" => $this->removeEmptyGraphItems($graph),
      "cache_tags" => $productNode->getCacheTags(),
    ];
  }

  /**
   * Build token payload for organization-derived values.
   *
   * @return array<string, string>
   *   Scalar token data.
   */
  public function organizationTokenValues(string $langcode): array {
    $contactNode = $this->loadContactPage($langcode);
    if (!$contactNode) {
      return [
        "organization_name" => "INDART",
        "organization_legal_name" => "",
        "organization_tax_id" => "",
        "organization_vat_id" => "",
        "organization_address" => "",
        "organization_telephone" => "",
        "organization_email" => "",
        "organization_same_as" => "",
        "default_og_image" => "",
      ];
    }

    $organization = $this->buildOrganization($contactNode, $langcode);
    $sameAs = isset($organization["sameAs"]) && is_array($organization["sameAs"]) ? $organization["sameAs"] : [];
    $telephone = isset($organization["telephone"]) && is_array($organization["telephone"])
      ? (string) reset($organization["telephone"])
      : (string) ($organization["telephone"] ?? "");

    return [
      "organization_name" => (string) ($organization["name"] ?? "INDART"),
      "organization_legal_name" => (string) ($organization["legalName"] ?? ""),
      "organization_tax_id" => (string) ($organization["taxID"] ?? ""),
      "organization_vat_id" => (string) ($organization["vatID"] ?? ""),
      "organization_address" => (string) (($organization["address"]["streetAddress"] ?? "")),
      "organization_telephone" => $telephone,
      "organization_email" => (string) ($organization["email"] ?? ""),
      "organization_same_as" => implode(",", array_map(static fn(string $item): string => trim($item), $sameAs)),
      "default_og_image" => $this->defaultOgImageUrl(),
    ];
  }

  /**
   * Build organization schema object from contact components/footer/menu.
   *
   * @return array<string, mixed>
   *   Organization schema.
   */
  private function buildOrganization(NodeInterface $contactNode, string $langcode): array {
    $legal = $this->extractLegalData($contactNode, $langcode);
    $footer = $this->extractFooterContacts($langcode);

    $defaultLanguage = $this->languageManager->getDefaultLanguage();
    $contactDefault = $contactNode->hasTranslation($defaultLanguage->getId()) ? $contactNode->getTranslation($defaultLanguage->getId()) : $contactNode;
    $contactUrl = $contactDefault->toUrl("canonical", ["absolute" => TRUE])->toString();
    $frontUrl = Url::fromRoute("<front>", [], ["absolute" => TRUE, "language" => $defaultLanguage])->toString();
    $orgId = rtrim($frontUrl, "/") . "/#organization";
    $host = \Drupal::requestStack()->getCurrentRequest()?->getSchemeAndHttpHost() ?? rtrim($frontUrl, "/");
    $logo = rtrim($host . base_path(), "/") . "/" . ltrim(\Drupal::service("extension.list.theme")->getPath("indart") . "/images/logo-indart.svg", "/");

    $organization = [
      "@context" => "https://schema.org",
      "@type" => "Organization",
      "@id" => $orgId,
      "name" => "INDART",
      "url" => $frontUrl,
      "logo" => $logo,
      "legalName" => $legal["legal_name"],
      "taxID" => $legal["tax_id"],
      "vatID" => $legal["vat_id"],
      "address" => [
        "@type" => "PostalAddress",
        "streetAddress" => $legal["address"],
        "addressLocality" => "Chișinău",
        "addressCountry" => "MD",
      ],
      "telephone" => $footer["telephones"],
      "email" => $footer["email"],
    ];
    return $this->removeEmptyValues($organization);
  }

  /**
   * Build FurnitureStore entries from store_location paragraphs.
   *
   * @return array<int, array<string, mixed>>
   *   Store schema entries.
   */
  private function buildStores(NodeInterface $contactNode, string $langcode, string $orgId): array {
    $stores = [];
    $contactUrl = $contactNode->toUrl("canonical", ["absolute" => TRUE])->toString();
    foreach ($this->paragraphsByBundle($contactNode, "store_location", $langcode) as $paragraph) {
      $name = trim((string) ($paragraph->get("field_title")->value ?? ""));
      $address = trim((string) ($paragraph->get("field_address")->value ?? ""));
      $map = "";
      if ($paragraph->hasField("field_geo") && !$paragraph->get("field_geo")->isEmpty()) {
        $map = trim((string) ($paragraph->get("field_geo")->first()?->uri ?? ""));
      }
      $phones = [];
      if ($paragraph->hasField("field_links")) {
        foreach ($paragraph->get("field_links")->getValue() as $link) {
          $uri = trim((string) ($link["uri"] ?? ""));
          if (!str_starts_with($uri, "tel:")) {
            continue;
          }
          $phone = $this->normalizePhoneE164(substr($uri, 4));
          if ($phone !== "") {
            $phones[] = $phone;
          }
        }
      }
      $emails = [];
      if ($paragraph->hasField("field_emails")) {
        foreach ($paragraph->get("field_emails")->getValue() as $item) {
          $value = trim((string) ($item["value"] ?? ""));
          if ($value !== "") {
            $emails[] = $value;
          }
        }
      }

      $store = [
        "@context" => "https://schema.org",
        "@type" => ["FurnitureStore", "LocalBusiness"],
        "name" => $name,
        "url" => $contactUrl,
        "hasMap" => $map,
        "address" => [
          "@type" => "PostalAddress",
          "streetAddress" => $address,
          "addressLocality" => "Chișinău",
          "addressCountry" => "MD",
        ],
        "telephone" => array_values(array_unique($phones)),
        "email" => array_values(array_unique($emails)),
        "openingHoursSpecification" => $this->buildOpeningHoursSpecification($paragraph),
      ];
      if ($orgId !== "") {
        $store["parentOrganization"] = ["@id" => $orgId];
      }
      $stores[] = $this->removeEmptyValues($store);
    }

    return $stores;
  }

  /**
   * Load translated contact-page node from site settings.
   */
  private function loadContactPage(string $langcode): ?NodeInterface {
    $contactNodeId = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($contactNodeId <= 0) {
      return NULL;
    }

    $node = $this->entityTypeManager->getStorage("node")->load($contactNodeId);
    if (!$node instanceof NodeInterface) {
      return NULL;
    }
    if ($node->hasTranslation($langcode)) {
      $node = $node->getTranslation($langcode);
    }
    return $node;
  }

  /**
   * Extract legal fields from legal_data paragraph rows.
   *
   * @return array{legal_name: string, tax_id: string, vat_id: string, address: string}
   *   Parsed legal details.
   */
  private function extractLegalData(NodeInterface $contactNode, string $langcode): array {
    $payload = [
      "legal_name" => "",
      "tax_id" => "",
      "vat_id" => "",
      "address" => "",
    ];

    $paragraphs = $this->paragraphsByBundle($contactNode, "legal_data", $langcode);
    $paragraph = $paragraphs !== [] ? $paragraphs[0] : NULL;
    if (!$paragraph || !$paragraph->hasField("field_items")) {
      return $payload;
    }

    foreach ($paragraph->get("field_items")->referencedEntities() as $row) {
      $row = $row->hasTranslation($langcode) ? $row->getTranslation($langcode) : $row;
      $label = mb_strtolower(trim((string) ($row->get("field_label")->value ?? "")));
      $value = trim((string) ($row->get("field_value")->value ?? ""));
      if ($label === "" || $value === "") {
        continue;
      }

      if ($payload["legal_name"] === "" && (str_contains($label, "compania") || str_contains($label, "компан"))) {
        $payload["legal_name"] = $value;
      }
      if ($payload["tax_id"] === "" && (str_contains($label, "fiscal") || str_contains($label, "фиск"))) {
        $payload["tax_id"] = $value;
      }
      if ($payload["vat_id"] === "" && (str_contains($label, "tva") || str_contains($label, "ндс"))) {
        $payload["vat_id"] = $value;
      }
      if ($payload["address"] === "" && (str_contains($label, "adresa") || str_contains($label, "адрес"))) {
        $payload["address"] = $value;
      }
    }

    return $payload;
  }

  /**
   * Extract primary contact channels from footer contacts block body.
   *
   * @return array{telephones: array<int, string>, email: string}
   *   Footer-derived contacts.
   */
  private function extractFooterContacts(string $langcode): array {
    $phones = [];
    $email = "";
    $block = $this->loadFooterContactsBlock($langcode);
    if (!$block) {
      return ["telephones" => [], "email" => ""];
    }

    $body = trim((string) ($block->get("body")->value ?? ""));
    if ($body === "") {
      return ["telephones" => [], "email" => ""];
    }

    if (preg_match_all('/href="tel:([^"]+)"/i', $body, $matches)) {
      foreach (($matches[1] ?? []) as $phone) {
        $normalized = $this->normalizePhoneE164((string) $phone);
        if ($normalized !== "") {
          $phones[] = $normalized;
        }
      }
    }
    if (preg_match('/href="mailto:([^"]+)"/i', $body, $match)) {
      $email = trim((string) ($match[1] ?? ""));
    }

    return [
      "telephones" => array_values(array_unique($phones)),
      "email" => $email,
    ];
  }

  /**
   * Load the translated footer contacts block content entity.
   */
  private function loadFooterContactsBlock(string $langcode): ?EntityInterface {
    $pluginId = (string) ($this->configFactory->get("block.block.indart_footer_contacts")->get("plugin") ?? "");
    if (!str_starts_with($pluginId, "block_content:")) {
      return NULL;
    }
    $uuid = substr($pluginId, strlen("block_content:"));
    if ($uuid === "") {
      return NULL;
    }

    $blocks = $this->entityTypeManager->getStorage("block_content")->loadByProperties(["uuid" => $uuid]);
    if (!$blocks) {
      return NULL;
    }
    $block = reset($blocks);
    if (!$block) {
      return NULL;
    }
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }
    return $block;
  }

  /**
   * Extract social URLs from `indart_social` menu links.
   *
   * @return array<int, string>
   *   Social URLs.
   */
  private function extractSocialUrls(string $langcode): array {
    $ids = \Drupal::entityQuery("menu_link_content")
      ->condition("menu_name", "indart_social")
      ->condition("enabled", 1)
      ->accessCheck(FALSE)
      ->execute();
    if ($ids === []) {
      return [];
    }

    $urls = [];
    $links = $this->entityTypeManager->getStorage("menu_link_content")->loadMultiple($ids);
    foreach ($links as $link) {
      $item = $link->hasTranslation($langcode) ? $link->getTranslation($langcode) : $link;
      if (!$item->hasField("link") || $item->get("link")->isEmpty()) {
        continue;
      }
      $uri = trim((string) ($item->get("link")->first()?->uri ?? ""));
      if ($uri === "") {
        continue;
      }
      $url = "";
      try {
        $url = Url::fromUri($uri)->toString();
      }
      catch (\Throwable) {
        $url = "";
      }
      if (!preg_match('#^https?://#i', $url)) {
        continue;
      }
      if (preg_match('#^https?://(?:www\.)?(instagram|facebook|youtube|tiktok)\.com/?$#i', $url) === 1) {
        continue;
      }
      $urls[] = $url;
    }

    return array_values(array_unique($urls));
  }

  /**
   * Collect translated paragraph entities for one bundle.
   *
   * @return array<int, ParagraphInterface>
   *   Paragraph list.
   */
  private function paragraphsByBundle(NodeInterface $node, string $bundle, string $langcode): array {
    if (!$node->hasField("field_components")) {
      return [];
    }

    $items = [];
    foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== $bundle) {
        continue;
      }
      if ($paragraph->hasTranslation($langcode)) {
        $paragraph = $paragraph->getTranslation($langcode);
      }
      $items[] = $paragraph;
    }
    return $items;
  }

  /**
   * Normalize phone strings to E.164.
   */
  private function normalizePhoneE164(string $value): string {
    $value = trim(str_replace("tel:", "", $value));
    $digits = preg_replace('/[^0-9+]/', '', $value) ?? '';
    if ($digits === '') {
      return '';
    }
    if (str_starts_with($digits, '+')) {
      return $digits;
    }
    if (str_starts_with($digits, '373')) {
      return '+' . $digits;
    }
    if (str_starts_with($digits, '0')) {
      return '+373' . substr($digits, 1);
    }
    return '+' . $digits;
  }

  /**
   * Build schema.org openingHoursSpecification from Office Hours field values.
   *
   * @return array<int, array<string, mixed>>
   *   Opening hour rows.
   */
  private function buildOpeningHoursSpecification(ParagraphInterface $paragraph): array {
    if (!$paragraph->hasField("field_hours") || $paragraph->get("field_hours")->isEmpty()) {
      return [];
    }

    $dayMap = [
      0 => "Sunday",
      1 => "Monday",
      2 => "Tuesday",
      3 => "Wednesday",
      4 => "Thursday",
      5 => "Friday",
      6 => "Saturday",
    ];

    $rows = [];
    foreach ($paragraph->get("field_hours")->getValue() as $item) {
      if (!is_array($item)) {
        continue;
      }
      $day = isset($item["day"]) ? (int) $item["day"] : -1;
      if (!isset($dayMap[$day])) {
        continue;
      }
      $start = isset($item["starthours"]) && $item["starthours"] !== "" ? (int) $item["starthours"] : NULL;
      $end = isset($item["endhours"]) && $item["endhours"] !== "" ? (int) $item["endhours"] : NULL;
      if ($start === NULL || $end === NULL) {
        continue;
      }
      $rows[] = [
        "@type" => "OpeningHoursSpecification",
        "dayOfWeek" => [$dayMap[$day]],
        "opens" => $this->formatOfficeHoursTime($start),
        "closes" => $this->formatOfficeHoursTime($end),
      ];
    }
    return $rows;
  }

  /**
   * Format Office Hours integer value (`900`) to schema time string (`09:00`).
   */
  private function formatOfficeHoursTime(int $value): string {
    $hours = (int) floor($value / 100);
    $minutes = $value % 100;
    return sprintf("%02d:%02d", $hours, $minutes);
  }

  /**
   * Resolve absolute OG fallback image URL from front-page hero media.
   */
  private function defaultOgImageUrl(): string {
    $frontPath = trim((string) ($this->configFactory->get("system.site")->get("page.front") ?? ""));
    if (!preg_match('#^/node/(\d+)$#', $frontPath, $matches)) {
      return "";
    }
    $frontNode = $this->entityTypeManager->getStorage("node")->load((int) ($matches[1] ?? 0));
    if (!$frontNode instanceof NodeInterface || !$frontNode->hasField("field_components")) {
      return "";
    }

    $posterMedia = NULL;
    foreach ($frontNode->get("field_components")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== "hero_video") {
        continue;
      }
      if ($paragraph->hasField("field_hero_image_media") && !$paragraph->get("field_hero_image_media")->isEmpty()) {
        $posterMedia = $paragraph->get("field_hero_image_media")->entity;
        break;
      }
    }
    if (!$posterMedia || !$posterMedia->hasField("field_media_image") || $posterMedia->get("field_media_image")->isEmpty()) {
      return "";
    }

    $file = $posterMedia->get("field_media_image")->entity;
    if (!$file || !method_exists($file, "getFileUri")) {
      return "";
    }

    $uri = (string) $file->getFileUri();
    if ($uri === "") {
      return "";
    }
    $style = ImageStyle::load("indart_hero_og_1200x630");
    $url = $style ? (string) $style->buildUrl($uri) : $this->fileUrlGenerator->generateString($uri);
    return $this->absoluteUrl($url);
  }

  /**
   * Build absolute product hero image URL from product hero media field.
   */
  private function productImageUrls(NodeInterface $node): array {
    $urls = [];
    if ($node->hasField("field_gallery") && !$node->get("field_gallery")->isEmpty()) {
      foreach ($node->get("field_gallery")->referencedEntities() as $media) {
        if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
          continue;
        }
        $file = $media->get("field_media_image")->entity;
        if (!$file || !method_exists($file, "getFileUri")) {
          continue;
        }
        $uri = (string) $file->getFileUri();
        if ($uri === "") {
          continue;
        }
        $style = ImageStyle::load("indart_hero_og_1200x630");
        $url = $style ? (string) $style->buildUrl($uri) : $this->fileUrlGenerator->generateString($uri);
        $absolute = $this->absoluteUrl($url);
        if ($absolute !== "") {
          $urls[] = $absolute;
        }
      }
    }
    if ($urls !== []) {
      return array_values(array_unique($urls));
    }
    if ($node->hasField("field_hero_image") && !$node->get("field_hero_image")->isEmpty()) {
      $heroMedia = $node->get("field_hero_image")->entity;
      if ($heroMedia && $heroMedia->hasField("field_media_image") && !$heroMedia->get("field_media_image")->isEmpty()) {
        $file = $heroMedia->get("field_media_image")->entity;
        if ($file && method_exists($file, "getFileUri")) {
          $uri = (string) $file->getFileUri();
          if ($uri !== "") {
            $style = ImageStyle::load("indart_hero_og_1200x630");
            $url = $style ? (string) $style->buildUrl($uri) : $this->fileUrlGenerator->generateString($uri);
            $absolute = $this->absoluteUrl($url);
            if ($absolute !== "") {
              $urls[] = $absolute;
            }
          }
        }
      }
    }
    return array_values(array_unique($urls));
  }

  /**
   * Build individual Offer entries from product variants.
   *
   * @return array<int, array<string, mixed>>
   *   Offer rows.
   */
  private function buildProductOffers(NodeInterface $node, string $url, string $langcode): array {
    if (!$node->hasField("field_variants") || $node->get("field_variants")->isEmpty()) {
      return [];
    }

    $offers = [];
    foreach ($node->get("field_variants")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface) {
        continue;
      }
      $sourceVariant = $paragraph->getUntranslated();
      $variant = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $priceRaw = trim((string) ($variant->get("field_price")->value ?? ""));
      if ($priceRaw === "") {
        $priceRaw = trim((string) ($sourceVariant->get("field_price")->value ?? ""));
      }
      $price = $this->parsePrice($priceRaw);
      if ($price <= 0) {
        continue;
      }

      $name = trim((string) ($variant->get("field_name")->value ?? ""));
      if ($name === "") {
        $name = trim((string) ($sourceVariant->get("field_name")->value ?? ""));
      }
      $sku = trim((string) ($variant->get("field_erp_item_code")->value ?? ""));
      if ($sku === "") {
        $sku = trim((string) ($sourceVariant->get("field_erp_item_code")->value ?? ""));
      }

      $offer = [
        "@type" => "Offer",
        "price" => number_format($price, 2, ".", ""),
        "priceCurrency" => "MDL",
        "availability" => "https://schema.org/InStock",
        "url" => $url,
        "name" => $name,
      ];
      if ($sku !== "") {
        $offer["sku"] = $sku;
      }
      $offers[] = $this->removeEmptyValues($offer);
    }

    return $offers;
  }

  /**
   * Parse localized numeric values to float.
   */
  private function parsePrice(string $raw): float {
    $normalized = str_replace(["\xc2\xa0", " "], "", $raw);
    $normalized = str_replace(",", ".", $normalized);
    $normalized = preg_replace("/[^0-9.\\-]/", "", $normalized) ?: "";
    return $normalized === "" ? 0.0 : (float) $normalized;
  }

  /**
   * Normalize possibly-relative URLs to absolute URLs.
   */
  private function absoluteUrl(string $url): string {
    $url = trim($url);
    if ($url === "") {
      return "";
    }
    if (preg_match('#^https?://#i', $url) === 1) {
      return $url;
    }
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      return $url;
    }
    return $request->getSchemeAndHttpHost() . $url;
  }

  /**
   * Remove empty scalar/list values recursively.
   *
   * @param array<string, mixed> $value
   *   Input payload.
   *
   * @return array<string, mixed>
   *   Clean payload.
   */
  private function removeEmptyValues(array $value): array {
    foreach ($value as $key => $item) {
      if (is_array($item)) {
        $value[$key] = $this->removeEmptyValues($item);
        if ($value[$key] === []) {
          unset($value[$key]);
        }
        continue;
      }
      if (is_string($item) && trim($item) === "") {
        unset($value[$key]);
      }
    }
    return $value;
  }

  /**
   * Remove graph objects that became empty after sanitation.
   *
   * @param array<int, array<string, mixed>> $graph
   *   Candidate graph objects.
   *
   * @return array<int, array<string, mixed>>
   *   Non-empty graph objects.
   */
  private function removeEmptyGraphItems(array $graph): array {
    $clean = [];
    foreach ($graph as $item) {
      $item = $this->removeEmptyValues($item);
      if ($item !== []) {
        $clean[] = $item;
      }
    }
    return $clean;
  }

}
