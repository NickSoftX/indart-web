<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * View models for remaining marketing pages (info, breadcrumb, contact help).
 */
final class RemainingPagesViewModelBuilder {

  /**
   * Constructs a RemainingPagesViewModelBuilder object.
   */
  public function __construct(
    private readonly NavigationViewModelBuilder $navigationViewModelBuilder,
    private readonly PageContextResolver $pageContextResolver,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * Build the in-flow breadcrumb for a marketing page.
   *
   * @param object|null $paragraph
   *   The breadcrumb paragraph, or NULL when resolving from the request node.
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Breadcrumb items.
   */
  public function pageBreadcrumb(?object $paragraph, string $langcode): array {
    $frontUrl = Url::fromRoute("<front>")->toString();
    $currentLabel = "";
    if ($paragraph instanceof ParagraphInterface && method_exists($paragraph, "getParentEntity")) {
      $parent = $paragraph->getParentEntity();
      if ($parent instanceof NodeInterface) {
        if ($parent->hasTranslation($langcode)) {
          $parent = $parent->getTranslation($langcode);
        }
        $currentLabel = (string) $parent->label();
      }
    }
    if ($currentLabel === "") {
      $node = $this->pageContextResolver->requestNode();
      if ($node instanceof NodeInterface) {
        if ($node->hasTranslation($langcode)) {
          $node = $node->getTranslation($langcode);
        }
        $currentLabel = (string) $node->label();
      }
    }

    $items = [
      [
        "label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Главная" : "Principală", [], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
        "url" => $frontUrl,
        "current" => FALSE,
      ],
    ];
    if ($currentLabel !== "") {
      $items[] = [
        "label" => $currentLabel,
        "url" => "",
        "current" => TRUE,
      ];
    }
    return $items;
  }

  /**
   * Build the contact-help block from paragraph copy plus live site settings.
   *
   * @param object|null $paragraph
   *   The contact_help paragraph.
   * @param string $langcode
   *   Language code.
   *
   * @return array<string, mixed>
   *   Title, body, phones, messengers, and showrooms.
   */
  /**
   * Site contact lines for the lead section.
   *
   * @return array{phones: array<int, array{label: string, href: string}>, email: string}
   *   Phones and email from footer config.
   */
  public function contactLines(string $langcode): array {
    return $this->navigationViewModelBuilder->buildContactLines($langcode);
  }

  public function contactHelp(?object $paragraph, string $langcode): array {
    $title = "";
    $text = "";
    if ($paragraph instanceof ParagraphInterface) {
      $title = trim((string) ($paragraph->get("field_title")->value ?? ""));
      $text = (string) ($paragraph->get("field_lead")->processed ?? "");
    }

    return [
      "title" => $title,
      "text" => $text,
      "phones" => $this->navigationViewModelBuilder->buildContactPhoneLinks($langcode),
      "messengers" => $this->messengerButtons($langcode),
      "shops" => $this->showrooms($langcode),
      "contact_url" => $this->pageContextResolver->contactUrl($langcode),
      "call_label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Звоните:" : "Sunați la:", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
      "write_label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Напишите в WhatsApp / Telegram:" : "Scrieți pe WhatsApp / Telegram:", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
      "visit_label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Приезжайте в наши шоурумы:" : "Veniți în showroom-urile noastre:", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
    ];
  }

  /**
   * Map FAQ accordion items from nested accordion_step_item paragraphs.
   *
   * @param object|null $paragraph
   *   The faq_accordion paragraph.
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{title: string, text: mixed, id: string}>
   *   Accordion items.
   */
  public function faqAccordion(?object $paragraph, string $langcode): array {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField("field_items")) {
      return [];
    }
    $items = [];
    foreach ($paragraph->get("field_items")->referencedEntities() as $delta => $item) {
      if (!$item instanceof ParagraphInterface) {
        continue;
      }
      if ($langcode !== "" && $item->hasTranslation($langcode)) {
        $item = $item->getTranslation($langcode);
      }
      $items[] = [
        "id" => (string) ($item->id() ?: $delta),
        "title" => trim((string) ($item->get("field_title")->value ?? "")),
        "text" => $item->get("field_text")->processed ?? "",
      ];
    }
    return $items;
  }

  /**
   * Messenger buttons from site settings (WhatsApp, Telegram, optional Viber).
   *
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{key: string, label: string, url: string}>
   *   Messenger button payloads.
   */
  private function messengerButtons(string $langcode): array {
    $config = $this->configFactory->get("indart_site.settings");
    $buttons = [];

    $whatsapp = preg_replace("/[^0-9]/", "", (string) ($config->get("messenger.whatsapp") ?? "")) ?? "";
    if ($whatsapp !== "") {
      $buttons[] = [
        "key" => "wa",
        "label" => "WhatsApp",
        "url" => "https://wa.me/" . $whatsapp,
      ];
    }

    $telegram = trim((string) ($config->get("messenger.telegram") ?? ""));
    if ($telegram !== "") {
      $url = str_starts_with($telegram, "http")
        ? $telegram
        : "https://t.me/" . ltrim($telegram, "@");
      $buttons[] = [
        "key" => "tg",
        "label" => "Telegram",
        "url" => $url,
      ];
    }

    $viber = preg_replace("/[^0-9+]/", "", (string) ($config->get("messenger.viber") ?? "")) ?? "";
    if ($viber !== "") {
      $buttons[] = [
        "key" => "vb",
        "label" => "Viber",
        "url" => "viber://chat?number=" . rawurlencode($viber),
      ];
    }

    if ($buttons === [] && $langcode === "") {
      return [];
    }
    return $buttons;
  }

  /**
   * Showroom addresses, preferring Contacte store_location paragraphs.
   *
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{label: string, url: string}>
   *   Showroom links pointing at the contact page.
   */
  private function showrooms(string $langcode): array {
    $contactUrl = $this->pageContextResolver->contactUrl($langcode);
    $shops = $this->showroomsFromContactPage($langcode, $contactUrl);
    if ($shops !== []) {
      return $shops;
    }

    $config = $this->configFactory->get("indart_site.settings");
    $ru = $this->languageManager->getLanguageConfigOverride("ru", "indart_site.settings");
    $stores = $langcode === "ru" && $ru->get("stores")
      ? (array) $ru->get("stores")
      : (array) ($config->get("stores") ?? []);
    $shops = [];
    foreach ($stores as $store) {
      if (!is_array($store)) {
        continue;
      }
      $address = trim((string) ($store["address"] ?? ""));
      $title = trim(preg_replace("/\s+/", " ", str_replace(["\r\n", "\r", "\n"], " / ", (string) ($store["title"] ?? ""))) ?? "");
      $label = $address;
      if ($title !== "") {
        $label = $address !== "" ? ($address . " — " . $title) : $title;
      }
      if ($label === "") {
        continue;
      }
      $shops[] = [
        "label" => $label,
        "url" => $contactUrl,
      ];
    }
    return $shops;
  }

  /**
   * Collect showroom labels from the Contacte page store_location paragraphs.
   *
   * @param string $langcode
   *   Language code.
   * @param string $contactUrl
   *   Canonical contact page URL.
   *
   * @return array<int, array{label: string, url: string}>
   *   Showroom links.
   */
  private function showroomsFromContactPage(string $langcode, string $contactUrl): array {
    $nid = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($nid <= 0) {
      return [];
    }
    $node = $this->entityTypeManager->getStorage("node")->load($nid);
    if (!$node instanceof NodeInterface || !$node->hasField("field_components")) {
      return [];
    }
    if ($node->hasTranslation($langcode)) {
      $node = $node->getTranslation($langcode);
    }

    $shops = [];
    $settingsStores = (array) ($this->configFactory->get("indart_site.settings")->get("stores") ?? []);
    $storesByKey = [];
    foreach ($settingsStores as $store) {
      if (is_array($store) && ($store["key"] ?? "") !== "") {
        $storesByKey[(string) $store["key"]] = $store;
      }
    }

    foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== "store_location") {
        continue;
      }
      if ($paragraph->hasTranslation($langcode)) {
        $paragraph = $paragraph->getTranslation($langcode);
      }
      $key = trim((string) ($paragraph->get("field_store_key")->value ?? ""));
      $address = trim((string) ($paragraph->get("field_address")->value ?? ""));
      $title = trim(preg_replace("/\s+/", " / ", (string) ($paragraph->get("field_title")->value ?? "")) ?? "");
      if ($address === "" && isset($storesByKey[$key])) {
        $address = trim((string) ($storesByKey[$key]["address"] ?? ""));
      }
      if ($title === "" && isset($storesByKey[$key])) {
        $title = trim(preg_replace("/\s+/", " / ", str_replace(["\r\n", "\r", "\n"], " / ", (string) ($storesByKey[$key]["title"] ?? ""))) ?? "");
      }
      $label = $address;
      if ($title !== "") {
        $label = $address !== "" ? ($address . " — " . $title) : $title;
      }
      if ($label === "") {
        continue;
      }
      $shops[] = [
        "label" => $label,
        "url" => $contactUrl,
      ];
    }
    return $shops;
  }

}
