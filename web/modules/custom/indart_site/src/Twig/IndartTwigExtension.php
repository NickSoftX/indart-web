<?php

declare(strict_types=1);

namespace Drupal\indart_site\Twig;

use Drupal\Core\Entity\FieldableEntityInterface;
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
use Drupal\indart_site\Service\RemainingPagesViewModelBuilder;
use Drupal\indart_site\Service\ThemeContentBuilder;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig helpers for paragraph templates to map fields without a god preprocess.
 */
final class IndartTwigExtension extends AbstractExtension {

  /**
   * Constructs an IndartTwigExtension object.
   */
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
    private readonly RemainingPagesViewModelBuilder $remainingPagesViewModelBuilder,
  ) {}

  /**
   * Marks one word for the green title style, using the existing star syntax.
   */
  public function markHighlight(string $text, ?string $word): string {
    $word = trim((string) $word);
    if ($word === '' || $text === '' || str_contains($text, '<em>') || str_contains($text, '*' . $word . '*') || !str_contains($text, $word)) {
      return $text;
    }
    return implode('*' . $word . '*', explode($word, $text, 2));
  }

  /**
   * Wraps one word in em inside a rich title that does not already have one.
   */
  public function markHighlightHtml(string $html, ?string $word): string {
    $word = trim((string) $word);
    if ($word === '' || $html === '' || str_contains($html, '<em>') || !str_contains($html, $word)) {
      return $html;
    }
    return implode('<em>' . htmlspecialchars($word, ENT_QUOTES) . '</em>', explode($word, $html, 2));
  }

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('indart_langcode', $this->langcode(...)),
      new TwigFunction('indart_mark', $this->markHighlight(...)),
      new TwigFunction('indart_mark_html', $this->markHighlightHtml(...), ['is_safe' => ['html']]),
      new TwigFunction('indart_is_front_url', $this->pageContextResolver->isFrontUrl(...)),
      new TwigFunction('indart_lines', $this->lines(...)),
      new TwigFunction('indart_icon', $this->icon(...)),
      new TwigFunction('indart_media', $this->media(...)),
      new TwigFunction('indart_plain_img', $this->plainImg(...)),
      new TwigFunction('indart_hero_poster', $this->heroPoster(...)),
      new TwigFunction('indart_product_hero', $this->productHero(...)),
      new TwigFunction('indart_hero_video_sources', $this->heroVideoSources(...)),
      new TwigFunction('indart_front_title', $this->frontTitle(...)),
      new TwigFunction('indart_image_card', $this->imageCard(...)),
      new TwigFunction('indart_views_block', $this->viewsBlock(...)),
      new TwigFunction('indart_component_view', $this->componentView(...)),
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
      new TwigFunction('indart_portfolio_url', $this->portfolioUrl(...)),
      new TwigFunction('indart_contact_help', $this->contactHelp(...)),
      new TwigFunction('indart_contact_lines', $this->contactLines(...)),
      new TwigFunction('indart_messengers', $this->messengers(...)),
      new TwigFunction('indart_showroom_hours', $this->showroomHours(...)),
      new TwigFunction('indart_faq_accordion', $this->faqAccordion(...)),
      new TwigFunction('indart_space_types', $this->spaceTypes(...)),
      new TwigFunction('indart_legal_rows', $this->legalRows(...)),
    ];
  }

  /**
   * Lines of a title, split on newlines, without the space nl2br inserts.
   *
   * @return list<string>
   *   Trimmed lines. Empty input returns an empty list.
   */
  public function lines(?string $text): array {
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    if (trim($text) === '') {
      return [];
    }
    return array_values(array_map(static fn (string $line): string => trim($line), explode("\n", $text)));
  }

  /**
   * Current content language code.
   *
   * @return string
   *   Language code.
   */
  public function langcode(): string {
    return $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
  }

  /**
   * Render an icon media entity for Twig.
   *
   * @param object|null $media
   *   Icon media entity.
   *
   * @return array
   *   Icon markup payload.
   */
  public function icon(?object $media): array {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderIconMarkup($media, $this->langcode());
  }

  /**
   * Render media markup for a named image preset.
   *
   * @param object|null $media
   *   Media entity.
   * @param string $preset
   *   Responsive image preset machine name.
   * @param array $options
   *   Render options (sizes, loading, alt).
   *
   * @return mixed
   *   Media markup payload.
   */
  public function media(?object $media, string $preset = '', array $options = []): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderMediaMarkup($media, $this->langcode(), $preset !== '' ? $preset : NULL, $options);
  }

  /**
   * Render a single img tag from media, without a picture wrapper.
   *
   * @param object|null $media
   *   Media entity.
   * @param array $options
   *   Render options (alt, loading, fetchpriority).
   *
   * @return mixed
   *   Img markup payload.
   */
  public function plainImg(?object $media, array $options = []): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderPlainImageMarkup($media, $this->langcode(), $options);
  }

  /**
   * Render a hero poster image.
   *
   * @param object|null $media
   *   Poster media entity.
   *
   * @return mixed
   *   Poster markup payload.
   */
  public function heroPoster(?object $media, string $pictureClass = ""): mixed {
    if (!$media) {
      return [];
    }
    $class = $pictureClass !== "" ? $pictureClass : "hero__poster indart-media--hero-poster";
    $belowFold = str_contains($class, "ds-film__poster");
    return $this->mediaRenderBuilder->renderHeroPosterMarkup($media, $this->langcode(), $class, $belowFold ? [
      "loading" => "lazy",
      "fetchpriority" => "",
    ] : []);
  }

  /**
   * Render a product hero image.
   *
   * @param object|null $media
   *   Hero media entity.
   *
   * @return mixed
   *   Hero markup payload.
   */
  public function productHero(?object $media): mixed {
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderProductHeroMarkup($media, $this->langcode());
  }

  /**
   * Desktop/tablet/mobile hero video source URLs.
   *
   * @param object|null $paragraph
   *   Hero paragraph.
   *
   * @return array
   *   Source URLs keyed by breakpoint.
   */
  public function heroVideoSources(?object $paragraph): array {
    if (!$paragraph) {
      return ['desktop' => '', 'tablet' => '', 'mobile' => ''];
    }
    return $this->themeContentBuilder->heroVideoSources($paragraph);
  }

  /**
   * Front-page H1 title, empty on other routes.
   *
   * @return string
   *   Page title.
   */
  public function frontTitle(): string {
    return $this->pathMatcher->isFrontPage() ? $this->pageContextResolver->frontPageTitle($this->langcode()) : '';
  }

  /**
   * Map an image_card paragraph.
   *
   * @param object|null $paragraph
   *   Image card paragraph.
   *
   * @return array
   *   Card payload.
   */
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

  /**
   * Embed the View chosen on the paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface|null $paragraph
   *   Views-block paragraph.
   *
   * @return mixed
   *   Renderable View.
   */
  public function viewsBlock(?ParagraphInterface $paragraph): mixed {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField('field_view_machine_name')) {
      return [];
    }
    $viewId = trim((string) ($paragraph->get('field_view_machine_name')->value ?? ''));
    $displayId = trim((string) ($paragraph->get('field_view_display_id')->value ?? ''));
    if ($viewId !== '' && $displayId !== '') {
      $args = [];
      if ($paragraph->hasField('field_view_argument') && !$paragraph->get('field_view_argument')->isEmpty()) {
        $args[] = (string) $paragraph->get('field_view_argument')->target_id;
      }
      return $this->themeContentBuilder->buildViewRenderable($viewId, $displayId, $args);
    }
    return [];
  }

  /**
   * Render the View that belongs to a list component.
   *
   * The view and display are chosen from the paragraph type. The editor
   * never types a machine name.
   */
  public function componentView(ParagraphInterface $paragraph): mixed {
    return match ($paragraph->bundle()) {
      'category_cards' => $this->themeContentBuilder->buildViewRenderable('category_cards', 'block_home', [], 0, [
        'variant:' . $this->cardsVariant($paragraph),
      ]),
      'portfolio_grid' => $this->themeContentBuilder->buildViewRenderable('projects', 'block_portfolio', [], $this->itemCount($paragraph), [
        'filters:' . ((!$paragraph->hasField('field_show_filters') || (int) $paragraph->get('field_show_filters')->value === 1) ? '1' : '0'),
      ]),
      'project_mosaic' => $this->themeContentBuilder->buildViewRenderable('projects', 'block_mosaic', [
        $paragraph->hasField('field_space') && !$paragraph->get('field_space')->isEmpty()
          ? (string) $paragraph->get('field_space')->target_id
          : 'all',
      ], $this->itemCount($paragraph)),
      'faq_list' => $this->themeContentBuilder->buildViewRenderable('faq', 'block_by_group', [
        $paragraph->hasField('field_faq_category') && !$paragraph->get('field_faq_category')->isEmpty()
          ? (string) $paragraph->get('field_faq_category')->target_id
          : 'all',
      ], 0, [
        'first:' . ((!$paragraph->hasField('field_first_open') || (int) $paragraph->get('field_first_open')->value === 1) ? '1' : '0'),
      ]),
      'showroom_list' => $this->themeContentBuilder->buildViewRenderable('showrooms', 'block_shops'),
      default => [],
    };
  }

  /**
   * Catalog variant when the style option selects the large cards.
   */
  private function cardsVariant(ParagraphInterface $paragraph): string {
    $settings = $paragraph->getAllBehaviorSettings();
    return (string) ($settings['style_options']['cards_variant']['css_class'] ?? '0') === '1' ? 'catalog' : 'home';
  }

  /**
   * Optional item limit. Empty means the view's own pager.
   */
  private function itemCount(ParagraphInterface $paragraph): int {
    if (!$paragraph->hasField('field_item_count') || $paragraph->get('field_item_count')->isEmpty()) {
      return 0;
    }
    return max(0, (int) $paragraph->get('field_item_count')->value);
  }

  /**
   * Single video URL and poster.
   *
   * @param object|null $paragraph
   *   Video paragraph.
   *
   * @return array
   *   Video payload.
   */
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

  /**
   * Video grid items.
   *
   * @param object|null $paragraph
   *   Video-grid paragraph.
   *
   * @return array
   *   Grid items.
   */
  public function videoGrid(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildVideoGridItems($paragraph);
  }

  /**
   * Accordion gallery items.
   *
   * @param object|null $paragraph
   *   Accordion-gallery paragraph.
   *
   * @return array
   *   Gallery items.
   */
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

  /**
   * Accordion step items.
   *
   * @param object|null $paragraph
   *   Accordion-steps paragraph.
   *
   * @return array
   *   Step items.
   */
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

  /**
   * Image grid payload including lightbox group and mobile limit.
   *
   * @param object|null $paragraph
   *   Image-grid paragraph.
   *
   * @return array
   *   Grid payload.
   */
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

  /**
   * Logo-grid items.
   *
   * @param object|null $paragraph
   *   Logo-grid paragraph.
   *
   * @return array
   *   Logo items.
   */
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

  /**
   * CTA button list.
   *
   * @param object|null $paragraph
   *   CTA-buttons paragraph.
   *
   * @return array
   *   Button payloads.
   */
  public function ctaButtons(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->customFurnitureViewModelBuilder->buildCtaButtons($paragraph, $this->langcode());
  }

  /**
   * FAQ tabs payload.
   *
   * @param object|null $paragraph
   *   FAQ-tabs paragraph.
   *
   * @return array
   *   Tab payloads.
   */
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
   * Final CTA banner, including consultation dialog copy and form.
   *
   * @param object|null $paragraph
   *   CTA-banner paragraph.
   *
   * @return array<string, mixed>
   *   Banner payload.
   */
  public function ctaBanner(?object $paragraph): array {
    $langcode = $this->langcode();
    $empty = [
      'url' => '',
      'label' => '',
      'offer_label' => '',
      'action' => '',
      'contact_url' => $this->pageContextResolver->contactUrl($langcode),
      'dialog_title' => '',
      'dialog_intro' => '',
      'close_label' => '',
      'form' => [],
    ];
    if (!$paragraph instanceof FieldableEntityInterface || !$paragraph->hasField('field_link')) {
      return $empty;
    }
    $link = $paragraph->get('field_link')->first();
    $normalizedUrl = $this->pageContextResolver->linkItemUrl($link);
    $node = $this->contextNode($paragraph);
    return [
      'url' => $normalizedUrl,
      'label' => trim((string) ($link?->title ?? '')) ?: (string) $this->stringTranslation->translate('Contactați-ne', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'offer_label' => (string) $this->stringTranslation->translate('Cere o ofertă', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'action' => $this->pageContextResolver->actionMode($paragraph, $normalizedUrl),
      'contact_url' => $this->pageContextResolver->contactUrl($langcode),
      'dialog_title' => (string) $this->stringTranslation->translate('Solicită o consultanță', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'dialog_intro' => (string) $this->stringTranslation->translate('Lăsați datele și un manager INDART vă sună pentru a discuta proiectul.', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'close_label' => (string) $this->stringTranslation->translate('Închide', [], [
        'context' => 'indart',
        'langcode' => $langcode,
      ]),
      'form' => $node ? $this->leadWebformViewBuilder->buildConsultationWebform($node, $langcode) : [],
    ];
  }

  /**
   * Custom-furniture lead webform render array.
   *
   * @param object|null $paragraph
   *   Webform paragraph.
   *
   * @return mixed
   *   Webform render array.
   */
  public function customFurnitureWebform(?object $paragraph): mixed {
    if (!$paragraph) {
      return [];
    }
    return $this->leadWebformViewBuilder->buildCustomFurnitureWebform($paragraph, $this->langcode(), $this->contextNode($paragraph));
  }

  /**
   * Contact-page lead webform render array.
   *
   * @param object|null $paragraph
   *   Webform paragraph.
   *
   * @return mixed
   *   Webform render array.
   */
  public function contactWebform(?object $paragraph): mixed {
    if (!$paragraph) {
      return [];
    }
    return $this->leadWebformViewBuilder->buildContactWebform($paragraph, $this->langcode(), $this->contextNode($paragraph));
  }

  /**
   * Store location paragraph payload.
   *
   * @param object|null $paragraph
   *   Store-location paragraph.
   *
   * @return array<string, mixed>
   *   Location payload.
   */
  public function storeLocation(?object $paragraph): array {
    if (!$paragraph) {
      return [];
    }
    return $this->contactParagraphViewModelBuilder->build($paragraph, $this->langcode());
  }

  /**
   * Localized contact page URL.
   *
   * @return string
   *   Contact URL.
   */
  public function contactUrl(): string {
    return $this->pageContextResolver->contactUrl($this->langcode());
  }

  /**
   * Localized portfolio page URL.
   *
   * @return string
   *   Portfolio URL.
   */
  public function portfolioUrl(): string {
    return $this->pageContextResolver->portfolioUrl($this->langcode());
  }

  /**
   * Contact-help block payload for info pages.
   *
   * @param object|null $paragraph
   *   The contact_help paragraph.
   *
   * @return array<string, mixed>
   *   Title, body, phones, messengers, and showrooms.
   */
  public function contactHelp(?object $paragraph): array {
    return $this->remainingPagesViewModelBuilder->contactHelp($paragraph, $this->langcode());
  }

  /**
   * Phones and email from the existing footer contacts block.
   *
   * @return array{phones: array<int, array{label: string, href: string}>, email: string}
   *   Contact lines.
   */
  public function contactLines(): array {
    return $this->remainingPagesViewModelBuilder->contactLines($this->langcode());
  }

  /**
   * WhatsApp, Telegram and Viber from site settings.
   *
   * @return array<int, array{key: string, label: string, url: string}>
   *   Configured messenger links.
   */
  public function messengers(): array {
    return $this->remainingPagesViewModelBuilder->messengers($this->langcode());
  }

  /**
   * Showroom opening hours from field_hours.
   *
   * @return list<string>
   *   Display lines.
   */
  public function showroomHours(object $node): array {
    return $this->contactParagraphViewModelBuilder->showroomHourLines($node, $this->langcode());
  }

  /**
   * FAQ accordion items from a faq_accordion paragraph.
   *
   * @param object|null $paragraph
   *   The faq_accordion paragraph.
   *
   * @return array<int, array{title: string, text: mixed, id: string}>
   *   Accordion items.
   */
  public function faqAccordion(?object $paragraph): array {
    return $this->remainingPagesViewModelBuilder->faqAccordion($paragraph, $this->langcode());
  }

  /**
   * Space-type terms for the portfolio filters, ordered by weight.
   *
   * @return array{total: int, items: list<array{id: int, label: string, count: int}>}
   *   Terms and counts.
   */
  public function spaceTypes(): array {
    return $this->themeContentBuilder->spaceTypes($this->langcode());
  }

  /**
   * Legal rows from indart_site.settings, in the active language.
   *
   * @return list<array{label: string, value: string}>
   *   Label and value pairs.
   */
  public function legalRows(): array {
    return $this->themeContentBuilder->legalRows($this->langcode());
  }

  /**
   * Parent node of a paragraph, or the node from the current route.
   *
   * @param object|null $paragraph
   *   Paragraph entity.
   *
   * @return \Drupal\node\NodeInterface|null
   *   Context node, if any.
   */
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
