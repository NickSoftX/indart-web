<?php

/**
 * @file
 * Deploy hooks for content that is not configuration.
 */

declare(strict_types=1);

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Align main menu, footer catalog and legal links with the approved design.
 */
function indart_site_deploy_approved_navigation(): string {
  $catalogParent = _indart_site_menu_upsert('main', 'catalog', [
    'title' => 'Mobilier de colecție',
    'uri' => 'internal:/catalog',
    'weight' => 0,
    'expanded' => TRUE,
    'ru' => ['title' => 'Мебель из коллекций'],
  ]);
  $parent = 'menu_link_content:' . $catalogParent->uuid();

  $children = [
    ['key' => 'cat-dormitor', 'title' => 'Dormitor', 'uri' => 'entity:taxonomy_term/2', 'description' => 'paturi, seturi, saltele', 'weight' => 0, 'ru' => ['title' => 'Спальня', 'description' => 'кровати, гарнитуры, матрасы']],
    ['key' => 'cat-tapitat', 'title' => 'Mobilier tapițat', 'uri' => 'entity:taxonomy_term/1', 'description' => 'canapele, colțare, paturi tapițate', 'weight' => 1, 'ru' => ['title' => 'Мягкая мебель', 'description' => 'диваны, угловые, мягкие кровати']],
    ['key' => 'cat-dulapuri', 'title' => 'Dulapuri', 'uri' => 'entity:taxonomy_term/3', 'description' => 'uși glisante, dressinguri', 'weight' => 2, 'ru' => ['title' => 'Шкафы', 'description' => 'купе, гардеробные']],
    ['key' => 'cat-living', 'title' => 'Mobilier living', 'uri' => 'entity:taxonomy_term/4', 'description' => 'comode, sisteme TV', 'weight' => 3, 'ru' => ['title' => 'Гостиная', 'description' => 'комоды, ТВ-системы']],
    ['key' => 'cat-office', 'title' => 'Home office', 'uri' => 'entity:taxonomy_term/5', 'description' => 'birouri, biblioteci', 'weight' => 4, 'ru' => ['title' => 'Домашний офис', 'description' => 'столы, стеллажи']],
    ['key' => 'cat-comercial', 'title' => 'Mobilier comercial', 'uri' => 'entity:taxonomy_term/6', 'description' => 'birouri, HoReCa, showroom', 'weight' => 5, 'ru' => ['title' => 'Коммерческая мебель', 'description' => 'офисы, HoReCa, шоурумы']],
    ['key' => 'cat-all', 'title' => 'Tot catalogul ↗', 'uri' => 'internal:/catalog', 'weight' => 6, 'class' => 'mega__all', 'ru' => ['title' => 'Весь каталог ↗']],
    ['key' => 'cat-materials', 'title' => 'Materiale și țesături ↗', 'uri' => 'internal:/materiale', 'weight' => 7, 'class' => 'mega__all', 'ru' => ['title' => 'Материалы и ткани ↗']],
  ];
  foreach ($children as $child) {
    $child['parent'] = $parent;
    _indart_site_menu_upsert('main', $child['key'], $child);
  }

  _indart_site_menu_upsert('main', 'custom', [
    'title' => 'Mobilier la comandă',
    'uri' => 'entity:node/12',
    'weight' => 1,
    'ru' => ['title' => 'Мебель на заказ'],
  ]);
  _indart_site_menu_upsert('main', 'kitchens', [
    'title' => 'Bucătării',
    'uri' => 'internal:/mobila-la-comanda#bucatarii',
    'weight' => 2,
    'ru' => ['title' => 'Кухни'],
  ]);
  _indart_site_menu_upsert('main', 'portfolio', [
    'title' => 'Portofoliu',
    'uri' => 'internal:/portofoliu',
    'weight' => 3,
    'ru' => ['title' => 'Портфолио'],
  ]);
  _indart_site_menu_upsert('main', 'about', [
    'title' => 'Despre INDART',
    'uri' => 'internal:/despre-noi',
    'weight' => 4,
    'ru' => ['title' => 'О компании'],
  ]);
  _indart_site_menu_upsert('main', 'contact', [
    'title' => 'Contacte',
    'uri' => 'internal:/contacte',
    'weight' => 5,
    'ru' => ['title' => 'Контакты'],
  ]);

  foreach (['route:<front>', 'internal:/faq', 'entity:taxonomy_term/7', 'entity:taxonomy_term/8', 'entity:taxonomy_term/9'] as $uri) {
    _indart_site_menu_disable('main', $uri);
  }

  $footer = [
    ['key' => 'foot-dormitor', 'title' => 'Dormitor', 'uri' => 'entity:taxonomy_term/2', 'weight' => 0, 'ru' => ['title' => 'Спальня']],
    ['key' => 'foot-tapitat', 'title' => 'Mobilier tapițat', 'uri' => 'entity:taxonomy_term/1', 'weight' => 1, 'ru' => ['title' => 'Мягкая мебель']],
    ['key' => 'foot-dulapuri', 'title' => 'Dulapuri', 'uri' => 'entity:taxonomy_term/3', 'weight' => 2, 'ru' => ['title' => 'Шкафы']],
    ['key' => 'foot-living', 'title' => 'Mobilier living', 'uri' => 'entity:taxonomy_term/4', 'weight' => 3, 'ru' => ['title' => 'Гостиная']],
    ['key' => 'foot-office', 'title' => 'Home office', 'uri' => 'entity:taxonomy_term/5', 'weight' => 4, 'ru' => ['title' => 'Домашний офис']],
    ['key' => 'foot-comercial', 'title' => 'Mobilier comercial', 'uri' => 'entity:taxonomy_term/6', 'weight' => 5, 'ru' => ['title' => 'Коммерческая мебель']],
    ['key' => 'foot-materials', 'title' => 'Materiale', 'uri' => 'internal:/materiale', 'weight' => 6, 'ru' => ['title' => 'Материалы']],
  ];
  foreach ($footer as $item) {
    _indart_site_menu_upsert('indart_footer_1', $item['key'], $item);
  }
  _indart_site_menu_disable('indart_footer_1', 'entity:taxonomy_term/7');

  _indart_site_menu_upsert('footer', 'legal-terms', [
    'title' => 'Termeni și condiții',
    'uri' => 'entity:node/112',
    'weight' => 0,
    'ru' => ['title' => 'Условия'],
  ]);
  _indart_site_menu_upsert('footer', 'legal-privacy', [
    'title' => 'Confidențialitate',
    'uri' => 'internal:/termeni#confidentialitate',
    'weight' => 1,
    'ru' => ['title' => 'Конфиденциальность'],
  ]);
  _indart_site_menu_upsert('footer', 'legal-sitemap', [
    'title' => 'Sitemap',
    'uri' => 'internal:/sitemap.xml',
    'weight' => 2,
    'ru' => ['title' => 'Карта сайта'],
  ]);
  _indart_site_menu_disable('indart_footer_3', 'internal:/termeni');
  _indart_site_menu_disable('indart_footer_3', 'internal:/sitemap.xml');

  _indart_site_copyright_text(
    '© 2004–2026 INDART. Toate drepturile rezervate.',
    '© 2004–2026 INDART. Все права защищены.',
  );

  \Drupal::service('plugin.manager.menu.link')->rebuild();
  return 'Approved main menu, footer catalog, legal links and copyright applied.';
}

/**
 * Create or update one menu link, stamped with indart_key for reruns.
 *
 * @param array<string, mixed> $values
 *   Link values.
 */
function _indart_site_menu_upsert(string $menuName, string $key, array $values): MenuLinkContentInterface {
  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  $link = NULL;
  foreach ($storage->loadByProperties(['menu_name' => $menuName]) as $candidate) {
    if (!$candidate instanceof MenuLinkContentInterface) {
      continue;
    }
    $options = $candidate->getUrlObject()->getOptions();
    if (($options['indart_key'] ?? '') === $key) {
      $link = $candidate;
      break;
    }
  }
  if (!$link instanceof MenuLinkContentInterface) {
    foreach ($storage->loadByProperties(['menu_name' => $menuName]) as $candidate) {
      if (!$candidate instanceof MenuLinkContentInterface || !$candidate->isDefaultTranslation()) {
        continue;
      }
      $options = $candidate->getUrlObject()->getOptions();
      if (($options['indart_key'] ?? '') !== '') {
        continue;
      }
      $uri = (string) $candidate->get('link')->uri;
      $sameParent = (string) ($values['parent'] ?? '') === (string) $candidate->getParentId();
      $sameClass = (($values['class'] ?? '') === 'mega__all') === in_array('mega__all', (array) ($options['attributes']['class'] ?? []), TRUE);
      if ($uri === $values['uri'] && $sameParent && $sameClass) {
        $link = $candidate;
        break;
      }
    }
  }
  if (!$link instanceof MenuLinkContentInterface) {
    $link = MenuLinkContent::create([
      'menu_name' => $menuName,
      'langcode' => 'ro',
    ]);
  }

  $attributes = [];
  if (!empty($values['class'])) {
    $attributes['class'] = [$values['class']];
  }
  $link->set('title', $values['title']);
  $link->set('description', $values['description'] ?? '');
  $link->set('link', [
    'uri' => $values['uri'],
    'options' => [
      'indart_key' => $key,
      'attributes' => $attributes,
    ],
  ]);
  $link->set('weight', (int) $values['weight']);
  $link->set('expanded', !empty($values['expanded']));
  $link->set('enabled', TRUE);
  $link->set('parent', $values['parent'] ?? '');
  $link->save();

  $ru = $values['ru'] ?? [];
  if ($ru !== []) {
    $translation = $link->hasTranslation('ru') ? $link->getTranslation('ru') : $link->addTranslation('ru');
    $translation->set('title', $ru['title'] ?? $values['title']);
    $translation->set('description', $ru['description'] ?? ($values['description'] ?? ''));
    $translation->save();
  }
  return $link;
}

/**
 * Disable menu links that match a URI and were not stamped for the new IA.
 */
function _indart_site_menu_disable(string $menuName, string $uri): void {
  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  foreach ($storage->loadByProperties(['menu_name' => $menuName]) as $link) {
    if (!$link instanceof MenuLinkContentInterface) {
      continue;
    }
    if ((string) $link->get('link')->uri !== $uri) {
      continue;
    }
    $options = $link->getUrlObject()->getOptions();
    if (($options['indart_key'] ?? '') !== '') {
      continue;
    }
    if ($link->isEnabled()) {
      $link->set('enabled', FALSE);
      $link->save();
    }
  }
}

/**
 * Replace the footer copyright block body in RO and RU.
 */
function _indart_site_copyright_text(string $ro, string $ru): void {
  $block = \Drupal::service('entity.repository')->loadEntityByUuid('block_content', 'f1a438db-63f6-45f0-a41d-ec5a4f1fdab7');
  if (!$block || !method_exists($block, 'hasField') || !$block->hasField('body')) {
    return;
  }
  $format = (string) ($block->get('body')->format ?? 'basic_html');
  $block->set('body', ['value' => '<p>' . $ro . '</p>', 'format' => $format !== '' ? $format : 'basic_html']);
  $block->save();
  if ($block->hasTranslation('ru')) {
    $translation = $block->getTranslation('ru');
    $translation->set('body', ['value' => '<p>' . $ru . '</p>', 'format' => $format !== '' ? $format : 'basic_html']);
    $translation->save();
  }
}
