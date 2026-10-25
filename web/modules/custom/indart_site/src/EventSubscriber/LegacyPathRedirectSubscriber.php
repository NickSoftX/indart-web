<?php

declare(strict_types=1);

namespace Drupal\indart_site\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects legacy INDART URL patterns to current Drupal routes.
 */
final class LegacyPathRedirectSubscriber implements EventSubscriberInterface {

  /**
   * Exact legacy paths that must resolve to canonical aliases.
   *
   * @var array<string, string>
   */
  private const EXACT_LEGACY_REDIRECTS = [
    "/catalog/mobilier-tapițat" => "/catalog/mobilier-tapitat",
    "/catalog/mobilă-pentru-dormitor" => "/catalog/dormitor",
    "/catalog/mobilier-tapițat/pat-veneția" => "/catalog/mobilier-tapitat/venezia",
    "/catalog/mobilier-tapitat/pat-veneția" => "/catalog/mobilier-tapitat/venezia",
    "/catalog/mobilier-tapițat/pat-venetia" => "/catalog/mobilier-tapitat/venezia",
    "/catalog/mobilier-tapitat/pat-venetia" => "/catalog/mobilier-tapitat/venezia",
    "/catalog/mobilier-tapițat/pat-veneția-1" => "/catalog/mobilier-tapitat/basic",
    "/catalog/mobilă-pentru-dormitor/pat-z" => "/catalog/dormitor",
    "/ru/catalog/myagkaya-mebel/krovat-veneciya" => "/ru/catalog/myagkaya-mebel/venezia",
  ];

  /**
   * Category slug mapping from old site paths to new aliases.
   *
   * @var array<string, array{ro: string, ru: string}>
   */
  private const CATEGORY_MAP = [
    "spalnya" => [
      "ro" => "/catalog/dormitor",
      "ru" => "/ru/catalog/spalnya",
    ],
    "gostinaya" => [
      "ro" => "/catalog/mobilier-living",
      "ru" => "/ru/catalog/gostinaya",
    ],
    "myagkaya-mebel" => [
      "ro" => "/catalog/mobilier-tapitat",
      "ru" => "/ru/catalog/myagkaya-mebel",
    ],
    "shkafyi" => [
      "ro" => "/catalog/dulapuri",
      "ru" => "/ru/catalog/shkafy",
    ],
    "shkafy" => [
      "ro" => "/catalog/dulapuri",
      "ru" => "/ru/catalog/shkafy",
    ],
    "bucataria" => [
      "ro" => "/catalog/bucatarii",
      "ru" => "/ru/catalog/kukhni",
    ],
    "mebel-dlya-detskoy" => [
      "ro" => "/catalog/camera-copiilor",
      "ru" => "/ru/catalog/detskaya-komnata",
    ],
    "ofisnaya-mebel-dlya-doma" => [
      "ro" => "/catalog/home-office",
      "ru" => "/ru/catalog/domashniy-ofis",
    ],
    "holul-intrare" => [
      "ro" => "/catalog/hol-de-intrare",
      "ru" => "/ru/catalog/prikhozhaya",
    ],
    "torgovaya-mebel" => [
      "ro" => "/catalog/mobilier-comercial",
      "ru" => "/ru/catalog/kommercheskaya-mebel",
    ],
    "mobila-la-comanda" => [
      "ro" => "/mobila-la-comanda",
      "ru" => "/ru/mebel-na-zakaz",
    ],
  ];

  /**
   * Legacy top-level page mappings with explicit language variants.
   *
   * @var array<string, array{ro: string, ru: string}>
   */
  private const PAGE_MAP = [
    "mebel-na-zakaz" => [
      "ro" => "/mobila-la-comanda",
      "ru" => "/ru/mebel-na-zakaz",
    ],
    "nashi-rabotyi" => [
      "ro" => "/portofoliu",
      "ru" => "/ru/portofoliu",
    ],
    "contacts" => [
      "ro" => "/contacte",
      "ru" => "/ru/contacte",
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::REQUEST => ["onRequest", 33],
    ];
  }

  /**
   * Applies legacy-path 301 redirects before routing.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    $request = $event->getRequest();
    if (!in_array($request->getMethod(), ["GET", "HEAD"], TRUE)) {
      return;
    }

    $path = $this->normalizePath($request->getPathInfo());
    $targetPath = $this->resolveTargetPath($path);
    if ($targetPath === NULL || $targetPath === $path) {
      return;
    }

    $queryString = $request->getQueryString();
    $absolute = $request->getSchemeAndHttpHost() . $targetPath;
    if ($queryString !== NULL && $queryString !== "") {
      $absolute .= "?" . $queryString;
    }
    $event->setResponse(new RedirectResponse($absolute, 301));
  }

  /**
   * Resolves legacy routes to target paths.
   */
  private function resolveTargetPath(string $path): ?string {
    if (isset(self::EXACT_LEGACY_REDIRECTS[$path])) {
      return self::EXACT_LEGACY_REDIRECTS[$path];
    }

    $legacyPageTarget = $this->resolveLegacyPagePath($path);
    if ($legacyPageTarget !== NULL) {
      return $legacyPageTarget;
    }

    $catalogTarget = $this->resolveLegacyCatalogPath($path);
    if ($catalogTarget !== NULL) {
      return $catalogTarget;
    }

    if (preg_match("#^/ro(?:/|$)#", $path) === 1) {
      $trimmed = substr($path, 3);
      $normalized = $this->normalizePath($trimmed);
      return $normalized === "/ro" ? "/" : $normalized;
    }

    return NULL;
  }

  /**
   * Redirects known old top-level pages from /ro and /ru.
   */
  private function resolveLegacyPagePath(string $path): ?string {
    if (preg_match("#^/(ro|ru)/(mebel-na-zakaz|nashi-rabotyi|contacts)$#", $path, $matches) !== 1) {
      return NULL;
    }

    $lang = $matches[1];
    $slug = $matches[2];
    return self::PAGE_MAP[$slug][$lang] ?? NULL;
  }

  /**
   * Redirects /mebelnyiy-magazin/* paths to category pages or /catalog.
   */
  private function resolveLegacyCatalogPath(string $path): ?string {
    if (preg_match("#^/(?:(ru|ro)/)?mebelnyiy-magazin(?:/(.*))?$#", $path, $matches) !== 1) {
      return NULL;
    }

    $language = ($matches[1] ?? "") === "ru" ? "ru" : "ro";
    $tail = trim((string) ($matches[2] ?? ""), "/");
    if ($tail === "") {
      return $language === "ru" ? "/ru/catalog" : "/catalog";
    }

    $firstSegment = strtolower((string) strtok($tail, "/"));
    if (isset(self::CATEGORY_MAP[$firstSegment])) {
      return self::CATEGORY_MAP[$firstSegment][$language];
    }

    return $language === "ru" ? "/ru/catalog" : "/catalog";
  }

  /**
   * Normalizes an incoming path to a canonical format with leading slash.
   */
  private function normalizePath(string $path): string {
    $path = trim($path);
    $path = rawurldecode($path);
    if ($path === "" || $path === "/") {
      return "/";
    }
    if ($path[0] !== "/") {
      $path = "/" . $path;
    }
    $path = rtrim($path, "/");
    return $path === "" ? "/" : $path;
  }

}

