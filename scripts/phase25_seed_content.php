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
    $this->enforceFabricSwatchAltTranslations($fabrics);
    $this->seedFaqItems();
    $this->seedShowrooms();
    $this->seedInfoTabsBlock();
    $this->seedMarketingPages();

    require_once __DIR__ . '/seed/home_from_content.php';
    (new IndartHomeFromContentSeeder())->run();
    require_once __DIR__ . '/seed/mercury_homepage_from_content.php';
    (new IndartMercuryHomepageSeeder())->run();
    $this->normalizeProductCategoryAssignments();

    if (function_exists("indart_site_rebuild_translation_todo")) {
      indart_site_rebuild_translation_todo();
    }
  }

  private function seedCategories(): array {
    $definitions = [
      [
        'name' => 'Mobilier tapițat',
        'ru_name' => 'Мягкая мебель',
        'card_media_id' => '362318_40c1586869654b079e9fd7e94bf7fe3c~mv2.png',
        'subtitle' => 'CANAPELE EXTENSIBILE, MODULARE, LAUNGE',
        'ru_subtitle' => 'РАСКЛАДНЫЕ И МОДУЛЬНЫЕ ДИВАНЫ, ЛАУНЖ',
        'tagline' => 'canapele extensibile, colțare, lounge...',
        'ru_tagline' => 'раскладные диваны, угловые модели, lounge...',
        'show_on_home' => TRUE,
      ],
      [
        'name' => 'Dormitor',
        'ru_name' => 'Спальня',
        'card_media_id' => '362318_1308a2aecd554841bf37f57b627ec7cd~mv2.png',
        'subtitle' => 'PATURI, SALTELE, SETURI, DULAPURI',
        'ru_subtitle' => 'КРОВАТИ, МАТРАСЫ, ГАРНИТУРЫ, ШКАФЫ',
        'tagline' => 'paturi, saltele, seturi complete...',
        'ru_tagline' => 'кровати, матрасы, готовые комплекты...',
        'show_on_home' => TRUE,
      ],
      ['name' => 'Dulapuri', 'ru_name' => 'Шкафы', 'card_media_id' => '362318_4958beb33bf740d09259a139f1355240~mv2.jpeg', 'subtitle' => 'DULAPURI CU UȘI GLISANTE, DRESSING-URI', 'ru_subtitle' => 'ШКАФЫ-КУПЕ И ГАРДЕРОБНЫЕ', 'tagline' => 'dulapuri pe comandă, compartimentare personalizată...', 'ru_tagline' => 'шкафы на заказ, персональная компоновка...', 'show_on_home' => TRUE],
      ['name' => 'Mobilier living', 'ru_name' => 'Мебель для гостиной', 'card_media_id' => '362318_3042fae7f12e4d3d9c290e0c2acb533c~mv2.jpeg', 'subtitle' => 'COMODE ȘI SISTEME TV', 'ru_subtitle' => 'КОМОДЫ И ТВ-ЗОНЫ', 'tagline' => 'comode, vitrine, soluții TV...', 'ru_tagline' => 'комоды, витрины, ТВ-решения...', 'show_on_home' => TRUE],
      ['name' => 'Home office', 'ru_name' => 'Домашний офис', 'card_media_id' => '362318_0e5c06b66b744e25bf21cfcfc80c224e~mv2.jpeg', 'subtitle' => 'BIROURI, BIBLIOTECI, MOBILIER DE STOCARE', 'ru_subtitle' => 'СТОЛЫ, БИБЛИОТЕКИ, СИСТЕМЫ ХРАНЕНИЯ', 'tagline' => 'spații de lucru ergonomice pentru acasă...', 'ru_tagline' => 'эргономичные рабочие зоны для дома...', 'show_on_home' => TRUE],
      ['name' => 'Mobilier comercial', 'ru_name' => 'Коммерческая мебель', 'card_media_id' => '362318_0d63de99f995457e9630adf4cafdc67e~mv2.png', 'subtitle' => 'MOBILIER DE BIROU: MESE, DULAPURI', 'ru_subtitle' => 'ОФИСНАЯ МЕБЕЛЬ: СТОЛЫ, ШКАФЫ', 'tagline' => 'cabinete, zone de recepție, soluții HORECA...', 'ru_tagline' => 'офисы, зоны ресепшн, решения HORECA...', 'show_on_home' => TRUE],
      ['name' => 'Bucătării', 'ru_name' => 'Кухни', 'subtitle' => '', 'ru_subtitle' => '', 'tagline' => '', 'ru_tagline' => '', 'show_on_home' => FALSE],
      ['name' => 'Camera copiilor', 'ru_name' => 'Детская комната', 'subtitle' => '', 'ru_subtitle' => '', 'tagline' => '', 'ru_tagline' => '', 'show_on_home' => FALSE],
      ['name' => 'Hol de intrare', 'ru_name' => 'Прихожая', 'subtitle' => '', 'ru_subtitle' => '', 'tagline' => '', 'ru_tagline' => '', 'show_on_home' => FALSE],
    ];

    $terms = [];
    $weight = 0;
    foreach ($definitions as $definition) {
      $term = $this->loadOrCreateTerm('category', $definition['name']);
      $term->set('field_card_subtitle', $definition['subtitle']);
      $term->set('field_card_tagline', $definition['tagline']);
      $term->set('field_intro', [
        'value' => '<p>Descoperă selecția INDART și alege categoria potrivită pentru spațiul tău.</p>',
        'format' => 'basic_html',
      ]);
      $term->set('field_show_on_home', (int) $definition['show_on_home']);
      $term->setWeight($weight++);

      $imageMedia = !empty($definition['card_media_id'])
        ? $this->createImageMediaFromMediaId((string) $definition['card_media_id'], $definition['name'])
        : NULL;
      if ($imageMedia) {
        $term->set('field_card_image', ['target_id' => $imageMedia->id()]);
      }
      $term->save();

      $translation = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $translation->setName($definition['ru_name']);
      $translation->set('field_card_subtitle', (string) ($definition['ru_subtitle'] ?? ''));
      $translation->set('field_card_tagline', (string) ($definition['ru_tagline'] ?? ''));
      $translation->set('field_intro', [
        'value' => '<p>Ознакомьтесь с ассортиментом INDART и выберите категорию для вашего интерьера.</p>',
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
        'martindale' => 80000,
        'colors' => 15,
        'properties_ro' => [
          'Test Martindale: 80 000',
          'Tip: velur',
          'Hidrofugă',
          'Rezistență sporită',
          'Ușor de curățat',
          'Paletă bogată de culori: 15 variante',
        ],
        'properties_ru' => [
          'Тест Мартиндейла: 80 000',
          'Тип: велюр',
          'Водоотталкивающая',
          'Повышенная прочность',
          'Легко чистится',
          'Богатая палитра цветов: 15 вариантов',
        ],
        'swatch_names_ro' => [
          'Allure Light Grey',
          'Allure Beige',
          'Allure Latte',
          'Allure Grey',
          'Allure Graphite',
          'Allure Light Grey',
        ],
        'swatch_names_ru' => [
          'Allure светло-серый',
          'Allure бежевый',
          'Allure латте',
          'Allure серый',
          'Allure графит',
          'Allure светло-серый',
        ],
        'wix_ids' => [
          '3c9f72d3',
          'eaa350e2',
          '0fdf243e',
          '932d7d97',
          '88c4a198',
          '3c9f72d3',
        ],
      ],
      [
        'name' => 'Great',
        'type' => 'velur',
        'martindale' => 69998,
        'colors' => 12,
        'properties_ro' => [
          'Test Martindale: 69 998',
          'Tip: velur',
          'Hidrofugă',
          'Rezistență sporită',
          'Ușor de curățat',
          'Paletă bogată de culori: 12 variante',
        ],
        'properties_ru' => [
          'Тест Мартиндейла: 69 998',
          'Тип: велюр',
          'Водоотталкивающая',
          'Повышенная прочность',
          'Легко чистится',
          'Богатая палитра цветов: 12 вариантов',
        ],
        'swatch_names_ro' => [
          '',
          '',
          '',
          '',
          'Great Light Grey',
          '',
        ],
        'swatch_names_ru' => [
          '',
          '',
          '',
          '',
          'Great Light Grey',
          '',
        ],
        'wix_ids' => [
          'c4bc5f1d',
          '9f857634',
          '72ea3eeb',
          'cf020889',
          'c54a1679',
          '9f857634',
        ],
      ],
    ];

    $terms = [];
    foreach ($definitions as $definition) {
      $term = $this->loadOrCreateTerm('fabric_collection', $definition['name']);
      $term->set('field_martindale', $definition['martindale']);
      $term->set('field_fabric_type', $definition['type']);
      $term->set('field_colors_count', $definition['colors']);
      $term->set('field_properties', array_map(
        static fn(string $line): array => ['value' => $line],
        $definition['properties_ro']
      ));

      $swatchParagraphs = [];
      $existingSwatches = $term->hasField('field_swatches')
        ? array_values($term->get('field_swatches')->referencedEntities())
        : [];
      foreach ($definition['wix_ids'] as $index => $wixId) {
        $altRo = sprintf('%s, nuanța %d', $definition['name'], $index + 1);
        $altRu = sprintf('%s, оттенок %d', $definition['name'], $index + 1);
        $media = $this->createImageMediaFromWixAssetId((string) $wixId, $altRo, $altRu);
        if (!$media instanceof Media) {
          continue;
        }
        $existingParagraph = $existingSwatches[$index] ?? NULL;
        if (!$existingParagraph instanceof Paragraph || $existingParagraph->bundle() !== 'fabric_swatch') {
          $existingParagraph = NULL;
        }
        $swatchParagraphs[] = $this->upsertFabricSwatchParagraph(
          $existingParagraph,
          $media,
          (string) ($definition['swatch_names_ro'][$index] ?? ''),
          (string) ($definition['swatch_names_ru'][$index] ?? '')
        );
      }
      if ($swatchParagraphs) {
        $term->set('field_swatches', array_map(static function (Paragraph $swatch): array {
          return [
            'target_id' => (int) $swatch->id(),
            'target_revision_id' => (int) $swatch->getRevisionId(),
          ];
        }, $swatchParagraphs));
      }
      $term->save();

      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $ru->setName($definition['name']);
      $ru->set('field_properties', array_map(
        static fn(string $line): array => ['value' => $line],
        $definition['properties_ru']
      ));
      $ru->save();
      $terms[$definition['name']] = $term;
    }
    return $terms;
  }

  private function enforceFabricSwatchAltTranslations(array $fabrics): void {
    foreach ($fabrics as $name => $term) {
      if (!$term instanceof Term || !$term->hasField('field_swatches') || $term->get('field_swatches')->isEmpty()) {
        continue;
      }
      $index = 1;
      foreach ($term->get('field_swatches')->referencedEntities() as $swatchEntity) {
        $swatchMedia = NULL;
        if ($swatchEntity instanceof Paragraph && $swatchEntity->hasField('field_media') && !$swatchEntity->get('field_media')->isEmpty()) {
          $swatchMedia = $swatchEntity->get('field_media')->entity;
        }
        elseif ($swatchEntity instanceof Media) {
          $swatchMedia = $swatchEntity;
        }
        if (!$swatchMedia instanceof Media) {
          continue;
        }
        $altRo = sprintf('%s, nuanța %d', $name, $index);
        $altRu = sprintf('%s, оттенок %d', $name, $index);
        $this->applyLocalizedImageAlt($swatchMedia, $altRo, $altRu);
        $index++;
      }
    }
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
    $projectCaptions = [
      ['ro_title' => 'Dormitor în tonuri calde', 'ro_desc' => 'Pat tapițat și dulap la comandă', 'ru_title' => 'Спальня в тёплых тонах', 'ru_desc' => 'Мягкая кровать и шкаф на заказ'],
      ['ro_title' => 'Living minimalist', 'ro_desc' => 'Zonă TV cu fronturi mate', 'ru_title' => 'Минималистичная гостиная', 'ru_desc' => 'ТВ-зона с матовыми фасадами'],
      ['ro_title' => 'Bucătărie cu insulă', 'ro_desc' => 'Blat compact, accesorii Blum', 'ru_title' => 'Кухня с островом', 'ru_desc' => 'Компакт-столешница, фурнитура Blum'],
      ['ro_title' => 'Dressing integrat', 'ro_desc' => 'Sistem de depozitare pe toată înălțimea', 'ru_title' => 'Встроенная гардеробная', 'ru_desc' => 'Система хранения во всю высоту'],
      ['ro_title' => 'Cameră pentru copii', 'ro_desc' => 'Pat, birou și dulap într-un singur proiect', 'ru_title' => 'Детская комната', 'ru_desc' => 'Кровать, стол и шкаф в одном проекте'],
      ['ro_title' => 'Hol de intrare', 'ro_desc' => 'Dulap cu uși glisante și oglindă', 'ru_title' => 'Прихожая', 'ru_desc' => 'Шкаф-купе с зеркалом'],
      ['ro_title' => 'Birou acasă', 'ro_desc' => 'Bibliotecă și masă de lucru din MDF', 'ru_title' => 'Домашний кабинет', 'ru_desc' => 'Стеллаж и рабочий стол из МДФ'],
      ['ro_title' => 'Prezentare video', 'ro_desc' => 'Proiect realizat, vedere de ansamblu', 'ru_title' => 'Видеообзор', 'ru_desc' => 'Реализованный проект, общий вид'],
      ['ro_title' => 'Spațiu comercial', 'ro_desc' => 'Mobilier pentru showroom', 'ru_title' => 'Коммерческое пространство', 'ru_desc' => 'Мебель для шоурума'],
      ['ro_title' => 'Dormitor modern', 'ro_desc' => 'Tăblie tapițată și noptiere suspendate', 'ru_title' => 'Современная спальня', 'ru_desc' => 'Мягкое изголовье и подвесные тумбы'],
      ['ro_title' => 'Bucătărie albă', 'ro_desc' => 'Fronturi lucioase, blat din piatră', 'ru_title' => 'Белая кухня', 'ru_desc' => 'Глянцевые фасады, каменная столешница'],
      ['ro_title' => 'Prezentare video', 'ro_desc' => 'Mobilier tapițat la comandă', 'ru_title' => 'Видеообзор', 'ru_desc' => 'Мягкая мебель на заказ'],
    ];

    $definitions = [
      [
        'title' => 'Dormitor modern',
        'ru_title' => 'Современная спальня',
        'category' => 'Dormitor',
        'image_urls' => [
          'https://static.wixstatic.com/media/8bb438_dbc34d8b0df546e3b720b14ff670ba83~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_f2d393d3ad61468890a2616c56fff0f5~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_e83d8cc28a044555b7672018983789a7~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_22ae62c08916403d955425d5e8c70a11~mv2.jpg',
        ],
      ],
      [
        'title' => 'Canapea modulară personalizată',
        'ru_title' => 'Индивидуальный модульный диван',
        'category' => 'Mobilier tapițat',
        'image_urls' => [
          'https://static.wixstatic.com/media/8bb438_189ac9d807b640ffbeca24c41d965bae~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_02133a81229f49e09dc4c20f107f1eb6~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_f7a5e921e855433896901546de91b43e~mv2.png',
          'https://static.wixstatic.com/media/8bb438_927f3e749a784536afbcdd81890e8064f003.jpg',
        ],
      ],
      [
        'title' => 'Dulap încorporat premium',
        'ru_title' => 'Премиальный встроенный шкаф',
        'category' => 'Dulapuri',
        'image_urls' => [
          'https://static.wixstatic.com/media/8bb438_31254b5ad37446c8949144e34adc2113~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_c9e1a83e7f7b43799dbe5a8d3fd81f0b~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_324d1f8b463e45d891b5de00c83989ad~mv2.jpg',
          'https://static.wixstatic.com/media/8bb438_f6bbdd3a41df4bcab09c7333855ba583f003.jpg',
        ],
      ],
    ];

    $nodes = [];
    $captionIndex = 0;
    $projectAltIndex = 1;
    foreach ($definitions as $index => $definition) {
      $node = $this->loadOrCreateNode('project', $definition['title']);
      $node->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $node->set('field_description', [
        'value' => 'Proiect realizat la comandă, adaptat dimensiunilor, stilului și nevoilor clientului.',
        'format' => 'basic_html',
      ]);
      $this->applyDeterministicNodeTimestamps($node, 100 + $index);

      $images = [];
      $projectAltRo = [];
      $projectAltRu = [];
      $projectImageCount = count($definition['image_urls'] ?? []);
      if ($projectImageCount === 0) {
        $projectImageCount = 3;
      }
      for ($imageIndex = 0; $imageIndex < $projectImageCount; $imageIndex++) {
        $projectAltRo[] = sprintf('Proiect realizat %d', $projectAltIndex);
        $projectAltRu[] = sprintf('Реализованный проект %d', $projectAltIndex);
        $projectAltIndex++;
      }
      $projectMedia = !empty($definition['image_urls'])
        ? $this->createImageMediaListFromRemoteUrlsWithLocalizedAlts($definition['image_urls'], $projectAltRo, $projectAltRu)
        : $this->createImageMediaListFromSlugWithLocalizedAlts('/', 3, $projectAltRo, $projectAltRu);
      foreach ($projectMedia as $media) {
        $caption = $projectCaptions[$captionIndex] ?? NULL;
        if (is_array($caption)) {
          $this->applyProjectCaption(
            $media,
            (string) ($caption['ro_title'] ?? ''),
            (string) ($caption['ro_desc'] ?? ''),
            (string) ($caption['ru_title'] ?? ''),
            (string) ($caption['ru_desc'] ?? '')
          );
        }
        $images[] = ['target_id' => $media->id()];
        $captionIndex++;
      }
      if ($images) {
        $node->set('field_images', $images);
      }

      $node->save();
      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($definition['ru_title']);
      $ru->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      if ($ru->hasField('field_images')) {
        $ru->set('field_images', $node->get('field_images')->getValue());
      }
      $ru->set('field_description', [
        'value' => 'Индивидуальный проект, выполненный с учетом размеров помещения, стиля и задач заказчика.',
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
        'kicker_ru' => 'Кровать',
        'lead_ro' => 'VENEZIA – acest pat elegant, cu efect de plutire, pe picioare înalte, combină designul modern și confortul maxim. Ușurința construcției conferă senzația de spațiu în dormitor, iar spătarul confortabil asigură o odihnă confortabilă. Picioarele înalte creează spațiu suplimentar sub pat, ceea ce simplifică curățenia — robotul aspirator trece cu ușurință sub pat, fără a lăsa niciun colț necurățat.',
        'lead_ru' => 'VENEZIA - элегантная кровать с эффектом парения на высоких ножках, сочетающая современный дизайн и максимальный комфорт. Легкость конструкции добавляет ощущение простора в спальне, а удобное изголовье обеспечивает комфортный отдых.',
        'price_note' => '*„Prețul afișat nu include salteaua.<br>Costul final poate varia în funcție de categoria de stofă selectată.”',
        'price_note_ru' => '*Указанная цена не включает матрас.<br>Итоговая стоимость может отличаться в зависимости от выбранной категории ткани.',
        'video_url' => 'https://www.youtube.com/watch?v=-wOMPvRvOks',
        'hero_image_url' => 'https://static.wixstatic.com/media/362318_570012a5f566476f8de6559be2666bbd~mv2.jpg',
        'hero_image_alt_ro' => '',
        'hero_image_alt_ru' => '',
        'gallery_urls' => [
          'https://static.wixstatic.com/media/362318_372663ebc2ad470d9e5797dbea2475a5~mv2.jpg',
          'https://static.wixstatic.com/media/362318_7094b6aa6bca4c42b22d5eca45234541~mv2.jpg',
          'https://static.wixstatic.com/media/362318_d6aaba88a83941b083d40bc7da64aff0~mv2.jpg',
        ],
        'gallery_alts_ro' => [
          'Patul Venezia, vedere din față',
          'Patul Venezia, vedere laterală',
          'Patul Venezia, detaliu tăblie',
        ],
        'gallery_alts_ru' => [
          'Кровать Venezia, вид спереди',
          'Кровать Venezia, вид сбоку',
          'Кровать Venezia, деталь изголовья',
        ],
        'interior_urls' => [
          'https://static.wixstatic.com/media/362318_b6fd8ecc7b164e1fb999664bcd89d7fa~mv2.jpg',
          'https://static.wixstatic.com/media/362318_acd375ad8d8a41ee9222213d303f4af4~mv2.jpg',
          'https://static.wixstatic.com/media/362318_18c4e5d841444219ab297f979e24ce98~mv2.jpg',
          'https://static.wixstatic.com/media/362318_570012a5f566476f8de6559be2666bbd~mv2.jpg',
        ],
        'interior_alts_ro' => [
          'Patul Venezia în dormitor, vedere generală',
          'Patul Venezia în dormitor, vedere laterală',
          'Patul Venezia în dormitor, detaliu tapițerie',
          'Patul Venezia în dormitor, compoziție completă',
        ],
        'interior_alts_ru' => [
          'Кровать Venezia в спальне, общий вид',
          'Кровать Venezia в спальне, вид сбоку',
          'Кровать Venezia в спальне, деталь обивки',
          'Кровать Venezia в спальне, полный ракурс',
        ],
        'variant_image_url' => 'https://static.wixstatic.com/media/362318_7094b6aa6bca4c42b22d5eca45234541~mv2.jpg',
        'variant_image_alt_ro' => 'Patul Venezia, variantă de dimensiune',
        'variant_image_alt_ru' => 'Кровать Venezia, размерный вариант',
      ],
      [
        'title' => 'Pat Z',
        'slug' => '/catalog/mobilă-pentru-dormitor/pat-z',
        'category' => 'Dormitor',
        'kicker' => 'Patul',
        'kicker_ru' => 'Кровать',
        'lead_ro' => 'Patul Z are o siluetă minimalistă, proporții echilibrate și o construcție solidă, gândită pentru utilizare zilnică. Tăblia confortabilă și materialele atent selectate oferă un plus de funcționalitate și rafinament în orice dormitor.',
        'lead_ru' => 'Кровать Z сочетает минималистичный силуэт, сбалансированные пропорции и надежную конструкцию для ежедневного использования. Удобное изголовье и тщательно подобранные материалы добавляют функциональность и элегантность спальне.',
        'price_note' => 'Prețul poate varia în funcție de dimensiuni.',
        'price_note_ru' => 'Цена может отличаться в зависимости от размеров.',
        'video_url' => '',
      ],
      [
        'title' => 'Dulap Basic',
        'slug' => '/catalog/mobilier-tapițat/pat-veneția-1',
        'category' => 'Dulapuri',
        'kicker' => 'Dulap',
        'kicker_ru' => 'Шкаф',
        'lead_ro' => 'Dulapul Basic este conceput pentru depozitare eficientă, cu compartimentare flexibilă și fronturi curate, ușor de integrat în interioare moderne. Configurația poate fi ajustată în funcție de spațiu și de modul de utilizare.',
        'lead_ru' => 'Шкаф Basic создан для эффективного хранения: гибкое внутреннее наполнение и лаконичные фасады легко вписываются в современные интерьеры. Конфигурацию можно адаптировать под размеры и сценарий использования.',
        'price_note' => 'Configurațiile speciale se calculează separat.',
        'price_note_ru' => 'Специальные конфигурации рассчитываются отдельно.',
        'video_url' => '',
      ],
    ];

    foreach ($definitions as $index => $definition) {
      $node = $this->loadOrCreateNode('product', $definition['title']);
      $node->set('field_category', ['target_id' => $categories[$definition['category']]->id()]);
      $node->set('field_kicker', $definition['kicker']);
      $leadValue = '<p>' . $definition['lead_ro'] . '</p>';
      if ($node->hasField('field_lead')) {
        $node->set('field_lead', [
          'value' => $leadValue,
          'format' => 'basic_html',
        ]);
      }
      if ($node->hasField('field_intro')) {
        $node->set('field_intro', [
          'value' => $leadValue,
          'format' => 'basic_html',
        ]);
      }
      $this->applyDeterministicNodeTimestamps($node, 200 + $index);
      $node->set('field_price_note', $definition['price_note']);

      $gallery = [];
      $galleryMedia = !empty($definition['gallery_urls'])
        ? $this->createImageMediaListFromRemoteUrlsWithLocalizedAlts(
          $definition['gallery_urls'],
          $definition['gallery_alts_ro'] ?? [],
          $definition['gallery_alts_ru'] ?? []
        )
        : $this->createImageMediaListFromSlug($definition['slug'], 8, $definition['title']);
      foreach ($galleryMedia as $media) {
        $gallery[] = ['target_id' => $media->id()];
      }
      if ($gallery) {
        $node->set('field_gallery', $gallery);
        if ($node->hasField('field_hero_image')) {
          $node->set('field_hero_image', $gallery[0]);
        }
      }
      if ($node->hasField('field_hero_image') && !empty($definition['hero_image_url'])) {
        $heroMedia = $this->createImageMediaFromRemoteUrl(
          (string) $definition['hero_image_url'],
          (string) ($definition['hero_image_alt_ro'] ?? ''),
          (string) ($definition['hero_image_alt_ru'] ?? '')
        );
        if ($heroMedia) {
          if ($definition['title'] === 'Venezia') {
            $this->applyMediaFocalPoint($heroMedia, 50, 71);
          }
          $node->set('field_hero_image', ['target_id' => $heroMedia->id()]);
        }
      }

      $interior = [];
      $interiorMedia = !empty($definition['interior_urls'])
        ? $this->createImageMediaListFromRemoteUrlsWithLocalizedAlts(
          $definition['interior_urls'],
          $definition['interior_alts_ro'] ?? [],
          $definition['interior_alts_ru'] ?? []
        )
        : $this->createImageMediaListFromSlug('/blank-9', 4, $definition['title'] . ' interior');
      foreach ($interiorMedia as $media) {
        $interior[] = ['target_id' => $media->id()];
      }
      if ($interior) {
        $node->set('field_interior_gallery', $interior);
      }
      if ($node->hasField('field_video') && !empty($definition['video_url'])) {
        $videoMedia = $this->createRemoteVideoMedia((string) $definition['video_url'], $definition['title'] . ' video');
        if ($videoMedia) {
          $node->set('field_video', ['target_id' => $videoMedia->id()]);
        }
      }

      $specs = [];
      if ($definition['title'] === 'Venezia') {
        $specData = [
          ['Lungime', '2200', 'Длина', '2200', 0],
          ['Lățime', '1500, 1700, 1900', 'Ширина', '1500, 1700, 1900', 1],
          ['Înălțime', '1200', 'Высота', '1200', 0],
          ['Loc de dormit', '1400 x 2000, 1600 x 2000, 1800 x 2000', 'Спальное место', '1400 x 2000, 1600 x 2000, 1800 x 2000', 1],
          ['Ladă de depozitare', 'nu', 'Ящик для хранения', 'нет', 0],
          ['Picioare', 'h 170 mm, metal', 'Ножки', 'h 170 мм, металл', 0],
          ['Bază', 'grilaj ortopedic', 'Основание', 'ортопедическое основание', 0],
          ['Cadru', 'combinat, metal, lemn', 'Каркас', 'комбинированный, металл, дерево', 0],
          ['Umplutură', 'PPU, sintepon', 'Наполнение', 'ППУ, синтепон', 0],
        ];
      }
      else {
        $specData = [
          ['Material', 'PAL + MDF', 'Материал', 'ЛДСП + МДФ', 0],
          ['Garanție', '24 luni', 'Гарантия', '24 месяца', 0],
          ['Termen de producție', '30-45 zile', 'Срок производства', '30-45 дней', 0],
        ];
      }
      foreach ($specData as [$label, $value, $labelRu, $valueRu, $defaultIndex]) {
        $specs[] = ['entity' => $this->createSpecRow($label, $value, (string) $labelRu, (string) $valueRu, (int) $defaultIndex)];
      }
      $node->set('field_specs', $specs);

      $variants = [];
      if ($definition['title'] === 'Venezia') {
        $variantImage = (string) ($definition['variant_image_url'] ?? '');
        $variants[] = ['entity' => $this->createVariant('Venezia 1.2', '1200 x 2000 x 1200', '27000', '', 'VNZ12', $definition['slug'], 'Venezia 1.2', '1200 x 2000 x 1200', $variantImage, (string) ($definition['variant_image_alt_ro'] ?? ''), (string) ($definition['variant_image_alt_ru'] ?? ''))];
        $variants[] = ['entity' => $this->createVariant('Venezia 1.4', '1400 x 2000 x 1200', '20990', '24690', 'VNZ14', $definition['slug'], 'Venezia 1.4', '1400 x 2000 x 1200', $variantImage, (string) ($definition['variant_image_alt_ro'] ?? ''), (string) ($definition['variant_image_alt_ru'] ?? ''))];
        $variants[] = ['entity' => $this->createVariant('Venezia 1.6', '1600 x 2000 x 1200', '20990', '', 'VNZ16', $definition['slug'], 'Venezia 1.6', '1600 x 2000 x 1200', $variantImage, (string) ($definition['variant_image_alt_ro'] ?? ''), (string) ($definition['variant_image_alt_ru'] ?? ''))];
        $variants[] = ['entity' => $this->createVariant('Venezia 1.8', '1800 x 2000 x 1200', '20990', '', 'VNZ18', $definition['slug'], 'Venezia 1.8', '1800 x 2000 x 1200', $variantImage, (string) ($definition['variant_image_alt_ro'] ?? ''), (string) ($definition['variant_image_alt_ru'] ?? ''))];
      }
      else {
        $variants[] = ['entity' => $this->createVariant('Standard', '1600 x 2000', '15000', '17000', 'ERP-VEN-STD', $definition['slug'], 'Стандарт', '1600 x 2000')];
        $variants[] = ['entity' => $this->createVariant('King', '1800 x 2000', '17000', '19500', 'ERP-VEN-KNG', $definition['slug'], 'King', '1800 x 2000')];
      }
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
      $ru->set('field_kicker', $definition['kicker_ru']);
      if ($ru->hasField('field_specs')) {
        $ru->set('field_specs', $node->get('field_specs')->getValue());
      }
      if ($ru->hasField('field_variants')) {
        $ru->set('field_variants', $node->get('field_variants')->getValue());
      }
      $leadRu = '<p>' . $definition['lead_ru'] . '</p>';
      if ($ru->hasField('field_lead')) {
        $ru->set('field_lead', [
          'value' => $leadRu,
          'format' => 'basic_html',
        ]);
      }
      if ($ru->hasField('field_intro')) {
        $ru->set('field_intro', [
          'value' => $leadRu,
          'format' => 'basic_html',
        ]);
      }
      $ru->set('field_price_note', $definition['price_note_ru']);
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
      ['Cum se face măsurarea?', 'Măsurarea se face la locație de către specialistul INDART.', 'Как проходит замер?', 'Замер выполняет специалист INDART непосредственно на объекте.'],
      ['Care este termenul de producție?', 'Termenul mediu este 30-45 zile, în funcție de complexitate.', 'Какой срок производства?', 'Средний срок производства составляет 30-45 дней в зависимости от сложности проекта.'],
      ['Oferiți garanție?', 'Da, oferim garanție și service conform contractului.', 'Предоставляете ли гарантию?', 'Да, мы предоставляем гарантию и сервис в соответствии с договором.'],
    ];

    $weight = 0;
    foreach ($items as $index => [$question, $answer, $questionRu, $answerRu]) {
      $node = $this->loadOrCreateNode('faq', $question);
      $node->set('field_answer', ['value' => '<p>' . $answer . '</p>', 'format' => 'basic_html']);
      $node->set('field_faq_group', ['target_id' => $group->id()]);
      $node->set('field_weight', $weight++);
      $this->applyDeterministicNodeTimestamps($node, 300 + $index);
      $node->save();

      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($questionRu);
      $ru->set('field_faq_group', ['target_id' => $group->id()]);
      $ru->set('field_answer', ['value' => '<p>' . $answerRu . '</p>', 'format' => 'basic_html']);
      $ru->save();
    }
  }

  private function seedShowrooms(): void {
    $showrooms = [
      [
        'title' => 'Showroom Chișinău Centru',
        'address' => 'Chișinău, str. Miron Costin, 7',
        'address_ru' => 'Кишинёв, ул. Мирон Костин, 7',
        'geo' => 'https://maps.google.com/?q=Chisinau',
        'phones' => ['+37360000001'],
        'emails' => ['showroom1@indart.md'],
      ],
      [
        'title' => 'Showroom Chișinău Botanica',
        'address' => 'Chișinău, bd. Dacia, 58/12',
        'address_ru' => 'Кишинёв, бул. Дачия, 58/12',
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
      $ru->set('field_address', ['value' => '<p>' . $item['address_ru'] . '</p>', 'format' => 'basic_html']);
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
      'value' => '<h3>Modalități de plată INDART</h3><div><p>Prețurile afișate includ TVA. Fără comisioane ascunse.</p><ul><li>Card bancar online.</li><li>Numerar: achitați la primirea produselor finite (curier) sau în showroom-urile noastre.</li><li>Terminal POS: plată cu cardul direct în showroom.</li><li>Transfer bancar: opțiune pentru persoane juridice (oferim pachet complet de documente) și plăți prin internet banking.</li><li>Plată în rate: achiziționați acum prin sistemele băncilor noastre partenere.</li></ul><p>Aveți nevoie de detalii? Contactați managerii noștri pentru informații despre rate sau comenzi speciale la: <a href="tel:+37367200700">067 200 700</a></p></div>',
      'format' => 'basic_html',
    ]);
    $block->set('field_delivery', [
      'value' => '<h3>Livrare INDART</h3><div><p>Tarife:</p><ul><li>Chișinău: 300 MDL (gratuit pentru comenzi peste 20 000 MDL).</li><li>Restul țării: de la 300 MDL + 4 MDL/km.</li><li>Ridicare la etaj: 10 MDL / etaj.</li><li>La comandă: calcul individual în funcție de complexitate.</li><li>Ridicare personală: gratuit din depozitul nostru.</li></ul><p>Termene: 1–3 zile lucrătoare pentru produsele în stoc; conform contractului pentru cele la comandă.</p><p>Cum livrăm:</p><ul><li>Managerul vă contactează cu 1–2 ore înainte de sosire.</li><li>Recepție: vă rugăm să inspectați produsul la primire. Defectele trebuie consemnate în procesul-verbal înainte de semnare.</li><li>Indicați adresa exactă și un punct de reper pentru o livrare eficientă.</li></ul></div>',
      'format' => 'basic_html',
    ]);
    $block->set('field_assembly', [
      'value' => '<h3>Montaj profesionist asigurat de echipa INDART</h3><div><ul><li>Garanția calității: specialiștii noștri cunosc în detaliu structura mobilierului INDART, prevenind orice eroare de asamblare sau deteriorare a feroneriei.</li><li>Servicii „la cheie”: asamblare, instalare, reglarea fronturilor și evacuarea ambalajelor.</li><li>Costuri: de regulă, 400 lei. Suma exactă va fi confirmată de manager la plasarea comenzii.</li><li>Siguranță: oferim garanție oficială pentru toate lucrările de montaj efectuate.</li></ul><p>Garanție de 24 de luni pentru produs.</p></div>',
      'format' => 'basic_html',
    ]);
    $block->save();

    $ru = $block->hasTranslation('ru') ? $block->getTranslation('ru') : $block->addTranslation('ru', []);
    $ru->set('info', 'Info tabs - Product defaults');
    $ru->set('field_payment', [
      'value' => '<p>Терминал POS: оплата картой прямо в шоуруме.</p><p>Рассрочка: покупайте сейчас через системы наших банков-партнеров.</p><p>Для индивидуальных проектов мы работаем поэтапно: аванс после утверждения проекта и финальная оплата при приемке изделия.</p>',
      'format' => 'basic_html',
    ]);
    $ru->set('field_delivery', [
      'value' => '<p>Мы понимаем, что мебель - это не маленькая посылка. Поэтому организовали доставку так, чтобы она была безопасной и предсказуемой.</p><p>Сроки доставки: готовая мебель - 1-3 рабочих дня после подтверждения оплаты; мебель на заказ - после завершения производства.</p><p>Доставка выполняется до входной двери, подъем на этаж обсуждается отдельно в зависимости от объема и доступа.</p>',
      'format' => 'basic_html',
    ]);
    $ru->set('field_assembly', [
      'value' => '<p>Монтаж предоставляется отдельно от доставки и выполняется нашей специализированной командой.</p><p>Сборка включает проверку геометрии и корректную фиксацию всех компонентов, чтобы изделие было полностью готово к эксплуатации.</p><p>Если монтаж не заказан, доставка включает только передачу продукции.</p>',
      'format' => 'basic_html',
    ]);
    $ru->save();
  }

  private function seedMarketingPages(): void {
    $pages = [
      ['type' => 'page', 'title' => 'Mobila la comanda', 'ru_title' => 'Мебель на заказ'],
      ['type' => 'page', 'title' => 'Despre noi', 'ru_title' => 'О нас'],
      ['type' => 'page', 'title' => 'Parteneriate B2B', 'ru_title' => 'Партнерство B2B'],
      ['type' => 'page', 'title' => 'Arhitecți & Designeri', 'ru_title' => 'Архитекторам и дизайнерам'],
      ['type' => 'page', 'title' => 'Bucataria la comanda', 'ru_title' => 'Кухня на заказ'],
      ['type' => 'page', 'title' => 'Paturi', 'ru_title' => 'Кровати'],
      ['type' => 'page', 'title' => 'Materiale pentru tapițerie', 'ru_title' => 'Материалы для обивки'],
      ['type' => 'basic_page', 'title' => 'Termeni și Condiții', 'ru_title' => 'Условия использования'],
      ['type' => 'basic_page', 'title' => 'Garanția', 'ru_title' => 'Гарантия'],
      ['type' => 'basic_page', 'title' => 'Plată', 'ru_title' => 'Оплата'],
      ['type' => 'basic_page', 'title' => 'Livrare', 'ru_title' => 'Доставка'],
      ['type' => 'basic_page', 'title' => 'FAQ', 'ru_title' => 'Вопросы и ответы'],
    ];

    foreach ($pages as $index => $page) {
      $node = $this->loadOrCreateNode($page['type'], $page['title']);
      if ($node->hasField('body')) {
        $node->set('body', [
          'value' => '<p>Conținutul paginii este pregătit pentru revizuire și completare finală împreună cu clientul.</p>',
          'format' => 'basic_html',
        ]);
      }
      $this->applyDeterministicNodeTimestamps($node, 500 + $index);
      $node->save();
      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($page['ru_title']);
      if ($ru->hasField('body')) {
        $ru->set('body', [
          'value' => '<p>Контент страницы подготовлен для финального согласования и дополнения вместе с клиентом.</p>',
          'format' => 'basic_html',
        ]);
      }
      $ru->save();
    }
  }

  private function seedHomepageBlocks(): void {
    // Replaced by scripts/seed/home_from_content.php.
  }

  private function seedHeroSliderBlock(): void {
    // Replaced by scripts/seed/home_from_content.php.
  }

  private function seedUspIconGridBlock(): void {
    // Replaced by scripts/seed/home_from_content.php.
  }

  private function seedWhyUsIconGridBlock(): void {
    // Replaced by scripts/seed/home_from_content.php.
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

  private function createSpecRow(string $label, string $value, string $labelRu, string $valueRu, int $defaultOptionIndex = 0): Paragraph {
    $paragraph = Paragraph::create([
      'type' => 'spec_row',
      'langcode' => 'ro',
      'field_label' => $label,
      'field_value' => $value,
    ]);
    if ($paragraph->hasField('field_default_option_index')) {
      $paragraph->set('field_default_option_index', $defaultOptionIndex);
    }
    $paragraph->save();

    $ru = $paragraph->addTranslation('ru', [
      'field_label' => $labelRu,
      'field_value' => $valueRu,
    ]);
    if ($ru->hasField('field_default_option_index')) {
      $ru->set('field_default_option_index', $defaultOptionIndex);
    }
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
    string $nameRu,
    string $dimensionsRu,
    string $imageUrl = '',
    string $imageAltRo = '',
    string $imageAltRu = '',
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

    $defaultAltRo = $imageAltRo !== '' ? $imageAltRo : ($name . ' variantă');
    $defaultAltRu = $imageAltRu !== '' ? $imageAltRu : ($nameRu . ' вариант');
    $image = $imageUrl !== ''
      ? $this->createImageMediaFromRemoteUrl($imageUrl, $defaultAltRo, $defaultAltRu)
      : $this->createImageMediaFromSlug($slug, $defaultAltRo, $defaultAltRu);
    if ($image) {
      $paragraph->set('field_image', ['target_id' => $image->id()]);
    }
    $paragraph->save();

    $ru = $paragraph->addTranslation('ru', [
      'field_name' => $nameRu,
      'field_dimensions' => $dimensionsRu,
    ]);
    $ru->save();
    return $paragraph;
  }

  private function normalizeProductCategoryAssignments(): void {
    $termStorage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $nodeStorage = \Drupal::entityTypeManager()->getStorage('node');
    $categoryMap = [
      'Venezia' => 'Mobilier tapițat',
      'Pat Z' => 'Dormitor',
      'Dulap Basic' => 'Dulapuri',
    ];

    foreach ($categoryMap as $productTitle => $categoryName) {
      $nodes = $nodeStorage->loadByProperties([
        'type' => 'product',
        'title' => $productTitle,
        'langcode' => 'ro',
      ]);
      $terms = $termStorage->loadByProperties([
        'vid' => 'category',
        'name' => $categoryName,
        'langcode' => 'ro',
      ]);
      $node = $nodes ? reset($nodes) : NULL;
      $term = $terms ? reset($terms) : NULL;
      if (!$node instanceof Node || !$term instanceof Term) {
        continue;
      }
      $node->set('field_category', ['target_id' => $term->id()]);
      $node->save();
      if ($node->hasTranslation('ru')) {
        $ru = $node->getTranslation('ru');
        $ru->set('field_category', ['target_id' => $term->id()]);
        $ru->save();
      }
    }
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

  private function createImageMediaFromSlug(string $slug, string $alt, ?string $altRu = NULL): ?Media {
    $items = $this->findMediaBySlug($slug, 1);
    if (!$items) {
      return NULL;
    }
    return $this->createImageMediaFromIndexEntry((array) $items[0], $alt, $altRu);
  }

  private function createImageMediaListFromSlug(string $slug, int $limit, string $alt, ?string $altRu = NULL): array {
    $items = $this->findMediaBySlug($slug, $limit);
    $list = [];
    foreach ($items as $item) {
      $media = $this->createImageMediaFromIndexEntry((array) $item, $alt, $altRu);
      if ($media) {
        $list[] = $media;
      }
    }
    return $list;
  }

  private function createImageMediaListFromSlugWithLocalizedAlts(string $slug, int $limit, array $altRo, array $altRu = []): array {
    $items = $this->findMediaBySlug($slug, $limit);
    $list = [];
    foreach ($items as $index => $item) {
      $resolvedRo = $this->resolveLocalizedAlt($altRo, $index, '');
      $resolvedRu = $this->resolveLocalizedAlt($altRu, $index, $resolvedRo);
      $media = $this->createImageMediaFromIndexEntry((array) $item, $resolvedRo, $resolvedRu);
      if ($media) {
        $list[] = $media;
      }
    }
    return $list;
  }

  private function createImageMediaFromMediaId(string $mediaId, string $alt, ?string $altRu = NULL): ?Media {
    foreach ($this->mediaIndex as $entry) {
      if (!is_array($entry) || ($entry['mediaId'] ?? '') !== $mediaId) {
        continue;
      }
      return $this->createImageMediaFromIndexEntry($entry, $alt, $altRu);
    }
    return NULL;
  }

  private function createImageMediaFromIndexEntry(array $entry, string $alt, ?string $altRu = NULL): ?Media {
    $localPath = trim((string) ($entry['localPath'] ?? ''));
    if ($localPath !== '') {
      $media = $this->createImageMediaFromLocalPath($localPath, $alt, $altRu);
      if ($media instanceof Media) {
        return $media;
      }
    }

    $originalUrl = trim((string) ($entry['originalUrl'] ?? ''));
    if ($originalUrl !== '') {
      $media = $this->createImageMediaFromRemoteUrl($originalUrl, $alt, $altRu);
      if ($media instanceof Media) {
        return $media;
      }
    }

    return NULL;
  }

  private function createImageMediaFromWixAssetId(string $assetId, string $alt, ?string $altRu = NULL): ?Media {
    $assetId = trim($assetId);
    if ($assetId === '') {
      return NULL;
    }
    $needle = '362318_' . $assetId;
    foreach ($this->mediaIndex as $entry) {
      if (!is_array($entry) || empty($entry['mediaId'])) {
        continue;
      }
      if (str_contains((string) $entry['mediaId'], $needle)) {
        $media = $this->createImageMediaFromIndexEntry($entry, $alt, $altRu);
        if ($media instanceof Media) {
          return $media;
        }
      }
    }

    foreach (['webp', 'jpg', 'jpeg', 'png'] as $extension) {
      $url = sprintf('https://static.wixstatic.com/media/362318_%s~mv2.%s', $assetId, $extension);
      $media = $this->createImageMediaFromRemoteUrl($url, $alt, $altRu);
      if ($media instanceof Media) {
        return $media;
      }
    }
    return NULL;
  }

  private function upsertFabricSwatchParagraph(?Paragraph $paragraph, Media $media, string $nameRo, string $nameRu): Paragraph {
    $paragraph = $paragraph instanceof Paragraph ? $paragraph : Paragraph::create([
      'type' => 'fabric_swatch',
      'langcode' => 'ro',
    ]);
    $paragraph->set('field_media', ['target_id' => $media->id()]);
    $paragraph->set('field_name', trim($nameRo));
    $paragraph->save();

    $ru = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru', []);
    $ru->set('field_name', trim($nameRu) !== '' ? trim($nameRu) : trim($nameRo));
    $ru->save();

    return $paragraph;
  }

  private function createImageMediaListFromMediaIds(array $mediaIds, string $alt): array {
    $list = [];
    foreach ($mediaIds as $mediaId) {
      $media = $this->createImageMediaFromMediaId((string) $mediaId, $alt);
      if ($media) {
        $list[] = $media;
      }
    }
    return $list;
  }

  private function createImageMediaListFromRemoteUrls(array $urls, string $alt, ?string $altRu = NULL): array {
    $list = [];
    foreach ($urls as $url) {
      $media = $this->createImageMediaFromRemoteUrl((string) $url, $alt, $altRu);
      if ($media) {
        $list[] = $media;
      }
    }
    return $list;
  }

  private function createImageMediaListFromRemoteUrlsWithLocalizedAlts(array $urls, array $altRo, array $altRu = []): array {
    $list = [];
    foreach ($urls as $index => $url) {
      $resolvedRo = $this->resolveLocalizedAlt($altRo, $index, '');
      $resolvedRu = $this->resolveLocalizedAlt($altRu, $index, $resolvedRo);
      $media = $this->createImageMediaFromRemoteUrl((string) $url, $resolvedRo, $resolvedRu);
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

  private function createImageMediaFromLocalPath(string $relativePath, string $alt, ?string $altRu = NULL): ?Media {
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
      $media = reset($existingMedia);
      if ($media instanceof Media) {
        $this->applyLocalizedImageAlt($media, $alt, $altRu);
      }
      return $media instanceof Media ? $media : NULL;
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
    $this->applyLocalizedImageAlt($media, $alt, $altRu);
    return $media;
  }

  private function createImageMediaFromRemoteUrl(string $url, string $alt, ?string $altRu = NULL): ?Media {
    $url = trim($url);
    if ($url === '') {
      return NULL;
    }
    $pathPart = (string) parse_url($url, PHP_URL_PATH);
    $basename = basename($pathPart ?: 'remote-image.jpg');
    $basename = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $basename) ?: 'remote-image.jpg';
    $filename = substr(sha1($url), 0, 12) . '-' . $basename;
    $uri = 'public://seed/' . $filename;

    $fileStorage = \Drupal::entityTypeManager()->getStorage('file');
    $existing = $fileStorage->loadByProperties(['uri' => $uri]);
    if ($existing) {
      $file = reset($existing);
    }
    else {
      try {
        $response = \Drupal::httpClient()->request('GET', $url, ['timeout' => 20, 'connect_timeout' => 10]);
      }
      catch (\Throwable) {
        return NULL;
      }
      if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
        return NULL;
      }
      $directory = dirname($uri);
      \Drupal::service('file_system')->prepareDirectory($directory, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
      file_put_contents(\Drupal::service('file_system')->realpath($uri), (string) $response->getBody());
      $file = File::create([
        'uri' => $uri,
        'status' => 1,
        'uid' => 1,
      ]);
      $file->save();
    }

    $mediaStorage = \Drupal::entityTypeManager()->getStorage('media');
    $mediaName = 'Seed - ' . $filename;
    $existingMedia = $mediaStorage->loadByProperties([
      'bundle' => 'image',
      'name' => $mediaName,
      'langcode' => 'ro',
    ]);
    if ($existingMedia) {
      $media = reset($existingMedia);
      if ($media instanceof Media) {
        $this->applyLocalizedImageAlt($media, $alt, $altRu);
      }
      return $media instanceof Media ? $media : NULL;
    }

    $media = Media::create([
      'bundle' => 'image',
      'langcode' => 'ro',
      'name' => $mediaName,
      'status' => 1,
      'field_media_image' => [
        'target_id' => $file->id(),
        'alt' => $alt,
      ],
    ]);
    $media->save();
    $this->applyLocalizedImageAlt($media, $alt, $altRu);
    return $media;
  }

  private function applyLocalizedImageAlt(Media $media, string $altRo, ?string $altRu = NULL): void {
    if (!$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
      return;
    }

    $updated = FALSE;
    $ro = $media->hasTranslation('ro') ? $media->getTranslation('ro') : $media;
    $roItem = $ro->get('field_media_image')->first();
    if ($roItem && (string) ($roItem->alt ?? '') !== $altRo) {
      $ro->set('field_media_image', [
        'target_id' => (int) $roItem->target_id,
        'alt' => $altRo,
      ]);
      $ro->save();
      $updated = TRUE;
    }

    if ($altRu !== NULL) {
      $ru = $media->hasTranslation('ru') ? $media->getTranslation('ru') : $media->addTranslation('ru', []);
      if (!$ru->hasField('field_media_image')) {
        return;
      }
      $ruItem = !$ru->get('field_media_image')->isEmpty() ? $ru->get('field_media_image')->first() : NULL;
      $targetId = (int) (($ruItem?->target_id) ?: ($roItem?->target_id) ?: 0);
      if ($targetId > 0 && ((string) ($ruItem?->alt ?? '') !== $altRu || !$ruItem)) {
        $ru->set('field_media_image', [
          'target_id' => $targetId,
          'alt' => $altRu,
        ]);
        $ru->save();
        $updated = TRUE;
      }
    }

    if ($updated) {
      \Drupal::service('entity_type.manager')->getStorage('media')->resetCache([(int) $media->id()]);
    }
  }

  private function applyMediaFocalPoint(Media $media, int $x, int $y): void {
    if (!$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
      return;
    }
    $value = max(0, min(100, $x)) . ',' . max(0, min(100, $y));
    $updated = FALSE;
    foreach (['ro', 'ru'] as $langcode) {
      if (!$media->hasTranslation($langcode) && $langcode === 'ru') {
        continue;
      }
      $translation = $media->hasTranslation($langcode) ? $media->getTranslation($langcode) : $media;
      $item = $translation->get('field_media_image')->first();
      if (!$item) {
        continue;
      }
      if ((string) ($item->focal_point ?? '') !== $value) {
        $translation->set('field_media_image', [
          'target_id' => (int) $item->target_id,
          'alt' => (string) ($item->alt ?? ''),
          'title' => (string) ($item->title ?? ''),
          'focal_point' => $value,
        ]);
        $translation->save();
        $updated = TRUE;
      }
    }
    if ($updated) {
      \Drupal::service('entity_type.manager')->getStorage('media')->resetCache([(int) $media->id()]);
    }
  }

  private function applyLocalizedMediaName(Media $media, string $nameRo, string $nameRu): void {
    $nameRo = trim($nameRo);
    $nameRu = trim($nameRu);
    if ($nameRo === '' && $nameRu === '') {
      return;
    }

    $updated = FALSE;
    $ro = $media->hasTranslation('ro') ? $media->getTranslation('ro') : $media;
    if ($nameRo !== '' && trim((string) $ro->label()) !== $nameRo) {
      $ro->setName($nameRo);
      $ro->save();
      $updated = TRUE;
    }

    if ($nameRu !== '') {
      $ru = $media->hasTranslation('ru') ? $media->getTranslation('ru') : $media->addTranslation('ru', []);
      if (trim((string) $ru->label()) !== $nameRu) {
        $ru->setName($nameRu);
        $ru->save();
        $updated = TRUE;
      }
    }

    if ($updated) {
      \Drupal::service('entity_type.manager')->getStorage('media')->resetCache([(int) $media->id()]);
    }
  }

  private function applyProjectCaption(Media $media, string $titleRo, string $descriptionRo, string $titleRu, string $descriptionRu): void {
    $titleRo = trim($titleRo);
    $descriptionRo = trim($descriptionRo);
    $titleRu = trim($titleRu);
    $descriptionRu = trim($descriptionRu);
    if (!$media->hasField('field_proj_caption_title') || !$media->hasField('field_proj_caption_desc')) {
      return;
    }

    $updated = FALSE;
    $ro = $media->hasTranslation('ro') ? $media->getTranslation('ro') : $media;
    if ((string) ($ro->get('field_proj_caption_title')->value ?? '') !== $titleRo
      || (string) ($ro->get('field_proj_caption_desc')->value ?? '') !== $descriptionRo) {
      $ro->set('field_proj_caption_title', $titleRo);
      $ro->set('field_proj_caption_desc', $descriptionRo);
      $ro->save();
      $updated = TRUE;
    }

    $ru = $media->hasTranslation('ru') ? $media->getTranslation('ru') : $media->addTranslation('ru', []);
    if ((string) ($ru->get('field_proj_caption_title')->value ?? '') !== $titleRu
      || (string) ($ru->get('field_proj_caption_desc')->value ?? '') !== $descriptionRu) {
      $ru->set('field_proj_caption_title', $titleRu !== '' ? $titleRu : $titleRo);
      $ru->set('field_proj_caption_desc', $descriptionRu !== '' ? $descriptionRu : $descriptionRo);
      $ru->save();
      $updated = TRUE;
    }

    if ($updated) {
      \Drupal::service('entity_type.manager')->getStorage('media')->resetCache([(int) $media->id()]);
    }
  }

  private function resolveLocalizedAlt(array $values, int $index, string $fallback): string {
    $value = trim((string) ($values[$index] ?? ''));
    return $value !== '' ? $value : $fallback;
  }

  private function createRemoteVideoMedia(string $url, string $label): ?Media {
    $url = trim($url);
    if ($url === '') {
      return NULL;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('media');
    $existing = $storage->loadByProperties([
      'bundle' => 'remote_video',
      'name' => 'Seed video - ' . $label,
      'langcode' => 'ro',
    ]);
    if ($existing) {
      return reset($existing);
    }

    $media = Media::create([
      'bundle' => 'remote_video',
      'langcode' => 'ro',
      'name' => 'Seed video - ' . $label,
      'status' => 1,
      'field_media_oembed_video' => $url,
    ]);
    $media->save();
    return $media;
  }

}

(new IndartSeedContent())->run();
print "Phase 2.5 seed content complete.\n";
