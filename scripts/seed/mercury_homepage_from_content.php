<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\redirect\Entity\Redirect;

/**
 * Builds homepage content from Mercury components.
 */
final class IndartMercuryHomepageSeeder {

  private const HOME_NODE_UUID = '9a37ae57-6301-452b-af59-4f8d4f1a4e4a';

  public function run(): void {
    $this->ensureParagraphSchema();
    $this->ensureNodeSchema();
    $this->seedHomepageNode();
  }

  private function ensureParagraphSchema(): void {
    $this->ensureParagraphType("hero_video", "Hero video", "Hero section with video URL and poster image.");
    $this->ensureParagraphType("icon_grid", "Icon grid", "USP or Why us section with nested items.");
    $this->ensureParagraphType("image_card_pair", "Image card pair", "Two promo cards displayed as a pair.");
    $this->ensureParagraphType("views_block", "Views block", "Embeds one curated view display.");

    $this->ensureFieldStorage("paragraph", "field_hero_video_url", "link", [], 1, TRUE);
    $this->ensureFieldStorage("paragraph", "field_hero_image_media", "entity_reference", ["target_type" => "media"], 1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_grid_variant", "list_string", ["allowed_values" => ["usp_row" => "USP row", "why_us_grid" => "Why us grid"]], 1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_grid_heading", "string", ["max_length" => 255], 1, TRUE);
    $this->ensureFieldStorage("paragraph", "field_grid_intro", "text_long", [], 1, TRUE);
    $this->ensureFieldStorage("paragraph", "field_grid_items", "entity_reference_revisions", ["target_type" => "paragraph"], -1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_pair_cards", "entity_reference_revisions", ["target_type" => "paragraph"], 2, FALSE);
    $this->ensureFieldStorage("paragraph", "field_view_machine_name", "string", ["max_length" => 128], 1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_view_display_id", "string", ["max_length" => 128], 1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_show_icon", "boolean", [], 1, FALSE);
    $this->ensureFieldStorage("paragraph", "field_tight_letter_spacing", "boolean", [], 1, FALSE);

    $this->ensureFieldConfig("paragraph", "hero_video", "field_hero_video_url", "Video URL", [
      "title" => DRUPAL_OPTIONAL,
      "link_type" => 16,
    ], TRUE);
    $this->ensureFieldConfig("paragraph", "hero_video", "field_hero_image_media", "Poster image", [
      "handler" => "default:media",
      "handler_settings" => [
        "target_bundles" => ["image" => "image"],
      ],
    ], FALSE);

    $this->ensureFieldConfig("paragraph", "icon_grid", "field_grid_variant", "Variant", [], FALSE);
    $this->ensureFieldConfig("paragraph", "icon_grid", "field_grid_heading", "Heading", [], TRUE);
    $this->ensureFieldConfig("paragraph", "icon_grid", "field_grid_intro", "Intro", [], TRUE);
    $this->ensureFieldConfig("paragraph", "icon_grid", "field_grid_items", "Items", [
      "handler" => "default:paragraph",
      "handler_settings" => [
        "target_bundles" => ["icon_item" => "icon_item"],
        "negate" => 0,
      ],
    ], FALSE);

    $this->ensureFieldConfig("paragraph", "image_card_pair", "field_pair_cards", "Cards", [
      "handler" => "default:paragraph",
      "handler_settings" => [
        "target_bundles" => ["image_card" => "image_card"],
        "negate" => 0,
      ],
    ], FALSE);

    $this->ensureFieldConfig("paragraph", "views_block", "field_view_machine_name", "View machine name", [], FALSE);
    $this->ensureFieldConfig("paragraph", "views_block", "field_view_display_id", "View display ID", [], FALSE);

    $this->ensureFieldConfig("paragraph", "icon_item", "field_show_icon", "Show icon", [], FALSE);
    $this->ensureFieldConfig("paragraph", "section_heading", "field_tight_letter_spacing", "Tight letter spacing", [], FALSE);

    $this->ensureParagraphTranslation("hero_video");
    $this->ensureParagraphTranslation("icon_grid");
    $this->ensureParagraphTranslation("image_card_pair");
    $this->ensureParagraphTranslation("views_block");
    $this->ensureParagraphTranslation("icon_item");
    $this->ensureParagraphTranslation("image_card");
    $this->ensureParagraphTranslation("section_heading");

    $this->ensureParagraphFormDisplay();
    $this->ensureParagraphViewDisplay();
  }

  private function ensureNodeSchema(): void {
    $this->ensureFieldStorage("node", "field_needs_translation", "boolean", [], 1, TRUE);
    $this->ensureFieldConfig("node", "page", "field_needs_translation", "Needs translation", [], TRUE);

    $componentsStorage = FieldStorageConfig::loadByName("node", "field_components");
    if ($componentsStorage) {
      $componentsStorage->setTranslatable(FALSE)->save();
    }

    $components = FieldConfig::loadByName("node", "page", "field_components");
    if ($components) {
      $settings = $components->getSettings();
      $settings["handler"] = "default:paragraph";
      $settings["handler_settings"]["target_bundles"] = [
        "hero_video" => "hero_video",
        "icon_grid" => "icon_grid",
        "image_card_pair" => "image_card_pair",
        "section_heading" => "section_heading",
        "views_block" => "views_block",
      ];
      $settings["handler_settings"]["negate"] = 0;
      $components->set("settings", $settings);
      $components->setTranslatable(FALSE);
      $components->save();
    }

    $formDisplay = EntityFormDisplay::load("node.page.default");
    if ($formDisplay) {
      $formDisplay->setComponent("field_needs_translation", [
        "type" => "boolean_checkbox",
        "weight" => 90,
      ]);
      $formDisplay->save();
    }

    $viewDisplay = EntityViewDisplay::load("node.page.full");
    if ($viewDisplay) {
      $viewDisplay->setComponent("field_needs_translation", [
        "type" => "boolean",
        "label" => "hidden",
        "settings" => ["format" => "default"],
        "weight" => 91,
        "region" => "hidden",
      ]);
      $viewDisplay->save();
    }
  }

  private function ensureParagraphFormDisplay(): void {
    $this->setParagraphForm("hero_video", [
      "field_hero_image_media" => ["type" => "media_library_widget", "weight" => 0],
      "field_hero_video_url" => ["type" => "link_default", "weight" => 1],
    ]);
    $this->setParagraphForm("icon_grid", [
      "field_grid_variant" => ["type" => "options_select", "weight" => 0],
      "field_grid_heading" => ["type" => "string_textfield", "weight" => 1],
      "field_grid_intro" => ["type" => "text_textarea", "weight" => 2],
      "field_grid_items" => ["type" => "entity_reference_paragraphs", "weight" => 3],
    ]);
    $this->setParagraphForm("image_card_pair", [
      "field_pair_cards" => ["type" => "entity_reference_paragraphs", "weight" => 0],
    ]);
    $this->setParagraphForm("views_block", [
      "field_view_machine_name" => ["type" => "string_textfield", "weight" => 0],
      "field_view_display_id" => ["type" => "string_textfield", "weight" => 1],
    ]);
    $this->setParagraphForm("icon_item", [
      "field_icon_media" => ["type" => "media_library_widget", "weight" => 0],
      "field_show_icon" => ["type" => "boolean_checkbox", "weight" => 1],
      "field_icon_title" => ["type" => "string_textfield", "weight" => 2],
      "field_icon_text" => ["type" => "string_textarea", "weight" => 3],
    ]);
    $this->setParagraphForm("section_heading", [
      "field_section_title" => ["type" => "string_textfield", "weight" => 0],
      "field_section_intro" => ["type" => "text_textarea", "weight" => 1],
      "field_tight_letter_spacing" => ["type" => "boolean_checkbox", "weight" => 2],
    ]);
  }

  private function ensureParagraphViewDisplay(): void {
    $this->setParagraphView("hero_video", [
      "field_hero_image_media" => ["type" => "entity_reference_entity_view", "label" => "hidden", "weight" => 0],
      "field_hero_video_url" => ["type" => "link", "label" => "hidden", "weight" => 1],
    ]);
    $this->setParagraphView("icon_grid", [
      "field_grid_variant" => ["type" => "list_default", "label" => "hidden", "weight" => 0],
      "field_grid_heading" => ["type" => "string", "label" => "hidden", "weight" => 1],
      "field_grid_intro" => ["type" => "text_default", "label" => "hidden", "weight" => 2],
      "field_grid_items" => ["type" => "entity_reference_revisions_entity_view", "label" => "hidden", "weight" => 3],
    ]);
    $this->setParagraphView("image_card_pair", [
      "field_pair_cards" => ["type" => "entity_reference_revisions_entity_view", "label" => "hidden", "weight" => 0],
    ]);
    $this->setParagraphView("views_block", [
      "field_view_machine_name" => ["type" => "string", "label" => "hidden", "weight" => 0],
      "field_view_display_id" => ["type" => "string", "label" => "hidden", "weight" => 1],
    ]);
    $this->setParagraphView("icon_item", [
      "field_icon_media" => ["type" => "entity_reference_entity_view", "label" => "hidden", "weight" => 0],
      "field_show_icon" => ["type" => "boolean", "label" => "hidden", "weight" => 1],
      "field_icon_title" => ["type" => "string", "label" => "hidden", "weight" => 2],
      "field_icon_text" => ["type" => "string", "label" => "hidden", "weight" => 3],
    ]);
    $this->setParagraphView("section_heading", [
      "field_section_title" => ["type" => "string", "label" => "hidden", "weight" => 0],
      "field_section_intro" => ["type" => "text_default", "label" => "hidden", "weight" => 1],
      "field_tight_letter_spacing" => ["type" => "boolean", "label" => "hidden", "weight" => 2],
    ]);
  }

  private function setParagraphForm(string $bundle, array $components): void {
    $id = "paragraph.$bundle.default";
    $display = EntityFormDisplay::load($id);
    if (!$display) {
      $display = EntityFormDisplay::create([
        "targetEntityType" => "paragraph",
        "bundle" => $bundle,
        "mode" => "default",
        "status" => TRUE,
      ]);
    }
    foreach ($components as $fieldName => $component) {
      $display->setComponent($fieldName, $component + ["region" => "content", "settings" => [], "third_party_settings" => []]);
    }
    $display->save();
  }

  private function setParagraphView(string $bundle, array $components): void {
    $id = "paragraph.$bundle.default";
    $display = EntityViewDisplay::load($id);
    if (!$display) {
      $display = EntityViewDisplay::create([
        "targetEntityType" => "paragraph",
        "bundle" => $bundle,
        "mode" => "default",
        "status" => TRUE,
      ]);
    }
    foreach ($components as $fieldName => $component) {
      $display->setComponent($fieldName, $component + ["region" => "content", "settings" => [], "third_party_settings" => []]);
    }
    $display->save();
  }

  private function seedHomepageNode(): void {
    $heroBlock = $this->loadBlock("hero_slider", "Homepage hero slider");
    $uspBlock = $this->loadBlock("icon_grid", "Homepage USP row");
    $promoLeft = $this->loadBlock("cta_banner", "Homepage promo left");
    $promoRight = $this->loadBlock("cta_banner", "Homepage promo right");
    $catalogHeading = $this->loadBlock("cta_banner", "Homepage catalog heading");
    $whyBlock = $this->loadBlock("icon_grid", "Homepage why us");

    $components = [];
    if ($heroBlock) {
      $components[] = ["entity" => $this->buildHeroParagraph($heroBlock)];
    }
    if ($uspBlock) {
      $components[] = ["entity" => $this->buildIconGridParagraph($uspBlock)];
    }
    if ($promoLeft && $promoRight) {
      $components[] = ["entity" => $this->buildImagePairParagraph($promoLeft, $promoRight)];
    }
    if ($catalogHeading) {
      $components[] = ["entity" => $this->buildSectionHeadingParagraph($catalogHeading)];
    }
    $components[] = ["entity" => $this->buildViewsBlockParagraph()];
    if ($whyBlock) {
      $components[] = ["entity" => $this->buildIconGridParagraph($whyBlock)];
    }

    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $existingByUuid = $storage->loadByProperties([
      "uuid" => self::HOME_NODE_UUID,
    ]);
    $node = $existingByUuid ? reset($existingByUuid) : NULL;
    if (!$node) {
      $existingByTitle = $storage->loadByProperties([
        "type" => "page",
        "title" => "INDART Home",
        "langcode" => "ro",
      ]);
      if ($existingByTitle) {
        usort($existingByTitle, static fn($a, $b): int => (int) $a->id() <=> (int) $b->id());
        $node = reset($existingByTitle);
      }
    }
    if (!$node) {
      $node = Node::create([
        "type" => "page",
        "langcode" => "ro",
        "uuid" => self::HOME_NODE_UUID,
        "title" => "INDART Home",
        "status" => 1,
      ]);
    }
    $this->deduplicateHomepageNodes((int) $node->id());
    $node->set("field_components", $components);
    if ($node->hasField("path")) {
      $node->set("path", [
        "alias" => "",
        "pathauto" => 0,
      ]);
    }
    if ($node->hasField("field_needs_translation")) {
      $node->set("field_needs_translation", 1);
    }
    $node->save();

    $ru = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", [
      "title" => "INDART Home",
      "status" => 1,
    ]);
    if ($ru->hasField("field_components") && $ru->getFieldDefinition("field_components")->isTranslatable()) {
      $ru->set("field_components", $components);
    }
    if ($ru->hasField("field_needs_translation")) {
      $ru->set("field_needs_translation", 1);
    }
    if ($ru->hasField("path")) {
      $ru->set("path", [
        "alias" => "",
        "pathauto" => 0,
      ]);
    }
    $ru->save();

    $this->cleanupHomepageAliases((int) $node->id());
    $this->cleanupLegacyHomepageRedirects();
    $this->upsertHomepageRedirect("home", "/", "ro");
    $this->upsertHomepageRedirect("home", "/", "ru");
    $this->upsertHomepageRedirect("indart-home-0", "/", "ro");
    $this->upsertHomepageRedirect("indart-home-0", "/", "ru");
    $this->setFrontPage((int) $node->id());
  }

  private function buildHeroParagraph(object $block): Paragraph {
    $paragraph = Paragraph::create([
      "type" => "hero_video",
      "langcode" => "ro",
    ]);

    $posterMedia = $this->loadMediaByName("image", "Seed - hero-poster-source.jpg");
    if ($posterMedia) {
      $paragraph->set("field_hero_image_media", ["target_id" => $posterMedia->id()]);
    }
    else {
      $slides = $block->hasField("field_slides") ? $block->get("field_slides")->referencedEntities() : [];
      if (!empty($slides)) {
        $slide = reset($slides);
        $media = $slide?->get("field_slide_image")->entity ?? NULL;
        if ($media) {
          $paragraph->set("field_hero_image_media", ["target_id" => $media->id()]);
        }
      }
    }
    $paragraph->save();

    $ru = $paragraph->addTranslation("ru", []);
    if (!$paragraph->get("field_hero_image_media")->isEmpty()) {
      $ru->set("field_hero_image_media", $paragraph->get("field_hero_image_media")->getValue());
    }
    $ru->save();

    return $paragraph;
  }

  private function loadMediaByName(string $bundle, string $name): ?object {
    $storage = \Drupal::entityTypeManager()->getStorage("media");
    $entities = $storage->loadByProperties([
      "bundle" => $bundle,
      "name" => $name,
      "langcode" => "ro",
    ]);
    return $entities ? reset($entities) : NULL;
  }

  private function buildIconGridParagraph(object $block): Paragraph {
    $paragraph = Paragraph::create([
      "type" => "icon_grid",
      "langcode" => "ro",
      "field_grid_variant" => (string) ($block->get("field_icon_variant")->value ?: "usp_row"),
      "field_grid_heading" => (string) $block->get("field_icon_heading")->value,
      "field_grid_intro" => [
        "value" => (string) $block->get("field_icon_intro")->value,
        "format" => (string) ($block->get("field_icon_intro")->format ?: "basic_html"),
      ],
    ]);

    $items = [];
    foreach ($block->get("field_icon_items")->referencedEntities() as $item) {
      $items[] = ["entity" => $this->buildIconItemParagraph($item)];
    }
    $paragraph->set("field_grid_items", $items);
    $paragraph->save();

    $sourceRu = $block->hasTranslation("ru") ? $block->getTranslation("ru") : $block;
    $ru = $paragraph->addTranslation("ru", [
      "field_grid_heading" => (string) $sourceRu->get("field_icon_heading")->value,
      "field_grid_intro" => [
        "value" => (string) $sourceRu->get("field_icon_intro")->value,
        "format" => (string) ($sourceRu->get("field_icon_intro")->format ?: "basic_html"),
      ],
    ]);
    $ru->save();

    return $paragraph;
  }

  private function buildIconItemParagraph(object $source): Paragraph {
    $paragraph = Paragraph::create([
      "type" => "icon_item",
      "langcode" => "ro",
      "field_icon_title" => (string) $source->get("field_icon_title")->value,
      "field_icon_text" => (string) $source->get("field_icon_text")->value,
      "field_show_icon" => 0,
    ]);
    $media = $source->get("field_icon_media")->entity ?? NULL;
    if ($media) {
      $paragraph->set("field_icon_media", ["target_id" => $media->id()]);
    }
    $paragraph->save();

    $sourceRu = $source->hasTranslation("ru") ? $source->getTranslation("ru") : $source;
    $ru = $paragraph->addTranslation("ru", [
      "field_icon_title" => (string) $sourceRu->get("field_icon_title")->value,
      "field_icon_text" => (string) $sourceRu->get("field_icon_text")->value,
      "field_show_icon" => 0,
    ]);
    if ($media) {
      $ru->set("field_icon_media", ["target_id" => $media->id()]);
    }
    $ru->save();

    return $paragraph;
  }

  private function buildImagePairParagraph(object $leftBlock, object $rightBlock): Paragraph {
    $paragraph = Paragraph::create([
      "type" => "image_card_pair",
      "langcode" => "ro",
    ]);
    $left = $this->buildImageCardParagraph($leftBlock);
    $right = $this->buildImageCardParagraph($rightBlock);
    $paragraph->set("field_pair_cards", [
      ["entity" => $left],
      ["entity" => $right],
    ]);
    $paragraph->save();
    $paragraph->addTranslation("ru")->save();
    return $paragraph;
  }

  private function buildImageCardParagraph(object $block): Paragraph {
    $link = $block->get("field_link")->first();
    $lines = $this->extractLines((string) $block->get("field_text")->value);
    $subtitle = $lines[0] ?? "";
    $cta = $lines[1] ?? "";

    $paragraph = Paragraph::create([
      "type" => "image_card",
      "langcode" => "ro",
      "field_card_title" => (string) ($link?->title ?? ""),
      "field_card_subtitle" => $subtitle,
      "field_card_link" => [
        "uri" => $this->promoCardUri((string) ($link?->title ?? ""), (string) ($link?->uri ?? "")),
        "title" => $cta,
      ],
    ]);
    $media = $block->get("field_image")->entity ?? NULL;
    if ($media) {
      $paragraph->set("field_card_image_media", ["target_id" => $media->id()]);
    }
    $paragraph->save();

    $sourceRu = $block->hasTranslation("ru") ? $block->getTranslation("ru") : $block;
    $ruLink = $sourceRu->get("field_link")->first();
    $ruLines = $this->extractLines((string) $sourceRu->get("field_text")->value);
    $ru = $paragraph->addTranslation("ru", [
      "field_card_title" => (string) ($ruLink?->title ?? (string) ($link?->title ?? "")),
      "field_card_subtitle" => $ruLines[0] ?? $subtitle,
      "field_card_link" => [
        "uri" => $this->promoCardUri((string) ($ruLink?->title ?? ($link?->title ?? "")), (string) ($ruLink?->uri ?? ($link?->uri ?? ""))),
        "title" => $ruLines[1] ?? $cta,
      ],
    ]);
    if ($media) {
      $ru->set("field_card_image_media", ["target_id" => $media->id()]);
    }
    $ru->save();

    return $paragraph;
  }

  private function buildSectionHeadingParagraph(object $block): Paragraph {
    $link = $block->get("field_link")->first();
    $lines = $this->extractLines((string) $block->get("field_text")->value);
    $paragraph = Paragraph::create([
      "type" => "section_heading",
      "langcode" => "ro",
      "field_section_title" => (string) ($link?->title ?? ""),
      "field_section_intro" => [
        "value" => $lines[0] ?? "",
        "format" => "basic_html",
      ],
      "field_tight_letter_spacing" => 0,
    ]);
    $paragraph->save();

    $sourceRu = $block->hasTranslation("ru") ? $block->getTranslation("ru") : $block;
    $ruLink = $sourceRu->get("field_link")->first();
    $ruLines = $this->extractLines((string) $sourceRu->get("field_text")->value);
    $ru = $paragraph->addTranslation("ru", [
      "field_section_title" => (string) ($ruLink?->title ?? (string) ($link?->title ?? "")),
      "field_section_intro" => [
        "value" => $ruLines[0] ?? ($lines[0] ?? ""),
        "format" => "basic_html",
      ],
      "field_tight_letter_spacing" => 0,
    ]);
    $ru->save();

    return $paragraph;
  }

  private function buildViewsBlockParagraph(): Paragraph {
    $paragraph = Paragraph::create([
      "type" => "views_block",
      "langcode" => "ro",
      "field_view_machine_name" => "category_cards",
      "field_view_display_id" => "block_home",
    ]);
    $paragraph->save();
    $paragraph->addTranslation("ru")->save();
    return $paragraph;
  }

  private function extractLines(string $value): array {
    if ($value === "") {
      return [];
    }
    $normalized = preg_replace("/<br\\s*\\/?>/i", "\n", $value) ?? $value;
    $plain = html_entity_decode(strip_tags($normalized), ENT_QUOTES | ENT_HTML5, "UTF-8");
    $plain = str_replace(["\r\n", "\r"], "\n", $plain);
    return array_values(array_filter(array_map(
      static fn(string $line): string => trim($line),
      explode("\n", $plain)
    ), static fn(string $line): bool => $line !== ""));
  }

  private function loadBlock(string $bundle, string $info): ?object {
    $storage = \Drupal::entityTypeManager()->getStorage("block_content");
    $items = $storage->loadByProperties([
      "type" => $bundle,
      "info" => $info,
      "langcode" => "ro",
    ]);
    return $items ? reset($items) : NULL;
  }

  private function setFrontPage(int $nodeId): void {
    if ($nodeId <= 0) {
      return;
    }
    \Drupal::configFactory()->getEditable("system.site")->set("page.front", "/node/{$nodeId}")->save();
  }

  private function upsertAlias(string $path, string $alias, string $langcode): void {
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
    $existing = $storage->loadByProperties([
      "path" => $path,
      "langcode" => $langcode,
    ]);
    foreach ($existing as $entity) {
      $entity->delete();
    }
    PathAlias::create([
      "path" => $path,
      "alias" => $alias,
      "langcode" => $langcode,
    ])->save();
  }

  private function cleanupHomepageAliases(int $homeNodeId): void {
    if ($homeNodeId <= 0) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage("path_alias");
    $aliases = [
      "/home",
    ];
    foreach ($aliases as $alias) {
      $items = $storage->loadByProperties([
        "alias" => $alias,
      ]);
      foreach ($items as $item) {
        $item->delete();
      }
    }
    $indartAliasIds = $storage->getQuery()
      ->condition("alias", "/indart-home", "STARTS_WITH")
      ->accessCheck(FALSE)
      ->execute();
    foreach ($storage->loadMultiple($indartAliasIds) as $item) {
      $item->delete();
    }
    $nodeAliases = $storage->loadByProperties([
      "path" => "/node/" . $homeNodeId,
    ]);
    foreach ($nodeAliases as $item) {
      $item->delete();
    }
  }

  private function deduplicateHomepageNodes(int $keepNid): void {
    if ($keepNid <= 0) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage("node");
    $ids = $storage->getQuery()
      ->condition("type", "page")
      ->condition("title", "INDART Home")
      ->accessCheck(FALSE)
      ->execute();
    foreach ($storage->loadMultiple($ids) as $node) {
      if ((int) $node->id() === $keepNid) {
        continue;
      }
      $node->delete();
    }
  }

  private function upsertHomepageRedirect(string $sourcePath, string $targetPath, string $langcode): void {
    $sourcePath = trim($sourcePath, "/");
    if ($sourcePath === "") {
      return;
    }
    $targetPath = "/" . ltrim($targetPath, "/");
    $langcode = trim($langcode);
    if ($langcode === "") {
      $langcode = "ro";
    }
    $storage = \Drupal::entityTypeManager()->getStorage("redirect");
    $existing = $storage->loadByProperties([
      "redirect_source.path" => $sourcePath,
      "language" => $langcode,
    ]);
    /** @var \Drupal\redirect\RedirectInterface $redirect */
    $redirect = $existing ? reset($existing) : Redirect::create();
    $redirect->setSource($sourcePath);
    $redirect->setRedirect($targetPath, []);
    $redirect->setStatusCode(301);
    $language = \Drupal::languageManager()->getLanguage($langcode) ?? \Drupal::languageManager()->getLanguage("ro");
    $redirect->setLanguage($language);
    $redirect->save();
  }

  private function cleanupLegacyHomepageRedirects(): void {
    $storage = \Drupal::entityTypeManager()->getStorage("redirect");
    foreach (["ru/home", "ru/indart-home-0"] as $sourcePath) {
      $items = $storage->loadByProperties([
        "redirect_source.path" => $sourcePath,
      ]);
      foreach ($items as $item) {
        $item->delete();
      }
    }
  }

  private function ensureParagraphType(string $id, string $label, string $description): void {
    $storage = \Drupal::entityTypeManager()->getStorage("paragraphs_type");
    $bundle = $storage->load($id);
    if (!$bundle) {
      $bundle = ParagraphsType::create([
        "id" => $id,
        "label" => $label,
      ]);
    }
    $bundle->set("description", $description);
    $bundle->save();
  }

  private function ensureFieldStorage(string $entityType, string $fieldName, string $type, array $settings, int $cardinality, bool $translatable): void {
    $storage = FieldStorageConfig::loadByName($entityType, $fieldName);
    if (!$storage) {
      $storage = FieldStorageConfig::create([
        "field_name" => $fieldName,
        "entity_type" => $entityType,
        "type" => $type,
        "settings" => $settings,
        "cardinality" => $cardinality,
        "translatable" => $translatable,
      ]);
      $storage->save();
      return;
    }
    $storage->set("settings", $settings);
    $storage->setCardinality($cardinality);
    $storage->setTranslatable($translatable);
    $storage->save();
  }

  private function ensureFieldConfig(string $entityType, string $bundle, string $fieldName, string $label, array $settings, bool $translatable): void {
    $field = FieldConfig::loadByName($entityType, $bundle, $fieldName);
    if (!$field) {
      $field = FieldConfig::create([
        "field_name" => $fieldName,
        "entity_type" => $entityType,
        "bundle" => $bundle,
        "label" => $label,
      ]);
    }
    $field->set("settings", $settings);
    $field->setTranslatable($translatable);
    $field->save();
  }

  private function ensureParagraphTranslation(string $bundle): void {
    $settings = ContentLanguageSettings::loadByEntityTypeBundle("paragraph", $bundle);
    if (!$settings) {
      $settings = ContentLanguageSettings::create([
        "target_entity_type_id" => "paragraph",
        "target_bundle" => $bundle,
        "id" => "paragraph.$bundle",
        "default_langcode" => "site_default",
        "language_alterable" => TRUE,
      ]);
    }
    $settings->setDefaultLangcode("site_default");
    $settings->setLanguageAlterable(TRUE);
    $settings->setThirdPartySetting("content_translation", "enabled", TRUE);
    $settings->save();
  }

  private function promoCardUri(string $title, string $fallback = ""): string {
    $normalized = mb_strtolower(trim($title));
    if (in_array($normalized, ["mobilier personalizat", "мебель на заказ", "мебель под заказ", "индивидуальная мебель", "mobilier la comandă", "mobilă la comandă"], TRUE)) {
      $uri = $this->resolveNodeUriByAlias("/mobila-la-comanda");
      if ($uri) {
        return $uri;
      }
    }
    if (in_array($normalized, ["mobilier tapițat", "мягкая мебель", "мобильная мебель", "mobilă tapițată"], TRUE)) {
      $uri = $this->resolveTermUriByName("Mobilier tapițat");
      if ($uri) {
        return $uri;
      }
    }
    $fallback = trim($fallback);
    if ($fallback !== "" && $fallback !== "internal:/" && $fallback !== "route:<front>") {
      return $fallback;
    }
    return "internal:/";
  }

  private function resolveNodeUriByAlias(string $alias): ?string {
    $path = (string) \Drupal::service("path_alias.manager")->getPathByAlias($alias, "ro");
    if (preg_match('#^/node/(\d+)$#', $path, $matches)) {
      return "entity:node/" . (int) $matches[1];
    }
    return NULL;
  }

  private function resolveTermUriByName(string $name): ?string {
    $termPath = (string) \Drupal::service("path_alias.manager")->getPathByAlias("/catalog/mobilier-tapitat", "ro");
    if (preg_match('#^/taxonomy/term/(\d+)$#', $termPath, $matches)) {
      return "entity:taxonomy_term/" . (int) $matches[1];
    }
    $storage = \Drupal::entityTypeManager()->getStorage("taxonomy_term");
    $ids = $storage->getQuery()
      ->condition("vid", "category")
      ->condition("name", $name)
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
    $id = (int) reset($ids);
    return $id > 0 ? "entity:taxonomy_term/" . $id : NULL;
  }

}
