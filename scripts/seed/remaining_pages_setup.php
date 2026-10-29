<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\editor\Entity\Editor;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\paragraphs\Entity\ParagraphsType;

/**
 * Creates paragraph types/fields for remaining marketing pages.
 *
 * ddev exec ./vendor/bin/drush php:script scripts/seed/remaining_pages_setup.php
 */
final class IndartRemainingPagesSetup {

  public function run(): void {
    $this->ensureParagraphTypes();
    $this->ensureFields();
    $this->ensureDisplays();
    $this->ensureTranslation();
    $this->ensurePageFieldBundles();
    if (\Drupal::service("plugin.manager.filter")->hasDefinition("indart_table_data_labels")) {
      $this->ensureEditorTables();
    }
    print "Remaining pages model setup complete.\n";
  }

  private function ensureParagraphTypes(): void {
    $types = [
      "breadcrumb_band" => "Breadcrumb band",
      "rich_text" => "Rich text",
      "faq_accordion" => "FAQ accordion",
      "contact_help" => "Contact help",
      "fabric_collection_list" => "Fabric collection list",
    ];
    foreach ($types as $id => $label) {
      $type = ParagraphsType::load($id);
      if (!$type) {
        $type = ParagraphsType::create([
          "id" => $id,
          "label" => $label,
          "description" => "",
        ]);
      }
      $behaviors = (array) $type->get("behavior_plugins");
      $behaviors["style_options"] = ["enabled" => TRUE];
      $type->set("behavior_plugins", $behaviors);
      $type->save();
    }
  }

  private function ensureFields(): void {
    $this->ensureField("paragraph", "rich_text", "field_body", "text_long", [], [
      "allowed_formats" => ["basic_html"],
    ], "Body");
    $this->ensureField("paragraph", "contact_help", "field_title", "string", [], [], "Title");
    $this->ensureField("paragraph", "contact_help", "field_lead", "text_long", [], [
      "allowed_formats" => ["basic_html"],
    ], "Text");
    $this->ensureField("paragraph", "faq_accordion", "field_title", "string", [], [], "Title");
    $this->ensureField("paragraph", "faq_accordion", "field_items", "entity_reference_revisions", [
      "target_type" => "paragraph",
    ], [
      "handler" => "default:paragraph",
      "handler_settings" => [
        "target_bundles" => ["accordion_step_item" => "accordion_step_item"],
      ],
    ], "Items", -1, FALSE, FALSE);
  }

  private function ensureDisplays(): void {
    $this->ensureFormDisplay("paragraph", "breadcrumb_band", "default");
    $this->ensureViewDisplay("paragraph", "breadcrumb_band", "default");

    $richForm = $this->loadOrCreateFormDisplay("paragraph", "rich_text");
    $richForm->setComponent("field_body", [
      "type" => "text_textarea",
      "weight" => 0,
      "settings" => ["rows" => 12, "placeholder" => ""],
    ]);
    $this->hideFormExtras($richForm);
    $richForm->save();
    $this->hideAllViewFields("paragraph", "rich_text", ["field_body"]);

    $helpForm = $this->loadOrCreateFormDisplay("paragraph", "contact_help");
    $helpForm->setComponent("field_title", [
      "type" => "string_textfield",
      "weight" => 0,
      "settings" => ["size" => 60, "placeholder" => ""],
    ]);
    $helpForm->setComponent("field_lead", [
      "type" => "text_textarea",
      "weight" => 5,
      "settings" => ["rows" => 5, "placeholder" => ""],
    ]);
    $this->hideFormExtras($helpForm);
    $helpForm->save();
    $this->hideAllViewFields("paragraph", "contact_help", ["field_title", "field_lead"]);

    $faqForm = $this->loadOrCreateFormDisplay("paragraph", "faq_accordion");
    $faqForm->setComponent("field_title", [
      "type" => "string_textfield",
      "weight" => 0,
      "settings" => ["size" => 60, "placeholder" => ""],
    ]);
    $faqForm->setComponent("field_items", [
      "type" => "entity_reference_paragraphs",
      "weight" => 5,
      "settings" => [
        "title" => "Item",
        "title_plural" => "Items",
        "edit_mode" => "open",
        "add_mode" => "button",
        "form_display_mode" => "default",
        "default_paragraph_type" => "accordion_step_item",
      ],
    ]);
    $this->hideFormExtras($faqForm);
    $faqForm->save();
    $this->hideAllViewFields("paragraph", "faq_accordion", ["field_title", "field_items"]);

    $this->ensureFormDisplay("paragraph", "fabric_collection_list", "default");
    $this->ensureViewDisplay("paragraph", "fabric_collection_list", "default");
  }

  private function ensureTranslation(): void {
    foreach ([
      "breadcrumb_band",
      "rich_text",
      "faq_accordion",
      "contact_help",
      "fabric_collection_list",
    ] as $bundle) {
      $this->enableTranslation("paragraph", $bundle);
    }
  }

  private function ensurePageFieldBundles(): void {
    $field = FieldConfig::loadByName("node", "page", "field_components");
    if (!$field) {
      return;
    }
    $handlerSettings = (array) $field->getSetting("handler_settings");
    $targetBundles = (array) ($handlerSettings["target_bundles"] ?? []);
    foreach ([
      "breadcrumb_band",
      "rich_text",
      "faq_accordion",
      "contact_help",
      "fabric_collection_list",
    ] as $bundle) {
      $targetBundles[$bundle] = $bundle;
    }
    $handlerSettings["target_bundles"] = $targetBundles;
    $field->setSetting("handler_settings", $handlerSettings);
    $field->save();
  }

  private function ensureEditorTables(): void {
    $format = FilterFormat::load("basic_html");
    if ($format) {
      $filters = $format->get("filters") ?? [];
      $html = $filters["filter_html"]["settings"]["allowed_html"] ?? "";
      foreach ([
        '<p class="note">',
        "<table>",
        "<caption>",
        "<tbody>",
        "<thead>",
        "<tfoot>",
        "<tr>",
        "<td colspan rowspan data-label>",
        "<th colspan rowspan>",
      ] as $tag) {
        if (!str_contains($html, $tag) && !str_contains($html, explode(" ", $tag)[0])) {
          $html .= " " . $tag;
        }
      }
      if (!str_contains($html, 'class="note"')) {
        $html = str_replace("<p>", '<p class="note">', $html);
      }
      $filters["filter_html"]["settings"]["allowed_html"] = $html;
      $filters["indart_table_data_labels"] = [
        "id" => "indart_table_data_labels",
        "provider" => "indart_site",
        "status" => TRUE,
        "weight" => 0,
        "settings" => [],
      ];
      $format->set("filters", $filters);
      $format->save();
    }

    $editor = Editor::load("basic_html");
    if (!$editor) {
      return;
    }
    $settings = $editor->getSettings();
    $items = $settings["toolbar"]["items"] ?? [];
    foreach (["insertTable", "style"] as $tool) {
      if (!in_array($tool, $items, TRUE)) {
        $items[] = $tool;
      }
    }
    $settings["toolbar"]["items"] = $items;
    $settings["plugins"]["ckeditor5_table"] = [
      "properties" => [
        "table" => TRUE,
        "cell" => TRUE,
      ],
    ];
    $settings["plugins"]["ckeditor5_style"] = [
      "styles" => [
        ["label" => "Note", "element" => '<p class="note">'],
      ],
    ];
    $editor->setSettings($settings);
    $editor->save();
  }

  private function ensureField(
    string $entityType,
    string $bundle,
    string $fieldName,
    string $storageType,
    array $storageSettings,
    array $instanceSettings,
    string $label,
    int $cardinality = 1,
    bool $required = FALSE,
    bool $translatable = TRUE,
  ): void {
    $storage = FieldStorageConfig::loadByName($entityType, $fieldName);
    if (!$storage) {
      FieldStorageConfig::create([
        "entity_type" => $entityType,
        "field_name" => $fieldName,
        "type" => $storageType,
        "settings" => $storageSettings,
        "cardinality" => $cardinality,
        "translatable" => $translatable,
      ])->save();
    }
    $field = FieldConfig::loadByName($entityType, $bundle, $fieldName);
    if ($field) {
      return;
    }
    FieldConfig::create([
      "entity_type" => $entityType,
      "bundle" => $bundle,
      "field_name" => $fieldName,
      "label" => $label,
      "required" => $required,
      "settings" => $instanceSettings,
      "translatable" => $translatable,
    ])->save();
  }

  private function ensureFormDisplay(string $entityType, string $bundle, string $mode): void {
    $this->loadOrCreateFormDisplay($entityType, $bundle, $mode)->save();
  }

  private function ensureViewDisplay(string $entityType, string $bundle, string $mode): void {
    $this->loadOrCreateViewDisplay($entityType, $bundle, $mode)->save();
  }

  private function loadOrCreateFormDisplay(string $entityType, string $bundle, string $mode = "default"): EntityFormDisplay {
    $id = "{$entityType}.{$bundle}.{$mode}";
    $display = EntityFormDisplay::load($id);
    if ($display instanceof EntityFormDisplay) {
      return $display;
    }
    return EntityFormDisplay::create([
      "targetEntityType" => $entityType,
      "bundle" => $bundle,
      "mode" => $mode,
      "status" => TRUE,
    ]);
  }

  private function loadOrCreateViewDisplay(string $entityType, string $bundle, string $mode = "default"): EntityViewDisplay {
    $id = "{$entityType}.{$bundle}.{$mode}";
    $display = EntityViewDisplay::load($id);
    if ($display instanceof EntityViewDisplay) {
      return $display;
    }
    return EntityViewDisplay::create([
      "targetEntityType" => $entityType,
      "bundle" => $bundle,
      "mode" => $mode,
      "status" => TRUE,
    ]);
  }

  private function hideFormExtras(EntityFormDisplay $display): void {
    $display->removeComponent("created");
    $display->removeComponent("status");
  }

  /**
   * @param array<int, string> $fields
   */
  private function hideAllViewFields(string $entityType, string $bundle, array $fields): void {
    $display = $this->loadOrCreateViewDisplay($entityType, $bundle);
    foreach ($fields as $field) {
      $display->removeComponent($field);
    }
    $display->save();
  }

  private function enableTranslation(string $entityType, string $bundle): void {
    $settings = ContentLanguageSettings::loadByEntityTypeBundle($entityType, $bundle);
    if (!$settings) {
      $settings = ContentLanguageSettings::create([
        "target_entity_type_id" => $entityType,
        "target_bundle" => $bundle,
        "default_langcode" => "site_default",
        "language_alterable" => TRUE,
      ]);
    }
    $settings->setDefaultLangcode("site_default");
    $settings->setLanguageAlterable(TRUE);
    $settings->setThirdPartySetting("content_translation", "enabled", TRUE);
    $settings->save();
  }

}

(new IndartRemainingPagesSetup())->run();
