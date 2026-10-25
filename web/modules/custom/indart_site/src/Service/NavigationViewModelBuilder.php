<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\CurrentRouteMatch;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds theme navigation view models from Drupal menus and routing context.
 */
final class NavigationViewModelBuilder {

  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
    private readonly MenuActiveTrailInterface $activeTrail,
    private readonly LanguageManagerInterface $languageManager,
    private readonly AliasManagerInterface $aliasManager,
    private readonly CurrentPathStack $currentPath,
    private readonly RequestStack $requestStack,
    private readonly CurrentRouteMatch $currentRouteMatch,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Build structured main navigation tree for header/drawer Twig macros.
   *
   * @return array<int, array{title: string, url: string, active: bool, children: array}>
   *   Plain menu-tree items.
   */
  public function buildMainMenuTree(int $depth = 3): array {
    $tree = $this->loadMenuTree("main", $depth);
    if ($tree === []) {
      return [];
    }
    return $this->collectMenuTreeLinks($tree);
  }

  /**
   * Build language switcher links for current route/entity context.
   *
   * @return array<int, array{code: string, langcode: string, url: string, active: bool}>
   *   Header language options.
   */
  public function buildLanguageSwitcherLinks(): array {
    $languages = $this->languageManager->getLanguages(LanguageInterface::STATE_CONFIGURABLE);
    if ($languages === []) {
      return [];
    }

    $currentLanguage = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
    $current = $currentLanguage?->getId() ?? $this->languageManager->getDefaultLanguage()->getId();

    $routeEntity = $this->currentRouteMatch->getParameter("node");
    $isFrontPage = $this->pathMatcher->isFrontPage();
    if (!$routeEntity instanceof NodeInterface && !$routeEntity instanceof TermInterface) {
      $routeEntity = $this->currentRouteMatch->getParameter("taxonomy_term");
    }
    $routeEntityHasCanonicalUrl = ($routeEntity instanceof NodeInterface || $routeEntity instanceof TermInterface)
      && !$routeEntity->isNew()
      && $routeEntity->id() !== NULL;

    $requestPath = $this->requestStack->getCurrentRequest()?->getPathInfo() ?? "/";
    $default = $this->languageManager->getDefaultLanguage()->getId();
    $items = [];
    foreach ($languages as $langcode => $language) {
      $url = "/";
      if ($isFrontPage) {
        $url = $langcode === $default ? "/" : "/" . $langcode;
      }
      elseif ($routeEntityHasCanonicalUrl && $routeEntity->hasTranslation($langcode)) {
        $entity = $routeEntity->getTranslation($langcode);
        $url = $entity->toUrl()->toString();
      }
      elseif ($routeEntityHasCanonicalUrl) {
        $url = $routeEntity->toUrl()->toString();
      }
      else {
        $basePath = preg_replace('#^/ru(?=/|$)#', "", $requestPath) ?: "/";
        if ($basePath === "") {
          $basePath = "/";
        }
        if ($langcode === $default) {
          $url = $basePath;
        }
        else {
          $url = "/" . $langcode . ($basePath === "/" ? "" : $basePath);
        }
      }

      $items[] = [
        "code" => strtoupper((string) $langcode),
        "langcode" => (string) $langcode,
        "url" => $url,
        "active" => $langcode === $current,
      ];
    }

    return $items;
  }

  /**
   * Build filtered social links from social menu.
   *
   * @return array<int, array{key: string, label: string, url: string}>
   *   Social links for header/drawer components.
   */
  public function buildSocialLinks(): array {
    $links = [];
    foreach ($this->collectMenuLinks($this->loadMenuTree("indart_social", 1), TRUE) as $item) {
      $url = trim((string) ($item["url"] ?? ""));
      if (!preg_match('#^https?://#i', $url)) {
        continue;
      }
      if (preg_match('#^https?://(?:www\.)?(instagram|facebook|youtube|tiktok)\.com/?$#i', $url) === 1) {
        continue;
      }

      $label = trim((string) ($item["title"] ?? ""));
      $key = $this->socialLinkKey($label, $url);
      if ($key === "") {
        continue;
      }

      $links[] = [
        "key" => $key,
        "label" => $label !== "" ? $label : ucfirst($key),
        "url" => $url,
      ];
    }
    return $links;
  }

  /**
   * Build deduplicated contact phone links from store components.
   *
   * @return array<int, array{label: string, href: string}>
   *   Phone links in deterministic order.
   */
  public function buildContactPhoneLinks(string $langcode): array {
    $contactNodeId = (int) ($this->configFactory->get("indart_site.settings")->get("contact_page_nid") ?? 0);
    if ($contactNodeId <= 0) {
      return [];
    }

    $node = $this->entityTypeManager->getStorage("node")->load($contactNodeId);
    if (!$node instanceof NodeInterface) {
      return [];
    }
    if ($node->hasTranslation($langcode)) {
      $node = $node->getTranslation($langcode);
    }
    if (!$node->hasField("field_components")) {
      return [];
    }

    $links = [];
    $seen = [];
    foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
      if ($paragraph->bundle() !== "store_location" || !$paragraph->hasField("field_links")) {
        continue;
      }
      if ($paragraph->hasTranslation($langcode)) {
        $paragraph = $paragraph->getTranslation($langcode);
      }
      foreach ($paragraph->get("field_links")->getValue() as $item) {
        $title = trim((string) ($item["title"] ?? ""));
        $uri = trim((string) ($item["uri"] ?? ""));
        if (!str_starts_with($uri, "tel:")) {
          continue;
        }
        $href = $this->normalizePhoneHref(substr($uri, 4));
        if ($href === "" || isset($seen[$href])) {
          continue;
        }
        $seen[$href] = TRUE;
        $links[] = [
          "label" => $title !== "" ? $title : $href,
          "href" => $href,
        ];
      }
    }

    return $links;
  }

  /**
   * Load and filter one menu tree.
   *
   * @return array<int, object>
   *   Tree elements.
   */
  private function loadMenuTree(string $menuName, int $depth = 2): array {
    $activeTrail = $this->activeTrail->getActiveTrailIds($menuName);
    $parameters = (new MenuTreeParameters())
      ->setMaxDepth($depth)
      ->setActiveTrail($activeTrail)
      ->onlyEnabledLinks();
    $tree = $this->menuTree->load($menuName, $parameters);
    if ($tree === []) {
      return [];
    }

    $tree = $this->menuTree->transform($tree, [
      ["callable" => "menu.default_tree_manipulators:checkAccess"],
      ["callable" => "menu.default_tree_manipulators:generateIndexAndSort"],
    ]);
    return $this->filterCustomMenuLinks($tree);
  }

  /**
   * Keep only content-managed links in tree/subtrees.
   *
   * @param array<int, object> $tree
   *   Source tree.
   *
   * @return array<int, object>
   *   Filtered tree.
   */
  private function filterCustomMenuLinks(array $tree): array {
    $filtered = [];
    foreach ($tree as $element) {
      if (!isset($element->link) || !method_exists($element->link, "getPluginId")) {
        continue;
      }
      $pluginId = (string) $element->link->getPluginId();
      if (!str_starts_with($pluginId, "menu_link_content:")) {
        continue;
      }
      if (!empty($element->subtree) && is_array($element->subtree)) {
        $element->subtree = $this->filterCustomMenuLinks($element->subtree);
      }
      $filtered[] = $element;
    }
    return $filtered;
  }

  /**
   * Flatten tree links with optional child flattening.
   *
   * @param array<int, object> $tree
   *   Source tree.
   * @param bool $includeChildren
   *   Whether to flatten subtrees.
   *
   * @return array<int, array{title: string, url: string, active: bool, classes: array<int, string>}>
   *   Flat link payload.
   */
  private function collectMenuLinks(array $tree, bool $includeChildren = FALSE): array {
    $deprecatedFooterClasses = [
      "ftr-gap-before",
      "ftr-gap-trailing-2",
    ];

    $links = [];
    foreach ($tree as $element) {
      if (!isset($element->link) || !method_exists($element->link, "getUrlObject")) {
        continue;
      }
      $urlObject = $element->link->getUrlObject();
      $options = $urlObject->getOptions();
      $classes = [];
      if (!empty($options["attributes"]["class"]) && is_array($options["attributes"]["class"])) {
        foreach ($options["attributes"]["class"] as $class) {
          $value = trim((string) $class);
          if ($value !== "" && !in_array($value, $deprecatedFooterClasses, TRUE)) {
            $classes[] = $value;
          }
        }
      }
      $url = "";
      if (!$urlObject->isRouted() || $urlObject->getRouteName() !== "<nolink>") {
        $url = $urlObject->toString();
      }

      $links[] = [
        "title" => (string) $element->link->getTitle(),
        "url" => $url,
        "active" => (bool) ($element->inActiveTrail ?? FALSE),
        "classes" => $classes,
      ];

      if ($includeChildren && !empty($element->subtree) && is_array($element->subtree)) {
        $links = array_merge($links, $this->collectMenuLinks($element->subtree, TRUE));
      }
    }

    return $links;
  }

  /**
   * Map menu tree recursively for Twig menu macro.
   *
   * @param array<int, object> $tree
   *   Source tree.
   *
   * @return array<int, array{title: string, url: string, active: bool, children: array}>
   *   Nested link tree.
   */
  private function collectMenuTreeLinks(array $tree): array {
    $items = [];
    foreach ($tree as $element) {
      if (!isset($element->link) || !method_exists($element->link, "getUrlObject")) {
        continue;
      }

      $urlObject = $element->link->getUrlObject();
      $children = [];
      if (!empty($element->subtree) && is_array($element->subtree)) {
        $children = $this->collectMenuTreeLinks($element->subtree);
      }

      $hasActiveChild = FALSE;
      foreach ($children as $child) {
        if (!empty($child["active"])) {
          $hasActiveChild = TRUE;
          break;
        }
      }
      $isActive = $this->menuLinkIsActive($element, $urlObject) || $hasActiveChild;
      $items[] = [
        "title" => (string) $element->link->getTitle(),
        "url" => $urlObject->toString(),
        "active" => $isActive,
        "children" => $children,
      ];
    }
    return $items;
  }

  /**
   * Determine active state for custom menu rendering.
   */
  private function menuLinkIsActive(object $element, Url $urlObject): bool {
    if (!empty($element->inActiveTrail)) {
      return TRUE;
    }
    if (!$urlObject->isRouted() || $urlObject->getRouteName() === "<nolink>") {
      return FALSE;
    }

    $linkPath = trim((string) preg_replace('/[?#].*$/', "", $urlObject->toString()));
    if ($linkPath === "") {
      return FALSE;
    }

    $langcode = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
    $currentPath = $this->currentPath->getPath();
    $currentAlias = (string) $this->aliasManager->getAliasByPath($currentPath, $langcode);
    $normalizedCurrent = $this->normalizePath($currentAlias);
    $normalizedLink = $this->normalizePath($linkPath);

    if ($normalizedCurrent === $normalizedLink) {
      return TRUE;
    }
    if ($normalizedLink === "/") {
      return FALSE;
    }
    return str_starts_with($normalizedCurrent . "/", $normalizedLink . "/");
  }

  /**
   * Normalize path for deterministic prefix comparisons.
   */
  private function normalizePath(string $path): string {
    $path = trim($path);
    if ($path === "") {
      return "/";
    }
    if ($path[0] !== "/") {
      $path = "/" . $path;
    }
    $normalized = rtrim($path, "/");
    return $normalized === "" ? "/" : $normalized;
  }

  /**
   * Resolve social icon key from label/url signal.
   */
  private function socialLinkKey(string $label, string $url): string {
    $value = mb_strtolower($label . " " . $url);
    foreach (["instagram", "facebook", "youtube", "tiktok"] as $key) {
      if (str_contains($value, $key)) {
        return $key;
      }
    }
    return "";
  }

  /**
   * Normalize phone values to tel:+373... format.
   */
  private function normalizePhoneHref(string $rawPhone): string {
    $cleaned = preg_replace("/[^0-9+]/", "", $rawPhone) ?? "";
    if ($cleaned === "") {
      return "";
    }
    if (str_starts_with($cleaned, "+")) {
      return "+" . preg_replace("/[^0-9]/", "", substr($cleaned, 1));
    }
    if (str_starts_with($cleaned, "00")) {
      return "+" . substr($cleaned, 2);
    }
    if (str_starts_with($cleaned, "373")) {
      return "+" . $cleaned;
    }
    if (str_starts_with($cleaned, "0")) {
      return "+373" . ltrim($cleaned, "0");
    }
    return "+" . $cleaned;
  }

}
