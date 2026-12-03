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
   * @return array<int, array{title: string, url: string, active: bool, description: string, classes: array<int, string>, children: array}>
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
   * Build deduplicated contact phone links from footer contacts block content.
   *
   * @return array<int, array{label: string, href: string}>
   *   Phone links in deterministic order.
   */
  /**
   * Phones and email taken from the translated footer contacts block.
   *
   * @return array{phones: array<int, array{label: string, href: string}>, email: string}
   *   Contact lines for the lead section.
   */
  public function buildContactLines(string $langcode): array {
    $body = $this->footerContactsBody($langcode);
    $email = "";
    if (preg_match('/mailto:([^"\'>\s]+)/i', $body, $match) === 1) {
      $email = trim((string) $match[1]);
    }
    $chrome = $this->configFactory->get("indart_site.settings")->get("chrome") ?? [];
    return [
      "phones" => $this->buildContactPhoneLinks($langcode),
      "email" => $email,
      "reach_call" => (string) ($chrome["reach_call"] ?? ""),
      "reach_write" => (string) ($chrome["reach_write"] ?? ""),
      "reach_visit" => (string) ($chrome["reach_visit"] ?? ""),
      "reach_shops" => (string) ($chrome["reach_shops"] ?? ""),
      "shop_kicker" => (string) ($chrome["shop_kicker"] ?? ""),
      "shop_hours" => (string) ($chrome["shop_hours"] ?? ""),
      "shop_contact" => (string) ($chrome["shop_contact"] ?? ""),
      "shop_route" => (string) ($chrome["shop_route"] ?? ""),
      "shop_call" => (string) ($chrome["shop_call"] ?? ""),
      "visit_address" => (string) ($chrome["visit_address"] ?? ""),
      "manifest_line" => (string) ($chrome["manifest_line"] ?? ""),
    ];
  }

  public function buildContactPhoneLinks(string $langcode): array {
    $links = [];
    $seen = [];
    $body = $this->footerContactsBody($langcode);
    if ($body === "") {
      return [];
    }

    preg_match_all('/<a[^>]+href="tel:([^"]+)"[^>]*>(.*?)<\/a>/i', $body, $matches, PREG_SET_ORDER);
    if ($matches === []) {
      return [];
    }

    foreach ($matches as $match) {
      $href = $this->normalizePhoneHref((string) ($match[1] ?? ""));
      if ($href === "" || isset($seen[$href])) {
        continue;
      }
      $label = trim(strip_tags(html_entity_decode((string) ($match[2] ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")));
      $seen[$href] = TRUE;
      $links[] = [
        "label" => $this->displayPhone($href, $label),
        "href" => $href,
      ];
    }

    return $links;
  }

  /**
   * Load translated footer contacts block body.
   */
  private function footerContactsBody(string $langcode): string {
    $pluginId = (string) ($this->configFactory->get("block.block.indart_footer_contacts")->get("plugin") ?? "");
    if (!str_starts_with($pluginId, "block_content:")) {
      return "";
    }
    $uuid = substr($pluginId, strlen("block_content:"));
    if ($uuid === "") {
      return "";
    }

    $blocks = $this->entityTypeManager->getStorage("block_content")->loadByProperties(["uuid" => $uuid]);
    if ($blocks === []) {
      return "";
    }
    $block = reset($blocks);
    if (!$block) {
      return "";
    }
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }

    return trim((string) ($block->get("body")->value ?? ""));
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
      $classes = [];
      $options = $urlObject->getOptions();
      if (!empty($options["attributes"]["class"]) && is_array($options["attributes"]["class"])) {
        foreach ($options["attributes"]["class"] as $class) {
          $value = trim((string) $class);
          if ($value !== "") {
            $classes[] = $value;
          }
        }
      }
      $description = "";
      if (method_exists($element->link, "getDescription")) {
        $description = trim((string) $element->link->getDescription());
      }
      $url = "";
      if (!$urlObject->isRouted() || $urlObject->getRouteName() !== "<nolink>") {
        $url = $urlObject->toString();
      }
      $items[] = [
        "title" => (string) $element->link->getTitle(),
        "url" => $url,
        "active" => $isActive,
        "description" => $description,
        "classes" => $classes,
        "children" => $children,
      ];
    }
    return $items;
  }

  /**
   * Translatable chrome strings and URLs for header/footer.
   *
   * @return array<string, string>
   *   Chrome payload.
   */
  public function buildChrome(string $langcode): array {
    $config = $this->configFactory->get("indart_site.settings");
    $contactUrl = $this->contactUrl($langcode);
    $fragment = trim((string) ($config->get("chrome.cta_fragment") ?? ""), "#");
    $ctaUrl = $contactUrl;
    if ($fragment !== "") {
      $ctaUrl .= "#" . $fragment;
    }

    return [
      "topbar_text" => (string) ($config->get("chrome.topbar_text") ?? ""),
      "hours_label" => (string) ($config->get("chrome.hours_label") ?? ""),
      "hours_url" => $contactUrl,
      "cta_label" => (string) ($config->get("chrome.cta_label") ?? ""),
      "cta_url" => $ctaUrl,
      "footer_brand" => (string) ($config->get("chrome.footer_brand") ?? ""),
      "logo_label" => (string) ($config->get("chrome.logo_label") ?? ""),
      "visit_address" => (string) ($config->get("chrome.visit_address") ?? ""),
      "manifest_line" => (string) ($config->get("chrome.manifest_line") ?? ""),
      "skip_label" => (string) ($config->get("chrome.skip_label") ?? ""),
      "menu_open_label" => (string) ($config->get("chrome.menu_open_label") ?? ""),
      "menu_close_label" => (string) ($config->get("chrome.menu_close_label") ?? ""),
      "messenger_toggle" => (string) ($config->get("chrome.messenger_toggle") ?? ""),
      "messenger_call" => (string) ($config->get("chrome.messenger_call") ?? ""),
      "nav_label" => (string) ($config->get("chrome.nav_label") ?? ""),
      "drawer_nav_label" => (string) ($config->get("chrome.drawer_nav_label") ?? ""),
    ];
  }

  /**
   * Messenger float links from site settings plus primary phone.
   *
   * @param array<int, array{label: string, href: string}> $phoneLinks
   *   Phone links already resolved for the current language.
   *
   * @return array<int, array{key: string, label: string, url: string, external: bool}>
   *   Messenger payloads.
   */
  public function buildMessengerLinks(string $langcode, array $phoneLinks = []): array {
    $config = $this->configFactory->get("indart_site.settings");
    $items = [];

    $whatsapp = preg_replace("/[^0-9]/", "", (string) ($config->get("messenger.whatsapp") ?? "")) ?? "";
    if ($whatsapp !== "") {
      $items[] = [
        "key" => "wa",
        "label" => "WhatsApp",
        "url" => "https://wa.me/" . $whatsapp,
        "external" => TRUE,
      ];
    }

    $telegram = trim((string) ($config->get("messenger.telegram") ?? ""));
    if ($telegram !== "") {
      $url = str_starts_with($telegram, "http")
        ? $telegram
        : "https://t.me/" . ltrim($telegram, "@");
      $items[] = [
        "key" => "tg",
        "label" => "Telegram",
        "url" => $url,
        "external" => TRUE,
      ];
    }

    $viber = preg_replace("/[^0-9+]/", "", (string) ($config->get("messenger.viber") ?? "")) ?? "";
    if ($viber !== "") {
      $items[] = [
        "key" => "vb",
        "label" => "Viber",
        "url" => "viber://chat?number=" . rawurlencode($viber),
        "external" => FALSE,
      ];
    }

    $callLabel = trim((string) ($config->get("chrome.messenger_call") ?? ""));
    $primary = $phoneLinks[0] ?? NULL;
    if (is_array($primary) && trim((string) ($primary["href"] ?? "")) !== "") {
      $items[] = [
        "key" => "call",
        "label" => $callLabel !== "" ? $callLabel : (string) $primary["label"],
        "url" => "tel:" . ltrim((string) $primary["href"], "tel:"),
        "external" => FALSE,
      ];
    }

    return $items;
  }

  /**
   * Localized contact page URL from configured node.
   */
  private function contactUrl(string $langcode): string {
    $uuid = trim((string) ($this->configFactory->get("indart_site.settings")->get("contact_page_uuid") ?? ""));
    $language = $this->languageManager->getLanguage($langcode);
    if ($uuid !== "") {
      $entities = $this->entityTypeManager->getStorage("node")->loadByProperties(["uuid" => $uuid]);
      $node = reset($entities) ?: NULL;
      if ($node instanceof NodeInterface) {
        return $node->toUrl("canonical", ["language" => $language])->toString();
      }
    }
    return Url::fromRoute("<front>", [], ["language" => $language])->toString();
  }

  /**
   * Determine active state for custom menu rendering.
   */
  private function menuLinkIsActive(object $element, Url $urlObject): bool {
    if (!empty($element->inActiveTrail)) {
      return TRUE;
    }
    $request = $this->requestStack->getCurrentRequest();
    if ($request && $urlObject->isRouted() && $urlObject->getRouteName() !== "<nolink>") {
      try {
        $linkUrl = $this->normalizePath($urlObject->toString());
      }
      catch (\Throwable) {
        $linkUrl = "";
      }
      if ($linkUrl !== "" && $linkUrl === $this->normalizePath($request->getPathInfo())) {
        return TRUE;
      }
    }
    if (!$urlObject->isRouted() || $urlObject->getRouteName() === "<nolink>") {
      return FALSE;
    }

    $langcode = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
    $internal = "/" . ltrim($urlObject->getInternalPath(), "/");
    $linkAlias = (string) $this->aliasManager->getAliasByPath($internal, $langcode);
    if ($linkAlias === "") {
      return FALSE;
    }

    $currentPath = $this->currentPath->getPath();
    $currentAlias = (string) $this->aliasManager->getAliasByPath($currentPath, $langcode);
    $normalizedCurrent = $this->normalizePath($currentAlias);
    $normalizedLink = $this->normalizePath($linkAlias);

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
   * Rewrite visible labels of tel: links to the shared display format.
   */
  public function formatPhonesInHtml(string $html): string {
    $formatted = preg_replace_callback(
      '/<a([^>]*?)href="tel:([^"]+)"([^>]*)>(.*?)<\/a>/is',
      function (array $match): string {
        $href = $this->normalizePhoneHref($match[2]);
        $label = trim(strip_tags(html_entity_decode($match[4], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
        $shown = htmlspecialchars($this->displayPhone($href !== '' ? $href : $match[2], $label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<a' . $match[1] . 'href="tel:' . $match[2] . '"' . $match[3] . '>' . $shown . '</a>';
      },
      $html,
    );
    return is_string($formatted) ? $formatted : $html;
  }

  /**
   * Prototype display for a Moldovan mobile: 067 200 500.
   *
   * Landlines keep the label written in the contacts block.
   */
  private function displayPhone(string $href, string $label): string {
    $digits = preg_replace("/\D/", "", $href) ?? "";
    if (str_starts_with($digits, "373")) {
      $digits = substr($digits, 3);
    }
    if (preg_match("/^([67]\d)(\d{3})(\d{3})$/", $digits, $parts) === 1) {
      return "0" . $parts[1] . " " . $parts[2] . " " . $parts[3];
    }
    if (preg_match("/^(22)(\d{2})(\d{2})(\d{2})$/", $digits, $parts) === 1) {
      return "0" . $parts[1] . " " . $parts[2] . " " . $parts[3] . " " . $parts[4];
    }
    return $label !== "" ? $label : $href;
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
