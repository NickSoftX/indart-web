<?php

declare(strict_types=1);

namespace Drupal\indart_site\StackMiddleware;

use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Sends HTML with max-age=0 for browsers and s-maxage for Cloudflare.
 *
 * Runs outside the internal page cache, so a cached page is still stored
 * in Drupal and only the header that leaves the origin changes.
 */
final class HtmlCacheControlMiddleware implements HttpKernelInterface {

  public function __construct(
    private readonly HttpKernelInterface $httpKernel,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    $response = $this->httpKernel->handle($request, $type, $catch);
    if ($type !== self::MAIN_REQUEST) {
      return $response;
    }
    $content_type = (string) $response->headers->get('Content-Type', '');
    if (!str_contains($content_type, 'text/html')) {
      return $response;
    }
    $control = (string) $response->headers->get('Cache-Control', '');
    if (!preg_match('/(?:^|,\s*)public\b/', $control) || !preg_match('/max-age=(\d+)/', $control, $matches)) {
      return $response;
    }
    $shared = (int) $this->configFactory->get('system.performance')->get('cache.page.max_age');
    if ($shared <= 0) {
      $shared = (int) $matches[1];
    }
    if ($shared <= 0) {
      return $response;
    }
    $response->headers->set('Cache-Control', 'public, max-age=0, s-maxage=' . $shared . ', must-revalidate');
    return $response;
  }

}
