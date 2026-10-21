<?php

declare(strict_types=1);

namespace Drupal\indart_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\RendererInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Returns shell content used for header/footer visual diffing.
 */
final class ShellController extends ControllerBase {

  public function __construct(
    private readonly RendererInterface $renderer,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('renderer'),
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
    $langcode = $this->languageManager()->getCurrentLanguage()->getId();
    $copy = $this->homepageCopy($langcode);

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['indart-home']],
      'hero_slider' => $this->renderBlockContentByInfo('hero_slider', 'Homepage hero slider'),
      'hero_intro' => [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:hero-intro', props) }}",
        '#context' => [
          'props' => $copy['hero_intro'],
        ],
      ],
      'usp_icons' => $this->renderBlockContentByInfo('icon_grid', 'Homepage USP row'),
      'promo_cards' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['indart-home__promo-grid']],
        'left' => $this->renderPromoCard('Mobilier tapițat', $copy['promo_left'], '/mobila-la-comanda'),
        'right' => $this->renderPromoCard('Dormitor', $copy['promo_right'], '/catalog/mobilier-tapitat'),
      ],
      'catalog_heading' => [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:section-heading', props) }}",
        '#context' => [
          'props' => $copy['catalog_heading'],
        ],
      ],
      'catalog_cards' => $this->renderHomeCategoryCards(),
      'why_us' => $this->renderBlockContentByInfo('icon_grid', 'Homepage why us'),
    ];
  }

  /**
   * Build catalog page from the category cards View.
   */
  public function catalog(): array {
    if (function_exists("views_embed_view")) {
      $build = views_embed_view("category_cards", "block_catalog");
      if (is_array($build)) {
        return $build;
      }
    }
    return $this->shell();
  }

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
      $copyConfig = $this->config('indart_site.settings')->get('home_copy');
      $overlayShowOn = is_array($copyConfig) && is_array($copyConfig['hero_slider'] ?? NULL)
        ? (string) ($copyConfig['hero_slider']['overlay_show_on'] ?? 'none')
        : 'none';
      $videoUrl = is_array($copyConfig) && is_array($copyConfig['hero_slider'] ?? NULL)
        ? (string) ($copyConfig['hero_slider']['video_url'] ?? '')
        : '';
      $videoSeek = is_array($copyConfig) && is_array($copyConfig['hero_slider'] ?? NULL)
        ? (float) ($copyConfig['hero_slider']['video_seek_s'] ?? 2.0)
        : 2.0;
      return [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:hero-slider', props) }}",
        '#context' => [
          'props' => [
            'slides' => $this->mapSliderSlides($block, $langcode),
            'autoplay_ms' => 5000,
            'overlay_show_on' => $overlayShowOn,
            'video_url' => $videoUrl,
            'video_seek_s' => $videoSeek,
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

  private function renderPromoCard(string $categoryName, array $copy, string $url): array {
    $term = $this->findCategoryTermByName($categoryName);
    if ($term instanceof TermInterface && $term->hasTranslation($this->languageManager()->getCurrentLanguage()->getId())) {
      $term = $term->getTranslation($this->languageManager()->getCurrentLanguage()->getId());
    }

    $image = '';
    if ($term instanceof TermInterface && !$term->get('field_card_image')->isEmpty()) {
      $media = $term->get('field_card_image')->entity;
      if ($media) {
        if ($media->hasTranslation($this->languageManager()->getCurrentLanguage()->getId())) {
          $media = $media->getTranslation($this->languageManager()->getCurrentLanguage()->getId());
        }
        $image = $this->renderMediaImage($media, 'eager');
      }
    }

    return [
      '#type' => 'inline_template',
      '#template' => "{{ include('indart:image-card', props) }}",
      '#context' => [
        'props' => [
          'size' => 'large',
          'image' => $image,
          'title' => $copy['title'],
          'subtitle' => $copy['subtitle'],
          'cta_label' => $copy['cta'],
          'cta_url' => $url,
        ],
      ],
    ];
  }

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
      '#attributes' => ['class' => ['indart-home__catalog-grid']],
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
            'tagline' => (string) ($item->get('field_card_tagline')->value ?? ''),
            'image' => $this->renderMediaImage($media, 'lazy'),
            'url' => $item->toUrl()->toString(),
            'cta' => '',
          ],
        ],
      ];
    }

    return $cards;
  }

  private function homepageCopy(string $langcode): array {
    $defaults = [
      'hero_intro' => [
        'title' => '',
        'subtitle' => '',
        'cta_primary_label' => '',
        'cta_primary_url' => '',
        'cta_secondary_label' => '',
        'cta_secondary_url' => '',
        'labels' => [],
        'show_on' => 'both',
      ],
      'hero_slider' => [
        'overlay_show_on' => 'none',
        'video_url' => '',
        'video_seek_s' => 2.0,
      ],
      'promo_left' => [
        'title' => '',
        'subtitle' => '',
        'cta' => '',
      ],
      'promo_right' => [
        'title' => '',
        'subtitle' => '',
        'cta' => '',
      ],
      'catalog_heading' => [
        'title' => '',
        'intro' => '',
      ],
    ];

    $config = $this->config('indart_site.settings');
    $fromConfig = $config->get('home_copy');
    if (!is_array($fromConfig)) {
      return $defaults;
    }

    $copy = array_replace_recursive($defaults, $fromConfig);
    $copy['hero_intro']['labels'] = array_values(array_filter(array_map(
      static fn(mixed $item): string => trim((string) $item),
      is_array($copy['hero_intro']['labels'] ?? NULL) ? $copy['hero_intro']['labels'] : []
    )));
    $copy['hero_intro']['show_on'] = (string) ($copy['hero_intro']['show_on'] ?? 'both');
    if (!in_array($copy['hero_intro']['show_on'], ['none', 'mobile', 'desktop', 'both'], TRUE)) {
      $copy['hero_intro']['show_on'] = 'both';
    }
    $copy['hero_slider']['overlay_show_on'] = (string) ($copy['hero_slider']['overlay_show_on'] ?? 'none');

    return $copy;
  }

  private function findCategoryTermByName(string $name): ?TermInterface {
    $storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $terms = $storage->loadByProperties([
      'vid' => 'category',
      'name' => $name,
      'langcode' => 'ro',
    ]);
    if ($terms) {
      $term = reset($terms);
      return $term instanceof TermInterface ? $term : NULL;
    }

    $all = $storage->loadByProperties(['vid' => 'category']);
    $target = mb_strtolower($name);
    foreach ($all as $term) {
      if (!$term instanceof TermInterface) {
        continue;
      }
      if (mb_strtolower($term->label()) === $target) {
        return $term;
      }
    }
    return NULL;
  }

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
          'url' => $link ? $link->getUrl()->toString() : '',
          'label' => $link ? (string) ($link->title ?? '') : '',
        ],
      ];
    }
    return $slides;
  }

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

  private function renderMediaImage(?object $media, string $loading = 'lazy'): string {
    if (!$media || !method_exists($media, 'hasField') || !$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
      return '';
    }

    $imageItem = $media->get('field_media_image')->first();
    $file = $imageItem?->entity;
    if (!$file || !method_exists($file, 'getFileUri')) {
      return '';
    }

    $src = \Drupal::service('file_url_generator')->generateString((string) $file->getFileUri());
    $safeSrc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
    $safeAlt = htmlspecialchars((string) ($imageItem?->alt ?? ''), ENT_QUOTES, 'UTF-8');
    $safeLoading = htmlspecialchars($loading, ENT_QUOTES, 'UTF-8');
    return "<img src=\"{$safeSrc}\" alt=\"{$safeAlt}\" loading=\"{$safeLoading}\" />";
  }

}
