<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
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
    private readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Load a configured landing page by UUID setting.
   */
  public function nodeFromSetting(string $settingKey): ?NodeInterface {
    $uuid = trim((string) ($this->configFactory->get('indart_site.settings')->get($settingKey) ?? ''));
    if ($uuid === '') {
      return NULL;
    }
    $entity = $this->entityRepository->loadEntityByUuid('node', $uuid);
    return $entity instanceof NodeInterface ? $entity : NULL;
  }

  /**
   * Localized canonical URL for a configured landing page.
   */
  public function urlFromSetting(string $settingKey, string $langcode): string {
    $node = $this->nodeFromSetting($settingKey);
    $language = $this->languageManager->getLanguage($langcode);
    if ($node instanceof NodeInterface) {
      return $node->toUrl('canonical', ['language' => $language])->toString();
    }
    return Url::fromRoute('<front>', [], ['language' => $language])->toString();
  }

  /**
   * Resolve localized contact page URL from configured node.
   */
  public function contactUrl(string $langcode): string {
    return $this->urlFromSetting('contact_page_uuid', $langcode);
  }

  /**
   * Localized portfolio page URL.
   */
  public function portfolioUrl(string $langcode): string {
    return $this->urlFromSetting('portfolio_page_uuid', $langcode);
  }

  /**
   * Portfolio path for the active language, used by the project redirect token.
   */
  public function portfolioPath(): string {
    $langcode = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_INTERFACE)->getId();
    return $this->portfolioUrl($langcode);
  }

  /**
   * Localized custom-furniture page URL.
   */
  public function customFurnitureUrl(string $langcode): string {
    return $this->urlFromSetting('custom_furniture_page_uuid', $langcode);
  }

  /**
   * Localized materials page URL, optionally with a fragment.
   */
  public function materialsUrl(string $langcode, string $fragment = ''): string {
    $url = $this->urlFromSetting('materials_page_uuid', $langcode);
    return $fragment !== '' ? $url . '#' . $fragment : $url;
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
    if ($this->isFrontUrl($url)) {
      return "";
    }
    return $this->normalizeAnchorUrl($url);
  }

  /**
   * Whether a generated URL is the front page in any enabled language.
   */
  public function isFrontUrl(string $url): bool {
    $value = rtrim(trim($url), "/");
    if ($value === "") {
      return TRUE;
    }
    foreach ($this->languageManager->getLanguages() as $language) {
      $front = rtrim((string) Url::fromRoute("<front>", [], ["language" => $language])->toString(), "/");
      if ($value === $front) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Resolve CTA action mode from field config and fallback heuristics.
   */
  public function actionMode(object $entity, string $url): string {
    $configured = "";
    if ($entity instanceof FieldableEntityInterface && $entity->hasField("field_action") && !$entity->get("field_action")->isEmpty()) {
      $configured = trim((string) ($entity->get("field_action")->value ?? ""));
    }
    if ($configured !== "") {
      return $configured;
    }

    return in_array($url, ["#consultanta", "#consultation", "internal:#consultanta"], TRUE) ? "dialog" : "link";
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
