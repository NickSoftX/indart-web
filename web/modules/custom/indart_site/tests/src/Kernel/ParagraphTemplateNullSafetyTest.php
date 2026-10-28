<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * Verifies SDC paragraph components render with empty (non-NULL) props.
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

  public function testSectionHeadingAndIconGridAcceptEmptyProps(): void {
    $components = [
      'indart:section-heading' => [
        'title' => '',
        'intro' => '',
        'tight' => FALSE,
        'intro_variant' => 'default',
      ],
      'indart:icon-grid' => [
        'variant' => 'usp_row',
        'heading' => '',
        'intro' => '',
        'items' => [],
      ],
      'indart:image-card' => [
        'image' => '',
        'title' => '',
        'subtitle' => '',
        'cta_label' => '',
        'cta_url' => '',
      ],
    ];

    foreach ($components as $component => $props) {
      $build = [
        '#type' => 'component',
        '#component' => $component,
        '#props' => $props,
      ];
      $output = (string) $this->container->get('renderer')->renderInIsolation($build);
      $this->assertNotSame('', $output, $component . ' rendered empty markup.');
    }
  }

}
