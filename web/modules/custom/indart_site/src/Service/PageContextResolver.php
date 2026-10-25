<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Resolves page-context helpers used by theme preprocessors.
 */
final class PageContextResolver {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly AliasManagerInterface $aliasManager,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Detect Contact page context via configured node or component signature.
   */
  public function isContactPage(NodeInterface $node): bool {
    if ($node->bundle() !== "page") {
      return FALSE;
    }

    $configuredNodeId = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($configuredNodeId > 0) {
      $baseNode = $node->getUntranslated();
      if ((int) $baseNode->id() === $configuredNodeId) {
        return TRUE;
      }
    }

    if (!$node->hasField("field_components")) {
      return FALSE;
    }
    foreach ($node->get("field_components")->referencedEntities() as $component) {
      if (in_array($component->bundle(), ["page_header", "contact_card", "store_location", "lead_form", "legal_data"], TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Detect custom-furniture landing context by component bundles.
   */
  public function isCustomFurniturePage(NodeInterface $node): bool {
    if (!$node->hasField("field_components")) {
      return FALSE;
    }

    $bundles = [
      "hero_banner",
      "accordion_gallery",
      "accordion_steps",
      "video_grid",
      "faq_tabs",
    ];
    foreach ($node->get("field_components")->referencedEntities() as $component) {
      if (in_array($component->bundle(), $bundles, TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Resolve localized contact page URL from configured node.
   */
  public function contactUrl(string $langcode): string {
    $contactNodeId = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($contactNodeId > 0) {
      $node = $this->entityTypeManager->getStorage("node")->load($contactNodeId);
      if ($node instanceof NodeInterface) {
        return Url::fromRoute("entity.node.canonical", ["node" => (int) $node->id()], [
          "language" => $this->languageManager->getLanguage($langcode),
        ])->toString();
      }
    }

    return Url::fromRoute("<front>", [], [
      "language" => $this->languageManager->getLanguage($langcode),
    ])->toString();
  }

  /**
   * Resolve a stable lead source slug from RO alias first.
   */
  public function sourceSlug(NodeInterface $node): string {
    $path = "/node/" . $node->id();
    $roAlias = trim((string) $this->aliasManager->getAliasByPath($path, "ro"), "/");
    if ($roAlias !== "") {
      return $roAlias;
    }

    $currentLangcode = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
    $currentAlias = trim((string) $this->aliasManager->getAliasByPath($path, $currentLangcode), "/");
    if (str_starts_with($currentAlias, "ru/")) {
      return substr($currentAlias, 3);
    }

    return $currentAlias;
  }

  /**
   * Build current absolute request URL.
   */
  public function currentPageUrl(): string {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      return Url::fromRoute("<current>", [], ["absolute" => TRUE])->toString();
    }

    $base = rtrim($request->getSchemeAndHttpHost(), "/");
    $path = $request->getPathInfo();
    if ($path === "") {
      $path = "/";
    }
    $query = trim((string) $request->getQueryString());
    return $base . $path . ($query !== "" ? "?" . $query : "");
  }

  /**
   * Normalize route-generated root fragments to same-page anchors.
   */
  public function normalizeAnchorUrl(string $url): string {
    $url = trim($url);
    if ($url === "") {
      return "";
    }

    $parts = parse_url($url) ?: [];
    $fragment = trim((string) ($parts["fragment"] ?? ""));
    if ($fragment === "calculeaza") {
      return "#calculeaza";
    }
    if (preg_match("/^\\/(#.+)$/", $url, $matches)) {
      return (string) ($matches[1] ?? $url);
    }

    return $url;
  }

  /**
   * Resolve CTA action mode from field config and fallback heuristics.
   */
  public function actionMode(object $entity, string $url): string {
    $configured = "";
    if (method_exists($entity, "hasField") && $entity->hasField("field_action") && !$entity->get("field_action")->isEmpty()) {
      $configured = trim((string) ($entity->get("field_action")->value ?? ""));
    }
    if ($configured !== "") {
      return $configured;
    }

    return in_array($url, ["#consultanta", "#consultation", "internal:#consultanta"], TRUE) ? "dialog" : "link";
  }

  /**
   * Build simple breadcrumb for custom-furniture pages.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Breadcrumb payload.
   */
  public function buildCustomFurnitureBreadcrumb(NodeInterface $node, string $langcode): array {
    return [
      [
        "label" => $langcode === "ru" ? "Главная" : "Principală",
        "url" => Url::fromRoute("<front>")->toString(),
        "current" => FALSE,
      ],
      [
        "label" => $node->label(),
        "url" => "",
        "current" => TRUE,
      ],
    ];
  }

  /**
   * Build product breadcrumb links.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Breadcrumb payload.
   */
  public function buildProductBreadcrumb(NodeInterface $node, string $langcode): array {
    $frontUrl = Url::fromRoute("<front>")->toString();
    $prefix = trim($frontUrl, "/");
    $catalogUrl = ($prefix !== "" ? "/" . $prefix : "") . "/catalog";
    $items = [
      [
        "label" => $langcode === "ru" ? "Главная" : "Principala",
        "url" => $frontUrl,
        "current" => FALSE,
      ],
      [
        "label" => $langcode === "ru" ? "Каталог" : "Catalog",
        "url" => $catalogUrl,
        "current" => FALSE,
      ],
    ];

    if ($node->hasField("field_category") && !$node->get("field_category")->isEmpty()) {
      $term = $node->get("field_category")->entity;
      if ($term instanceof TermInterface) {
        if ($term->hasTranslation($langcode)) {
          $term = $term->getTranslation($langcode);
        }
        $items[] = [
          "label" => $term->label(),
          "url" => $term->toUrl()->toString(),
          "current" => FALSE,
        ];
      }
    }

    $items[] = [
      "label" => $node->label(),
      "url" => "",
      "current" => TRUE,
    ];

    return $items;
  }

  /**
   * Resolve translated front-page title.
   */
  public function frontPageTitle(string $langcode): string {
    $metatagTitle = "";
    if (method_exists($this->languageManager, "getLanguageConfigOverride")) {
      /** @var \Drupal\Core\Language\LanguageManagerInterface $languageManager */
      $languageManager = $this->languageManager;
      $metatagTitle = trim((string) $languageManager
        ->getLanguageConfigOverride($langcode, "metatag.metatag_defaults.front")
        ->get("tags.title"));
    }
    if ($metatagTitle === "") {
      $metatagTitle = trim((string) ($this->configFactory->get("metatag.metatag_defaults.front")->get("tags.title") ?? ""));
    }
    if ($metatagTitle !== "") {
      $parts = preg_split('/\s*\|\s*/u', $metatagTitle) ?: [];
      $candidate = trim((string) ($parts[0] ?? $metatagTitle));
      if ($candidate !== "" && !str_contains($candidate, "[")) {
        return $candidate;
      }
    }

    $frontPath = trim((string) $this->configFactory->get("system.site")->get("page.front"));
    if (!preg_match('#^/node/(\\d+)$#', $frontPath, $matches)) {
      return "";
    }
    $nid = (int) ($matches[1] ?? 0);
    if ($nid <= 0) {
      return "";
    }

    $node = $this->entityTypeManager->getStorage("node")->load($nid);
    if (!$node instanceof NodeInterface) {
      return "";
    }
    $translated = $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
    return trim((string) $translated->label());
  }

}
