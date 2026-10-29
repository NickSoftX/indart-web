<?php

declare(strict_types=1);

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\path_alias\Entity\PathAlias;

/**
 * Seeds remaining marketing pages on main.
 *
 * ddev exec ./vendor/bin/drush php:script scripts/seed/remaining_pages.php
 */
final class IndartRemainingPagesSeeder {

  public function run(): void {
    $this->retireConflictingBasicPages();
    $this->seedInfoPages();
    $this->seedFaqPage();
    $this->seedCatalogPage();
    $this->seedMaterialsPage();
    $this->seedAboutPage();
    $this->updateFooterLinks();
    \Drupal::moduleHandler()->loadInclude("indart_site", "install");
    if (function_exists("_indart_site_import_legacy_redirects_from_csv")) {
      print _indart_site_import_legacy_redirects_from_csv() . PHP_EOL;
    }
    print "Remaining pages seeded.\n";
  }

  private function seedInfoPages(): void {
    $pages = include __DIR__ . "/remaining_pages_content.php";
    if (!is_array($pages)) {
      throw new \RuntimeException("remaining_pages_content.php did not return an array.");
    }
    foreach ($pages as $page) {
      $this->seedInfoPage($page);
    }
  }

  /**
   * @param array<string, mixed> $page
   */
  private function seedInfoPage(array $page): void {
    $node = $this->loadOrCreatePage((string) $page["title_ro"], (string) $page["title_ru"]);
    $this->deleteExistingComponents($node);

    $components = [];
    $components[] = $this->ref($this->paragraph("breadcrumb_band", [], []));
    $components[] = $this->ref($this->paragraph("page_header", [
      "field_title" => $page["title_ro"],
      "field_lead" => $this->html((string) ($page["lead_ro"] ?? "")),
    ], [
      "field_title" => $page["title_ru"],
      "field_lead" => $this->html((string) ($page["lead_ru"] ?? "")),
    ]));
    $components[] = $this->ref($this->paragraph("rich_text", [
      "field_body" => $this->html((string) $page["rich_ro"]),
    ], [
      "field_body" => $this->html((string) $page["rich_ru"]),
    ]));

    if (!empty($page["faq"])) {
      $itemsRo = [];
      foreach ((array) $page["faq"] as $faq) {
        $item = $this->paragraph("accordion_step_item", [
          "field_title" => $faq["q_ro"],
          "field_text" => $this->html((string) $faq["a_ro"]),
        ], [
          "field_title" => $faq["q_ru"],
          "field_text" => $this->html((string) $faq["a_ru"]),
        ]);
        $itemsRo[] = [
          "target_id" => (int) $item->id(),
          "target_revision_id" => (int) $item->getRevisionId(),
        ];
      }
      $accordion = Paragraph::create([
        "type" => "faq_accordion",
        "langcode" => "ro",
        "field_title" => $page["faq_title_ro"],
        "field_items" => $itemsRo,
      ]);
      $accordion->save();
      $accordion->addTranslation("ru", [
        "field_title" => $page["faq_title_ru"],
        "field_items" => $itemsRo,
      ])->save();
      $components[] = $this->ref($accordion);
    }

    if (!empty($page["help_title_ro"])) {
      $components[] = $this->ref($this->paragraph("contact_help", [
        "field_title" => $page["help_title_ro"],
        "field_lead" => $this->html((string) $page["help_text_ro"]),
      ], [
        "field_title" => $page["help_title_ru"],
        "field_lead" => $this->html((string) $page["help_text_ru"]),
      ]));
    }

    $this->savePage($node, $page["title_ro"], $page["title_ru"], $components, $page["alias_ro"], $page["alias_ru"], $page["meta_ro"], $page["meta_ru"]);
    print "Seeded {$page["alias_ro"]}\n";
  }

  private function seedFaqPage(): void {
    $node = $this->loadOrCreatePage("Întrebări și răspunsuri", "Вопросы и ответы");
    $this->deleteExistingComponents($node);
    $categories = $this->faqCategoryIds();
    $tabs = Paragraph::create([
      "type" => "faq_tabs",
      "langcode" => "ro",
      "field_categories" => $categories,
    ]);
    if ($tabs->hasField("field_limit")) {
      $tabs->set("field_limit", NULL);
    }
    $tabs->save();
    $tabs->addTranslation("ru", [
      "field_categories" => $categories,
    ])->save();

    $components = [
      $this->ref($this->paragraph("breadcrumb_band", [], [])),
      $this->ref($this->paragraph("page_header", [
        "field_title" => "Întrebări și răspunsuri",
        "field_lead" => $this->html("Întrebări frecvente"),
      ], [
        "field_title" => "Вопросы и ответы",
        "field_lead" => $this->html("Часто задаваемые вопросы"),
      ])),
      $this->ref($tabs),
    ];
    $this->savePage(
      $node,
      "Întrebări și răspunsuri",
      "Вопросы и ответы",
      $components,
      "/faq",
      "/voprosy",
      "Întrebări frecvente INDART: mobilă la comandă, mobilier tapițat, soluții gata și bucătării la comandă.",
      "Часто задаваемые вопросы INDART: мебель на заказ, мягкая мебель, готовые решения и кухни на заказ.",
    );
    print "Seeded /faq\n";
  }

  private function seedCatalogPage(): void {
    $node = $this->loadOrCreatePage("Catalog", "Каталог");
    $this->deleteExistingComponents($node);
    $views = Paragraph::create([
      "type" => "views_block",
      "langcode" => "ro",
      "field_view_machine_name" => "category_cards",
      "field_view_display_id" => "block_home",
    ]);
    $views->save();
    if (!$views->hasTranslation("ru")) {
      $views->addTranslation("ru", [])->save();
    }
    $components = [
      $this->ref($this->paragraph("breadcrumb_band", [], [])),
      $this->ref($this->paragraph("page_header", [
        "field_title" => "Catalog",
        "field_lead" => $this->html("Vă invităm să descoperiți gama noastră de produse din categoriile prezentate."),
      ], [
        "field_title" => "Каталог",
        "field_lead" => $this->html("Приглашаем вас ознакомиться с нашей линейкой продуктов в представленных категориях."),
      ])),
      $this->ref($views),
    ];
    $this->savePage(
      $node,
      "Catalog",
      "Каталог",
      $components,
      "/catalog",
      "/catalog",
      "Catalog INDART: dormitor, mobilier tapițat, dulapuri, living, home office și mobilier comercial.",
      "Каталог INDART: спальня, мягкая мебель, шкафы, гостиная, home office и коммерческая мебель.",
    );
    print "Seeded /catalog\n";
  }

  private function seedMaterialsPage(): void {
    $node = $this->loadOrCreatePage("Materiale", "Материалы");
    $this->deleteExistingComponents($node);
    $list = Paragraph::create([
      "type" => "fabric_collection_list",
      "langcode" => "ro",
    ]);
    $list->save();
    $list->addTranslation("ru", [])->save();
    $components = [
      $this->ref($this->paragraph("breadcrumb_band", [], [])),
      $this->ref($this->paragraph("page_header", [
        "field_title" => "Materiale",
        "field_lead" => $this->html("și configurații"),
      ], [
        "field_title" => "Материалы",
        "field_lead" => $this->html("и конфигурации"),
      ])),
      $this->ref($list),
    ];
    $this->savePage(
      $node,
      "Materiale",
      "Материалы",
      $components,
      "/materiale",
      "/materialy",
      "Materiale și configurații INDART: colecții de țesături, mostre și specificații.",
      "Материалы и конфигурации INDART: коллекции тканей, образцы и характеристики.",
    );
    print "Seeded /materiale\n";
  }

  private function seedAboutPage(): void {
    $node = $this->loadOrCreatePage("Despre noi", "О компании");
    $this->deleteExistingComponents($node);
    $placeholder = $this->placeholderMedia();
    $components = [];
    $components[] = $this->ref($this->paragraph("breadcrumb_band", [], []));
    $components[] = $this->ref($this->paragraph("page_header", [
      "field_title" => "Despre companie",
      "field_lead" => $this->html("Creăm mobilier care îmbină experiența, calitatea și atenția la detalii."),
    ], [
      "field_title" => "О компании",
      "field_lead" => $this->html("Создаём мебель, в которой сочетаются опыт, качество и внимание к деталям."),
    ]));

    $imageText = Paragraph::create([
      "type" => "image_text",
      "langcode" => "ro",
      "field_image" => ["target_id" => $placeholder],
      "field_text" => [
        $this->html("Compania noastră produce mobilier din 2004. Echipa de profesioniști, producția proprie și echipamentele moderne ne permit să realizăm produse de calitate în orice configurație."),
        $this->html("De 20 de ani lucrăm cu succes pe piața din Moldova și colaborăm cu producători europeni de top de materiale și feronerie, de aceea produsele noastre au caracteristici de utilizare înalte și o durabilitate remarcabilă."),
        $this->html("Nu ne propunem doar să producem mobilier, ci să creăm soluții care îmbunătățesc calitatea vieții clienților noștri — fiecare detaliu trebuie să răspundă celor mai înalte standarde de confort, estetică și practicitate."),
      ],
    ]);
    $imageText->setBehaviorSettings("style_options", [
      "layout" => "1",
    ]);
    $imageText->save();
    $imageText->addTranslation("ru", [
      "field_image" => ["target_id" => $placeholder],
      "field_text" => [
        $this->html("Наша компания производит мебель с 2004 года. Команда профессионалов, собственное производство и современное оборудование позволяют нам выпускать качественные изделия в любой конфигурации."),
        $this->html("Уже 20 лет мы успешно работаем на рынке Молдовы и сотрудничаем с ведущими европейскими производителями материалов и фурнитуры, поэтому наша продукция отличается высокими эксплуатационными характеристиками и выдающейся долговечностью."),
        $this->html("Мы стремимся не просто производить мебель, а создавать решения, которые повышают качество жизни клиентов — каждая деталь должна отвечать самым высоким стандартам комфорта, эстетики и практичности."),
      ],
    ])->save();
    $components[] = $this->ref($imageText);

    $components[] = $this->sectionHeading(
      "Misiunea companiei",
      "Să creăm confort și funcționalitate în casele oamenilor, oferind mobilier de calitate, stilat și accesibil, care îmbunătățește viața, transformă visurile clienților în realitate și ajută la crearea unor interioare personale — pentru locuință sau birou — cu accent pe individualitate, durabilitate și design modern.",
      "Миссия компании",
      "Создавать комфорт и функциональность в домах людей, предлагая качественную, стильную и доступную мебель, которая улучшает жизнь, воплощает мечты клиентов и помогает создавать персональные интерьеры — для жилья или офиса — с акцентом на индивидуальность, долговечность и современный дизайн.",
    );

    $components[] = $this->sectionHeading("Producție", "[CONTENT]", "Производство", "[CONTENT]");
    $components[] = $this->imageGrid($placeholder, 4, "productie");
    $components[] = $this->sectionHeading(
      "Colaborare cu designeri, birouri de arhitectură și companii de construcții",
      "[CONTENT]",
      "Сотрудничество с дизайнерами, архитектурными бюро и строительными компаниями",
      "[CONTENT]",
    );
    $components[] = $this->imageGrid($placeholder, 5, "colaborare");
    $components[] = $this->sectionHeading("Showroom", "[CONTENT]", "Шоурум", "[CONTENT]");
    $components[] = $this->imageGrid($placeholder, 4, "showroom");
    $components[] = $this->sectionHeading(
      "Expoziții",
      "DAS 2020 · MOLDEXPO 2018 · PROREMONT 2018 [CONTENT]",
      "Выставки",
      "DAS 2020 · MOLDEXPO 2018 · PROREMONT 2018 [CONTENT]",
    );
    $components[] = $this->imageGrid($placeholder, 3, "expozitii");
    $components[] = $this->sectionHeading("Clienții noștri", "[CONTENT]", "Наши клиенты", "[CONTENT]");
    $components[] = $this->logoGridPlaceholders(["[CONTENT]", "[CONTENT]", "[CONTENT]", "[CONTENT]"]);

    $cta = Paragraph::create([
      "type" => "cta_banner",
      "langcode" => "ro",
      "field_title" => "Discutăm proiectul dumneavoastră",
      "field_link" => [
        "uri" => "internal:/contacte",
        "title" => "Contactați-ne",
      ],
      "field_action" => "dialog",
    ]);
    $cta->save();
    $cta->addTranslation("ru", [
      "field_title" => "Обсудим ваш проект",
      "field_link" => [
        "uri" => "internal:/contacte",
        "title" => "Свяжитесь с нами",
      ],
      "field_action" => "dialog",
    ])->save();
    $components[] = $this->ref($cta);

    $this->savePage(
      $node,
      "Despre noi",
      "О компании",
      $components,
      "/despre-noi",
      "/o-kompanii",
      "Despre INDART: producție de mobilier din 2004, showroom-uri în Chișinău, colaborări și expoziții.",
      "О компании INDART: производство мебели с 2004 года, шоурумы в Кишинёве, сотрудничество и выставки.",
    );
    print "Seeded /despre-noi\n";
  }

  private function updateFooterLinks(): void {
    $map = [
      "Plată" => "/plata",
      "Livrare" => "/livrare",
      "Garanție" => "/garantie",
      "Termeni și Condiții" => "/termeni",
      "Despre noi" => "/despre-noi",
      "Materiale" => "/materiale",
    ];
    $storage = \Drupal::entityTypeManager()->getStorage("menu_link_content");
    foreach ($map as $title => $alias) {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition("title", $title)
        ->execute();
      foreach ($storage->loadMultiple($ids) as $link) {
        if (!$link instanceof MenuLinkContent) {
          continue;
        }
        $link->set("link", ["uri" => "internal:" . $alias]);
        $link->save();
      }
    }

    $faqIds = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("menu_name", "indart_footer_3")
      ->condition("title", "FAQ")
      ->range(0, 1)
      ->execute();
    if ($faqIds === []) {
      $link = MenuLinkContent::create([
        "title" => "FAQ",
        "link" => ["uri" => "internal:/faq"],
        "menu_name" => "indart_footer_3",
        "langcode" => "ro",
      ]);
      $link->save();
      $link->addTranslation("ru", [
        "title" => "FAQ",
        "link" => ["uri" => "internal:/faq"],
      ])->save();
    }
    else {
      $link = $storage->load((int) reset($faqIds));
      if ($link instanceof MenuLinkContent) {
        $link->set("link", ["uri" => "internal:/faq"]);
        $link->save();
      }
    }
  }

  private function retireConflictingBasicPages(): void {
    $titles = [
      "FAQ",
      "Plată",
      "Livrare",
      "Garanție",
      "Termeni și condiții",
      "Termeni și Condiții",
      "Despre noi",
      "Materiale pentru tapițerie",
      "Catalog",
    ];
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    foreach ($titles as $title) {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition("type", "basic_page")
        ->condition("title", $title)
        ->execute();
      foreach ($storage->loadMultiple($ids) as $node) {
        if (!$node instanceof Node) {
          continue;
        }
        $node->setUnpublished();
        $node->save();
        $this->deleteAliasesForNode((int) $node->id());
      }
    }
  }

  /**
   * @param array<string, mixed> $ro
   * @param array<string, mixed> $ru
   */
  private function paragraph(string $type, array $ro, array $ru): Paragraph {
    $values = ["type" => $type, "langcode" => "ro"] + $ro;
    $paragraph = Paragraph::create($values);
    $paragraph->save();
    if ($ru !== [] || $type === "breadcrumb_band") {
      if (!$paragraph->hasTranslation("ru")) {
        $paragraph->addTranslation("ru", $ru ?: $ro)->save();
      }
    }
    return $paragraph;
  }

  private function sectionHeading(string $titleRo, string $introRo, string $titleRu, string $introRu): array {
    $paragraph = Paragraph::create([
      "type" => "section_heading",
      "langcode" => "ro",
      "field_section_title" => $titleRo,
      "field_section_intro" => $this->html($introRo),
    ]);
    $paragraph->save();
    $paragraph->addTranslation("ru", [
      "field_section_title" => $titleRu,
      "field_section_intro" => $this->html($introRu),
    ])->save();
    return $this->ref($paragraph);
  }

  private function imageGrid(int $mediaId, int $count, string $group): array {
    $images = array_fill(0, $count, ["target_id" => $mediaId]);
    $paragraph = Paragraph::create([
      "type" => "image_grid",
      "langcode" => "ro",
      "field_images" => $images,
      "field_lightbox_group" => $group,
    ]);
    if ($paragraph->hasField("field_title")) {
      $paragraph->set("field_title", "[CONTENT]");
    }
    $paragraph->save();
    $ru = ["field_images" => $images, "field_lightbox_group" => $group];
    if ($paragraph->hasField("field_title")) {
      $ru["field_title"] = "[CONTENT]";
    }
    $paragraph->addTranslation("ru", $ru)->save();
    return $this->ref($paragraph);
  }

  /**
   * @param array<int, string> $names
   */
  private function logoGridPlaceholders(array $names): array {
    $items = [];
    foreach ($names as $name) {
      $item = Paragraph::create([
        "type" => "logo_item",
        "langcode" => "ro",
        "field_name" => $name,
      ]);
      $item->save();
      $item->addTranslation("ru", ["field_name" => $name])->save();
      $items[] = [
        "target_id" => (int) $item->id(),
        "target_revision_id" => (int) $item->getRevisionId(),
      ];
    }
    $grid = Paragraph::create([
      "type" => "logo_grid",
      "langcode" => "ro",
      "field_items" => $items,
    ]);
    $grid->save();
    $grid->addTranslation("ru", ["field_items" => $items])->save();
    return $this->ref($grid);
  }

  /**
   * @param array<int, array{target_id: int, target_revision_id: int}> $components
   */
  private function savePage(
    Node $node,
    string $titleRo,
    string $titleRu,
    array $components,
    string $aliasRo,
    string $aliasRu,
    string $metaRo,
    string $metaRu,
  ): void {
    $node->setTitle($titleRo);
    $node->setPublished(TRUE);
    if ($node->hasField("field_needs_translation")) {
      $node->set("field_needs_translation", 0);
    }
    $node->set("field_components", $components);
    $this->setMetatag($node, $metaRo);
    $node->save();

    $ru = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
    $ru->setTitle($titleRu);
    if ($ru->hasField("field_needs_translation")) {
      $ru->set("field_needs_translation", 0);
    }
    $this->setMetatag($ru, $metaRu);
    $ru->save();

    $this->upsertAlias("/node/" . $node->id(), $aliasRo, "ro");
    $this->upsertAlias("/node/" . $node->id(), $aliasRu, "ru");
  }

  private function setMetatag(Node $node, string $description): void {
    if (!$node->hasField("field_metatag") || $description === "") {
      return;
    }
    $current = [];
    $raw = trim((string) ($node->get("field_metatag")->value ?? ""));
    if ($raw !== "") {
      $decoded = json_decode($raw, TRUE);
      if (is_array($decoded)) {
        $current = $decoded;
      }
    }
    foreach (["description", "og_description", "twitter_cards_description"] as $key) {
      $current[$key] = $description;
    }
    $node->set("field_metatag", [
      "value" => json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
  }

  private function loadOrCreatePage(string $titleRo, string $titleRu): Node {
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    foreach ([$titleRo, $titleRu] as $title) {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition("type", "page")
        ->condition("title", $title)
        ->range(0, 1)
        ->execute();
      if ($ids) {
        $node = Node::load((int) reset($ids));
        if ($node instanceof Node) {
          return $node;
        }
      }
    }
    return Node::create([
      "type" => "page",
      "langcode" => "ro",
      "title" => $titleRo,
      "status" => 1,
      "uid" => 1,
    ]);
  }

  /**
   * @return array<int, array{target_id: int}>
   */
  private function faqCategoryIds(): array {
    $ids = \Drupal::entityTypeManager()->getStorage("taxonomy_term")->getQuery()
      ->condition("vid", "faq_category")
      ->sort("weight", "ASC")
      ->sort("tid", "ASC")
      ->accessCheck(FALSE)
      ->execute();
    $refs = [];
    foreach ($ids as $id) {
      $refs[] = ["target_id" => (int) $id];
    }
    return $refs;
  }

  private function placeholderMedia(): int {
    $existing = \Drupal::entityTypeManager()->getStorage("media")->getQuery()
      ->accessCheck(FALSE)
      ->condition("bundle", "image")
      ->condition("name", "[CONTENT]")
      ->range(0, 1)
      ->execute();
    if ($existing) {
      return (int) reset($existing);
    }

    $directory = "public://indart-placeholders";
    \Drupal::service("file_system")->prepareDirectory($directory, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
    $uri = $directory . "/content-placeholder.png";
    if (!is_file(\Drupal::service("file_system")->realpath($uri) ?: "")) {
      $image = imagecreatetruecolor(1200, 800);
      $bg = imagecolorallocate($image, 232, 232, 232);
      $fg = imagecolorallocate($image, 110, 110, 110);
      imagefill($image, 0, 0, $bg);
      imagestring($image, 5, 40, 40, "[CONTENT]", $fg);
      ob_start();
      imagepng($image);
      $data = ob_get_clean();
      imagedestroy($image);
      \Drupal::service("file_system")->saveData((string) $data, $uri, \Drupal\Core\File\FileExists::Replace);
    }

    $file = File::create([
      "uri" => $uri,
      "filename" => "content-placeholder.png",
      "status" => 1,
    ]);
    $file->save();

    $media = Media::create([
      "bundle" => "image",
      "name" => "[CONTENT]",
      "field_media_image" => [
        "target_id" => $file->id(),
        "alt" => "[CONTENT]",
      ],
      "status" => 1,
    ]);
    $media->save();
    return (int) $media->id();
  }

  /**
   * @return array{value: string, format: string}
   */
  private function html(string $value): array {
    return [
      "value" => $value,
      "format" => "basic_html",
    ];
  }

  /**
   * @return array{target_id: int, target_revision_id: int}
   */
  private function ref(Paragraph $paragraph): array {
    return [
      "target_id" => (int) $paragraph->id(),
      "target_revision_id" => (int) $paragraph->getRevisionId(),
    ];
  }

  private function deleteExistingComponents(Node $node): void {
    if (!$node->hasField("field_components")) {
      return;
    }
    $references = $node->get("field_components")->referencedEntities();
    $node->set("field_components", []);
    if (!$node->isNew()) {
      $node->save();
    }
    if ($references) {
      \Drupal::entityTypeManager()->getStorage("paragraph")->delete($references);
    }
  }

  private function upsertAlias(string $source, string $alias, string $langcode): void {
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("alias", $alias)
      ->condition("langcode", $langcode)
      ->execute();
    foreach ($storage->loadMultiple($ids) as $entity) {
      if ($entity instanceof PathAlias && $entity->getPath() !== $source) {
        $entity->delete();
      }
    }
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("path", $source)
      ->condition("langcode", $langcode)
      ->range(0, 1)
      ->execute();
    $entity = $ids ? $storage->load((int) reset($ids)) : NULL;
    if (!$entity instanceof PathAlias) {
      $entity = PathAlias::create([
        "path" => $source,
        "alias" => $alias,
        "langcode" => $langcode,
      ]);
    }
    else {
      $entity->setAlias($alias);
      $entity->setPath($source);
    }
    $entity->save();
  }

  private function deleteAliasesForNode(int $nid): void {
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("path", "/node/" . $nid)
      ->execute();
    if ($ids) {
      $storage->delete($storage->loadMultiple($ids));
    }
  }

}

(new IndartRemainingPagesSeeder())->run();
