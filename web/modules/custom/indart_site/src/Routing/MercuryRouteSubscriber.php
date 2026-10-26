<?php

declare(strict_types=1);

namespace Drupal\indart_site\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Overrides Mercury route options for INDART editor UX.
 */
final class MercuryRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach (['mercury_editor.editor', 'mercury_editor.component_outline'] as $routeName) {
      $route = $collection->get($routeName);
      if ($route) {
        $route->setOption('_hide_admin_toolbar', FALSE);
      }
    }
  }

}
