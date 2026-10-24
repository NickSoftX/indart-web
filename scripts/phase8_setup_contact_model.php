<?php

declare(strict_types=1);

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\paragraphs\Entity\ParagraphsType;

final class IndartPhase8ContactModel {

  public function run(): void {
    $this->ensureParagraphTypes();
    $this->ensureFields();
    $this->ensureDisplays();
    $this->ensureTranslations();
    $this->ensurePageFieldBundles();
  }

  private function ensureParagraphTypes(): void {
    $types = [
      "page_header" => "Page header",
      "contact_card" => "Contact card",
      "store_location" => "Store location",
      "lead_form" => "Lead form",
      "legal_data" => "Legal data",
    ];
    foreach ($types as $id => $label) {
      if (ParagraphsType::load($id)) {
        continue;
      }
      ParagraphsType::create([
        "id" => $id,
        "label" => $label,
      ])->save();
    }
  }

  private function ensureFields(): void {
    $this->ensureField("paragraph", "page_header", "field_title", "string", [], [], "Title");
    $this->ensureField("paragraph", "page_header", "field_lead", "text_long", [], [], "Lead text");

    $this->ensureField("paragraph", "contact_card", "field_title", "string", [], [], "Company name");
    $this->ensureField("paragraph", "contact_card", "field_email", "email", [], [], "Email");
    $this->ensureField("paragraph", "contact_card", "field_links", "link", [], [], "Phone links", -1);

    $this->ensureField("paragraph", "store_location", "field_store_key", "string", [], [], "Store key", 1, TRUE, FALSE);
    $this->ensureField("paragraph", "store_location", "field_title", "string", [], [], "Store title");
    $this->ensureField("paragraph", "store_location", "field_address", "text_long", [], [], "Address");

    $this->ensureField("paragraph", "lead_form", "field_title", "string", [], [], "Title");
    $this->ensureField("paragraph", "lead_form", "field_lead", "text_long", [], [], "Lead text");
    $this->ensureField("paragraph", "lead_form", "field_webform", "entity_reference", [
      "target_type" => "webform",
    ], [
      "handler" => "default:webform",
      "handler_settings" => [],
    ], "Webform", 1, TRUE, FALSE);

    $this->ensureField("paragraph", "legal_data", "field_title", "string", [], [], "Title");
  }

  private function ensureDisplays(): void {
    $bundles = ["page_header", "contact_card", "store_location", "lead_form", "legal_data"];
    foreach ($bundles as $bundle) {
      $this->ensureFormDisplay("paragraph", $bundle, "default");
      $this->ensureViewDisplay("paragraph", $bundle, "default");
    }
  }

  private function ensureTranslations(): void {
    foreach (["page_header", "contact_card", "store_location", "lead_form", "legal_data"] as $bundle) {
      $this->enableTranslation("paragraph", $bundle);
    }
  }

  private function ensurePageFieldBundles(): void {
    $field = FieldConfig::loadByName("node", "page", "field_components");
    if (!$field) {
      return;
    }
    $targetBundles = (array) ($field->getSetting("handler_settings")["target_bundles"] ?? []);
    foreach (["page_header", "contact_card", "store_location", "lead_form", "legal_data"] as $bundle) {
      $targetBundles[$bundle] = $bundle;
    }
    $handlerSettings = (array) $field->getSetting("handler_settings");
    $handlerSettings["target_bundles"] = $targetBundles;
    $field->setSetting("handler_settings", $handlerSettings);
    $field->set("translatable", FALSE);
    $field->save();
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
    $this->ensureFieldStorage($entityType, $fieldName, $storageType, $storageSettings, $cardinality, $translatable);
    $this->ensureFieldInstance($entityType, $bundle, $fieldName, $label, $instanceSettings, $required, $translatable);
  }

  private function ensureFieldStorage(
    string $entityType,
    string $fieldName,
    string $type,
    array $settings = [],
    int $cardinality = 1,
    bool $translatable = TRUE,
  ): void {
    $storage = FieldStorageConfig::loadByName($entityType, $fieldName);
    if ($storage) {
      return;
    }
    FieldStorageConfig::create([
      "entity_type" => $entityType,
      "field_name" => $fieldName,
      "type" => $type,
      "settings" => $settings,
      "cardinality" => $cardinality,
      "translatable" => $translatable,
    ])->save();
  }

  private function ensureFieldInstance(
    string $entityType,
    string $bundle,
    string $fieldName,
    string $label,
    array $settings = [],
    bool $required = FALSE,
    bool $translatable = TRUE,
  ): void {
    $field = FieldConfig::loadByName($entityType, $bundle, $fieldName);
    if ($field) {
      if ((bool) $field->isTranslatable() !== $translatable) {
        $field->set("translatable", $translatable);
        $field->save();
      }
      return;
    }
    FieldConfig::create([
      "entity_type" => $entityType,
      "bundle" => $bundle,
      "field_name" => $fieldName,
      "label" => $label,
      "required" => $required,
      "settings" => $settings,
      "translatable" => $translatable,
    ])->save();
  }

  private function ensureFormDisplay(string $entityType, string $bundle, string $mode): void {
    $id = "{$entityType}.{$bundle}.{$mode}";
    if (EntityFormDisplay::load($id)) {
      return;
    }
    EntityFormDisplay::create([
      "targetEntityType" => $entityType,
      "bundle" => $bundle,
      "mode" => $mode,
      "status" => TRUE,
    ])->save();
  }

  private function ensureViewDisplay(string $entityType, string $bundle, string $mode): void {
    $id = "{$entityType}.{$bundle}.{$mode}";
    if (EntityViewDisplay::load($id)) {
      return;
    }
    EntityViewDisplay::create([
      "targetEntityType" => $entityType,
      "bundle" => $bundle,
      "mode" => $mode,
      "status" => TRUE,
    ])->save();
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

(new IndartPhase8ContactModel())->run();
print "Phase 8 contact model setup complete.\n";
