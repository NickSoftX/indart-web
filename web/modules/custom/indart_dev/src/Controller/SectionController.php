<?php

declare(strict_types=1);

namespace Drupal\indart_dev\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Renders isolated sections for visual diffing.
 */
final class SectionController extends ControllerBase {

  /**
   * Render one section with real theme wrappers.
   */
  public function view(string $name): array {
    $allowed = [
      'site-header',
    ];
    if (!in_array($name, $allowed, TRUE)) {
      throw new NotFoundHttpException();
    }

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['indart-section-harness', "indart-section-harness--{$name}"]],
      '#cache' => ['max-age' => 0],
      'section' => ['#markup' => ''],
    ];
  }

}
