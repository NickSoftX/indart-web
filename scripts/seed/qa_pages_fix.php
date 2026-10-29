<?php

declare(strict_types=1);

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;

/**
 * QA fixes for remaining pages: RU FAQ, categories, products, about layout.
 *
 * ddev exec ./vendor/bin/drush php:script scripts/seed/qa_pages_fix.php
 */
final class IndartQaPagesFixSeeder {

  public function run(): void {
    $this->translateInfoFaqItems();
    $this->renameFaqCategory();
    $this->updateCategoryCopyAndChildren();
    $this->importCatalogProducts();
    $this->setAboutImageTextLayout();
    print "QA page fixes applied.\n";
  }

  /**
   * Re-save nested FAQ accordion translations from remaining_pages_content.php.
   */
  private function translateInfoFaqItems(): void {
    $pages = include __DIR__ . "/remaining_pages_content.php";
    if (!is_array($pages)) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    foreach ($pages as $page) {
      $faq = (array) ($page["faq"] ?? []);
      if ($faq === []) {
        continue;
      }
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition("type", "page")
        ->condition("title", (string) $page["title_ro"])
        ->range(0, 1)
        ->execute();
      if ($ids === []) {
        continue;
      }
      $node = $storage->load((int) reset($ids));
      if (!$node instanceof Node || !$node->hasField("field_components")) {
        continue;
      }
      foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
        if (!$paragraph instanceof Paragraph || $paragraph->bundle() !== "faq_accordion") {
          continue;
        }
        $items = $paragraph->get("field_items")->referencedEntities();
        foreach ($items as $index => $item) {
          if (!$item instanceof Paragraph || !isset($faq[$index])) {
            continue;
          }
          $row = $faq[$index];
          $item->set("field_title", $row["q_ro"]);
          $item->set("field_text", [
            "value" => (string) $row["a_ro"],
            "format" => "basic_html",
          ]);
          $item->save();
          $ru = $item->hasTranslation("ru") ? $item->getTranslation("ru") : $item->addTranslation("ru", []);
          $ru->set("field_title", $row["q_ru"]);
          $ru->set("field_text", [
            "value" => (string) $row["a_ru"],
            "format" => "basic_html",
          ]);
          $ru->save();
        }
      }
    }
    print "Translated info FAQ accordion items.\n";
  }

  /**
   * Correct the FAQ tab label.
   */
  private function renameFaqCategory(): void {
    $storage = \Drupal::entityTypeManager()->getStorage("taxonomy_term");
    foreach (["faq_category", "faq_group"] as $vid) {
      $terms = $storage->loadByProperties(["vid" => $vid, "name" => "Mobila la comandă"]);
      foreach ($terms as $term) {
        if (!$term instanceof Term) {
          continue;
        }
        $term->setName("Mobilă la comandă");
        $term->save();
        if ($term->hasTranslation("ru")) {
          $ru = $term->getTranslation("ru");
          if ((string) $ru->label() === "Mobila la comandă") {
            $ru->setName("Мебель на заказ");
            $ru->save();
          }
        }
      }
    }
    print "Renamed FAQ category to Mobilă la comandă.\n";
  }

  /**
   * Wix category descriptions, child terms, and drop generic intros.
   */
  private function updateCategoryCopyAndChildren(): void {
    $copy = [
      "Mobilier tapițat" => [
        "ro" => "Soluții ideale pentru crearea unui spațiu confortabil și relaxant. Aceste canapele elegante și confortabile oferă un confort maxim și sunt perfecte pentru spațiul de acasă, cafenele sau hoteluri.",
        "ru" => "Идеальные решения для создания комфортного и расслабляющего пространства. Эти элегантные и удобные диваны обеспечивают максимальный комфорт и подходят для дома, кафе и отелей.",
        "children" => [
          ["Canapele extensibile", "Раскладные диваны"],
          ["Canapele lounge", "Лаунж-диваны"],
          ["Canapele modulare", "Модульные диваны"],
        ],
      ],
      "Dormitor" => [
        "ro" => "Mobilier pentru dormitor: paturi, saltele, seturi și dulapuri care transformă camera de odihnă într-un spațiu confortabil și personal.",
        "ru" => "Мебель для спальни: кровати, матрасы, гарнитуры и шкафы, которые превращают комнату отдыха в комфортное и личное пространство.",
        "children" => [
          ["Paturi", "Кровати"],
          ["Saltele", "Матрасы"],
          ["Seturi", "Гарнитуры"],
        ],
      ],
      "Dulapuri" => [
        "ro" => "Dulapuri cu uși glisante și dressinguri la comandă, cu compartimentare personalizată pentru orice spațiu.",
        "ru" => "Шкафы-купе и гардеробные на заказ с индивидуальным наполнением для любого пространства.",
        "children" => [],
      ],
      "Mobilier living" => [
        "ro" => "Comode, vitrine și sisteme TV pentru living — soluții elegante de depozitare și prezentare.",
        "ru" => "Комоды, витрины и ТВ-системы для гостиной — элегантные решения для хранения и презентации.",
        "children" => [],
      ],
      "Home office" => [
        "ro" => "Birouri, biblioteci și mobilier de stocare pentru un spațiu de lucru ergonomic acasă.",
        "ru" => "Столы, библиотеки и системы хранения для эргономичного домашнего офиса.",
        "children" => [],
      ],
      "Mobilier comercial" => [
        "ro" => "Mobilier de birou și comercial: mese, dulapuri, zone de recepție și soluții HORECA.",
        "ru" => "Офисная и коммерческая мебель: столы, шкафы, зоны ресепшн и решения HORECA.",
        "children" => [],
      ],
    ];

    foreach ($copy as $name => $data) {
      $parent = $this->loadTermByName("category", $name);
      if (!$parent instanceof Term) {
        continue;
      }
      $this->setTermDescription($parent, $data["ro"], $data["ru"]);
      $weight = 0;
      foreach ($data["children"] as [$childRo, $childRu]) {
        $child = $this->loadOrCreateChildTerm($parent, $childRo, $childRu, $weight++);
        $this->setTermDescription($child, "", "");
      }
    }
    print "Updated category descriptions and child terms.\n";
  }

  /**
   * Import Wix catalog products with cover images and temporary from-prices.
   */
  private function importCatalogProducts(): void {
    $tapitat = $this->loadTermByName("category", "Mobilier tapițat");
    $dormitor = $this->loadTermByName("category", "Dormitor");
    $paturi = $this->loadTermByName("category", "Paturi") ?? $dormitor;
    if (!$tapitat instanceof Term || !$dormitor instanceof Term) {
      print "Skipped product import: categories missing.\n";
      return;
    }

    $tapitatProducts = [
      ["Milana", "Милана", "Patul", "Кровать", "4000", "362318_9d31431062a74722b9e9d822140c960d~mv2.jpg"],
      ["Corina", "Корина", "Patul", "Кровать", "34000", "362318_8390e71d252b4d8f94d608667bd0135e~mv2.jpg"],
      ["Mia", "Миа", "", "", "34000", "362318_2b93317a131245159eeb33ee32252c80~mv2.jpg"],
      ["Kubo", "Кубо", "", "", "34000", "362318_6cd5d58f37bb4877a21f06843b68c2a5~mv2.jpg"],
      ["Vellora", "Веллора", "", "", "34000", "362318_ba963edd309b48e0a2374556685381a6~mv2.jpg"],
      ["Gracia", "Грация", "", "", "34000", "362318_f595bf0e6850419182a3d229e87ae666~mv2.jpg"],
      ["Lira", "Лира", "", "", "34000", "362318_2ed4946a01b34b20a26f0aa32476dc78~mv2.jpg"],
      ["Mona Liza", "Мона Лиза", "", "", "34000", "362318_5c3307a87b94450b822da1affe6c24b4~mv2.jpg"],
      ["Venezia", "Венеция", "Patul", "Кровать", "20990", "362318_d81cc153db53400ea333f1de6ba1e6f2~mv2.jpg"],
      ["Eliza", "Элиза", "", "", "34000", "362318_4dd11286d8ac44c2ab3816262ef1c9fd~mv2.jpg"],
    ];
    foreach ($tapitatProducts as $row) {
      $this->upsertProduct($row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $tapitat);
    }

    $dormitorProducts = [
      ["Pat Z", "Кровать Z", "Patul", "Кровать", "34000", "362318_84c5f778b2e94931875554b9737a722a~mv2.jpg"],
      ["Nova", "Нова", "Patul", "Кровать", "34000", "362318_84c5f778b2e94931875554b9737a722a~mv2.jpg"],
      ["Loft", "Лофт", "Patul", "Кровать", "34000", "362318_a60b331bdc3a493d825348e63069d684~mv2.jpg"],
      ["Newday", "Ньюдей", "Patul", "Кровать", "34000", "362318_32c9c647dafa4d4fb2b6f7582f7ed86c~mv2.jpg"],
    ];
    $paturiTerm = $paturi instanceof Term ? $paturi : $dormitor;
    foreach ($dormitorProducts as $row) {
      $this->upsertProduct($row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $paturiTerm);
    }
    print "Imported catalog products from Wix.\n";
  }

  /**
   * About-page image_text: image left, text right.
   */
  private function setAboutImageTextLayout(): void {
    $ids = \Drupal::entityTypeManager()->getStorage("node")->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "page")
      ->condition("title", "Despre noi")
      ->range(0, 1)
      ->execute();
    if ($ids === []) {
      return;
    }
    $node = Node::load((int) reset($ids));
    if (!$node instanceof Node || !$node->hasField("field_components")) {
      return;
    }
    foreach ($node->get("field_components")->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof Paragraph || $paragraph->bundle() !== "image_text") {
        continue;
      }
      $paragraph->setBehaviorSettings("style_options", [
        "layout" => "1",
      ]);
      $paragraph->save();
    }
    print "Set about image_text layout to image-left.\n";
  }

  /**
   * @param \Drupal\taxonomy\TermInterface $category
   *   Category term.
   */
  private function upsertProduct(
    string $titleRo,
    string $titleRu,
    string $kickerRo,
    string $kickerRu,
    string $price,
    string $mediaId,
    Term $category,
  ): void {
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("title", $titleRo)
      ->range(0, 1)
      ->execute();
    $node = $ids ? $storage->load((int) reset($ids)) : NULL;
    if (!$node instanceof Node) {
      $node = Node::create([
        "type" => "product",
        "langcode" => "ro",
        "title" => $titleRo,
        "status" => 1,
      ]);
    }
    $node->setTitle($titleRo);
    $node->setPublished(TRUE);
    $node->set("field_category", ["target_id" => (int) $category->id()]);
    if ($node->hasField("field_kicker")) {
      $node->set("field_kicker", $kickerRo);
    }
    $media = $this->createImageMediaFromWix($mediaId, $titleRo, $titleRu);
    if ($media instanceof Media && $node->hasField("field_hero_image")) {
      $node->set("field_hero_image", ["target_id" => $media->id()]);
    }
    $this->ensureMinPrice($node, $price, $titleRo);
    $node->save();

    $ru = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
    $ru->setTitle($titleRu !== "" ? $titleRu : $titleRo);
    if ($ru->hasField("field_kicker")) {
      $ru->set("field_kicker", $kickerRu);
    }
    $ru->save();
  }

  private function ensureMinPrice(Node $node, string $price, string $label): void {
    if (!$node->hasField("field_variants") || $price === "") {
      return;
    }
    $existing = $node->get("field_variants")->referencedEntities();
    if ($existing !== []) {
      $first = reset($existing);
      if ($first instanceof Paragraph && $first->hasField("field_price")) {
        $current = (float) preg_replace("/[^0-9.]/", "", (string) ($first->get("field_price")->value ?? "0"));
        if ($current > 0) {
          return;
        }
        $first->set("field_price", $price);
        $first->save();
      }
      return;
    }
    $variant = Paragraph::create([
      "type" => "product_variant",
      "langcode" => "ro",
      "field_name" => $label,
      "field_price" => $price,
    ]);
    $variant->save();
    $node->set("field_variants", [[
      "target_id" => (int) $variant->id(),
      "target_revision_id" => (int) $variant->getRevisionId(),
    ]]);
  }

  private function createImageMediaFromWix(string $mediaId, string $altRo, string $altRu): ?Media {
    $url = "https://static.wixstatic.com/media/" . $mediaId;
    $filename = substr(sha1($url), 0, 12) . "-" . preg_replace("/[^a-zA-Z0-9._-]+/", "-", $mediaId);
    $uri = "public://seed/" . $filename;
    $fileStorage = \Drupal::entityTypeManager()->getStorage("file");
    $existingFiles = $fileStorage->loadByProperties(["uri" => $uri]);
    if ($existingFiles) {
      $file = reset($existingFiles);
    }
    else {
      try {
        $response = \Drupal::httpClient()->request("GET", $url, [
          "timeout" => 20,
          "connect_timeout" => 10,
        ]);
      }
      catch (\Throwable) {
        return NULL;
      }
      if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
        return NULL;
      }
      $directory = dirname($uri);
      \Drupal::service("file_system")->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
      $realpath = \Drupal::service("file_system")->realpath($uri);
      if (!is_string($realpath)) {
        return NULL;
      }
      file_put_contents($realpath, (string) $response->getBody());
      $file = File::create([
        "uri" => $uri,
        "status" => 1,
        "uid" => 1,
      ]);
      $file->save();
    }
    if (!$file instanceof File) {
      return NULL;
    }

    $mediaStorage = \Drupal::entityTypeManager()->getStorage("media");
    $name = "Catalog - " . $mediaId;
    $existingMedia = $mediaStorage->loadByProperties([
      "bundle" => "image",
      "name" => $name,
    ]);
    if ($existingMedia) {
      $media = reset($existingMedia);
      return $media instanceof Media ? $media : NULL;
    }

    $media = Media::create([
      "bundle" => "image",
      "langcode" => "ro",
      "name" => $name,
      "status" => 1,
      "field_media_image" => [
        "target_id" => $file->id(),
        "alt" => $altRo,
      ],
    ]);
    $media->save();
    if ($altRu !== "" && !$media->hasTranslation("ru")) {
      $ru = $media->addTranslation("ru", []);
      $image = $media->get("field_media_image")->first();
      if ($image) {
        $value = $image->getValue();
        $value["alt"] = $altRu;
        $ru->set("field_media_image", $value);
      }
      $ru->save();
    }
    return $media;
  }

  private function setTermDescription(Term $term, string $ro, string $ru): void {
    $htmlRo = $ro === "" ? "" : "<p>" . $ro . "</p>";
    $htmlRu = $ru === "" ? "" : "<p>" . $ru . "</p>";
    if ($term->hasField("description")) {
      $term->set("description", ["value" => $htmlRo, "format" => "basic_html"]);
    }
    if ($term->hasField("field_intro")) {
      $term->set("field_intro", ["value" => $htmlRo, "format" => "basic_html"]);
    }
    $term->save();
    $translation = $term->hasTranslation("ru") ? $term->getTranslation("ru") : $term->addTranslation("ru", []);
    if ($translation->hasField("description")) {
      $translation->set("description", ["value" => $htmlRu, "format" => "basic_html"]);
    }
    if ($translation->hasField("field_intro")) {
      $translation->set("field_intro", ["value" => $htmlRu, "format" => "basic_html"]);
    }
    $translation->save();
  }

  private function loadTermByName(string $vid, string $name): ?Term {
    $terms = \Drupal::entityTypeManager()->getStorage("taxonomy_term")->loadByProperties([
      "vid" => $vid,
      "name" => $name,
    ]);
    $term = $terms ? reset($terms) : NULL;
    return $term instanceof Term ? $term : NULL;
  }

  private function loadOrCreateChildTerm(Term $parent, string $nameRo, string $nameRu, int $weight): Term {
    $existing = $this->loadTermByName("category", $nameRo);
    if ($existing instanceof Term) {
      $existing->set("parent", ["target_id" => (int) $parent->id()]);
      $existing->setWeight($weight);
      $existing->save();
      $term = $existing;
    }
    else {
      $term = Term::create([
        "vid" => "category",
        "langcode" => "ro",
        "name" => $nameRo,
        "parent" => ["target_id" => (int) $parent->id()],
        "weight" => $weight,
        "status" => 1,
      ]);
      if ($term->hasField("field_show_on_home")) {
        $term->set("field_show_on_home", 0);
      }
      $term->save();
    }
    $ru = $term->hasTranslation("ru") ? $term->getTranslation("ru") : $term->addTranslation("ru", []);
    $ru->setName($nameRu);
    $ru->save();
    return $term;
  }

}

$seeder = new IndartQaPagesFixSeeder();
$seeder->run();
