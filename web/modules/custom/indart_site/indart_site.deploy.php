<?php

/**
 * @file
 * Deploy hooks for content that is not configuration.
 */

declare(strict_types=1);

use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\pathauto\PathautoState;
use Drupal\redirect\Entity\Redirect;
use Drupal\taxonomy\TermInterface;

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
    'uri' => 'internal:/bucatarii',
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
 * Rebuild the homepage from the approved components, without deleting types.
 */
function indart_site_deploy_homepage_components(): string {
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(24);
  if (!$node || !$node->hasField('field_components')) {
    return 'Homepage node 24 was not found.';
  }
  $first = $node->get('field_components')->entity;
  if ($first && $first->bundle() === 'directions_hero') {
    return 'Homepage already uses the approved components.';
  }

  $media = static function (string $uri, string $alt = ''): int {
    return _indart_site_media_for_uri($uri, $alt);
  };
  $ref = static function (Paragraph $paragraph): array {
    return [
      'target_id' => $paragraph->id(),
      'target_revision_id' => $paragraph->getRevisionId(),
    ];
  };
  $save = static function (string $type, array $values, array $ru = [], array $behavior = []) use ($ref): Paragraph {
    $paragraph = Paragraph::create(['type' => $type] + $values);
    if ($behavior !== []) {
      $paragraph->setAllBehaviorSettings(['style_options' => $behavior]);
    }
    $paragraph->save();
    if ($ru !== []) {
      $paragraph->addTranslation('ru', $ru)->save();
    }
    return $paragraph;
  };
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $card = static function (array $ro, array $ru, int $mid) use ($save): Paragraph {
    $values = [
      'field_card_title' => $ro['title'],
      'field_card_subtitle' => $ro['subtitle'] ?? '',
      'field_card_kicker' => $ro['kicker'] ?? '',
      'field_card_link' => ['uri' => $ro['uri'], 'title' => ''],
    ];
    if ($mid > 0) {
      $values['field_card_image_media'] = ['target_id' => $mid];
    }
    return $save('image_card', $values, [
      'field_card_title' => $ru['title'] ?? $ro['title'],
      'field_card_subtitle' => $ru['subtitle'] ?? ($ro['subtitle'] ?? ''),
      'field_card_kicker' => $ru['kicker'] ?? ($ro['kicker'] ?? ''),
    ]);
  };

  $directions = [
    $card(['title' => "Mobilier\nde colecție.", 'subtitle' => 'Canapele, paturi, dulapuri și piese gata de ales din catalog.', 'kicker' => '01 / COLECȚII', 'uri' => 'internal:/catalog'], ['title' => "Мебель\nиз коллекций.", 'subtitle' => 'Диваны, кровати, шкафы и модели из каталога.', 'kicker' => '01 / КОЛЛЕКЦИИ'], $media('public://seed/50e43d02ed8c-362318_d81cc153db53400ea333f1de6ba1e6f2-mv2.jpg', 'Mobilier de colecție')),
    $card(['title' => "Mobilier\nla comandă.", 'subtitle' => 'Dulapuri, dressinguri, livinguri, birouri și spații comerciale.', 'kicker' => '02 / PERSONALIZARE', 'uri' => 'entity:node/12'], ['title' => "Мебель\nна заказ.", 'subtitle' => 'Шкафы, гардеробные, гостиные, кабинеты и коммерческие пространства.', 'kicker' => '02 / ИНДИВИДУАЛЬНО'], $media('public://seed/custom-furniture/images/2d7fdfa708cbc05c57a68daed23186b091ef1a98.jpg', 'Mobilier la comandă')),
    $card(['title' => "Bucătării\nla comandă.", 'subtitle' => 'Proiectare, ergonomie și finisaje adaptate casei tale.', 'kicker' => '03 / BUCĂTĂRII', 'uri' => 'internal:/mobila-la-comanda#bucatarii'], ['title' => "Кухни\nна заказ.", 'subtitle' => 'Проектирование, эргономика и отделка под ваш дом.', 'kicker' => '03 / КУХНИ'], $media('public://seed/media/362318_981395b4b37c4fb88cfba9c5df936841-mv2.png.png', 'Bucătării la comandă')),
  ];
  $components = [];
  $components[] = $save('directions_hero', [
    'field_eyebrow' => 'INDART · Producție & design · din 2004',
    'field_rich_title' => $html('Mobilier pentru<br>fiecare <em>spațiu.</em>'),
    'field_lead' => $html('<p>Trei direcții, aceeași grijă pentru detalii: mobilier din colecțiile INDART, mobilier personalizat și bucătării realizate la comandă în Chișinău.</p>'),
    'field_index_label' => 'Alege ce ți se potrivește',
    'field_items' => array_map($ref, $directions),
  ], [
    'field_eyebrow' => 'INDART · Производство и дизайн · с 2004',
    'field_rich_title' => $html('Мебель для<br>каждого <em>пространства.</em>'),
    'field_lead' => $html('<p>Три направления и одно внимание к деталям: мебель из коллекций INDART, мебель на заказ и кухни, сделанные в Кишинёве.</p>'),
    'field_index_label' => 'Выберите, что вам ближе',
  ]);

  $video = Paragraph::load(1559);
  if ($video && $video->hasField('field_caption')) {
    $video->set('field_caption', "Design actual. Confort autentic.\nMobilier pentru momentele tale.");
    $video->save();
    $videoRu = $video->hasTranslation('ru') ? $video->getTranslation('ru') : $video->addTranslation('ru');
    $videoRu->set('field_caption', "Современный дизайн. Настоящий комфорт.\nМебель для ваших моментов.");
    $videoRu->save();
    $components[] = $video;
  }

  $signals = [];
  foreach ([
    ['DIN 2004', 'Experiență în mobilier', 'С 2004', 'Опыт в мебели'],
    ['PRODUCȚIE PROPRIE', 'Controlul calității', 'СВОЁ ПРОИЗВОДСТВО', 'Контроль качества'],
    ['PROIECT 3D', 'Înainte de producție', '3D-ПРОЕКТ', 'До производства'],
    ['2 SHOWROOM-URI', 'Chișinău', '2 ШОУРУМА', 'Кишинёв'],
  ] as $row) {
    $signals[] = $save('stat_item', ['field_number' => $row[0], 'field_label' => $row[1]], ['field_number' => $row[2], 'field_label' => $row[3]]);
  }
  $components[] = $save('signal_strip', ['field_items' => array_map($ref, $signals)]);

  $catalogCards = [];
  $catalog = [
    ['Dormitor', 'Paturi, seturi, saltele, noptiere', 'Спальня', 'Кровати, гарнитуры, матрасы', 'entity:taxonomy_term/2', 'public://seed/media/362318_1308a2aecd554841bf37f57b627ec7cd-mv2.png.png'],
    ['Mobilier tapițat', 'Canapele extensibile, modulare, lounge', 'Мягкая мебель', 'Раскладные, модульные, лаунж', 'entity:taxonomy_term/1', 'public://seed/media/362318_6934d090ba334ce5ae380a475e11687e-mv2.png.png'],
    ['Dulapuri', 'Uși glisante, dressinguri', 'Шкафы', 'Купе, гардеробные', 'entity:taxonomy_term/3', 'public://seed/media/362318_4958beb33bf740d09259a139f1355240-mv2.jpeg.jpeg'],
    ['Mobilier living', 'Comode și sisteme TV', 'Гостиная', 'Комоды и ТВ-системы', 'entity:taxonomy_term/4', 'public://seed/media/362318_3042fae7f12e4d3d9c290e0c2acb533c-mv2.jpeg.jpeg'],
    ['Home office', 'Birouri, biblioteci, depozitare', 'Домашний офис', 'Столы, стеллажи, хранение', 'entity:taxonomy_term/5', 'public://seed/media/362318_0e5c06b66b744e25bf21cfcfc80c224e-mv2.jpeg.jpeg'],
    ['Mobilier comercial', 'Birouri, recepții, HoReCa', 'Коммерческая мебель', 'Офисы, ресепшн, HoReCa', 'entity:taxonomy_term/6', 'public://seed/media/362318_0d63de99f995457e9630adf4cafdc67e-mv2.png.png'],
  ];
  foreach ($catalog as $row) {
    $catalogCards[] = $card(['title' => $row[0], 'subtitle' => $row[1], 'uri' => $row[4]], ['title' => $row[2], 'subtitle' => $row[3]], $media($row[5], $row[0]));
  }
  $components[] = $save('section_heading', [
    'field_eyebrow' => '01 / Mobilier de colecție',
    'field_rich_title' => $html('Piese pentru viața<br>de zi cu zi.'),
    'field_section_intro' => $html('<p>Modele create pentru confort și utilizare zilnică. Alege din catalog sau adaptează dimensiunile și tapițeria la spațiul tău.</p>'),
    'field_link' => ['uri' => 'internal:/catalog', 'title' => 'Vezi tot catalogul'],
  ], [
    'field_eyebrow' => '01 / Мебель из коллекций',
    'field_rich_title' => $html('Вещи для<br>каждого дня.'),
    'field_section_intro' => $html('<p>Модели для комфорта и ежедневного использования. Выберите из каталога или адаптируйте размер и обивку.</p>'),
    'field_link' => ['uri' => 'internal:/catalog', 'title' => 'Весь каталог'],
  ]);
  $components[] = $save('card_grid', ['field_items' => array_map($ref, $catalogCards)]);

  $facts = [
    $save('stat_item', ['field_number' => 'Proiectare', 'field_label' => 'Măsurători la domiciliu și proiect 3D înainte de producție.'], ['field_number' => 'Проект', 'field_label' => 'Замер на дому и 3D-проект до начала производства.']),
    $save('stat_item', ['field_number' => 'Producție', 'field_label' => 'Fabrică proprie, materiale verificate, termene asumate.'], ['field_number' => 'Производство', 'field_label' => 'Собственная фабрика, проверенные материалы, чёткие сроки.']),
  ];
  $components[] = $save('image_text', [
    'field_eyebrow' => '02 / Mobilier la comandă',
    'field_rich_title' => $html('Creat pentru<br>spațiul tău.'),
    'field_text' => [$html('<p>De la dulapuri și dressinguri până la livinguri, birouri și mobilier pentru spații comerciale. Pornim de la dimensiunile, obiceiurile și bugetul tău.</p>')],
    'field_link' => ['uri' => 'entity:node/12', 'title' => 'Descoperă mobilierul la comandă'],
    'field_image' => ['target_id' => $media('public://seed/custom-furniture/images/0265e90a2e8232d136390144d97d5d286138ba59.jpg', 'Mobilier la comandă')],
    'field_facts' => array_map($ref, $facts),
  ], [
    'field_eyebrow' => '02 / Мебель на заказ',
    'field_rich_title' => $html('Создано для<br>вашего пространства.'),
    'field_text' => [$html('<p>От шкафов и гардеробных до гостиных, кабинетов и мебели для коммерческих помещений. Начинаем с ваших размеров, привычек и бюджета.</p>')],
    'field_link' => ['uri' => 'entity:node/12', 'title' => 'Мебель на заказ'],
  ], ['background' => ['css_class' => '2']]);

  $components[] = $save('section_heading', [
    'field_eyebrow' => '03 / Bucătării la comandă',
    'field_rich_title' => $html('Bucătăria.<br>Inima casei.'),
    'field_section_intro' => $html('<p>Un spațiu în care estetica și funcționalitatea lucrează împreună. Proiectăm bucătăria după încăpere, stilul tău și felul în care gătești.</p>'),
  ], [
    'field_eyebrow' => '03 / Кухни на заказ',
    'field_rich_title' => $html('Кухня.<br>Сердце дома.'),
    'field_section_intro' => $html('<p>Пространство, где эстетика и функциональность работают вместе. Проектируем кухню под помещение, ваш стиль и то, как вы готовите.</p>'),
  ]);
  $components[] = $save('image_text', [
    'field_eyebrow' => 'Un spațiu · o soluție',
    'field_rich_title' => $html('Totul la<br>locul lui.'),
    'field_text' => [$html('<p>Ergonomie, depozitare, materiale și finisaje — într-un proiect gândit pentru fiecare zi.</p>')],
    'field_link' => ['uri' => 'internal:/mobila-la-comanda#bucatarii', 'title' => 'Vezi bucătăriile'],
    'field_image' => ['target_id' => $media('public://seed/custom-furniture/images/eda0895d014cb689ebecdf569c6c4bbe56786442.jpg', 'Bucătărie la comandă')],
  ], [
    'field_eyebrow' => 'Одно пространство · одно решение',
    'field_rich_title' => $html('Всё на<br>своих местах.'),
    'field_text' => [$html('<p>Эргономика, хранение, материалы и отделка — в проекте, продуманном для каждого дня.</p>')],
    'field_link' => ['uri' => 'internal:/mobila-la-comanda#bucatarii', 'title' => 'Смотреть кухни'],
  ], ['layout' => ['css_class' => '2']]);

  $numbers = [];
  foreach ([
    ['2004', 'Anul în care am pornit producția în Chișinău', '2004', 'Год, когда мы начали производство в Кишинёве'],
    ['20+', 'Ani de experiență în mobilier', '20+', 'Лет опыта в мебели'],
    ['3D', 'Proiect vizual înainte de fiecare comandă', '3D', 'Визуальный проект перед каждым заказом'],
    ['2', 'Showroom-uri: Miron Costin 7 și CreatorMOLL', '2', 'Шоурума: Мирон Костин, 7 и CreatorMOLL'],
  ] as $row) {
    $numbers[] = $save('stat_item', ['field_number' => $row[0], 'field_label' => $row[1]], ['field_number' => $row[2], 'field_label' => $row[3]]);
  }
  $components[] = $save('stats_band', [
    'field_eyebrow' => 'INDART / din 2004',
    'field_rich_title' => $html('Producem.<br><span>Nu doar promitem.</span>'),
    'field_items' => array_map($ref, $numbers),
    'field_link' => ['uri' => 'internal:/despre-noi#poveste', 'title' => 'Povestea INDART'],
  ], [
    'field_eyebrow' => 'INDART / с 2004 года',
    'field_rich_title' => $html('Производим.<br><span>А не просто обещаем.</span>'),
    'field_link' => ['uri' => 'internal:/o-nas#poveste', 'title' => 'История INDART'],
  ]);

  $node->set('field_components', array_map($ref, $components));
  $node->save();
  return 'Homepage rebuilt from the approved components. Previous paragraphs were unlinked, not deleted.';
}

/**
 * Append the remaining homepage sections from the approved prototype.
 */
function indart_site_deploy_homepage_components_rest(): string {
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(24);
  if (!$node) {
    return 'Homepage node 24 was not found.';
  }
  foreach ($node->get('field_components') as $item) {
    if ($item->entity && $item->entity->bundle() === 'faq_accordion') {
      return 'Homepage already includes the FAQ section.';
    }
  }

  $media = static function (string $uri, string $alt = ''): int {
    return _indart_site_media_for_uri($uri, $alt);
  };
  $ref = static function (Paragraph $paragraph): array {
    return ['target_id' => $paragraph->id(), 'target_revision_id' => $paragraph->getRevisionId()];
  };
  $save = static function (string $type, array $values, array $ru = [], array $behavior = []): Paragraph {
    $paragraph = Paragraph::create(['type' => $type] + $values);
    if ($behavior !== []) {
      $paragraph->setAllBehaviorSettings(['style_options' => $behavior]);
    }
    $paragraph->save();
    if ($ru !== []) {
      $paragraph->addTranslation('ru', $ru)->save();
    }
    return $paragraph;
  };
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];

  $extra = [];
  $extra[] = $save('section_heading', [
    'field_eyebrow' => '04 / Proiecte realizate',
    'field_rich_title' => $html('Spații care spun<br>o poveste.'),
    'field_section_intro' => $html('<p>Fiecare proiect pornește de la oamenii care îl vor folosi. Câteva interioare realizate de echipa INDART.</p>'),
    'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Vezi portofoliul'],
  ], [
    'field_eyebrow' => '04 / Реализованные проекты',
    'field_rich_title' => $html('Пространства,<br>которые рассказывают историю.'),
    'field_section_intro' => $html('<p>Каждый проект начинается с людей, которые будут в нём жить. Несколько интерьеров, выполненных командой INDART.</p>'),
    'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Смотреть портфолио'],
  ]);
  $images = [];
  foreach ([
    'public://seed/custom-furniture/images/8dad8f8be424f85bff62c1b4cd3ec27a11e2eed2.jpg',
    'public://seed/custom-furniture/images/3671d714696e465543efbb6b9abb32388972fbd3.jpg',
    'public://seed/custom-furniture/images/cb06ed4ae9009b45fcd199c10245ed2b4383fa48.jpg',
    'public://seed/custom-furniture/images/16f7d89524f993bb66a6f6d617d53c28e2324ad9.jpg',
    'public://seed/custom-furniture/images/857c8804986ff37527949d763e9ed0688bca19ef.jpg',
  ] as $uri) {
    $mid = $media($uri, 'Proiect INDART');
    if ($mid > 0) {
      $images[] = ['target_id' => $mid];
    }
  }
  $extra[] = $save('image_grid', ['field_images' => $images], [], ['grid_layout' => ['css_class' => '1']]);

  $steps = [];
  foreach ([
    ['01 / DISCUȚIE', "Ne spui ce\nai nevoie.", 'În showroom, la telefon sau online — cu dimensiuni, fotografii sau o schiță.', '01 / РАЗГОВОР', "Вы рассказываете,\nчто нужно.", 'В шоуруме, по телефону или онлайн — с размерами, фото или эскизом.'],
    ['02 / PROIECT', "Definim\nsoluția.", 'Măsurători, materiale, proiect 3D și ofertă clară, fără costuri ascunse.', '02 / ПРОЕКТ', "Определяем\nрешение.", 'Замеры, материалы, 3D-проект и понятное предложение без скрытых платежей.'],
    ['03 / PRODUCȚIE', "Realizăm\nmobilierul.", 'În fabrica proprie, cu control la fiecare etapă.', '03 / ПРОИЗВОДСТВО', "Изготавливаем\nмебель.", 'На собственной фабрике, с контролем на каждом этапе.'],
    ['04 / MONTAJ', "Îl aducem\nla tine.", 'Livrare și montaj de echipa INDART, cu garanție.', '04 / СБОРКА', "Привозим\nи собираем.", 'Доставка и сборка командой INDART, с гарантией.'],
  ] as $row) {
    $steps[] = $save('accordion_step_item', [
      'field_step_label' => $row[0],
      'field_title' => $row[1],
      'field_text' => $html('<p>' . $row[2] . '</p>'),
    ], [
      'field_step_label' => $row[3],
      'field_title' => $row[4],
      'field_text' => $html('<p>' . $row[5] . '</p>'),
    ]);
  }
  $extra[] = $save('section_heading', [
    'field_eyebrow' => '05 / Cum lucrăm',
    'field_rich_title' => $html('Alegi drumul.<br>Noi te ghidăm.'),
    'field_section_intro' => $html('<p>Fie că ai ales un model din catalog sau ai un proiect individual, echipa INDART te ajută să ajungi la soluția potrivită.</p>'),
  ], [
    'field_eyebrow' => '05 / Как мы работаем',
    'field_rich_title' => $html('Вы выбираете путь.<br>Мы помогаем.'),
    'field_section_intro' => $html('<p>Выбрали модель из каталога или у вас индивидуальный проект — команда INDART поможет прийти к правильному решению.</p>'),
  ], ['background' => ['css_class' => '2']]);
  $extra[] = $save('accordion_steps', ['field_items' => array_map($ref, $steps)], [], ['background' => ['css_class' => '2']]);

  $faqs = [];
  foreach ([
    ['Care este diferența dintre cele trei direcții?', 'Mobilierul de colecție sunt modele din catalog. Mobilierul la comandă se proiectează pentru spațiul tău. Bucătăriile sunt o direcție separată.', 'Чем отличаются три направления?', 'Мебель из коллекций — модели из каталога. Мебель на заказ проектируется под ваше пространство. Кухни — отдельное направление.'],
    ['Pot personaliza o canapea sau un pat din catalog?', 'Da. Multe modele permit alegerea dimensiunii, a tapițeriei și a culorii.', 'Можно изменить диван или кровать из каталога?', 'Да. Многие модели позволяют выбрать размер, обивку и цвет.'],
    ['Cât durează realizarea unei comenzi?', 'De regulă 21–45 de zile lucrătoare. Termenul exact apare în contract.', 'Сколько времени занимает заказ?', 'Обычно 21–45 рабочих дней. Точный срок указан в договоре.'],
    ['Oferiți livrare și montaj?', 'Da, în Chișinău și în toată Moldova.', 'Вы делаете доставку и сборку?', 'Да, в Кишинёве и по всей Молдове.'],
    ['Cum încep un proiect pentru bucătărie?', 'Trimite dimensiunile aproximative, câteva fotografii sau o schiță.', 'Как начать проект кухни?', 'Пришлите примерные размеры, несколько фотографий или эскиз.'],
  ] as $row) {
    $faqs[] = $save('accordion_step_item', [
      'field_title' => $row[0],
      'field_text' => $html('<p>' . $row[1] . '</p>'),
    ], [
      'field_title' => $row[2],
      'field_text' => $html('<p>' . $row[3] . '</p>'),
    ]);
  }
  $extra[] = $save('faq_accordion', [
    'field_eyebrow' => '06 / Întrebări frecvente',
    'field_title' => 'Bine de știut.',
    'field_intro' => $html('<p>Răspunsuri scurte pentru primul pas. Detaliile le confirmăm individual.</p>'),
    'field_items' => array_map($ref, $faqs),
  ], [
    'field_eyebrow' => '06 / Частые вопросы',
    'field_title' => 'Полезно знать.',
    'field_intro' => $html('<p>Короткие ответы для первого шага. Детали подтверждаем индивидуально.</p>'),
  ]);
  $extra[] = $save('lead_form', [
    'field_title' => "Ce ai\nîn plan?",
    'field_lead' => $html('<p>O canapea nouă, un dressing sau o bucătărie completă? Spune-ne ce cauți și alegem împreună direcția potrivită.</p>'),
    'field_webform' => ['target_id' => 'consultatie'],
    'field_eyebrow' => '07 / Hai să vorbim',
    'field_form_title' => 'Solicită o consultație',
  ], [
    'field_title' => "Что вы\nзадумали?",
    'field_lead' => $html('<p>Новый диван, гардеробная или кухня целиком? Расскажите, что ищете, и вместе выберем правильное направление.</p>'),
    'field_eyebrow' => '07 / Давайте поговорим',
    'field_form_title' => 'Запросить консультацию',
  ], ['background' => ['css_class' => '2']]);

  $items = $node->get('field_components')->getValue();
  foreach ($extra as $paragraph) {
    $items[] = $ref($paragraph);
  }
  $node->set('field_components', $items);
  $node->save();
  return 'Appended portfolio, steps, FAQ and lead form to the homepage.';
}

/**
 * Nest homepage headings inside the following section and fix copy.
 */
function indart_site_deploy_homepage_sections(): string {
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(24);
  if (!$node || !$node->hasField('field_components')) {
    return 'Homepage node 24 was not found.';
  }
  $paragraphs = [];
  foreach ($node->get('field_components') as $item) {
    if ($item->entity) {
      $paragraphs[] = $item->entity;
    }
  }
  $containers = ['card_grid', 'image_grid', 'accordion_steps', 'image_text'];
  $kept = [];
  $count = count($paragraphs);
  for ($i = 0; $i < $count; $i++) {
    $current = $paragraphs[$i];
    $next = $paragraphs[$i + 1] ?? NULL;
    if ($current->bundle() === 'section_heading' && $next && in_array($next->bundle(), $containers, TRUE) && $next->hasField('field_heading') && $next->get('field_heading')->isEmpty()) {
      $next->set('field_heading', [[
        'target_id' => $current->id(),
        'target_revision_id' => $current->getRevisionId(),
      ]]);
      $headingBehavior = $current->getAllBehaviorSettings()['style_options']['background'] ?? NULL;
      $nextBehavior = $next->getAllBehaviorSettings();
      if ($headingBehavior && empty($nextBehavior['style_options']['background'])) {
        $nextBehavior['style_options']['background'] = $headingBehavior;
        $next->setAllBehaviorSettings($nextBehavior);
      }
      $next->save();
      continue;
    }
    $kept[] = $current;
  }

  foreach ($kept as $paragraph) {
    if ($paragraph->bundle() === 'stats_band' && $paragraph->hasField('field_rich_title')) {
      $value = (string) ($paragraph->get('field_rich_title')->value ?? '');
      $updated = str_replace(['<em>', '</em>'], ['<span>', '</span>'], $value);
      if ($updated !== $value) {
        $paragraph->set('field_rich_title', ['value' => $updated, 'format' => 'basic_html']);
      }
      if ($paragraph->hasTranslation('ru')) {
        $ru = $paragraph->getTranslation('ru');
        $ruValue = str_replace(['<em>', '</em>'], ['<span>', '</span>'], (string) ($ru->get('field_rich_title')->value ?? ''));
        $ru->set('field_rich_title', ['value' => $ruValue, 'format' => 'basic_html']);
      }
      $paragraph->save();
    }
    if ($paragraph->bundle() === 'directions_hero') {
      $paragraph->set('field_index_label', 'Alege ce ți se potrivește||01 — 03 ↓');
      if ($paragraph->hasTranslation('ru')) {
        $ru = $paragraph->getTranslation('ru');
        $ru->set('field_rich_title', ['value' => 'Мебель<br>для каждого<br><em>пространства.</em>', 'format' => 'basic_html']);
        $ru->set('field_index_label', 'Выберите, что вам ближе||01 — 03 ↓');
      }
      $paragraph->save();
    }
    if ($paragraph->bundle() === 'accordion_steps') {
      $breaks = [
        'Ne spui ce ai nevoie.' => "Ne spui ce\nai nevoie.",
        'Definim soluția.' => "Definim\nsoluția.",
        'Realizăm mobilierul.' => "Realizăm\nmobilierul.",
        'Îl aducem la tine.' => "Îl aducem\nla tine.",
      ];
      foreach ($paragraph->get('field_items')->referencedEntities() as $step) {
        $title = trim((string) ($step->get('field_title')->value ?? ''));
        if (isset($breaks[$title])) {
          $step->set('field_title', $breaks[$title]);
          $step->save();
        }
      }
    }
    if ($paragraph->bundle() === 'lead_form' && $paragraph->hasField('field_form_title')) {
      $paragraph->set('field_webform', ['target_id' => 'consultatie']);
      $paragraph->set('field_eyebrow', '07 / Hai să vorbim');
      $paragraph->set('field_form_title', 'Solicită o consultație');
      if ($paragraph->hasTranslation('ru')) {
        $ru = $paragraph->getTranslation('ru');
        $ru->set('field_eyebrow', '07 / Давайте поговорим');
        $ru->set('field_form_title', 'Запросить консультацию');
      }
      $paragraph->save();
    }
  }

  $node->set('field_components', array_map(static function ($paragraph): array {
    return [
      'target_id' => $paragraph->id(),
      'target_revision_id' => $paragraph->getRevisionId(),
    ];
  }, $kept));
  $node->save();
  return 'Homepage sections now contain their headings, and the consultation form is attached.';
}

/**
 * Fill empty homepage card images from stable file URIs.
 *
 * field_card_image_media is not translatable, so one write covers RO and RU.
 */
function indart_site_deploy_homepage_card_images(): string {
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(24);
  if (!$node || !$node->hasField('field_components')) {
    return 'Homepage node 24 was not found.';
  }
  $map = [
    'Mobilier de colecție.' => 'public://seed/50e43d02ed8c-362318_d81cc153db53400ea333f1de6ba1e6f2-mv2.jpg',
    'Mobilier la comandă.' => 'public://seed/custom-furniture/images/2d7fdfa708cbc05c57a68daed23186b091ef1a98.jpg',
    'Bucătării la comandă.' => 'public://seed/media/362318_981395b4b37c4fb88cfba9c5df936841-mv2.png.png',
    'Dormitor' => 'public://seed/media/362318_1308a2aecd554841bf37f57b627ec7cd-mv2.png.png',
    'Mobilier tapițat' => 'public://seed/media/362318_6934d090ba334ce5ae380a475e11687e-mv2.png.png',
    'Dulapuri' => 'public://seed/media/362318_4958beb33bf740d09259a139f1355240-mv2.jpeg.jpeg',
    'Mobilier living' => 'public://seed/media/362318_3042fae7f12e4d3d9c290e0c2acb533c-mv2.jpeg.jpeg',
    'Home office' => 'public://seed/media/362318_0e5c06b66b744e25bf21cfcfc80c224e-mv2.jpeg.jpeg',
    'Mobilier comercial' => 'public://seed/media/362318_0d63de99f995457e9630adf4cafdc67e-mv2.png.png',
  ];
  $filled = [];
  $missing = [];
  $walk = static function ($paragraph) use (&$walk, $map, &$filled, &$missing): void {
    if (!$paragraph || !method_exists($paragraph, 'bundle')) {
      return;
    }
    if ($paragraph->bundle() === 'image_card' && $paragraph->hasField('field_card_image_media')) {
      $card = $paragraph->getUntranslated();
      $normalized = preg_replace('/\s+/u', ' ', (string) $card->get('field_card_title')->value);
      $title = trim(is_string($normalized) ? $normalized : '');
      if ($card->get('field_card_image_media')->isEmpty()) {
        $uri = $map[$title] ?? '';
        if ($uri === '') {
          \Drupal::logger('indart_site')->warning('Homepage card "@title" has no image and no known file.', ['@title' => $title]);
          $missing[] = $title;
        }
        else {
          $mid = _indart_site_media_for_uri($uri, $title);
          if ($mid > 0) {
            $card->setNewRevision(FALSE);
            $card->set('field_card_image_media', ['target_id' => $mid]);
            $card->save();
            $filled[] = $title;
          }
          else {
            $missing[] = $title;
          }
        }
      }
    }
    foreach ($paragraph->getFields() as $field) {
      if ($field->getFieldDefinition()->getType() !== 'entity_reference_revisions') {
        continue;
      }
      foreach ($field->referencedEntities() as $child) {
        $walk($child);
      }
    }
  };
  foreach ($node->get('field_components')->referencedEntities() as $component) {
    $walk($component);
  }
  if ($filled === [] && $missing === []) {
    return 'Homepage card images already set.';
  }
  $message = $filled === [] ? 'No homepage card images were filled.' : 'Filled homepage card images: ' . implode(', ', $filled) . '.';
  if ($missing !== []) {
    $message .= ' Missing: ' . implode(', ', $missing) . '.';
  }
  return $message;
}

/**
 * Align homepage copy with the approved prototype on the current revision.
 */
function indart_site_deploy_homepage_copy(): string {
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(24);
  if (!$node || !$node->hasField('field_components')) {
    return 'Homepage node 24 was not found.';
  }
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $plain = static function (object $paragraph): string {
    $eyebrow = $paragraph->hasField('field_eyebrow') ? (string) $paragraph->get('field_eyebrow')->value : '';
    $normalized = preg_replace('/\s+/u', ' ', $eyebrow);
    return trim(is_string($normalized) ? $normalized : '');
  };
  $touch = static function (object $paragraph): object {
    $paragraph = $paragraph->getUntranslated();
    $paragraph->setNewRevision(FALSE);
    return $paragraph;
  };
  $ru = static function (object $paragraph): object {
    return $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
  };

  foreach ($node->get('field_components')->referencedEntities() as $component) {
    if (!$component) {
      continue;
    }
    $component = $touch($component);
    $bundle = $component->bundle();
    if ($bundle === 'hero_video') {
      $translation = $ru($component);
      $translation->set('field_caption', "Современный дизайн. Настоящий комфорт.\nМебель для ваших моментов.");
      $component->save();
      continue;
    }
    if ($bundle === 'image_text' && str_starts_with($plain($component), '02 /')) {
      $component->set('field_text', [$html('<p>De la dulapuri și dressinguri până la livinguri, birouri și mobilier pentru spații comerciale. Pornim de la dimensiunile, obiceiurile și bugetul tău.</p>')]);
      $ru($component)->set('field_text', [$html('<p>От шкафов и гардеробных до гостиных, кабинетов и мебели для коммерческих помещений. Начинаем с ваших размеров, привычек и бюджета.</p>')]);
      $facts = [
        ['Проект', 'Замер на дому и 3D-проект до начала производства.'],
        ['Производство', 'Собственная фабрика, проверенные материалы, чёткие сроки.'],
      ];
      foreach ($component->get('field_facts')->referencedEntities() as $index => $fact) {
        if (!isset($facts[$index])) {
          continue;
        }
        $fact = $touch($fact);
        $ru($fact)->set('field_number', $facts[$index][0]);
        $ru($fact)->set('field_label', $facts[$index][1]);
        $fact->save();
      }
      $component->save();
      continue;
    }
    if ($bundle === 'image_text' && $plain($component) === 'Un spațiu · o soluție') {
      $translation = $ru($component);
      $translation->set('field_rich_title', $html('Всё на<br>своих местах.'));
      $translation->set('field_text', [$html('<p>Эргономика, хранение, материалы и отделка — в проекте, продуманном для каждого дня.</p>')]);
      $component->save();
      if ($component->hasField('field_heading') && !$component->get('field_heading')->isEmpty()) {
        $heading = $touch($component->get('field_heading')->entity);
        $heading->set('field_section_intro', $html('<p>Un spațiu în care estetica și funcționalitatea lucrează împreună. Proiectăm bucătăria după încăpere, stilul tău și felul în care gătești.</p>'));
        $ru($heading)->set('field_section_intro', $html('<p>Пространство, где эстетика и функциональность работают вместе. Проектируем кухню под помещение, ваш стиль и то, как вы готовите.</p>'));
        $heading->save();
      }
      continue;
    }
    if ($bundle === 'stats_band') {
      $translation = $ru($component);
      $translation->set('field_eyebrow', 'INDART / с 2004 года');
      $translation->set('field_rich_title', $html('Производим.<br><span>А не просто обещаем.</span>'));
      $labels = [
        '2004' => 'Год, когда мы запустили производство в Кишинёве',
        '20+' => 'Лет опыта в мебели',
        '3D' => 'Визуальный проект перед каждым заказом',
        '2' => 'Шоурума: Мирон Костин, 7 и CreatorMOLL',
      ];
      foreach ($component->get('field_items')->referencedEntities() as $item) {
        $item = $touch($item);
        $number = (string) $item->get('field_number')->value;
        if (isset($labels[$number])) {
          $ru($item)->set('field_label', $labels[$number]);
          $item->save();
        }
      }
      $component->save();
      continue;
    }
    if ($bundle === 'image_grid' && $component->hasField('field_heading') && !$component->get('field_heading')->isEmpty()) {
      $heading = $touch($component->get('field_heading')->entity);
      $translation = $ru($heading);
      $translation->set('field_rich_title', $html('Пространства,<br>которые рассказывают историю.'));
      $translation->set('field_section_intro', $html('<p>Каждый проект начинается с людей, которые будут в нём жить. Несколько интерьеров, выполненных командой INDART.</p>'));
      $heading->save();
      continue;
    }
    if ($bundle === 'accordion_steps') {
      $steps = [
        ['01 / РАЗГОВОР', "Вы рассказываете,\nчто нужно.", '<p>В шоуруме, по телефону или онлайн — с размерами, фото или эскизом.</p>'],
        ['02 / ПРОЕКТ', "Определяем\nрешение.", '<p>Замеры, материалы, 3D-проект и понятное предложение без скрытых платежей.</p>'],
        ['03 / ПРОИЗВОДСТВО', "Изготавливаем\nмебель.", '<p>На собственной фабрике, с контролем на каждом этапе.</p>'],
        ['04 / СБОРКА', "Привозим\nи собираем.", '<p>Доставка и сборка командой INDART, с гарантией.</p>'],
      ];
      foreach ($component->get('field_items')->referencedEntities() as $index => $step) {
        if (!isset($steps[$index])) {
          continue;
        }
        $step = $touch($step);
        $translation = $ru($step);
        $translation->set('field_step_label', $steps[$index][0]);
        $translation->set('field_title', $steps[$index][1]);
        $translation->set('field_text', [$html($steps[$index][2])]);
        $step->save();
      }
      if ($component->hasField('field_heading') && !$component->get('field_heading')->isEmpty()) {
        $heading = $touch($component->get('field_heading')->entity);
        $translation = $ru($heading);
        $translation->set('field_rich_title', $html('Вы выбираете путь.<br>Мы помогаем.'));
        $translation->set('field_section_intro', $html('<p>Выбрали модель из каталога или у вас индивидуальный проект — команда INDART поможет прийти к правильному решению.</p>'));
        $heading->save();
      }
      continue;
    }
    if ($bundle === 'lead_form') {
      $component->set('field_title', "Ce ai\nîn plan?");
      $component->set('field_lead', $html('<p>O canapea nouă, un dressing sau o bucătărie completă? Spune-ne ce cauți și alegem împreună direcția potrivită.</p>'));
      $translation = $ru($component);
      $translation->set('field_title', "Что вы\nзадумали?");
      $translation->set('field_lead', $html('<p>Новый диван, гардеробная или кухня целиком? Расскажите, что ищете, и вместе выберем правильное направление.</p>'));
      $component->save();
    }
  }
  return 'Homepage copy aligned with the approved prototype.';
}

/**
 * Build the catalog page and the category blocks under each collection.
 */
function indart_site_deploy_catalog_pages(): string {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $ref = static function (Paragraph $paragraph): array {
    return [
      'target_id' => $paragraph->id(),
      'target_revision_id' => $paragraph->getRevisionId(),
    ];
  };
  $node = \Drupal::entityTypeManager()->getStorage('node')->load(114);
  if ($node && $node->hasField('field_components')) {
    $items = $node->get('field_components')->referencedEntities();
    $hasFabric = FALSE;
    $hasBanner = FALSE;
    foreach ($items as $paragraph) {
      if (!$paragraph) {
        continue;
      }
      if ($paragraph->bundle() === 'page_header') {
        $paragraph->setNewRevision(FALSE);
        $paragraph->set('field_eyebrow', '01 / Mobilier de colecție');
        $paragraph->set('field_title', "Alege spațiul.\nNoi aducem ideile.");
        $paragraph->set('field_lead', $html('<p>Modele INDART gata de ales: paturi, canapele, dulapuri, mobilier pentru living, birou și spații comerciale. Multe pot fi adaptate ca dimensiune, tapițerie și culoare.</p>'));
        $ru = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
        $ru->set('field_eyebrow', '01 / Мебель из коллекций');
        $ru->set('field_title', "Выберите пространство.\nИдеи — за нами.");
        $ru->set('field_lead', $html('<p>Готовые модели INDART: кровати, диваны, шкафы, мебель для гостиной, кабинета и коммерческих помещений. Многие можно адаптировать по размеру, обивке и цвету.</p>'));
        $paragraph->save();
      }
      $hasFabric = $hasFabric || $paragraph->bundle() === 'fabric_collection_list';
      $hasBanner = $hasBanner || $paragraph->bundle() === 'cta_banner';
    }
    $extra = [];
    if (!$hasFabric && $node->get('field_components')->getFieldDefinition()->getItemDefinition()) {
      $heading = Paragraph::create([
        'type' => 'section_heading',
        'field_eyebrow' => '02 / Materiale',
        'field_rich_title' => $html('Țesătura face<br>diferența.'),
        'field_section_intro' => $html('<p>Colecții de tapițerie testate la uzură, ușor de curățat și disponibile în zeci de nuanțe. Mostrele fizice le vezi în showroom.</p>'),
      ]);
      $heading->save();
      $heading->addTranslation('ru', [
        'field_eyebrow' => '02 / Материалы',
        'field_rich_title' => $html('Ткань решает<br>всё.'),
        'field_section_intro' => $html('<p>Коллекции обивки, проверенные на износ, легко чистятся и доступны в десятках оттенков. Живые образцы — в шоуруме.</p>'),
      ])->save();
      $fabric = Paragraph::create(['type' => 'fabric_collection_list']);
      if ($fabric->hasField('field_heading')) {
        $fabric->set('field_heading', $ref($heading));
      }
      $fabric->save();
      $extra[] = $fabric;
    }
    if (!$hasBanner) {
      $mid = _indart_site_media_for_uri('public://seed/custom-furniture/images/1c9d92394a42e6b448888efc2ddbfcceba279eaa.jpg', 'Dulap realizat la comandă');
      $banner = Paragraph::create([
        'type' => 'cta_banner',
        'field_eyebrow' => 'Nu ai găsit modelul potrivit?',
        'field_title' => "Îl realizăm\nla comandă.",
        'field_link' => ['uri' => 'internal:/mobila-la-comanda', 'title' => 'Mobilier la comandă'],
      ]);
      if ($mid > 0 && $banner->hasField('field_image')) {
        $banner->set('field_image', ['target_id' => $mid]);
      }
      $banner->save();
      $banner->addTranslation('ru', [
        'field_eyebrow' => 'Не нашли подходящую модель?',
        'field_title' => "Сделаем\nна заказ.",
        'field_link' => ['uri' => 'internal:/mobila-la-comanda', 'title' => 'Мебель на заказ'],
      ])->save();
      $extra[] = $banner;
    }
    if ($extra !== []) {
      $values = $node->get('field_components')->getValue();
      foreach ($extra as $paragraph) {
        $values[] = $ref($paragraph);
      }
      $node->set('field_components', $values);
      $node->save();
    }
  }

  $tags = [
    2 => ['Popular', 'Популярное'],
    1 => ['Nou', 'Новинки'],
  ];
  foreach ($tags as $tid => $labels) {
    $term = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->load($tid);
    if (!$term || !$term->hasField('field_card_tag')) {
      continue;
    }
    $term->set('field_card_tag', $labels[0]);
    if ($term->hasTranslation('ru')) {
      $term->getTranslation('ru')->set('field_card_tag', $labels[1]);
    }
    $term->save();
  }

  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $ids = $storage->getQuery()->condition('vid', 'category')->condition('parent', 0)->accessCheck(FALSE)->execute();
  foreach ($storage->loadMultiple($ids) as $term) {
    if (!$term->hasField('field_components') || !$term->get('field_components')->isEmpty()) {
      continue;
    }
    $isBedroom = (int) $term->id() === 2;
    if ($isBedroom) {
      $term->set('field_card_subtitle', 'Seturi de dormitor, paturi, saltele și dulapuri INDART. Modele gata de ales și mobilă la comandă, după dimensiunile tale.');
      if ($term->hasField('field_intro')) {
        $term->set('field_intro', $html('<p>Patul dă tonul întregului dormitor, de aceea la INDART îl producem noi înșine și îl adaptăm interiorului și dimensiunilor camerei tale. În catalog găsești paturi matrimoniale, paturi tapițate cu tăblie moale și modele cu ladă de depozitare. Nu ai găsit varianta potrivită? <a href="/mobila-la-comanda">Realizăm patul la comandă</a>, cu tapițeria și culoarea dorite.</p>'));
      }
    }
    $mid = _indart_site_media_for_uri('public://seed/custom-furniture/images/1c9d92394a42e6b448888efc2ddbfcceba279eaa.jpg', (string) $term->label());
    $banner = Paragraph::create([
      'type' => 'cta_banner',
      'field_eyebrow' => 'INDART / la comandă',
      'field_title' => $isBedroom ? "Un dormitor\npe măsura ta." : "Un spațiu\npe măsura ta.",
      'field_link' => ['uri' => 'internal:/mobila-la-comanda', 'title' => 'Solicită proiectul'],
    ]);
    $banner->setAllBehaviorSettings(['style_options' => ['background' => ['css_class' => '3']]]);
    if ($mid > 0) {
      $banner->set('field_image', ['target_id' => $mid]);
    }
    $banner->save();
    $questions = $isBedroom ? [
      ['De unde începi când alegi dormitorul', '<p>Pornește de la dimensiunea camerei și a saltelei. Apoi alegi stilul tăbliei și dacă ai nevoie de ladă de depozitare.</p>'],
      ['Set pentru dormitor sau piese separate', '<p>Setul îți garantează aceeași linie de design. Piesele separate îți dau libertate — le potrivim noi ca finisaj.</p>'],
      ['Ce dimensiune alegi?', '<p>Cele mai cerute sunt 160 × 200 și 180 × 200 cm. Pentru camere mici recomandăm 140 × 200 cm.</p>'],
      ['Paturi pentru adulți, copii și adolescenți', '<p>Avem modele single și duble; pentru camera copiilor proiectăm și mobilier la comandă.</p>'],
      ['Livrare, montaj și magazine', '<p>Livrăm și montăm în toată Moldova. Modelele pot fi văzute în showroom-urile din Chișinău.</p>'],
    ] : [
      ['Cum alegi', '<p>Pornește de la dimensiunea camerei, apoi de la stil și de la ce vrei să depozitezi.</p>'],
    ];
    $faqItems = [];
    foreach ($questions as $question) {
      $step = Paragraph::create([
        'type' => 'accordion_step_item',
        'field_title' => $question[0],
        'field_text' => $html($question[1]),
      ]);
      $step->save();
      $faqItems[] = $ref($step);
    }
    $faq = Paragraph::create([
      'type' => 'faq_accordion',
      'field_eyebrow' => 'Ghid INDART',
      'field_title' => $isBedroom ? "Alege dormitorul\npotrivit." : "Alege piesa\npotrivită.",
      'field_intro' => $html($isBedroom
        ? '<p>În această secțiune găsești mobila pentru dormitor produsă de noi. Le poți alege în același stil și aceleași dimensiuni sau le poți comanda după măsurile tale.</p>'
        : '<p>Modele gata de ales sau mobilier proiectat după dimensiunile tale.</p>'),
      'field_items' => $faqItems,
    ]);
    $faq->save();
    $band = Paragraph::create([
      'type' => 'cta_banner',
      'field_eyebrow' => 'Consultanță INDART',
      'field_title' => "Hai să alegem\nîmpreună.",
      'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Cere o consultație'],
    ]);
    $band->save();
    $term->set('field_components', [$ref($banner), $ref($faq), $ref($band)]);
    $term->save();
  }

  foreach ($storage->loadMultiple($ids) as $term) {
    if (!$term->hasField('field_components')) {
      continue;
    }
    foreach ($term->get('field_components')->referencedEntities() as $paragraph) {
      if (!$paragraph || $paragraph->bundle() !== 'cta_banner') {
        continue;
      }
      $paragraph->setNewRevision(FALSE);
      if ($paragraph->get('field_image')->isEmpty()) {
        $paragraph->setAllBehaviorSettings(['style_options' => ['background' => ['css_class' => '2']]]);
      }
      if ($paragraph->hasTranslation('ru') && !$paragraph->get('field_image')->isEmpty()) {
        $ru = $paragraph->getTranslation('ru');
        if ($ru->hasField('field_image') && $ru->get('field_image')->isEmpty()) {
          $ru->set('field_image', $paragraph->get('field_image')->getValue());
        }
      }
      $paragraph->save();
    }
  }

  if ($node && $node->hasField('field_components')) {
    $lead = $html('<p>Orice model din catalog poate fi adaptat — sau proiectăm de la zero, după dimensiunile tale.</p>');
    $leadRu = $html('<p>Любую модель из каталога можно адаптировать — или спроектируем с нуля по вашим размерам.</p>');
    $wanted = [];
    foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'fabric_collection']) as $fabricTerm) {
      $name = mb_strtolower((string) $fabricTerm->label());
      if (str_contains($name, 'allure') || str_contains($name, 'great')) {
        $wanted[] = ['target_id' => $fabricTerm->id()];
      }
    }
    foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
      if (!$paragraph) {
        continue;
      }
      $paragraph->setNewRevision(FALSE);
      if ($paragraph->bundle() === 'fabric_collection_list' && $paragraph->hasField('field_fabric_collections') && $wanted !== []) {
        $paragraph->set('field_fabric_collections', array_slice($wanted, 0, 2));
      }
      if ($paragraph->bundle() === 'cta_banner' && $paragraph->hasField('field_lead') && $paragraph->hasField('field_image') && !$paragraph->get('field_image')->isEmpty()) {
        $paragraph->set('field_lead', $lead);
        if ($paragraph->hasTranslation('ru')) {
          $ru = $paragraph->getTranslation('ru');
          $ru->set('field_lead', $leadRu);
          if ($ru->get('field_image')->isEmpty()) {
            $ru->set('field_image', $paragraph->get('field_image')->getValue());
          }
        }
      }
      $paragraph->save();
    }
  }

  return 'Catalog page and category blocks are in place.';
}

/**
 * Put upholstered beds on Dormitor as a second category, without changing URLs.
 */
function indart_site_deploy_category_membership(): string {
  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $parent = $storage->load(2);
  if (!$parent) {
    return 'Dormitor term was not found.';
  }
  $childId = static function (string $name) use ($storage, $parent): int {
    foreach ($storage->loadTree('category', (int) $parent->id(), 1, TRUE) as $term) {
      if (mb_strtolower((string) $term->label()) === mb_strtolower($name)) {
        return (int) $term->id();
      }
    }
    $term = $storage->create([
      'vid' => 'category',
      'name' => $name,
      'parent' => [(int) $parent->id()],
      'status' => 1,
    ]);
    $term->save();
    return (int) $term->id();
  };
  $single = $childId('Paturi single');
  $wardrobes = $childId('Dulapuri');
  unset($single);

  $append = static function (int $nid, int $tid): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
    if (!$node || !$node->hasField('field_category')) {
      return;
    }
    $ids = array_map(static fn ($item): int => (int) $item['target_id'], $node->get('field_category')->getValue());
    if (in_array($tid, $ids, TRUE)) {
      return;
    }
    $ids[] = $tid;
    $node->set('field_category', array_map(static fn (int $id): array => ['target_id' => $id], $ids));
    $node->save();
  };

  $beds = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'product')->condition('field_category.target_id', 40)->execute();
  foreach ($beds as $nid) {
    if ((int) $nid === 164) {
      continue;
    }
    $append((int) $nid, 24);
  }
  $append(6, $wardrobes);
  $dormitor = $storage->load(2);
  if ($dormitor && $dormitor->hasField('field_card_subtitle')) {
    $ruTerm = $dormitor->hasTranslation('ru') ? $dormitor->getTranslation('ru') : $dormitor->addTranslation('ru');
    $ruTerm->set('field_card_subtitle', 'Гарнитуры, кровати, матрасы и шкафы INDART. Готовые модели и мебель на заказ по вашим размерам.');
    $dormitor->save();
  }
  if ($dormitor && $dormitor->hasField('field_components')) {
    foreach ($dormitor->get('field_components')->referencedEntities() as $paragraph) {
      if (!$paragraph || $paragraph->bundle() !== 'cta_banner') {
        continue;
      }
      $paragraph->setNewRevision(FALSE);
      $ru = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
      if (!$paragraph->get('field_image')->isEmpty()) {
        $ru->set('field_title', "Спальня\nпо вашим меркам.");
        $ru->set('field_eyebrow', 'INDART / на заказ');
        $ru->set('field_image', $paragraph->get('field_image')->getValue());
        if ($ru->hasField('field_lead')) {
          $ru->set('field_lead', NULL);
        }
      }
      else {
        $ru->set('field_title', "Давайте выберем\nвместе.");
        $ru->set('field_eyebrow', 'Консультация INDART');
        $ru->set('field_link', ['uri' => 'internal:/contacte#mesaj', 'title' => 'Запросить консультацию']);
      }
      $paragraph->save();
    }
  }
  $newday = \Drupal::entityTypeManager()->getStorage('node')->load(164);
  if ($newday && $newday->hasField('field_category')) {
    $newday->set('field_category', [['target_id' => 40]]);
    $newday->save();
  }

  foreach ($storage->loadTree('category', 0, 1, TRUE) as $term) {
    if (!$term->hasField('field_components')) {
      continue;
    }
    foreach ($term->get('field_components')->referencedEntities() as $paragraph) {
      if (!$paragraph || $paragraph->bundle() !== 'cta_banner' || !$paragraph->get('field_image')->isEmpty()) {
        continue;
      }
      $paragraph->setNewRevision(FALSE);
      $behavior = $paragraph->getAllBehaviorSettings();
      $behavior['style_options']['layout']['css_class'] = '3';
      $behavior['style_options']['background']['css_class'] = '2';
      $paragraph->setAllBehaviorSettings($behavior);
      $paragraph->set('field_title', "Hai să alegem\nîmpreună.");
      $paragraph->set('field_eyebrow', 'Consultanță INDART');
      $paragraph->set('field_link', ['uri' => 'internal:/contacte#mesaj', 'title' => 'Cere o consultație']);
      $paragraph->save();
    }
  }

  return 'Upholstered beds also belong to Dormitor, and the soft consultation band has no image.';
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
 * Resolve a media image by file URI, creating it from the file when needed.
 *
 * Accepts the doubled extensions stored on disk (.png.png, .jpeg.jpeg) and
 * the single-extension form of the same file.
 */
function _indart_site_media_for_uri(string $uri, string $alt = ''): int {
  $file = NULL;
  $storage = \Drupal::entityTypeManager()->getStorage('file');
  foreach (_indart_site_uri_candidates($uri) as $candidate) {
    $existing = $storage->loadByProperties(['uri' => $candidate]);
    $found = reset($existing);
    if ($found) {
      $file = $found;
      break;
    }
    $realpath = \Drupal::service('file_system')->realpath($candidate);
    if (is_string($realpath) && is_file($realpath)) {
      $file = File::create([
        'uri' => $candidate,
        'status' => FileInterface::STATUS_PERMANENT,
        'uid' => 1,
      ]);
      $file->save();
      break;
    }
  }
  if (!$file) {
    \Drupal::logger('indart_site')->warning('Homepage image file not found: @uri', ['@uri' => $uri]);
    return 0;
  }

  $mids = \Drupal::entityQuery('media')
    ->accessCheck(FALSE)
    ->condition('bundle', 'image')
    ->condition('field_media_image.target_id', $file->id())
    ->sort('mid')
    ->range(0, 1)
    ->execute();
  if ($mids !== []) {
    return (int) reset($mids);
  }

  $label = $alt !== '' ? $alt : $file->getFilename();
  $media = Media::create([
    'bundle' => 'image',
    'name' => $label,
    'status' => TRUE,
    'uid' => 1,
    'field_media_image' => [
      'target_id' => $file->id(),
      'alt' => $label,
    ],
  ]);
  $media->save();
  return (int) $media->id();
}

/**
 * Set translatable mosaic caption on an existing media entity.
 */
function _indart_site_media_caption(int $mid, string $ro, string $ru = ''): void {
  $media = \Drupal::entityTypeManager()->getStorage('media')->load($mid);
  if (!$media || !$media->hasField('field_proj_caption_title')) {
    return;
  }
  $media = $media->getUntranslated();
  if ((string) ($media->get('field_proj_caption_title')->value ?? '') !== $ro) {
    $media->set('field_proj_caption_title', $ro);
    $media->setNewRevision(FALSE);
    $media->save();
  }
  if ($ru === '') {
    return;
  }
  $translation = $media->hasTranslation('ru') ? $media->getTranslation('ru') : $media->addTranslation('ru');
  if ((string) ($translation->get('field_proj_caption_title')->value ?? '') !== $ru) {
    $translation->set('field_proj_caption_title', $ru);
    $translation->setNewRevision(FALSE);
    $translation->save();
  }
}

/**
 * URI variants for files imported with a doubled extension.
 *
 * @return string[]
 *   Candidate URIs, exact match first.
 */
function _indart_site_uri_candidates(string $uri): array {
  $candidates = [$uri];
  $pairs = ['.png.png' => '.png', '.jpeg.jpeg' => '.jpeg', '.jpg.jpg' => '.jpg'];
  foreach ($pairs as $doubled => $single) {
    if (str_ends_with($uri, $doubled)) {
      $candidates[] = substr($uri, 0, -strlen($doubled)) . $single;
    }
    elseif (str_ends_with($uri, $single)) {
      $candidates[] = substr($uri, 0, -strlen($single)) . $doubled;
    }
  }
  if (str_ends_with($uri, '.jpeg')) {
    $candidates[] = substr($uri, 0, -5) . '.jpg';
  }
  elseif (str_ends_with($uri, '.jpg')) {
    $candidates[] = substr($uri, 0, -4) . '.jpeg';
  }
  return array_values(array_unique($candidates));
}

/**
 * Replace the footer copyright block body in RO and RU.
 */
/**
 * Rebuild Mobilier la comandă and create the Bucătării page from the prototype.
 */
function indart_site_deploy_custom_and_kitchens(): string {
  _indart_site_menu_upsert('main', 'kitchens', [
    'title' => 'Bucătării',
    'uri' => 'internal:/bucatarii',
    'weight' => 2,
    'ru' => ['title' => 'Кухни'],
  ]);

  $customTerm = _indart_site_faq_term('Mobilier la comandă', 'Мебель на заказ');
  $kitchenTerm = _indart_site_faq_term('Bucătării', 'Кухни');
  _indart_site_faq_set($customTerm, [
    ['Ce tipuri de mobilier realizați la comandă?', 'Dulapuri, dressinguri, livinguri, mobilier pentru hol și camera copiilor, birouri și amenajări comerciale.', 'Какую мебель вы делаете на заказ?', 'Шкафы, гардеробные, гостиные, мебель для прихожей и детской, кабинеты и коммерческие интерьеры.'],
    ['Pot trimite un proiect sau o schiță proprie?', 'Da. Pornim de la schița sau proiectul designerului tău și îl adaptăm tehnic pentru producție.', 'Можно прислать свой проект или эскиз?', 'Да. Берём за основу ваш эскиз или проект дизайнера и технически адаптируем его для производства.'],
    ['Pot alege materialele și finisajele?', 'Da — PAL, MDF vopsit, furnir, sticlă, feronerie Blum/Hettich. Mostrele le vezi în showroom.', 'Можно выбрать материалы и отделку?', 'Да — ЛДСП, крашеный МДФ, шпон, стекло, фурнитура Blum/Hettich. Образцы — в шоуруме.'],
    ['Cât durează realizarea unui proiect?', 'De regulă 30–45 de zile lucrătoare de la semnarea contractului.', 'Сколько времени занимает проект?', 'Обычно 30–45 рабочих дней с момента подписания договора.'],
    ['Oferiți livrare și montaj?', 'Da, echipa INDART livrează și montează în toată Moldova.', 'Вы делаете доставку и сборку?', 'Да, команда INDART доставляет и собирает мебель по всей Молдове.'],
  ]);
  _indart_site_faq_set($kitchenTerm, [
    ['Pot comanda o bucătărie după dimensiunile spațiului meu?', 'Da, fiecare bucătărie INDART se proiectează după măsurătorile făcute la tine acasă.', 'Можно заказать кухню по размерам моего помещения?', 'Да, каждая кухня INDART проектируется по замерам у вас дома.'],
    ['Pot alege culorile, materialele și feroneria?', 'Da. Îți arătăm mostrele în showroom și le vezi aplicate în proiectul 3D.', 'Можно выбрать цвета, материалы и фурнитуру?', 'Да. Покажем образцы в шоуруме, и вы увидите их в 3D-проекте.'],
    ['Cât costă o bucătărie la comandă?', 'Prețul depinde de dimensiuni, materiale și feronerie. După măsurători primești o ofertă detaliată, pe componente.', 'Сколько стоит кухня на заказ?', 'Цена зависит от размеров, материалов и фурнитуры. После замера вы получите подробное предложение по позициям.'],
    ['Integrați electrocasnicele?', 'Da, proiectăm nișele pentru tehnica ta și o montăm la predare.', 'Вы встраиваете бытовую технику?', 'Да, проектируем ниши под вашу технику и устанавливаем её при сдаче.'],
    ['Pot trimite un plan sau fotografii pentru evaluare?', 'Sigur — folosește formularul de mai jos sau scrie-ne pe WhatsApp.', 'Можно прислать план или фото для оценки?', 'Конечно — через форму ниже или в WhatsApp.'],
  ]);

  $space = _indart_site_named_term('category', 'Bucătării', 'Кухни');
  _indart_site_kitchen_projects($space);

  $custom = \Drupal::service('entity.repository')->loadEntityByUuid('node', '43b5e966-8581-4f68-8481-b01fa6aed008');
  if ($custom instanceof NodeInterface && !_indart_site_page_has_source($custom, 'mobilier_la_comanda')) {
    $custom->set('field_components', _indart_site_custom_page_components($customTerm));
    $custom->setNewRevision(FALSE);
    $custom->save();
  }

  $kitchens = _indart_site_page_by_alias('/bucatarii');
  if (!$kitchens instanceof NodeInterface) {
    $kitchens = Node::create([
      'type' => 'page',
      'title' => 'Bucătării la comandă',
      'status' => 1,
    ]);
    $kitchens->save();
    $kitchens->addTranslation('ru', ['title' => 'Кухни на заказ', 'status' => 1])->save();
    _indart_site_alias('/node/' . $kitchens->id(), '/bucatarii', 'ro');
    _indart_site_alias('/node/' . $kitchens->id(), '/kuhni', 'ru');
  }
  if (!_indart_site_page_has_source($kitchens, 'bucatarii')) {
    $kitchens->set('field_components', _indart_site_kitchen_page_components($kitchenTerm, $space));
    $kitchens->setNewRevision(FALSE);
    $kitchens->save();
  }
  _indart_site_keep_alias($kitchens, 'ro', '/bucatarii');
  _indart_site_keep_alias($kitchens, 'ru', '/kuhni');

  if (\Drupal::entityTypeManager()->hasDefinition('redirect')) {
    _indart_site_redirect('bucatarii-la-comanda', 'internal:/bucatarii');
    _indart_site_redirect('bucataria-la-comanda', 'internal:/bucatarii');
  }
  return 'Custom furniture and kitchens pages are composed from the prototype.';
}

/**
 * Whether the page already carries the lead-source marker.
 */
function _indart_site_page_has_source(NodeInterface $node, string $source): bool {
  if (!$node->hasField('field_components')) {
    return FALSE;
  }
  foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
    if ($paragraph && $paragraph->hasField('field_lead_source') && (string) $paragraph->get('field_lead_source')->value === $source) {
      return TRUE;
    }
  }
  return FALSE;
}

/**
 * Load a page node from its alias.
 */
function _indart_site_page_by_alias(string $alias): ?NodeInterface {
  $path = \Drupal::service('path_alias.manager')->getPathByAlias($alias, 'ro');
  if (!preg_match('#/node/(\d+)$#', $path, $match)) {
    return NULL;
  }
  $node = Node::load((int) $match[1]);
  return $node instanceof NodeInterface ? $node : NULL;
}

/**
 * Keep one alias for a node and drop the others in that language.
 */
function _indart_site_keep_alias(NodeInterface $node, string $langcode, string $alias): void {
  $path = '/node/' . $node->id();
  $storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  $kept = FALSE;
  foreach ($storage->loadByProperties(['path' => $path, 'langcode' => $langcode]) as $existing) {
    if ((string) $existing->get('alias')->value === $alias && !$kept) {
      $kept = TRUE;
      continue;
    }
    $existing->delete();
  }
  if (!$kept) {
    _indart_site_alias($path, $alias, $langcode);
  }
}

/**
 * Create a path alias when it is missing.
 */
function _indart_site_alias(string $path, string $alias, string $langcode): void {
  $storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  $existing = $storage->loadByProperties(['path' => $path, 'alias' => $alias, 'langcode' => $langcode]);
  if ($existing !== []) {
    return;
  }
  $storage->create(['path' => $path, 'alias' => $alias, 'langcode' => $langcode])->save();
}

/**
 * 301 redirect, skipped when the source already exists.
 */
function _indart_site_redirect(string $source, string $destination, string $language = 'und', string $fragment = ''): void {
  $storage = \Drupal::entityTypeManager()->getStorage('redirect');
  $existing = $storage->loadByProperties([
    'redirect_source__path' => $source,
    'language' => $language,
  ]);
  $targetValue = ['uri' => $destination];
  if ($fragment !== '') {
    $targetValue['options'] = ['fragment' => $fragment];
  }
  if ($existing !== []) {
    foreach ($existing as $redirect) {
      $target = $redirect->get('redirect_redirect')->first();
      $currentFragment = (string) ($target->options['fragment'] ?? '');
      if (!$target || (string) $target->uri !== $destination || $currentFragment !== $fragment || (string) $redirect->language->value !== $language) {
        $redirect->set('redirect_redirect', $targetValue);
        $redirect->set('status_code', 301);
        $redirect->set('language', $language);
        $redirect->save();
      }
    }
    return;
  }
  $storage->create([
    'redirect_source' => $source,
    'redirect_redirect' => $targetValue,
    'status_code' => 301,
    'language' => $language,
  ])->save();
}

/**
 * FAQ category looked up by name.
 */
function _indart_site_faq_term(string $name, string $ru): object {
  return _indart_site_named_term('faq_category', $name, $ru);
}

/**
 * Taxonomy term looked up by vocabulary and name.
 */
function _indart_site_named_term(string $vid, string $name, string $ru): object {
  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $found = $storage->loadByProperties(['vid' => $vid, 'name' => $name]);
  $term = reset($found);
  if (!$term) {
    $term = $storage->create(['vid' => $vid, 'name' => $name]);
    $term->save();
  }
  if ($ru !== '' && method_exists($term, 'hasTranslation') && !$term->hasTranslation('ru')) {
    $term->addTranslation('ru', ['name' => $ru])->save();
  }
  return $term;
}

/**
 * Prototype FAQ nodes for one term. Existing titles are left in place.
 *
 * @param array<int, array{0: string, 1: string, 2: string, 3: string}> $rows
 *   RO question, RO answer, RU question, RU answer.
 */
function _indart_site_faq_set(object $term, array $rows): void {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  foreach ($rows as $weight => $row) {
    $existing = $storage->loadByProperties(['type' => 'faq', 'title' => $row[0]]);
    if ($existing !== []) {
      continue;
    }
    $node = Node::create([
      'type' => 'faq',
      'title' => $row[0],
      'status' => 1,
      'field_answer' => ['value' => '<p>' . $row[1] . '</p>', 'format' => 'basic_html'],
      'field_faq_category' => ['target_id' => $term->id()],
      'field_weight' => $weight,
    ]);
    $node->save();
    $node->addTranslation('ru', [
      'title' => $row[2],
      'status' => 1,
      'field_answer' => ['value' => '<p>' . $row[3] . '</p>', 'format' => 'basic_html'],
    ])->save();
  }
}

/**
 * Kitchen projects for the mosaic, images resolved by URI.
 */
function _indart_site_kitchen_projects(object $term): void {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $images = [
    'public://seed/custom-furniture/images/d6d26a21439913299c79df19136c5e29b56125ca.jpg',
    'public://seed/custom-furniture/images/3671d714696e465543efbb6b9abb32388972fbd3.jpg',
    'public://seed/custom-furniture/images/f5e5aa07c0de3c53a65a8b7f7ad6fc4f5e0b2c4a.jpg',
    'public://seed/custom-furniture/images/846eb4225a28d3d52f6d53528d498262f37da799.jpg',
    'public://seed/media/362318_981395b4b37c4fb88cfba9c5df936841-mv2.png.png',
    'public://seed/custom-furniture/images/eda0895d014cb689ebecdf569c6c4bbe56786442.jpg',
    'public://seed/custom-furniture/images/8599ccb73374d2b16b33417e8909280323ade991.jpg',
  ];
  foreach ($storage->loadByProperties(['type' => 'project']) as $project) {
    if (!$project->hasTranslation('ru')) {
      continue;
    }
    $translation = $project->getTranslation('ru');
    $changed = FALSE;
    foreach (['field_images', 'field_category'] as $fieldName) {
      if ($translation->hasField($fieldName) && $translation->get($fieldName)->isEmpty() && !$project->get($fieldName)->isEmpty()) {
        $translation->set($fieldName, $project->get($fieldName)->getValue());
        $changed = TRUE;
      }
    }
    if ($changed) {
      $translation->save();
    }
  }
  $count = (int) $storage->getQuery()
    ->condition('type', 'project')
    ->condition('field_category.target_id', $term->id())
    ->accessCheck(FALSE)
    ->count()
    ->execute();
  if ($count >= 6) {
    return;
  }
  foreach ($images as $index => $uri) {
    $title = 'Bucătărie ' . ($index + 1);
    if ($storage->loadByProperties(['type' => 'project', 'title' => $title]) !== []) {
      continue;
    }
    $mediaId = _indart_site_media_for_uri($uri, $title);
    if ($mediaId <= 0) {
      \Drupal::logger('indart_site')->warning('Kitchen image file not found: @uri', ['@uri' => $uri]);
      continue;
    }
    $node = Node::create([
      'type' => 'project',
      'title' => $title,
      'status' => 1,
      'field_category' => ['target_id' => $term->id()],
      'field_images' => ['target_id' => $mediaId],
    ]);
    $node->save();
    $translation = $node->addTranslation('ru', ['title' => 'Кухня ' . ($index + 1), 'status' => 1]);
    _indart_site_copy_untranslatable_media($node, $translation);
    $translation->save();
  }
}

/**
 * Copy image and category values onto a translation created without them.
 */
function _indart_site_copy_untranslatable_media(object $source, object $translation): void {
  foreach (['field_images', 'field_category'] as $fieldName) {
    if ($translation->hasField($fieldName) && $translation->get($fieldName)->isEmpty() && $source->hasField($fieldName) && !$source->get($fieldName)->isEmpty()) {
      $translation->set($fieldName, $source->get($fieldName)->getValue());
    }
  }
}

/**
 * Repair kitchen project translations created before the image was copied.
 */
function indart_site_deploy_kitchen_translation_images(): string {
  $fixed = [];
  foreach (\Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['type' => 'project']) as $project) {
    if (!$project->hasTranslation('ru')) {
      continue;
    }
    $translation = $project->getTranslation('ru');
    $before = $translation->get('field_images')->isEmpty();
    _indart_site_copy_untranslatable_media($project, $translation);
    if ($before && !$translation->get('field_images')->isEmpty()) {
      $translation->save();
      $fixed[] = $project->label();
    }
  }
  return $fixed === [] ? 'Kitchen translations already have images.' : 'Copied images onto: ' . implode(', ', $fixed) . '.';
}

/**
 * Eight sections for Mobilier la comandă.
 *
 * @return array<int, array<string, int>>
 *   Paragraph references.
 */
function _indart_site_custom_page_components(object $faqTerm): array {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $media = static fn (string $uri, string $alt): int => _indart_site_media_for_uri($uri, $alt);
  $base = 'public://seed/custom-furniture/images/';
  $hero = _indart_site_save_paragraph('hero_banner', [
    'field_eyebrow' => 'INDART / Mobilier personalizat',
    'field_title' => "Creat pentru\nspațiul tău.",
    'field_subtitle' => 'Mobilier la comandă în Chișinău, gândit după dimensiunile, nevoile și stilul tău. Proiectăm și producem dulapuri, dressinguri, livinguri, mobilier de birou și amenajări pentru spații comerciale.',
    'field_actions' => [
      ['uri' => 'internal:/mobila-la-comanda#mesaj', 'title' => 'Discută proiectul'],
      ['uri' => 'internal:/mobila-la-comanda#solutii', 'title' => 'Descoperă soluțiile'],
    ],
    'field_media' => ['target_id' => $media($base . 'a73ee56d42890a5db128f1f7d03ddd15107d5ae4.png', 'Interior cu mobilier realizat la comandă')],
    'field_items' => [
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Producție proprie'], ['field_label' => 'Собственное производство'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Din 2004'], ['field_label' => 'С 2004 года'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Proiect 3D'], ['field_label' => '3D-проект'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Chișinău, Moldova'], ['field_label' => 'Кишинёв, Молдова'])),
    ],
  ], [
    'field_eyebrow' => 'INDART / Индивидуальная мебель',
    'field_title' => "Создано для\nвашего пространства.",
    'field_subtitle' => 'Мебель на заказ в Кишинёве — по вашим размерам, задачам и стилю. Проектируем и производим шкафы, гардеробные, гостиные, офисную мебель и оснащение коммерческих помещений.',
    'field_actions' => [
      ['uri' => 'internal:/mebel-na-zakaz#mesaj', 'title' => 'Обсудить проект'],
      ['uri' => 'internal:/mebel-na-zakaz#solutii', 'title' => 'Смотреть решения'],
    ],
  ], ['hero_layout' => ['css_class' => '1'], 'hero_lock' => ['css_class' => '1']]);

  $cards = [
    ['01 / Dulapuri', 'Dulapuri la comandă', 'Încorporate, cu uși glisante sau batante', $base . '766bb416e7e6a05e186db1a9258141803b8e8734.jpg', '01 / Шкафы', 'Шкафы на заказ', 'Встроенные, купе или с распашными дверями'],
    ['02 / Dressing', 'Dressinguri', 'Organizare completă pentru haine și accesorii', $base . 'cb06ed4ae9009b45fcd199c10245ed2b4383fa48.jpg', '02 / Гардеробные', 'Гардеробные', 'Полная организация одежды и аксессуаров'],
    ['03 / Living', 'Living și zone TV', 'Biblioteci, comode, pereți TV', $base . 'abe397c0ec0afd2e6d9d3af0ca7e1a95083b8f35.jpg', '03 / Гостиная', 'Гостиные и ТВ-зоны', 'Стеллажи, комоды, ТВ-стены'],
    ['04 / Copii', 'Camera copiilor', 'Paturi, birouri și depozitare care cresc cu ei', $base . '4cd939d57820cd8bc2a689214a18eed0d07a6652.jpg', '04 / Детская', 'Детская комната', 'Кровати, столы и хранение, которые растут вместе с ребёнком'],
    ['05 / Birou', 'Birouri și spații de lucru', 'Acasă sau la firmă', $base . 'd208b0021a5c4c77b36bdc2d1b73acf60ec33e7a.jpg', '05 / Кабинет', 'Кабинеты и рабочие места', 'Дома или в офисе'],
    ['06 / Business', 'HoReCa și comercial', 'Recepții, showroom-uri, cafenele', $base . '33ef297c1f27d1dd183f05eccc25d2e05aa417cf.jpg', '06 / Бизнес', 'HoReCa и коммерция', 'Ресепшн, шоурумы, кафе'],
  ];
  $items = [];
  foreach ($cards as $card) {
    $items[] = _indart_site_ref(_indart_site_save_paragraph('image_card', [
      'field_card_tag' => $card[0],
      'field_card_title' => $card[1],
      'field_card_subtitle' => $card[2],
      'field_card_link' => ['uri' => 'internal:/mobila-la-comanda#mesaj', 'title' => $card[1]],
      'field_card_image_media' => ['target_id' => $media($card[3], $card[1])],
    ], [
      'field_card_tag' => $card[4],
      'field_card_title' => $card[5],
      'field_card_subtitle' => $card[6],
    ]));
  }
  $solutions = _indart_site_save_paragraph('card_grid', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '01 / Ce producem',
      'field_rich_title' => $html('Soluții pentru<br>fiecare spațiu.'),
      'field_section_intro' => $html('<p>Alege o categorie pentru a începe discuția. Fiecare proiect pornește de la funcțiune, proporții și materialele care se potrivesc locuinței tale.</p>'),
    ], [
      'field_eyebrow' => '01 / Что мы делаем',
      'field_rich_title' => $html('Решения для<br>каждого пространства.'),
      'field_section_intro' => $html('<p>Выберите категорию, чтобы начать разговор. Каждый проект начинается с функции, пропорций и материалов, которые подходят вашему дому.</p>'),
    ])),
    'field_items' => $items,
  ], [], ['arrow' => ['css_class' => '1']]);

  $why = _indart_site_save_paragraph('image_text', [
    'field_eyebrow' => '02 / De ce INDART',
    'field_rich_title' => $html('Nu doar mobilier.<br>O soluție pentru tine.'),
    'field_text' => [$html('<p>Un spațiu bun începe cu dimensiuni corecte, un proiect gândit practic și materiale alese pentru utilizarea de zi cu zi. Vezi totul în 3D înainte să pornim producția.</p>')],
    'field_link' => ['uri' => 'internal:/mobila-la-comanda#cum', 'title' => 'Cum lucrăm'],
    'field_image' => ['target_id' => $media($base . '8ce2caf5d451783b4ba482821870a9ceced538fc.webp', 'Proiect 3D pentru mobilier la comandă')],
    'field_facts' => [
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_number' => '2004', 'field_label' => 'anul fondării'], ['field_number' => '2004', 'field_label' => 'год основания'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_number' => 'Proprie', 'field_label' => 'producție și montaj, fără intermediari'], ['field_number' => 'Своё', 'field_label' => 'производство и сборка, без посредников'])),
    ],
  ], [
    'field_eyebrow' => '02 / Почему INDART',
    'field_rich_title' => $html('Не просто мебель.<br>Решение для вас.'),
    'field_text' => [$html('<p>Хорошее пространство начинается с точных размеров, практичного проекта и материалов для ежедневной жизни. Вы видите всё в 3D до начала производства.</p>')],
    'field_link' => ['uri' => 'internal:/mebel-na-zakaz#cum', 'title' => 'Как мы работаем'],
  ], ['background' => ['css_class' => '2'], 'facts_scale' => ['css_class' => '1']]);

  $mosaicItems = [
    [$base . '8cc0a6ffd62ea71b29d46a4147d0796377216a10.png', 'PROIECT 3D', '3D-ПРОЕКТ'],
    [$base . 'e1e3c75fdde722900cccfa37c088307c3b0a4a63.jpg', 'LIVING', 'ГОСТИНАЯ'],
    [$base . '22fe60a7bd3ea5a0305f96e22972420331e5f9af.png', 'PROIECT 3D', '3D-ПРОЕКТ'],
    [$base . '0265e90a2e8232d136390144d97d5d286138ba59.jpg', 'DRESSING', 'ГАРДЕРОБНАЯ'],
    [$base . 'ca1d1d6632199e79596c87636e55aa407f41387d.jpg', 'COMERCIAL', 'КОММЕРЦИЯ'],
  ];
  $mosaic = [];
  foreach ($mosaicItems as $item) {
    $id = $media($item[0], 'Proiect INDART');
    if ($id > 0) {
      _indart_site_media_caption($id, $item[1], $item[2]);
      $mosaic[] = ['target_id' => $id];
    }
  }
  $inspiration = _indart_site_save_paragraph('image_grid', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '03 / Inspirație',
      'field_rich_title' => $html('Spații care<br>inspiră.'),
      'field_section_intro' => $html('<p>Randări și proiecte reale realizate pentru clienții noștri.</p>'),
      'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Vezi portofoliul'],
    ], [
      'field_eyebrow' => '03 / Вдохновение',
      'field_rich_title' => $html('Пространства,<br>которые вдохновляют.'),
      'field_section_intro' => $html('<p>Визуализации и реальные проекты для наших клиентов.</p>'),
      'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Смотреть портфолио'],
    ])),
    'field_images' => $mosaic,
  ], [], ['grid_layout' => ['css_class' => '1']]);

  $steps = [
    ['01 / DISCUȚIE', "Ne spui ce\nai nevoie.", 'Dimensiuni, fotografii, stil și buget — în showroom sau online.', '01 / РАЗГОВОР', "Вы рассказываете,\nчто нужно.", 'Размеры, фото, стиль и бюджет — в шоуруме или онлайн.'],
    ['02 / PROIECT', "Gândim\nsoluția.", 'Măsurători la fața locului și proiect 3D cu materialele alese.', '02 / ПРОЕКТ', "Продумываем\nрешение.", 'Замер на месте и 3D-проект с выбранными материалами.'],
    ['03 / PRODUCȚIE', "Realizăm\nmobilierul.", 'Fabrica proprie INDART, control la fiecare etapă.', '03 / ПРОИЗВОДСТВО', "Изготавливаем\nмебель.", 'Собственная фабрика INDART, контроль на каждом этапе.'],
    ['04 / MONTAJ', "Montăm și\nverificăm.", 'Echipa noastră montează și predă proiectul, cu garanție.', '04 / СБОРКА', "Собираем\nи проверяем.", 'Наша команда собирает и сдаёт проект с гарантией.'],
  ];
  $stepItems = [];
  foreach ($steps as $step) {
    $stepItems[] = _indart_site_ref(_indart_site_save_paragraph('accordion_step_item', [
      'field_step_label' => $step[0],
      'field_title' => $step[1],
      'field_text' => $html('<p>' . $step[2] . '</p>'),
    ], [
      'field_step_label' => $step[3],
      'field_title' => $step[4],
      'field_text' => $html('<p>' . $step[5] . '</p>'),
    ]));
  }
  $process = _indart_site_save_paragraph('accordion_steps', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '04 / Cum lucrăm',
      'field_rich_title' => $html('De la idee<br>la montaj.'),
      'field_section_intro' => $html('<p>Un parcurs clar, de la primele dimensiuni până la mobilierul instalat în spațiul tău.</p>'),
    ], [
      'field_eyebrow' => '04 / Как мы работаем',
      'field_rich_title' => $html('От идеи<br>до сборки.'),
      'field_section_intro' => $html('<p>Понятный путь — от первых размеров до мебели, установленной в вашем пространстве.</p>'),
    ])),
    'field_items' => $stepItems,
  ], [], ['background' => ['css_class' => '3']]);

  $band = _indart_site_save_paragraph('cta_banner', [
    'field_eyebrow' => 'Direcție separată · INDART',
    'field_title' => "Cauți o bucătărie\nla comandă?",
    'field_link' => ['uri' => 'internal:/bucatarii', 'title' => 'Descoperă bucătăriile'],
  ], [
    'field_eyebrow' => 'Отдельное направление · INDART',
    'field_title' => "Ищете кухню\nна заказ?",
    'field_link' => ['uri' => 'internal:/kuhni', 'title' => 'Смотреть кухни'],
  ], ['layout' => ['css_class' => '3'], 'background' => ['css_class' => '4'], 'eyebrow_space' => ['css_class' => '1']]);

  $faq = _indart_site_save_paragraph('views_block', [
    'field_view_machine_name' => 'faq',
    'field_view_display_id' => 'block_by_group',
    'field_view_argument' => ['target_id' => $faqTerm->id()],
    'field_eyebrow' => '05 / Întrebări frecvente',
    'field_title' => "Bine\nde știut.",
  ], [
    'field_eyebrow' => '05 / Частые вопросы',
    'field_title' => "Полезно\nзнать.",
  ]);

  $form = _indart_site_save_paragraph('lead_form', [
    'field_eyebrow' => '06 / Despre proiectul tău',
    'field_title' => "Hai să vorbim\ndespre spațiul tău.",
    'field_lead' => $html('<p>Spune-ne ce mobilier îți dorești, unde va fi amplasat și ce dimensiuni aproximative are spațiul.</p>'),
    'field_form_title' => 'Solicită o ofertă',
    'field_webform' => ['target_id' => 'calcul_pret'],
    'field_lead_source' => 'mobilier_la_comanda',
  ], [
    'field_eyebrow' => '06 / О вашем проекте',
    'field_title' => "Давайте поговорим\nо вашем пространстве.",
    'field_lead' => $html('<p>Расскажите, какая мебель нужна, где она будет стоять и какие у помещения примерные размеры.</p>'),
    'field_form_title' => 'Запросить предложение',
  ], ['background' => ['css_class' => '2']]);

  return array_map('_indart_site_ref', [$hero, $solutions, $why, $inspiration, $process, $band, $faq, $form]);
}

/**
 * Eight sections for Bucătării.
 *
 * @return array<int, array<string, int>>
 *   Paragraph references.
 */
function _indart_site_kitchen_page_components(object $faqTerm, object $space): array {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $media = static fn (string $uri, string $alt): int => _indart_site_media_for_uri($uri, $alt);
  $base = 'public://seed/custom-furniture/images/';
  $hero = _indart_site_save_paragraph('hero_banner', [
    'field_eyebrow' => 'INDART / Bucătării la comandă',
    'field_title' => "Bucătăria\nîncepe cu *tine.*",
    'field_subtitle' => 'O bucătărie trebuie să se potrivească spațiului, ritmului și obiceiurilor tale. Proiectăm și realizăm mobilier personalizat, de la prima idee până la montaj.',
    'field_actions' => [
      ['uri' => 'internal:/bucatarii#mesaj', 'title' => 'Discută proiectul'],
      ['uri' => 'internal:/bucatarii#configuratii', 'title' => 'Explorează soluțiile'],
    ],
    'field_media' => ['target_id' => $media($base . '3671d714696e465543efbb6b9abb32388972fbd3.jpg', 'Bucătărie la comandă INDART')],
    'field_items' => [
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Proiectare'], ['field_label' => 'Проект'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Producție'], ['field_label' => 'Производство'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Montaj'], ['field_label' => 'Сборка'])),
      _indart_site_ref(_indart_site_save_paragraph('stat_item', ['field_label' => 'Din 2004'], ['field_label' => 'С 2004 года'])),
    ],
  ], [
    'field_eyebrow' => 'INDART / Кухни на заказ',
    'field_title' => "Кухня\nначинается *с вас.*",
    'field_subtitle' => 'Кухня должна подходить пространству, ритму и привычкам. Проектируем и производим индивидуальную мебель — от первой идеи до сборки.',
    'field_actions' => [
      ['uri' => 'internal:/kuhni#mesaj', 'title' => 'Обсудить проект'],
      ['uri' => 'internal:/kuhni#configuratii', 'title' => 'Смотреть решения'],
    ],
  ], ['hero_layout' => ['css_class' => '1'], 'hero_fit' => ['css_class' => '1']]);

  $layouts = [
    ['Bucătărie liniară', 'Ideală pentru spații înguste sau open-space: totul pe un singur perete, cu circulație liberă.', $base . 'eda0895d014cb689ebecdf569c6c4bbe56786442.jpg', 'Прямая кухня', 'Идеальна для узких помещений и open-space: всё вдоль одной стены, проход свободен.'],
    ['Bucătărie pe colț (în L)', 'Folosește două pereți și creează un triunghi de lucru confortabil între chiuvetă, plită și frigider.', $base . 'f5e5aa07c0de3c53a65a8b7f7ad6fc4f5e0b2c4a.jpg', 'Угловая кухня (Г-образная)', 'Использует две стены и создаёт удобный рабочий треугольник между мойкой, плитой и холодильником.'],
    ['Cu insulă sau în U', 'Pentru bucătării mari: suprafață de lucru generoasă, depozitare dublă și loc pentru masă.', $base . 'd6d26a21439913299c79df19136c5e29b56125ca.jpg', 'С островом или П-образная', 'Для больших кухонь: просторная рабочая поверхность, двойное хранение и место для стола.'],
  ];
  $layoutItems = [];
  foreach ($layouts as $layout) {
    $layoutItems[] = _indart_site_ref(_indart_site_save_paragraph('accordion_gallery_item', [
      'field_title' => $layout[0],
      'field_text' => $html('<p>' . $layout[1] . '</p>'),
      'field_gallery' => ['target_id' => $media($layout[2], $layout[0])],
    ], [
      'field_title' => $layout[3],
      'field_text' => $html('<p>' . $layout[4] . '</p>'),
    ]));
  }
  $configurations = _indart_site_save_paragraph('accordion_gallery', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '01 / Planificare',
      'field_rich_title' => $html('Fiecare spațiu<br>are o soluție.'),
      'field_section_intro' => $html('<p>Configurația potrivită se stabilește în funcție de cameră, circulație, depozitare și electrocasnice.</p>'),
    ], [
      'field_eyebrow' => '01 / Планировка',
      'field_rich_title' => $html('У каждого пространства<br>своё решение.'),
      'field_section_intro' => $html('<p>Подходящая планировка зависит от комнаты, проходов, хранения и бытовой техники.</p>'),
    ])),
    'field_items' => $layoutItems,
  ], [], ['gallery_layout' => ['css_class' => '1'], 'anchor' => ['html_id' => 'configuratii']]);

  $editorial = _indart_site_save_paragraph('image_text', [
    'field_eyebrow' => '02 / Design cu sens',
    'field_rich_title' => $html('Mai mult decât<br><em>mobilier.</em>'),
    'field_text' => [$html('<p>Bucătăria este locul în care începe ziua și în care se adună oamenii. De aceea desenăm mai întâi funcționalitatea, apoi alegem proporțiile, fronturile și detaliile care o fac a ta.</p>')],
    'field_link' => ['uri' => 'internal:/bucatarii#mesaj', 'title' => 'Discută proiectul'],
    'field_image' => ['target_id' => $media($base . '8599ccb73374d2b16b33417e8909280323ade991.jpg', 'Detaliu de bucătărie')],
    'field_stat_value' => '20+',
    'field_stat_label' => 'ANI DE EXPERIENȚĂ',
  ], [
    'field_eyebrow' => '02 / Дизайн со смыслом',
    'field_rich_title' => $html('Больше чем<br><em>мебель.</em>'),
    'field_text' => [$html('<p>Кухня — место, где начинается день и собираются близкие. Поэтому сначала мы продумываем функциональность, а затем выбираем пропорции, фасады и детали, которые делают её вашей.</p>')],
    'field_link' => ['uri' => 'internal:/kuhni#mesaj', 'title' => 'Обсудить проект'],
    'field_stat_value' => '20+',
    'field_stat_label' => 'ЛЕТ ОПЫТА',
  ], ['layout' => ['css_class' => '1'], 'background' => ['css_class' => '3'], 'lead_tone' => ['css_class' => '1']]);

  $materials = [
    ['01 / FRONTURI', 'Textură și culoare.', 'MDF vopsit mat sau lucios, furnir, PAL texturat.', $base . '8599ccb73374d2b16b33417e8909280323ade991.jpg', '01 / ФАСАДЫ', 'Фактура и цвет.', 'Крашеный МДФ — матовый или глянцевый, шпон, текстурное ЛДСП.'],
    ['02 / BLATURI', 'Suprafața de lucru.', 'Piatră artificială, ceramică, HPL — rezistente la zi cu zi.', $base . 'f5e5aa07c0de3c53a65a8b7f7ad6fc4f5e0b2c4a.jpg', '02 / СТОЛЕШНИЦЫ', 'Рабочая поверхность.', 'Искусственный камень, керамика, HPL — для ежедневной нагрузки.'],
    ['03 / FERONERIE', 'Confort invizibil.', 'Sertare cu închidere lină, organizatoare, iluminare LED.', $base . '846eb4225a28d3d52f6d53528d498262f37da799.jpg', '03 / ФУРНИТУРА', 'Незаметный комфорт.', 'Ящики с доводчиками, органайзеры, LED-подсветка.'],
  ];
  $materialItems = [];
  foreach ($materials as $item) {
    $materialItems[] = _indart_site_ref(_indart_site_save_paragraph('image_card', [
      'field_card_kicker' => $item[0],
      'field_card_title' => $item[1],
      'field_card_subtitle' => $item[2],
      'field_card_image_media' => ['target_id' => $media($item[3], $item[1])],
    ], [
      'field_card_kicker' => $item[4],
      'field_card_title' => $item[5],
      'field_card_subtitle' => $item[6],
    ]));
  }
  $materialGrid = _indart_site_save_paragraph('card_grid', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '03 / Materiale și detalii',
      'field_rich_title' => $html('Aspectul contează.<br>Detaliile și mai mult.'),
      'field_section_intro' => $html('<p>Combinăm fronturi, blaturi și feronerie pentru stilul și bugetul tău. Selecția o facem împreună, cu mostre reale.</p>'),
    ], [
      'field_eyebrow' => '03 / Материалы и детали',
      'field_rich_title' => $html('Внешний вид важен.<br>Детали — ещё важнее.'),
      'field_section_intro' => $html('<p>Сочетаем фасады, столешницы и фурнитуру под ваш стиль и бюджет. Выбираем вместе, по реальным образцам.</p>'),
    ])),
    'field_items' => $materialItems,
  ]);

  $kitchenSteps = [
    ['01 / DISCUȚIE', "Ne spui ce\nai nevoie.", 'Dimensiuni, fotografii, obiceiuri și electrocasnicele dorite.', '01 / РАЗГОВОР', "Вы рассказываете,\nчто нужно.", 'Размеры, фото, привычки и нужная бытовая техника.'],
    ['02 / PROIECT', "Gândim\nsoluția.", 'Măsurători, configurație, proiect 3D și ofertă detaliată.', '02 / ПРОЕКТ', "Продумываем\nрешение.", 'Замер, планировка, 3D-проект и подробное предложение.'],
    ['03 / PRODUCȚIE', "Realizăm\nmobilierul.", 'În fabrica INDART, cu materialele alese de tine.', '03 / ПРОИЗВОДСТВО', "Изготавливаем\nмебель.", 'На фабрике INDART, из выбранных вами материалов.'],
    ['04 / MONTAJ', "Totul prinde\nformă.", 'Montaj, reglaje și integrarea tehnicii — gata de gătit.', '04 / СБОРКА', "Всё обретает\nформу.", 'Сборка, регулировка и встраивание техники — можно готовить.'],
  ];
  $stepItems = [];
  foreach ($kitchenSteps as $step) {
    $stepItems[] = _indart_site_ref(_indart_site_save_paragraph('accordion_step_item', [
      'field_step_label' => $step[0],
      'field_title' => $step[1],
      'field_text' => $html('<p>' . $step[2] . '</p>'),
    ], [
      'field_step_label' => $step[3],
      'field_title' => $step[4],
      'field_text' => $html('<p>' . $step[5] . '</p>'),
    ]));
  }
  $process = _indart_site_save_paragraph('accordion_steps', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '04 / Cum lucrăm',
      'field_rich_title' => $html('De la prima schiță<br>la prima cafea.'),
      'field_section_intro' => $html('<p>Un proces clar, ca să știi mereu ce urmează și când se iau deciziile importante.</p>'),
    ], [
      'field_eyebrow' => '04 / Как мы работаем',
      'field_rich_title' => $html('От первого эскиза<br>до первой чашки кофе.'),
      'field_section_intro' => $html('<p>Понятный процесс: вы всегда знаете, что дальше и когда принимаются важные решения.</p>'),
    ])),
    'field_items' => $stepItems,
  ], [], ['background' => ['css_class' => '2']]);

  $galleryUris = [
    $base . 'd6d26a21439913299c79df19136c5e29b56125ca.jpg',
    $base . '3671d714696e465543efbb6b9abb32388972fbd3.jpg',
    $base . 'f5e5aa07c0de3c53a65a8b7f7ad6fc4f5e0b2c4a.jpg',
    $base . '846eb4225a28d3d52f6d53528d498262f37da799.jpg',
    'public://seed/media/362318_981395b4b37c4fb88cfba9c5df936841-mv2.png.png',
  ];
  $galleryImages = [];
  foreach ($galleryUris as $uri) {
    $id = $media($uri, 'Bucătărie realizată de INDART');
    if ($id > 0) {
      $galleryImages[] = ['target_id' => $id];
    }
  }
  $gallery = _indart_site_save_paragraph('image_grid', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '05 / Inspirație',
      'field_rich_title' => $html('Bucătării care<br>dau idei.'),
      'field_section_intro' => $html('<p>De la compoziții simple până la spații cu insulă — câteva bucătării realizate de INDART.</p>'),
    ], [
      'field_eyebrow' => '05 / Вдохновение',
      'field_rich_title' => $html('Кухни, которые<br>дают идеи.'),
      'field_section_intro' => $html('<p>От простых композиций до пространств с островом — несколько кухонь от INDART.</p>'),
    ])),
    'field_images' => $galleryImages,
  ], [], ['grid_layout' => ['css_class' => '1'], 'mosaic_captions' => ['css_class' => '1']]);
  $faq = _indart_site_save_paragraph('views_block', [
    'field_view_machine_name' => 'faq',
    'field_view_display_id' => 'block_by_group',
    'field_view_argument' => ['target_id' => $faqTerm->id()],
    'field_eyebrow' => '06 / Întrebări frecvente',
    'field_title' => "Ce e bine\nsă știi.",
    'field_intro' => $html('<p>Răspunsuri scurte, utile înainte de primul contact.</p>'),
  ], [
    'field_eyebrow' => '06 / Частые вопросы',
    'field_title' => "Что полезно\nзнать.",
    'field_intro' => $html('<p>Короткие ответы, которые пригодятся до первого звонка.</p>'),
  ], ['background' => ['css_class' => '2']]);
  $form = _indart_site_save_paragraph('lead_form', [
    'field_eyebrow' => '07 / Începe proiectul',
    'field_title' => "Hai să desenăm\nbucătăria ta.",
    'field_lead' => $html('<p>Spune-ne ce îți dorești. Dacă nu știi exact, începem împreună de la ce ai deja.</p>'),
    'field_form_title' => 'Solicită o consultație',
    'field_webform' => ['target_id' => 'bucatarie'],
    'field_lead_source' => 'bucatarii',
  ], [
    'field_eyebrow' => '07 / Начать проект',
    'field_title' => "Давайте нарисуем\nвашу кухню.",
    'field_lead' => $html('<p>Расскажите, что хотите. Если пока не знаете точно — начнём вместе с того, что уже есть.</p>'),
    'field_form_title' => 'Запросить консультацию',
  ], ['form_title' => ['css_class' => '1']]);

  return array_map('_indart_site_ref', [$hero, $configurations, $editorial, $materialGrid, $process, $gallery, $faq, $form]);
}

/**
 * Save a paragraph and its Russian translation.
 *
 * @param array<string, mixed> $values
 *   Default-language values.
 * @param array<string, mixed> $ru
 *   Russian overrides.
 * @param array<string, mixed> $behavior
 *   Style-option values.
 */
function _indart_site_save_paragraph(string $type, array $values, array $ru = [], array $behavior = []): Paragraph {
  $paragraph = Paragraph::create(['type' => $type] + $values);
  if ($behavior !== []) {
    $paragraph->setAllBehaviorSettings(['style_options' => $behavior]);
  }
  $paragraph->save();
  if ($ru !== []) {
    $translation = $paragraph->addTranslation('ru', ['type' => $type] + $ru);
    foreach (['field_image', 'field_media', 'field_card_image_media', 'field_images'] as $fieldName) {
      if ($translation->hasField($fieldName) && $translation->get($fieldName)->isEmpty() && !$paragraph->get($fieldName)->isEmpty()) {
        $translation->set($fieldName, $paragraph->get($fieldName)->getValue());
      }
    }
    $translation->save();
  }
  return $paragraph;
}

/**
 * Paragraph reference for an entity-reference-revisions field.
 *
 * @return array{target_id: int|string, target_revision_id: int|string}
 *   Reference value.
 */
function _indart_site_ref(Paragraph $paragraph): array {
  return [
    'target_id' => $paragraph->id(),
    'target_revision_id' => $paragraph->getRevisionId(),
  ];
}

/**
 * Open a gap above the homepage film. Only the existing paragraph's behavior.
 */
function indart_site_deploy_film_space(): string {
  $paragraph = \Drupal::service('entity.repository')->loadEntityByUuid('paragraph', '4e8d65dd-cc8d-44b7-8c45-0bd4f3125434');
  if (!$paragraph || $paragraph->bundle() !== 'hero_video') {
    return 'Homepage film paragraph was not found.';
  }
  $paragraph = $paragraph->getUntranslated();
  $settings = $paragraph->getAllBehaviorSettings();
  $settings['style_options']['film_space']['css_class'] = '2';
  $paragraph->setAllBehaviorSettings($settings);
  $paragraph->setNewRevision(FALSE);
  $paragraph->save();
  return 'Homepage film uses the M space above.';
}

/**
 * Dormitor demo: tab weights, Set Milana, Venezia first with badges.
 */
function indart_site_deploy_dormitor_demo(): string {
  $weights = [
    'Seturi' => 0,
    'Paturi' => 1,
    'Paturi single' => 2,
    'Saltele' => 3,
    'Dulapuri' => 4,
  ];
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree('category', 2, 1, TRUE);
  foreach ($terms as $term) {
    $name = (string) $term->label();
    if (!isset($weights[$name]) || (int) $term->getWeight() === $weights[$name]) {
      continue;
    }
    $term->setWeight($weights[$name]);
    $term->save();
  }

  $milana = Node::load(5);
  if ($milana instanceof NodeInterface) {
    $milana = $milana->getUntranslated();
    $milana->setTitle('Milana');
    if ($milana->hasField('field_kicker')) {
      $milana->set('field_kicker', 'set de dormitor');
    }
    $milana->set('field_category', [['target_id' => 26]]);
    $milana->set('field_weight', 5);
    $mediaId = _indart_site_media_for_uri('public://seed/37249d8169ff-362318_acd375ad8d8a41ee9222213d303f4af4-mv2.jpg', 'Set de dormitor Milana');
    if ($mediaId > 0 && $milana->hasField('field_hero_image')) {
      $milana->set('field_hero_image', ['target_id' => $mediaId]);
    }
    foreach ($milana->get('field_variants')->referencedEntities() as $variant) {
      $source = $variant->getUntranslated();
      $source->set('field_price', '12950');
      if ($source->hasTranslation('ru')) {
        $source->getTranslation('ru')->set('field_price', '12950');
      }
      $source->setNewRevision(FALSE);
      $source->save();
      break;
    }
    $ru = $milana->hasTranslation('ru') ? $milana->getTranslation('ru') : $milana->addTranslation('ru');
    $ru->setTitle('Милана');
    if ($ru->hasField('field_kicker')) {
      $ru->set('field_kicker', 'спальный гарнитур');
    }
    if ($milana->hasField('path')) {
      $milana->set('path', ['pathauto' => 1]);
    }
    $milana->setNewRevision(FALSE);
    $milana->save();
  }

  $venezia = Node::load(4);
  if ($venezia instanceof NodeInterface) {
    $venezia->set('field_weight', 0);
    $venezia->set('field_badge', 'bestseller');
    $venezia->setNewRevision(FALSE);
    $venezia->save();
  }
  $corina = Node::load(152);
  if ($corina instanceof NodeInterface) {
    $corina->set('field_badge', 'nou');
    $corina->setNewRevision(FALSE);
    $corina->save();
  }

  $dormitor = [2];
  foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree('category', 2) as $child) {
    $dormitor[] = (int) $child->tid;
  }
  $nids = \Drupal::entityTypeManager()->getStorage('node')->getQuery()
    ->condition('type', 'product')
    ->condition('field_category.target_id', $dormitor, 'IN')
    ->accessCheck(FALSE)
    ->execute();
  foreach (Node::loadMultiple($nids) as $product) {
    if ((int) $product->id() === 4) {
      continue;
    }
    $weight = $product->get('field_weight')->value;
    if ($weight === NULL || $weight === '') {
      $product->set('field_weight', 10);
      $product->setNewRevision(FALSE);
      $product->save();
    }
  }
  return 'Dormitor tabs, Set Milana and the recommended order are set.';
}

/**
 * Venezia matches the prototype: short lead and the six gallery frames.
 */
function indart_site_deploy_venezia_page(): string {
  $node = Node::load(4);
  if (!$node instanceof NodeInterface) {
    return 'Venezia is not on this site.';
  }
  $leads = [
    'ro' => 'Pat elegant cu efect de plutire, pe picioare înalte. Tăblia moale asigură confort, iar spațiul de sub pat face curățenia ușoară — inclusiv pentru robotul aspirator.',
    'ru' => 'Элегантная кровать с эффектом парения на высоких ножках. Мягкое изголовье даёт комфорт, а пространство под кроватью облегчает уборку — даже для робота-пылесоса.',
  ];
  foreach ($leads as $langcode => $lead) {
    $translation = $langcode === 'ro'
      ? $node
      : ($node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node->addTranslation($langcode));
    foreach (['field_lead', 'field_intro'] as $fieldName) {
      if (!$translation->hasField($fieldName)) {
        continue;
      }
      $format = (string) ($translation->get($fieldName)->format ?? '');
      $translation->set($fieldName, $format !== ''
        ? ['value' => '<p>' . $lead . '</p>', 'format' => $format]
        : $lead);
    }
  }
  $frames = [
    'public://seed/dd5c8d0ff63f-362318_372663ebc2ad470d9e5797dbea2475a5-mv2.jpg',
    'public://seed/41be5830f0f0-362318_7094b6aa6bca4c42b22d5eca45234541-mv2.jpg',
    'public://seed/430236bb6451-362318_d6aaba88a83941b083d40bc7da64aff0-mv2.jpg',
    'public://seed/50e43d02ed8c-362318_d81cc153db53400ea333f1de6ba1e6f2-mv2.jpg',
    'public://seed/9ba8e3591035-362318_18c4e5d841444219ab297f979e24ce98-mv2.jpg',
    'public://seed/d5aa9be09ff2-362318_570012a5f566476f8de6559be2666bbd-mv2.jpg',
  ];
  $targets = [];
  foreach ($frames as $uri) {
    $mediaId = _indart_site_media_for_uri($uri, 'Venezia');
    if ($mediaId > 0) {
      $targets[] = ['target_id' => $mediaId];
    }
  }
  if (count($targets) === 6 && $node->hasField('field_gallery')) {
    $node->set('field_gallery', $targets);
  }
  $node->setNewRevision(FALSE);
  $node->save();
  return 'Venezia lead and gallery match the prototype (' . count($targets) . ' frames).';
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

/**
 * Unpublish the old kitchen page, free its alias, and build the studio pages.
 */
function indart_site_deploy_studio_pages(): string {
  _indart_site_retire_foreign_alias('/bucataria-la-comanda', '/bucatarii');
  _indart_site_retire_foreign_alias('/bucatarii-la-comanda', '/bucatarii');
  _indart_site_retire_foreign_alias('/kukhnya-na-zakaz', '/kuhni', 'ru');
  _indart_site_retire_foreign_alias('/kukhni-na-zakaz', '/kuhni', 'ru');
  _indart_site_drop_foreign_alias('/kuhni', '/bucatarii');
  _indart_site_retarget_kitchens_footer();
  _indart_site_portfolio_projects();
  _indart_site_sync_showrooms();

  $about = _indart_site_node_by_uuid('b0ccc40e-cb5c-4eda-8003-5216dc72b58b');
  $contact = _indart_site_node_by_uuid('6c0bc2f7-00a7-4fff-8fb9-ca472b994eae');
  if (!$about instanceof NodeInterface || !$contact instanceof NodeInterface) {
    return 'About or contact page was not found.';
  }
  _indart_site_fill_page($about, 'Despre noi', 'О нас', '/despre-noi', '/o-nas', _indart_site_about_ready($about) ? [] : _indart_site_about_components());
  _indart_site_fill_page($contact, 'Contacte', 'Контакты', '/contacte', '/kontakty', _indart_site_contact_ready($contact) ? [] : _indart_site_contact_components());

  $portfolio = _indart_site_page_by_alias('/portofoliu');
  if (!$portfolio instanceof NodeInterface) {
    $portfolio = Node::create([
      'type' => $about->bundle(),
      'title' => 'Portofoliu',
      'status' => 1,
      'langcode' => 'ro',
    ]);
  }
  _indart_site_fill_page($portfolio, 'Portofoliu', 'Портфолио', '/portofoliu', '/portfolio', _indart_site_page_has_display($portfolio, 'block_portfolio') ? [] : _indart_site_portfolio_components());
  $kitchens = _indart_site_page_by_alias('/bucatarii');
  if ($kitchens instanceof NodeInterface) {
    _indart_site_keep_alias($kitchens, 'ro', '/bucatarii');
    _indart_site_keep_alias($kitchens, 'ru', '/kuhni');
  }
  return 'Old kitchen URL retired. Portfolio, about and contact pages are composed.';
}

/**
 * Unpublish a node that owns an alias the new page needs, then 301 it.
 */
function _indart_site_retire_foreign_alias(string $alias, string $destination, string $language = 'und'): void {
  _indart_site_drop_foreign_alias($alias, $destination);
  _indart_site_redirect(ltrim($alias, '/'), 'internal:' . $destination, $language);
}

/**
 * Delete an alias that belongs to a node other than the canonical page.
 */
function _indart_site_drop_foreign_alias(string $alias, string $canonicalAlias): void {
  $canonical = _indart_site_page_by_alias($canonicalAlias);
  $storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  foreach ($storage->loadByProperties(['alias' => $alias]) as $item) {
    $path = (string) $item->get('path')->value;
    if ($canonical instanceof NodeInterface && $path === '/node/' . $canonical->id()) {
      continue;
    }
    if (preg_match('#/node/(\d+)$#', $path, $match) === 1) {
      $node = Node::load((int) $match[1]);
      if ($node instanceof NodeInterface) {
        $node = $node->getUntranslated();
        if ($node->hasField('path')) {
          $node->set('path', ['pathauto' => 0, 'alias' => '']);
        }
        $node->setUnpublished();
        foreach ($node->getTranslationLanguages() as $language) {
          $node->getTranslation($language->getId())->setUnpublished();
        }
        $node->setNewRevision(FALSE);
        $node->save();
        foreach ($storage->loadByProperties(['path' => '/node/' . $node->id()]) as $owned) {
          if ((string) $owned->get('alias')->value === $alias) {
            $owned->delete();
          }
        }
      }
    }
    if ($item->id() && $storage->load($item->id())) {
      $item->delete();
    }
  }
}

/**
 * Point the services footer link at the kitchens page.
 */
function _indart_site_retarget_kitchens_footer(): void {
  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  foreach ($storage->loadByProperties(['menu_name' => 'indart_footer_2']) as $link) {
    if (!$link instanceof MenuLinkContentInterface) {
      continue;
    }
    $link = $link->getUntranslated();
    $title = mb_strtolower((string) $link->getTitle());
    if (!str_contains($title, 'comand')) {
      continue;
    }
    if (!str_contains($title, 'bucăt') && !str_contains($title, 'bucat')) {
      continue;
    }
    $link->set('title', 'Bucătării la comandă');
    $link->set('link', ['uri' => 'internal:/bucatarii', 'title' => '']);
    $link->save();
    if ($link->hasTranslation('ru')) {
      $translation = $link->getTranslation('ru');
      $translation->set('title', 'Кухни на заказ');
      $translation->set('link', ['uri' => 'internal:/bucatarii', 'title' => '']);
      $translation->save();
    }
  }
}

/**
 * Load a node by UUID.
 */
function _indart_site_node_by_uuid(string $uuid): ?NodeInterface {
  $node = \Drupal::service('entity.repository')->loadEntityByUuid('node', $uuid);
  return $node instanceof NodeInterface ? $node->getUntranslated() : NULL;
}

/**
 * Replace page components when a new list is given, and keep both aliases.
 *
 * @param array<int, array{target_id: int|string, target_revision_id: int|string}> $components
 *   Paragraph references. Empty leaves the current components in place.
 */
function _indart_site_fill_page(NodeInterface $node, string $title, string $ruTitle, string $alias, string $ruAlias, array $components): void {
  $node = $node->getUntranslated();
  $node->setTitle($title);
  $node->setPublished();
  if ($components !== []) {
    $node->set('field_components', $components);
  }
  $node->setNewRevision(FALSE);
  $node->save();
  if (!$node->hasTranslation('ru')) {
    $node->addTranslation('ru', ['title' => $ruTitle]);
  }
  $translation = $node->getTranslation('ru');
  $translation->setTitle($ruTitle);
  $translation->setPublished();
  $definition = $node->getFieldDefinition('field_components');
  if ($definition && $definition->isTranslatable() && $translation->get('field_components')->isEmpty()) {
    $translation->set('field_components', $node->get('field_components')->getValue());
  }
  $translation->setNewRevision(FALSE);
  $translation->save();
  _indart_site_keep_alias($node, 'ro', $alias);
  _indart_site_keep_alias($node, 'ru', $ruAlias);
}

/**
 * Whether a page already embeds a view display.
 */
function _indart_site_page_has_display(NodeInterface $node, string $display): bool {
  if (!$node->hasField('field_components')) {
    return FALSE;
  }
  foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
    if ($paragraph->bundle() === 'views_block' && (string) $paragraph->get('field_view_display_id')->value === $display) {
      return TRUE;
    }
  }
  return FALSE;
}

/**
 * About page is already the prototype composition.
 */
function _indart_site_about_ready(NodeInterface $node): bool {
  if (!$node->hasField('field_components')) {
    return FALSE;
  }
  foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
    if ($paragraph->bundle() === 'icon_grid' && (string) $paragraph->get('field_grid_variant')->value === 'timeline') {
      return TRUE;
    }
  }
  return FALSE;
}

/**
 * Contact page already carries the contact lead source.
 */
function _indart_site_contact_ready(NodeInterface $node): bool {
  if (!$node->hasField('field_components')) {
    return FALSE;
  }
  foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
    if ($paragraph->bundle() === 'lead_form' && (string) $paragraph->get('field_lead_source')->value === 'contacte') {
      return TRUE;
    }
  }
  return FALSE;
}

/**
 * Demo projects for every portfolio space type. Existing titles are kept.
 */
function _indart_site_portfolio_projects(): void {
  $found = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties([
    'type' => 'project',
    'title' => 'Bucătărie cu insulă',
  ]);
  if ($found !== []) {
    return;
  }
  $base = 'public://seed/custom-furniture/images/';
  $terms = [
    'bucatarii' => _indart_site_weighted_term('Bucătării', 'Кухни', 0),
    'living' => _indart_site_weighted_term('Living', 'Гостиные', 1),
    'dormitor' => _indart_site_weighted_term('Dormitor', 'Спальни', 2),
    'dressing' => _indart_site_weighted_term('Dressing', 'Гардеробные', 3),
    'comercial' => _indart_site_weighted_term('Birou & comercial', 'Офис и коммерция', 4),
  ];
  $projects = [
    ['Bucătărie cu insulă', 'Кухня с островом', 'bucatarii', $base . '3671d714696e465543efbb6b9abb32388972fbd3.jpg'],
    ['Living cu bibliotecă', 'Гостиная со стеллажом', 'living', $base . '8dad8f8be424f85bff62c1b4cd3ec27a11e2eed2.jpg'],
    ['Dormitor cu pat tapițat', 'Спальня с мягкой кроватью', 'dormitor', 'public://seed/87817db374f5-362318_b6fd8ecc7b164e1fb999664bcd89d7fa-mv2.jpg'],
    ['Dressing cu uși de sticlă', 'Гардеробная со стеклянными дверями', 'dressing', $base . 'cb06ed4ae9009b45fcd199c10245ed2b4383fa48.jpg'],
    ['Bucătărie liniară', 'Прямая кухня', 'bucatarii', $base . 'd6d26a21439913299c79df19136c5e29b56125ca.jpg'],
    ['Recepție de birou', 'Офисный ресепшн', 'comercial', $base . '857c8804986ff37527949d763e9ed0688bca19ef.jpg'],
    ['Dormitor cu zonă TV', 'Спальня с ТВ-зоной', 'dormitor', $base . 'fda98f6e8f54d708403a398214f6d40bb0ecb91b.jpg'],
    ['Perete TV cu bibliotecă', 'ТВ-стена со стеллажом', 'living', $base . 'abe397c0ec0afd2e6d9d3af0ca7e1a95083b8f35.jpg'],
    ['Birou executiv', 'Кабинет руководителя', 'comercial', $base . '16f7d89524f993bb66a6f6d617d53c28e2324ad9.jpg'],
    ['Dulap încorporat', 'Встроенный шкаф', 'dressing', $base . '0265e90a2e8232d136390144d97d5d286138ba59.jpg'],
    ['Bucătărie cu materiale naturale', 'Кухня с натуральными материалами', 'bucatarii', $base . '8599ccb73374d2b16b33417e8909280323ade991.jpg'],
    ['Dormitor cu pat tapițat', 'Спальня с мягкой кроватью', 'dormitor', $base . '1b3e0759698e1c5d20ce05d61395e6798e20265c.jpg'],
  ];
  foreach ($projects as $project) {
    $mediaId = _indart_site_media_for_uri($project[3], $project[0]);
    $node = Node::create([
      'type' => 'project',
      'title' => $project[0],
      'status' => 1,
      'langcode' => 'ro',
      'field_space' => ['target_id' => $terms[$project[2]]->id()],
      'field_images' => $mediaId > 0 ? [['target_id' => $mediaId]] : [],
    ]);
    $node->save();
    $translation = $node->addTranslation('ru', [
      'title' => $project[1],
      'status' => 1,
    ]);
    if ($mediaId > 0 && $translation->hasField('field_images')) {
      $translation->set('field_images', [['target_id' => $mediaId]]);
    }
    $translation->save();
  }
}

/**
 * Space type looked up by name, with a stable weight.
 */
function _indart_site_weighted_term(string $name, string $ru, int $weight): object {
  $term = _indart_site_named_term('space_type', $name, $ru);
  if ((int) $term->getWeight() !== $weight) {
    $term->setWeight($weight);
    $term->save();
  }
  return $term;
}

/**
 * Two showrooms from the prototype, updated in weight order.
 */
function _indart_site_sync_showrooms(): void {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'showroom')->sort('field_weight')->sort('nid')->execute();
  $nodes = array_values($storage->loadMultiple($ids));
  $shops = [
    [
      'Miron Costin',
      'Мирон Костин',
      "Chișinău, sect. Rîșcani, str. Miron Costin 7\n\nLu–Vi 09:00–18:00\nSâ 09:00–15:00\nDu închis",
      "Кишинёв, сек. Рышкань, ул. Мирон Костин, 7\n\nПн–Пт 09:00–18:00\nСб 09:00–15:00\nВс выходной",
      ['067 200 500', '022 92 19 00'],
      'https://maps.google.com/maps?q=str.+Miron+Costin+7,+Chisinau&z=16&output=embed',
      'https://www.google.com/maps/search/?api=1&query=str.+Miron+Costin+7,+Chisinau',
    ],
    [
      'CreatorMOLL',
      'CreatorMOLL',
      "Chișinău, str. Calea Ieșilor 91\n\nLu–Vi 09:00–19:00\nSâ 09:00–19:00\nDu 09:00–17:00",
      "Кишинёв, ул. Калеа Ешилор, 91\n\nПн–Пт 09:00–19:00\nСб 09:00–19:00\nВс 09:00–17:00",
      ['078 661 111', '079 300 700'],
      'https://maps.google.com/maps?q=CreatorMOLL,+Calea+Iesilor+91,+Chisinau&z=16&output=embed',
      'https://www.google.com/maps/search/?api=1&query=CreatorMOLL,+Calea+Iesilor+91,+Chisinau',
    ],
  ];
  foreach ($shops as $index => $shop) {
    $node = $nodes[$index] ?? Node::create(['type' => 'showroom', 'langcode' => 'ro', 'status' => 1]);
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $node = $node->getUntranslated();
    $phones = array_map(static fn (string $phone): array => ['value' => $phone], $shop[4]);
    $node->setTitle($shop[0]);
    $node->setPublished();
    $node->set('field_weight', $index);
    $node->set('field_address', $shop[2]);
    $node->set('field_phones', $phones);
    $node->set('field_emails', [['value' => 'info@indart.md']]);
    $node->set('field_map_embed', $shop[5]);
    $node->set('field_geo', ['uri' => $shop[6], 'title' => '']);
    $node->setNewRevision(FALSE);
    $node->save();
    if (!$node->hasTranslation('ru')) {
      $node->addTranslation('ru', ['title' => $shop[1], 'status' => 1]);
    }
    $translation = $node->getTranslation('ru');
    $translation->setTitle($shop[1]);
    $translation->setPublished();
    $translation->set('field_address', $shop[3]);
    $translation->set('field_phones', $phones);
    $translation->set('field_emails', [['value' => 'info@indart.md']]);
    $translation->set('field_map_embed', $shop[5]);
    $translation->set('field_geo', ['uri' => $shop[6], 'title' => '']);
    $translation->setNewRevision(FALSE);
    $translation->save();
  }
}

/**
 * Portfolio page sections.
 *
 * @return array<int, array{target_id: int|string, target_revision_id: int|string}>
 *   Component references.
 */
function _indart_site_portfolio_components(): array {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $media = static fn (string $uri, string $alt): int => _indart_site_media_for_uri($uri, $alt);
  $base = 'public://seed/custom-furniture/images/';
  $header = _indart_site_save_paragraph('page_header', [
    'field_eyebrow' => 'INDART / Portofoliu',
    'field_title' => "Spații cu\npersonalitate.",
    'field_lead' => $html('<p>De la canapele și piese de mobilier la bucătării și amenajări complete. Design gândit pentru spațiul tău, realizat cu atenție la detalii.</p>'),
  ], [
    'field_eyebrow' => 'INDART / Портфолио',
    'field_title' => "Пространства\nс *характером.*",
    'field_lead' => $html('<p>От диванов и отдельных предметов до кухонь и интерьеров под ключ. Дизайн, продуманный для вашего пространства и выполненный с вниманием к деталям.</p>'),
  ]);
  $hero = _indart_site_save_paragraph('image_grid', [
    'field_images' => [['target_id' => $media($base . 'fabbca5507372b23ca594c2b400e7eb41f7f8b1a.jpg', 'Interior amenajat complet de INDART')]],
  ], [], ['media_role' => ['css_class' => '1']]);
  $projects = _indart_site_save_paragraph('views_block', [
    'field_view_machine_name' => 'projects',
    'field_view_display_id' => 'block_portfolio',
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '01 / Lucrările noastre',
      'field_rich_title' => $html('Proiecte și idei.<br>O singură semnătură.'),
      'field_section_intro' => $html('<p>Alege categoria care te interesează. Click pe imagine pentru a o vedea mare.</p>'),
    ], [
      'field_eyebrow' => '01 / Наши работы',
      'field_rich_title' => $html('Проекты и идеи.<br>Один почерк.'),
      'field_section_intro' => $html('<p>Выберите интересующую категорию. Нажмите на фото, чтобы увеличить.</p>'),
    ])),
  ]);
  $split = _indart_site_save_paragraph('image_text', [
    'field_eyebrow' => '02 / Design & funcționalitate',
    'field_rich_title' => $html('Nu doar mobilă.<br>Un spațiu care<br>te reprezintă.'),
    'field_text' => [$html('<p>Fiecare interior are propriul ritm. Pornim de la dimensiuni, lumină și preferințe, apoi alegem forme, materiale și detalii care funcționează împreună.</p>')],
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Discută proiectul tău'],
    'field_image' => ['target_id' => $media($base . '6d48f362f99edee9a7faaa5daa430385bbba514b.png', 'Proiect de design INDART')],
  ], [
    'field_eyebrow' => '02 / Дизайн и функциональность',
    'field_rich_title' => $html('Не просто мебель.<br>Пространство,<br>которое говорит о вас.'),
    'field_text' => [$html('<p>У каждого интерьера свой ритм. Мы начинаем с размеров, света и предпочтений, а затем подбираем формы, материалы и детали, которые работают вместе.</p>')],
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Обсудить ваш проект'],
  ], ['background' => ['css_class' => '2'], 'layout' => ['css_class' => '4'], 'link_tone' => ['css_class' => '1']]);
  $steps = [
    ['01 / CONSULTARE', "Înțelegem\nspațiul.", 'Discutăm nevoile, stilul și dimensiunile încăperii.', '01 / КОНСУЛЬТАЦИЯ', "Понимаем\nпространство.", 'Обсуждаем задачи, стиль и размеры помещения.'],
    ['02 / PROIECTARE', "Construim\nsoluția.", 'Definim configurația, materialele și detaliile în 3D.', '02 / ПРОЕКТ', "Создаём\nрешение.", 'Определяем конфигурацию, материалы и детали в 3D.'],
    ['03 / REALIZARE', "Producem\nși montăm.", 'Mobilierul prinde formă în fabrica noastră și ajunge la tine.', '03 / РЕАЛИЗАЦИЯ', "Производим\nи собираем.", 'Мебель обретает форму на нашей фабрике и приезжает к вам.'],
  ];
  $stepItems = [];
  foreach ($steps as $step) {
    $stepItems[] = _indart_site_ref(_indart_site_save_paragraph('accordion_step_item', [
      'field_step_label' => $step[0],
      'field_title' => $step[1],
      'field_text' => $html('<p>' . $step[2] . '</p>'),
    ], [
      'field_step_label' => $step[3],
      'field_title' => $step[4],
      'field_text' => $html('<p>' . $step[5] . '</p>'),
    ]));
  }
  $process = _indart_site_save_paragraph('accordion_steps', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '03 / Procesul nostru',
      'field_rich_title' => $html('De la prima idee<br>la mobilierul instalat.'),
    ], [
      'field_eyebrow' => '03 / Наш процесс',
      'field_rich_title' => $html('От первой идеи<br>до установленной мебели.'),
    ])),
    'field_items' => $stepItems,
  ], [], ['step_columns' => ['css_class' => '1']]);
  $band = _indart_site_save_paragraph('cta_banner', [
    'field_eyebrow' => 'Alege proiectul tău',
    'field_title' => "Următorul spațiu\npoate fi *al tău.*",
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Solicită o consultație'],
  ], [
    'field_eyebrow' => 'Ваш проект',
    'field_title' => "Следующее пространство\nможет быть *вашим.*",
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Запросить консультацию'],
  ], ['layout' => ['css_class' => '3'], 'background' => ['css_class' => '3'], 'title_scale' => ['css_class' => '1']]);
  return array_map('_indart_site_ref', [$header, $hero, $projects, $split, $process, $band]);
}

/**
 * About page sections.
 *
 * @return array<int, array{target_id: int|string, target_revision_id: int|string}>
 *   Component references.
 */
function _indart_site_about_components(): array {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $media = static fn (string $uri, string $alt): int => _indart_site_media_for_uri($uri, $alt);
  $base = 'public://seed/custom-furniture/images/';
  $header = _indart_site_save_paragraph('page_header', [
    'field_eyebrow' => 'Despre INDART / din 2004',
    'field_title' => "Mobilierul\nare o *poveste.*",
    'field_lead' => $html('<p>De peste două decenii transformăm idei, spații și nevoi reale în mobilier creat pentru viața de zi cu zi. Suntem INDART — producător de mobilier din Republica Moldova.</p>'),
    'field_actions' => [['uri' => 'internal:/despre-noi#poveste', 'title' => 'Descoperă povestea noastră']],
  ], [
    'field_eyebrow' => 'О INDART / с 2004 года',
    'field_title' => "У мебели\nесть *история.*",
    'field_lead' => $html('<p>Более двадцати лет мы превращаем идеи, пространства и реальные потребности в мебель для повседневной жизни. Мы — INDART, производитель мебели из Республики Молдова.</p>'),
    'field_actions' => [['uri' => 'internal:/o-nas#poveste', 'title' => 'Наша история']],
  ], ['title_scale' => ['css_class' => '1']]);
  $hero = _indart_site_save_paragraph('image_grid', [
    'field_images' => [['target_id' => $media($base . '87450d28295fbecd4c79c01007fec3852b4ca0a7.jpg', 'Interior amenajat de INDART')]],
  ], [], ['media_role' => ['css_class' => '2']]);
  $storyRows = [
    ['2004', 'Primele comenzi și primul atelier în Chișinău.', '2004', 'Первые заказы и первая мастерская в Кишинёве.'],
    ['Fabrică', 'Producție proprie: de la debitare la tapițerie.', 'Фабрика', 'Собственное производство: от раскроя до обивки.'],
    ['2 showroom-uri', 'Miron Costin 7 și CreatorMOLL, Calea Ieșilor 91.', '2 шоурума', 'Мирон Костин, 7 и CreatorMOLL, Калеа Ешилор, 91.'],
    ['3 direcții', 'Colecții, mobilier la comandă și bucătării.', '3 направления', 'Коллекции, мебель на заказ и кухни.'],
  ];
  $storyItems = [];
  foreach ($storyRows as $row) {
    $storyItems[] = _indart_site_ref(_indart_site_save_paragraph('icon_item', [
      'field_icon_title' => $row[0],
      'field_icon_text' => $html('<p>' . $row[1] . '</p>'),
    ], [
      'field_icon_title' => $row[2],
      'field_icon_text' => $html('<p>' . $row[3] . '</p>'),
    ]));
  }
  $story = _indart_site_save_paragraph('icon_grid', [
    'field_grid_variant' => 'timeline',
    'field_eyebrow' => '01 / Povestea',
    'field_grid_heading' => "O companie construită\nîn timp. Pentru viitor.",
    'field_grid_intro' => $html('<p>Am pornit în 2004 cu un atelier și convingerea că mobilierul bun se face aproape de oameni. Astăzi avem fabrica noastră, echipă proprie de designeri și montatori și două showroom-uri în Chișinău.</p>'),
    'field_grid_items' => $storyItems,
  ], [
    'field_eyebrow' => '01 / История',
    'field_grid_heading' => "Компания, созданная\nвременем. Для будущего.",
    'field_grid_intro' => $html('<p>Мы начинали в 2004 году с мастерской и уверенности, что хорошая мебель делается рядом с людьми. Сегодня у нас своя фабрика, своя команда дизайнеров и сборщиков и два шоурума в Кишинёве.</p>'),
  ], ['anchor' => ['html_id' => 'poveste']]);
  $values = _indart_site_save_paragraph('image_text', [
    'field_eyebrow' => '02 / Valorile noastre',
    'field_rich_title' => $html('Nu producem doar mobilă.<br><em>Construim încredere.</em>'),
    'field_text' => [$html('<p>Pentru noi, un proiect reușit înseamnă un client care revine și ne recomandă. De aceea lucrăm transparent: ofertă clară, termene asumate, garanție reală.</p>')],
    'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Vezi proiectele'],
    'field_image' => ['target_id' => $media($base . 'e188658654c9abfc886df0068db47a1bf0480ff2.jpg', 'Proiect realizat de INDART')],
  ], [
    'field_eyebrow' => '02 / Наши ценности',
    'field_rich_title' => $html('Мы делаем не только мебель.<br><em>Мы создаём доверие.</em>'),
    'field_text' => [$html('<p>Для нас успешный проект — это клиент, который возвращается и рекомендует нас. Поэтому мы работаем прозрачно: понятное предложение, соблюдение сроков, реальная гарантия.</p>')],
    'field_link' => ['uri' => 'internal:/portofoliu', 'title' => 'Смотреть проекты'],
  ], ['background' => ['css_class' => '3'], 'lead_tone' => ['css_class' => '1']]);
  $cards = [
    ['Bucătării la comandă', 'Proiectate după încăperea și obiceiurile tale', $base . 'f5e5aa07c0de3c53a65a8b7f7ad6fc4f5e0b2c4a.jpg', 'internal:/bucatarii', 'Кухни на заказ', 'Под ваше помещение и привычки'],
    ['Mobilier tapițat', 'Canapele și paturi din producție proprie', 'public://seed/media/362318_6934d090ba334ce5ae380a475e11687e-mv2.png.png', 'internal:/catalog', 'Мягкая мебель', 'Диваны и кровати собственного производства'],
    ['Mobilier de corp', 'Dulapuri, dressinguri, living, birou', $base . '766bb416e7e6a05e186db1a9258141803b8e8734.jpg', 'internal:/mobila-la-comanda', 'Корпусная мебель', 'Шкафы, гардеробные, гостиные, кабинеты'],
  ];
  $cardItems = [];
  foreach ($cards as $card) {
    $cardItems[] = _indart_site_ref(_indart_site_save_paragraph('image_card', [
      'field_card_title' => $card[0],
      'field_card_subtitle' => $card[1],
      'field_card_image_media' => ['target_id' => $media($card[2], $card[0])],
      'field_card_link' => ['uri' => $card[3], 'title' => $card[0]],
    ], [
      'field_card_title' => $card[4],
      'field_card_subtitle' => $card[5],
      'field_card_link' => ['uri' => $card[3], 'title' => $card[4]],
    ]));
  }
  $directions = _indart_site_save_paragraph('card_grid', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '03 / Ce facem',
      'field_rich_title' => $html('Un singur producător.<br>Mai multe posibilități.'),
    ], [
      'field_eyebrow' => '03 / Что мы делаем',
      'field_rich_title' => $html('Один производитель.<br>Много возможностей.'),
    ])),
    'field_items' => $cardItems,
  ]);
  $qualityRows = [
    ["01\nProducție proprie", 'Controlăm fiecare etapă, de la debitare până la montaj.', "01\nСобственное производство", 'Контролируем каждый этап — от раскроя до сборки.'],
    ["02\nFlexibilitate", 'Adaptăm dimensiuni, materiale și finisaje la nevoile tale.', "02\nГибкость", 'Адаптируем размеры, материалы и отделку под ваши задачи.'],
    ["03\nMateriale și componente", 'Plăci, țesături și feronerie de la furnizori verificați.', "03\nМатериалы и комплектующие", 'Плиты, ткани и фурнитура от проверенных поставщиков.'],
    ["04\nRelații pe termen lung", 'Garanție, service și clienți care revin.', "04\nДолгие отношения", 'Гарантия, сервис и клиенты, которые возвращаются.'],
  ];
  $qualityItems = [];
  foreach ($qualityRows as $row) {
    $qualityItems[] = _indart_site_ref(_indart_site_save_paragraph('icon_item', [
      'field_icon_title' => $row[0],
      'field_icon_text' => $html('<p>' . $row[1] . '</p>'),
    ], [
      'field_icon_title' => $row[2],
      'field_icon_text' => $html('<p>' . $row[3] . '</p>'),
    ]));
  }
  $quality = _indart_site_save_paragraph('icon_grid', [
    'field_grid_variant' => 'quality',
    'field_eyebrow' => '04 / Calitate',
    'field_grid_heading' => "Calitatea se vede\nîn detalii.",
    'field_grid_intro' => $html('<p>Patru lucruri pe care nu le negociem, indiferent de mărimea proiectului.</p>'),
    'field_grid_items' => $qualityItems,
  ], [
    'field_eyebrow' => '04 / Качество',
    'field_grid_heading' => "Качество видно\nв деталях.",
    'field_grid_intro' => $html('<p>Четыре вещи, которые мы не обсуждаем, независимо от размера проекта.</p>'),
  ]);
  $steps = [
    ['01', 'Discutăm', 'Înțelegem spațiul, stilul și bugetul.', '01', 'Обсуждаем', 'Понимаем пространство, стиль и бюджет.'],
    ['02', 'Proiectăm', 'Măsurători și proiect 3D, cu materiale reale.', '02', 'Проектируем', 'Замер и 3D-проект с реальными материалами.'],
    ['03', 'Producem', 'În fabrica INDART din Chișinău.', '03', 'Производим', 'На фабрике INDART в Кишинёве.'],
    ['04', 'Livrăm și montăm', 'Echipa noastră predă proiectul gata de folosit.', '04', 'Доставляем и собираем', 'Наша команда сдаёт проект готовым к использованию.'],
  ];
  $stepItems = [];
  foreach ($steps as $step) {
    $stepItems[] = _indart_site_ref(_indart_site_save_paragraph('accordion_step_item', [
      'field_step_label' => $step[0],
      'field_title' => $step[1],
      'field_text' => $html('<p>' . $step[2] . '</p>'),
    ], [
      'field_step_label' => $step[3],
      'field_title' => $step[4],
      'field_text' => $html('<p>' . $step[5] . '</p>'),
    ]));
  }
  $process = _indart_site_save_paragraph('accordion_steps', [
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => '05 / Cum lucrăm',
      'field_rich_title' => $html('De la idee<br>la spațiul tău.'),
    ], [
      'field_eyebrow' => '05 / Как мы работаем',
      'field_rich_title' => $html('От идеи<br>до вашего пространства.'),
    ])),
    'field_items' => $stepItems,
  ]);
  $band = _indart_site_save_paragraph('cta_banner', [
    'field_eyebrow' => 'Hai să construim ceva împreună',
    'field_title' => "Ideea ta merită\no realizare pe măsură.",
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Discută cu echipa INDART'],
  ], [
    'field_eyebrow' => 'Давайте создадим что-то вместе',
    'field_title' => "Ваша идея заслуживает\nдостойного воплощения.",
    'field_link' => ['uri' => 'internal:/contacte#mesaj', 'title' => 'Поговорить с командой INDART'],
  ], ['layout' => ['css_class' => '3'], 'background' => ['css_class' => '4'], 'title_scale' => ['css_class' => '1']]);
  return array_map('_indart_site_ref', [$header, $hero, $story, $values, $directions, $quality, $process, $band]);
}

/**
 * Contact page sections.
 *
 * @return array<int, array{target_id: int|string, target_revision_id: int|string}>
 *   Component references.
 */
function _indart_site_contact_components(): array {
  $html = static fn (string $value): array => ['value' => $value, 'format' => 'basic_html'];
  $header = _indart_site_save_paragraph('page_header', [
    'field_eyebrow' => 'INDART / Contacte',
    'field_title' => "Hai să\n*vorbim.*",
    'field_lead' => $html('<p>Ai o idee pentru casa ta? Suntem aici să o transformăm într-un proiect de mobilier creat pentru tine.</p>'),
    'field_actions' => [
      ['uri' => 'internal:/contacte#showroom', 'title' => 'Vizitează showroom-ul'],
      ['uri' => 'internal:/contacte#mesaj', 'title' => 'Trimite un mesaj'],
    ],
  ], [
    'field_eyebrow' => 'INDART / Контакты',
    'field_title' => "Давайте\n*поговорим.*",
    'field_lead' => $html('<p>Есть идея для дома? Мы поможем превратить её в проект мебели, созданной для вас.</p>'),
    'field_actions' => [
      ['uri' => 'internal:/contacte#showroom', 'title' => 'Прийти в шоурум'],
      ['uri' => 'internal:/contacte#mesaj', 'title' => 'Написать сообщение'],
    ],
  ], ['title_scale' => ['css_class' => '1'], 'intro_extra' => ['css_class' => '1']]);
  $shops = _indart_site_save_paragraph('views_block', [
    'field_view_machine_name' => 'showrooms',
    'field_view_display_id' => 'block_shops',
    'field_heading' => _indart_site_ref(_indart_site_save_paragraph('section_heading', [
      'field_eyebrow' => 'Descoperă INDART',
      'field_rich_title' => $html('Ne vedem<br>în showroom.'),
      'field_section_intro' => $html('<p>Vino să descoperi materialele, confortul și detaliile mobilierului INDART. Alege locația cea mai comodă pentru tine.</p>'),
    ], [
      'field_eyebrow' => 'Откройте INDART',
      'field_rich_title' => $html('Встретимся<br>в шоуруме.'),
      'field_section_intro' => $html('<p>Приходите оценить материалы, комфорт и детали мебели INDART. Выберите удобный для вас адрес.</p>'),
    ])),
  ]);
  $form = _indart_site_save_paragraph('lead_form', [
    'field_eyebrow' => 'Suntem aici pentru tine',
    'field_title' => "Spune-ne despre\nproiectul *tău.*",
    'field_lead' => $html('<p>Ai o întrebare despre mobilier, materiale sau o ofertă personalizată? Lasă-ne câteva detalii și te contactăm.</p>'),
    'field_webform' => ['target_id' => 'contact'],
    'field_lead_source' => 'contacte',
  ], [
    'field_eyebrow' => 'Мы рядом',
    'field_title' => "Расскажите\nо вашем *проекте.*",
    'field_lead' => $html('<p>Вопрос о мебели, материалах или индивидуальное предложение? Оставьте пару деталей — мы свяжемся с вами.</p>'),
  ], ['background' => ['css_class' => '3'], 'lead_tone' => ['css_class' => '1'], 'contact_lines' => ['css_class' => '1']]);
  $legal = _indart_site_save_paragraph('legal_data', [
    'field_title' => 'Date juridice și bancare',
  ], [
    'field_title' => 'Юридические и банковские реквизиты',
  ]);
  $band = _indart_site_save_paragraph('cta_banner', [
    'field_title' => "Ideile tale.\nExperiența noastră.",
    'field_link' => ['uri' => 'internal:/mobila-la-comanda', 'title' => 'Descoperă mobilierul la comandă'],
  ], [
    'field_title' => "Ваши идеи.\nНаш опыт.",
    'field_link' => ['uri' => 'internal:/mobila-la-comanda', 'title' => 'Мебель на заказ'],
  ], ['layout' => ['css_class' => '3'], 'background' => ['css_class' => '4']]);
  return array_map('_indart_site_ref', [$header, $shops, $form, $legal, $band]);
}

/**
 * Send the removed view pages to the designed pages.
 */
function indart_site_deploy_retire_view_pages(): string {
  _indart_site_redirect('proiecte', 'internal:/portofoliu', 'ro');
  _indart_site_redirect('proiecte', 'internal:/portfolio', 'ru');
  _indart_site_redirect('showroom-uri', 'internal:/contacte', 'ro', 'showroom');
  _indart_site_redirect('showroom-uri', 'internal:/kontakty', 'ru', 'showroom');
  _indart_site_redirect('node', 'internal:/', 'ro');
  _indart_site_redirect('node', 'internal:/', 'ru');
  return 'Removed view pages redirect to the designed pages.';
}

/**
 * Venezia prices, short meta descriptions, and the sitemap queue.
 */
function indart_site_deploy_audit_content(): string {
  $node = _indart_site_page_by_alias('/catalog/mobilier-tapitat/paturi-tapitate/venezia');
  if ($node instanceof NodeInterface && $node->hasField('field_variants')) {
    $prices = [
      '1.2' => ['20390', '23200'],
      '1.4' => ['21840', '24800'],
      '1.6' => ['23290', '26400'],
      '1.8' => ['24780', '28100'],
    ];
    foreach ($node->get('field_variants')->referencedEntities() as $variant) {
      $variant = $variant->getUntranslated();
      $name = (string) $variant->get('field_name')->value;
      $matched = '';
      foreach (array_keys($prices) as $key) {
        if (str_contains($name, $key)) {
          $matched = $key;
        }
      }
      if ($matched === '') {
        continue;
      }
      $variant->set('field_price', $prices[$matched][0]);
      $variant->set('field_old_price', $prices[$matched][1]);
      if ($variant->hasField('field_is_default')) {
        $variant->set('field_is_default', $matched === '1.6' ? 1 : 0);
      }
      $variant->setNewRevision(FALSE);
      $variant->save();
    }
  }

  $descriptions = [
    '/bucatarii' => [
      'ro' => 'Bucătării la comandă de la INDART, producător în Chișinău din 2004. Proiect 3D, materiale alese împreună și montaj de echipa noastră.',
      'ru' => 'Кухни на заказ от INDART, производителя в Кишинёве с 2004 года. 3D-проект, материалы, которые выбираем вместе, и сборка нашей командой.',
    ],
    '/portofoliu' => [
      'ro' => 'Portofoliul INDART: bucătării, livinguri, dormitoare și spații comerciale realizate în fabrica noastră din Chișinău, din 2004.',
      'ru' => 'Портфолио INDART: кухни, гостиные, спальни и коммерческие пространства, сделанные на нашей фабрике в Кишинёве с 2004 года.',
    ],
  ];
  foreach ($descriptions as $alias => $copy) {
    $page = _indart_site_page_by_alias($alias);
    if (!$page instanceof NodeInterface || !$page->hasField('field_metatag')) {
      continue;
    }
    $page = $page->getUntranslated();
    $page->set('field_metatag', serialize(['description' => $copy['ro']]));
    if ($page->hasField('path')) {
      $page->set('path', ['pathauto' => 0]);
    }
    $page->setNewRevision(FALSE);
    $page->save();
    if ($page->hasTranslation('ru')) {
      $translation = $page->getTranslation('ru');
      $translation->set('field_metatag', serialize(['description' => $copy['ru']]));
      if ($translation->hasField('path')) {
        $translation->set('path', ['pathauto' => 0]);
      }
      $translation->setNewRevision(FALSE);
      $translation->save();
    }
  }

  if (\Drupal::hasService('simple_sitemap.generator')) {
    $generator = \Drupal::service('simple_sitemap.generator');
    $generator->rebuildQueue();
    $generator->generate('backend');
  }
  return 'Venezia prices, meta descriptions and the sitemap were updated.';
}

/**
 * Put the kitchens page back on /bucatarii after Pathauto rewrote the alias.
 */
function indart_site_deploy_restore_kitchen_alias(): string {
  _indart_site_drop_node_redirects(['bucatarii', 'kuhni']);
  $node = _indart_site_page_by_alias('/bucatarii')
    ?? _indart_site_page_by_alias('/bucatarii-la-comanda');
  if ($node instanceof NodeInterface) {
    $node = $node->getUntranslated();
    if ($node->hasField('path')) {
      $node->set('path', ['alias' => '/bucatarii', 'pathauto' => 0]);
    }
    $node->setNewRevision(FALSE);
    $node->save();
    if ($node->hasTranslation('ru')) {
      $translation = $node->getTranslation('ru');
      if ($translation->hasField('path')) {
        $translation->set('path', ['alias' => '/kuhni', 'pathauto' => 0]);
      }
      $translation->setNewRevision(FALSE);
      $translation->save();
    }
    _indart_site_keep_alias($node, 'ro', '/bucatarii');
    _indart_site_keep_alias($node, 'ru', '/kuhni');
  }
  _indart_site_drop_node_redirects(['bucatarii', 'kuhni']);
  _indart_site_redirect('bucatarii-la-comanda', 'internal:/bucatarii');
  _indart_site_redirect('bucataria-la-comanda', 'internal:/bucatarii');
  _indart_site_redirect('kukhni-na-zakaz', 'internal:/kuhni', 'ru');
  _indart_site_redirect('kukhnya-na-zakaz', 'internal:/kuhni', 'ru');
  return 'Kitchen page alias is /bucatarii again.';
}

/**
 * Delete redirects that send a canonical path back to a node.
 *
 * @param list<string> $sources
 *   Redirect source paths, without a leading slash.
 */
/**
 * Break the FAQ headings the way the prototype does: Bine / de știut.
 */
function indart_site_deploy_break_faq_titles(): string {
  $breaks = [
    'Bine de știut.' => "Bine\nde știut.",
    'Полезно знать.' => "Полезно\nзнать.",
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  $ids = $storage->getQuery()
    ->condition('type', 'faq_accordion')
    ->accessCheck(FALSE)
    ->execute();
  $updated = 0;
  foreach ($storage->loadMultiple($ids) as $paragraph) {
    $languages = array_keys($paragraph->getTranslationLanguages());
    foreach ($languages as $langcode) {
      $translation = $paragraph->getTranslation($langcode);
      if (!$translation->hasField('field_title')) {
        continue;
      }
      $current = trim((string) $translation->get('field_title')->value);
      if (!isset($breaks[$current])) {
        continue;
      }
      $translation->set('field_title', $breaks[$current]);
      $translation->setNewRevision(FALSE);
      $translation->save();
      $updated++;
    }
  }
  return "FAQ headings split onto two lines: $updated.";
}

/**
 * Align homepage sentences, footer labels and mosaic captions with the design.
 */
function indart_site_deploy_match_homepage_copy(): string {
  $replacements = [
    'Fiecare proiect pornește de la oamenii care îl vor folosi.' => 'Fiecare proiect pornește de la oamenii care îl vor folosi. Câteva interioare realizate de echipa INDART.',
    'În showroom, la telefon sau online.' => 'În showroom, la telefon sau online — cu dimensiuni, fotografii sau o schiță.',
    'Măsurători, materiale, proiect 3D și ofertă clară.' => 'Măsurători, materiale, proiect 3D și ofertă clară, fără costuri ascunse.',
    'De regulă 21–45 de zile lucrătoare. Termenul exact apare în contract.' => 'De regulă 21–45 de zile lucrătoare, în funcție de complexitate și materiale. Termenul exact apare în contract.',
    'Da, în Chișinău și în toată Moldova.' => 'Da, în Chișinău și în toată Moldova. Condițiile depind de produs și localitate.',
  ];
  $paragraphs = \Drupal::entityTypeManager()->getStorage('paragraph');
  $updated = 0;
  foreach ($paragraphs->loadMultiple($paragraphs->getQuery()->accessCheck(FALSE)->execute()) as $paragraph) {
    foreach (['field_text', 'field_section_intro', 'field_lead', 'field_body'] as $field) {
      if (!$paragraph->hasField($field) || $paragraph->get($field)->isEmpty()) {
        continue;
      }
      $plain = trim(html_entity_decode(strip_tags((string) $paragraph->get($field)->value)));
      if (!isset($replacements[$plain])) {
        continue;
      }
      $paragraph->set($field, [
        'value' => '<p>' . $replacements[$plain] . '</p>',
        'format' => $paragraph->get($field)->format ?: 'basic_html',
      ]);
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $updated++;
    }
  }

  $captions = [
    'LIVING · CHIȘINĂU',
    'BUCĂTĂRIE',
    'DRESSING',
    'BIROU',
    'COMERCIAL',
  ];
  $front = \Drupal::config('system.site')->get('page.front');
  if (is_string($front) && preg_match('#^/node/(\d+)$#', $front, $matches)) {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
    if ($node instanceof NodeInterface && $node->hasField('field_components')) {
      foreach ($node->get('field_components') as $item) {
        $paragraph = $item->entity;
        if (!$paragraph || $paragraph->bundle() !== 'image_grid' || !$paragraph->hasField('field_images')) {
          continue;
        }
        $media_items = $paragraph->get('field_images')->referencedEntities();
        if (count($media_items) < 5) {
          continue;
        }
        foreach ($media_items as $index => $media) {
          if (!isset($captions[$index]) || !str_starts_with((string) $media->label(), 'CF image')) {
            continue;
          }
          $media->set('name', $captions[$index]);
          $media->save();
          $updated++;
        }
        break;
      }
    }
  }

  $titles = [
    'Proiectare mobilier' => 'Proiectare 3D',
    'Arhitecți & Designeri' => 'Arhitecți & designeri · B2B',
    'Livrare' => 'Livrare și montare',
    'FAQ' => 'Întrebări frecvente',
  ];
  $disable = ['Materiale', 'Montare', 'B2B'];
  $links = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  foreach ($links->loadMultiple($links->getQuery()->accessCheck(FALSE)->execute()) as $link) {
    if (!str_starts_with($link->getMenuName(), 'indart_footer_')) {
      continue;
    }
    $title = (string) $link->label();
    if (isset($titles[$title])) {
      $link->set('title', $titles[$title]);
      $link->save();
      $updated++;
    }
    elseif (in_array($title, $disable, TRUE) && $link->isEnabled() && $link->getMenuName() !== 'indart_footer_1') {
      $link->set('enabled', 0);
      $link->save();
      $updated++;
    }
  }
  return "Homepage copy aligned: $updated.";
}

/**
 * The homepage film uses the small top gap from the prototype.
 */
function indart_site_deploy_homepage_film_gap(): string {
  $front = \Drupal::config('system.site')->get('page.front');
  if (!is_string($front) || !preg_match('#^/node/(\d+)$#', $front, $matches)) {
    return 'No front page.';
  }
  $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
  if (!$node instanceof NodeInterface || !$node->hasField('field_components')) {
    return 'Front page has no components.';
  }
  foreach ($node->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph || $paragraph->bundle() !== 'hero_video') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['film_space']['css_class'] = '1';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    return 'Homepage film gap set to S.';
  }
  return 'No homepage film.';
}

/**
 * The approved film gap is M. The previous hook had set S.
 */
function indart_site_deploy_homepage_film_gap_m(): string {
  $front = \Drupal::config('system.site')->get('page.front');
  if (!is_string($front) || !preg_match('#^/node/(\d+)$#', $front, $matches)) {
    return 'No front page.';
  }
  $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
  if (!$node instanceof NodeInterface || !$node->hasField('field_components')) {
    return 'Front page has no components.';
  }
  foreach ($node->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph || $paragraph->bundle() !== 'hero_video') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['film_space']['css_class'] = '2';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    return 'Homepage film gap set to M.';
  }
  return 'No homepage film.';
}

/**
 * Catalog title, category cards and fabric lines from the approved design.
 */
function indart_site_deploy_catalog_copy(): string {
  $updated = 0;
  $alias_manager = \Drupal::service('path_alias.manager');
  $path = $alias_manager->getPathByAlias('/catalog', 'ro');
  if (preg_match('#^/node/(\d+)$#', $path, $matches)) {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
    if ($node instanceof NodeInterface) {
      $node->set('path', ['pathauto' => 0]);
      $node->setTitle('Mobilier de colecție');
      $node->setNewRevision(FALSE);
      $node->save();
      $updated++;
      if ($node->hasTranslation('ru')) {
        $translation = $node->getTranslation('ru');
        $translation->set('path', ['pathauto' => 0]);
        $translation->setTitle('Мебель из коллекций');
        $translation->setNewRevision(FALSE);
        $translation->save();
        $updated++;
      }
      if ($node->hasField('field_components')) {
        foreach ($node->get('field_components') as $item) {
          $paragraph = $item->entity;
          if (!$paragraph || !$paragraph->hasField('field_title')) {
            continue;
          }
          $title = (string) $paragraph->get('field_title')->value;
          if (!str_starts_with($title, 'Alege spațiul')) {
            continue;
          }
          $paragraph->set('field_title', "Alege spațiul.\nNoi aducem <em>ideile.</em>");
          $paragraph->setNewRevision(FALSE);
          $paragraph->save();
          $updated++;
          if ($paragraph->hasTranslation('ru')) {
            $ru = $paragraph->getTranslation('ru');
            $ru->set('field_title', "Выберите пространство.\nИдеи — <em>за нами.</em>");
            $ru->setNewRevision(FALSE);
            $ru->save();
            $updated++;
          }
        }
      }
    }
  }

  $subtitles = [
    'Dormitor' => ['Paturi, seturi, saltele, noptiere', 'Кровати, гарнитуры, матрасы, тумбы'],
    'Mobilier tapițat' => ['Canapele extensibile, modulare, lounge', 'Раскладные, модульные, лаунж-диваны'],
    'Dulapuri' => ['Uși glisante, dressinguri', 'Шкафы-купе, гардеробные'],
    'Mobilier living' => ['Comode și sisteme TV', 'Комоды и ТВ-системы'],
    'Home office' => ['Birouri, biblioteci, depozitare', 'Столы, стеллажи, хранение'],
    'Mobilier comercial' => ['Birouri, recepții, HoReCa', 'Офисы, ресепшн, HoReCa'],
  ];
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  foreach ($terms->loadByProperties(['vid' => 'category']) as $term) {
    $label = (string) $term->label();
    if (!isset($subtitles[$label]) || !$term->hasField('field_card_subtitle')) {
      continue;
    }
    $term->set('field_card_subtitle', $subtitles[$label][0]);
    $term->save();
    $updated++;
    if ($term->hasTranslation('ru')) {
      $ru = $term->getTranslation('ru');
      $ru->set('field_card_subtitle', $subtitles[$label][1]);
      $ru->save();
      $updated++;
    }
  }

  $fabric = [
    'Allure' => [
      'Test Martindale: 80 000',
      'Tip: velur · hidrofugă',
      'Rezistență sporită · ușor de curățat',
      'Paletă: 15 nuanțe',
    ],
    'Great' => [
      'Test Martindale: 69 998',
      'Tip: velur · hidrofugă',
      'Rezistență sporită · ușor de curățat',
      'Paletă: 12 nuanțe',
    ],
  ];
  $fabric_ru = [
    'Allure' => [
      'Тест Мартиндейла: 80 000',
      'Тип: велюр · водоотталкивающая',
      'Повышенная прочность · легко чистится',
      'Палитра: 15 оттенков',
    ],
    'Great' => [
      'Тест Мартиндейла: 69 998',
      'Тип: велюр · водоотталкивающая',
      'Повышенная прочность · легко чистится',
      'Палитра: 12 оттенков',
    ],
  ];
  foreach ($terms->loadByProperties(['vid' => 'fabric_collection']) as $term) {
    $label = (string) $term->label();
    if (!isset($fabric[$label]) || !$term->hasField('field_properties')) {
      continue;
    }
    $term->set('field_properties', $fabric[$label]);
    if ($label === 'Great' && $term->hasField('field_swatches')) {
      $kept = [];
      $swatches = $term->get('field_swatches')->referencedEntities();
      foreach ($swatches as $index => $swatch) {
        $name = trim((string) ($swatch->get('field_name')->value ?? ''));
        if ($name === 'Great Light Grey') {
          $swatch->set('field_name', 'Light Grey');
          $swatch->setNewRevision(FALSE);
          $swatch->save();
          $kept[] = ['target_id' => $swatch->id(), 'target_revision_id' => $swatch->getRevisionId()];
          continue;
        }
        if ($name === '' && $index === 3) {
          continue;
        }
        $kept[] = ['target_id' => $swatch->id(), 'target_revision_id' => $swatch->getRevisionId()];
      }
      $term->set('field_swatches', $kept);
    }
    if ($label === 'Allure' && $term->hasField('field_swatches')) {
      foreach ($term->get('field_swatches')->referencedEntities() as $swatch) {
        $name = trim((string) ($swatch->get('field_name')->value ?? ''));
        if (str_starts_with($name, 'Allure ')) {
          $swatch->set('field_name', substr($name, strlen('Allure ')));
          $swatch->setNewRevision(FALSE);
          $swatch->save();
        }
      }
    }
    if ($term->hasField('field_swatches')) {
      foreach ($term->get('field_swatches')->referencedEntities() as $swatch) {
        if (!$swatch->hasTranslation('ru')) {
          continue;
        }
        $ru_swatch = $swatch->getTranslation('ru');
        $ru_swatch->set('field_name', (string) $swatch->get('field_name')->value);
        $ru_swatch->setNewRevision(FALSE);
        $ru_swatch->save();
      }
    }
    $term->save();
    $updated++;
    if ($term->hasTranslation('ru') && $term->get('field_properties')->getFieldDefinition()->isTranslatable()) {
      $ru = $term->getTranslation('ru');
      $ru->set('field_properties', $fabric_ru[$label]);
      $ru->save();
      $updated++;
    }
  }

  return "Catalog copy updated: $updated.";
}

/**
 * Russian copy for the homepage, matched from the Romanian source text.
 */
function indart_site_deploy_homepage_russian(): string {
  $map = [
    'INDART · Producție & design · din 2004' => 'INDART · Производство и дизайн · с 2004 года',
    'Alege ce ți se potrivește||01 — 03 ↓' => 'Выберите, что подходит вам||01 — 03 ↓',
    '01 / COLECȚII' => '01 / КОЛЛЕКЦИИ',
    'Canapele, paturi, dulapuri și piese gata de ales din catalog.' => 'Диваны, кровати, шкафы и другие модели — выбирайте из каталога.',
    "Mobilier\nde colecție." => "Мебель\nиз коллекций.",
    '02 / PERSONALIZARE' => '02 / НА ЗАКАЗ',
    'Dulapuri, dressinguri, livinguri, birouri și spații comerciale.' => 'Шкафы, гардеробные, гостиные, кабинеты и коммерческие пространства.',
    "Mobilier\nla comandă." => "Мебель\nна заказ.",
    '03 / BUCĂTĂRII' => '03 / КУХНИ',
    'Proiectare, ergonomie și finisaje adaptate casei tale.' => 'Проект, эргономика и отделка под ваш дом.',
    "Bucătării\nla comandă." => "Кухни\nна заказ.",
    '<p>Trei direcții, aceeași grijă pentru detalii: mobilier din colecțiile INDART, mobilier personalizat și bucătării realizate la comandă în Chișinău.</p>' => '<p>Три направления и одинаковое внимание к деталям: мебель из коллекций INDART, индивидуальная мебель и кухни на заказ в Кишинёве.</p>',
    'Mobilier pentru<br>fiecare <em>spațiu.</em>' => 'Мебель<br>для каждого<br><em>пространства.</em>',
    "Design actual. Confort autentic.\nMobilier pentru momentele tale." => "Современный дизайн. Настоящий комфорт.\nМебель для ваших моментов.",
    'Experiență în mobilier' => 'Опыт в мебели',
    'DIN 2004' => 'С 2004 ГОДА',
    'Controlul calității' => 'Контроль качества',
    'PRODUCȚIE PROPRIE' => 'СОБСТВЕННОЕ ПРОИЗВОДСТВО',
    'Înainte de producție' => 'До начала производства',
    'PROIECT 3D' => '3D-ПРОЕКТ',
    'Chișinău' => 'Кишинёв',
    '2 SHOWROOM-URI' => '2 ШОУРУМА',
    '01 / Mobilier de colecție' => '01 / Мебель из коллекций',
    'Piese pentru viața<br>de zi cu zi.' => 'Мебель для<br>каждого дня.',
    '<p>Modele create pentru confort și utilizare zilnică. Alege din catalog sau adaptează dimensiunile și tapițeria la spațiul tău.</p>' => '<p>Модели для комфорта и ежедневного использования. Выберите из каталога или адаптируйте размеры и обивку под своё пространство.</p>',
    'Vezi tot catalogul' => 'Весь каталог',
    'Paturi, seturi, saltele, noptiere' => 'Кровати, гарнитуры, матрасы, тумбы',
    'Dormitor' => 'Спальня',
    'Canapele extensibile, modulare, lounge' => 'Раскладные, модульные, лаунж-диваны',
    'Mobilier tapițat' => 'Мягкая мебель',
    'Uși glisante, dressinguri' => 'Шкафы-купе, гардеробные',
    'Dulapuri' => 'Шкафы',
    'Comode și sisteme TV' => 'Комоды и ТВ-системы',
    'Mobilier living' => 'Гостиная',
    'Birouri, biblioteci, depozitare' => 'Столы, стеллажи, системы хранения',
    'Home office' => 'Домашний офис',
    'Birouri, recepții, HoReCa' => 'Офисы, ресепшн, HoReCa',
    'Mobilier comercial' => 'Коммерческая мебель',
    '02 / Mobilier la comandă' => '02 / Мебель на заказ',
    'Măsurători la domiciliu și proiect 3D înainte de producție.' => 'Замер на дому и 3D-проект до начала производства.',
    'Proiectare' => 'Проект',
    'Fabrică proprie, materiale verificate, termene asumate.' => 'Собственная фабрика, проверенные материалы, чёткие сроки.',
    'Producție' => 'Производство',
    'Creat pentru<br>spațiul tău.' => 'Создано для<br>вашего пространства.',
    '<p>De la dulapuri și dressinguri până la livinguri, birouri și mobilier pentru spații comerciale. Pornim de la dimensiunile, obiceiurile și bugetul tău.</p>' => '<p>От шкафов и гардеробных до гостиных, кабинетов и мебели для коммерческих помещений. Начинаем с ваших размеров, привычек и бюджета.</p>',
    'Descoperă mobilierul la comandă' => 'Мебель на заказ',
    'Un spațiu · o soluție' => 'Одно пространство · одно решение',
    '03 / Bucătării la comandă' => '03 / Кухни на заказ',
    'Bucătăria.<br>Inima casei.' => 'Кухня.<br>Сердце дома.',
    '<p>Un spațiu în care estetica și funcționalitatea lucrează împreună. Proiectăm bucătăria după încăpere, stilul tău și felul în care gătești.</p>' => '<p>Пространство, где эстетика и функциональность работают вместе. Проектируем кухню под помещение, ваш стиль и то, как вы готовите.</p>',
    "Totul la\nlocul lui." => "Всё на\nсвоих местах.",
    'Totul la<br>locul lui.' => "Всё на<br>своих местах.",
    '<p>Ergonomie, depozitare, materiale și finisaje — într-un proiect gândit pentru fiecare zi.</p>' => '<p>Эргономика, хранение, материалы и отделка — в проекте, продуманном для каждого дня.</p>',
    'Vezi bucătăriile' => 'Смотреть кухни',
    'INDART / din 2004' => 'INDART / с 2004 года',
    'Anul în care am pornit producția în Chișinău' => 'Год, когда мы запустили производство в Кишинёве',
    'Ani de experiență în mobilier' => 'Лет опыта в мебели',
    'Proiect vizual înainte de fiecare comandă' => 'Визуальный проект перед каждым заказом',
    'Showroom-uri: Miron Costin 7 și CreatorMOLL' => 'Шоурума: Мирон Костин, 7 и CreatorMOLL',
    'Producem.<br><span>Nu doar promitem.</span>' => 'Производим.<br><span>А не просто обещаем.</span>',
    'Povestea INDART' => 'История INDART',
    '04 / Proiecte realizate' => '04 / Реализованные проекты',
    'Spații care spun<br>o poveste.' => 'Пространства,<br>которые рассказывают историю.',
    '<p>Fiecare proiect pornește de la oamenii care îl vor folosi. Câteva interioare realizate de echipa INDART.</p>' => '<p>Каждый проект начинается с людей, которые будут в нём жить. Несколько интерьеров, выполненных командой INDART.</p>',
    'Vezi portofoliul' => 'Смотреть портфолио',
    '05 / Cum lucrăm' => '05 / Как мы работаем',
    'Alegi drumul.<br>Noi te ghidăm.' => 'Вы выбираете путь.<br>Мы помогаем.',
    '<p>Fie că ai ales un model din catalog sau ai un proiect individual, echipa INDART te ajută să ajungi la soluția potrivită.</p>' => '<p>Выбрали модель из каталога или у вас индивидуальный проект — команда INDART поможет прийти к правильному решению.</p>',
    '01 / DISCUȚIE' => '01 / РАЗГОВОР',
    '<p>În showroom, la telefon sau online — cu dimensiuni, fotografii sau o schiță.</p>' => '<p>В шоуруме, по телефону или онлайн — с размерами, фото или эскизом.</p>',
    "Ne spui ce\nai nevoie." => "Вы рассказываете,\nчто нужно.",
    '02 / PROIECT' => '02 / ПРОЕКТ',
    '<p>Măsurători, materiale, proiect 3D și ofertă clară, fără costuri ascunse.</p>' => '<p>Замеры, материалы, 3D-проект и понятное предложение без скрытых платежей.</p>',
    "Definim\nsoluția." => "Определяем\nрешение.",
    '03 / PRODUCȚIE' => '03 / ПРОИЗВОДСТВО',
    '<p>În fabrica proprie, cu control la fiecare etapă.</p>' => '<p>На собственной фабрике, с контролем на каждом этапе.</p>',
    "Realizăm\nmobilierul." => "Изготавливаем\nмебель.",
    '04 / MONTAJ' => '04 / СБОРКА',
    '<p>Livrare și montaj de echipa INDART, cu garanție.</p>' => '<p>Доставка и сборка командой INDART, с гарантией.</p>',
    "Îl aducem\nla tine." => "Привозим\nи собираем.",
    '06 / Întrebări frecvente' => '06 / Частые вопросы',
    "Bine\nde știut." => "Полезно\nзнать.",
    '<p>Răspunsuri scurte pentru primul pas. Detaliile le confirmăm individual.</p>' => '<p>Короткие ответы для первого шага. Детали подтверждаем индивидуально.</p>',
    'Care este diferența dintre cele trei direcții?' => 'Чем отличаются три направления?',
    '<p>Mobilierul de colecție sunt modele din catalog. Mobilierul la comandă se proiectează pentru spațiul tău. Bucătăriile sunt o direcție separată, cu accent pe ergonomie, măsurători și tehnică încorporată.</p>' => '<p>Мебель из коллекций — это модели из каталога. Мебель на заказ проектируется под ваше пространство. Кухни — отдельное направление: эргономика, замеры и встроенная техника.</p>',
    'Pot personaliza o canapea sau un pat din catalog?' => 'Можно изменить диван или кровать из каталога?',
    '<p>Da. Multe modele permit alegerea dimensiunii, a tapițeriei și a culorii. Opțiunile și prețul se confirmă pentru fiecare produs.</p>' => '<p>Да. Во многих моделях можно выбрать размер, обивку и цвет. Варианты и цена подтверждаются для каждого товара.</p>',
    'Cât durează realizarea unei comenzi?' => 'Сколько времени занимает заказ?',
    '<p>De regulă 21–45 de zile lucrătoare, în funcție de complexitate și materiale. Termenul exact apare în contract.</p>' => '<p>Обычно 21–45 рабочих дней, в зависимости от сложности и материалов. Точный срок указан в договоре.</p>',
    'Oferiți livrare și montaj?' => 'Вы делаете доставку и сборку?',
    '<p>Da, în Chișinău și în toată Moldova. Condițiile depind de produs și localitate.</p>' => '<p>Да, по Кишинёву и всей Молдове. Условия зависят от товара и населённого пункта.</p>',
    'Cum încep un proiect pentru bucătărie?' => 'Как начать проект кухни?',
    '<p>Trimite dimensiunile aproximative, câteva fotografii sau o schiță. Stabilim măsurătorile și pregătim proiectul 3D.</p>' => '<p>Пришлите примерные размеры, несколько фото или эскиз. Мы договоримся о замере и подготовим 3D-проект.</p>',
    '07 / Hai să vorbim' => '07 / Давайте поговорим',
    'Solicită o consultație' => 'Запросить консультацию',
    '<p>O canapea nouă, un dressing sau o bucătărie completă? Spune-ne ce cauți și alegem împreună direcția potrivită.</p>' => '<p>Новый диван, гардеробная или кухня целиком? Расскажите, что ищете, и вместе выберем правильное направление.</p>',
    "Ce ai\nîn plan?" => "Что вы\nзадумали?",
    'LIVING · CHIȘINĂU' => 'ГОСТИНАЯ · КИШИНЁВ',
    'BUCĂTĂRIE' => 'КУХНЯ',
    'DRESSING' => 'ГАРДЕРОБНАЯ',
    'BIROU' => 'КАБИНЕТ',
    'COMERCIAL' => 'КОММЕРЦИЯ',
  ];
  $updated = _indart_site_translate_homepage_tree($map);
  $updated += _indart_site_translate_footer_ru();
  return "Homepage Russian copy updated on $updated fields.";
}

/**
 * Homepage sentences, mosaic captions and company-menu order.
 *
 * The first Russian pass ran before the Romanian sentences were extended,
 * and mosaic files kept their original filename on the Russian translation.
 */
function indart_site_deploy_homepage_finish(): string {
  $answers = [
    'Mobilierul de colecție sunt modele din catalog. Mobilierul la comandă se proiectează pentru spațiul tău. Bucătăriile sunt o direcție separată.' => '<p>Mobilierul de colecție sunt modele din catalog. Mobilierul la comandă se proiectează pentru spațiul tău. Bucătăriile sunt o direcție separată, cu accent pe ergonomie, măsurători și tehnică încorporată.</p>',
    'Da. Multe modele permit alegerea dimensiunii, a tapițeriei și a culorii.' => '<p>Da. Multe modele permit alegerea dimensiunii, a tapițeriei și a culorii. Opțiunile și prețul se confirmă pentru fiecare produs.</p>',
    'Trimite dimensiunile aproximative, câteva fotografii sau o schiță.' => '<p>Trimite dimensiunile aproximative, câteva fotografii sau o schiță. Stabilim măsurătorile și pregătim proiectul 3D.</p>',
  ];
  $paragraphs = \Drupal::entityTypeManager()->getStorage('paragraph');
  $updated = 0;
  foreach ($paragraphs->loadMultiple($paragraphs->getQuery()->accessCheck(FALSE)->execute()) as $paragraph) {
    if (!$paragraph->hasField('field_text') || $paragraph->get('field_text')->isEmpty()) {
      continue;
    }
    $plain = trim(html_entity_decode(strip_tags((string) $paragraph->get('field_text')->value)));
    if (!isset($answers[$plain])) {
      continue;
    }
    $paragraph->set('field_text', [
      'value' => $answers[$plain],
      'format' => $paragraph->get('field_text')->format ?: 'basic_html',
    ]);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $updated++;
  }

  $captions = [
    ['LIVING · CHIȘINĂU', 'ГОСТИНАЯ · КИШИНЁВ'],
    ['BUCĂTĂRIE', 'КУХНЯ'],
    ['DRESSING', 'ГАРДЕРОБНАЯ'],
    ['BIROU', 'КАБИНЕТ'],
    ['COMERCIAL', 'КОММЕРЦИЯ'],
  ];
  $front = \Drupal::config('system.site')->get('page.front');
  if (is_string($front) && preg_match('#^/node/(\d+)$#', $front, $matches)) {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
    if ($node instanceof NodeInterface && $node->hasField('field_components')) {
      foreach ($node->get('field_components') as $item) {
        $paragraph = $item->entity;
        if (!$paragraph || $paragraph->bundle() !== 'image_grid' || !$paragraph->hasField('field_images')) {
          continue;
        }
        $media_items = $paragraph->get('field_images')->referencedEntities();
        if (count($media_items) < 5) {
          continue;
        }
        foreach ($media_items as $index => $media) {
          if (!isset($captions[$index])) {
            continue;
          }
          $media->set('name', $captions[$index][0]);
          $translation = _indart_site_ru_translation($media);
          $translation->set('name', $captions[$index][1]);
          $translation->setNewRevision(FALSE);
          $translation->save();
          $updated++;
        }
        break;
      }
    }
  }

  $weights = [
    'Despre noi' => 0,
    'Blog' => 1,
    'Plată' => 2,
    'Livrare și montare' => 3,
    'Garanție' => 4,
    'Întrebări frecvente' => 5,
    'Contacte' => 6,
  ];
  $links = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  foreach ($links->loadMultiple($links->getQuery()->accessCheck(FALSE)->execute()) as $link) {
    $title = (string) $link->label();
    if ($title === 'Arhitecți & designeri · B2B' && $link->getMenuName() !== 'indart_footer_2') {
      $link->set('menu_name', 'indart_footer_2');
      $link->set('weight', 20);
      $link->save();
      $updated++;
      continue;
    }
    if ($link->getMenuName() === 'indart_footer_3' && isset($weights[$title]) && (int) $link->getWeight() !== $weights[$title]) {
      $link->set('weight', $weights[$title]);
      $link->save();
      $updated++;
    }
  }

  $russian = indart_site_deploy_homepage_russian();
  return "Homepage finish: $updated. $russian";
}

/**
 * Russian footer labels that the homepage comparison reads.
 */
function _indart_site_translate_footer_ru(): int {
  $updated = 0;
  $menus = [
    'Proiectare 3D' => '3D-проектирование',
    'Arhitecți & designeri · B2B' => 'Архитекторам и дизайнерам · B2B',
    'Livrare și montare' => 'Доставка и сборка',
    'Întrebări frecvente' => 'Частые вопросы',
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  foreach ($storage->loadMultiple($storage->getQuery()->accessCheck(FALSE)->execute()) as $link) {
    $title = (string) $link->label();
    if (!isset($menus[$title])) {
      continue;
    }
    $translation = _indart_site_ru_translation($link);
    $translation->set('title', $menus[$title]);
    $translation->save();
    $updated++;
  }
  $blocks = \Drupal::entityTypeManager()->getStorage('block_content');
  foreach ($blocks->loadMultiple($blocks->getQuery()->accessCheck(FALSE)->execute()) as $block) {
    if (!$block->hasField('body') || $block->get('body')->isEmpty()) {
      continue;
    }
    $body = (string) $block->get('body')->value;
    $replacement = NULL;
    if (str_contains($body, 'or. Chișinău, str. Miron Costin 7')) {
      $replacement = str_replace('or. Chișinău, str. Miron Costin 7', 'г. Кишинёв, ул. Мирон Костин, 7', $body);
    }
    elseif (str_contains($body, 'Toate drepturile rezervate.')) {
      $replacement = str_replace('Toate drepturile rezervate.', 'Все права защищены.', $body);
    }
    if ($replacement === NULL) {
      continue;
    }
    $translation = _indart_site_ru_translation($block);
    $value = $block->get('body')->getValue();
    $value[0]['value'] = $replacement;
    $translation->set('body', $value);
    $translation->save();
    $updated++;
  }
  return $updated;
}

/**
 * Match the Dormitor category page to the approved prototype.
 */
function indart_site_deploy_category_dormitor(): string {
  $updated = 0;
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $dormitor = $terms->load(2);
  if ($dormitor instanceof TermInterface && $dormitor->label() === 'Dormitor') {
    $dormitor->set('field_card_tagline', "Mobilă pentru\n|dormitor.");
    $dormitor->set('field_intro', [
      'value' => 'Seturi de dormitor, paturi, saltele și dulapuri INDART. Modele gata de ales și mobilă la comandă, după dimensiunile tale.',
      'format' => 'basic_html',
    ]);
    $dormitor->set('description', [
      'value' => 'Patul dă tonul întregului dormitor, de aceea la INDART îl producem noi înșine și îl adaptăm interiorului și dimensiunilor camerei tale. În catalog găsești paturi matrimoniale, paturi tapițate cu tăblie moale și modele cu ladă de depozitare. Nu ai găsit varianta potrivită? <a href="/mobila-la-comanda">Realizăm patul la comandă</a>, cu tapițeria și culoarea dorite.',
      'format' => 'basic_html',
    ]);
    $dormitor->setNewRevision(FALSE);
    $dormitor->save();
    $updated++;
    $ru = _indart_site_ru_translation($dormitor);
    $ru->set('field_card_tagline', "Мебель\nдля |спальни.");
    $ru->set('field_intro', [
      'value' => 'Спальные гарнитуры, кровати, матрасы и шкафы INDART. Готовые модели и мебель на заказ по вашим размерам.',
      'format' => 'basic_html',
    ]);
    $ru->set('description', [
      'value' => 'Кровать задаёт тон всей спальне, поэтому в INDART мы производим её сами и адаптируем под интерьер и размеры вашей комнаты. В каталоге — двуспальные кровати, мягкие кровати с мягким изголовьем и модели с ящиком для хранения. Не нашли подходящий вариант? <a href="/ru/mebel-na-zakaz">Сделаем кровать на заказ</a> — с нужной обивкой и цветом.',
      'format' => 'basic_html',
    ]);
    $ru->setNewRevision(FALSE);
    $ru->save();
    $updated++;
  }

  $tabNames = [
    26 => ['Seturi pentru dormitor', 'Спальные гарнитуры'],
    41 => ['Paturi single', 'Односпальные кровати'],
    42 => ['Dulapuri', 'Шкафы'],
  ];
  foreach ($tabNames as $tid => [$roName, $ruName]) {
    $term = $terms->load($tid);
    if (!$term instanceof TermInterface) {
      continue;
    }
    if ($term->label() !== $roName) {
      $term->setName($roName);
      $term->setNewRevision(FALSE);
      $term->save();
      $updated++;
    }
    $translation = _indart_site_ru_translation($term);
    if ($translation->label() !== $ruName) {
      $translation->setName($ruName);
      $translation->setNewRevision(FALSE);
      $translation->save();
      $updated++;
    }
  }

  $banner = \Drupal::entityTypeManager()->getStorage('paragraph')->load(3629);
  if ($banner && (string) $banner->label() !== '') {
    _indart_site_category_banner($banner, [
      'eyebrow' => 'INDART / la comandă',
      'title' => "Un dormitor\npe măsura ta.",
      'lead' => 'Fiecare încăpere are proporțiile ei. Putem adapta dimensiunile patului, tăblia, noptierele și dulapul — sau proiectăm totul de la zero.',
      'link' => 'Solicită proiectul',
    ], [
      'eyebrow' => 'INDART / на заказ',
      'title' => "Спальня\nпо вашим меркам.",
      'lead' => 'У каждой комнаты свои пропорции. Можем изменить размеры кровати, изголовье, тумбы и шкаф — или спроектировать всё с нуля.',
      'link' => 'Заказать проект',
    ]);
    $updated++;
  }

  $faq = \Drupal::entityTypeManager()->getStorage('paragraph')->load(3635);
  if ($faq && $faq->hasField('field_title')) {
    $faq->set('field_eyebrow', 'Ghid INDART');
    $faq->set('field_title', "Alege dormitorul\npotrivit.");
    $faq->set('field_intro', [
      'value' => '<p>În această secțiune găsești mobila pentru dormitor produsă de noi. Le poți alege în același stil și aceleași dimensiuni sau le poți comanda după măsurile tale.</p>',
      'format' => 'basic_html',
    ]);
    $faq->setNewRevision(FALSE);
    $faq->save();
    $faqRu = _indart_site_ru_translation($faq);
    $faqRu->set('field_eyebrow', 'Гид INDART');
    $faqRu->set('field_title', "Как выбрать\nспальню.");
    $faqRu->set('field_intro', [
      'value' => '<p>Здесь собрана мебель для спальни нашего производства. Её можно выбрать в одном стиле и размере или заказать по вашим меркам.</p>',
      'format' => 'basic_html',
    ]);
    $faqRu->setNewRevision(FALSE);
    $faqRu->save();
    $ruItems = [
      'De unde începi când alegi dormitorul' => ['С чего начать выбор спальни', '<p>Начните с размера комнаты и матраса. Затем выберите стиль изголовья и решите, нужен ли ящик для хранения.</p>'],
      'Set pentru dormitor sau piese separate' => ['Гарнитур или отдельные предметы', '<p>Гарнитур гарантирует единый дизайн. Отдельные предметы дают свободу — а отделку мы подберём сами.</p>'],
      'Ce dimensiune alegi?' => ['Какой размер выбрать?', '<p>Самые популярные — 160 × 200 и 180 × 200 см. Для небольших комнат советуем 140 × 200 см.</p>'],
      'Paturi pentru adulți, copii și adolescenți' => ['Кровати для взрослых, детей и подростков', '<p>Есть односпальные и двуспальные модели; для детской проектируем и мебель на заказ.</p>'],
      'Livrare, montaj și magazine' => ['Доставка, сборка и магазины', '<p>Доставляем и собираем по всей Молдове. Модели можно посмотреть в шоурумах в Кишинёве.</p>'],
    ];
    foreach ($faq->get('field_items') as $item) {
      $row = $item->entity;
      if (!$row || !$row->hasField('field_title')) {
        continue;
      }
      $source = (string) $row->getUntranslated()->get('field_title')->value;
      if (!isset($ruItems[$source])) {
        continue;
      }
      $translation = _indart_site_ru_translation($row);
      $translation->set('field_title', $ruItems[$source][0]);
      $translation->set('field_text', ['value' => $ruItems[$source][1], 'format' => 'basic_html']);
      $translation->setNewRevision(FALSE);
      $translation->save();
      $updated++;
    }
  }

  $consult = \Drupal::entityTypeManager()->getStorage('paragraph')->load(3636);
  if ($consult && $consult->hasField('field_title')) {
    $consult->set('field_eyebrow', 'Consultanță INDART');
    $consult->set('field_title', "Hai să alegem\nîmpreună.");
    $link = $consult->get('field_link')->getValue();
    if ($link) {
      $link[0]['title'] = 'Cere o consultație';
      $consult->set('field_link', $link);
    }
    $consult->setNewRevision(FALSE);
    $consult->save();
    $consultRu = _indart_site_ru_translation($consult);
    $consultRu->set('field_eyebrow', 'Консультация INDART');
    $consultRu->set('field_title', "Давайте выберем\nвместе.");
    $ruLink = $consultRu->get('field_link')->getValue();
    if ($ruLink) {
      $ruLink[0]['title'] = 'Получить консультацию';
      $consultRu->set('field_link', $ruLink);
    }
    $consultRu->setNewRevision(FALSE);
    $consultRu->save();
    $updated++;
  }

  $catalog = [
    ['titles' => ['Venezia'], 'name' => 'Venezia', 'weight' => 1, 'price' => 21840, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Milana'], 'name' => 'Milana', 'weight' => 2, 'price' => 12950, 'kicker' => ['set de dormitor', 'спальный гарнитур']],
    ['titles' => ['Eliza'], 'name' => 'Eliza', 'weight' => 3, 'price' => 12950, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Lira'], 'name' => 'Lira', 'weight' => 4, 'price' => 11940, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Kubo'], 'name' => 'Kubo', 'weight' => 5, 'price' => 9820, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Loft'], 'name' => 'Loft', 'weight' => 6, 'price' => 12420, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Vellora'], 'name' => 'Vellora', 'weight' => 7, 'price' => 13280, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Corina'], 'name' => 'Corina', 'weight' => 8, 'price' => 14870, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Mona Liza', 'Mona'], 'name' => 'Mona', 'weight' => 9, 'price' => 18480, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Mia'], 'name' => 'Mia', 'weight' => 10, 'price' => 0, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Gracia'], 'name' => 'Gracia', 'weight' => 11, 'price' => 0, 'kicker' => ['Patul', 'кровать']],
    ['titles' => ['Set Alba'], 'name' => 'Set Alba', 'weight' => 12, 'price' => 0, 'kicker' => ['set de dormitor', 'спальный гарнитур']],
    ['titles' => ['Dulap Basic', 'Basic'], 'name' => 'Basic', 'weight' => 13, 'price' => 0, 'kicker' => ['Dulap', 'шкаф']],
  ];
  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  foreach ($catalog as $spec) {
    $node = NULL;
    foreach ($spec['titles'] as $title) {
      $found = $nodes->loadByProperties(['type' => 'product', 'title' => $title]);
      $node = $found ? reset($found) : NULL;
      if ($node instanceof NodeInterface) {
        break;
      }
    }
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $node->set('field_weight', $spec['weight']);
    $node->set('field_kicker', $spec['kicker'][0]);
    if ($node->label() !== $spec['name']) {
      $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $node->id(), 'ro');
      $node->set('path', ['alias' => $alias, 'pathauto' => 0]);
      $node->setTitle($spec['name']);
    }
    $node->setNewRevision(FALSE);
    $node->save();
    _indart_site_category_price($node, (float) $spec['price']);
    if ($node->hasTranslation('ru')) {
      $translation = $node->getTranslation('ru');
      $translation->set('field_kicker', $spec['kicker'][1]);
      if ($node->hasField('field_badge') && $translation->hasField('field_badge')) {
        $translation->set('field_badge', $node->get('field_badge')->getValue());
      }
      if ($translation->label() !== $spec['name']) {
        $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $node->id(), 'ru');
        $translation->set('path', ['alias' => $alias, 'pathauto' => 0]);
        $translation->setTitle($spec['name']);
      }
      $translation->setNewRevision(FALSE);
      $translation->save();
    }
    $updated++;
  }

  $strings = [
    'Sortează' => 'Сортировка',
    'Recomandate' => 'Рекомендуемые',
    'Preț crescător' => 'Цена по возрастанию',
    'Preț descrescător' => 'Цена по убыванию',
    'Noutăți' => 'Новинки',
    'Vino în showroom' => 'Прийти в шоурум',
  ];
  foreach ($strings as $source => $translation) {
    _indart_site_ru_ui($source, $translation);
  }
  return 'dormitor category copy: ' . $updated;
}

/**
 * Writes the Dormitor banner lead and Russian FAQ onto the term's own paragraphs.
 *
 * The first pass addressed fixed paragraph ids from the local database. On the
 * server those ids are different paragraphs, so the rendered blocks kept the
 * empty lead and the Romanian FAQ.
 */
function indart_site_deploy_category_dormitor_blocks(): string {
  $dormitor = NULL;
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
    'vid' => 'category',
    'name' => 'Dormitor',
  ]);
  foreach ($terms as $term) {
    if ($term instanceof TermInterface && $term->label() === 'Dormitor') {
      $dormitor = $term;
      break;
    }
  }
  if (!$dormitor instanceof TermInterface || !$dormitor->hasField('field_components')) {
    return 'Dormitor components were not found.';
  }

  $updated = 0;
  $ruItems = [
    'De unde începi când alegi dormitorul' => ['С чего начать выбор спальни', '<p>Начните с размера комнаты и матраса. Затем выберите стиль изголовья и решите, нужен ли ящик для хранения.</p>'],
    'Set pentru dormitor sau piese separate' => ['Гарнитур или отдельные предметы', '<p>Гарнитур гарантирует единый дизайн. Отдельные предметы дают свободу — а отделку мы подберём сами.</p>'],
    'Ce dimensiune alegi?' => ['Какой размер выбрать?', '<p>Самые популярные — 160 × 200 и 180 × 200 см. Для небольших комнат советуем 140 × 200 см.</p>'],
    'Paturi pentru adulți, copii și adolescenți' => ['Кровати для взрослых, детей и подростков', '<p>Есть односпальные и двуспальные модели; для детской проектируем и мебель на заказ.</p>'],
    'Livrare, montaj și magazine' => ['Доставка, сборка и магазины', '<p>Доставляем и собираем по всей Молдове. Модели можно посмотреть в шоурумах в Кишинёве.</p>'],
  ];
  foreach ($dormitor->get('field_components')->referencedEntities() as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface) {
      continue;
    }
    if ($paragraph->bundle() === 'cta_banner' && $paragraph->hasField('field_image') && !$paragraph->get('field_image')->isEmpty()) {
      _indart_site_category_banner($paragraph, [
        'eyebrow' => 'INDART / la comandă',
        'title' => "Un dormitor\npe măsura ta.",
        'lead' => 'Fiecare încăpere are proporțiile ei. Putem adapta dimensiunile patului, tăblia, noptierele și dulapul — sau proiectăm totul de la zero.',
        'link' => 'Solicită proiectul',
      ], [
        'eyebrow' => 'INDART / на заказ',
        'title' => "Спальня\nпо вашим меркам.",
        'lead' => 'У каждой комнаты свои пропорции. Можем изменить размеры кровати, изголовье, тумбы и шкаф — или спроектировать всё с нуля.',
        'link' => 'Заказать проект',
      ]);
      $updated++;
      continue;
    }
    if ($paragraph->bundle() === 'faq_accordion' && $paragraph->hasField('field_title')) {
      $paragraph->set('field_eyebrow', 'Ghid INDART');
      $paragraph->set('field_title', "Alege dormitorul\npotrivit.");
      $paragraph->set('field_intro', [
        'value' => '<p>În această secțiune găsești mobila pentru dormitor produsă de noi. Le poți alege în același stil și aceleași dimensiuni sau le poți comanda după măsurile tale.</p>',
        'format' => 'basic_html',
      ]);
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $faqRu = _indart_site_ru_translation($paragraph);
      $faqRu->set('field_eyebrow', 'Гид INDART');
      $faqRu->set('field_title', "Как выбрать\nспальню.");
      $faqRu->set('field_intro', [
        'value' => '<p>Здесь собрана мебель для спальни нашего производства. Её можно выбрать в одном стиле и размере или заказать по вашим меркам.</p>',
        'format' => 'basic_html',
      ]);
      $faqRu->setNewRevision(FALSE);
      $faqRu->save();
      foreach ($paragraph->get('field_items') as $item) {
        $row = $item->entity;
        if (!$row || !$row->hasField('field_title')) {
          continue;
        }
        $source = (string) $row->getUntranslated()->get('field_title')->value;
        if (!isset($ruItems[$source])) {
          continue;
        }
        $translation = _indart_site_ru_translation($row);
        $translation->set('field_title', $ruItems[$source][0]);
        $translation->set('field_text', [
          'value' => $ruItems[$source][1],
          'format' => 'basic_html',
        ]);
        $translation->setNewRevision(FALSE);
        $translation->save();
      }
      $updated++;
      continue;
    }
    if ($paragraph->bundle() === 'cta_banner' && $paragraph->hasField('field_link')) {
      $link = $paragraph->get('field_link')->getValue();
      if ($link) {
        $link[0]['title'] = 'Cere o consultație';
        $paragraph->set('field_link', $link);
      }
      $paragraph->set('field_eyebrow', 'Consultanță INDART');
      $paragraph->set('field_title', "Hai să alegem\nîmpreună.");
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $consultRu = _indart_site_ru_translation($paragraph);
      $consultRu->set('field_eyebrow', 'Консультация INDART');
      $consultRu->set('field_title', "Давайте выберем\nвместе.");
      $ruLink = $consultRu->get('field_link')->getValue() ?: $paragraph->getUntranslated()->get('field_link')->getValue();
      if ($ruLink) {
        $ruLink[0]['title'] = 'Получить консультацию';
        $consultRu->set('field_link', $ruLink);
      }
      $consultRu->setNewRevision(FALSE);
      $consultRu->save();
      $updated++;
    }
  }
  return 'dormitor blocks: ' . $updated;
}

/**
 * Sets category H1s, retires empty top-level terms, and regenerates aliases.
 */
function indart_site_deploy_category_index(): string {
  $titles = [
    'Dormitor' => ["Mobilă pentru\ndormitor.", 'dormitor.', "Мебель\nдля спальни.", 'спальни.'],
    'Mobilier tapițat' => ["Mobilier\ntapițat.", 'tapițat.', "Мягкая\nмебель.", 'мебель.'],
    'Dulapuri' => ["Dulapuri și\ndressinguri.", 'dressinguri.', "Шкафы и\nгардеробные.", 'гардеробные.'],
    'Mobilier living' => ["Mobilier pentru\nliving.", 'living.', "Мебель для\nгостиной.", 'гостиной.'],
    'Home office' => ["Mobilier pentru\nbirou.", 'birou.', "Мебель для\nкабинета.", 'кабинета.'],
    'Mobilier comercial' => ["Mobilier\ncomercial.", 'comercial.', "Коммерческая\nмебель.", 'мебель.'],
    'Bucătării' => ["Bucătării\nla comandă.", 'la comandă.', "Кухни\nна заказ.", 'на заказ.'],
    'Camera copiilor' => ["Mobilier pentru\ncamera copiilor.", 'camera copiilor.', "Мебель для\nдетской.", 'детской.'],
    'Hol de intrare' => ["Mobilier pentru\nhol.", 'hol.', "Мебель для\nприхожей.", 'прихожей.'],
    'Paturi' => ["Paturi pentru\ndormitor.", 'dormitor.', "Кровати для\nспальни.", 'спальни.'],
    'Saltele' => ["Saltele pentru\ndormitor.", 'dormitor.', "Матрасы для\nспальни.", 'спальни.'],
    'Seturi pentru dormitor' => ["Seturi pentru\ndormitor.", 'dormitor.', "Гарнитуры для\nспальни.", 'спальни.'],
    'Paturi single' => ["Paturi\nsingle.", 'single.', "Односпальные\nкровати.", 'кровати.'],
    'Paturi tapițate' => ["Paturi\ntapițate.", 'tapițate.', "Мягкие\nкровати.", 'кровати.'],
    'Canapele extensibile' => ["Canapele\nextensibile.", 'extensibile.', "Раскладные\nдиваны.", 'диваны.'],
    'Canapele lounge' => ["Canapele\nlounge.", 'lounge.', "Лаунж\nдиваны.", 'диваны.'],
    'Canapele modulare' => ["Canapele\nmodulare.", 'modulare.', "Модульные\nдиваны.", 'диваны.'],
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $updated = 0;
  foreach ($storage->loadByProperties(['vid' => 'category']) as $term) {
    if (!$term instanceof TermInterface || !isset($titles[$term->label()])) {
      continue;
    }
    [$roTitle, $roEm, $ruTitle, $ruEm] = $titles[$term->label()];
    _indart_site_set_display_title($term, $roTitle, $roEm, $ruTitle, $ruEm);
    $updated++;
  }

  $dormitorWardrobes = NULL;
  foreach ($storage->loadByProperties(['vid' => 'category', 'name' => 'Dulapuri']) as $term) {
    if (!$term instanceof TermInterface) {
      continue;
    }
    $parents = $storage->loadParents($term->id());
    $parent = $parents ? reset($parents) : NULL;
    if ($parent instanceof TermInterface && $parent->label() === 'Dormitor') {
      $dormitorWardrobes = $term;
      _indart_site_set_display_title($term, "Dulapuri pentru\ndormitor.", 'dormitor.', "Шкафы для\nспальни.", 'спальни.');
      $updated++;
    }
  }
  unset($dormitorWardrobes);

  $generator = \Drupal::service('pathauto.generator');
  foreach ($storage->loadTree('category', 0, NULL, TRUE) as $term) {
    if (!$term instanceof TermInterface || !$term->isPublished()) {
      continue;
    }
    $term->path->pathauto = PathautoState::CREATE;
    $generator->updateEntityAlias($term, 'bulkupdate', ['force' => TRUE]);
    if ($term->hasTranslation('ru')) {
      $translation = $term->getTranslation('ru');
      $translation->path->pathauto = PathautoState::CREATE;
      $generator->updateEntityAlias($translation, 'bulkupdate', ['force' => TRUE]);
    }
  }

  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  foreach ($nodes->loadByProperties(['type' => 'product']) as $node) {
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $node->path->pathauto = PathautoState::CREATE;
    $generator->updateEntityAlias($node, 'bulkupdate', ['force' => TRUE]);
    if ($node->hasTranslation('ru')) {
      $translation = $node->getTranslation('ru');
      $translation->path->pathauto = PathautoState::CREATE;
      $generator->updateEntityAlias($translation, 'bulkupdate', ['force' => TRUE]);
    }
    $updated++;
  }

  $kitchens = NULL;
  foreach ($nodes->loadByProperties(['type' => 'page', 'title' => 'Bucătării la comandă']) as $node) {
    if (!$node instanceof NodeInterface) {
      continue;
    }
    if (!$node->isPublished()) {
      $node->path->pathauto = PathautoState::SKIP;
      $node->setNewRevision(FALSE);
      $node->save();
      $aliases = \Drupal::entityTypeManager()->getStorage('path_alias')->loadByProperties([
        'path' => '/node/' . $node->id(),
      ]);
      foreach ($aliases as $alias) {
        $alias->delete();
      }
      continue;
    }
    $kitchens = $node;
  }
  if ($kitchens instanceof NodeInterface) {
    _indart_site_delete_redirect('bucatarii', 'ro');
    $kitchens->set('path', ['alias' => '/bucatarii', 'pathauto' => PathautoState::SKIP]);
    $kitchens->setNewRevision(FALSE);
    $kitchens->save();
    $alias_storage = \Drupal::entityTypeManager()->getStorage('path_alias');
    foreach ($alias_storage->loadByProperties(['path' => '/node/' . $kitchens->id(), 'langcode' => 'ro']) as $alias) {
      if ($alias->getAlias() === '/bucatarii-la-comanda') {
        $alias->delete();
      }
    }
    _indart_site_ensure_redirect('bucatarii-la-comanda', '/node/' . $kitchens->id(), 'ro');
    _indart_site_ensure_redirect('catalog/bucatarii', '/node/' . $kitchens->id(), 'ro');
    _indart_site_ensure_redirect('catalog/kukhni', '/node/' . $kitchens->id(), 'ru');
  }

  foreach (['Bucătării', 'Camera copiilor', 'Hol de intrare'] as $name) {
    foreach ($storage->loadByProperties(['vid' => 'category', 'name' => $name]) as $term) {
      if (!$term instanceof TermInterface) {
        continue;
      }
      $term->setUnpublished();
      $term->path->pathauto = PathautoState::SKIP;
      $term->setNewRevision(FALSE);
      $term->save();
      if ($term->hasTranslation('ru')) {
        $translation = $term->getTranslation('ru');
        $translation->setUnpublished();
        $translation->path->pathauto = PathautoState::SKIP;
        $translation->setNewRevision(FALSE);
        $translation->save();
      }
      $aliases = \Drupal::entityTypeManager()->getStorage('path_alias')->loadByProperties([
        'path' => '/taxonomy/term/' . $term->id(),
      ]);
      foreach ($aliases as $alias) {
        $alias->delete();
      }
      $updated++;
    }
  }

  _indart_site_flatten_redirects();
  if (\Drupal::hasService('simple_sitemap.generator')) {
    // Deploy hooks run before the cache rebuild, so the new sitemap alter is
    // not in the cached implementation list yet.
    \Drupal::moduleHandler()->resetImplementations();
    $generator = \Drupal::service('simple_sitemap.generator');
    $generator->rebuildQueue();
    $worker = \Drupal::service('simple_sitemap.queue_worker');
    $guard = 0;
    do {
      $before = $worker->getQueuedElementCount(TRUE) ?? 0;
      $generator->generate('backend');
      $after = $worker->getQueuedElementCount(TRUE) ?? 0;
      $guard++;
    } while ($after > 0 && $after < $before && $guard < 30);
  }
  return 'category index: ' . $updated;
}

/**
 * Stores the H1 and its emphasised phrase on both languages of a term.
 */
function _indart_site_set_display_title(TermInterface $term, string $roTitle, string $roEm, string $ruTitle, string $ruEm): void {
  if (!$term->hasField('field_display_title')) {
    return;
  }
  $term = $term->getUntranslated();
  $term->set('field_display_title', $roTitle);
  $term->set('field_title_emphasis', $roEm);
  if ($term->hasField('field_card_tagline') && str_contains((string) $term->get('field_card_tagline')->value, '|')) {
    $term->set('field_card_tagline', NULL);
  }
  $term->setNewRevision(FALSE);
  $term->save();
  $translation = _indart_site_ru_translation($term);
  $translation->set('field_display_title', $ruTitle);
  $translation->set('field_title_emphasis', $ruEm);
  if ($translation->hasField('field_card_tagline') && str_contains((string) $translation->get('field_card_tagline')->value, '|')) {
    $translation->set('field_card_tagline', NULL);
  }
  $translation->setNewRevision(FALSE);
  $translation->save();
}

/**
 * Adds a 301 when that source does not already redirect.
 */
function _indart_site_ensure_redirect(string $source, string $uri, string $langcode): void {
  $existing = \Drupal::entityTypeManager()->getStorage('redirect')->loadByProperties([
    'redirect_source__path' => $source,
    'language' => $langcode,
  ]);
  if ($existing) {
    $redirect = reset($existing);
    $redirect->setRedirect($uri);
    $redirect->setStatusCode(301);
    $redirect->save();
    return;
  }
  Redirect::create([
    'redirect_source' => $source,
    'redirect_redirect' => 'internal:' . $uri,
    'language' => $langcode,
    'status_code' => 301,
  ])->save();
}

/**
 * Removes one redirect source so a real alias can take the path.
 */
function _indart_site_delete_redirect(string $source, string $langcode): void {
  $existing = \Drupal::entityTypeManager()->getStorage('redirect')->loadByProperties([
    'redirect_source__path' => $source,
    'language' => $langcode,
  ]);
  foreach ($existing as $redirect) {
    $redirect->delete();
  }
}

/**
 * Points redirects that land on another redirect straight at the final path.
 */
function _indart_site_flatten_redirects(): void {
  $storage = \Drupal::entityTypeManager()->getStorage('redirect');
  $bySource = [];
  foreach ($storage->loadMultiple() as $redirect) {
    $bySource[$redirect->getSource()['path'] . '|' . $redirect->language()->getId()] = $redirect;
  }
  foreach ($bySource as $redirect) {
    $target = (string) ($redirect->getRedirect()['uri'] ?? '');
    $langcode = $redirect->language()->getId();
    $guard = 0;
    while ($guard < 6 && str_starts_with($target, 'internal:/')) {
      $path = ltrim(substr($target, strlen('internal:')), '/');
      $path = preg_replace('/[?#].*$/', '', $path) ?? $path;
      $next = $bySource[$path . '|' . $langcode] ?? $bySource[$path . '|und'] ?? NULL;
      if (!$next || $next->id() === $redirect->id()) {
        break;
      }
      $target = (string) ($next->getRedirect()['uri'] ?? '');
      $guard++;
    }
    $current = (string) ($redirect->getRedirect()['uri'] ?? '');
    if ($target !== '' && $target !== $current) {
      $redirect->setRedirect(str_starts_with($target, 'internal:') ? substr($target, strlen('internal:')) : $target);
      $redirect->save();
    }
  }
}

/**
 * Write both languages of a category banner paragraph.
 *
 * @param array<string, string> $ro
 * @param array<string, string> $ru
 */
function _indart_site_category_banner(object $paragraph, array $ro, array $ru): void {
  $paragraph->set('field_eyebrow', $ro['eyebrow']);
  $paragraph->set('field_title', $ro['title']);
  $paragraph->set('field_lead', ['value' => '<p>' . $ro['lead'] . '</p>', 'format' => 'basic_html']);
  $link = $paragraph->get('field_link')->getValue();
  if ($link) {
    $link[0]['title'] = $ro['link'];
    $paragraph->set('field_link', $link);
  }
  $paragraph->setNewRevision(FALSE);
  $paragraph->save();
  $translation = _indart_site_ru_translation($paragraph);
  $translation->set('field_eyebrow', $ru['eyebrow']);
  $translation->set('field_title', $ru['title']);
  $translation->set('field_lead', ['value' => '<p>' . $ru['lead'] . '</p>', 'format' => 'basic_html']);
  $ruLink = $translation->get('field_link')->getValue() ?: $paragraph->getUntranslated()->get('field_link')->getValue();
  if ($ruLink) {
    $ruLink[0]['title'] = $ru['link'];
    $translation->set('field_link', $ruLink);
  }
  $translation->setNewRevision(FALSE);
  $translation->save();
}

/**
 * Puts back Venezia size prices zeroed by a translation that shared them.
 */
function _indart_site_restore_venezia_prices(): void {
  $prices = [
    809 => '21840.00',
    810 => '21840.00',
    811 => '23290.00',
    812 => '24780.00',
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  foreach ($prices as $id => $price) {
    $paragraph = $storage->load($id);
    if (!$paragraph || !$paragraph->hasField('field_price')) {
      continue;
    }
    if ((float) $paragraph->get('field_price')->value !== 0.0) {
      continue;
    }
    $paragraph->set('field_price', $price);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    if ($paragraph->hasTranslation('ru')) {
      $translation = $paragraph->getTranslation('ru');
      $translation->set('field_price', $price);
      $translation->setNewRevision(FALSE);
      $translation->save();
    }
  }
}

function _indart_site_category_price(NodeInterface $node, float $target): void {
  _indart_site_restore_venezia_prices();
  $node = $node->getUntranslated();
  if (!$node->hasField('field_variants')) {
    return;
  }
  $variants = $node->get('field_variants')->referencedEntities();
  $write = static function (object $paragraph, string $value): void {
    $paragraph->set('field_price', $value);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    if ($paragraph->hasTranslation('ru')) {
      $translation = $paragraph->getTranslation('ru');
      if ($translation->hasField('field_price')) {
        $translation->set('field_price', $value);
        $translation->setNewRevision(FALSE);
        $translation->save();
      }
    }
  };
  if ($target <= 0) {
    foreach ($variants as $paragraph) {
      $write($paragraph, '0');
    }
    return;
  }
  $cheapest = NULL;
  $min = NULL;
  foreach ($variants as $paragraph) {
    $price = (float) ($paragraph->get('field_price')->value ?? 0);
    if ($price <= 0) {
      continue;
    }
    if ($min === NULL || $price < $min) {
      $min = $price;
      $cheapest = $paragraph;
    }
  }
  if ($cheapest && $min !== $target) {
    $write($cheapest, number_format($target, 2, '.', ''));
  }
}

/**
 * Russian interface translation used by the category toolbar and buttons.
 */
function _indart_site_ru_ui(string $source, string $translation): void {
  $storage = \Drupal::service('locale.storage');
  $string = $storage->findString(['source' => $source, 'context' => 'indart']);
  if (!$string) {
    $storage->createString(['source' => $source, 'context' => 'indart'])->save();
    $string = $storage->findString(['source' => $source, 'context' => 'indart']);
  }
  if (!$string || !$string->getId()) {
    return;
  }
  $existing = $storage->findTranslation(['lid' => $string->getId(), 'language' => 'ru']);
  if ($existing && !$existing->isNew()) {
    $existing->setString($translation);
    $existing->setCustomized();
    $existing->save();
    return;
  }
  $storage->createTranslation([
    'lid' => $string->getId(),
    'language' => 'ru',
    'translation' => $translation,
  ])->setCustomized()->save();
}

/**
 * Walk the front page and write Russian values for known Romanian strings.
 */
function _indart_site_translate_homepage_tree(array $map): int {
  $front = \Drupal::config('system.site')->get('page.front');
  if (!is_string($front) || !preg_match('#^/node/(\d+)$#', $front, $matches)) {
    return 0;
  }
  $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $matches[1]);
  if (!$node instanceof NodeInterface || !$node->hasField('field_components')) {
    return 0;
  }
  $updated = 0;
  $walk = function (object $entity) use (&$walk, $map, &$updated): void {
    if (!method_exists($entity, 'getFields')) {
      return;
    }
    foreach ($entity->getFields() as $name => $field) {
      if (!str_starts_with($name, 'field_') || $field->isEmpty()) {
        continue;
      }
      $type = $field->getFieldDefinition()->getType();
      if ($type === 'entity_reference_revisions') {
        foreach ($field->referencedEntities() as $child) {
          $walk($child);
        }
        continue;
      }
      if ($type === 'entity_reference') {
        foreach ($field->referencedEntities() as $child) {
          if ($child instanceof \Drupal\media\MediaInterface) {
            $updated += _indart_site_set_ru_value($child, 'name', $map);
          }
        }
        continue;
      }
      if ($type === 'link') {
        $changed = FALSE;
        $translation = NULL;
        $values = $entity->get($name)->getValue();
        foreach ($values as $delta => $item) {
          $title = (string) ($item['title'] ?? '');
          if (!isset($map[$title])) {
            continue;
          }
          $translation = _indart_site_ru_translation($entity);
          $values[$delta]['title'] = $map[$title];
          $changed = TRUE;
          $updated++;
        }
        if ($changed && $translation) {
          $translation->set($name, $values);
          $translation->setNewRevision(FALSE);
          $translation->save();
        }
        continue;
      }
      $raw = (string) $entity->getUntranslated()->get($name)->value;
      if (!isset($map[$raw])) {
        continue;
      }
      $translation = _indart_site_ru_translation($entity);
      $value = $entity->getUntranslated()->get($name)->getValue();
      if (isset($value[0]['value'])) {
        $value[0]['value'] = $map[$raw];
      }
      $translation->set($name, $value);
      $translation->setNewRevision(FALSE);
      $translation->save();
      $updated++;
    }
  };
  foreach ($node->get('field_components') as $item) {
    if ($item->entity) {
      $walk($item->entity);
    }
  }
  return $updated;
}

/**
 * Russian translation of an entity, created from the source when missing.
 */
function _indart_site_ru_translation(object $entity): object {
  if ($entity->hasTranslation('ru')) {
    return $entity->getTranslation('ru');
  }
  $values = $entity->toArray();
  $values['langcode'] = 'ru';
  return $entity->addTranslation('ru', $values);
}

/**
 * Set the Russian media name when the source name is in the map.
 */
function _indart_site_set_ru_value(object $entity, string $field, array $map): int {
  if (!$entity->hasField($field) || $entity->get($field)->isEmpty()) {
    return 0;
  }
  $raw = (string) $entity->getUntranslated()->get($field)->value;
  if (!isset($map[$raw])) {
    return 0;
  }
  $translation = _indart_site_ru_translation($entity);
  $translation->set($field, $map[$raw]);
  $translation->setNewRevision(FALSE);
  $translation->save();
  return 1;
}

function _indart_site_drop_node_redirects(array $sources): void {
  $storage = \Drupal::entityTypeManager()->getStorage('redirect');
  foreach ($sources as $source) {
    foreach ($storage->loadByProperties(['redirect_source__path' => $source]) as $redirect) {
      $target = $redirect->get('redirect_redirect')->first();
      if ($target && str_starts_with((string) $target->uri, 'internal:/node/')) {
        $redirect->delete();
      }
    }
  }
}

/**
 * Retires pages that have no design, adds subcategory meta descriptions and
 * restores product model names in Russian.
 *
 * - /paturi and /materiale-pentru-tapiterie redirect to the real pages.
 * - /arhitecti-designeri and /parteneriate-b2b have no prototype page (the
 *   prototype footer links "Arhitecți & designeri · B2B" to contacte.html), so
 *   they redirect to the contact page and the footer link follows.
 * - Subcategories without a description get one in RO and RU; the metatag
 *   default reads [term:description].
 * - Model names are not translated: RU keeps the Latin title.
 *
 * @see indart_site_deploy_category_index()
 */
function indart_site_deploy_retire_pages_and_meta(): string {
  $contactNid = (int) (\Drupal::config('indart_site.settings')->get('contact_page_nid') ?? 0);
  $aliasManager = \Drupal::service('path_alias.manager');
  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  $count = 0;

  $paturi = $aliasManager->getPathByAlias('/catalog/dormitor/paturi', 'ro');
  $materials = $aliasManager->getPathByAlias('/materiale', 'ro');
  $contact = $contactNid > 0 ? '/node/' . $contactNid : '';
  $retired = [
    '/paturi' => $paturi,
    '/materiale-pentru-tapiterie' => $materials,
    '/arhitecti-designeri' => $contact,
    '/parteneriate-b2b' => $contact,
  ];
  $moved = [];
  foreach ($retired as $roAlias => $target) {
    $systemPath = $aliasManager->getPathByAlias($roAlias, 'ro');
    if (!preg_match('#^/node/(\d+)$#', $systemPath, $matches) || !preg_match('#^/(node|taxonomy/term)/\d+$#', $target)) {
      continue;
    }
    $node = $nodes->load((int) $matches[1]);
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $sources = [];
    foreach (['ro', 'ru'] as $langcode) {
      $alias = $aliasManager->getAliasByPath($systemPath, $langcode);
      if ($alias !== $systemPath) {
        $sources[$langcode] = ltrim($alias, '/');
      }
    }
    foreach ($node->getTranslationLanguages() as $language) {
      $translation = $node->getTranslation($language->getId());
      $translation->setUnpublished();
      $translation->path->pathauto = PathautoState::SKIP;
    }
    $node->setNewRevision(FALSE);
    $node->save();
    foreach (\Drupal::entityTypeManager()->getStorage('path_alias')->loadByProperties(['path' => $systemPath]) as $pathAlias) {
      $pathAlias->delete();
    }
    foreach ($sources as $langcode => $source) {
      _indart_site_ensure_redirect($source, $target, $langcode);
    }
    $moved[ltrim($systemPath, '/')] = $target;
    $count++;
  }
  // Older redirects (legacy URLs) that still point at a retired node.
  foreach (\Drupal::entityTypeManager()->getStorage('redirect')->loadMultiple() as $redirect) {
    $uri = (string) ($redirect->getRedirect()['uri'] ?? '');
    $key = ltrim(substr($uri, strlen('internal:')), '/');
    if (str_starts_with($uri, 'internal:/') && isset($moved[$key])) {
      $redirect->setRedirect($moved[$key]);
      $redirect->save();
    }
  }

  // The footer link follows the prototype: it opens the contact page.
  if ($contactNid > 0) {
    foreach (\Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => 'indart_footer_2']) as $link) {
      if (!$link instanceof MenuLinkContentInterface) {
        continue;
      }
      if (!in_array((string) $link->get('link')->uri, ['entity:node/14', 'entity:node/15'], TRUE)) {
        continue;
      }
      foreach ($link->getTranslationLanguages() as $language) {
        $link->getTranslation($language->getId())->set('link', ['uri' => 'entity:node/' . $contactNid]);
      }
      $link->save();
      $count++;
    }
  }

  $descriptions = [
    'Canapele extensibile' => [
      '<p>Canapele extensibile INDART: stai confortabil ziua și ai loc de dormit noaptea, cu tapițeria aleasă de tine.</p>',
      '<p>Раскладные диваны INDART: днём удобное место для отдыха, ночью спальное место, обивка на ваш выбор.</p>',
    ],
    'Canapele lounge' => [
      '<p>Canapele lounge INDART pentru zone de relaxare: forme moi, tapițerie la alegere și dimensiuni potrivite camerei tale.</p>',
      '<p>Лаунж-диваны INDART для зон отдыха: мягкие формы, обивка на выбор и размеры под вашу комнату.</p>',
    ],
    'Canapele modulare' => [
      '<p>Canapele modulare INDART: îmbini modulele după spațiul tău și alegi tapițeria dintr-o gamă largă de țesături.</p>',
      '<p>Модульные диваны INDART: собирайте модули под своё пространство и выбирайте обивку из широкой палитры тканей.</p>',
    ],
    'Paturi' => [
      '<p>Paturi INDART pentru dormitor: modele tapițate sau cu ladă de depozitare, produse în atelierul nostru din Chișinău.</p>',
      '<p>Кровати INDART для спальни: мягкие модели и модели с ящиком для хранения, производство в нашей мастерской в Кишинёве.</p>',
    ],
    'Saltele' => [
      '<p>Saltele pentru dormitor, alese potrivit patului și dimensiunilor lui. Cere o recomandare în showroom-ul INDART.</p>',
      '<p>Матрасы для спальни, подобранные под кровать и её размеры. Попросите рекомендацию в шоуруме INDART.</p>',
    ],
    'Seturi pentru dormitor' => [
      '<p>Seturi pentru dormitor INDART: piese din aceeași linie, potrivite între ele, pentru un dormitor coerent.</p>',
      '<p>Спальные гарнитуры INDART: предметы из одной линии, подобранные друг к другу, для цельной спальни.</p>',
    ],
    'Paturi tapițate' => [
      '<p>Paturi tapițate INDART cu tăblie moale, în țesăturile și culorile alese de tine, produse în atelierul nostru.</p>',
      '<p>Мягкие кровати INDART с мягким изголовьем, в тканях и цветах на ваш выбор, производство в нашей мастерской.</p>',
    ],
    'Paturi single' => [
      '<p>Paturi single INDART pentru camere compacte, camera de oaspeți sau camera copilului, cu finisaje la alegere.</p>',
      '<p>Односпальные кровати INDART для небольших комнат, гостевой или детской, с отделкой на выбор.</p>',
    ],
    'Dulapuri' => [
      '<p>Dulapuri pentru dormitor INDART: spațiu de depozitare adaptat camerei tale, cu finisaje și compartimentări la alegere.</p>',
      '<p>Шкафы для спальни INDART: системы хранения под вашу комнату, с отделкой и наполнением на выбор.</p>',
    ],
  ];
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  foreach ($terms->loadByProperties(['vid' => 'category']) as $term) {
    if (!$term instanceof TermInterface) {
      continue;
    }
    $label = $term->getUntranslated()->label();
    if (!isset($descriptions[$label]) || trim((string) $term->getUntranslated()->get('description')->value) !== '') {
      continue;
    }
    // The top-level Dulapuri already has a description; only the Dormitor
    // child is empty, so the empty check above selects the right term.
    [$ro, $ru] = $descriptions[$label];
    $term->getUntranslated()->set('description', ['value' => $ro, 'format' => 'basic_html']);
    if ($term->hasTranslation('ru')) {
      $term->getTranslation('ru')->set('description', ['value' => $ru, 'format' => 'basic_html']);
    }
    $term->setNewRevision(FALSE);
    $term->save();
    $count++;
  }

  // Model names stay as written in Romanian.
  foreach ($nodes->loadByProperties(['type' => 'product']) as $node) {
    if (!$node instanceof NodeInterface || !$node->hasTranslation('ru')) {
      continue;
    }
    $ro = (string) $node->getUntranslated()->label();
    $ru = $node->getTranslation('ru');
    if ($ro !== '' && (string) $ru->label() !== $ro) {
      $ru->setTitle($ro);
      $node->setNewRevision(FALSE);
      $node->save();
      $count++;
    }
    // Saving does not touch the alias of a translation: regenerate it, the
    // redirect module keeps a 301 from the old one.
    $ru = $node->getTranslation('ru');
    $ru->path->pathauto = PathautoState::CREATE;
    \Drupal::service('pathauto.generator')->updateEntityAlias($ru, 'bulkupdate', ['force' => TRUE]);
  }

  _indart_site_flatten_redirects();
  if (\Drupal::hasService('simple_sitemap.generator')) {
    \Drupal::moduleHandler()->resetImplementations();
    $generator = \Drupal::service('simple_sitemap.generator');
    $generator->rebuildQueue();
    $worker = \Drupal::service('simple_sitemap.queue_worker');
    $guard = 0;
    do {
      $before = $worker->getQueuedElementCount(TRUE) ?? 0;
      $generator->generate('backend');
      $after = $worker->getQueuedElementCount(TRUE) ?? 0;
      $guard++;
    } while ($after > 0 && $after < $before && $guard < 30);
  }

  return 'retire pages and meta: ' . $count;
}

/**
 * Product texts RO+RU: wording, model names, glued sentences, RU references.
 *
 * Idempotent. Model names stay Latin in both languages, RU spec/variant
 * references mirror RO, and every stored "word.Word" boundary gets a space.
 */
function indart_site_deploy_product_texts(): string {
  $count = 0;
  $nodes = \Drupal::entityTypeManager()->getStorage('node');

  // 1. RU translations must reference the same spec/variant paragraphs as RO
  // (each one has its own RU translation); some pointed to Venezia's rows.
  foreach ($nodes->loadByProperties(['type' => 'product']) as $node) {
    if (!$node instanceof NodeInterface || !$node->hasTranslation('ru')) {
      continue;
    }
    $ru = $node->getTranslation('ru');
    $changed = FALSE;
    foreach (['field_specs', 'field_variants'] as $field) {
      $roIds = array_column($node->getUntranslated()->get($field)->getValue(), 'target_id');
      $ruIds = array_column($ru->get($field)->getValue(), 'target_id');
      if ($roIds === $ruIds) {
        continue;
      }
      $translated = TRUE;
      foreach ($node->getUntranslated()->get($field)->referencedEntities() as $paragraph) {
        $translated = $translated && $paragraph->hasTranslation('ru');
      }
      if ($translated) {
        $ru->set($field, $node->getUntranslated()->get($field)->getValue());
        $changed = TRUE;
      }
    }
    if ($changed) {
      $node->setNewRevision(FALSE);
      $node->save();
      $count++;
    }
  }

  // 2. Intro/lead copy. [RO, RU]; NULL keeps the stored value.
  $texts = [
    'Milana' => [
      '<p>Milana are o siluetă minimalistă, proporții echilibrate și o construcție solidă, gândită pentru utilizare zilnică. Tăblia confortabilă și materialele atent selectate oferă un plus de funcționalitate și rafinament în orice dormitor.</p>',
      '<p>Milana сочетает минималистичный силуэт, сбалансированные пропорции и надёжную конструкцию для ежедневного использования. Удобное изголовье и тщательно подобранные материалы добавляют спальне функциональности и элегантности.</p>',
    ],
    'Corina' => [
      '<p>Corina are o tăblie rotunjită, tapițată pe tot conturul, fără muchii ascuțite. Silueta stă jos, pe un soclu moale.</p><p>Două lățimi de dormit. Fără ladă — volumul rămâne aerisit și e ușor de aspirat pe dedesubt.</p>',
      '<p>У Corina скруглённое изголовье, обитое по всему контуру, без острых углов. Низкий силуэт на мягком цоколе.</p><p>Две ширины спального места. Без ящика — конструкция лёгкая, под кроватью удобно убирать.</p>',
    ],
    'Gracia' => [
      '<p>Gracia este un pat clasic, cu captonaj chesterfield pe tăblie și picioare înalte, vizibile. Stofa de serie este crem, mată.</p><p>Fără ladă de depozitare, cu bază cu grilaj ortopedic. Loc de dormit 160 / 180 × 200.</p>',
      '<p>Gracia — классическая кровать с каретной стяжкой на изголовье и высокими видимыми ножками. Серийная ткань кремовая, матовая.</p><p>Без ящика для хранения, основание-решётка. Спальное место 160 / 180 × 200.</p>',
    ],
    'Lira' => [
      '<p>Lira are o tăblie dreaptă și joasă, în velur măsliniu. Soclul este plin, noptierele sunt cuburi mate, albe.</p><p>Loc de dormit 160 / 180 × 200. Fără ladă. Cadru din lemn și metal.</p>',
      '<p>У Lira прямое низкое изголовье в оливковом велюре. Цоколь глухой, тумбы — белые матовые кубы.</p><p>Спальное место 160 / 180 × 200. Без ящика. Каркас из дерева и металла.</p>',
    ],
    'Eliza' => [
      '<p>Eliza are o tăblie-pernă, joasă, în stofă gri. Soclul este tapițat, noptierele sunt corpuri de lemn separate.</p><p>Loc de dormit 160 / 180 × 200. Fără ladă. Bază cu lamele.</p>',
      '<p>У Eliza низкое изголовье-подушка в серой ткани. Цоколь мягкий, тумбы — отдельные деревянные корпуса.</p><p>Спальное место 160 / 180 × 200. Без ящика. Основание на ламелях.</p>',
    ],
    'Vellora' => [
      '<p>Vellora are tăblia canelată vertical, în velur turcoaz. Noptierele sunt integrate în același blat.</p><p>Loc de dormit 160 / 180 × 200. Fără ladă. Picioarele sunt ascunse în soclu.</p>',
      '<p>У Vellora изголовье с вертикальным рифлением, бирюзовый велюр. Тумбы встроены в общую столешницу.</p><p>Спальное место 160 / 180 × 200. Без ящика. Ножки скрыты в цоколе.</p>',
    ],
    'Mona' => [
      '<p>Mona are tăblia împărțită în două volume, în velur cărămiziu. Noptierele sunt încastrate în același blat de lemn, sub un brâu de marmură.</p><p>180 × 200 de serie; 160 la cerere. Fără ladă.</p>',
      '<p>У Mona изголовье из двух объёмов, терракотовый велюр. Тумбы утоплены в общую деревянную столешницу под мраморным поясом.</p><p>Серийно 180 × 200; 160 по запросу. Без ящика.</p>',
    ],
    'Kubo' => [
      '<p>Kubo este un pat drept, cu tăblie din trei panouri și soclu jos, în stofă nisip. Noptierele sunt corpuri separate, pe picioare metalice.</p><p>Fără ladă, cu bază cu grilaj ortopedic. Două lățimi de saltea.</p>',
      '<p>Kubo — прямая кровать с изголовьем из трёх панелей и низким цоколем, ткань песочная. Тумбы отдельные, на металлических ножках.</p><p>Без ящика, основание-решётка. Две ширины матраса.</p>',
    ],
    'Loft' => [
      '<p>Loft este un pat platformă, jos, în velur portocaliu, cu picioare metalice vizibile. Tăblia este dreaptă, subțire.</p><p>Loc de dormit 140 / 160 × 200. Fără ladă. Înălțime de la sol 280 mm.</p>',
      '<p>Loft — низкая кровать-платформа в оранжевом велюре, ножки металлические, видимые. Изголовье прямое, тонкое.</p><p>Спальное место 140 / 160 × 200. Без ящика. Высота от пола 280 мм.</p>',
    ],
    'Newday' => [
      '<p>Newday are tăblia din panouri pătrate, cu lumină în rosturi. Soclul este plin, noptierele sunt integrate în același blat.</p><p>Loc de dormit 160 / 180 × 200. Fără ladă. Cadru din lemn.</p>',
      '<p>У Newday изголовье из квадратных панелей с подсветкой в швах. Цоколь глухой, тумбы встроены в общую столешницу.</p><p>Спальное место 160 / 180 × 200. Без ящика. Деревянный каркас.</p>',
    ],
    'Set Alba' => [
      '<p>Set Alba este un dormitor cu pat tapițat, noptiere integrate și dulapuri suspendate deasupra tăbliei, în MDF mat nisip/ciocolată.</p><p>Pat 160 × 200. Dulapurile de sus au amortizoare. Fără ladă sub somieră.</p>',
      '<p>Set Alba — спальный гарнитур: мягкая кровать, встроенные тумбы и навесные шкафы над изголовьем, матовый МДФ песок/шоколад.</p><p>Кровать 160 × 200. Верхние шкафы с доводчиками. Без ящика под основанием.</p>',
    ],
    'Mia' => [
      '<p>Mia are o tăblie înaltă, ușor înfășurată, în velur cărămiziu. Noptierele-puf repetă aceeași tapițerie.</p><p>Loc de dormit 160 / 180 × 200. Cadru combinat, bază cu lamele, fără ladă.</p>',
      '<p>У Mia высокое, слегка обёрнутое изголовье в терракотовом велюре. Тумбы-пуфы обиты той же тканью.</p><p>Спальное место 160 / 180 × 200. Комбинированный каркас, основание на ламелях, без ящика.</p>',
    ],
    'Walk-In Atelier' => [NULL, '<p>Walk-In Atelier — открытая гардеробная с LED-подсветкой на полках, штангой для одежды и стеклянными дверями. Изготовление по длине стены.</p>'],
    'Dressing Loft' => [
      NULL,
      '<p>Dressing Loft закрывает стену матовыми дверями и витриной с LED-подсветкой на полках. Внутри штанга, полки и ящики.</p><p>Изготовление по длине стены. Без порога у пола.</p>',
    ],
    'Comoara' => [NULL, '<p>Comoara — ТВ-стенка с навесными корпусами, нишей под экран и LED-подсветкой. Изготовление по ширине стены.</p>'],
    'Nubo' => [
      '<p>Nubo combină peretele TV cu un birou integrat și corpuri suspendate. Blat continuu și sertare cu amortizoare.</p>',
      '<p>Nubo объединяет ТВ-стенку со встроенным столом и навесными корпусами. Сплошная столешница и ящики с доводчиками.</p>',
    ],
    'Desk One' => [NULL, '<p>Desk One — Г-образный стол с ящиками и нижним шкафом. Матовая столешница, металлические опоры.</p>'],
    'Arco' => [
      '<p>Arco este un birou de colț cu dulapuri suspendate deasupra. Blat continuu în formă de L, sertare cu amortizoare.</p>',
      '<p>Arco — угловой стол с навесными шкафами. Г-образная столешница, ящики с доводчиками.</p>',
    ],
    'Studio' => [
      '<p>Studio este un birou drept, cu extensie laterală și dulap jos lucios. Pentru un perete de 2–2,4 m.</p>',
      '<p>Studio — прямой стол с приставной тумбой и глянцевым нижним шкафом. На стену 2–2,4 м.</p>',
    ],
  ];
  foreach ($nodes->loadByProperties(['type' => 'product']) as $node) {
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $label = (string) $node->getUntranslated()->label();
    if (!isset($texts[$label])) {
      continue;
    }
    $touched = FALSE;
    foreach ([0 => $node->getUntranslated(), 1 => ($node->hasTranslation('ru') ? $node->getTranslation('ru') : NULL)] as $index => $entity) {
      $html = $texts[$label][$index];
      if ($html === NULL || $entity === NULL) {
        continue;
      }
      foreach (['field_intro', 'field_lead'] as $field) {
        $format = $entity->get($field)->format ?: 'basic_html';
        if ((string) $entity->get($field)->value !== $html) {
          $entity->set($field, ['value' => $html, 'format' => $format]);
          $touched = TRUE;
        }
      }
    }
    // Lowercase kind, as on every other bed.
    if ($node->hasTranslation('ru') && (string) $node->getTranslation('ru')->get('field_kicker')->value === 'Кровать') {
      $node->getTranslation('ru')->set('field_kicker', 'кровать');
      $touched = TRUE;
    }
    if ($touched) {
      $node->setNewRevision(FALSE);
      $node->save();
      $count++;
    }
  }

  // 3. Paragraph and media strings (main + revision tables).
  $db = \Drupal::database();
  $replace = static function (string $table, string $column, string $from, string $to, array $where = []) use ($db): int {
    $total = 0;
    foreach ([$table, str_replace('paragraph__', 'paragraph_revision__', str_replace('media__', 'media_revision__', $table))] as $name) {
      $query = $db->update($name)
        ->expression($column, "REPLACE($column, :from, :to)", [':from' => $from, ':to' => $to])
        ->condition($column, '%' . $db->escapeLike($from) . '%', 'LIKE');
      foreach ($where as $field => $value) {
        $query->condition($field, $value);
      }
      $total += (int) $query->execute();
    }
    return $total;
  };
  $variantNames = [
    'ru' => ['Альба' => 'Alba', 'Веллора' => 'Vellora', 'Грация' => 'Gracia', 'Корина' => 'Corina', 'Кубо' => 'Kubo', 'Лира' => 'Lira', 'Лофт' => 'Loft', 'Миа' => 'Mia', 'Мона Лиза' => 'Mona', 'Ньюдей' => 'Newday', 'Элиза' => 'Eliza', 'Г левый' => 'Угол слева', 'Г правый' => 'Угол справа', '[RU TODO] ' => ''],
    'ro' => ['Mona Liza' => 'Mona'],
  ];
  foreach ($variantNames as $langcode => $map) {
    foreach ($map as $from => $to) {
      $count += $replace('paragraph__field_name', 'field_name_value', $from, $to, ['bundle' => 'product_variant', 'langcode' => $langcode]);
    }
  }
  $count += $replace('paragraph__field_dimensions', 'field_dimensions_value', ' mm', ' мм', ['bundle' => 'product_variant', 'langcode' => 'ru']);
  foreach (['paragraph__field_dimensions' => ['field_dimensions_value', 'product_variant'], 'paragraph__field_value' => ['field_value_value', 'spec_row']] as $table => [$column, $bundle]) {
    $count += $replace($table, $column, ' x ', ' × ', ['bundle' => $bundle]);
  }
  $count += $replace('paragraph__field_label', 'field_label_value', 'Termen de producție', 'Termen de execuție', ['bundle' => 'spec_row', 'langcode' => 'ro']);
  $count += $replace('paragraph__field_label', 'field_label_value', 'Срок производства', 'Срок изготовления', ['bundle' => 'spec_row', 'langcode' => 'ru']);
  $db->update('paragraph__field_label')->fields(['field_label_value' => 'Ящик для хранения'])
    ->condition('bundle', 'spec_row')->condition('langcode', 'ru')->condition('field_label_value', 'Ящик')->execute();
  $db->update('paragraph_revision__field_label')->fields(['field_label_value' => 'Ящик для хранения'])
    ->condition('bundle', 'spec_row')->condition('langcode', 'ru')->condition('field_label_value', 'Ящик')->execute();

  $alts = [
    'ro' => ['Pat Z interior' => 'Milana în interior', 'Pat Z' => 'Milana', 'Dulap Basic interior' => 'Dulap Basic în interior', 'Mona Liza' => 'Mona'],
    'ru' => [
      'Арко' => 'Arco', 'Веллора' => 'Vellora', 'Венеция' => 'Venezia', 'Гарнитур Альба' => 'Set Alba', 'Грация' => 'Gracia',
      'Комода' => 'Comoara', 'Корина' => 'Corina', 'Кубо' => 'Kubo', 'Линеа' => 'Linea', 'Лира' => 'Lira', 'Лофт' => 'Loft',
      'Миа' => 'Mia', 'Милана' => 'Milana', 'Мона Лиза' => 'Mona', 'Нубо' => 'Nubo', 'Ньюдей' => 'Newday', 'Студио' => 'Studio',
      'Элиза' => 'Eliza', 'Кровать Z' => 'Milana', 'Pat Z interior' => 'Milana в интерьере', 'Pat Z' => 'Milana',
      'Dulap Basic interior' => 'Шкаф Basic в интерьере', 'Dulap Basic' => 'Шкаф Basic',
    ],
  ];
  foreach ($alts as $langcode => $map) {
    foreach ($map as $from => $to) {
      foreach (['media__field_media_image', 'media_revision__field_media_image'] as $table) {
        $count += (int) $db->update($table)->fields(['field_media_image_alt' => $to])
          ->condition('langcode', $langcode)->condition('field_media_image_alt', $from)->execute();
      }
    }
  }

  // 4. RU section intros that were left as ASCII Romanian: take the Russian
  // text of a sibling paragraph that has the same Romanian source.
  foreach (['paragraph__field_section_intro', 'paragraph_revision__field_section_intro'] as $table) {
    $rows = $db->select($table, 't')->fields('t', ['entity_id', 'langcode', 'field_section_intro_value'])
      ->condition('bundle', 'section_heading')->execute()->fetchAll();
    $source = $known = [];
    foreach ($rows as $row) {
      if ($row->langcode === 'ro') {
        $source[$row->entity_id] = _indart_site_texts_glue((string) $row->field_section_intro_value);
      }
    }
    foreach ($rows as $row) {
      if ($row->langcode === 'ru' && preg_match('/\p{Cyrillic}/u', (string) $row->field_section_intro_value) && isset($source[$row->entity_id])) {
        $known[$source[$row->entity_id]] = (string) $row->field_section_intro_value;
      }
    }
    foreach ($rows as $row) {
      $ro = $source[$row->entity_id] ?? NULL;
      if ($row->langcode === 'ru' && $ro !== NULL && isset($known[$ro]) && !preg_match('/\p{Cyrillic}/u', (string) $row->field_section_intro_value)) {
        $count += (int) $db->update($table)->fields(['field_section_intro_value' => $known[$ro]])
          ->condition('entity_id', $row->entity_id)->condition('langcode', 'ru')->execute();
      }
    }
  }

  // 5. Space after a sentence end, everywhere text is stored.
  $count += _indart_site_texts_fix_glue_everywhere();

  \Drupal::service('router.builder')->rebuildIfNeeded();
  drupal_flush_all_caches();
  return 'product texts: ' . $count;
}

/**
 * Adds a space after ".", "!" or "?" glued to the next capital letter.
 *
 * Only plain text chunks are touched; markup, URLs and e-mail addresses stay.
 */
function _indart_site_texts_glue(string $value): string {
  if (preg_match('~(://|@|www\.)~i', $value)) {
    return $value;
  }
  $parts = preg_split('/(<[^>]*>)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$value];
  foreach ($parts as $i => $part) {
    if ($part !== '' && $part[0] !== '<') {
      $parts[$i] = preg_replace('/(?<=[a-zăâîșțа-яё])([.!?])(?=[A-ZĂÂÎȘȚА-ЯЁ])/u', '$1 ', $part) ?? $part;
    }
  }
  return implode('', $parts);
}

/**
 * Applies _indart_site_texts_glue() to every stored text field row.
 */
function _indart_site_texts_fix_glue_everywhere(): int {
  $db = \Drupal::database();
  $fixed = 0;
  foreach ($db->query('SHOW TABLES')->fetchCol() as $table) {
    if (!preg_match('/^(node|paragraph|taxonomy_term|media|block_content|menu_link_content)(_revision)?__/', $table)) {
      continue;
    }
    $columns = $db->query("SHOW COLUMNS FROM `$table`")->fetchAll();
    $names = array_column($columns, 'Field');
    $keys = array_values(array_intersect(['entity_id', 'revision_id', 'delta', 'langcode'], $names));
    foreach ($columns as $column) {
      if (!preg_match('/(char|text)/', (string) $column->Type) || !preg_match('/_(value|summary)$/', $column->Field)) {
        continue;
      }
      // Matched in PHP: MySQL REGEXP ranges are collation-dependent and
      // silently match nothing for Cyrillic/diacritics.
      $rows = $db->query("SELECT * FROM `$table` WHERE `{$column->Field}` IS NOT NULL")->fetchAll(\PDO::FETCH_ASSOC);
      foreach ($rows as $row) {
        $new = _indart_site_texts_glue((string) $row[$column->Field]);
        if ($new === $row[$column->Field]) {
          continue;
        }
        $update = $db->update($table)->fields([$column->Field => $new]);
        foreach ($keys as $key) {
          $update->condition($key, $row[$key]);
        }
        $update->execute();
        $fixed++;
      }
    }
  }
  return $fixed;
}

/**
 * Demo prices, variant labels, Basic variants, alt texts and product images.
 *
 * Demo prices stay plausible until softxERP prices replace them: every larger
 * size is the previous one +7 % (rounded to 10 lei), a "+ ladă" variant is the
 * base variant +12 %, an old price (only where a discount exists) is +13 % of
 * the current one. Idempotent: values are derived from the first variant.
 */
function indart_site_deploy_variants_prices_media(): string {
  $db = \Drupal::database();
  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  $count = 0;
  $byTitle = static function (string $title) use ($nodes): ?NodeInterface {
    $found = $nodes->loadByProperties(['type' => 'product', 'title' => $title]);
    $node = reset($found);
    return $node instanceof NodeInterface ? $node : NULL;
  };
  $writeField = static function (int $paragraphId, string $field, ?float $value) use ($db): void {
    foreach (["paragraph__{$field}", "paragraph_revision__{$field}"] as $table) {
      if ($value === NULL) {
        $db->delete($table)->condition('entity_id', $paragraphId)->execute();
      }
      else {
        $db->update($table)->fields(["{$field}_value" => number_format($value, 2, '.', '')])->condition('entity_id', $paragraphId)->execute();
      }
    }
  };
  $round10 = static fn (float $amount): float => (float) (round($amount / 10) * 10);

  // 2. Variant labels come from the variant fields, not from the template.
  $groupLabels = [
    'Venezia' => ['Loc de dormit', 'Спальное место'], 'Milana' => ['Loc de dormit', 'Спальное место'],
    'Corina' => ['Loc de dormit', 'Спальное место'], 'Gracia' => ['Loc de dormit', 'Спальное место'],
    'Lira' => ['Loc de dormit', 'Спальное место'], 'Eliza' => ['Loc de dormit', 'Спальное место'],
    'Mia' => ['Loc de dormit', 'Спальное место'], 'Vellora' => ['Loc de dormit', 'Спальное место'],
    'Mona' => ['Loc de dormit', 'Спальное место'], 'Kubo' => ['Loc de dormit', 'Спальное место'],
    'Loft' => ['Loc de dormit', 'Спальное место'], 'Newday' => ['Loc de dormit', 'Спальное место'],
    'Set Alba' => ['Loc de dormit', 'Спальное место'],
    'Basic' => ['Număr de uși', 'Количество дверей'],
    'Walk-In Atelier' => ['Lungime', 'Длина'], 'Dressing Loft' => ['Lungime', 'Длина'],
    'Comoara' => ['Lungime', 'Длина'], 'Nubo' => ['Lungime', 'Длина'], 'Studio' => ['Lungime', 'Длина'],
    'Linea' => ['Configurație', 'Конфигурация'], 'Desk One' => ['Lungime blat', 'Длина столешницы'],
    'Arco' => ['Orientare', 'Ориентация'], 'Reception L' => ['Lățime zonă', 'Ширина зоны'],
  ];
  $beds = ['Venezia', 'Milana', 'Corina', 'Gracia', 'Lira', 'Eliza', 'Mia', 'Vellora', 'Mona', 'Kubo', 'Loft', 'Newday', 'Set Alba'];
  $setText = static function (object $entity, string $field, string $value): bool {
    if ((string) $entity->get($field)->value === $value) {
      return FALSE;
    }
    $entity->set($field, $value);
    return TRUE;
  };

  // 2a. Basic is a wardrobe: three door variants.
  $basic = $byTitle('Basic');
  if ($basic) {
    $variants = [
      ['2 uși', '2 двери', 17000.0, 'Dulapul Basic, 2 uși', 'Шкаф Basic, 2 двери', '1200 × 600 × 2400'],
      ['3 uși', '3 двери', 22900.0, 'Dulapul Basic, 3 uși', 'Шкаф Basic, 3 двери', '1800 × 600 × 2400'],
      ['4 uși', '4 двери', 28600.0, 'Dulapul Basic, 4 uși', 'Шкаф Basic, 4 двери', '2400 × 600 × 2400'],
    ];
    $existing = $basic->getUntranslated()->get('field_variants')->referencedEntities();
    $imageField = $basic->getUntranslated()->get('field_hero_image')->target_id;
    $refs = [];
    foreach ($variants as $i => [$shortRo, $shortRu, $price, $nameRo, $nameRu, $dims]) {
      $paragraph = $existing[$i] ?? Paragraph::create(['type' => 'product_variant']);
      $rows = [
        'ro' => ['field_name' => $nameRo, 'field_short_label' => $shortRo, 'field_option_label' => "$shortRo · $dims", 'field_dimensions' => $dims],
        'ru' => ['field_name' => $nameRu, 'field_short_label' => $shortRu, 'field_option_label' => "$shortRu · $dims", 'field_dimensions' => $dims],
      ];
      foreach ($rows['ro'] as $field => $value) {
        $paragraph->getUntranslated()->set($field, $value);
      }
      $paragraph->getUntranslated()->set('field_price', $price);
      $paragraph->getUntranslated()->set('field_old_price', NULL);
      if ($imageField) {
        $paragraph->getUntranslated()->set('field_image', ['target_id' => $imageField]);
      }
      $translation = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
      foreach ($rows['ru'] as $field => $value) {
        $translation->set($field, $value);
      }
      $translation->set('field_price', $price);
      $translation->set('field_old_price', NULL);
      if ($imageField) {
        $translation->set('field_image', ['target_id' => $imageField]);
      }
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $refs[] = ['target_id' => $paragraph->id(), 'target_revision_id' => $paragraph->getRevisionId()];
    }
    $basic->getUntranslated()->set('field_variants', $refs);
    if ($basic->hasTranslation('ru')) {
      $basic->getTranslation('ru')->set('field_variants', $refs);
    }
    $basic->setNewRevision(FALSE);
    $basic->save();
    $count += 3;
  }

  // 2b. Group titles; chip and selection labels for the other products.
  foreach ($groupLabels as $title => [$ro, $ru]) {
    $node = $byTitle($title);
    if (!$node) {
      continue;
    }
    $touched = $setText($node->getUntranslated(), 'field_variant_label', $ro);
    if ($node->hasTranslation('ru')) {
      $touched = $setText($node->getTranslation('ru'), 'field_variant_label', $ru) || $touched;
    }
    if ($title !== 'Basic') {
      foreach ($node->getUntranslated()->get('field_variants')->referencedEntities() as $paragraph) {
        $name = (string) $paragraph->getUntranslated()->get('field_name')->value;
        $dims = (string) $paragraph->getUntranslated()->get('field_dimensions')->value;
        $short = $name;
        $shortRu = $paragraph->hasTranslation('ru') ? (string) $paragraph->getTranslation('ru')->get('field_name')->value : $name;
        if (in_array($title, $beds, TRUE)) {
          $width = 0;
          if (preg_match('/(\d)\.(\d)\s*$/', $name, $m)) {
            $width = (int) ($m[1] . $m[2]) * 10;
          }
          elseif (preg_match('/\b(\d{3})\b/', $name, $m)) {
            $width = (int) $m[1];
          }
          elseif (preg_match('/(\d{4}) × 2000/u', $dims, $m)) {
            $width = (int) ($m[1] / 10);
          }
          if ($width > 0) {
            $short = $shortRu = "$width × 200";
          }
        }
        elseif (preg_match('/(\d+)\.(\d+) m$/u', $name, $m)) {
          $short = "{$m[1]},{$m[2]} m";
          $shortRu = "{$m[1]},{$m[2]} м";
        }
        if ($title === 'Reception L' && preg_match('/(\d{4})/', $dims, $m)) {
          $paragraph->getUntranslated()->set('field_dimensions', "Lățime zonă {$m[1]} mm");
          $paragraph->hasTranslation('ru') && $paragraph->getTranslation('ru')->set('field_dimensions', "Ширина зоны {$m[1]} мм");
        }
        if ($title === 'Set Alba') {
          $paragraph->getUntranslated()->set('field_dimensions', 'Pat ' . preg_replace('/^pat /i', '', $dims));
          $paragraph->hasTranslation('ru') && $paragraph->getTranslation('ru')->set('field_dimensions', 'Кровать ' . preg_replace('/^pat /i', '', str_replace(' mm', ' мм', $dims)));
        }
        $option = str_ends_with($short, ' × 200') ? "$short cm" : $short;
        $paragraph->getUntranslated()->set('field_short_label', $short);
        $paragraph->getUntranslated()->set('field_option_label', $option);
        if ($paragraph->hasTranslation('ru')) {
          $ruShort = $shortRu ?? $short;
          $paragraph->getTranslation('ru')->set('field_short_label', $ruShort);
          $paragraph->getTranslation('ru')->set('field_option_label', str_ends_with($ruShort, ' × 200') ? "$ruShort см" : $ruShort);
        }
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
      }
    }
    if ($touched) {
      $node->setNewRevision(FALSE);
      $node->save();
    }
    $count++;
  }

  // 2c. Venezia like the approved prototype: 140, 160, 180 and 160 + ladă.
  $venezia = $byTitle('Venezia');
  if ($venezia) {
    $paragraphs = $venezia->getUntranslated()->get('field_variants')->referencedEntities();
    if (count($paragraphs) === 4) {
      // Find the four rows by their current name, so a rerun keeps the mapping.
      $pick = static function (string $pattern) use ($paragraphs): ?object {
        foreach ($paragraphs as $paragraph) {
          if (preg_match($pattern, (string) $paragraph->getUntranslated()->get('field_name')->value)) {
            return $paragraph;
          }
        }
        return NULL;
      };
      $extra = $pick('/1\.2|\+/');
      $w140 = $pick('/1\.4/');
      $w160 = $pick('/1\.6(?! m \+)(?!.*\+)/');
      $w180 = $pick('/1\.8/');
      if ($extra && $w140 && $w160 && $w180) {
      $spec = [
        [$w140, 'Patul Venezia 1.4 m', 'Кровать Venezia 1.4 м', '1400 × 2000 · h 1200', '1400 × 2000 · h 1200', '140 × 200', '140 × 200 cm', '140 × 200 см', NULL, NULL],
        [$w160, 'Patul Venezia 1.6 m', 'Кровать Venezia 1.6 м', '1600 × 2000 · h 1200', '1600 × 2000 · h 1200', '160 × 200', '160 × 200 cm', '160 × 200 см', NULL, NULL],
        [$w180, 'Patul Venezia 1.8 m', 'Кровать Venezia 1.8 м', '1800 × 2000 · h 1200', '1800 × 2000 · h 1200', '180 × 200', '180 × 200 cm', '180 × 200 см', NULL, NULL],
        [$extra, 'Patul Venezia 1.6 m + ladă', 'Кровать Venezia 1.6 м + ящик', '1600 × 2000 · ladă de depozitare', '1600 × 2000 · ящик для хранения', '160 × 200 + ladă', '160 × 200 cm + ladă', '160 × 200 см + ящик', 25980.0, 29300.0],
      ];
      foreach ($spec as [$paragraph, $nameRo, $nameRu, $dimsRo, $dimsRu, $short, $optionRo, $optionRu, $price, $old]) {
        $ru = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
        $paragraph->getUntranslated()->set('field_name', $nameRo)->set('field_dimensions', $dimsRo)->set('field_option_label', $optionRo);
        $paragraph->getUntranslated()->set('field_short_label', $short);
        $ru->set('field_name', $nameRu)->set('field_dimensions', $dimsRu)->set('field_option_label', $optionRu);
        $ru->set('field_short_label', str_replace('+ ladă', '+ ящик', $short));
        if ($price !== NULL) {
          $paragraph->getUntranslated()->set('field_price', $price)->set('field_old_price', $old);
          $ru->set('field_price', $price)->set('field_old_price', $old);
          $paragraph->getUntranslated()->set('field_is_default', 0);
          $ru->set('field_is_default', 0);
        }
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
      }
      $order = array_map(static fn ($p): array => ['target_id' => $p->id(), 'target_revision_id' => $p->getRevisionId()], [$w140, $w160, $w180, $extra]);
      $venezia->getUntranslated()->set('field_variants', $order);
      if ($venezia->hasTranslation('ru')) {
        $venezia->getTranslation('ru')->set('field_variants', $order);
      }
      $venezia->setNewRevision(FALSE);
      $venezia->save();
      $count++;
      }
    }
  }

  // 1. Prices (after the paragraph saves above, which would restore stale rows).
  \Drupal::entityTypeManager()->getStorage('paragraph')->resetCache();
  foreach (['Corina', 'Lira', 'Eliza', 'Vellora', 'Mona', 'Kubo', 'Loft', 'Newday', 'Milana'] as $title) {
    $node = $byTitle($title);
    if (!$node) {
      continue;
    }
    $paragraphs = $node->getUntranslated()->get('field_variants')->referencedEntities();
    $previous = 0.0;
    foreach ($paragraphs as $index => $paragraph) {
      $hadOld = (float) $paragraph->getUntranslated()->get('field_old_price')->value > 0;
      if ($index === 0) {
        $price = (float) $paragraph->getUntranslated()->get('field_price')->value;
        if ($price <= 0) {
          break;
        }
      }
      else {
        $price = $round10($previous * 1.07);
      }
      $writeField((int) $paragraph->id(), 'field_price', $price);
      if ($hadOld) {
        $writeField((int) $paragraph->id(), 'field_old_price', $round10($price * 1.13));
      }
      $previous = $price;
      $count++;
    }
  }

  // 3. Alt texts (RO, RU). Decorative icons keep an empty alt on purpose.
  $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
  // Writes the alt through the entity API, adding the RU translation row when it is missing.
  $setMediaAlt = static function (int $mid, string $langcode, string $alt) use ($mediaStorage): int {
    $media = $mediaStorage->load($mid);
    if (!$media instanceof MediaInterface) {
      return 0;
    }
    $source = $media->getUntranslated();
    if ($langcode === $source->language()->getId()) {
      $target = $source;
    }
    elseif ($media->hasTranslation($langcode)) {
      $target = $media->getTranslation($langcode);
    }
    else {
      $target = $media->addTranslation($langcode, ['name' => $source->label()]);
      $target->set('field_media_image', $source->get('field_media_image')->getValue());
    }
    $item = $target->get('field_media_image')->first();
    if (!$item || (string) $item->get('alt')->getValue() === $alt) {
      return 0;
    }
    $item->set('alt', $alt);
    $target->setNewRevision(FALSE);
    $media->save();
    return 1;
  };
  $setAlt = static function (string $uriLike, string $langcode, string $alt) use ($db, $setMediaAlt): int {
    $total = 0;
    $mids = $db->query(
      'SELECT DISTINCT a.entity_id FROM {media__field_media_image} a JOIN {file_managed} f ON f.fid = a.field_media_image_target_id WHERE f.uri LIKE :uri',
      [':uri' => $uriLike]
    )->fetchCol();
    foreach ($mids as $mid) {
      $total += $setMediaAlt((int) $mid, $langcode, $alt);
    }
    return $total;
  };
  // Category card images: alt = category name, per language.
  $termStorage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  foreach ($termStorage->loadByProperties(['vid' => 'category']) as $term) {
    if (!$term->hasField('field_card_image') || $term->get('field_card_image')->isEmpty()) {
      continue;
    }
    $mid = (int) $term->get('field_card_image')->target_id;
    foreach (['ro', 'ru'] as $langcode) {
      $label = $term->hasTranslation($langcode) ? $term->getTranslation($langcode)->label() : '';
      if ($label !== '') {
        $count += $setMediaAlt($mid, $langcode, (string) $label);
      }
    }
  }
  foreach (['USP icon%', 'Why-us icon%'] as $pattern) {
    foreach (['media__field_media_image', 'media_revision__field_media_image'] as $table) {
      $count += (int) $db->update($table)->fields(['field_media_image_alt' => ''])->condition('field_media_image_alt', $pattern, 'LIKE')->execute();
    }
  }
  $count += $setAlt('%/hero-poster-source.jpg', 'ro', 'INDART — mobilă la comandă, Chișinău');
  $count += $setAlt('%/hero-poster-source.jpg', 'ru', 'INDART — мебель на заказ, Кишинёв');
  $count += $setAlt('%/a73ee56d42890a5db128f1f7d03ddd15107d5ae4.png', 'ro', 'Bucătărie la comandă cu vitrină iluminată LED și fronturi bej');
  $count += $setAlt('%/a73ee56d42890a5db128f1f7d03ddd15107d5ae4.png', 'ru', 'Кухня на заказ с подсвеченной витриной и бежевыми фасадами');
  $count += $setAlt('%/content-placeholder.png', 'ro', 'Mobilier INDART realizat la comandă');
  $count += $setAlt('%/d5aa9be09ff2-362318_570012a5f566476f8de6559be2666bbd-mv2.jpg', 'ro', 'Patul Venezia în dormitor, compoziție completă');
  $count += $setAlt('%/d5aa9be09ff2-362318_570012a5f566476f8de6559be2666bbd-mv2.jpg', 'ru', 'Кровать Venezia в спальне, полный ракурс');
  $count += $setAlt('%/37249d8169ff-362318_acd375ad8d8a41ee9222213d303f4af4-mv2.jpg', 'ro', 'Milana, tăblie tapițată turcoaz și noptieră');
  $count += $setAlt('%/37249d8169ff-362318_acd375ad8d8a41ee9222213d303f4af4-mv2.jpg', 'ru', 'Milana, бирюзовое мягкое изголовье и тумба');
  $count += $setAlt('%/48904bafc1a0-362318_9d31431062a74722b9e9d822140c960d-mv2.jpg', 'ro', 'Milana, dormitor cu pat tapițat turcoaz și dulap');
  $count += $setAlt('%/48904bafc1a0-362318_9d31431062a74722b9e9d822140c960d-mv2.jpg', 'ru', 'Milana, спальня с бирюзовой мягкой кроватью и шкафом');

  // 4. Images: every product shows only its own photos.
  // Price rows were written with SQL: drop cached entities before re-saving.
  $nodes->resetCache();
  \Drupal::entityTypeManager()->getStorage('paragraph')->resetCache();
  $mediaByUri = static function (string $uriLike) use ($db): ?int {
    $mid = $db->query(
      'SELECT MIN(a.entity_id) FROM {media__field_media_image} a JOIN {file_managed} f ON f.fid = a.field_media_image_target_id WHERE f.uri LIKE :uri AND a.langcode = :lang',
      [':uri' => $uriLike, ':lang' => 'ro']
    )->fetchField();
    return $mid ? (int) $mid : NULL;
  };
  $milanaHero = $mediaByUri('%/37249d8169ff-362318_acd375ad8d8a41ee9222213d303f4af4-mv2.jpg');
  $milanaRoom = $mediaByUri('%/48904bafc1a0-362318_9d31431062a74722b9e9d822140c960d-mv2.jpg');
  $milana = $byTitle('Milana');
  if ($milana && $milanaHero && $milanaRoom) {
    $ids = [$milanaHero, $milanaRoom];
    foreach ([$milana->getUntranslated(), $milana->hasTranslation('ru') ? $milana->getTranslation('ru') : NULL] as $entity) {
      if (!$entity) {
        continue;
      }
      $entity->set('field_hero_image', [['target_id' => $milanaHero]]);
      $entity->set('field_gallery', array_map(static fn (int $id): array => ['target_id' => $id], $ids));
      $entity->set('field_interior_gallery', []);
    }
    foreach ($milana->getUntranslated()->get('field_variants')->referencedEntities() as $i => $paragraph) {
      $target = $ids[min($i, 1)];
      foreach (['ro' => $paragraph->getUntranslated(), 'ru' => $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : NULL] as $entity) {
        $entity?->set('field_image', [['target_id' => $target]]);
      }
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
    }
    $milana->setNewRevision(FALSE);
    $milana->save();
    $count++;
  }
  $basic = $byTitle('Basic');
  if ($basic) {
    $own = [];
    foreach ($basic->getUntranslated()->get('field_gallery')->referencedEntities() as $media) {
      $alt = (string) $media->getUntranslated()->get('field_media_image')->alt;
      if (!in_array($alt, ['Set Alba', 'Milana'], TRUE)) {
        $own[] = ['target_id' => $media->id()];
      }
    }
    foreach ([$basic->getUntranslated(), $basic->hasTranslation('ru') ? $basic->getTranslation('ru') : NULL] as $entity) {
      $entity?->set('field_gallery', $own);
      $entity?->set('field_interior_gallery', []);
    }
    $basic->setNewRevision(FALSE);
    $basic->save();
    $count++;
  }
  $venezia = $byTitle('Venezia');
  if ($venezia && $milanaHero) {
    $kept = [];
    $milanaFids = $db->query('SELECT field_media_image_target_id FROM {media__field_media_image} WHERE entity_id = :id AND langcode = :l', [':id' => $milanaHero, ':l' => 'ro'])->fetchCol();
    foreach ($venezia->getUntranslated()->get('field_interior_gallery')->referencedEntities() as $media) {
      if (!in_array($media->getUntranslated()->get('field_media_image')->target_id, $milanaFids, FALSE)) {
        $kept[] = ['target_id' => $media->id()];
      }
    }
    foreach ([$venezia->getUntranslated(), $venezia->hasTranslation('ru') ? $venezia->getTranslation('ru') : NULL] as $entity) {
      $entity?->set('field_interior_gallery', $kept);
    }
    $venezia->setNewRevision(FALSE);
    $venezia->save();
    $count++;
  }

  drupal_flush_all_caches();
  return 'variants, prices, alts, images: ' . $count;
}

/**
 * Keep Venezia ERP variant codes aligned with labels.
 */
function indart_site_deploy_venezia_erp_codes(): string {
  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  $found = $nodes->loadByProperties(['type' => 'product', 'title' => 'Venezia']);
  /** @var \Drupal\node\NodeInterface|false $node */
  $node = reset($found);
  if (!$node) {
    return 'venezia not found';
  }

  $updates = 0;
  foreach ($node->getUntranslated()->get('field_variants')->referencedEntities() as $paragraph) {
    if ($paragraph->bundle() !== 'product_variant') {
      continue;
    }
    $changed = FALSE;
    $setCode = static function (\Drupal\paragraphs\ParagraphInterface $entity, string $code) use (&$updates, &$changed): void {
      $current = trim((string) ($entity->get('field_erp_item_code')->value ?? ''));
      if ($current === $code) {
        return;
      }
      $entity->set('field_erp_item_code', $code);
      $updates++;
      $changed = TRUE;
    };

    $base = $paragraph->getUntranslated();
    $name = mb_strtolower(trim((string) ($base->get('field_name')->value ?? '')));
    $label = mb_strtolower(trim((string) ($base->get('field_option_label')->value ?? '')));
    $code = '';
    if (str_contains($name, '+ ladă') || str_contains($label, '+ ladă') || str_contains($label, '+ ящик')) {
      $code = 'VNZ16L';
    }
    elseif (str_contains($name, '1.4') || str_contains($label, '140 × 200')) {
      $code = 'VNZ14';
    }
    elseif (str_contains($name, '1.6') || str_contains($label, '160 × 200')) {
      $code = 'VNZ16';
    }
    elseif (str_contains($name, '1.8') || str_contains($label, '180 × 200')) {
      $code = 'VNZ18';
    }

    if ($code === '') {
      continue;
    }
    $setCode($base, $code);
    if ($paragraph->hasTranslation('ru')) {
      $setCode($paragraph->getTranslation('ru'), $code);
    }
    if ($changed) {
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
    }
  }

  if ($updates > 0) {
    $node->setNewRevision(FALSE);
    $node->save();
    drupal_flush_all_caches();
  }
  return "venezia erp codes updated: {$updates}";
}

/**
 * Import custom RU interface strings used by shared product templates.
 */
function indart_site_deploy_import_ru_interface_strings(): string {
  if (!\Drupal::moduleHandler()->moduleExists('locale')) {
    return 'locale module not enabled';
  }

  $path = DRUPAL_ROOT . '/modules/custom/indart_site/translations/indart-product.ru.po';
  if (!is_file($path)) {
    return 'ru translation file missing';
  }

  $file = (object) [
    'langcode' => 'ru',
    'uri' => $path,
  ];

  try {
    \Drupal\locale\Gettext::fileToDatabase($file, [
      'customized' => LOCALE_CUSTOMIZED,
      'overwrite_options' => [
        'not_customized' => TRUE,
        'customized' => TRUE,
      ],
    ]);
    drupal_flush_all_caches();
  }
  catch (\Throwable $exception) {
    return 'failed to import ru interface strings: ' . $exception->getMessage();
  }

  return 'ru interface strings imported';
}

/**
 * Retry RU interface import after initial hook run.
 */
function indart_site_deploy_import_ru_interface_strings_retry(): string {
  return indart_site_deploy_import_ru_interface_strings();
}

/**
 * Rebuild stage-3 landing pages from current prototype mappings.
 */
function indart_site_deploy_refresh_stage3_custom_kitchens(): string {
  $customTerm = _indart_site_faq_term('Mobilier la comandă', 'Мебель на заказ');
  $kitchenTerm = _indart_site_faq_term('Bucătării', 'Кухни');
  $space = _indart_site_named_term('category', 'Bucătării', 'Кухни');
  _indart_site_kitchen_projects($space);

  $custom = _indart_site_page_by_alias('/mobila-la-comanda');
  if ($custom instanceof NodeInterface) {
    $custom->setTitle('Mobilier la comandă');
    if ($custom->hasTranslation('ru')) {
      $custom->getTranslation('ru')->setTitle('Мебель на заказ');
    }
    $custom->set('field_components', _indart_site_custom_page_components($customTerm));
    $custom->setNewRevision(FALSE);
    $custom->save();
    _indart_site_keep_alias($custom, 'ro', '/mobila-la-comanda');
    _indart_site_keep_alias($custom, 'ru', '/mebel-na-zakaz');
  }

  $kitchens = _indart_site_page_by_alias('/bucatarii');
  if ($kitchens instanceof NodeInterface) {
    $kitchens->setTitle('Bucătării la comandă');
    if ($kitchens->hasTranslation('ru')) {
      $kitchens->getTranslation('ru')->setTitle('Кухни на заказ');
    }
    $kitchens->set('field_components', _indart_site_kitchen_page_components($kitchenTerm, $space));
    $kitchens->setNewRevision(FALSE);
    $kitchens->save();
    _indart_site_keep_alias($kitchens, 'ro', '/bucatarii');
    _indart_site_keep_alias($kitchens, 'ru', '/kuhni');
  }

  drupal_flush_all_caches();
  return 'stage-3 custom/kitchens pages refreshed from deploy builders';
}

/**
 * Re-run stage-3 custom/kitchens refresh after template/content adjustments.
 */
function indart_site_deploy_refresh_stage3_custom_kitchens_retry(): string {
  return indart_site_deploy_refresh_stage3_custom_kitchens();
}

/**
 * Ensure stage-3 pages reflect latest form/template contracts.
 */
function indart_site_deploy_refresh_stage3_custom_kitchens_retry2(): string {
  return indart_site_deploy_refresh_stage3_custom_kitchens();
}

/**
 * Fine-tune stage-3 page text/content contracts after visual alignment changes.
 */
function indart_site_deploy_refresh_stage3_custom_kitchens_retry3(): string {
  return indart_site_deploy_refresh_stage3_custom_kitchens();
}

/**
 * Move hardcoded copy out of PHP/Twig into fields, terms, settings, and .po.
 */
function indart_site_deploy_replace_hardcoded_copy(): string {
  $log = [
    _indart_site_hardcode_hero_stats(),
    _indart_site_hardcode_media_captions(),
    _indart_site_hardcode_complements(),
    _indart_site_hardcode_specs(),
    indart_site_deploy_import_ru_interface_strings(),
  ];
  drupal_flush_all_caches();
  return implode('; ', $log);
}

/**
 * Hero stats: RO+RU live on the paragraph fields, not in Twig maps.
 */
function _indart_site_hardcode_hero_stats(): string {
  $map = [
    ['Producție', 'proprie', 'Producție proprie', 'Собственное производство'],
    ['Din', '2004', 'Din 2004', 'С 2004 года'],
    ['Proiect', '3D', 'Proiect 3D', '3D-проект'],
    ['Chișinău', 'Moldova', 'Chișinău, Moldova', 'Кишинёв, Молдова'],
  ];
  $ids = \Drupal::entityTypeManager()->getStorage('paragraph')->getQuery()
    ->condition('type', 'stat_item')
    ->accessCheck(FALSE)
    ->execute();
  $updated = 0;
  foreach (\Drupal::entityTypeManager()->getStorage('paragraph')->loadMultiple($ids) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    $number = trim((string) ($paragraph->get('field_number')->value ?? ''));
    $label = trim((string) ($paragraph->get('field_label')->value ?? ''));
    $match = NULL;
    foreach ($map as $row) {
      if ($number === $row[0] && $label === $row[1]) {
        $match = $row;
        break;
      }
    }
    if ($match === NULL) {
      continue;
    }
    $paragraph->set('field_number', '');
    $paragraph->set('field_label', $match[2]);
    $translation = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru');
    $translation->set('field_number', '');
    $translation->set('field_label', $match[3]);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $updated++;
  }
  return "hero stats {$updated}";
}

/**
 * Mosaic captions on media field_proj_caption_title, RO + RU.
 */
function _indart_site_hardcode_media_captions(): string {
  $base = 'public://seed/custom-furniture/images/';
  $items = [
    [$base . '8cc0a6ffd62ea71b29d46a4147d0796377216a10.png', 'PROIECT 3D', '3D-ПРОЕКТ'],
    [$base . 'e1e3c75fdde722900cccfa37c088307c3b0a4a63.jpg', 'LIVING', 'ГОСТИНАЯ'],
    [$base . '22fe60a7bd3ea5a0305f96e22972420331e5f9af.png', 'PROIECT 3D', '3D-ПРОЕКТ'],
    [$base . '0265e90a2e8232d136390144d97d5d286138ba59.jpg', 'DRESSING', 'ГАРДЕРОБНАЯ'],
    [$base . 'ca1d1d6632199e79596c87636e55aa407f41387d.jpg', 'COMERCIAL', 'КОММЕРЦИЯ'],
  ];
  $updated = 0;
  foreach ($items as $item) {
    $mid = _indart_site_media_for_uri($item[0], 'Proiect INDART');
    if ($mid <= 0) {
      continue;
    }
    _indart_site_media_caption($mid, $item[1], $item[2]);
    $updated++;
  }
  return "media captions {$updated}";
}

/**
 * Complement cards as category terms, assigned to beds only.
 */
function _indart_site_hardcode_complements(): string {
  $dormitor = _indart_site_term_named('Dormitor');
  $dulapuri = _indart_site_term_named('Dulapuri');
  $noptiere = _indart_site_ensure_complement_term(
    'Noptiere',
    'Прикроватные тумбы',
    'În aceeași tapițerie și finisaj',
    'В той же обивке и отделке',
    $dormitor,
  );
  $coupe = _indart_site_ensure_complement_term(
    'Dulapuri cupe',
    'Шкафы-купе',
    'Pe dimensiunile dormitorului tău',
    'По размерам вашей спальни',
    $dulapuri,
  );
  $refs = [
    ['target_id' => $noptiere->id()],
    ['target_id' => $coupe->id()],
  ];
  $bedTerms = [];
  foreach (['Paturi', 'Paturi tapițate'] as $bedName) {
    $bedTerm = _indart_site_term_named($bedName);
    if (!$bedTerm instanceof TermInterface) {
      continue;
    }
    $bedTerms[] = $bedTerm;
    if ($bedTerm->hasField('field_complements')) {
      $bedTerm->set('field_complements', $refs);
      $bedTerm->save();
    }
  }

  $bedTids = [];
  foreach ($bedTerms as $bedTerm) {
    $bedTids = array_merge($bedTids, _indart_site_term_branch_ids($bedTerm));
  }
  $bedTids = array_values(array_unique($bedTids));
  $canapele = _indart_site_term_named('Canapele');
  $sofaTids = $canapele instanceof TermInterface ? _indart_site_term_branch_ids($canapele) : [];
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $beds = 0;
  if ($bedTids !== []) {
    $ids = $storage->getQuery()
      ->condition('type', 'product')
      ->condition('field_category', $bedTids, 'IN')
      ->accessCheck(FALSE)
      ->execute();
    foreach ($storage->loadMultiple($ids) as $node) {
      if (!$node instanceof NodeInterface || !$node->hasField('field_complements')) {
        continue;
      }
      $node = $node->getUntranslated();
      $node->set('field_complements', $refs);
      $node->setNewRevision(FALSE);
      $node->save();
      $beds++;
    }
  }
  $sofas = 0;
  if ($sofaTids !== []) {
    $ids = $storage->getQuery()
      ->condition('type', 'product')
      ->condition('field_category', $sofaTids, 'IN')
      ->accessCheck(FALSE)
      ->execute();
    foreach ($storage->loadMultiple($ids) as $node) {
      if (!$node instanceof NodeInterface || !$node->hasField('field_complements')) {
        continue;
      }
      $node = $node->getUntranslated();
      if ($node->get('field_complements')->isEmpty()) {
        continue;
      }
      $node->set('field_complements', []);
      $node->setNewRevision(FALSE);
      $node->save();
      $sofas++;
    }
  }
  return "complements noptiere/coupe, beds {$beds}, sofas cleared {$sofas}";
}

/**
 * Spec rows: real field values + always-available flag + warranty row.
 */
function _indart_site_hardcode_specs(): string {
  $ids = \Drupal::entityTypeManager()->getStorage('paragraph')->getQuery()
    ->condition('type', 'spec_row')
    ->accessCheck(FALSE)
    ->execute();
  $updated = 0;
  foreach (\Drupal::entityTypeManager()->getStorage('paragraph')->loadMultiple($ids) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    $changed = FALSE;
    $label = mb_strtolower(trim((string) ($paragraph->get('field_label')->value ?? '')));
    if (in_array($label, ['picioare'], TRUE) && $paragraph->hasField('field_always_available')) {
      if (!(bool) $paragraph->get('field_always_available')->value) {
        $paragraph->set('field_always_available', 1);
        $changed = TRUE;
      }
    }
    if ($label === 'cadru') {
      $raw = trim((string) ($paragraph->get('field_value')->value ?? ''));
      $parts = array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/u', $raw) ?: [])));
      if (count($parts) >= 3) {
        $merged = $parts[0] . ', ' . implode(' / ', array_slice($parts, 1));
        if ($merged !== $raw) {
          $paragraph->set('field_value', $merged);
          $changed = TRUE;
        }
      }
    }
    if ($paragraph->hasTranslation('ru')) {
      $translation = $paragraph->getTranslation('ru');
      $ruLabel = trim((string) ($translation->get('field_label')->value ?? ''));
      $ruValue = trim((string) ($translation->get('field_value')->value ?? ''));
      if (mb_strtolower($ruLabel) === 'наполнение' && $ruLabel !== 'Наполнитель') {
        $translation->set('field_label', 'Наполнитель');
        $changed = TRUE;
      }
      if (mb_strtolower($ruLabel) === 'основание' && mb_strtolower($ruValue) === 'ортопедическое основание') {
        $translation->set('field_value', 'ортопедическая решётка');
        $changed = TRUE;
      }
      if (mb_strtolower($ruLabel) === 'ножки' && $paragraph->hasField('field_always_available') && !(bool) $paragraph->get('field_always_available')->value) {
        $paragraph->set('field_always_available', 1);
        $changed = TRUE;
      }
      if (mb_strtolower($ruLabel) === 'каркас') {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/u', $ruValue) ?: [])));
        if (count($parts) >= 3) {
          $merged = $parts[0] . ', ' . implode(' / ', array_slice($parts, 1));
          if ($merged !== $ruValue) {
            $translation->set('field_value', $merged);
            $changed = TRUE;
          }
        }
      }
    }
    if ($changed) {
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $updated++;
    }
  }

  $warranty = 0;
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $productIds = $storage->getQuery()
    ->condition('type', 'product')
    ->exists('field_specs')
    ->accessCheck(FALSE)
    ->execute();
  foreach ($storage->loadMultiple($productIds) as $node) {
    if (!$node instanceof NodeInterface || !$node->hasField('field_specs')) {
      continue;
    }
    $node = $node->getUntranslated();
    $hasWarranty = FALSE;
    foreach ($node->get('field_specs')->referencedEntities() as $row) {
      if (!$row instanceof ParagraphInterface) {
        continue;
      }
      $row = $row->getUntranslated();
      $rowLabel = mb_strtolower(trim((string) ($row->get('field_label')->value ?? '')));
      if (in_array($rowLabel, ['garanție', 'garantie'], TRUE)) {
        $hasWarranty = TRUE;
        break;
      }
    }
    if ($hasWarranty) {
      continue;
    }
    $values = $node->get('field_specs')->getValue();
    $values[] = _indart_site_ref(_indart_site_save_paragraph('spec_row', [
      'field_label' => 'Garanție',
      'field_value' => '24 luni',
    ], [
      'field_label' => 'Гарантия',
      'field_value' => '24 месяца',
    ]));
    $node->set('field_specs', $values);
    $node->setNewRevision(FALSE);
    $node->save();
    $warranty++;
  }
  return "specs {$updated}, warranty {$warranty}";
}

/**
 * Category term by Romanian name, or NULL.
 */
function _indart_site_term_named(string $name): ?TermInterface {
  $found = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
    'vid' => 'category',
    'name' => $name,
  ]);
  $term = reset($found);
  return $term instanceof TermInterface ? $term : NULL;
}

/**
 * Term plus published descendants.
 *
 * @return list<int>
 *   Term IDs.
 */
function _indart_site_term_branch_ids(TermInterface $term): array {
  $ids = [(int) $term->id()];
  foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree('category', (int) $term->id()) as $item) {
    $ids[] = (int) $item->tid;
  }
  return array_values(array_unique($ids));
}

/**
 * Complement term with card image/subtitle, hidden from the home grid.
 */
function _indart_site_ensure_complement_term(string $ro, string $ru, string $subtitleRo, string $subtitleRu, ?TermInterface $imageSource): TermInterface {
  $term = _indart_site_term_named($ro);
  if (!$term instanceof TermInterface) {
    $term = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->create([
      'vid' => 'category',
      'name' => $ro,
      'parent' => [0],
      'status' => 1,
    ]);
  }
  if ($term->hasField('field_show_on_home')) {
    $term->set('field_show_on_home', 0);
  }
  if ($term->hasField('field_card_subtitle') && trim((string) ($term->get('field_card_subtitle')->value ?? '')) === '') {
    $term->set('field_card_subtitle', $subtitleRo);
  }
  if ($imageSource instanceof TermInterface
    && $term->hasField('field_card_image')
    && $term->get('field_card_image')->isEmpty()
    && $imageSource->hasField('field_card_image')
    && !$imageSource->get('field_card_image')->isEmpty()) {
    $term->set('field_card_image', $imageSource->get('field_card_image')->getValue());
  }
  if (!$term->hasTranslation('ru')) {
    $term->addTranslation('ru', ['name' => $ru, 'status' => 1]);
  }
  $translation = $term->getTranslation('ru');
  $translation->setName($ru);
  if ($translation->hasField('field_card_subtitle') && trim((string) ($translation->get('field_card_subtitle')->value ?? '')) === '') {
    $translation->set('field_card_subtitle', $subtitleRu);
  }
  $term->save();
  return $term;
}

/**
 * Share non-linguistic settings onto translations: FAQ open-state and warranty.
 */
function indart_site_deploy_share_translation_settings(): string {
  $weights = 0;
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $faqIds = $storage->getQuery()->condition('type', 'faq')->accessCheck(FALSE)->execute();
  foreach ($storage->loadMultiple($faqIds) as $node) {
    if (!$node instanceof NodeInterface || !$node->hasField('field_weight')) {
      continue;
    }
    $source = $node->getUntranslated();
    $weight = $source->get('field_weight')->value;
    $changed = FALSE;
    foreach ($source->getTranslationLanguages() as $langcode => $language) {
      if ($langcode === $source->language()->getId()) {
        continue;
      }
      $translation = $source->getTranslation($langcode);
      if ((string) $translation->get('field_weight')->value === (string) $weight) {
        continue;
      }
      $translation->set('field_weight', $weight);
      $changed = TRUE;
      $weights++;
    }
    if ($changed) {
      $source->setNewRevision(FALSE);
      $source->save();
    }
  }

  $warranty = 0;
  $productIds = $storage->getQuery()->condition('type', 'product')->exists('field_specs')->accessCheck(FALSE)->execute();
  foreach ($storage->loadMultiple($productIds) as $node) {
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $source = $node->getUntranslated();
    $warrantyRef = NULL;
    foreach ($source->get('field_specs')->referencedEntities() as $row) {
      if (!$row instanceof ParagraphInterface) {
        continue;
      }
      $label = mb_strtolower(trim((string) ($row->getUntranslated()->get('field_label')->value ?? '')));
      if (in_array($label, ['garanție', 'garantie'], TRUE)) {
        $warrantyRef = _indart_site_ref($row);
        break;
      }
    }
    if ($warrantyRef === NULL) {
      continue;
    }
    foreach ($source->getTranslationLanguages() as $langcode => $language) {
      $translation = $source->getTranslation($langcode);
      if (!$translation->hasField('field_specs')) {
        continue;
      }
      $has = FALSE;
      foreach ($translation->get('field_specs')->getValue() as $item) {
        if ((int) ($item['target_id'] ?? 0) === (int) $warrantyRef['target_id']) {
          $has = TRUE;
          break;
        }
      }
      if ($has) {
        continue;
      }
      $values = $translation->get('field_specs')->getValue();
      $values[] = $warrantyRef;
      $translation->set('field_specs', $values);
      $translation->setNewRevision(FALSE);
      $translation->save();
      $warranty++;
    }
  }

  return "faq weights {$weights}, warranty on translations {$warranty}";
}

/**
 * Variant size unit on RU translations is the same latin "m" as the prototype.
 */
function indart_site_deploy_variant_size_unit(): string {
  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  $ids = $storage->getQuery()->condition('type', 'product_variant')->accessCheck(FALSE)->execute();
  $updated = 0;
  foreach ($storage->loadMultiple($ids) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasTranslation('ru')) {
      continue;
    }
    $translation = $paragraph->getTranslation('ru');
    $changed = FALSE;
    foreach (['field_name', 'field_short_label', 'field_option_label'] as $fieldName) {
      if (!$translation->hasField($fieldName) || $translation->get($fieldName)->isEmpty()) {
        continue;
      }
      $value = (string) $translation->get($fieldName)->value;
      $next = preg_replace('/(\d(?:\.\d+)?)\s*м\b/u', '$1 m', $value) ?? $value;
      if ($next === $value) {
        continue;
      }
      $translation->set($fieldName, $next);
      $changed = TRUE;
    }
    if ($changed) {
      $translation->setNewRevision(FALSE);
      $translation->save();
      $updated++;
    }
  }
  return "variant units {$updated}";
}

/**
 * Re-import interface strings after the category tab label was added.
 */
function indart_site_deploy_import_ru_interface_strings_toate(): string {
  return indart_site_deploy_import_ru_interface_strings();
}

/**
 * Rebuild the kitchens page from the current section builder.
 */
function indart_site_deploy_kitchens_sections(): string {
  $kitchenTerm = _indart_site_faq_term('Bucătării', 'Кухни');
  $space = _indart_site_named_term('category', 'Bucătării', 'Кухни');
  $kitchens = _indart_site_page_by_alias('/bucatarii');
  if (!$kitchens instanceof NodeInterface) {
    return 'Kitchens page was not found.';
  }
  $kitchens->set('field_components', _indart_site_kitchen_page_components($kitchenTerm, $space));
  $kitchens->setNewRevision(FALSE);
  $kitchens->save();
  _indart_site_keep_alias($kitchens, 'ro', '/bucatarii');
  _indart_site_keep_alias($kitchens, 'ru', '/kuhni');
  return 'Kitchens sections rebuilt from the prototype.';
}

/**
 * Home shared components: plain facts and arrows, captions on the home mosaic.
 */
function indart_site_deploy_home_shared_components(): string {
  $facts = 0;
  $arrows = 0;
  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  $imageText = $storage->getQuery()->condition('type', 'image_text')->accessCheck(FALSE)->execute();
  foreach ($storage->loadMultiple($imageText) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField('field_eyebrow')) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    $eyebrow = trim((string) ($paragraph->get('field_eyebrow')->value ?? ''));
    if ($eyebrow !== '02 / De ce INDART') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['facts_scale']['css_class'] = '1';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $facts++;
  }

  $grids = $storage->getQuery()->condition('type', 'card_grid')->accessCheck(FALSE)->execute();
  foreach ($storage->loadMultiple($grids) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField('field_heading') || $paragraph->get('field_heading')->isEmpty()) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    $heading = $paragraph->get('field_heading')->entity;
    if (!$heading || !$heading->hasField('field_eyebrow')) {
      continue;
    }
    $eyebrow = trim((string) ($heading->getUntranslated()->get('field_eyebrow')->value ?? ''));
    if ($eyebrow !== '01 / Ce producem') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['arrow']['css_class'] = '1';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $arrows++;
  }

  $captions = [
    ['public://seed/custom-furniture/images/8dad8f8be424f85bff62c1b4cd3ec27a11e2eed2.jpg', 'LIVING · CHIȘINĂU', 'ГОСТИНАЯ · КИШИНЁВ'],
    ['public://seed/custom-furniture/images/3671d714696e465543efbb6b9abb32388972fbd3.jpg', 'BUCĂTĂRIE', 'КУХНЯ'],
    ['public://seed/custom-furniture/images/cb06ed4ae9009b45fcd199c10245ed2b4383fa48.jpg', 'DRESSING', 'ГАРДЕРОБНАЯ'],
    ['public://seed/custom-furniture/images/16f7d89524f993bb66a6f6d617d53c28e2324ad9.jpg', 'BIROU', 'КАБИНЕТ'],
    ['public://seed/custom-furniture/images/857c8804986ff37527949d763e9ed0688bca19ef.jpg', 'COMERCIAL', 'КОММЕРЦИЯ'],
  ];
  $written = 0;
  foreach ($captions as $row) {
    $mid = _indart_site_media_for_uri($row[0], $row[1]);
    if ($mid <= 0) {
      continue;
    }
    _indart_site_media_caption($mid, $row[1], $row[2]);
    $written++;
  }

  return "facts big {$facts}, circle arrows {$arrows}, home captions {$written}";
}

/**
 * Custom-furniture FAQ uses the extended bottom padding; other FAQ blocks do not.
 */
function indart_site_deploy_cf_faq_pad(): string {
  $custom = \Drupal::service('entity.repository')->loadEntityByUuid('node', '43b5e966-8581-4f68-8481-b01fa6aed008');
  if (!$custom instanceof NodeInterface || !$custom->hasField('field_components')) {
    return 'Custom furniture page missing.';
  }
  $updated = 0;
  foreach ($custom->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== 'views_block') {
      continue;
    }
    if ((string) $paragraph->get('field_view_machine_name')->value !== 'faq') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['faq_pad']['css_class'] = '1';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $updated++;
  }
  return "Custom-furniture FAQ pad: {$updated}.";
}

/**
 * Custom-furniture hero keeps its measured frame; its FAQ uses the default pad.
 */
function indart_site_deploy_cf_hero_lock(): string {
  $custom = \Drupal::service('entity.repository')->loadEntityByUuid('node', '43b5e966-8581-4f68-8481-b01fa6aed008');
  if (!$custom instanceof NodeInterface || !$custom->hasField('field_components')) {
    return 'Custom furniture page missing.';
  }
  $heroes = 0;
  $faqs = 0;
  foreach ($custom->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph instanceof ParagraphInterface) {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    if ($paragraph->bundle() === 'hero_banner') {
      $settings['style_options']['hero_lock']['css_class'] = '1';
      $heroes++;
    }
    elseif ($paragraph->bundle() === 'views_block' && (string) $paragraph->get('field_view_machine_name')->value === 'faq') {
      unset($settings['style_options']['faq_pad']);
      $faqs++;
    }
    else {
      continue;
    }
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
  }
  return "Custom-furniture hero lock {$heroes}, FAQ pad cleared {$faqs}.";
}

/**
 * Kitchens configurations section is the target of #configuratii.
 */
function indart_site_deploy_kitchens_configurations_anchor(): string {
  $kitchens = _indart_site_page_by_alias('/bucatarii');
  if (!$kitchens instanceof NodeInterface || !$kitchens->hasField('field_components')) {
    return 'Kitchens page missing.';
  }
  $updated = 0;
  foreach ($kitchens->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== 'accordion_gallery') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['anchor']['html_id'] = 'configuratii';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $updated++;
  }
  return "Kitchens configurations anchor: {$updated}.";
}

/**
 * Portfolio card label, lime link and the emphasised CTA words.
 */
function indart_site_deploy_portfolio_card_details(): string {
  $labels = [
    ['Bucătării', 'Кухни', 'Bucătărie', 'Кухня'],
    ['Living', 'Гостиные', '', 'Гостиная'],
    ['Dormitor', 'Спальни', '', 'Спальня'],
    ['Dressing', 'Гардеробные', '', 'Гардеробная'],
  ];
  foreach ($labels as [$name, $ruName, $card, $ruCard]) {
    $term = _indart_site_named_term('space_type', $name, $ruName);
    if (!$term->hasField('field_card_subtitle')) {
      continue;
    }
    if ($card !== '') {
      $term->set('field_card_subtitle', $card);
    }
    $term->setNewRevision(FALSE);
    $term->save();
    if ($term->hasTranslation('ru')) {
      $translation = $term->getTranslation('ru');
      $translation->setName($ruName);
      $translation->set('field_card_subtitle', $ruCard);
      $translation->save();
    }
  }

  $portfolio = _indart_site_page_by_alias('/portofoliu');
  if (!$portfolio instanceof NodeInterface || !$portfolio->hasField('field_components')) {
    return 'Portfolio page missing.';
  }
  foreach ($portfolio->get('field_components') as $item) {
    $header = $item->entity;
    if ($header instanceof ParagraphInterface && $header->bundle() === 'page_header' && $header->hasTranslation('ru')) {
      $translation = $header->getTranslation('ru');
      $translation->set('field_title', "Пространства\nс *характером.*");
      $translation->set('field_lead', [
        'value' => '<p>От диванов и отдельных предметов до кухонь и интерьеров под ключ. Дизайн, продуманный для вашего пространства и выполненный с вниманием к деталям.</p>',
        'format' => 'basic_html',
      ]);
      $translation->save();
      break;
    }
  }
  indart_site_deploy_import_ru_interface_strings();
  $links = 0;
  $titles = 0;
  foreach ($portfolio->get('field_components') as $item) {
    $paragraph = $item->entity;
    if (!$paragraph instanceof ParagraphInterface) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    if ($paragraph->bundle() === 'image_text' && str_starts_with((string) $paragraph->get('field_eyebrow')->value, '02 / Design')) {
      $settings = $paragraph->getAllBehaviorSettings();
      $settings['style_options']['link_tone']['css_class'] = '1';
      $paragraph->setAllBehaviorSettings($settings);
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      $links++;
    }
    if ($paragraph->bundle() === 'cta_banner' && (string) $paragraph->get('field_eyebrow')->value === 'Alege proiectul tău') {
      $paragraph->set('field_title', "Următorul spațiu\npoate fi *al tău.*");
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
      if ($paragraph->hasTranslation('ru')) {
        $translation = $paragraph->getTranslation('ru');
        $translation->set('field_title', "Следующее пространство\nможет быть *вашим.*");
        $translation->save();
      }
      $titles++;
    }
  }
  return "Portfolio lime links {$links}, titles {$titles}.";
}

/**
 * About page: story anchor, emphasised title words, mist lead, crumb label.
 */
function indart_site_deploy_about_story(): string {
  $about = _indart_site_page_by_alias('/despre-noi') ?? _indart_site_page_by_alias('/despre-indart');
  if ($about instanceof NodeInterface) {
    $about = $about->getUntranslated();
    $about->setTitle('Despre INDART');
    $about->setNewRevision(FALSE);
    $about->save();
    if ($about->hasTranslation('ru')) {
      $translation = $about->getTranslation('ru');
      $translation->setTitle('О компании');
      $translation->save();
    }
  }

  $updated = 0;
  if ($about instanceof NodeInterface && $about->hasField('field_components')) {
    foreach ($about->get('field_components') as $item) {
      $paragraph = $item->entity;
      if (!$paragraph instanceof ParagraphInterface) {
        continue;
      }
      $paragraph = $paragraph->getUntranslated();
      if ($paragraph->bundle() === 'page_header') {
        $paragraph->set('field_title', "Mobilierul\nare o *poveste.*");
        $paragraph->set('field_actions', [[
          'uri' => 'internal:/despre-noi#poveste',
          'title' => 'Descoperă povestea noastră',
        ]]);
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
        if ($paragraph->hasTranslation('ru')) {
          $translation = $paragraph->getTranslation('ru');
          $translation->set('field_title', "У мебели\nесть *история.*");
          $translation->set('field_lead', [
            'value' => '<p>Более двадцати лет мы превращаем идеи, пространства и реальные потребности в мебель для повседневной жизни. Мы — INDART, производитель мебели из Республики Молдова.</p>',
            'format' => 'basic_html',
          ]);
          $translation->set('field_actions', [[
            'uri' => 'internal:/o-nas#poveste',
            'title' => 'Наша история',
          ]]);
          $translation->save();
        }
        $updated++;
      }
      $eyebrow = trim((string) ($paragraph->hasField('field_eyebrow') ? $paragraph->get('field_eyebrow')->value : ''));
      if ($paragraph->bundle() === 'image_text' && str_contains($eyebrow, 'Valorile noastre')) {
        $settings = $paragraph->getAllBehaviorSettings();
        $settings['style_options']['lead_tone']['css_class'] = '1';
        $paragraph->setAllBehaviorSettings($settings);
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
        $updated++;
      }
    }
  }

  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'stats_band')->execute();
  $links = 0;
  foreach ($storage->loadMultiple($ids) as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField('field_link') || $paragraph->get('field_link')->isEmpty()) {
      continue;
    }
    $paragraph = $paragraph->getUntranslated();
    $link = $paragraph->get('field_link')->first();
    $title = trim((string) ($link->title ?? ''));
    if ($title !== 'Povestea INDART') {
      continue;
    }
    $paragraph->set('field_link', [
      'uri' => 'internal:/despre-noi#poveste',
      'title' => 'Povestea INDART',
    ]);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    if ($paragraph->hasTranslation('ru')) {
      $translation = $paragraph->getTranslation('ru');
      $translation->set('field_link', [
        'uri' => 'internal:/o-nas#poveste',
        'title' => 'История INDART',
      ]);
      $translation->save();
    }
    $links++;
  }
  if ($about instanceof NodeInterface) {
    _indart_site_keep_alias($about, 'ro', '/despre-noi');
    _indart_site_keep_alias($about, 'ru', '/o-nas');
  }
  $custom = _indart_site_page_by_alias('/mobila-la-comanda');
  if ($custom instanceof NodeInterface) {
    foreach ($custom->get('field_components') as $item) {
      $paragraph = $item->entity;
      if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== 'cta_banner') {
        continue;
      }
      $paragraph = $paragraph->getUntranslated();
      if (!str_contains((string) $paragraph->get('field_eyebrow')->value, 'Direcție separată')) {
        continue;
      }
      $settings = $paragraph->getAllBehaviorSettings();
      $settings['style_options']['eyebrow_space']['css_class'] = '1';
      $paragraph->setAllBehaviorSettings($settings);
      $paragraph->setNewRevision(FALSE);
      $paragraph->save();
    }
  }
  return "About details {$updated}, story links {$links}.";
}

/**
 * Contact page: showroom hours and tags, messengers, and the lime form.
 */
function indart_site_deploy_contact_details(): string {
  $slots = static function (int $weekdayEnd, int $saturdayEnd, ?int $sundayEnd): array {
    $rows = [];
    foreach ([1, 2, 3, 4, 5] as $day) {
      $rows[] = ['day' => $day, 'starthours' => 900, 'endhours' => $weekdayEnd];
    }
    $rows[] = ['day' => 6, 'starthours' => 900, 'endhours' => $saturdayEnd];
    if ($sundayEnd !== NULL) {
      $rows[] = ['day' => 0, 'starthours' => 900, 'endhours' => $sundayEnd];
    }
    return $rows;
  };
  $shops = [
    ['Miron Costin', '01 / Sediu central', '01 / Главный офис', 'Chișinău, sect. Rîșcani, str. Miron Costin 7', 'Кишинёв, сек. Рышкань, ул. Мирон Костин, 7', $slots(1800, 1500, NULL)],
    ['CreatorMOLL', '02 / CreatorMOLL', '02 / CreatorMOLL', 'Chișinău, str. Calea Ieșilor 91', 'Кишинёв, ул. Калеа Ешилор, 91', $slots(1900, 1900, 1700)],
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  foreach ($shops as [$title, $tag, $ruTag, $address, $ruAddress, $hours]) {
    $found = $storage->loadByProperties(['type' => 'showroom', 'title' => $title]);
    $node = reset($found);
    if (!$node instanceof NodeInterface) {
      continue;
    }
    $node = $node->getUntranslated();
    $node->set('field_kicker', $tag);
    $node->set('field_address', $address);
    $node->set('field_hours', $hours);
    $node->setNewRevision(FALSE);
    $node->save();
    if ($node->hasTranslation('ru')) {
      $translation = $node->getTranslation('ru');
      $translation->set('field_kicker', $ruTag);
      $translation->set('field_address', $ruAddress);
      $translation->set('field_hours', $hours);
      $translation->save();
    }
  }

  $contact = _indart_site_page_by_alias('/contacte');
  $forms = 0;
  if ($contact instanceof NodeInterface) {
    foreach ($contact->get('field_components') as $item) {
      $paragraph = $item->entity;
      if (!$paragraph instanceof ParagraphInterface) {
        continue;
      }
      $paragraph = $paragraph->getUntranslated();
      if ($paragraph->bundle() === 'page_header') {
        $paragraph->set('field_title', "Hai să\n*vorbim.*");
        $paragraph->save();
        if ($paragraph->hasTranslation('ru')) {
          $paragraph->getTranslation('ru')->set('field_title', "Давайте\n*поговорим.*")->save();
        }
      }
      if ($paragraph->bundle() === 'lead_form') {
        $paragraph->set('field_title', "Spune-ne despre\nproiectul *tău.*");
        $paragraph->set('field_lead_source', 'contacte');
        $settings = $paragraph->getAllBehaviorSettings();
        $settings['style_options']['lead_tone']['css_class'] = '1';
        $settings['style_options']['contact_lines']['css_class'] = '1';
        $paragraph->setAllBehaviorSettings($settings);
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
        if ($paragraph->hasTranslation('ru')) {
          $paragraph->getTranslation('ru')->set('field_title', "Расскажите\nо вашем *проекте.*")->save();
        }
        $forms++;
      }
    }
  }
  return "Contact forms {$forms}.";
}

/**
 * Replace the homepage hero files with the compressed H.264 and AV1 copies.
 */
function indart_site_deploy_hero_video_files(): string {
  $source = DRUPAL_ROOT . '/' . \Drupal::service('extension.list.module')->getPath('indart_site') . '/assets/hero';
  $directory = \Drupal::service('file_system')->realpath('public://seed/media/hero');
  if (!is_string($directory) || !is_dir($directory)) {
    return 'Hero directory missing.';
  }
  $copied = 0;
  foreach (['hero-video-desktop-1920', 'hero-video-desktop-1280', 'hero-video-mobile-720'] as $base) {
    foreach (['mp4', 'webm'] as $extension) {
      $from = $source . '/' . $base . '.' . $extension;
      if (!is_file($from)) {
        continue;
      }
      if (!copy($from, $directory . '/' . $base . '.' . $extension)) {
        continue;
      }
      $copied++;
    }
  }
  return "Hero videos {$copied}.";
}

/**
 * Catalog category cards use the lead style; home keeps the default.
 */
function indart_site_deploy_catalog_lead_cards(): string {
  $node = _indart_site_page_by_alias('/catalog');
  if (!$node instanceof NodeInterface || !$node->hasField('field_components')) {
    return 'Catalog page was not found.';
  }
  $updated = 0;
  foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
    if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== 'views_block') {
      continue;
    }
    if ((string) $paragraph->get('field_view_machine_name')->value !== 'category_cards') {
      continue;
    }
    $settings = $paragraph->getAllBehaviorSettings();
    $settings['style_options']['cards_lead']['css_class'] = '1';
    $paragraph->setAllBehaviorSettings($settings);
    $paragraph->setNewRevision(FALSE);
    $paragraph->save();
    $updated++;
  }
  $home = 0;
  $front = (string) \Drupal::config('system.site')->get('page.front');
  if (preg_match('#/node/(\d+)$#', $front, $match)) {
    $frontNode = Node::load((int) $match[1]);
    if ($frontNode instanceof NodeInterface && $frontNode->hasField('field_components')) {
      foreach ($frontNode->get('field_components')->referencedEntities() as $paragraph) {
        if (!$paragraph instanceof ParagraphInterface || $paragraph->bundle() !== 'card_grid' || !$paragraph->hasField('field_view_machine_name')) {
          continue;
        }
        $paragraph->set('field_view_machine_name', 'category_cards');
        $paragraph->set('field_view_display_id', 'block_home');
        $paragraph->setNewRevision(FALSE);
        $paragraph->save();
        $home++;
      }
    }
  }
  $synced = 0;
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'category']);
  foreach ($terms as $term) {
    if (!$term->hasField('field_show_on_home')) {
      continue;
    }
    $value = (int) $term->getUntranslated()->get('field_show_on_home')->value;
    foreach (array_keys($term->getTranslationLanguages()) as $langcode) {
      $translation = $term->getTranslation($langcode);
      if ((int) $translation->get('field_show_on_home')->value === $value) {
        continue;
      }
      $translation->set('field_show_on_home', $value);
      $translation->save();
      $synced++;
    }
  }
  indart_site_deploy_import_ru_interface_strings();
  return "Catalog lead cards {$updated}, home grids {$home}, home flags {$synced}.";
}

/**
 * views_block becomes one Mercury component per list, after config import.
 */
function indart_site_deploy_list_components(): string {
  require_once DRUPAL_ROOT . '/modules/custom/indart_site/indart_site.install';
  return _indart_site_convert_views_blocks();
}

/**
 * Drop leftover views blocks and store spec defaults as option text.
 */
function indart_site_deploy_editor_field_labels(): string {
  require_once DRUPAL_ROOT . '/modules/custom/indart_site/indart_site.install';
  return _indart_site_drop_orphan_views_blocks() . ' ' . _indart_site_copy_spec_defaults();
}

/**
 * The component menu title is an English string from Mercury.
 */
function indart_site_deploy_component_library_ui(): string {
  _indart_site_interface_string('Choose a component', 'ro', 'Alege o componentă');
  _indart_site_interface_string('Choose a component', 'ru', 'Выберите компонент');
  return 'component library title';
}

/**
 * Store one interface translation for a contrib string without context.
 */
/**
 * Design text uses the simple editor. Legal pages keep their tables.
 */
/**
 * Seeded pages belong to admin, and the Russian homepage has its title.
 */
function indart_site_deploy_editor_content_owner(): string {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $ids = $storage->getQuery()->accessCheck(FALSE)->condition('uid', 0)->execute();
  $updated = 0;
  foreach ($storage->loadMultiple($ids) as $node) {
    $node->setOwnerId(1);
    $node->setNewRevision(FALSE);
    $node->save();
    $updated++;
  }
  $home = $storage->load(24);
  if ($home && $home->hasTranslation('ru')) {
    $translation = $home->getTranslation('ru');
    if ($translation->label() !== 'Главная') {
      $translation->setTitle('Главная');
      $translation->setNewRevision(FALSE);
      $translation->save();
    }
  }
  $imported = indart_site_deploy_import_ru_interface_strings();
  return "Autori corectați: {$updated}. {$imported}";
}

/**
 * Template names and the editor shell strings added after the first import.
 */
function indart_site_deploy_editor_shell_strings(): string {
  return indart_site_deploy_import_ru_interface_strings();
}

/**
 * The editor's admin language is Russian, and the new interface strings are imported.
 */
function indart_site_deploy_editor_dashboard(): string {
  $updated = 0;
  $users = \Drupal::entityTypeManager()->getStorage('user')->loadMultiple();
  foreach ($users as $user) {
    if (!$user->hasRole('editor') || $user->hasPermission('administer site configuration')) {
      continue;
    }
    if ($user->getPreferredLangcode() === 'ru' && $user->getPreferredAdminLangcode() === 'ru') {
      continue;
    }
    $user->set('preferred_langcode', 'ru');
    $user->set('preferred_admin_langcode', 'ru');
    $user->save();
    $updated++;
  }
  $imported = indart_site_deploy_import_ru_interface_strings();
  _indart_site_interface_string('De unde începi', 'ru', 'С чего начать');
  _indart_site_interface_string('Setări site', 'ru', 'Настройки сайта');
  return "Limba editorilor: {$updated}. {$imported}";
}

/**
 * Existing pages, products and terms keep their published state in moderation.
 */
function indart_site_deploy_moderation_states(): string {
  $map = [
    'node' => ['page', 'product'],
    'taxonomy_term' => ['category', 'fabric_collection', 'faq_category', 'faq_group', 'space_type'],
  ];
  $storage_manager = \Drupal::entityTypeManager();
  $updated = 0;
  foreach ($map as $entity_type => $bundles) {
    $storage = $storage_manager->getStorage($entity_type);
    $bundle_key = $storage->getEntityType()->getKey('bundle');
    foreach ($bundles as $bundle) {
      $ids = $storage->getQuery()->condition($bundle_key, $bundle)->accessCheck(FALSE)->execute();
      foreach ($storage->loadMultiple($ids) as $entity) {
        if (!$entity->hasField('moderation_state')) {
          return 'Câmpul de moderare nu este instalat.';
        }
        $state = $entity->isPublished() ? 'published' : 'draft';
        if ((string) $entity->get('moderation_state')->value === $state) {
          continue;
        }
        $entity->set('moderation_state', $state);
        if (method_exists($entity, 'setNewRevision')) {
          $entity->setNewRevision(FALSE);
        }
        $entity->save();
        $updated++;
      }
    }
  }
  _indart_site_interface_string('Revert', 'ro', 'Revino la versiunea anterioară');
  _indart_site_interface_string('Revert', 'ru', 'Вернуть предыдущую версию');
  _indart_site_interface_string('Revisions', 'ro', 'Revizii');
  _indart_site_interface_string('Revisions', 'ru', 'Версии');
  return "Stări de publicare setate: {$updated}.";
}

function indart_site_deploy_editor_simple_format(): string {
  $fields = [
    'field_lead',
    'field_text',
    'field_rich_title',
    'field_intro',
    'field_section_intro',
    'field_icon_text',
    'field_grid_intro',
    'field_slide_text',
  ];
  $database = \Drupal::database();
  $updated = 0;
  foreach ($fields as $field) {
    $column = $field . '_format';
    foreach (['paragraph__' . $field, 'paragraph_revision__' . $field] as $table) {
      if (!$database->schema()->tableExists($table) || !$database->schema()->fieldExists($table, $column)) {
        continue;
      }
      $updated += $database->update($table)
        ->fields([$column => 'editor_simple'])
        ->condition($column, 'basic_html')
        ->execute();
    }
  }
  return "Texte trecute pe editorul simplu: {$updated}.";
}

function _indart_site_interface_string(string $source, string $langcode, string $translation): void {
  $storage = \Drupal::service('locale.storage');
  $string = $storage->findString(['source' => $source, 'context' => '']);
  if (!$string) {
    $storage->createString(['source' => $source, 'context' => ''])->save();
    $string = $storage->findString(['source' => $source, 'context' => '']);
  }
  if (!$string || !$string->getId()) {
    return;
  }
  $existing = $storage->findTranslation(['lid' => $string->getId(), 'language' => $langcode]);
  if ($existing && !$existing->isNew()) {
    $existing->setString($translation);
    $existing->setCustomized();
    $existing->save();
    return;
  }
  $storage->createTranslation([
    'lid' => $string->getId(),
    'language' => $langcode,
    'translation' => $translation,
  ])->setCustomized()->save();
}
