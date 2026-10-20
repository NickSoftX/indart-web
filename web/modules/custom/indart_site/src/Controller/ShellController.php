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
      return [
        '#type' => 'inline_template',
        '#template' => "{{ include('indart:hero-slider', props) }}",
        '#context' => [
          'props' => [
            'slides' => $this->mapSliderSlides($block, $langcode),
            'autoplay_ms' => 5000,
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
    $storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $terms = $storage->loadByProperties([
      'vid' => 'category',
      'name' => $categoryName,
      'langcode' => 'ro',
    ]);
    $term = NULL;
    if ($terms) {
      $term = reset($terms);
    }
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
        $mediaBuild = $this->entityTypeManager()->getViewBuilder('media')->view($media, 'default');
        $image = (string) $this->renderer->render($mediaBuild);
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
      $cards[] = $this->entityTypeManager()->getViewBuilder('taxonomy_term')->view($item, 'card');
    }

    return $cards;
  }

  private function homepageCopy(string $langcode): array {
    if ($langcode === 'ru') {
      return [
        'hero_intro' => [
          'title' => 'Твоя мебель. Твоя мечта. Реализовано нами.',
          'subtitle' => '[RU TODO] Точная копия вводного текста с Wix.',
          'cta_primary_label' => 'Рассчитать стоимость',
          'cta_primary_url' => '/ru/mobila-la-comanda',
          'cta_secondary_label' => 'Смотреть портфолио',
          'cta_secondary_url' => '/ru/portofoliu',
          'labels' => ['20 лет опыта', 'Собственное производство', 'Свобода дизайна', 'Гарантия и сервис'],
        ],
        'promo_left' => [
          'title' => 'Мягкая мебель на заказ',
          'subtitle' => '[RU TODO] Подзаголовок из Wix',
          'cta' => 'Смотреть детали',
        ],
        'promo_right' => [
          'title' => 'Мебель для спальни на заказ',
          'subtitle' => '[RU TODO] Подзаголовок из Wix',
          'cta' => 'Смотреть детали',
        ],
        'catalog_heading' => [
          'title' => 'КАТАЛОГ',
          'intro' => '[RU TODO] Вводный текст каталога с Wix.',
        ],
      ];
    }

    return [
      'hero_intro' => [
        'title' => 'Mobila ta. Visul tău. Realizat de noi.',
        'subtitle' => 'Suntem aici să transformăm fiecare idee într-un mobilier personalizat care îți reflectă stilul.',
        'cta_primary_label' => 'Calculează Costul',
        'cta_primary_url' => '/mobila-la-comanda',
        'cta_secondary_label' => 'Vezi Portofoliu',
        'cta_secondary_url' => '/portofoliu',
        'labels' => ['20 de ani de experiență', 'Producție proprie', 'Libertate în design', 'Garanție și service'],
      ],
      'promo_left' => [
        'title' => 'Mobilier personalizat la comandă',
        'subtitle' => 'Bucătării, living, dormitor, hol',
        'cta' => 'Vezi detalii',
      ],
      'promo_right' => [
        'title' => 'Mobilier tapițat la comandă',
        'subtitle' => 'Pat, canapea, fotoliu, colțar',
        'cta' => 'Vezi detalii',
      ],
      'catalog_heading' => [
        'title' => 'CATALOG',
        'intro' => 'Alege categoria potrivită și personalizează fiecare detaliu pentru casa ta.',
      ],
    ];
  }

  private function mapSliderSlides(object $block, string $langcode): array {
    $slides = [];
    foreach ($block->get('field_slides')->referencedEntities() as $paragraph) {
      $item = $paragraph->hasTranslation($langcode) ? $paragraph->getTranslation($langcode) : $paragraph;
      $media = $item->get('field_slide_image')->entity ?? NULL;
      $image = '';
      if ($media) {
        if ($media->hasTranslation($langcode)) {
          $media = $media->getTranslation($langcode);
        }
        $mediaBuild = $this->entityTypeManager()->getViewBuilder('media')->view($media, 'default');
        $image = (string) $this->renderer->render($mediaBuild);
      }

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
      $icon = '';
      if ($media) {
        if ($media->hasTranslation($langcode)) {
          $media = $media->getTranslation($langcode);
        }
        $iconBuild = $this->entityTypeManager()->getViewBuilder('media')->view($media, 'default');
        $icon = (string) $this->renderer->render($iconBuild);
      }

      $items[] = [
        'icon' => $icon,
        'title' => (string) $item->get('field_icon_title')->value,
        'text' => (string) $item->get('field_icon_text')->value,
      ];
    }
    return $items;
  }

}
