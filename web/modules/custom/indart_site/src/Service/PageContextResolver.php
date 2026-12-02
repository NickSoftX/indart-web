<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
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
    private readonly TranslationInterface $stringTranslation,
    private readonly AliasManagerInterface $aliasManager,
    private readonly RequestStack $requestStack,
  ) {}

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
   * Node from the current request, if the route loaded one.
   */
  public function requestNode(): ?NodeInterface {
    $node = $this->requestStack->getCurrentRequest()?->attributes->get("node");
    return $node instanceof NodeInterface ? $node : NULL;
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
   * URL from a link field item, or empty when the URI is missing/front.
   *
   * Drupal stores a title-only link as internal:/ which resolves to the
   * front page. Promo cards and similar CTAs must not inherit that fallback.
   */
  public function linkItemUrl(?object $link): string {
    if (!$link) {
      return "";
    }
    $uri = trim((string) ($link->uri ?? ""));
    if ($uri === "" || $uri === "internal:/" || $uri === "internal:" || $uri === "route:<front>") {
      return "";
    }
    try {
      $url = trim((string) $link->getUrl()->toString());
    }
    catch (\Throwable) {
      return "";
    }
    if ($url === "" || $url === "/" || $url === "/ru" || $url === "/ru/") {
      return "";
    }
    return $this->normalizeAnchorUrl($url);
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
        "label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Главная" : "Principala", [], [
          "langcode" => $langcode,
          "context" => "indart",
        ]),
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
   * Principală / Catalog crumbs shared by category and product pages.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Home and catalog items.
   */
  public function homeCatalogCrumbs(string $langcode): array {
    $frontUrl = Url::fromRoute("<front>")->toString();
    $prefix = trim($frontUrl, "/");
    $catalogUrl = ($prefix !== "" ? "/" . $prefix : "") . "/catalog";
    return [
      [
        "label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Главная" : "Principală", [], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
        "url" => $frontUrl,
        "current" => FALSE,
      ],
      [
        "label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Каталог" : "Catalog", [], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
        "url" => $catalogUrl,
        "current" => FALSE,
      ],
    ];
  }

  /**
   * Ancestor crumbs for a category term (root first), including the term.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Term hierarchy items.
   */
  public function termHierarchyCrumbs(TermInterface $term, string $langcode, bool $termIsCurrent): array {
    $storage = $this->entityTypeManager->getStorage("taxonomy_term");
    $chain = array_reverse($storage->loadAllParents((int) $term->id()));
    $items = [];
    $lastId = (int) $term->id();
    foreach ($chain as $ancestor) {
      if (!$ancestor instanceof TermInterface) {
        continue;
      }
      if ($ancestor->hasTranslation($langcode)) {
        $ancestor = $ancestor->getTranslation($langcode);
      }
      $isCurrent = $termIsCurrent && (int) $ancestor->id() === $lastId;
      $items[] = [
        "label" => (string) $ancestor->label(),
        "url" => $isCurrent ? "" : $ancestor->toUrl()->toString(),
        "current" => $isCurrent,
      ];
    }
    return $items;
  }

  /**
   * Build product breadcrumb links.
   *
   * @return array<int, array{label: string, url: string, current: bool}>
   *   Breadcrumb payload.
   */
  public function buildProductBreadcrumb(NodeInterface $node, string $langcode): array {
    $items = $this->homeCatalogCrumbs($langcode);
    if ($node->hasField("field_category") && !$node->get("field_category")->isEmpty()) {
      $term = $node->get("field_category")->entity;
      if ($term instanceof TermInterface) {
        $items = array_merge($items, $this->termHierarchyCrumbs($term, $langcode, FALSE));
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
