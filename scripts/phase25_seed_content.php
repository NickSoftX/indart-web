<?php

declare(strict_types=1);

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\block_content\Entity\BlockContent;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;

/**
 * Phase 2.5: reproducible RO/RU seed content from capture data.
 */
final class IndartSeedContent {

  private const BASE_TIMESTAMP = 1704067200; // 2024-01-01T00:00:00Z

  private array $mediaIndex = [];

  public function run(): void {
    $this->mediaIndex = $this->loadMediaIndex();

    $categories = $this->seedCategories();
    $fabrics = $this->seedFabricCollections();
    $this->seedFaqGroups();
    $projects = $this->seedProjects($categories);
    $this->seedProducts($categories, $fabrics, $projects);
    $this->seedFaqItems();
    $this->seedShowrooms();
    $this->seedInfoTabsBlock();
    $this->seedHomepageBlocks();
    $this->seedMarketingPages();

    if (function_exists("indart_site_rebuild_translation_todo")) {
      indart_site_rebuild_translation_todo();
    }
  }

  private function seedCategories(): array {
    $definitions = [
      [
        'name' => 'Mobilier tapițat',
        'ru_name' => 'Мягкая мебель',
        'slug' => '/catalog/mobilier-tapițat',
        'subtitle' => 'PATURI, SALTELE, SETURI, DULAPURI',
        'tagline' => 'Colecție personalizată',
        'show_on_home' => TRUE,
      ],
      [
        'name' => 'Dormitor',
        'ru_name' => 'Спальня',
        'slug' => '/catalog/mobilă-pentru-dormitor',
        'subtitle' => 'PATURI, COMODE, NOPTIERE',
        'tagline' => 'Soluții complete',
        'show_on_home' => TRUE,
      ],
      ['name' => 'Dulapuri', 'ru_name' => 'Шкафы', 'slug' => '/catalog', 'subtitle' => 'DULAPURI LA COMANDĂ', 'tagline' => 'Spațiu optimizat', 'show_on_home' => TRUE],
      ['name' => 'Mobilier living', 'ru_name' => 'Мебель для гостиной', 'slug' => '/catalog', 'subtitle' => 'COMODE, TV, VITRINE', 'tagline' => 'Design modern', 'show_on_home' => TRUE],
      ['name' => 'Home office', 'ru_name' => 'Домашний офис', 'slug' => '/catalog', 'subtitle' => 'BIROURI, RAFTURI', 'tagline' => 'Ergonomie și stil', 'show_on_home' => TRUE],
      ['name' => 'Mobilier comercial', 'ru_name' => 'Коммерческая мебель', 'slug' => '/catalog', 'subtitle' => 'RECEPȚII, EXPUNERE', 'tagline' => 'Spații business', 'show_on_home' => TRUE],
      ['name' => 'Bucătării', 'ru_name' => 'Кухни', 'slug' => '/blank-13', 'subtitle' => 'MODULAR, PERSONALIZAT', 'tagline' => 'Funcționalitate maximă', 'show_on_home' => FALSE],
      ['name' => 'Camera copiilor', 'ru_name' => 'Детская комната', 'slug' => '/catalog', 'subtitle' => 'SIGUR, PRACTIC', 'tagline' => 'Crește cu copilul', 'show_on_home' => FALSE],
      ['name' => 'Hol de intrare', 'ru_name' => 'Прихожая', 'slug' => '/catalog', 'subtitle' => 'CUIERE, PANTOFARE', 'tagline' => 'Prima impresie', 'show_on_home' => FALSE],
    ];

    $terms = [];
    $weight = 0;
    foreach ($definitions as $definition) {
      $term = $this->loadOrCreateTerm('category', $definition['name']);
      $term->set('field_card_subtitle', $definition['subtitle']);
      $term->set('field_card_tagline', $definition['tagline']);
      $term->set('field_intro', [
        'value' => '<p>[RO TODO] Intro categorie din Wix.</p>',
        'format' => 'basic_html',
      ]);
      $term->set('field_show_on_home', (int) $definition['show_on_home']);
      $term->setWeight($weight++);

      $imageMedia = $this->createImageMediaFromSlug($definition['slug'], $definition['name']);
      if ($imageMedia) {
        $term->set('field_card_image', ['target_id' => $imageMedia->id()]);
      }
      $term->save();

      $translation = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $translation->setName($definition['ru_name']);
      $translation->set('field_card_subtitle', '[RU TODO] ' . $definition['subtitle']);
      $translation->set('field_card_tagline', '[RU TODO] ' . $definition['tagline']);
      $translation->set('field_intro', [
        'value' => '<p>[RU TODO] Intro categorie.</p>',
        'format' => 'basic_html',
      ]);
      $translation->save();

      $terms[$definition['name']] = $term;
    }

    return $terms;
  }

  private function seedFabricCollections(): array {
    $definitions = [
      [
        'name' => 'Allure',
        'type' => 'velur',
        'martindale' => 45000,
        'colors' => 26,
        'properties' => ['Ușor de întreținut', 'Plăcut la atingere', 'Rezistență ridicată'],
        'slug' => '/blank-23',
      ],
      [
        'name' => 'Great',
        'type' => 'velur',
        'martindale' => 50000,
        'colors' => 18,
        'properties' => ['Rezistent la uzură', 'Textură uniformă', 'Potrivit pentru uz zilnic'],
        'slug' => '/blank-23',
      ],
    ];

    $terms = [];
    foreach ($definitions as $definition) {
      $term = $this->loadOrCreateTerm('fabric_collection', $definition['name']);
      $term->set('field_martindale', $definition['martindale']);
      $term->set('field_fabric_type', $definition['type']);
      $term->set('field_colors_count', $definition['colors']);
      $term->set('field_properties', $definition['properties']);

      $swatches = [];
      foreach ($this->createImageMediaListFromSlug($definition['slug'], 6, $definition['name'] . ' swatch') as $media) {
        $swatches[] = ['target_id' => $media->id()];
      }
      if ($swatches) {
        $term->set('field_swatches', $swatches);
      }
      $term->save();

      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $ru->setName($definition['name']);
      $ru->set('field_properties', array_map(fn(string $item): string => '[RU TODO] ' . $item, $definition['properties']));
      $ru->save();
      $terms[$definition['name']] = $term;
    }
    return $terms;
  }

  private function seedFaqGroups(): void {
    $map = [
      'Mobila la comandă' => 'Мебель на заказ',
      'Mobilă moale' => 'Мягкая мебель',
      'Soluții gata' => 'Готовые решения',
      'Bucătării la comandă' => 'Кухни на заказ',
    ];
    foreach ($map as $name => $ruName) {
      $term = $this->loadOrCreateTerm('faq_group', $name);
      $term->save();
      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $ru->setName($ruName);
      $ru->save();
    }
  }

  private function seedProjects(array $categories): array {
    $definitions = [
      ['title' => 'Dormitor modern', 'category' => 'Dormitor'],
      ['title' => 'Canapea modulară personalizată', 'category' => 'Mobilier tapițat'],
      ['title' => 'Dulap încorporat premium', 'category' => 'Dulapuri'],
    ];

    $nodes = [];
    foreach ($definitions as $index => $definition) {
      $node = $this->loadOrCreateNode('project', $definition['title']);
      $node->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $node->set('field_description', [
        'value' => '[RO TODO] Descriere proiect din Wix.',
        'format' => 'basic_html',
      ]);
      $this->applyDeterministicNodeTimestamps($node, 100 + $index);

      $images = [];
      foreach ($this->createImageMediaListFromSlug('/', 3, $definition['title']) as $media) {
        $images[] = ['target_id' => $media->id()];
      }
      if ($images) {
        $node->set('field_images', $images);
      }

      $node->save();
      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($definition['title']);
      $ru->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $ru->set('field_description', [
        'value' => '[RU TODO] Описание проекта.',
        'format' => 'basic_html',
      ]);
      $ru->save();

      $nodes[] = $node;
    }
    return $nodes;
  }

  private function seedProducts(array $categories, array $fabrics, array $projects): void {
    $definitions = [
      [
        'title' => 'Venezia',
        'slug' => '/catalog/mobilier-tapițat/pat-veneția',
        'category' => 'Mobilier tapițat',
        'kicker' => 'Patul',
        'price_note' => 'Prețul afișat nu include salteaua.',
      ],
      [
        'title' => 'Pat Z',
        'slug' => '/catalog/mobilă-pentru-dormitor/pat-z',
        'category' => 'Dormitor',
        'kicker' => 'Patul',
        'price_note' => 'Prețul poate varia în funcție de dimensiuni.',
      ],
      [
        'title' => 'Dulap Basic',
        'slug' => '/catalog/mobilier-tapițat/pat-veneția-1',
        'category' => 'Dulapuri',
        'kicker' => 'Dulap',
        'price_note' => 'Configurațiile speciale se calculează separat.',
      ],
    ];

    foreach ($definitions as $index => $definition) {
      $node = $this->loadOrCreateNode('product', $definition['title']);
      $node->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $node->set('field_kicker', $definition['kicker']);
      $node->set('field_intro', [
        'value' => '<p>[RO TODO] Intro produs conform Wix.</p>',
        'format' => 'basic_html',
      ]);
      $this->applyDeterministicNodeTimestamps($node, 200 + $index);
      $node->set('field_price_note', $definition['price_note']);

      $gallery = [];
      foreach ($this->createImageMediaListFromSlug($definition['slug'], 8, $definition['title']) as $media) {
        $gallery[] = ['target_id' => $media->id()];
      }
      if ($gallery) {
        $node->set('field_gallery', $gallery);
      }

      $interior = [];
      foreach ($this->createImageMediaListFromSlug('/blank-9', 4, $definition['title'] . ' interior') as $media) {
        $interior[] = ['target_id' => $media->id()];
      }
      if ($interior) {
        $node->set('field_interior_gallery', $interior);
      }

      $specs = [];
      foreach ([
        ['Material', 'PAL + MDF'],
        ['Garanție', '24 luni'],
        ['Termen de producție', '30-45 zile'],
      ] as [$label, $value]) {
        $specs[] = ['entity' => $this->createSpecRow($label, $value)];
      }
      $node->set('field_specs', $specs);

      $variants = [];
      $variants[] = ['entity' => $this->createVariant('Standard', '160x200 cm', '15000', '17000', 'ERP-VEN-STD', $definition['slug'])];
      $variants[] = ['entity' => $this->createVariant('King', '180x200 cm', '17000', '19500', 'ERP-VEN-KNG', $definition['slug'])];
      $node->set('field_variants', $variants);

      $fabricTargets = [];
      foreach ($fabrics as $fabric) {
        $fabricTargets[] = ['target_id' => $fabric->id()];
      }
      $node->set('field_fabric_collections', $fabricTargets);

      $projectTargets = [];
      foreach ($projects as $project) {
        $projectTargets[] = ['target_id' => $project->id()];
      }
      if ($definition['title'] === 'Pat Z') {
        $node->set('field_projects', []);
      }
      else {
        $node->set('field_projects', $projectTargets);
      }

      $node->save();

      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($definition['title']);
      $ru->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $ru->set('field_kicker', $definition['kicker']);
      $ru->set('field_intro', [
        'value' => '<p>[RU TODO] Вступление товара.</p>',
        'format' => 'basic_html',
      ]);
      $ru->set('field_price_note', '[RU TODO] ' . $definition['price_note']);
      $ru->save();
    }
  }

  private function seedFaqItems(): void {
    $groupStorage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $group = $groupStorage->loadByProperties(['vid' => 'faq_group', 'name' => 'Mobila la comandă']);
    $group = $group ? reset($group) : NULL;
    if (!$group) {
      return;
    }

    $items = [
      ['Cum se face măsurarea?', 'Măsurarea se face la locație de către specialistul INDART.'],
      ['Care este termenul de producție?', 'Termenul mediu este 30-45 zile, în funcție de complexitate.'],
      ['Oferiți garanție?', 'Da, oferim garanție și service conform contractului.'],
    ];

    $weight = 0;
    foreach ($items as $index => [$question, $answer]) {
      $node = $this->loadOrCreateNode('faq', $question);
      $node->set('field_answer', ['value' => '<p>' . $answer . '</p>', 'format' => 'basic_html']);
      $node->set('field_faq_group', ['target_id' => $group->id()]);
      $node->set('field_weight', $weight++);
      $this->applyDeterministicNodeTimestamps($node, 300 + $index);
      $node->save();

      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($question);
      $ru->set('field_faq_group', ['target_id' => $group->id()]);
      $ru->set('field_answer', ['value' => '<p>[RU TODO] ' . $answer . '</p>', 'format' => 'basic_html']);
      $ru->save();
    }
  }

  private function seedShowrooms(): void {
    $showrooms = [
      [
        'title' => 'Showroom Chișinău Centru',
        'address' => 'Chișinău, str. [RO TODO] adresă showroom 1',
        'geo' => 'https://maps.google.com/?q=Chisinau',
        'phones' => ['+37360000001'],
        'emails' => ['showroom1@indart.md'],
      ],
      [
        'title' => 'Showroom Chișinău Botanica',
        'address' => 'Chișinău, str. [RO TODO] adresă showroom 2',
        'geo' => 'https://maps.google.com/?q=Chisinau',
        'phones' => ['+37360000002'],
        'emails' => ['showroom2@indart.md'],
      ],
    ];

    $weight = 0;
    foreach ($showrooms as $index => $item) {
      $node = $this->loadOrCreateNode('showroom', $item['title']);
      $node->set('field_address', ['value' => '<p>' . $item['address'] . '</p>', 'format' => 'basic_html']);
      $node->set('field_geo', ['uri' => $item['geo'], 'title' => 'Map']);
      $node->set('field_weight', $weight++);
      $node->set('field_phones', array_map(fn(string $phone): array => ['value' => $phone], $item['phones']));
      $node->set('field_emails', array_map(fn(string $email): array => ['value' => $email], $item['emails']));
      $this->applyDeterministicNodeTimestamps($node, 400 + $index);
      $node->save();

      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($item['title']);
      $ru->set('field_address', ['value' => '<p>[RU TODO] ' . $item['address'] . '</p>', 'format' => 'basic_html']);
      $ru->save();
    }
  }

  private function seedInfoTabsBlock(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $existing = $storage->loadByProperties([
      'type' => 'info_tabs',
      'info' => 'Info tabs - Product defaults',
      'langcode' => 'ro',
    ]);
    $block = $existing ? reset($existing) : NULL;
    if (!$block) {
      $block = $storage->create([
        'type' => 'info_tabs',
        'langcode' => 'ro',
        'info' => 'Info tabs - Product defaults',
        'status' => 1,
      ]);
    }

    $block->set('field_payment', [
      'value' => '<p>Terminal POS: Plată cu cardul direct în showroom.</p><p>Plată în rate: Achiziționați acum prin sistemele băncilor noastre partenere.</p><p>Pentru proiectele individuale lucrăm etapizat: avans după aprobarea proiectului, apoi plata finală la recepția produsului.</p>',
      'format' => 'basic_html',
    ]);
    $block->set('field_delivery', [
      'value' => '<p>Înțelegem că mobilierul nu este un colet mic. De aceea, am organizat livrarea astfel încât să fie sigură și previzibilă.</p><p>Termene de livrare: mobilier gata în 1-3 zile lucrătoare după confirmarea plății; mobilier la comandă după finalizarea producției.</p><p>Livrarea se face până la ușa de intrare, iar urcarea la etaj se discută separat, în funcție de volum și acces.</p>',
      'format' => 'basic_html',
    ]);
    $block->set('field_assembly', [
      'value' => '<p>Montarea este oferită separat de livrare, cu echipa noastră specializată.</p><p>Asamblarea include verificarea alinierii și fixarea corectă a componentelor, astfel încât produsul să fie pregătit de utilizare în condiții de siguranță.</p><p>Dacă nu este solicitată montarea la comandă, livrarea include doar predarea produsului.</p>',
      'format' => 'basic_html',
    ]);
    $block->save();

    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('info', 'Info tabs - Product defaults');
    $ru->set('field_payment', [
      'value' => '<p>[RU TODO] Terminal POS: Plată cu cardul direct în showroom.</p><p>[RU TODO] Plată în rate: Achiziționați acum prin sistemele băncilor noastre partenere.</p>',
      'format' => 'basic_html',
    ]);
    $ru->set('field_delivery', [
      'value' => '<p>[RU TODO] Înțelegem că mobilierul nu este un colet mic. De aceea, am organizat livrarea astfel încât să fie sigură și previzibilă.</p>',
      'format' => 'basic_html',
    ]);
    $ru->set('field_assembly', [
      'value' => '<p>[RU TODO] Montarea este oferită separat de livrare, cu echipa noastră specializată.</p>',
      'format' => 'basic_html',
    ]);
    $ru->save();
  }

  private function seedMarketingPages(): void {
    $pages = [
      ['type' => 'page', 'title' => 'Mobila la comanda'],
      ['type' => 'page', 'title' => 'Despre noi'],
      ['type' => 'page', 'title' => 'Parteneriate B2B'],
      ['type' => 'page', 'title' => 'Arhitecți & Designeri'],
      ['type' => 'page', 'title' => 'Bucataria la comanda'],
      ['type' => 'page', 'title' => 'Paturi'],
      ['type' => 'page', 'title' => 'Materiale pentru tapițerie'],
      ['type' => 'basic_page', 'title' => 'Termeni și Condiții'],
      ['type' => 'basic_page', 'title' => 'Garanția'],
      ['type' => 'basic_page', 'title' => 'Plată'],
      ['type' => 'basic_page', 'title' => 'Livrare'],
      ['type' => 'basic_page', 'title' => 'FAQ'],
    ];

    foreach ($pages as $index => $page) {
      $node = $this->loadOrCreateNode($page['type'], $page['title']);
      if ($node->hasField('body')) {
        $node->set('body', [
          'value' => '<p>[RO TODO] Conținut sincronizat din Wix.</p>',
          'format' => 'basic_html',
        ]);
      }
      $this->applyDeterministicNodeTimestamps($node, 500 + $index);
      $node->save();
      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($page['title']);
      if ($ru->hasField('body')) {
        $ru->set('body', [
          'value' => '<p>[RU TODO] Контент из Wix.</p>',
          'format' => 'basic_html',
        ]);
      }
      $ru->save();
    }
  }

  private function seedHomepageBlocks(): void {
    $this->seedHeroSliderBlock();
    $this->seedUspIconGridBlock();
    $this->seedWhyUsIconGridBlock();
  }

  private function seedHeroSliderBlock(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $existing = $storage->loadByProperties([
      'type' => 'hero_slider',
      'info' => 'Homepage hero slider',
      'langcode' => 'ro',
    ]);
    $block = $existing ? reset($existing) : BlockContent::create([
      'type' => 'hero_slider',
      'langcode' => 'ro',
      'info' => 'Homepage hero slider',
      'status' => 1,
    ]);

    $mediaList = $this->createImageMediaListFromSlug('/', 3, 'Homepage slider');
    $slides = [
      [
        'title' => 'Mobilier personalizat pentru casa ta',
        'text' => 'Design personalizat, materiale premium și execuție proprie.',
        'label' => 'Vezi detalii',
        'url' => '/catalog',
        'theme' => 'dark',
      ],
      [
        'title' => 'Confort și stil în fiecare cameră',
        'text' => 'Colecții create pentru spații funcționale și elegante.',
        'label' => 'Calculează Costul',
        'url' => '/mobila-la-comanda',
        'theme' => 'light',
      ],
      [
        'title' => 'Proiectăm împreună fiecare detaliu',
        'text' => 'Consultanță, producție și montaj cu echipa INDART.',
        'label' => 'Vezi Portofoliu',
        'url' => '/portofoliu',
        'theme' => 'dark',
      ],
    ];

    $items = [];
    foreach ($slides as $index => $slide) {
      $items[] = ['entity' => $this->createSlideParagraph($slide, $mediaList[$index] ?? NULL)];
    }
    $block->set('field_slides', $items);
    $block->save();

    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ruSlides = [
      [
        'title' => 'Мебель на заказ для вашего дома',
        'text' => '[RU TODO] Текст слайдера из Wix.',
        'label' => 'Подробнее',
        'url' => '/ru/catalog',
        'theme' => 'dark',
      ],
      [
        'title' => 'Комфорт и стиль в каждой комнате',
        'text' => '[RU TODO] Текст слайдера из Wix.',
        'label' => 'Рассчитать стоимость',
        'url' => '/ru/mobila-la-comanda',
        'theme' => 'light',
      ],
      [
        'title' => 'Проектируем вместе каждую деталь',
        'text' => '[RU TODO] Текст слайдера из Wix.',
        'label' => 'Смотреть портфолио',
        'url' => '/ru/portofoliu',
        'theme' => 'dark',
      ],
    ];
    $ruItems = [];
    foreach ($ruSlides as $index => $slide) {
      $ruItems[] = ['entity' => $this->createSlideParagraph($slide, $mediaList[$index] ?? NULL, 'ru')];
    }
    $ru->set('field_slides', $ruItems);
    $ru->save();
  }

  private function seedUspIconGridBlock(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $existing = $storage->loadByProperties([
      'type' => 'icon_grid',
      'info' => 'Homepage USP row',
      'langcode' => 'ro',
    ]);
    $block = $existing ? reset($existing) : BlockContent::create([
      'type' => 'icon_grid',
      'langcode' => 'ro',
      'info' => 'Homepage USP row',
      'status' => 1,
    ]);

    $items = [
      ['title' => '20 de ani de experiență', 'text' => ''], 
      ['title' => 'Producție proprie', 'text' => ''],
      ['title' => 'Libertate în design', 'text' => ''],
      ['title' => 'Garanție și service', 'text' => ''],
    ];
    $icons = $this->createImageMediaListFromSlug('/', 4, 'USP icon');
    $paragraphs = [];
    foreach ($items as $index => $item) {
      $paragraphs[] = ['entity' => $this->createIconItemParagraph($item, $icons[$index] ?? NULL)];
    }

    $block->set('field_icon_variant', 'usp_row');
    $block->set('field_icon_heading', '');
    $block->set('field_icon_intro', '');
    $block->set('field_icon_items', $paragraphs);
    $block->save();

    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ruItems = [
      ['title' => '20 лет опыта', 'text' => ''],
      ['title' => 'Собственное производство', 'text' => ''],
      ['title' => 'Свобода дизайна', 'text' => ''],
      ['title' => 'Гарантия и сервис', 'text' => ''],
    ];
    $ruParagraphs = [];
    foreach ($ruItems as $index => $item) {
      $ruParagraphs[] = ['entity' => $this->createIconItemParagraph($item, $icons[$index] ?? NULL, 'ru')];
    }
    $ru->set('field_icon_variant', 'usp_row');
    $ru->set('field_icon_heading', '');
    $ru->set('field_icon_intro', '');
    $ru->set('field_icon_items', $ruParagraphs);
    $ru->save();
  }

  private function seedWhyUsIconGridBlock(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $existing = $storage->loadByProperties([
      'type' => 'icon_grid',
      'info' => 'Homepage why us',
      'langcode' => 'ro',
    ]);
    $block = $existing ? reset($existing) : BlockContent::create([
      'type' => 'icon_grid',
      'langcode' => 'ro',
      'info' => 'Homepage why us',
      'status' => 1,
    ]);

    $items = [
      ['title' => 'Design personalizat', 'text' => 'Soluții adaptate spațiului și stilului tău.'],
      ['title' => 'Materiale premium', 'text' => 'Selectăm materiale rezistente și elegante.'],
      ['title' => 'Execuție locală', 'text' => 'Producție proprie cu control complet al calității.'],
      ['title' => 'Termene clare', 'text' => 'Planificare transparentă de la proiect la montaj.'],
      ['title' => 'Montaj profesionist', 'text' => 'Echipa noastră asigură instalarea corectă.'],
      ['title' => 'Suport post-vânzare', 'text' => 'Garanție și asistență după livrare.'],
    ];
    $icons = $this->createImageMediaListFromSlug('/blank-9', 6, 'Why us icon');
    $paragraphs = [];
    foreach ($items as $index => $item) {
      $paragraphs[] = ['entity' => $this->createIconItemParagraph($item, $icons[$index] ?? NULL)];
    }

    $block->set('field_icon_variant', 'why_us_grid');
    $block->set('field_icon_heading', 'DE CE NE ALEG');
    $block->set('field_icon_intro', 'Punem accent pe calitate, comunicare și rezultate măsurabile pentru fiecare proiect.');
    $block->set('field_icon_items', $paragraphs);
    $block->save();

    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ruItems = [
      ['title' => 'Индивидуальный дизайн', 'text' => '[RU TODO] Описание преимущества.'],
      ['title' => 'Премиальные материалы', 'text' => '[RU TODO] Описание преимущества.'],
      ['title' => 'Собственное производство', 'text' => '[RU TODO] Описание преимущества.'],
      ['title' => 'Четкие сроки', 'text' => '[RU TODO] Описание преимущества.'],
      ['title' => 'Профессиональный монтаж', 'text' => '[RU TODO] Описание преимущества.'],
      ['title' => 'Поддержка после продажи', 'text' => '[RU TODO] Описание преимущества.'],
    ];
    $ruParagraphs = [];
    foreach ($ruItems as $index => $item) {
      $ruParagraphs[] = ['entity' => $this->createIconItemParagraph($item, $icons[$index] ?? NULL, 'ru')];
    }
    $ru->set('field_icon_variant', 'why_us_grid');
    $ru->set('field_icon_heading', 'ПОЧЕМУ ВЫБИРАЮТ НАС');
    $ru->set('field_icon_intro', '[RU TODO] Вступительный текст из Wix.');
    $ru->set('field_icon_items', $ruParagraphs);
    $ru->save();
  }

  private function createSlideParagraph(array $slide, ?Media $media, string $langcode = 'ro'): Paragraph {
    $paragraph = Paragraph::create([
      'type' => 'slide',
      'langcode' => $langcode,
      'field_slide_title' => $slide['title'],
      'field_slide_text' => $slide['text'],
      'field_slide_theme' => $slide['theme'],
      'field_slide_link' => [
        'uri' => 'internal:' . $slide['url'],
        'title' => $slide['label'],
      ],
    ]);
    if ($media) {
      $paragraph->set('field_slide_image', ['target_id' => $media->id()]);
    }
    $paragraph->save();
    return $paragraph;
  }

  private function createIconItemParagraph(array $item, ?Media $media, string $langcode = 'ro'): Paragraph {
    $paragraph = Paragraph::create([
      'type' => 'icon_item',
      'langcode' => $langcode,
      'field_icon_title' => $item['title'],
      'field_icon_text' => $item['text'],
    ]);
    if ($media) {
      $paragraph->set('field_icon_media', ['target_id' => $media->id()]);
    }
    $paragraph->save();
    return $paragraph;
  }

  private function createSpecRow(string $label, string $value): Paragraph {
    $paragraph = Paragraph::create([
      'type' => 'spec_row',
      'langcode' => 'ro',
      'field_label' => $label,
      'field_value' => $value,
    ]);
    $paragraph->save();

    $ru = $paragraph->addTranslation('ru', [
      'field_label' => '[RU TODO] ' . $label,
      'field_value' => '[RU TODO] ' . $value,
    ]);
    $ru->save();
    return $paragraph;
  }

  private function createVariant(
    string $name,
    string $dimensions,
    string $price,
    string $oldPrice,
    string $erpCode,
    string $slug,
  ): Paragraph {
    $paragraph = Paragraph::create([
      'type' => 'product_variant',
      'langcode' => 'ro',
      'field_name' => $name,
      'field_dimensions' => $dimensions,
      'field_price' => $price,
      'field_old_price' => $oldPrice,
      'field_erp_item_code' => $erpCode,
    ]);

    $image = $this->createImageMediaFromSlug($slug, $name . ' variant');
    if ($image) {
      $paragraph->set('field_image', ['target_id' => $image->id()]);
    }
    $paragraph->save();

    $ru = $paragraph->addTranslation('ru', [
      'field_name' => '[RU TODO] ' . $name,
      'field_dimensions' => '[RU TODO] ' . $dimensions,
    ]);
    $ru->save();
    return $paragraph;
  }

  private function loadOrCreateTerm(string $vid, string $name): Term {
    $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $existing = $storage->loadByProperties(['vid' => $vid, 'name' => $name, 'langcode' => 'ro']);
    if ($existing) {
      return reset($existing);
    }
    return Term::create([
      'vid' => $vid,
      'langcode' => 'ro',
      'name' => $name,
      'status' => 1,
    ]);
  }

  private function loadOrCreateNode(string $bundle, string $title): Node {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $existing = $storage->loadByProperties(['type' => $bundle, 'title' => $title, 'langcode' => 'ro']);
    if ($existing) {
      return reset($existing);
    }
    return Node::create([
      'type' => $bundle,
      'langcode' => 'ro',
      'title' => $title,
      'status' => 1,
    ]);
  }

  private function loadMediaIndex(): array {
    $path = DRUPAL_ROOT . '/../capture/media.json';
    if (!is_file($path)) {
      return [];
    }
    $json = json_decode((string) file_get_contents($path), TRUE);
    return is_array($json) ? $json : [];
  }

  private function applyDeterministicNodeTimestamps(Node $node, int $offset): void {
    $timestamp = self::BASE_TIMESTAMP + $offset;
    $node->setCreatedTime($timestamp);
    $node->setChangedTime($timestamp);
  }

  private function createImageMediaFromSlug(string $slug, string $alt): ?Media {
    $items = $this->findMediaBySlug($slug, 1);
    if (!$items) {
      return NULL;
    }
    return $this->createImageMediaFromLocalPath((string) $items[0]['localPath'], $alt);
  }

  private function createImageMediaListFromSlug(string $slug, int $limit, string $alt): array {
    $items = $this->findMediaBySlug($slug, $limit);
    $list = [];
    foreach ($items as $item) {
      $media = $this->createImageMediaFromLocalPath((string) ($item['localPath'] ?? ''), $alt);
      if ($media) {
        $list[] = $media;
      }
    }
    return $list;
  }

  private function findMediaBySlug(string $slug, int $limit): array {
    $matches = [];
    foreach ($this->mediaIndex as $entry) {
      if (!is_array($entry) || ($entry['manual'] ?? FALSE) || empty($entry['localPath'])) {
        continue;
      }
      if (empty($entry['width']) || empty($entry['height']) || $entry['width'] < 480 || $entry['height'] < 320) {
        continue;
      }
      foreach (($entry['pages'] ?? []) as $pageRef) {
        if (!is_array($pageRef) || ($pageRef['slug'] ?? '') !== $slug) {
          continue;
        }
        $matches[$entry['mediaId']] = $entry;
        break;
      }
      if (count($matches) >= $limit) {
        break;
      }
    }
    return array_values($matches);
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
    $existing = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
    if ($existing) {
      $file = reset($existing);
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

    $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
    $existingMedia = $mediaStorage->loadByProperties([
      'bundle' => 'image',
      'name' => 'Seed - ' . basename($relativePath),
      'langcode' => 'ro',
    ]);
    if ($existingMedia) {
      return reset($existingMedia);
    }

    $media = Media::create([
      'bundle' => 'image',
      'langcode' => 'ro',
      'name' => 'Seed - ' . basename($relativePath),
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

(new IndartSeedContent())->run();
print "Phase 2.5 seed content complete.\n";
