<?php

declare(strict_types=1);

namespace Drupal\indart_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Returns shell content used for header/footer visual diffing.
 */
final class ShellController extends ControllerBase {

  /**
   * Constructs a ShellController object.
   */
  public function __construct(
    private readonly RendererInterface $renderer,
    private readonly AliasManagerInterface $aliasManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('renderer'),
      $container->get('path_alias.manager'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * Build shell page main content placeholder.
   */
  public function shell(): array {
    return [
      "#type" => "container",
      "#attributes" => [
        "class" => ["indart-shell-main"],
        "data-diff-mask" => "main",
      ],
      "inner" => [
        "#markup" => "",
      ],
      "#cache" => [
        "max-age" => 0,
      ],
    ];
  }

  /**
   * Build homepage from structured content and reusable components.
   */
  public function home(): array {
    return [
      'hero_slider' => $this->renderBlockContentByInfo('hero_slider', 'Homepage hero slider'),
      'usp_icons' => $this->renderBlockContentByInfo('icon_grid', 'Homepage USP row'),
      'promo_cards' => $this->renderPromoCards(),
      'catalog_heading' => $this->renderSectionHeadingBlock('Homepage catalog heading'),
      'catalog_cards' => $this->renderHomeCategoryCards(),
      'why_us' => $this->renderBlockContentByInfo('icon_grid', 'Homepage why us'),
    ];
  }

  /**
   * Build catalog page from the Mercury page node, with View fallback.
   */
  public function catalog(): array {
    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    $internal = $this->aliasManager->getPathByAlias('/catalog', $langcode);
    if (preg_match('#^/node/(\d+)$#', (string) $internal, $matches)) {
      $node = $this->entityTypeManager()->getStorage('node')->load((int) $matches[1]);
      if ($node instanceof NodeInterface && $node->access('view') && $node->isPublished()) {
        if ($node->hasTranslation($langcode)) {
          $node = $node->getTranslation($langcode);
        }
        return $this->entityTypeManager()->getViewBuilder('node')->view($node);
      }
    }

    $view = Views::getView('category_cards');
    if ($view && $view->access('block_catalog')) {
      $build = $view->buildRenderable('block_catalog');
      if (is_array($build) && $build !== []) {
        return $build;
      }
    }
    return $this->shell();
  }

  /**
   * Render a published block_content by bundle and admin info label.
   *
   * @param string $bundle
   *   Block content type.
   * @param string $info
   *   Block info label.
   *
   * @return array
   *   Render array.
   */
  private function renderBlockContentByInfo(string $bundle, string $info): array {
    $storage = $this->entityTypeManager()->getStorage('block_content');
    $blocks = $storage->loadByProperties([
      'type' => $bundle,
      'info' => $info,
      'status' => 1,
    ]);
    if (!$blocks) {
      return [];
    }
    $block = reset($blocks);
    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }

    if ($bundle === 'hero_slider') {
      $videoUrl = '';
      if ($block->hasField('field_video_url') && !$block->get('field_video_url')->isEmpty()) {
        $videoLink = $block->get('field_video_url')->first();
        $videoUrl = $videoLink ? $videoLink->getUrl()->toString() : '';
      }
      return [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:hero-slider', props) }}",
        '#context' => [
          'props' => [
            'slides' => $this->mapSliderSlides($block, $langcode),
            'video_url' => $videoUrl,
          ],
        ],
      ];
    }

    if ($bundle === 'icon_grid') {
      return [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:icon-grid', props) }}",
        '#context' => [
          'props' => [
            'variant' => (string) ($block->get('field_icon_variant')->value ?: 'usp_row'),
            'heading' => (string) $block->get('field_icon_heading')->value,
            'intro' => (string) $block->get('field_icon_intro')->value,
            'items' => $this->mapIconItems($block, $langcode),
          ],
        ],
      ];
    }

    return $this->entityTypeManager()->getViewBuilder('block_content')->view($block, 'full');
  }

  /**
   * Homepage promo pair.
   *
   * @return array
   *   Render array.
   */
  private function renderPromoCards(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['promo']],
      'left' => $this->renderPromoCardFromBlock('Homepage promo left'),
      'right' => $this->renderPromoCardFromBlock('Homepage promo right'),
    ];
  }

  /**
   * One promo image-card from a cta_banner block.
   *
   * @param string $info
   *   Block info label.
   *
   * @return array
   *   Render array.
   */
  private function renderPromoCardFromBlock(string $info): array {
    $block = $this->loadBlockByInfo('cta_banner', $info);
    if (!$block) {
      return [];
    }

    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }

    $link = $block->get('field_link')->first();
    $textLines = $this->splitFormattedTextLines((string) $block->get('field_text')->value);
    $subtitle = $textLines[0] ?? '';
    $cta = $textLines[1] ?? '';
    $imagePosition = $textLines[2] ?? '';

    $image = '';
    if (!$block->get('field_image')->isEmpty()) {
      $media = $block->get('field_image')->entity;
      if ($media) {
        if ($media->hasTranslation($langcode)) {
          $media = $media->getTranslation($langcode);
        }
        $image = $this->renderMediaImage($media, 'eager');
      }
    }
    if ($image !== '' && $imagePosition !== '') {
      $safePosition = htmlspecialchars($imagePosition, ENT_QUOTES, 'UTF-8');
      $image = preg_replace('/<img([^>]*)>/', '<img$1 style="object-position:' . $safePosition . '">', $image, 1) ?? $image;
    }

    return [
      '#type' => 'inline_template',
      '#template' => "{{ include('indart:image-card', props) }}",
      '#context' => [
        'props' => [
          'image' => $image,
          'title' => (string) ($link?->title ?? ''),
          'subtitle' => $subtitle,
          'cta_label' => $cta,
          'cta_url' => $this->linkUrl($link),
        ],
      ],
    ];
  }

  /**
   * Link URL, or empty when the field is blank / front.
   */
  private function linkUrl(?object $link): string {
    if (!$link) {
      return '';
    }
    $uri = trim((string) ($link->uri ?? ''));
    if ($uri === '' || $uri === 'internal:/' || $uri === 'internal:' || $uri === 'route:<front>') {
      return '';
    }
    try {
      $url = trim((string) $link->getUrl()->toString());
    }
    catch (\Throwable) {
      return '';
    }
    return in_array($url, ['', '/', '/ru', '/ru/'], TRUE) ? '' : $url;
  }

  /**
   * Section heading from a cta_banner block.
   *
   * @param string $info
   *   Block info label.
   *
   * @return array
   *   Render array.
   */
  private function renderSectionHeadingBlock(string $info): array {
    $block = $this->loadBlockByInfo('cta_banner', $info);
    if (!$block) {
      return [];
    }
    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    if ($block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }
    $link = $block->get('field_link')->first();
    $textLines = $this->splitFormattedTextLines((string) $block->get('field_text')->value);

    return [
      '#type' => 'inline_template',
      '#template' => "{{ include('indart:section-heading', props) }}",
      '#context' => [
        'props' => [
          'title' => (string) ($link?->title ?? ''),
          'intro' => $textLines[0] ?? '',
        ],
      ],
    ];
  }

  /**
   * Load the first published block_content matching bundle and info.
   *
   * @param string $bundle
   *   Block content type.
   * @param string $info
   *   Block info label.
   *
   * @return object|null
   *   Block entity, or NULL.
   */
  private function loadBlockByInfo(string $bundle, string $info): ?object {
    $storage = $this->entityTypeManager()->getStorage('block_content');
    $blocks = $storage->loadByProperties([
      'type' => $bundle,
      'info' => $info,
      'status' => 1,
    ]);
    if (!$blocks) {
      return NULL;
    }
    $block = reset($blocks);
    return $block ?: NULL;
  }

  /**
   * Split formatted HTML/plain text into trimmed lines.
   *
   * @param string $value
   *   Raw field value.
   *
   * @return array
   *   Non-empty lines.
   */
  private function splitFormattedTextLines(string $value): array {
    if ($value === '') {
      return [];
    }
    $normalized = preg_replace('/<br\\s*\\/?>/i', "\n", $value) ?? $value;
    $plain = html_entity_decode(strip_tags($normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plain = str_replace(["\r\n", "\r"], "\n", $plain);
    return array_values(array_filter(array_map(
      static fn(string $line): string => trim($line),
      explode("\n", $plain)
    ), static fn(string $line): bool => $line !== ''));
  }

  /**
   * Homepage category-card grid from taxonomy.
   *
   * @return array
   *   Render array.
   */
  private function renderHomeCategoryCards(): array {
    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    $query = $this->entityTypeManager()->getStorage('taxonomy_term')->getQuery()
      ->condition('vid', 'category')
      ->condition('status', 1)
      ->condition('parent', 0)
      ->condition('field_show_on_home.value', 1)
      ->sort('weight', 'ASC')
      ->sort('tid', 'ASC')
      ->accessCheck(TRUE);
    $ids = $query->execute();
    if ($ids === []) {
      return [];
    }

    $terms = $this->entityTypeManager()->getStorage('taxonomy_term')->loadMultiple($ids);
    $cards = [
      '#type' => 'container',
      '#attributes' => ['class' => ['cat-grid']],
    ];

    foreach ($terms as $term) {
      $item = $term;
      if ($term->hasTranslation($langcode)) {
        $item = $term->getTranslation($langcode);
      }
      $media = (!$item->get('field_card_image')->isEmpty()) ? $item->get('field_card_image')->entity : NULL;
      if ($media && $media->hasTranslation($langcode)) {
        $media = $media->getTranslation($langcode);
      }
      $cards[] = [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:category-card', props) }}",
        '#context' => [
          'props' => [
            'title' => (string) $item->label(),
            'subtitle' => (string) ($item->get('field_card_subtitle')->value ?? ''),
            'image' => $this->renderMediaImage($media, 'lazy'),
            'url' => $item->toUrl()->toString(),
          ],
        ],
      ];
    }

    return $cards;
  }

  /**
   * Map hero slider slides from a block.
   *
   * @param object $block
   *   Hero slider block.
   * @param string $langcode
   *   Language code.
   *
   * @return array
   *   Slide payloads.
   */
  private function mapSliderSlides(object $block, string $langcode): array {
    $slides = [];
    foreach ($block->get('field_slides')->referencedEntities() as $paragraph) {
      $item = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $media = $item->get('field_slide_image')->entity ?? NULL;
      if ($media && $media->hasTranslation($langcode)) {
        $media = $media->getTranslation($langcode);
      }
      $image = $this->renderMediaImage($media, 'eager');

      $link = $item->get('field_slide_link')->first();
      $slides[] = [
        'image' => $image,
        'title' => (string) $item->get('field_slide_title')->value,
        'text' => (string) $item->get('field_slide_text')->value,
        'theme' => (string) ($item->get('field_slide_theme')->value ?: 'dark'),
        'link' => [
          'url' => $this->linkUrl($link),
          'label' => $link ? (string) ($link->title ?? '') : '',
        ],
      ];
    }
    return $slides;
  }

  /**
   * Map icon-grid items from a block.
   *
   * @param object $block
   *   Icon-grid block.
   * @param string $langcode
   *   Language code.
   *
   * @return array
   *   Icon item payloads.
   */
  private function mapIconItems(object $block, string $langcode): array {
    $items = [];
    foreach ($block->get('field_icon_items')->referencedEntities() as $paragraph) {
      $item = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $media = $item->get('field_icon_media')->entity ?? NULL;
      if ($media && $media->hasTranslation($langcode)) {
        $media = $media->getTranslation($langcode);
      }
      $icon = $this->renderMediaImage($media, 'lazy');

      $items[] = [
        'icon' => $icon,
        'title' => (string) $item->get('field_icon_title')->value,
        'text' => (string) $item->get('field_icon_text')->value,
      ];
    }
    return $items;
  }

  /**
   * Render a simple img tag from a media image.
   *
   * @param object|null $media
   *   Media entity.
   * @param string $loading
   *   Loading attribute.
   *
   * @return string
   *   HTML, or empty string.
   */
  private function renderMediaImage(?object $media, string $loading = 'lazy'): string {
    if (!$media || !method_exists($media, 'hasField') || !$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
      return '';
    }

    $imageItem = $media->get('field_media_image')->first();
    $file = $imageItem?->entity;
    if (!$file || !method_exists($file, 'getFileUri')) {
      return '';
    }

    $src = $this->fileUrlGenerator->generateString((string) $file->getFileUri());
    $safeSrc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
    $safeAlt = htmlspecialchars((string) ($imageItem?->alt ?? ''), ENT_QUOTES, 'UTF-8');
    $safeLoading = htmlspecialchars($loading, ENT_QUOTES, 'UTF-8');
    return "<img src=\"{$safeSrc}\" alt=\"{$safeAlt}\" loading=\"{$safeLoading}\" />";
  }

}
