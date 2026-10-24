<?php

declare(strict_types=1);

use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\path_alias\Entity\PathAlias;

final class IndartPhase8ContactSeed {

  public function run(): void {
    $this->seedStoreConfig();
    $node = $this->loadOrCreateContactPage();
    $this->replaceComponents($node);
    $this->ensureAliases($node);
    print "Phase 8 contact page seeded.\n";
  }

  private function seedStoreConfig(): void {
    $editable = \Drupal::configFactory()->getEditable("indart_site.settings");
    $editable->set("organization_name", "INDART SRL");
    $editable->set("phones", [
      "067 200 500",
      "079 300 700",
      "022 92 19 00",
    ]);
    $editable->set("emails", [
      "info@indart.md",
      "director@indart.md",
    ]);
    $editable->set("main_address", "or. Chișinău, str. Miron Costin 7");
    $editable->set("legal_title", "Date juridice");
    $editable->set("legal_rows", [
      ["label" => "Compania", "value" => "S.C. „INDART” S.R.L.", "uri" => ""],
      ["label" => "Codul fiscal", "value" => "1004600064948", "uri" => ""],
      ["label" => "Cod TVA", "value" => "0403649", "uri" => ""],
      ["label" => "Adresa", "value" => "MD-2068, or. Chișinău, str. Miron Costin, 7", "uri" => ""],
      ["label" => "Adresa juridică", "value" => "or. Chișinău, str. Meșterul Manole, 9", "uri" => ""],
      ["label" => "Telefon", "value" => "067 200 500", "uri" => "tel:+37367200500"],
      ["label" => "E-mail", "value" => "info@indart.md", "uri" => "mailto:info@indart.md"],
      ["label" => "Banca", "value" => "OTP BANK S.A.", "uri" => ""],
      ["label" => "Codul IBAN", "value" => "MD56MO2224ASV12080007100", "uri" => ""],
      ["label" => "Codul băncii", "value" => "MOBBMD22", "uri" => ""],
    ]);
    $editable->set("stores", [
      [
        "key" => "hq",
        "modifier" => "store--1",
        "title" => "Showroom\nSediul central",
        "address" => "or. Chișinău, r. Rîșcani, str. Miron Costin, 7",
        "lines" => [
          ["text" => "(067) 200 500; (079) 300 700", "uri" => "tel:+37367200500"],
          ["text" => "(0)22 92-19-00; (0)22 92-39-00", "uri" => "tel:+37322921900"],
          ["text" => "info@indart.md", "uri" => "mailto:info@indart.md"],
          ["text" => "director@indart.md", "uri" => "mailto:director@indart.md"],
        ],
        "phones" => [
          ["label" => "(067) 200 500", "href" => "+37367200500"],
          ["label" => "(079) 300 700", "href" => "+37379300700"],
          ["label" => "(0)22 92-19-00", "href" => "+37322921900"],
          ["label" => "(0)22 92-39-00", "href" => "+37322923900"],
        ],
        "emails" => [
          "info@indart.md",
          "director@indart.md",
        ],
        "hours" => [
          ["day" => "Luni – Vineri", "hours" => "09:00 – 18:00"],
          ["day" => "Sâmbătă", "hours" => "09:00 – 15:00"],
          ["day" => "Duminică", "hours" => "Închis"],
        ],
        "map_embed" => "https://maps.google.com/maps?q=str.+Miron+Costin+7,+Chi%C8%99in%C4%83u&z=16&output=embed",
        "map_open" => "https://www.google.com/maps/search/?api=1&query=str.+Miron+Costin+7,+Chi%C8%99in%C4%83u",
        "map_title" => "Hartă: INDART Showroom, str. Miron Costin 7, Chișinău",
        "geo" => [
          "lat" => 47.050651,
          "lng" => 28.8619451,
        ],
      ],
      [
        "key" => "creator",
        "modifier" => "store--2",
        "title" => "Showroom INDART CreatorMOLL",
        "address" => "or. Chișinău, str. Calea Ieșilor 91",
        "lines" => [
          ["text" => "CreatorMOLL", "uri" => ""],
          ["text" => "(078) 661 111", "uri" => "tel:+37378661111"],
          ["text" => "(079) 300 700", "uri" => "tel:+37379300700"],
          ["text" => "info@indart.md", "uri" => "mailto:info@indart.md"],
        ],
        "phones" => [
          ["label" => "(078) 661 111", "href" => "+37378661111"],
          ["label" => "(079) 300 700", "href" => "+37379300700"],
        ],
        "emails" => ["info@indart.md"],
        "hours" => [
          ["day" => "Luni – Vineri", "hours" => "09:00 – 19:00"],
          ["day" => "Sâmbătă", "hours" => "09:00 – 19:00"],
          ["day" => "Duminică", "hours" => "09:00 – 17:00"],
        ],
        "map_embed" => "https://maps.google.com/maps?q=CreatorMOLL,+Calea+Ie%C8%99ilor+91,+Chi%C8%99in%C4%83u&z=16&output=embed",
        "map_open" => "https://www.google.com/maps/search/?api=1&query=CreatorMOLL,+Calea+Ie%C8%99ilor+91,+Chi%C8%99in%C4%83u",
        "map_title" => "Hartă: INDART CreatorMOLL, str. Calea Ieșilor 91, Chișinău",
        "geo" => [],
      ],
    ]);
    $editable->save();

    $ru = \Drupal::languageManager()->getLanguageConfigOverride("ru", "indart_site.settings");
    $ru->set("main_address", "г. Кишинёв, ул. Мирон Костин, 7");
    $ru->set("legal_title", "Юридические данные");
    $ru->set("legal_rows", [
      ["label" => "Компания", "value" => "S.C. «INDART» S.R.L.", "uri" => ""],
      ["label" => "Фиск. код", "value" => "1004600064948", "uri" => ""],
      ["label" => "Код НДС", "value" => "0403649", "uri" => ""],
      ["label" => "Адрес", "value" => "MD-2068, г. Кишинёв, ул. Мирон Костин, 7", "uri" => ""],
      ["label" => "Юр. адрес", "value" => "г. Кишинёв, ул. Мештерул Маноле, 9", "uri" => ""],
      ["label" => "Телефон", "value" => "067 200 500", "uri" => "tel:+37367200500"],
      ["label" => "E-mail", "value" => "info@indart.md", "uri" => "mailto:info@indart.md"],
      ["label" => "Банк", "value" => "OTP BANK S.A.", "uri" => ""],
      ["label" => "Код IBAN", "value" => "MD56MO2224ASV12080007100", "uri" => ""],
      ["label" => "Код банка", "value" => "MOBBMD22", "uri" => ""],
    ]);
    $ru->set("stores", [
      [
        "key" => "hq",
        "modifier" => "store--1",
        "title" => "Шоурум / Главный офис",
        "address" => "г. Кишинёв, р-н Рышкановка, ул. Мирон Костин, 7",
        "lines" => [
          ["text" => "(067) 200 500; (079) 300 700", "uri" => "tel:+37367200500"],
          ["text" => "(0)22 92-19-00; (0)22 92-39-00", "uri" => "tel:+37322921900"],
          ["text" => "info@indart.md", "uri" => "mailto:info@indart.md"],
          ["text" => "director@indart.md", "uri" => "mailto:director@indart.md"],
        ],
        "phones" => [
          ["label" => "(067) 200 500", "href" => "+37367200500"],
          ["label" => "(079) 300 700", "href" => "+37379300700"],
          ["label" => "(0)22 92-19-00", "href" => "+37322921900"],
          ["label" => "(0)22 92-39-00", "href" => "+37322923900"],
        ],
        "emails" => [
          "info@indart.md",
          "director@indart.md",
        ],
        "hours" => [
          ["day" => "Пн – Пт", "hours" => "09:00 – 18:00"],
          ["day" => "Сб", "hours" => "09:00 – 15:00"],
          ["day" => "Вс", "hours" => "Выходной"],
        ],
        "map_embed" => "https://maps.google.com/maps?q=str.+Miron+Costin+7,+Chi%C8%99in%C4%83u&z=16&output=embed",
        "map_open" => "https://www.google.com/maps/search/?api=1&query=str.+Miron+Costin+7,+Chi%C8%99in%C4%83u",
        "map_title" => "Карта: шоурум INDART, ул. Мирон Костин 7, Кишинёв",
        "geo" => [
          "lat" => 47.050651,
          "lng" => 28.8619451,
        ],
      ],
      [
        "key" => "creator",
        "modifier" => "store--2",
        "title" => "Шоурум INDART CreatorMOLL",
        "address" => "г. Кишинёв, ул. Каля Ешилор, 91",
        "lines" => [
          ["text" => "CreatorMOLL", "uri" => ""],
          ["text" => "(078) 661 111", "uri" => "tel:+37378661111"],
          ["text" => "(079) 300 700", "uri" => "tel:+37379300700"],
          ["text" => "info@indart.md", "uri" => "mailto:info@indart.md"],
        ],
        "phones" => [
          ["label" => "(078) 661 111", "href" => "+37378661111"],
          ["label" => "(079) 300 700", "href" => "+37379300700"],
        ],
        "emails" => ["info@indart.md"],
        "hours" => [
          ["day" => "Пн – Пт", "hours" => "09:00 – 19:00"],
          ["day" => "Сб", "hours" => "09:00 – 19:00"],
          ["day" => "Вс", "hours" => "09:00 – 17:00"],
        ],
        "map_embed" => "https://maps.google.com/maps?q=CreatorMOLL,+Calea+Ie%C8%99ilor+91,+Chi%C8%99in%C4%83u&z=16&output=embed",
        "map_open" => "https://www.google.com/maps/search/?api=1&query=CreatorMOLL,+Calea+Ie%C8%99ilor+91,+Chi%C8%99in%C4%83u",
        "map_title" => "Карта: INDART CreatorMOLL, ул. Калея Ешилор 91, Кишинёв",
        "geo" => [],
      ],
    ]);
    $ru->save();
  }

  private function loadOrCreateContactPage(): Node {
    $path = (string) \Drupal::service("path_alias.manager")->getPathByAlias("/contacte", "ro");
    if (preg_match("#^/node/(\\d+)$#", $path, $matches)) {
      $existing = Node::load((int) $matches[1]);
      if ($existing instanceof Node && $existing->bundle() === "page") {
        return $existing;
      }
    }

    $ids = \Drupal::entityQuery("node")
      ->accessCheck(FALSE)
      ->condition("type", "page")
      ->condition("title", "Contacte")
      ->range(0, 1)
      ->execute();
    if ($ids !== []) {
      $node = Node::load((int) reset($ids));
      if ($node instanceof Node) {
        return $node;
      }
    }

    return Node::create([
      "type" => "page",
      "langcode" => "ro",
      "title" => "Contacte",
      "status" => 1,
      "uid" => 1,
    ]);
  }

  private function replaceComponents(Node $node): void {
    $node->setTitle("Contacte");
    $node->setPublished(TRUE);
    if ($node->hasField("field_needs_translation")) {
      $node->set("field_needs_translation", 0);
    }
    $this->deleteExistingComponents($node);

    $components = [];

    $header = Paragraph::create([
      "type" => "page_header",
      "langcode" => "ro",
      "field_title" => "Contacte",
      "field_lead" => [
        "value" => "Suntem la dispoziția dumneavoastră pentru orice întrebări sau proiecte.",
        "format" => "basic_html",
      ],
    ]);
    $header->save();
    $headerRu = $header->addTranslation("ru", [
      "field_title" => "Контакты",
      "field_lead" => [
        "value" => "Мы всегда готовы ответить на ваши вопросы и обсудить ваш проект.",
        "format" => "basic_html",
      ],
    ]);
    $headerRu->save();
    $components[] = $this->ref($header);

    $card = Paragraph::create([
      "type" => "contact_card",
      "langcode" => "ro",
      "field_title" => "INDART SRL",
      "field_email" => "info@indart.md",
      "field_links" => [
        ["uri" => "tel:+37367200500", "title" => "067 200 500"],
        ["uri" => "tel:+37379300700", "title" => "079 300 700"],
      ],
    ]);
    $card->save();
    $cardRu = $card->addTranslation("ru", [
      "field_title" => "INDART SRL",
      "field_email" => "info@indart.md",
      "field_links" => [
        ["uri" => "tel:+37367200500", "title" => "067 200 500"],
        ["uri" => "tel:+37379300700", "title" => "079 300 700"],
      ],
    ]);
    $cardRu->save();
    $components[] = $this->ref($card);

    $shopsHead = Paragraph::create([
      "type" => "section_heading",
      "langcode" => "ro",
      "field_section_title" => "Adresele magazinelor",
      "field_section_intro" => [
        "value" => "Te așteptăm la showroom-ul nostru pentru o discuție detaliată despre proiectul tău.",
        "format" => "basic_html",
      ],
      "field_section_class" => "ct-shops-head",
      "field_tight_letter_spacing" => 1,
    ]);
    $shopsHead->save();
    $shopsHeadRu = $shopsHead->addTranslation("ru", [
      "field_section_title" => "Адреса шоурумов",
      "field_section_intro" => [
        "value" => "Ждем вас в нашем шоуруме INDART для подробного обсуждения проекта и подбора лучшего решения для вашего интерьера.",
        "format" => "basic_html",
      ],
      "field_section_class" => "ct-shops-head",
      "field_tight_letter_spacing" => 1,
    ]);
    $shopsHeadRu->save();
    $components[] = $this->ref($shopsHead);

    $storeOne = Paragraph::create([
      "type" => "store_location",
      "langcode" => "ro",
      "field_store_key" => "hq",
    ]);
    $storeOne->save();
    $storeOneRu = $storeOne->addTranslation("ru", [
      "field_store_key" => "hq",
    ]);
    $storeOneRu->save();
    $components[] = $this->ref($storeOne);

    $storeTwo = Paragraph::create([
      "type" => "store_location",
      "langcode" => "ro",
      "field_store_key" => "creator",
    ]);
    $storeTwo->save();
    $storeTwoRu = $storeTwo->addTranslation("ru", [
      "field_store_key" => "creator",
    ]);
    $storeTwoRu->save();
    $components[] = $this->ref($storeTwo);

    $leadForm = Paragraph::create([
      "type" => "lead_form",
      "langcode" => "ro",
      "field_title" => "Lăsați-ne un mesaj",
      "field_lead" => [
        "value" => "",
        "format" => "basic_html",
      ],
      "field_webform" => ["target_id" => "contact"],
    ]);
    $leadForm->save();
    $leadFormRu = $leadForm->addTranslation("ru", [
      "field_title" => "Оставьте нам сообщение",
      "field_lead" => [
        "value" => "",
        "format" => "basic_html",
      ],
      "field_webform" => ["target_id" => "contact"],
    ]);
    $leadFormRu->save();
    $components[] = $this->ref($leadForm);

    $legal = Paragraph::create([
      "type" => "legal_data",
      "langcode" => "ro",
      "field_title" => "Date juridice",
    ]);
    $legal->save();
    $legalRu = $legal->addTranslation("ru", [
      "field_title" => "Юридические данные",
    ]);
    $legalRu->save();
    $components[] = $this->ref($legal);

    $node->set("field_components", $components);
    $node->save();

    $translated = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
    $translated->setTitle("Контакты");
    if ($translated->hasField("field_needs_translation")) {
      $translated->set("field_needs_translation", 0);
    }
    $translated->save();
  }

  private function ensureAliases(Node $node): void {
    $source = "/node/" . $node->id();
    $this->upsertAlias($source, "/contacte", "ro");
    $this->upsertAlias($source, "/kontakty", "ru");
  }

  private function upsertAlias(string $source, string $alias, string $langcode): void {
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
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
      $entity->set("alias", $alias);
      $entity->set("path", $source);
      $entity->set("langcode", $langcode);
    }
    $entity->save();
  }

  private function deleteExistingComponents(Node $node): void {
    if (!$node->hasField("field_components")) {
      return;
    }
    $references = $node->get("field_components")->referencedEntities();
    if ($references === []) {
      return;
    }
    $node->set("field_components", []);
    $node->save();
    \Drupal::entityTypeManager()->getStorage("paragraph")->delete($references);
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

}

(new IndartPhase8ContactSeed())->run();
