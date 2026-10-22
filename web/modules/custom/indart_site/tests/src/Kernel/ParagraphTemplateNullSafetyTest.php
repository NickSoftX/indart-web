<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\Core\Template\Attribute;
use Drupal\KernelTests\KernelTestBase;

/**
 * Verifies paragraph templates never pass NULL into SDC props.
 */
final class ParagraphTemplateNullSafetyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'sdc',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('system', ['sequences']);
    $this->container->get('theme_installer')->install(['indart']);
    $this->config('system.theme')
      ->set('default', 'indart')
      ->set('admin', 'claro')
      ->save();
    $activeTheme = $this->container->get('theme.initialization')->initTheme('indart');
    $this->container->get('theme.manager')->setActiveTheme($activeTheme);
  }

  public function testParagraphTemplatesRenderWithNullContextValues(): void {
    $contexts = [
      'themes/custom/indart/templates/content/paragraph--hero-video.html.twig' => [
        'indart_hero_video_poster' => NULL,
        'indart_hero_video_sources' => NULL,
      ],
      'themes/custom/indart/templates/content/paragraph--icon-grid.html.twig' => [
        'indart_icon_grid_variant' => NULL,
        'indart_icon_grid_heading' => NULL,
        'indart_icon_grid_intro' => NULL,
        'indart_icon_grid_items' => NULL,
      ],
      'themes/custom/indart/templates/content/paragraph--image-card.html.twig' => [
        'indart_image_card_image' => NULL,
        'indart_image_card_title' => NULL,
        'indart_image_card_subtitle' => NULL,
        'indart_image_card_label' => NULL,
        'indart_image_card_url' => NULL,
      ],
      'themes/custom/indart/templates/content/paragraph--image-card-pair.html.twig' => [
        'indart_image_card_pair_cards' => NULL,
      ],
      'themes/custom/indart/templates/content/paragraph--section-heading.html.twig' => [
        'indart_section_heading_title' => NULL,
        'indart_section_heading_intro' => NULL,
      ],
      'themes/custom/indart/templates/content/paragraph--views-block.html.twig' => [
        'indart_views_block_content' => NULL,
      ],
    ];

    foreach ($contexts as $template => $variables) {
      $variables['attributes'] = new Attribute();
      $output = $this->renderTemplate($template, $variables);
      $this->assertIsString($output);
      $this->assertStringContainsString('<div', $output);
    }
  }

  /**
   * Render one Twig template in isolation.
   *
   * @param string $template
   *   Twig template path.
   * @param array<string, mixed> $variables
   *   Context variables.
   */
  private function renderTemplate(string $template, array $variables): string {
    $build = [
      '#type' => 'inline_template',
      '#template' => '{{ include(template, variables, with_context = false) }}',
      '#context' => [
        'template' => $template,
        'variables' => $variables,
      ],
    ];
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}

