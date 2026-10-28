<?php

declare(strict_types=1);

namespace Drupal\indart_site\Twig;

use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\indart_site\Service\ContactParagraphViewModelBuilder;
use Drupal\indart_site\Service\CustomFurnitureViewModelBuilder;
use Drupal\indart_site\Service\LeadWebformViewBuilder;
use Drupal\indart_site\Service\MediaRenderBuilder;
use Drupal\indart_site\Service\PageContextResolver;
use Drupal\indart_site\Service\ThemeContentBuilder;
use Drupal\node\NodeInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig helpers for paragraph templates to map fields without a god preprocess.
 */
final class IndartTwigExtension extends AbstractExtension {

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly RouteMatchInterface $routeMatch,
    private readonly TranslationInterface $stringTranslation,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly ThemeContentBuilder $themeContentBuilder,
    private readonly PageContextResolver $pageContextResolver,
    private readonly CustomFurnitureViewModelBuilder $customFurnitureViewModelBuilder,
    private readonly LeadWebformViewBuilder $leadWebformViewBuilder,
    private readonly ContactParagraphViewModelBuilder $contactParagraphViewModelBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('indart_langcode', $this->langcode(...)),
      new TwigFunction('indart_icon', $this->icon(...)),
      new TwigFunction('indart_media', $this->media(...)),
      new TwigFunction('indart_hero_poster', $this->heroPoster(...)),
      new TwigFunction('indart_product_hero', $this->productHero(...)),
      new TwigFunction('indart_hero_video_sources', $this->heroVideoSources(...)),
      new TwigFunction('indart_front_title', $this->frontTitle(...)),
      new TwigFunction('indart_image_card', $this->imageCard(...)),
      new TwigFunction('indart_views_block', $this->viewsBlock(...)),
      new TwigFunction('indart_cf_breadcrumb', $this->customFurnitureBreadcrumb(...)),
      new TwigFunction('indart_video', $this->video(...)),
      new TwigFunction('indart_video_grid', $this->videoGrid(...)),
      new TwigFunction('indart_accordion_gallery', $this->accordionGallery(...)),
      new TwigFunction('indart_accordion_steps', $this->accordionSteps(...)),
      new TwigFunction('indart_image_grid', $this->imageGrid(...)),
      new TwigFunction('indart_logo_items', $this->logoItems(...)),
      new TwigFunction('indart_cta_buttons', $this->ctaButtons(...)),
      new TwigFunction('indart_faq_tabs', $this->faqTabs(...)),
      new TwigFunction('indart_cta_banner', $this->ctaBanner(...)),
      new TwigFunction('indart_cf_webform', $this->customFurnitureWebform(...)),
      new TwigFunction('indart_contact_webform', $this->contactWebform(...)),
      new TwigFunction('indart_store_location', $this->storeLocation(...)),
      new TwigFunction('indart_contact_url', $this->contactUrl(...)),
    ];
  }

  public function langcode(): string {
    return $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
  }

  public function icon(?object $media): array {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderIconMarkup($media, $this->langcode());
  }

  public function media(?object $media, string $preset = '', array $options = []): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderMediaMarkup($media, $this->langcode(), $preset !== '' ? $preset : NULL, $options);
  }

  public function heroPoster(?object $media): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderHeroPosterMarkup($media, $this->langcode());
  }

  public function productHero(?object $media): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderProductHeroMarkup($media, $this->langcode());
  }

  public function heroVideoSources(?object $paragraph): array {
    if (!$paragraph) {
      return ['desktop' => '', 'tablet' => '', 'mobile' => ''];
    }
    return $this->themeContentBuilder->heroVideoSources($paragraph);
  }

  public function frontTitle(): string {
    return $this->pathMatcher->isFrontPage() ? $this->pageContextResolver->frontPageTitle($this->langcode()) : '';
  }

  public function imageCard(?object $paragraph): array {
    if (!$paragraph) {
      return [
        'image' => [],
        'title' => '',
        'subtitle' => '',
        'cta_label' => '',
        'cta_url' => '',
      ];
    }
    return $this->themeContentBuilder->mapImageCardParagraph($paragraph, $this->langcode());
  }

  public function viewsBlock(?object $paragraph): mixed {
    if (!$paragraph || !method_exists($paragraph, 'hasField')) {
      return [];
    }
    $viewId = trim((string) ($paragraph->get('field_view_machine_name')->value ?? ''));
    $displayId = trim((string) ($paragraph->get('field_view_display_id')->value ?? ''));
    if ($viewId === 'category_cards' && $displayId === 'block_home') {
      return $this->themeContentBuilder->buildHomeCategoryCards($this->langcode());
    }
    if ($viewId !== '' && $displayId !== '') {
      return $this->themeContentBuilder->buildViewRenderable($viewId, $displayId);
    }
    return [];
  }

  public function customFurnitureBreadcrumb(?object $paragraph): array {
    $node = $this->contextNode($paragraph);
    if (!$node) {
      return [];
    }
    return $this->pageContextResolver->buildCustomFurnitureBreadcrumb($node, $this->langcode());
  }

  public function video(?object $paragraph): array {
    if (!$paragraph) {
      return ['url' => '', 'poster' => ''];
    }
    $payload = $this->customFurnitureViewModelBuilder->buildVideoPayload($paragraph);
    return [
      'url' => (string) ($payload['url'] ?? ''),
      'poster' => (string) ($payload['poster'] ?? ''),
    ];
  }

  public function videoGrid(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildVideoGridItems($paragraph);
  }

  public function accordionGallery(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildAccordionGalleryItems(
      $paragraph,
      $this->langcode(),
      fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options),
      fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName),
    );
  }

  public function accordionSteps(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildAccordionStepItems(
      $paragraph,
      $this->langcode(),
      fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName),
    );
  }

  public function imageGrid(?object $paragraph): array {
    if (!$paragraph) {
      return [
        'group' => '',
        'mobile_limit' => 0,
        'images' => [],
        'more_label' => '',
        'aria' => '',
      ];
    }
    $langcode = $this->langcode();
    $group = trim((string) ($paragraph->get('field_lightbox_group')->value ?? ''));
    return [
      'group' => $group !== '' ? $group : 'grid-' . $paragraph->id(),
      'mobile_limit' => max(0, (int) ($paragraph->get('field_mobile_limit')->value ?? 0)),
      'images' => $this->customFurnitureViewModelBuilder->buildImageGridItems(
        $paragraph,
        $langcode,
        fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options),
      ),
      'more_label' => (string) $this->stringTranslation->translate('Vezi toate imaginile', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'aria' => $paragraph->hasField('field_title')
        ? trim((string) ($paragraph->get('field_title')->value ?? ''))
        : '',
    ];
  }

  public function logoItems(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildLogoItems(
      $paragraph,
      $this->langcode(),
      fn(object $media, string $language, string $preset, array $options): mixed => $this->mediaRenderBuilder->renderMediaMarkup($media, $language, $preset, $options),
    );
  }

  public function ctaButtons(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildCtaButtons($paragraph, $this->langcode());
  }

  public function faqTabs(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildFaqTabsPayload(
      $paragraph,
      $this->langcode(),
      fn(object $entity, string $fieldName): array => $this->themeContentBuilder->entityTextMarkup($entity, $fieldName),
    );
  }

  /**
   * @return array<string, mixed>
   */
  public function ctaBanner(?object $paragraph): array {
    $langcode = $this->langcode();
    $empty = [
      'url' => '',
      'label' => '',
      'action' => '',
      'contact_url' => $this->pageContextResolver->contactUrl($langcode),
      'dialog_title' => '',
      'dialog_intro' => '',
      'close_label' => '',
      'form' => [],
    ];
    if (!$paragraph || !method_exists($paragraph, 'hasField') || !$paragraph->hasField('field_link')) {
      return $empty;
    }
    $link = $paragraph->get('field_link')->first();
    $rawUrl = $link ? $link->getUrl()->toString() : '';
    $normalizedUrl = $this->pageContextResolver->normalizeAnchorUrl($rawUrl);
    $node = $this->contextNode($paragraph);
    return [
      'url' => $normalizedUrl,
      'label' => trim((string) ($link?->title ?? '')) ?: (string) $this->stringTranslation->translate($langcode === 'ru' ? 'Свяжитесь с нами' : 'Contactați-ne', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'action' => $this->pageContextResolver->actionMode($paragraph, $normalizedUrl),
      'contact_url' => $this->pageContextResolver->contactUrl($langcode),
      'dialog_title' => (string) $this->stringTranslation->translate($langcode === 'ru' ? 'Запросить консультацию' : 'Solicită o consultanță', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'dialog_intro' => (string) $this->stringTranslation->translate($langcode === 'ru' ? 'Оставьте контактные данные, и менеджер INDART свяжется с вами для обсуждения проекта.' : 'Lăsați datele și un manager INDART vă sună pentru a discuta proiectul.', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'close_label' => (string) $this->stringTranslation->translate($langcode === 'ru' ? 'Закрыть' : 'Închide', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'form' => $node ? $this->leadWebformViewBuilder->buildConsultationWebform($node, $langcode) : [],
    ];
  }

  public function customFurnitureWebform(?object $paragraph): mixed {
    if (!$paragraph) {
      return [];
    }
    return $this->leadWebformViewBuilder->buildCustomFurnitureWebform($paragraph, $this->langcode(), $this->contextNode($paragraph));
  }

  public function contactWebform(?object $paragraph): mixed {
    if (!$paragraph) {
      return [];
    }
    return $this->leadWebformViewBuilder->buildContactWebform($paragraph, $this->langcode(), $this->contextNode($paragraph));
  }

  /**
   * @return array<string, mixed>
   */
  public function storeLocation(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->contactParagraphViewModelBuilder->build($paragraph, $this->langcode());
  }

  public function contactUrl(): string {
    return $this->pageContextResolver->contactUrl($this->langcode());
  }

  private function contextNode(?object $paragraph): ?NodeInterface {
    if ($paragraph && method_exists($paragraph, 'getParentEntity')) {
      $parent = $paragraph->getParentEntity();
      if ($parent instanceof NodeInterface) {
        return $parent;
      }
    }
    $routeNode = $this->routeMatch->getParameter('node');
    return $routeNode instanceof NodeInterface ? $routeNode : NULL;
  }

}
