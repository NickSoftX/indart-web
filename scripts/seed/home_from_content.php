<?php

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContent;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\responsive_image\Entity\ResponsiveImageStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * Seed homepage structures from capture/pages/home/content.json.
 */
final class IndartHomeFromContentSeeder {

  private const CONTENT_PATH = DRUPAL_ROOT . '/../capture/pages/home/content.json';
  private const MEDIA_INDEX_PATH = DRUPAL_ROOT . '/../capture/media.json';
  private const RU_TRANSLATIONS_PATH = DRUPAL_ROOT . '/../capture/translations/home.ru.yml';
  private const HERO_MEDIA_ROOT = DRUPAL_ROOT . '/../capture/media/hero';
  private const VISIBLE_STATES = ['visible', 'reveal-on-scroll', 'hover-only'];
  private const RESPONSIVE_BREAKPOINT_ID = 'responsive_image.viewport_sizing';
  private const RESPONSIVE_BREAKPOINT_GROUP = 'responsive_image';

  private array $content = [];
  private array $mediaIndex = [];
  private array $categoryLabelMap = [];
  private array $nodeAliasUriMap = [];
  private array $ruTranslations = [];

  public function run(): void {
    if (!is_file(self::CONTENT_PATH)) {
      print "home_from_content: content.json missing, skipping.\n";
      return;
    }

    $raw = json_decode((string) file_get_contents(self::CONTENT_PATH), TRUE);
    if (!is_array($raw)) {
      print "home_from_content: invalid content.json, skipping.\n";
      return;
    }

    $this->content = $raw;
    $this->mediaIndex = $this->loadMediaIndex();
    $this->seedHeroMediaAssets();
    $this->seedCategoryCards();

    $this->seedMainMenu();
    $this->seedFooterMenus();
    $this->seedSiteSettings();
    $this->seedHeroSliderBlock();
    $this->seedUspBlock();
    $this->seedPromoBlocks();
    $this->seedCatalogHeadingBlock();
    $this->seedWhyUsBlock();
    $this->ruTranslations = $this->loadRuTranslations();
    if ($this->ruTranslations !== []) {
      $this->applyRuTranslations();
    }
  }

  private function seedMainMenu(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
    $existing = $storage->loadByProperties(['menu_name' => 'main']);
    foreach ($existing as $entity) {
      $entity->delete();
    }

    $items = [];
    $headerLinks = $this->content['header']['menuItems'] ?? [];
    foreach ($headerLinks as $link) {
      if (!is_array($link)) {
        continue;
      }
      $label = trim((string) ($link['label'] ?? ''));
      if ($label === '') {
        continue;
      }
      $items[] = [
        'title' => $label,
        'ru_title' => $this->translateMenuLabelToRu($label),
        'uri' => $this->mapHrefToUri((string) ($link['href'] ?? ''), $label),
      ];
    }
    if ($items === []) {
      return;
    }

    $parents = [];
    foreach ($items as $weight => $item) {
      $entity = MenuLinkContent::create([
        'title' => $item['title'],
        'menu_name' => 'main',
        'link' => ['uri' => $item['uri'] ?? 'internal:/'],
        'weight' => $weight,
        'langcode' => 'ro',
        'enabled' => 1,
      ]);
      $entity->save();
      $parents[mb_strtolower($item['title'])] = $entity;

      $ruTitle = trim((string) ($item['ru_title'] ?? $item['title']));
      $ru = $entity->addTranslation('ru', [
        'title' => $ruTitle,
        'menu_name' => 'main',
        'link' => ['uri' => $item['uri'] ?? 'internal:/'],
        'enabled' => 1,
      ]);
      $ru->save();
    }

    $catalogParent = $parents['catalog'] ?? NULL;
    if (!$catalogParent) {
      return;
    }
    $catalogParentPlugin = 'menu_link_content:' . $catalogParent->uuid();
    $categories = $this->loadHomeCategories();
    $categoryParents = [];
    $categoryKeysByTermId = [];
    foreach ($categories as $weight => $term) {
      $categoryTitle = $term->label();
      $categoryKeysByTermId[(int) $term->id()] = mb_strtolower(trim((string) $categoryTitle));
      $categoryUri = 'entity:taxonomy_term/' . $term->id();
      $link = MenuLinkContent::create([
        'title' => $categoryTitle,
        'menu_name' => 'main',
        'link' => ['uri' => $categoryUri],
        'weight' => $weight,
        'langcode' => 'ro',
        'enabled' => 1,
        'parent' => $catalogParentPlugin,
      ]);
      $link->save();
      $categoryParents[$term->id()] = $link;

      $ruLabel = $term->hasTranslation('ru') ? $term->getTranslation('ru')->label() : $categoryTitle;
      $ru = $link->addTranslation('ru', [
        'title' => $ruLabel,
        'menu_name' => 'main',
        'link' => ['uri' => $categoryUri],
        'enabled' => 1,
        'parent' => $catalogParentPlugin,
      ]);
      $ru->save();
    }

    $featuredProductsByCategory = [
      'dormitor' => ['Pat Z'],
      'mobilier tapițat' => ['Venezia'],
      'mobilier tapitat' => ['Venezia'],
    ];

    foreach ($categoryParents as $termId => $parentLink) {
      $categoryKey = $categoryKeysByTermId[(int) $termId] ?? '';
      $allowedProducts = $featuredProductsByCategory[$categoryKey] ?? [];
      if ($allowedProducts === []) {
        continue;
      }
      $products = $this->loadProductsByCategory((int) $termId);
      $products = array_values(array_filter($products, static fn($product): bool => in_array((string) $product->label(), $allowedProducts, TRUE)));
      if ($products === []) {
        continue;
      }
      $parentPlugin = 'menu_link_content:' . $parentLink->uuid();
      foreach ($products as $weight => $product) {
        $title = $product->label();
        $uri = 'entity:node/' . $product->id();
        $productLink = MenuLinkContent::create([
          'title' => $title,
          'menu_name' => 'main',
          'link' => ['uri' => $uri],
          'weight' => $weight,
          'langcode' => 'ro',
          'enabled' => 1,
          'parent' => $parentPlugin,
        ]);
        $productLink->save();

        $ruTitle = $product->hasTranslation('ru') ? $product->getTranslation('ru')->label() : $title;
        $ru = $productLink->addTranslation('ru', [
          'title' => $ruTitle,
          'menu_name' => 'main',
          'link' => ['uri' => $uri],
          'enabled' => 1,
          'parent' => $parentPlugin,
        ]);
        $ru->save();
      }
    }
  }

  private function seedFooterMenus(): void {
    $mobilaLaComandaUri = $this->resolveNodeUriByAlias('/mobila-la-comanda') ?? 'route:<nolink>';
    $bucatariaLaComandaUri = $this->resolveNodeUriByAlias('/bucataria-la-comanda') ?? 'route:<nolink>';
    $materialeUri = $this->resolveNodeUriByAlias('/materiale-pentru-tapiterie') ?? 'route:<nolink>';
    $despreNoiUri = $this->resolveNodeUriByAlias('/despre-noi') ?? 'route:<nolink>';
    $garantiaUri = $this->resolveNodeUriByAlias('/garantia') ?? 'route:<nolink>';
    $plataUri = $this->resolveNodeUriByAlias('/plata') ?? 'route:<nolink>';
    $livrareUri = $this->resolveNodeUriByAlias('/livrare') ?? 'route:<nolink>';
    $arhitectiUri = $this->resolveNodeUriByAlias('/arhitecti-designeri') ?? 'route:<nolink>';
    $b2bUri = $this->resolveNodeUriByAlias('/parteneriate-b2b') ?? 'route:<nolink>';
    $termeniUri = $this->resolveNodeUriByAlias('/termeni-si-conditii') ?? 'route:<nolink>';

    $menu1 = [
      ['title' => 'Mobilă tapițată', 'ru_title' => $this->resolveCategoryRuLabel('Mobilier tapițat') ?? 'Мягкая мебель', 'uri' => $this->resolveCategoryUriByLabel('mobilier tapițat') ?? 'internal:/catalog/mobilier-tapitat'],
      ['title' => 'Dormitor', 'ru_title' => $this->resolveCategoryRuLabel('Dormitor') ?? 'Спальня', 'uri' => $this->resolveCategoryUriByLabel('dormitor') ?? 'internal:/catalog/dormitor'],
      ['title' => 'Livingul', 'ru_title' => $this->resolveCategoryRuLabel('Mobilier living') ?? 'Гостиная', 'uri' => $this->resolveCategoryUriByLabel('mobilier living') ?? 'internal:/catalog/mobilier-living'],
      ['title' => 'Bucataria', 'ru_title' => $this->resolveCategoryRuLabel('Bucătării') ?? 'Кухни', 'uri' => $this->resolveCategoryUriByLabel('bucătării') ?? 'internal:/catalog/bucatarii'],
      ['title' => 'Mobilier comercial', 'ru_title' => $this->resolveCategoryRuLabel('Mobilier comercial') ?? 'Коммерческая мебель', 'uri' => $this->resolveCategoryUriByLabel('mobilier comercial') ?? 'internal:/catalog/mobilier-comercial'],
      ['title' => 'Dulapuri', 'ru_title' => $this->resolveCategoryRuLabel('Dulapuri') ?? 'Шкафы', 'uri' => $this->resolveCategoryUriByLabel('dulapuri') ?? 'internal:/catalog/dulapuri'],
    ];

    $menu2 = [
      ['title' => 'Mobilier la comandă', 'ru_title' => 'Мебель на заказ', 'uri' => $mobilaLaComandaUri],
      ['title' => 'Bucătărie la comandă', 'ru_title' => 'Кухня на заказ', 'uri' => $bucatariaLaComandaUri],
      ['title' => 'Proiectare mobilier', 'ru_title' => 'Проектирование мебели', 'uri' => 'route:<nolink>'],
      ['title' => 'Portofoliu', 'ru_title' => 'Портфолио', 'uri' => 'internal:/portofoliu'],
      ['title' => 'Materiale', 'ru_title' => 'Материалы', 'uri' => $materialeUri],
      ['title' => 'Calculează costul', 'ru_title' => 'Рассчитать стоимость', 'uri' => $mobilaLaComandaUri, 'options' => ['fragment' => 'calculeaza']],
    ];

    $menu3 = [
      ['title' => 'Despre noi', 'ru_title' => 'О нас', 'uri' => $despreNoiUri],
      ['title' => 'Blog', 'ru_title' => 'Блог', 'uri' => 'route:<nolink>'],
      ['title' => 'Garanție', 'ru_title' => 'Гарантия', 'uri' => $garantiaUri],
      ['title' => 'Plată', 'ru_title' => 'Оплата', 'uri' => $plataUri],
      ['title' => 'Livrare', 'ru_title' => 'Доставка', 'uri' => $livrareUri],
      ['title' => 'Montare', 'ru_title' => 'Монтаж', 'uri' => 'route:<nolink>'],
      ['title' => 'Arhitecți & Designeri', 'ru_title' => 'Архитекторы и дизайнеры', 'uri' => $arhitectiUri],
      ['title' => 'B2B', 'ru_title' => 'B2B', 'uri' => $b2bUri],
      ['title' => 'Termeni și Condiții', 'ru_title' => 'Условия и положения', 'uri' => $termeniUri],
      ['title' => 'Sitemap', 'ru_title' => 'Карта сайта', 'uri' => 'route:<nolink>'],
      ['title' => 'Contacte', 'ru_title' => 'Контакты', 'uri' => 'internal:/contacte'],
    ];

    $this->replaceMenuLinks('indart_footer_1', $menu1);
    $this->replaceMenuLinks('indart_footer_2', $menu2);
    $this->replaceMenuLinks('indart_footer_3', $menu3);
    $this->updateMenuLabel('indart_footer_1', 'Catalog', 'Каталог');
    $this->updateMenuLabel('indart_footer_2', 'Servicii', 'Услуги');
    $this->updateMenuLabel('indart_footer_3', 'Compania', 'Компания');
  }

  private function seedSiteSettings(): void {
    $footerSection = $this->getSection(7);
    $footerTexts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($footerSection['texts'] ?? [])
    ));
    $contacts = array_values(array_filter($footerTexts, static fn(string $text): bool => $text !== '' && $text !== '​'));

    $phones = [];
    $emails = [];
    $address = '';
    $copyright = '';
    foreach ($contacts as $text) {
      if (preg_match('/^\d{2,3}(?:\s?\d{2,3}){2,3}$/u', $text) && count($phones) < 3) {
        $phones[] = $text;
      }
      if (str_contains($text, '@') && $emails === []) {
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $text, $m)) {
          $emails[] = $m[0];
        }
      }
      if ($address === '' && str_contains(mb_strtolower($text), 'chișinău') && !str_contains($text, '@')) {
        $address = $text;
      }
      if ($copyright === '' && str_starts_with($text, '©')) {
        $copyright = $text;
      }
    }

    $mapUrl = '';
    foreach (($footerSection['links'] ?? []) as $link) {
      if (!is_array($link)) {
        continue;
      }
      $label = trim((string) ($link['label'] ?? ''));
      if ($mapUrl === '' && stripos($label, 'chișinău') !== FALSE) {
        $mapUrl = trim((string) ($link['href'] ?? ''));
      }
    }

    $config = \Drupal::configFactory()->getEditable('indart_site.settings');
    if ($phones !== []) {
      $config->set('phones', $phones);
    }
    if ($emails !== []) {
      $config->set('emails', $emails);
    }
    if ($address !== '') {
      $config->set('main_address', $address);
    }
    if ($mapUrl !== '') {
      $config->set('map_url', $mapUrl);
    }
    if ($copyright !== '') {
      $normalizedCopyright = preg_replace('/\s+/u', ' ', trim($copyright));
      if ($normalizedCopyright === '© 2004–2026 INDART . ALL RIGHTS RESERVED.') {
        $copyright = '© 2004–2026  INDART .  ALL RIGHTS RESERVED.';
      }
      $config->set('copyright', $copyright);
    }
    $config->set('social', $this->demoSocialLinks());
    $config->set('messenger', $this->extractMessengerLinks());
    $config->set('show_language_switcher', FALSE);
    $config->save();
  }

  private function seedHeroSliderBlock(): void {
    $section = $this->getSection(1);
    $images = $this->allItems($section['images'] ?? []);
    $texts = array_values(array_filter(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->allItems($section['texts'] ?? [])
    ), static fn(string $text): bool => $text !== ''));
    $slideCtas = array_values(array_filter($texts, static fn(string $text): bool => mb_strlen($text) <= 24));
    $slideTitles = array_values(array_filter($texts, static fn(string $text): bool => mb_strlen($text) > 0 && mb_strtoupper($text) === $text));
    $slideDescriptions = array_values(array_filter($texts, static fn(string $text): bool => mb_strlen($text) > 30 && !in_array($text, $slideTitles, TRUE)));

    $slides = [
      [
        'title' => $slideTitles[0] ?? '',
        'text' => $slideDescriptions[0] ?? '',
        'link_label' => $slideCtas[0] ?? '',
      ],
      [
        'title' => $slideTitles[1] ?? '',
        'text' => $slideDescriptions[1] ?? ($slideDescriptions[0] ?? ''),
        'link_label' => $slideCtas[1] ?? ($slideCtas[0] ?? ''),
      ],
      [
        'title' => $slideTitles[2] ?? '',
        'text' => $slideDescriptions[2] ?? ($slideDescriptions[0] ?? ''),
        'link_label' => $slideCtas[2] ?? ($slideCtas[0] ?? ''),
      ],
    ];
    $block = $this->loadOrCreateBlock('hero_slider', 'Homepage hero slider');
    $paragraphs = [];
    for ($delta = 0; $delta < 3; $delta++) {
      $image = $images[$delta] ?? ($images[0] ?? NULL);
      $media = is_array($image) ? $this->mediaFromImageItem($image, "Homepage slide {$delta}") : NULL;
      $paragraph = Paragraph::create([
        'type' => 'slide',
        'langcode' => 'ro',
        'field_slide_title' => $slides[$delta]['title'] ?? '',
        'field_slide_text' => $slides[$delta]['text'] ?? '',
        'field_slide_theme' => 'dark',
        'field_slide_link' => [
          'uri' => 'internal:/',
          'title' => $slides[$delta]['link_label'] ?? '',
        ],
      ]);
      if ($media) {
        $paragraph->set('field_slide_image', ['target_id' => $media->id()]);
      }
      $paragraph->save();
      if (!$paragraph->hasTranslation('ru')) {
        $ru = $paragraph->addTranslation('ru', [
          'field_slide_title' => $slides[$delta]['title'] ?? '',
          'field_slide_text' => $slides[$delta]['text'] ?? '',
          'field_slide_theme' => 'dark',
          'field_slide_link' => [
            'uri' => 'internal:/',
            'title' => $slides[$delta]['link_label'] ?? '',
          ],
        ]);
        if ($media) {
          $ru->set('field_slide_image', ['target_id' => $media->id()]);
        }
        $ru->save();
      }
      $paragraphs[] = ['entity' => $paragraph];
    }
    $block->set('field_slides', $paragraphs);
    if ($block->hasField('field_video_url')) {
      // Keep this empty: hero video is served from local media variants.
      $block->set('field_video_url', []);
    }
    if ($block->hasField('field_needs_translation')) {
      $block->set('field_needs_translation', 1);
    }
    $block->save();
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('field_slides', $paragraphs);
    if ($ru->hasField('field_video_url')) {
      $ru->set('field_video_url', []);
    }
    if ($ru->hasField('field_needs_translation')) {
      $ru->set('field_needs_translation', 1);
    }
    $ru->save();
  }

  private function seedUspBlock(): void {
    $section = $this->getSection(2);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($section['texts'] ?? [])
    ));
    $icons = $this->allItems(($this->getSection(2)['images'] ?? []));
    $block = $this->loadOrCreateBlock('icon_grid', 'Homepage USP row');
    $items = [];
    foreach ($texts as $delta => $title) {
      $paragraph = Paragraph::create([
        'type' => 'icon_item',
        'langcode' => 'ro',
        'field_icon_title' => $title,
        'field_icon_text' => '',
      ]);
      if (!empty($icons[$delta])) {
        $media = $this->mediaFromImageItem($icons[$delta], "USP icon {$delta}");
        if ($media) {
          $paragraph->set('field_icon_media', ['target_id' => $media->id()]);
        }
      }
      $paragraph->save();
      if (!$paragraph->hasTranslation('ru')) {
        $ru = $paragraph->addTranslation('ru', [
          'field_icon_title' => $title,
          'field_icon_text' => '',
        ]);
        if (!empty($icons[$delta])) {
          $media = $this->mediaFromImageItem($icons[$delta], "USP icon {$delta}");
          if ($media) {
            $ru->set('field_icon_media', ['target_id' => $media->id()]);
          }
        }
        $ru->save();
      }
      $items[] = ['entity' => $paragraph];
    }
    $block->set('field_icon_variant', 'usp_row');
    $block->set('field_icon_heading', '');
    $block->set('field_icon_intro', '');
    $block->set('field_icon_items', $items);
    if ($block->hasField('field_needs_translation')) {
      $block->set('field_needs_translation', 1);
    }
    $block->save();
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('field_icon_variant', 'usp_row');
    $ru->set('field_icon_heading', '');
    $ru->set('field_icon_intro', '');
    $ru->set('field_icon_items', $items);
    if ($ru->hasField('field_needs_translation')) {
      $ru->set('field_needs_translation', 1);
    }
    $ru->save();
  }

  private function seedPromoBlocks(): void {
    $section = $this->getSection(3);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($section['texts'] ?? [])
    ));
    $images = $this->visibleItems($section['images'] ?? []);

    $promoKicker = $texts[1] ?? 'LA COMANDĂ';
    $left = [
      'title' => $texts[0] ?? '',
      'kicker' => $promoKicker,
      'subtitle' => $texts[2] ?? '',
      'image' => $images[0] ?? NULL,
      'uri' => $this->promoCardUri((string) ($texts[0] ?? '')),
    ];
    $rightSubtitle = $texts[4] ?? ($texts[5] ?? '');
    $right = [
      'title' => $texts[3] ?? '',
      'kicker' => $promoKicker,
      'subtitle' => $rightSubtitle,
      'image' => $images[1] ?? NULL,
      'uri' => $this->promoCardUri((string) ($texts[3] ?? '')),
    ];

    $this->upsertCtaBannerBlock('Homepage promo left', $left);
    $this->upsertCtaBannerBlock('Homepage promo right', $right);
  }

  private function seedCatalogHeadingBlock(): void {
    $section = $this->getSection(4);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($section['texts'] ?? [])
    ));
    $this->upsertCtaBannerBlock('Homepage catalog heading', [
      'title' => $texts[0] ?? '',
      'subtitle' => $texts[1] ?? '',
      'cta' => '',
      'image' => NULL,
    ]);
  }

  private function upsertCtaBannerBlock(string $info, array $data): void {
    $block = $this->loadOrCreateBlock('cta_banner', $info);
    $title = trim((string) ($data['title'] ?? ''));
    $kicker = trim((string) ($data['kicker'] ?? ''));
    $subtitle = trim((string) ($data['subtitle'] ?? ''));
    $cta = trim((string) ($data['cta'] ?? ''));
    $uri = trim((string) ($data['uri'] ?? ''));
    if ($uri === '' || $uri === 'internal:/') {
      $uri = $this->promoCardUri($title) ?: 'internal:/';
    }
    $linkValue = [
      'uri' => $uri,
      'title' => $title,
    ];
    $textValue = $subtitle;
    if ($kicker !== '') {
      $textValue = $kicker;
      if ($subtitle !== '') {
        $textValue .= '<br>' . $subtitle;
      }
    }
    elseif ($cta !== '') {
      $textValue = $subtitle !== '' ? ($subtitle . '<br>' . $cta) : $cta;
    }

    $block->set('field_link', $linkValue);
    $block->set('field_text', ['value' => $textValue, 'format' => 'basic_html']);
    if ($block->hasField('field_needs_translation')) {
      $block->set('field_needs_translation', 1);
    }

    $media = NULL;
    $image = $data['image'] ?? NULL;
    if (is_array($image)) {
      $media = $this->mediaFromImageItem($image, $title !== '' ? $title : $info);
      if ($media) {
        $block->set('field_image', ['target_id' => $media->id()]);
      }
    }
    elseif ($block->hasField('field_image')) {
      $block->set('field_image', []);
    }

    $block->save();
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('field_link', $linkValue);
    $ru->set('field_text', ['value' => $textValue, 'format' => 'basic_html']);
    if ($media) {
      $ru->set('field_image', ['target_id' => $media->id()]);
    }
    if ($ru->hasField('field_needs_translation')) {
      $ru->set('field_needs_translation', 1);
    }
    $ru->save();
  }

  private function seedWhyUsBlock(): void {
    $section = $this->getSection(6);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($section['texts'] ?? [])
    ));
    if ($texts === []) {
      return;
    }

    $heading = $texts[0] ?? '';
    $introLead = $texts[1] ?? '';
    $introTail = $texts[2] ?? '';
    $intro = $this->buildWhyUsIntroMarkup($introLead, $introTail);
    $tailOffset = $introTail !== '' ? 3 : 2;
    $tail = array_slice($texts, $tailOffset);

    $block = $this->loadOrCreateBlock('icon_grid', 'Homepage why us');
    $items = [];
    $icons = $this->allItems(($this->getSection(7)['images'] ?? []));
    $pairs = $this->buildWhyUsPairs($tail);
    foreach ($pairs as $iconIndex => [$title, $text]) {
      if ($title === '') {
        continue;
      }
      $paragraph = Paragraph::create([
        'type' => 'icon_item',
        'langcode' => 'ro',
        'field_icon_title' => $title,
        'field_icon_text' => $text,
      ]);
      if (!empty($icons[$iconIndex])) {
        $media = $this->mediaFromImageItem($icons[$iconIndex], "Why-us icon {$iconIndex}");
        if ($media) {
          $paragraph->set('field_icon_media', ['target_id' => $media->id()]);
        }
      }
      $paragraph->save();
      if (!$paragraph->hasTranslation('ru')) {
        $ruItem = $paragraph->addTranslation('ru', [
          'field_icon_title' => $title,
          'field_icon_text' => $text,
        ]);
        if (!empty($icons[$iconIndex])) {
          $media = $this->mediaFromImageItem($icons[$iconIndex], "Why-us icon {$iconIndex}");
          if ($media) {
            $ruItem->set('field_icon_media', ['target_id' => $media->id()]);
          }
        }
        $ruItem->save();
      }
      $items[] = ['entity' => $paragraph];
    }

    $block->set('field_icon_variant', 'why_us_grid');
    $block->set('field_icon_heading', $heading);
    $block->set('field_icon_intro', [
      'value' => $intro,
      'format' => 'basic_html',
    ]);
    $block->set('field_icon_items', $items);
    if ($block->hasField('field_needs_translation')) {
      $block->set('field_needs_translation', 1);
    }
    $block->save();
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('field_icon_variant', 'why_us_grid');
    $ru->set('field_icon_heading', $heading);
    $ru->set('field_icon_intro', [
      'value' => $intro,
      'format' => 'basic_html',
    ]);
    $ru->set('field_icon_items', $items);
    if ($ru->hasField('field_needs_translation')) {
      $ru->set('field_needs_translation', 1);
    }
    $ru->save();
  }

  private function buildWhyUsIntroMarkup(string $lead, string $tail): string {
    $first = trim($lead);
    $second = trim($tail);
    if ($first === '' && $second === '') {
      return '';
    }
    if ($second === '') {
      return '<p>' . Html::escape($first) . '</p>';
    }
    return '<p>' . Html::escape($first) . '<br>' . Html::escape($second) . '</p>';
  }

  /**
   * @return array<int, array{0: string, 1: string}>
   */
  private function buildWhyUsPairs(array $tail): array {
    if (count($tail) >= 11) {
      return [
        [(string) ($tail[0] ?? ''), (string) ($tail[1] ?? '')],
        [(string) ($tail[2] ?? ''), (string) ($tail[3] ?? '')],
        [(string) ($tail[4] ?? ''), (string) ($tail[5] ?? '')],
        [(string) ($tail[6] ?? ''), ''],
        [(string) ($tail[7] ?? ''), (string) ($tail[8] ?? '')],
        [(string) ($tail[9] ?? ''), (string) ($tail[10] ?? '')],
      ];
    }

    $pairs = [];
    for ($i = 0; $i < count($tail); $i += 2) {
      $pairs[] = [
        (string) ($tail[$i] ?? ''),
        (string) ($tail[$i + 1] ?? ''),
      ];
    }
    return $pairs;
  }

  private function seedCategoryCards(): void {
    $section = $this->getSection(5);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($section['texts'] ?? [])
    ));
    $images = $this->visibleItems($section['images'] ?? []);
    $pairs = [];
    for ($i = 0; $i < count($texts); $i += 2) {
      $pairs[] = [
        'title' => $texts[$i] ?? '',
        'subtitle' => $texts[$i + 1] ?? '',
      ];
    }

    $naturalCaseTitles = [
      'DORMITOR' => 'Dormitor',
      'MOBILIER TAPIȚAT' => 'Mobilier tapițat',
      'DULAPURI' => 'Dulapuri',
      'MOBILIER LIVING' => 'Mobilier living',
      'HOME OFFICE' => 'Home office',
      'MOBILIER COMERCIAL' => 'Mobilier comercial',
    ];

    $termIds = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->getQuery()
      ->condition('vid', 'category')
      ->condition('status', 1)
      ->condition('parent', 0)
      ->condition('field_show_on_home.value', 1)
      ->sort('weight', 'ASC')
      ->sort('tid', 'ASC')
      ->accessCheck(FALSE)
      ->execute();

    $terms = $termIds ? \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadMultiple($termIds) : [];
    $terms = array_values($terms);
    foreach ($terms as $delta => $term) {
      if (!$term) {
        continue;
      }
      $pair = $pairs[$delta] ?? ['title' => '', 'subtitle' => ''];
      $title = trim((string) ($pair['title'] ?? ''));
      if ($title !== '' && isset($naturalCaseTitles[$title])) {
        $title = $naturalCaseTitles[$title];
      }
      if ($pair['title'] !== '') {
        $term->setName($title);
      }
      if ($pair['subtitle'] !== '' && $term->hasField('field_card_subtitle')) {
        $term->set('field_card_subtitle', $pair['subtitle']);
      }
      if ($term->hasField('field_card_tagline')) {
        $term->set('field_card_tagline', '');
      }
      if (!empty($images[$delta])) {
        $media = $this->mediaFromImageItem($images[$delta], 'Category card');
        if ($media && $term->hasField('field_card_image')) {
          $term->set('field_card_image', ['target_id' => $media->id()]);
        }
      }
      if ($term->hasField('field_needs_translation')) {
        $term->set('field_needs_translation', 1);
      }
      $term->save();

      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      if ($pair['title'] !== '') {
        $ru->setName($title);
      }
      if ($pair['subtitle'] !== '' && $ru->hasField('field_card_subtitle')) {
        $ru->set('field_card_subtitle', $pair['subtitle']);
      }
      if ($ru->hasField('field_card_tagline')) {
        $ru->set('field_card_tagline', '');
      }
      if (!empty($images[$delta])) {
        $media = $this->mediaFromImageItem($images[$delta], 'Category card');
        if ($media && $ru->hasField('field_card_image')) {
          $ru->set('field_card_image', ['target_id' => $media->id()]);
        }
      }
      if ($ru->hasField('field_needs_translation')) {
        $ru->set('field_needs_translation', 1);
      }
      $ru->save();
    }
  }

  private function loadRuTranslations(): array {
    if (!is_file(self::RU_TRANSLATIONS_PATH)) {
      return [];
    }
    try {
      $parsed = Yaml::parseFile(self::RU_TRANSLATIONS_PATH);
      return is_array($parsed) ? $parsed : [];
    }
    catch (\Throwable) {
      return [];
    }
  }

  private function applyRuTranslations(): void {
    $this->applyRuCategoryTranslations();
    $this->applyRuMenuTranslations();
    $this->applyRuFooterMenuTitles();
    $this->applyRuFooterLinkTranslations();
    $this->applyRuHomepageBlockTranslations();
    $this->applyRuSiteSettings();
    $this->markHomepageEntitiesTranslationDone();
    Cache::invalidateTags(['rendered', 'locale']);
  }

  private function applyRuMenuTranslations(): void {
    $menuMap = is_array($this->ruTranslations['menu_main'] ?? NULL) ? $this->ruTranslations['menu_main'] : [];
    if ($menuMap === []) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
    $links = $storage->loadByProperties(['menu_name' => 'main', 'langcode' => 'ro']);
    foreach ($links as $link) {
      $title = trim((string) $link->label());
      if ($title === '') {
        continue;
      }
      $ruTitle = trim((string) ($menuMap[$title] ?? ''));
      if ($ruTitle === '') {
        $uri = (string) ($link->get('link')->first()?->uri ?? '');
        if (str_starts_with($uri, 'entity:taxonomy_term/')) {
          $termId = (int) str_replace('entity:taxonomy_term/', '', $uri);
          $term = $termId > 0 ? \Drupal::entityTypeManager()->getStorage('taxonomy_term')->load($termId) : NULL;
          $ruTitle = $term && $term->hasTranslation('ru') ? (string) $term->getTranslation('ru')->label() : '';
        }
      }
      if ($ruTitle === '') {
        continue;
      }
      $ru = $link->hasTranslation('ru') ? $link->getTranslation('ru') : $link->addTranslation('ru', []);
      $ru->set('title', $ruTitle);
      $ru->save();
    }
  }

  private function applyRuFooterMenuTitles(): void {
    $footerMap = is_array($this->ruTranslations['footer'] ?? NULL) ? $this->ruTranslations['footer'] : [];
    foreach (['indart_footer_1' => 'Catalog', 'indart_footer_2' => 'Servicii', 'indart_footer_3' => 'Compania'] as $menuName => $sourceLabel) {
      $translated = trim((string) ($footerMap[$sourceLabel]['title'] ?? ''));
      if ($translated !== '') {
        $this->updateMenuLabel($menuName, $sourceLabel, $translated);
      }
    }
  }

  private function applyRuFooterLinkTranslations(): void {
    $footer = is_array($this->ruTranslations['footer'] ?? NULL) ? $this->ruTranslations['footer'] : [];
    if ($footer === []) {
      return;
    }
    $menus = [
      'indart_footer_1' => 'Catalog',
      'indart_footer_2' => 'Servicii',
      'indart_footer_3' => 'Compania',
    ];
    $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
    foreach ($menus as $menuName => $key) {
      $labels = is_array($footer[$key] ?? NULL) ? $footer[$key] : [];
      if ($labels === []) {
        continue;
      }
      $links = $storage->loadByProperties(['menu_name' => $menuName, 'langcode' => 'ro']);
      foreach ($links as $link) {
        $roTitle = trim((string) $link->label());
        if ($roTitle === '' || !isset($labels[$roTitle])) {
          continue;
        }
        $ruTitle = trim((string) $labels[$roTitle]);
        if ($ruTitle === '') {
          continue;
        }
        $ru = $link->hasTranslation('ru') ? $link->getTranslation('ru') : $link->addTranslation('ru', []);
        $ru->set('title', $ruTitle);
        $ru->save();
      }
    }
  }

  private function applyRuHomepageBlockTranslations(): void {
    $this->applyRuUspTranslations();
    $this->applyRuPromoTranslations();
    $this->applyRuCatalogHeadingTranslation();
    $this->applyRuWhyUsTranslations();
    $this->applyRuHeroHiddenCopy();
  }

  private function applyRuUspTranslations(): void {
    $uspItems = is_array($this->ruTranslations['usp'] ?? NULL) ? $this->ruTranslations['usp'] : [];
    if ($uspItems === []) {
      return;
    }
    $block = $this->loadOrCreateBlock('icon_grid', 'Homepage USP row');
    $items = $block->get('field_icon_items')->referencedEntities();
    foreach ($items as $index => $item) {
      $ruTitle = trim((string) ($uspItems[$index] ?? ''));
      if ($ruTitle === '') {
        continue;
      }
      $ru = $item->hasTranslation('ru') ? $item->getTranslation('ru') : $item->addTranslation('ru', []);
      $ru->set('field_icon_title', $ruTitle);
      $ru->set('field_icon_text', '');
      $ru->save();
    }
    $ruBlock = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ruBlock->set('field_icon_heading', '');
    $ruBlock->set('field_icon_intro', '');
    $ruBlock->save();
  }

  private function applyRuPromoTranslations(): void {
    $promo = is_array($this->ruTranslations['promo'] ?? NULL) ? $this->ruTranslations['promo'] : [];
    if ($promo === []) {
      return;
    }
    $definitions = [
      ['info' => 'Homepage promo left', 'index' => 0],
      ['info' => 'Homepage promo right', 'index' => 1],
    ];
    foreach ($definitions as $definition) {
      $index = (int) $definition['index'];
      $translation = is_array($promo[$index] ?? NULL) ? $promo[$index] : [];
      if ($translation === []) {
        continue;
      }
      $block = $this->loadOrCreateBlock('cta_banner', (string) $definition['info']);
      $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
      $title = trim((string) ($translation['title'] ?? ''));
      $kicker = trim((string) ($translation['kicker'] ?? ''));
      $subtitle = trim((string) ($translation['subtitle'] ?? ''));
      if ($title !== '') {
        $link = $ru->get('field_link')->first();
        $ru->set('field_link', [
          'uri' => $link?->uri ?? 'internal:/',
          'title' => $title,
        ]);
      }
      $text = $kicker;
      if ($subtitle !== '') {
        $text = $text === '' ? $subtitle : ($text . '<br>' . $subtitle);
      }
      $ru->set('field_text', ['value' => $text, 'format' => 'basic_html']);
      $ru->save();
    }
  }

  private function applyRuCatalogHeadingTranslation(): void {
    $heading = is_array($this->ruTranslations['catalog_heading'] ?? NULL) ? $this->ruTranslations['catalog_heading'] : [];
    if ($heading === []) {
      return;
    }
    $block = $this->loadOrCreateBlock('cta_banner', 'Homepage catalog heading');
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $title = trim((string) ($heading['title'] ?? ''));
    $intro = trim((string) ($heading['intro'] ?? ''));
    if ($title !== '') {
      $link = $ru->get('field_link')->first();
      $ru->set('field_link', [
        'uri' => $link?->uri ?? 'internal:/',
        'title' => $title,
      ]);
    }
    $ru->set('field_text', ['value' => $intro, 'format' => 'basic_html']);
    $ru->save();
  }

  private function applyRuWhyUsTranslations(): void {
    $why = is_array($this->ruTranslations['why_us'] ?? NULL) ? $this->ruTranslations['why_us'] : [];
    if ($why === []) {
      return;
    }
    $block = $this->loadOrCreateBlock('icon_grid', 'Homepage why us');
    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('field_icon_heading', (string) ($why['title'] ?? ''));
    $ru->set('field_icon_intro', [
      'value' => (string) ($why['intro'] ?? ''),
      'format' => 'basic_html',
    ]);
    $ru->save();

    $items = is_array($why['items'] ?? NULL) ? $why['items'] : [];
    $paragraphs = $block->get('field_icon_items')->referencedEntities();
    foreach ($paragraphs as $index => $item) {
      $line = trim((string) ($items[$index] ?? ''));
      if ($line === '') {
        continue;
      }
      $segments = array_values(array_filter(array_map('trim', preg_split('/<br\\s*\\/?\\s*>/i', $line) ?: []), static fn(string $part): bool => $part !== ''));
      $title = $segments[0] ?? $line;
      $text = $segments[1] ?? '';
      $ruItem = $item->hasTranslation('ru') ? $item->getTranslation('ru') : $item->addTranslation('ru', []);
      $ruItem->set('field_icon_title', $title);
      $ruItem->set('field_icon_text', $text);
      $ruItem->save();
    }
  }

  private function applyRuHeroHiddenCopy(): void {
    $hiddenHero = is_array($this->ruTranslations['hidden_hero'] ?? NULL) ? $this->ruTranslations['hidden_hero'] : [];
    if ($hiddenHero === []) {
      return;
    }
    $block = $this->loadOrCreateBlock('hero_slider', 'Homepage hero slider');
    $slides = $block->get('field_slides')->referencedEntities();
    if ($slides === []) {
      return;
    }
    $first = reset($slides);
    if (!$first) {
      return;
    }
    $ruSlide = $first->hasTranslation('ru') ? $first->getTranslation('ru') : $first->addTranslation('ru', []);
    $ruSlide->set('field_slide_title', (string) ($hiddenHero['h1'] ?? $ruSlide->get('field_slide_title')->value));
    $ruSlide->set('field_slide_text', (string) ($hiddenHero['subtitle'] ?? $ruSlide->get('field_slide_text')->value));
    $link = $ruSlide->get('field_slide_link')->first();
    $ruSlide->set('field_slide_link', [
      'uri' => $link?->uri ?? 'internal:/',
      'title' => (string) ($hiddenHero['cta_1'] ?? $link?->title ?? ''),
    ]);
    $ruSlide->save();
    if (!empty($hiddenHero['cta_2']) && isset($slides[1])) {
      $second = $slides[1];
      $ruSecond = $second->hasTranslation('ru') ? $second->getTranslation('ru') : $second->addTranslation('ru', []);
      $linkSecond = $ruSecond->get('field_slide_link')->first();
      $ruSecond->set('field_slide_link', [
        'uri' => $linkSecond?->uri ?? 'internal:/',
        'title' => (string) $hiddenHero['cta_2'],
      ]);
      $ruSecond->save();
    }
  }

  private function applyRuCategoryTranslations(): void {
    $subtitles = is_array($this->ruTranslations['category_card_subtitles'] ?? NULL) ? $this->ruTranslations['category_card_subtitles'] : [];
    if ($subtitles === []) {
      return;
    }
    $ruNames = [
      'Dormitor' => 'Спальня',
      'Mobilier tapițat' => 'Мягкая мебель',
      'Dulapuri' => 'Шкафы',
      'Mobilier living' => 'Гостиная',
      'Home office' => 'Домашний офис',
      'Mobilier comercial' => 'Коммерческая мебель',
    ];
    $subtitleLookup = [];
    foreach ($subtitles as $roLabel => $subtitle) {
      $subtitleLookup[mb_strtolower(trim((string) $roLabel))] = (string) $subtitle;
    }
    $nameLookup = [];
    foreach ($ruNames as $roLabel => $ruLabel) {
      $nameLookup[mb_strtolower(trim((string) $roLabel))] = (string) $ruLabel;
    }

    $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $termIds = $storage->getQuery()
      ->condition('vid', 'category')
      ->condition('status', 1)
      ->condition('field_show_on_home.value', 1)
      ->accessCheck(FALSE)
      ->execute();
    foreach ($storage->loadMultiple($termIds) as $term) {
      $roName = (string) $term->label();
      $normalized = mb_strtolower(trim($roName));
      $subtitle = trim((string) ($subtitleLookup[$normalized] ?? ''));
      $ruName = trim((string) ($nameLookup[$normalized] ?? ''));
      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      if ($ruName !== '') {
        $ru->setName($ruName);
      }
      if ($subtitle !== '' && $ru->hasField('field_card_subtitle')) {
        $ru->set('field_card_subtitle', $subtitle);
      }
      if ($ru->hasField('field_needs_translation')) {
        $ru->set('field_needs_translation', 0);
      }
      $ru->save();
      if ($term->hasField('field_needs_translation')) {
        $term->set('field_needs_translation', 0);
        $term->save();
      }
    }
  }

  private function applyRuSiteSettings(): void {
    $footer = is_array($this->ruTranslations['footer'] ?? NULL) ? $this->ruTranslations['footer'] : [];
    $hiddenHero = is_array($this->ruTranslations['hidden_hero'] ?? NULL) ? $this->ruTranslations['hidden_hero'] : [];
    if ($footer === [] && $hiddenHero === []) {
      return;
    }
    $address = trim((string) ($footer['address'] ?? ''));
    $copyright = trim((string) ($footer['copyright'] ?? ''));
    $overrideStorage = \Drupal::service('language.config_factory_override')->getStorage('ru');
    $config = $overrideStorage->read('indart_site.settings') ?: [];
    if ($address !== '') {
      $config['main_address'] = $address;
      $config['contact_address'] = $address;
    }
    if ($copyright !== '') {
      $config['copyright'] = $copyright;
    }
    $config['social'] = $this->demoSocialLinks();
    $heroH1 = trim((string) ($hiddenHero['h1'] ?? ''));
    if ($heroH1 !== '') {
      $config['home_copy']['hero_intro']['title'] = $heroH1;
    }
    $overrideStorage->write('indart_site.settings', $config);
  }

  private function applyRuInterfaceStrings(): void {
    $ui = is_array($this->ruTranslations['ui'] ?? NULL) ? $this->ruTranslations['ui'] : [];
    if ($ui === []) {
      return;
    }
    $storage = \Drupal::service('locale.storage');
    foreach ($ui as $sourceString => $targetString) {
      $source = $storage->findString(['source' => (string) $sourceString, 'context' => '']);
      if (!$source) {
        $source = $storage->createString([
          'source' => (string) $sourceString,
          'context' => '',
          'version' => 'none',
        ]);
        $source->save();
      }
      $translation = $storage->findTranslation([
        'lid' => $source->getId(),
        'language' => 'ru',
      ]);
      if (!$translation) {
        $translation = $storage->createTranslation([
          'lid' => $source->getId(),
          'language' => 'ru',
        ]);
      }
      $translation->setString((string) $targetString);
      $translation->setCustomized(1);
      $translation->save();
    }
  }

  private function markHomepageEntitiesTranslationDone(): void {
    $homepageNodes = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties([
      'type' => 'page',
      'title' => 'INDART Home',
      'langcode' => 'ro',
    ]);
    $homepage = $homepageNodes ? reset($homepageNodes) : NULL;
    if ($homepage && $homepage->hasField('field_needs_translation')) {
      $homepage->set('field_needs_translation', 0);
      $homepage->save();
      if ($homepage->hasTranslation('ru')) {
        $ruNode = $homepage->getTranslation('ru');
        if ($ruNode->hasField('field_needs_translation')) {
          $ruNode->set('field_needs_translation', 0);
          $ruNode->save();
        }
      }
    }

    foreach ([
      ['icon_grid', 'Homepage USP row'],
      ['cta_banner', 'Homepage promo left'],
      ['cta_banner', 'Homepage promo right'],
      ['cta_banner', 'Homepage catalog heading'],
      ['icon_grid', 'Homepage why us'],
      ['hero_slider', 'Homepage hero slider'],
    ] as [$bundle, $info]) {
      $block = $this->loadOrCreateBlock((string) $bundle, (string) $info);
      if ($block->hasField('field_needs_translation')) {
        $block->set('field_needs_translation', 0);
      }
      $block->save();
      if ($block->hasTranslation('ru')) {
        $ru = $block->getTranslation('ru');
        if ($ru->hasField('field_needs_translation')) {
          $ru->set('field_needs_translation', 0);
        }
        $ru->save();
      }
    }
  }

  /**
   * @return array<int, \Drupal\taxonomy\TermInterface>
   */
  private function loadHomeCategories(): array {
    $termIds = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->getQuery()
      ->condition('vid', 'category')
      ->condition('status', 1)
      ->condition('parent', 0)
      ->sort('weight', 'ASC')
      ->sort('tid', 'ASC')
      ->accessCheck(FALSE)
      ->execute();
    if ($termIds === []) {
      return [];
    }
    $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadMultiple($termIds);
    return array_values($terms);
  }

  /**
   * @return array<int, \Drupal\node\NodeInterface>
   */
  private function loadProductsByCategory(int $termId): array {
    if ($termId <= 0) {
      return [];
    }
    $nodeIds = \Drupal::entityTypeManager()->getStorage('node')->getQuery()
      ->condition('type', 'product')
      ->condition('status', 1)
      ->condition('field_category.target_id', $termId)
      ->sort('nid', 'ASC')
      ->accessCheck(FALSE)
      ->execute();
    if ($nodeIds === []) {
      return [];
    }
    $nodes = \Drupal::entityTypeManager()->getStorage('node')->loadMultiple($nodeIds);
    return array_values($nodes);
  }

  private function loadOrCreateBlock(string $bundle, string $info): BlockContent {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $existing = $storage->loadByProperties([
      'type' => $bundle,
      'info' => $info,
      'langcode' => 'ro',
    ]);
    if ($existing) {
      return reset($existing);
    }
    return BlockContent::create([
      'type' => $bundle,
      'langcode' => 'ro',
      'info' => $info,
      'status' => 1,
    ]);
  }

  private function replaceMenuLinks(string $menuName, array $items): void {
    $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
    $existing = $storage->loadByProperties(['menu_name' => $menuName]);
    foreach ($existing as $entity) {
      $entity->delete();
    }

    foreach ($items as $weight => $item) {
      if (($item['title'] ?? '') === '') {
        continue;
      }
      $uri = (string) ($item['uri'] ?? 'internal:/');
      $options = is_array($item['options'] ?? NULL) ? $item['options'] : [];
      $classes = [];
      if (!empty($item['classes']) && is_array($item['classes'])) {
        foreach ($item['classes'] as $class) {
          $className = trim((string) $class);
          if ($className !== '') {
            $classes[] = $className;
          }
        }
      }
      if ($classes !== []) {
        $options['attributes']['class'] = $classes;
      }
      $link = [
        'uri' => $uri,
      ];
      if ($options !== []) {
        $link['options'] = $options;
      }
      $entity = MenuLinkContent::create([
        'title' => $item['title'],
        'menu_name' => $menuName,
        'link' => $link,
        'weight' => $weight,
        'langcode' => 'ro',
        'enabled' => 1,
      ]);
      $entity->save();

      $ruTitle = trim((string) ($item['ru_title'] ?? $item['title']));
      $ru = $entity->addTranslation('ru', [
        'title' => $ruTitle,
        'menu_name' => $menuName,
        'link' => $link,
        'enabled' => 1,
      ]);
      $ru->save();
    }
  }

  private function findLabelIndex(array $items, string $label): int {
    foreach ($items as $index => $item) {
      if (mb_strtolower($item['title']) === mb_strtolower($label)) {
        return $index;
      }
    }
    return -1;
  }

  /**
   * Ensure deterministic image styles and responsive-image mappings.
   */
  private function ensureResponsiveMediaPipeline(): void {
    $presets = $this->imagePresets();
    foreach ($presets as $presetId => $preset) {
      $this->ensureImageStylesForPreset($presetId, $preset);
      $this->ensureResponsiveImageStyle($presetId, $preset);
    }
    $this->ensureImageFocalPointWidget();
  }

  /**
   * Seed hero poster + local video variants from capture/media/hero.
   */
  private function seedHeroMediaAssets(): void {
    $this->createImageMediaFromLocalPath('media/hero/hero-poster-source.jpg', 'INDART hero poster');
    $this->createVideoMediaFromLocalPath('media/hero/hero-video-desktop-1920.mp4', 'INDART Hero Video 1920');
    $this->createVideoMediaFromLocalPath('media/hero/hero-video-desktop-1280.mp4', 'INDART Hero Video 1280');
    $this->createVideoMediaFromLocalPath('media/hero/hero-video-mobile-720.mp4', 'INDART Hero Video 720');
  }

  /**
   * @return array<string, array{
   *   label: string,
   *   ratio: float,
   *   widths: array<int, int>,
   *   sizes: string,
   *   fallback_width: int
   * }>
   */
  private function imagePresets(): array {
    return [
      'hero_poster_desktop' => [
        'label' => 'Hero poster desktop',
        'ratio' => 3.18,
        'widths' => [1280, 1600, 1920, 2000],
        'sizes' => '(min-width: 1001px) 100vw, 0px',
        'fallback_width' => 1920,
      ],
      'hero_poster_mobile' => [
        'label' => 'Hero poster mobile',
        'ratio' => 0.84,
        'widths' => [720, 900, 1200, 1600, 1920],
        'sizes' => '(max-width: 1000px) 100vw, 0px',
        'fallback_width' => 900,
      ],
      'promo_card' => [
        'label' => 'Promo card image',
        'ratio' => 2.3,
        'widths' => [400, 600, 800, 1000, 1200, 1376, 1600, 1664],
        'sizes' => '(max-width:750px) 95vw, (max-width:1000px) 48vw, 48vw',
        'fallback_width' => 1000,
      ],
      'category_card' => [
        'label' => 'Category card image',
        'ratio' => 2.35,
        'widths' => [400, 600, 800, 1000, 1024, 1200, 1600],
        'sizes' => '(max-width:750px) 96vw, (max-width:1000px) 48vw, 32vw',
        'fallback_width' => 1000,
      ],
      'gallery' => [
        'label' => 'Gallery image',
        'ratio' => 1.5,
        'widths' => [600, 800, 1000, 1200, 1600, 2000],
        'sizes' => '100vw',
        'fallback_width' => 1600,
      ],
      'product_gallery' => [
        'label' => 'Product gallery image',
        'ratio' => 1.5,
        'widths' => [600, 800, 1000, 1200, 1600, 2000],
        'sizes' => '100vw',
        'fallback_width' => 1600,
      ],
      'thumbnail' => [
        'label' => 'Product thumbnail image',
        'ratio' => 1.0,
        'widths' => [320, 480, 640, 900, 1200, 1600],
        'sizes' => '100vw',
        'fallback_width' => 1200,
      ],
      'logo' => [
        'label' => 'Logo image',
        'ratio' => 2.0,
        'widths' => [160, 240, 320, 480],
        'sizes' => '(max-width:750px) 38vw, (max-width:1200px) 24vw, 240px',
        'fallback_width' => 320,
      ],
    ];
  }

  /**
   * @param array{label: string, ratio: float, widths: array<int, int>, sizes: string, fallback_width: int} $preset
   */
  private function ensureImageStylesForPreset(string $presetId, array $preset): void {
    foreach ($preset['widths'] as $width) {
      $height = max(1, (int) round($width / (float) $preset['ratio']));
      $this->ensureImageStyle(
        $this->imageStyleId($presetId, (int) $width, 'webp'),
        sprintf('%s %dw webp', $preset['label'], $width),
        (int) $width,
        $height,
        'webp'
      );
      if ($this->supportsAvif()) {
        $this->ensureImageStyle(
          $this->imageStyleId($presetId, (int) $width, 'avif'),
          sprintf('%s %dw avif', $preset['label'], $width),
          (int) $width,
          $height,
          'avif'
        );
      }
    }
  }

  private function ensureImageStyle(string $id, string $label, int $width, int $height, string $format): void {
    $style = ImageStyle::load($id);
    if (!$style) {
      $style = ImageStyle::create([
        'name' => $id,
      ]);
    }
    $style->set('label', $label);
    foreach ($style->getEffects() as $effect) {
      $style->deleteImageEffect($effect);
    }
    $style->addImageEffect([
      'id' => 'focal_point_scale_and_crop',
      'weight' => 0,
      'data' => [
        'width' => $width,
        'height' => $height,
      ],
    ]);
    if ($format === 'avif') {
      $style->addImageEffect([
        'id' => 'image_convert_avif',
        'weight' => 10,
        'data' => [],
      ]);
    }
    else {
      $style->addImageEffect([
        'id' => 'image_convert',
        'weight' => 10,
        'data' => [
          'extension' => 'webp',
        ],
      ]);
    }
    $style->save();
  }

  /**
   * @param array{label: string, ratio: float, widths: array<int, int>, sizes: string, fallback_width: int} $preset
   */
  private function ensureResponsiveImageStyle(string $presetId, array $preset): void {
    $styleId = "indart_{$presetId}";
    $responsive = ResponsiveImageStyle::load($styleId);
    if (!$responsive) {
      $responsive = ResponsiveImageStyle::create([
        'id' => $styleId,
      ]);
    }

    $imageStyleMappings = [
      [
        'image_mapping_type' => 'sizes',
        'image_mapping' => [
          'sizes' => $preset['sizes'],
          'sizes_image_styles' => array_map(
            fn(int $width): string => $this->imageStyleId($presetId, $width, 'webp'),
            array_reverse($preset['widths'])
          ),
        ],
        'breakpoint_id' => self::RESPONSIVE_BREAKPOINT_ID,
        'multiplier' => '1x',
      ],
    ];

    $responsive->set('label', $preset['label']);
    $responsive->set('breakpoint_group', self::RESPONSIVE_BREAKPOINT_GROUP);
    $responsive->set('image_style_mappings', $imageStyleMappings);
    $responsive->set('fallback_image_style', $this->imageStyleId($presetId, (int) $preset['fallback_width'], 'webp'));
    $responsive->save();
  }

  private function ensureImageFocalPointWidget(): void {
    $display = EntityFormDisplay::load('media.image.default');
    if (!$display) {
      return;
    }
    $display->setComponent('field_media_image', [
      'type' => 'image_focal_point',
      'weight' => 0,
      'region' => 'content',
      'settings' => [
        'progress_indicator' => 'throbber',
        'preview_image_style' => 'thumbnail',
        'offsets' => '50,50',
      ],
      'third_party_settings' => [],
    ]);
    $display->save();
  }

  private function imageStyleId(string $presetId, int $width, string $format): string {
    return "indart_{$presetId}_{$width}_{$format}";
  }

  private function supportsAvif(): bool {
    return function_exists('imageavif');
  }

  private function updateMenuLabel(string $menuName, string $label, ?string $ruLabel = NULL): void {
    $label = trim($label);
    if ($label === '') {
      return;
    }
    $menu = \Drupal::entityTypeManager()->getStorage('menu')->load($menuName);
    if (!$menu) {
      return;
    }
    $menu->set('label', $label);
    $menu->save();

    $ruLabel = trim((string) $ruLabel);
    if ($ruLabel !== '') {
      $overrideStorage = \Drupal::service('language.config_factory_override')->getStorage('ru');
      $overrideName = "system.menu.$menuName";
      $translation = $overrideStorage->read($overrideName) ?: [];
      $translation['label'] = $ruLabel;
      $description = trim((string) $menu->get('description'));
      if ($description !== '') {
        $translation['description'] = $description;
      }
      $overrideStorage->write($overrideName, $translation);
      // Clean up legacy incorrect config objects if they exist.
      \Drupal::service('config.storage')->delete("language.config.ru.system.menu.$menuName");
    }
  }

  private function translateMenuLabelToRu(string $label): string {
    $map = [
      'principala' => 'Главная',
      'catalog' => 'Каталог',
      'mobila la comanda' => 'Мебель на заказ',
      'faq' => 'FAQ',
      'contacte' => 'Контакты',
      'servicii' => 'Услуги',
      'compania' => 'Компания',
      'despre noi' => 'О нас',
      'plată' => 'Оплата',
      'livrare' => 'Доставка',
      'garanție' => 'Гарантия',
      'termeni și condiții' => 'Условия и положения',
      'sitemap' => 'Карта сайта',
      'b2b' => 'B2B',
      'arhitecți & designeri' => 'Архитекторы и дизайнеры',
    ];
    $key = mb_strtolower(trim($label));
    return $map[$key] ?? $label;
  }

  private function resolveCategoryUriByLabel(string $normalizedLabel): ?string {
    if ($normalizedLabel === '') {
      return NULL;
    }
    if ($this->categoryLabelMap === []) {
      $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
      $termIds = $storage->getQuery()
        ->condition('vid', 'category')
        ->condition('status', 1)
        ->accessCheck(FALSE)
        ->execute();
      foreach ($storage->loadMultiple($termIds) as $term) {
        $this->categoryLabelMap[mb_strtolower($term->label())] = (int) $term->id();
        if ($term->hasTranslation('ru')) {
          $this->categoryLabelMap[mb_strtolower($term->getTranslation('ru')->label())] = (int) $term->id();
        }
      }
    }
    $termId = (int) ($this->categoryLabelMap[$normalizedLabel] ?? 0);
    return $termId > 0 ? 'entity:taxonomy_term/' . $termId : NULL;
  }

  private function resolveCategoryRuLabel(string $label): ?string {
    $normalized = mb_strtolower(trim($label));
    if ($normalized === '') {
      return NULL;
    }
    $uri = $this->resolveCategoryUriByLabel($normalized);
    if (!$uri || !str_starts_with($uri, 'entity:taxonomy_term/')) {
      return NULL;
    }
    $termId = (int) str_replace('entity:taxonomy_term/', '', $uri);
    if ($termId <= 0) {
      return NULL;
    }
    $term = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->load($termId);
    if (!$term) {
      return NULL;
    }
    if ($term->hasTranslation('ru')) {
      return $term->getTranslation('ru')->label();
    }
    return NULL;
  }

  private function promoCardUri(string $title): ?string {
    $normalized = mb_strtolower(trim($title));
    if ($normalized === '') {
      return NULL;
    }
    if (in_array($normalized, ['mobilier personalizat', 'мебель на заказ', 'мебель под заказ', 'индивидуальная мебель', 'mobilier la comandă', 'mobilă la comandă'], TRUE)) {
      return $this->resolveNodeUriByAlias('/mobila-la-comanda');
    }
    if (in_array($normalized, ['mobilier tapițat', 'мобильная мебель', 'мягкая мебель', 'mobilă tapițată'], TRUE)) {
      return $this->resolveCategoryUriByLabel('mobilier tapițat')
        ?? $this->resolveCategoryUriByLabel('мягкая мебель');
    }
    return NULL;
  }

  private function resolveNodeUriByAlias(string $alias): ?string {
    $normalized = '/' . ltrim(trim($alias), '/');
    if ($normalized === '/') {
      return NULL;
    }
    if (array_key_exists($normalized, $this->nodeAliasUriMap)) {
      return $this->nodeAliasUriMap[$normalized];
    }

    $systemPath = (string) \Drupal::service('path_alias.manager')->getPathByAlias($normalized, 'ro');
    if (!preg_match('#^/node/(\d+)$#', $systemPath, $matches)) {
      $this->nodeAliasUriMap[$normalized] = NULL;
      return NULL;
    }

    $nodeId = (int) $matches[1];
    if ($nodeId <= 0) {
      $this->nodeAliasUriMap[$normalized] = NULL;
      return NULL;
    }

    $node = \Drupal::entityTypeManager()->getStorage('node')->load($nodeId);
    $this->nodeAliasUriMap[$normalized] = $node ? 'entity:node/' . $nodeId : NULL;
    return $this->nodeAliasUriMap[$normalized];
  }

  private function mapHrefToUri(string $href, string $label = ''): string {
    $href = trim($href);
    $normalizedLabel = mb_strtolower(trim($label));
    $categoryUri = $this->resolveCategoryUriByLabel($normalizedLabel);
    if ($categoryUri) {
      return $categoryUri;
    }
    $labelMap = [
      'principala' => 'route:<front>',
      'catalog' => 'internal:/catalog',
      'mobila la comanda' => $this->resolveNodeUriByAlias('/mobila-la-comanda') ?? 'internal:/mobila-la-comanda',
      'mobilier la comandă' => $this->resolveNodeUriByAlias('/mobila-la-comanda') ?? 'internal:/mobila-la-comanda',
      'bucătărie la comandă' => $this->resolveNodeUriByAlias('/bucataria-la-comanda') ?? 'internal:/bucataria-la-comanda',
      'faq' => 'internal:/faq',
      'contacte' => 'internal:/contacte',
      'despre noi' => $this->resolveNodeUriByAlias('/despre-noi') ?? 'internal:/despre-noi',
      'plată' => $this->resolveNodeUriByAlias('/plata') ?? 'internal:/plata',
      'livrare' => $this->resolveNodeUriByAlias('/livrare') ?? 'internal:/livrare',
      'garanție' => $this->resolveNodeUriByAlias('/garantia') ?? 'internal:/garantia',
      'termeni și condiții' => $this->resolveNodeUriByAlias('/termeni-si-conditii') ?? 'internal:/termeni-si-conditii',
      'sitemap' => 'route:<nolink>',
      'b2b' => $this->resolveNodeUriByAlias('/parteneriate-b2b') ?? 'internal:/parteneriate-b2b',
      'arhitecți & designeri' => $this->resolveNodeUriByAlias('/arhitecti-designeri') ?? 'internal:/arhitecti-designeri',
      'mobilă tapițată' => 'internal:/catalog/mobilier-tapitat',
      'dormitor' => 'internal:/catalog/dormitor',
      'livingul' => 'internal:/catalog/mobilier-living',
      'bucataria' => 'internal:/catalog/bucatarii',
      'mobilier comercial' => 'internal:/catalog/mobilier-comercial',
      'dulapuri' => 'internal:/catalog/dulapuri',
    ];
    if (isset($labelMap[$normalizedLabel])) {
      return $labelMap[$normalizedLabel];
    }

    if ($href === '') {
      return 'internal:/';
    }
    if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
      return $href;
    }
    if (str_starts_with($href, '/')) {
      $path = preg_replace('#^/dnt-concept#', '', $href) ?: $href;
      $legacyMap = [
        '/blank-9' => '/mobila-la-comanda',
        '/blank-3' => '/faq',
        '/blank-6' => '/contacte',
        '/blank-16' => '/despre-noi',
        '/blank-19' => '/plata',
        '/blank-19-1' => '/livrare',
        '/blank-19-1-2' => '/garantia',
        '/blank-21' => '/termeni-si-conditii',
      ];
      $path = $legacyMap[$path] ?? $path;
      return 'internal:' . ($path === '' ? '/' : $path);
    }
    $parsed = parse_url($href);
    if (!is_array($parsed)) {
      return 'internal:/';
    }
    $host = mb_strtolower((string) ($parsed['host'] ?? ''));
    $path = (string) ($parsed['path'] ?? '/');
    if ($path === '') {
      $path = '/';
    }
    if ($host === '' || str_contains($host, 'wixstudio.com') || str_contains($host, 'new.indart.md')) {
      $path = preg_replace('#^/dnt-concept#', '', $path) ?: $path;
      $legacyMap = [
        '/blank-9' => '/mobila-la-comanda',
        '/blank-3' => '/faq',
        '/blank-6' => '/contacte',
        '/blank-16' => '/despre-noi',
        '/blank-19' => '/plata',
        '/blank-19-1' => '/livrare',
        '/blank-19-1-2' => '/garantia',
        '/blank-21' => '/termeni-si-conditii',
      ];
      $path = $legacyMap[$path] ?? $path;
      return 'internal:' . $path;
    }
    if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
      return $href;
    }
    return 'internal:/';
  }

  /**
   * @return array{facebook: string, instagram: string, youtube: string, tiktok: string}
   */
  private function extractSocialLinks(): array {
    $links = [
      'facebook' => '',
      'instagram' => '',
      'youtube' => '',
      'tiktok' => '',
    ];
    $socialItems = $this->content['footer']['socialLinks'] ?? [];
    if (!is_array($socialItems) || $socialItems === []) {
      $footerSection = $this->getSection(7);
      $socialItems = $footerSection['links'] ?? [];
    }
    foreach ($socialItems as $item) {
      if (!is_array($item)) {
        continue;
      }
      $label = mb_strtolower(trim((string) ($item['label'] ?? '')));
      $href = trim((string) ($item['href'] ?? ''));
      if ($href === '') {
        continue;
      }
      $needle = $label . ' ' . mb_strtolower($href);
      if (str_contains($needle, 'facebook')) {
        $links['facebook'] = $href;
      }
      elseif (str_contains($needle, 'instagram')) {
        $links['instagram'] = $href;
      }
      elseif (str_contains($needle, 'youtube') || str_contains($needle, 'youtu.be')) {
        $links['youtube'] = $href;
      }
      elseif (str_contains($needle, 'tiktok')) {
        $links['tiktok'] = $href;
      }
    }
    return $links;
  }

  /**
   * @return array{facebook: string, instagram: string, youtube: string, tiktok: string}
   */
  private function demoSocialLinks(): array {
    return [
      'instagram' => '',
      'facebook' => '',
      'youtube' => '',
      'tiktok' => '',
    ];
  }

  /**
   * @return array{viber: string, whatsapp: string, telegram: string}
   */
  private function extractMessengerLinks(): array {
    $links = [
      'viber' => '',
      'whatsapp' => '',
      'telegram' => '',
    ];
    foreach (($this->content['chatWidget']['links'] ?? []) as $item) {
      if (!is_array($item)) {
        continue;
      }
      $href = trim((string) ($item['href'] ?? ''));
      $label = mb_strtolower(trim((string) ($item['label'] ?? '')));
      if ($href === '' && $label === '') {
        continue;
      }
      $needle = mb_strtolower($href . ' ' . $label);
      if (str_contains($needle, 'viber')) {
        $links['viber'] = $href;
      }
      elseif (str_contains($needle, 'whatsapp') || str_contains($needle, 'wa.me')) {
        $links['whatsapp'] = $href;
      }
      elseif (str_contains($needle, 'telegram') || str_contains($needle, 't.me')) {
        $links['telegram'] = $href;
      }
    }
    if ($links['whatsapp'] === '') {
      $links['whatsapp'] = '37379801989';
    }
    if ($links['telegram'] === '') {
      $links['telegram'] = '+37379801989';
    }
    return $links;
  }

  private function getSection(int $index): array {
    foreach (($this->content['sections'] ?? []) as $section) {
      if ((int) ($section['index'] ?? -1) === $index) {
        return is_array($section) ? $section : [];
      }
    }
    return [];
  }

  private function allItems(array $items): array {
    $out = [];
    foreach ($items as $item) {
      if (is_array($item)) {
        $out[] = $item;
      }
    }
    return $out;
  }

  private function visibleItems(array $items): array {
    $out = [];
    foreach ($items as $item) {
      if (!is_array($item)) {
        continue;
      }
      $visibility = $item['visibility'] ?? NULL;
      if (!$this->isVisibleByRule($visibility)) {
        continue;
      }
      $out[] = $item;
    }
    return $out;
  }

  private function isVisibleByRule(mixed $visibility): bool {
    if (!is_array($visibility)) {
      return TRUE;
    }
    $desktop = (string) ($visibility['desktop'] ?? '');
    $mobile = (string) ($visibility['mobile'] ?? '');
    return in_array($desktop, self::VISIBLE_STATES, TRUE) || in_array($mobile, self::VISIBLE_STATES, TRUE);
  }

  private function mediaFromImageItem(array $item, string $alt): ?Media {
    $mediaId = (string) ($item['mediaId'] ?? '');
    if ($mediaId !== '') {
      $byId = $this->createImageMediaFromMediaId($mediaId, $alt);
      if ($byId) {
        return $byId;
      }
    }
    $url = (string) ($item['url'] ?? '');
    if ($url === '') {
      return NULL;
    }
    $id = $this->extractMediaId($url);
    if ($id !== '') {
      return $this->createImageMediaFromMediaId($id, $alt);
    }
    return NULL;
  }

  private function extractMediaId(string $url): string {
    if (preg_match('#/media/([^/]+)#', $url, $m)) {
      return $m[1];
    }
    return '';
  }

  private function loadMediaIndex(): array {
    if (!is_file(self::MEDIA_INDEX_PATH)) {
      return [];
    }
    $data = json_decode((string) file_get_contents(self::MEDIA_INDEX_PATH), TRUE);
    return is_array($data) ? $data : [];
  }

  private function createImageMediaFromMediaId(string $mediaId, string $alt): ?Media {
    foreach ($this->mediaIndex as $entry) {
      if (!is_array($entry) || ($entry['mediaId'] ?? '') !== $mediaId) {
        continue;
      }
      return $this->createImageMediaFromIndexEntry($entry, $alt);
    }
    return NULL;
  }

  private function createImageMediaFromIndexEntry(array $entry, string $alt): ?Media {
    $localPath = trim((string) ($entry['localPath'] ?? ''));
    if ($localPath !== '') {
      $media = $this->createImageMediaFromLocalPath($localPath, $alt);
      if ($media instanceof Media) {
        return $media;
      }
    }

    $originalUrl = trim((string) ($entry['originalUrl'] ?? ''));
    if ($originalUrl !== '') {
      return $this->createImageMediaFromRemoteUrl($originalUrl, $alt);
    }

    return NULL;
  }

  private function createImageMediaFromLocalPath(string $relativePath, string $alt): ?Media {
    if ($relativePath === '') {
      return NULL;
    }
    $absolute = DRUPAL_ROOT . '/../capture/' . ltrim($relativePath, '/');
    if (!is_file($absolute)) {
      return NULL;
    }

    $safePath = preg_replace('/[^a-z0-9\-_.\\/]+/i', '-', ltrim($relativePath, '/')) ?: basename($relativePath);
    $uri = 'public://seed/' . $safePath;
    $existingFile = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
    if ($existingFile) {
      $file = reset($existingFile);
    }
    else {
      $directory = dirname($uri);
      \Drupal::service('file_system')->prepareDirectory($directory, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
      copy($absolute, \Drupal::service('file_system')->realpath($uri));
      $file = File::create([
        'uri' => $uri,
        'status' => 1,
        'uid' => 1,
      ]);
      $file->save();
    }

    $name = 'Seed - ' . basename($relativePath);
    $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
    $existingMedia = $mediaStorage->loadByProperties([
      'bundle' => 'image',
      'name' => $name,
      'langcode' => 'ro',
    ]);
    if ($existingMedia) {
      $media = reset($existingMedia);
      if ($media instanceof Media) {
        $value = $media->get('field_media_image')->first();
        if (!$value || (int) $value->target_id !== (int) $file->id()) {
          $media->set('field_media_image', [
            'target_id' => $file->id(),
            'alt' => $alt,
            'focal_point' => '50,50',
          ]);
          $media->save();
        }
      }
      return $media instanceof Media ? $media : NULL;
    }

    $media = Media::create([
      'bundle' => 'image',
      'langcode' => 'ro',
      'name' => $name,
      'status' => 1,
      'field_media_image' => [
        'target_id' => $file->id(),
        'alt' => $alt,
        'focal_point' => '50,50',
      ],
    ]);
    $media->save();
    return $media;
  }

  private function createVideoMediaFromLocalPath(string $relativePath, string $name): ?Media {
    if ($relativePath === '' || $name === '') {
      return NULL;
    }
    $absolute = DRUPAL_ROOT . '/../capture/' . ltrim($relativePath, '/');
    if (!is_file($absolute)) {
      return NULL;
    }

    $safePath = preg_replace('/[^a-z0-9\-_.\\/]+/i', '-', ltrim($relativePath, '/')) ?: basename($relativePath);
    $uri = 'public://seed/' . $safePath;
    $fileStorage = \Drupal::entityTypeManager()->getStorage('file');
    $existingFile = $fileStorage->loadByProperties(['uri' => $uri]);
    if ($existingFile) {
      $file = reset($existingFile);
    }
    else {
      $directory = dirname($uri);
      \Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
      copy($absolute, \Drupal::service('file_system')->realpath($uri));
      $file = File::create([
        'uri' => $uri,
        'status' => 1,
        'uid' => 1,
      ]);
      $file->save();
    }

    $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
    $existingMedia = $mediaStorage->loadByProperties([
      'bundle' => 'video',
      'name' => $name,
      'langcode' => 'ro',
    ]);
    if ($existingMedia) {
      $media = reset($existingMedia);
      if ($media instanceof Media) {
        $value = $media->get('field_media_video_file')->first();
        if (!$value || (int) $value->target_id !== (int) $file->id()) {
          $media->set('field_media_video_file', ['target_id' => $file->id()]);
          $media->save();
        }
      }
      return $media instanceof Media ? $media : NULL;
    }

    $media = Media::create([
      'bundle' => 'video',
      'langcode' => 'ro',
      'name' => $name,
      'status' => 1,
      'field_media_video_file' => [
        'target_id' => $file->id(),
      ],
    ]);
    $media->save();
    return $media;
  }

}

