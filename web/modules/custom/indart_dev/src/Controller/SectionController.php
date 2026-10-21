<?php

declare(strict_types=1);

namespace Drupal\indart_dev\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\indart_site\Controller\ShellController;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Renders isolated homepage sections for visual diffing.
 */
final class SectionController extends ControllerBase {

  public function __construct(
    private readonly ShellController $shellController,
  ) {}

  public static function create(ContainerInterface $container): self {
    $resolver = $container->get('class_resolver');
    /** @var \Drupal\indart_site\Controller\ShellController $shellController */
    $shellController = $resolver->getInstanceFromDefinition(ShellController::class);
    return new self($shellController);
  }

  /**
   * Render one section with real theme wrappers and seeded content.
   */
  public function view(string $name): array {
    $allowed = [
      'site-header',
      'hero-slider',
    ];
    if (!in_array($name, $allowed, TRUE)) {
      throw new NotFoundHttpException();
    }

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['indart-section-harness', "indart-section-harness--{$name}"]],
      '#cache' => ['max-age' => 0],
    ];

    if ($name === 'hero-slider') {
      $home = $this->shellController->home();
      $build['section'] = $home['hero_slider'] ?? [];
    }
    else {
      $build['section'] = [
        '#markup' => '',
      ];
    }

    return $build;
  }

}
