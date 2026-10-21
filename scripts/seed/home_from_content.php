<?php

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContent;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;

/**
 * Seed homepage structures from capture/pages/home/content.json.
 */
final class IndartHomeFromContentSeeder {

  private const CONTENT_PATH = DRUPAL_ROOT . '/../capture/pages/home/content.json';
  private const MEDIA_INDEX_PATH = DRUPAL_ROOT . '/../capture/media.json';
  private const VISIBLE_STATES = ['visible', 'reveal-on-scroll', 'hover-only'];

  private array $content = [];
  private array $mediaIndex = [];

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

    $this->seedMainMenu();
    $this->seedFooterMenus();
    $this->seedSiteSettings();
    $this->seedHomepageCopyConfig();
    $this->seedHeroSliderBlock();
    $this->seedUspBlock();
    $this->seedWhyUsBlock();
    $this->seedCategoryCards();
  }

  private function seedMainMenu(): void {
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
        'uri' => $this->mapHrefToUri((string) ($link['href'] ?? '')),
      ];
    }
    if ($items === []) {
      $sectionZero = $this->getSection(0);
      foreach ($this->visibleItems($sectionZero['links'] ?? []) as $link) {
        $label = trim((string) ($link['label'] ?? ''));
        if ($label === '') {
          continue;
        }
        $items[] = [
          'title' => $label,
          'uri' => $this->mapHrefToUri((string) ($link['href'] ?? '')),
        ];
      }
    }

    if ($items !== []) {
      $this->replaceMenuLinks('main', $items);
    }
  }

  private function seedFooterMenus(): void {
    $links = [];
    foreach (($this->content['footer']['columns'][0] ?? []) as $item) {
      if (!is_array($item)) {
        continue;
      }
      $label = trim((string) ($item['label'] ?? ''));
      if ($label === '') {
        continue;
      }
      $links[] = [
        'title' => $label,
        'uri' => $this->mapHrefToUri((string) ($item['href'] ?? '')),
      ];
    }
    if ($links === []) {
      return;
    }

    $serviciiIdx = $this->findLabelIndex($links, 'Servicii');
    $companiaIdx = $this->findLabelIndex($links, 'Compania');
    if ($serviciiIdx < 0 || $companiaIdx < 0 || $serviciiIdx >= $companiaIdx) {
      return;
    }

    $menu1 = array_slice($links, 0, $serviciiIdx);
    $menu2 = array_slice($links, $serviciiIdx, $companiaIdx - $serviciiIdx);
    $menu3 = array_slice($links, $companiaIdx);

    $this->replaceMenuLinks('indart_footer_1', $menu1);
    $this->replaceMenuLinks('indart_footer_2', $menu2);
    $this->replaceMenuLinks('indart_footer_3', $menu3);
  }

  private function seedSiteSettings(): void {
    $contacts = array_values(array_filter(array_map(
      static fn($item): string => trim((string) $item),
      is_array($this->content['footer']['contacts'] ?? NULL) ? $this->content['footer']['contacts'] : []
    )));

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
      if ($address === '' && str_contains(mb_strtolower($text), 'chișinău')) {
        $address = $text;
      }
      if ($copyright === '' && str_starts_with($text, '©')) {
        $copyright = $text;
      }
    }
    if ($copyright === '') {
      $copyright = trim((string) ($this->content['footer']['copyright'] ?? ''));
    }

    $mapUrl = '';
    foreach (($this->content['footer']['columns'][0] ?? []) as $link) {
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
      $config->set('copyright', $copyright);
    }
    $config->set('social', $this->extractSocialLinks());
    $config->set('messenger', $this->extractMessengerLinks());
    $config->set('show_language_switcher', FALSE);
    $config->save();
  }

  private function seedHomepageCopyConfig(): void {
    $promoSection = $this->getSection(3);
    $promoTexts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($promoSection['texts'] ?? [])
    ));

    $headingSection = $this->getSection(4);
    $headingTexts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->visibleItems($headingSection['texts'] ?? [])
    ));

    $heroSection = $this->getSection(1);
    $heroTexts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->allItems($heroSection['texts'] ?? [])
    ));
    $heroTextSet = array_values(array_unique(array_filter($heroTexts, static fn(string $text): bool => $text !== '')));
    $heroTitle = $this->firstMatchingText($heroTextSet, ['Mobila ta. Visul tău. Realizat de noi.']);
    $heroSubtitle = $this->firstMatchingText($heroTextSet, ['INDART creează mobilier la comandă în Chișinău, transformându-ți spațiul într-o capodoperă personală.']);
    $heroPrimary = $this->firstMatchingText($heroTextSet, ['Calculează Costul']);
    $heroSecondary = $this->firstMatchingText($heroTextSet, ['Vezi Portofoliu']);

    $config = \Drupal::configFactory()->getEditable('indart_site.settings');
    $config->set('home_copy', [
      'hero_intro' => [
        'title' => $heroTitle,
        'subtitle' => $heroSubtitle,
        'cta_primary_label' => $heroPrimary,
        'cta_primary_url' => '/blank-9',
        'cta_secondary_label' => $heroSecondary,
        'cta_secondary_url' => '/portofoliu',
        'labels' => [],
        'show_on' => 'none',
      ],
      'hero_slider' => [
        'overlay_show_on' => 'none',
        'video_url' => trim((string) ($this->content['heroVideoUrl'] ?? '')),
        'video_seek_s' => 2.0,
      ],
      'promo_left' => [
        'title' => $promoTexts[0] ?? '',
        'subtitle' => $promoTexts[1] ?? '',
        'cta' => $promoTexts[2] ?? '',
      ],
      'promo_right' => [
        'title' => $promoTexts[3] ?? '',
        'subtitle' => $promoTexts[4] ?? '',
        'cta' => '',
      ],
      'catalog_heading' => [
        'title' => $headingTexts[0] ?? '',
        'intro' => $headingTexts[1] ?? '',
      ],
    ]);
    $config->save();
  }

  private function seedHeroSliderBlock(): void {
    $section = $this->getSection(1);
    $images = $this->allItems($section['images'] ?? []);
    $texts = array_values(array_map(
      static fn(array $item): string => trim((string) ($item['text'] ?? '')),
      $this->allItems($section['texts'] ?? [])
    ));
    $slideText = $this->firstMatchingText($texts, ['Use this space to promote the business, its products or its services. Help people become familiar with the business and its offerings, creating a sense of connection and trust.']);
    $slides = [
      [
        'title' => $this->firstMatchingText($texts, ['КРОВАТИ ДЛЯ ГУРМАНОВ']),
        'text' => $this->firstMatchingText($texts, ['This is the space to introduce the Services section. Briefly describe the types of services offered and highlight any special benefits or features.']),
        'link_label' => $this->firstMatchingText($texts, ['Explore']),
      ],
      [
        'title' => $this->firstMatchingText($texts, ['"Creați confort: mobilier moale pentru birou și casă"']),
        'text' => $slideText,
        'link_label' => $this->firstMatchingText($texts, ['Explore']),
      ],
      [
        'title' => $this->firstMatchingText($texts, ['Мебель на заказ']),
        'text' => $slideText,
        'link_label' => $this->firstMatchingText($texts, ['Afla mai mult']),
      ],
    ];
    $block = $this->loadOrCreateBlock('hero_slider', 'Homepage hero slider');
    $paragraphs = [];
    for ($delta = 0; $delta < 3; $delta++) {
      $image = $images[$delta] ?? ($images[0] ?? NULL);
      if (!is_array($image)) {
        $image = [
          'mediaId' => '362318_6a134b820f214fe4a0a5958e3c33bcebf000.jpg',
          'url' => 'https://static.wixstatic.com/media/362318_6a134b820f214fe4a0a5958e3c33bcebf000.jpg',
        ];
      }
      $media = $this->mediaFromImageItem($image, "Homepage slide {$delta}");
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
      $paragraphs[] = ['entity' => $paragraph];
    }
    $block->set('field_slides', $paragraphs);
    $block->save();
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
      $items[] = ['entity' => $paragraph];
    }
    $block->set('field_icon_variant', 'usp_row');
    $block->set('field_icon_heading', '');
    $block->set('field_icon_intro', '');
    $block->set('field_icon_items', $items);
    $block->save();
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
    $intro = $texts[1] ?? '';
    $tail = array_slice($texts, 2);

    $block = $this->loadOrCreateBlock('icon_grid', 'Homepage why us');
    $items = [];
    $icons = $this->allItems(($this->getSection(7)['images'] ?? []));
    for ($i = 0; $i < count($tail); $i += 2) {
      $title = $tail[$i] ?? '';
      $text = $tail[$i + 1] ?? '';
      if ($title === '') {
        continue;
      }
      $paragraph = Paragraph::create([
        'type' => 'icon_item',
        'langcode' => 'ro',
        'field_icon_title' => $title,
        'field_icon_text' => $text,
      ]);
      $iconIndex = (int) floor($i / 2);
      if (!empty($icons[$iconIndex])) {
        $media = $this->mediaFromImageItem($icons[$iconIndex], "Why-us icon {$iconIndex}");
        if ($media) {
          $paragraph->set('field_icon_media', ['target_id' => $media->id()]);
        }
      }
      $paragraph->save();
      $items[] = ['entity' => $paragraph];
    }

    $block->set('field_icon_variant', 'why_us_grid');
    $block->set('field_icon_heading', $heading);
    $block->set('field_icon_intro', $intro);
    $block->set('field_icon_items', $items);
    $block->save();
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

    $termNames = [
      'Dormitor',
      'Mobilier tapițat',
      'Dulapuri',
      'Mobilier living',
      'Home office',
      'Mobilier comercial',
    ];
    foreach ($termNames as $delta => $name) {
      $term = $this->loadCategoryByName($name);
      if (!$term) {
        continue;
      }
      $pair = $pairs[$delta] ?? ['title' => '', 'subtitle' => ''];
      if ($pair['title'] !== '') {
        $term->setName($pair['title']);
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
      $term->save();
    }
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

  private function loadCategoryByName(string $name): ?Term {
    $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $terms = $storage->loadByProperties([
      'vid' => 'category',
      'name' => $name,
      'langcode' => 'ro',
    ]);
    if ($terms) {
      return reset($terms);
    }

    // Fallback by case-insensitive match.
    $all = $storage->loadByProperties(['vid' => 'category']);
    foreach ($all as $term) {
      if (mb_strtolower($term->label()) === mb_strtolower($name)) {
        return $term;
      }
    }
    return NULL;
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
      MenuLinkContent::create([
        'title' => $item['title'],
        'menu_name' => $menuName,
        'link' => ['uri' => $item['uri'] ?? 'internal:/'],
        'weight' => $weight,
        'langcode' => 'ro',
        'enabled' => 1,
      ])->save();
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

  private function mapHrefToUri(string $href): string {
    $href = trim($href);
    if ($href === '') {
      return 'internal:/';
    }
    if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
      return $href;
    }
    if (str_starts_with($href, '/')) {
      return 'internal:' . $href;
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
      return 'internal:' . $path;
    }
    if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
      return $href;
    }
    return 'internal:/';
  }

  /**
   * @return array{facebook: string, instagram: string, youtube: string}
   */
  private function extractSocialLinks(): array {
    $links = [
      'facebook' => '',
      'instagram' => '',
      'youtube' => '',
    ];
    foreach (($this->content['footer']['socialLinks'] ?? []) as $item) {
      if (!is_array($item)) {
        continue;
      }
      $label = mb_strtolower(trim((string) ($item['label'] ?? '')));
      $href = trim((string) ($item['href'] ?? ''));
      if ($href === '') {
        continue;
      }
      if (str_contains($label, 'facebook')) {
        $links['facebook'] = $href;
      }
      elseif (str_contains($label, 'instagram')) {
        $links['instagram'] = $href;
      }
      elseif (str_contains($label, 'youtube')) {
        $links['youtube'] = $href;
      }
    }
    return $links;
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

  private function firstMatchingText(array $texts, array $candidates): string {
    foreach ($candidates as $candidate) {
      $needle = mb_strtolower(trim((string) $candidate));
      foreach ($texts as $text) {
        $value = trim((string) $text);
        if ($value !== '' && mb_strtolower($value) === $needle) {
          return $value;
        }
      }
    }
    return '';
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
      if (!is_array($entry) || ($entry['mediaId'] ?? '') !== $mediaId || empty($entry['localPath'])) {
        continue;
      }
      return $this->createImageMediaFromLocalPath((string) $entry['localPath'], $alt);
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

    $uri = 'public://seed/' . basename($relativePath);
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
      return reset($existingMedia);
    }

    $media = Media::create([
      'bundle' => 'image',
      'langcode' => 'ro',
      'name' => $name,
      'status' => 1,
      'field_media_image' => [
        'target_id' => $file->id(),
        'alt' => $alt,
      ],
    ]);
    $media->save();
    return $media;
  }

}

