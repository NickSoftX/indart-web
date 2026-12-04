<?php

declare(strict_types=1);

namespace Drupal\indart_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\NodeInterface;

/**
 * Config form for INDART global header/footer settings.
 */
final class SiteSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return "indart_site_settings_form";
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ["indart_site.settings"];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config("indart_site.settings");
    $managerEmails = is_array($config->get("manager_emails")) ? $config->get("manager_emails") : [];

    $form["site"] = [
      "#type" => "details",
      "#title" => $this->t("Site behavior"),
      "#open" => TRUE,
    ];
    $form["site"]["contact_page"] = [
      "#type" => "entity_autocomplete",
      "#title" => $this->t("Contact page"),
      "#target_type" => "node",
      "#selection_settings" => ["target_bundles" => ["page"]],
      "#default_value" => $this->nodeFromUuid((string) ($config->get("contact_page_uuid") ?? "")),
      "#required" => TRUE,
    ];
    $form["site"]["catalog_page"] = [
      "#type" => "entity_autocomplete",
      "#title" => $this->t("Catalog page"),
      "#target_type" => "node",
      "#selection_settings" => ["target_bundles" => ["page"]],
      "#default_value" => $this->nodeFromUuid((string) ($config->get("catalog_page_uuid") ?? "")),
    ];
    $form["site"]["custom_furniture_page"] = [
      "#type" => "entity_autocomplete",
      "#title" => $this->t("Custom furniture page"),
      "#target_type" => "node",
      "#selection_settings" => ["target_bundles" => ["page"]],
      "#default_value" => $this->nodeFromUuid((string) ($config->get("custom_furniture_page_uuid") ?? "")),
    ];
    $form["site"]["materials_page"] = [
      "#type" => "entity_autocomplete",
      "#title" => $this->t("Materials page"),
      "#target_type" => "node",
      "#selection_settings" => ["target_bundles" => ["page"]],
      "#default_value" => $this->nodeFromUuid((string) ($config->get("materials_page_uuid") ?? "")),
    ];
    $form["site"]["portfolio_page"] = [
      "#type" => "entity_autocomplete",
      "#title" => $this->t("Portfolio page"),
      "#target_type" => "node",
      "#selection_settings" => ["target_bundles" => ["page"]],
      "#default_value" => $this->nodeFromUuid((string) ($config->get("portfolio_page_uuid") ?? "")),
    ];
    $form["site"]["show_language_switcher"] = [
      "#type" => "checkbox",
      "#title" => $this->t("Show language switcher in header"),
      "#default_value" => (bool) ($config->get("show_language_switcher") ?? FALSE),
    ];

    $form["notifications"] = [
      "#type" => "details",
      "#title" => $this->t("Lead notifications"),
      "#open" => TRUE,
    ];
    $form["notifications"]["manager_emails"] = [
      "#type" => "textarea",
      "#title" => $this->t("Manager emails"),
      "#description" => $this->t("One email per line. Used by [indart:manager_emails] token."),
      "#default_value" => implode("\n", $managerEmails),
    ];

    $form["image_quality"] = [
      "#type" => "details",
      "#title" => $this->t("Image derivative quality"),
      "#open" => TRUE,
    ];
    $form["image_quality"]["image_quality_webp"] = [
      "#type" => "number",
      "#title" => $this->t("WEBP quality"),
      "#description" => $this->t("0-100. Used for WEBP derivatives generated via ImageMagick."),
      "#min" => 0,
      "#max" => 100,
      "#step" => 1,
      "#default_value" => (int) ($config->get("image_quality.webp") ?? 85),
      "#required" => TRUE,
    ];
    $form["image_quality"]["image_quality_avif"] = [
      "#type" => "number",
      "#title" => $this->t("AVIF quality"),
      "#description" => $this->t("0-100. Set to a value visually equivalent to WEBP quality for photo derivatives."),
      "#min" => 0,
      "#max" => 100,
      "#step" => 1,
      "#default_value" => (int) ($config->get("image_quality.avif") ?? 88),
      "#required" => TRUE,
    ];

    $form["chrome"] = [
      "#type" => "details",
      "#title" => $this->t("Antet și subsol", [], ["context" => "indart"]),
      "#open" => TRUE,
    ];
    $form["chrome"]["chrome_topbar_text"] = [
      "#type" => "textfield",
      "#title" => $this->t("Telefoanele din bara de sus", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.topbar_text") ?? "",
    ];
    $form["chrome"]["chrome_hours_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Program", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.hours_label") ?? "",
    ];
    $form["chrome"]["chrome_cta_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul butonului din antet", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.cta_label") ?? "",
    ];
    $form["chrome"]["chrome_cta_fragment"] = [
      "#type" => "textfield",
      "#title" => $this->t("Ancora butonului", [], ["context" => "indart"]),
      "#description" => $this->t("Se adaugă la pagina de contact, fără #. Exemplu: mesaj", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.cta_fragment") ?? "mesaj",
    ];
    $form["chrome"]["chrome_logo_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul logo-ului", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.logo_label") ?? "",
    ];
    $form["chrome"]["chrome_visit_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Adresa de vizită", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.visit_address") ?? "",
    ];
    $form["chrome"]["chrome_manifest_line"] = [
      "#type" => "textfield",
      "#title" => $this->t("Rândul de sub cifre", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.manifest_line") ?? "",
    ];
    $form["chrome"]["chrome_footer_brand"] = [
      "#type" => "textarea",
      "#title" => $this->t("Textul din subsol", [], ["context" => "indart"]),
      "#rows" => 3,
      "#default_value" => $config->get("chrome.footer_brand") ?? "",
    ];
    $form["chrome"]["chrome_skip_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul „sari la conținut”", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.skip_label") ?? "",
    ];
    $form["chrome"]["chrome_menu_open_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul de deschidere a meniului", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.menu_open_label") ?? "",
    ];
    $form["chrome"]["chrome_menu_close_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul de închidere a meniului", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.menu_close_label") ?? "",
    ];
    $form["chrome"]["chrome_nav_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Eticheta meniului", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.nav_label") ?? "",
    ];
    $form["chrome"]["chrome_drawer_nav_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Eticheta meniului pe mobil", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.drawer_nav_label") ?? "",
    ];
    $form["chrome"]["chrome_messenger_toggle"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul butonului de mesaje", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.messenger_toggle") ?? "",
    ];
    $form["chrome"]["chrome_messenger_call"] = [
      "#type" => "textfield",
      "#title" => $this->t("Textul apelului", [], ["context" => "indart"]),
      "#default_value" => $config->get("chrome.messenger_call") ?? "",
    ];

    $form["messenger"] = [
      "#type" => "details",
      "#title" => $this->t("Messengers", [], ["context" => "indart"]),
      "#open" => TRUE,
    ];
    $form["messenger"]["messenger_viber"] = [
      "#type" => "textfield",
      "#title" => $this->t("Număr Viber", [], ["context" => "indart"]),
      "#description" => $this->t("Exemplu: +37367200500", [], ["context" => "indart"]),
      "#default_value" => $config->get("messenger.viber") ?? "",
    ];
    $form["messenger"]["messenger_whatsapp"] = [
      "#type" => "textfield",
      "#title" => $this->t("Număr WhatsApp", [], ["context" => "indart"]),
      "#description" => $this->t("Exemplu: 37367200500", [], ["context" => "indart"]),
      "#default_value" => $config->get("messenger.whatsapp") ?? "",
    ];
    $form["messenger"]["messenger_telegram"] = [
      "#type" => "textfield",
      "#title" => $this->t("Nume Telegram", [], ["context" => "indart"]),
      "#description" => $this->t("Exemplu: indart", [], ["context" => "indart"]),
      "#default_value" => $config->get("messenger.telegram") ?? "",
    ];

    $legal = is_array($config->get("legal")) ? $config->get("legal") : [];
    $form["legal"] = [
      "#type" => "details",
      "#title" => $this->t("Date juridice", [], ["context" => "indart"]),
      "#open" => TRUE,
    ];
    $form["legal"]["legal_company_name"] = [
      "#type" => "textfield",
      "#title" => $this->t("Denumirea firmei", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["company_name"] ?? ""),
    ];
    $form["legal"]["legal_tax_id"] = [
      "#type" => "textfield",
      "#title" => $this->t("Cod fiscal", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["tax_id"] ?? ""),
    ];
    $form["legal"]["legal_vat_id"] = [
      "#type" => "textfield",
      "#title" => $this->t("Cod TVA", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["vat_id"] ?? ""),
    ];
    $form["legal"]["legal_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Adresă", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["address"] ?? ""),
    ];
    $form["legal"]["legal_legal_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Adresă juridică", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["legal_address"] ?? ""),
    ];
    $form["legal"]["legal_bank"] = [
      "#type" => "textfield",
      "#title" => $this->t("Bancă", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["bank"] ?? ""),
    ];
    $form["legal"]["legal_iban"] = [
      "#type" => "textfield",
      "#title" => $this->t("IBAN"),
      "#default_value" => (string) ($legal["iban"] ?? ""),
    ];
    $form["legal"]["legal_bank_code"] = [
      "#type" => "textfield",
      "#title" => $this->t("Cod bancar", [], ["context" => "indart"]),
      "#default_value" => (string) ($legal["bank_code"] ?? ""),
    ];

    $form["erp"] = [
      "#type" => "details",
      "#title" => $this->t("softxERP lead delivery"),
      "#open" => TRUE,
    ];
    $form["erp"]["erp_endpoint_url"] = [
      "#type" => "url",
      "#title" => $this->t("ERP endpoint URL"),
      "#description" => $this->t("When empty, lead queue items stay suspended in queue and are retried later."),
      "#default_value" => $config->get("erp.endpoint_url") ?? "",
    ];
    $form["erp"]["erp_timeout"] = [
      "#type" => "number",
      "#title" => $this->t("Request timeout (seconds)"),
      "#min" => 1,
      "#max" => 120,
      "#step" => 1,
      "#default_value" => (int) ($config->get("erp.timeout") ?? 10),
      "#required" => TRUE,
    ];

    if (!$this->currentUser()->hasPermission("administer site configuration")) {
      unset($form["site"], $form["notifications"], $form["image_quality"], $form["erp"]);
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory()->getEditable("indart_site.settings");
    if ($this->currentUser()->hasPermission("administer site configuration")) {
      $managerEmails = array_values(array_filter(array_map("trim", preg_split("/\\R+/", (string) $form_state->getValue("manager_emails")) ?: [])));
      $config
        ->set("contact_page_uuid", $this->uuidFromNid($form_state->getValue("contact_page")))
        ->set("catalog_page_uuid", $this->uuidFromNid($form_state->getValue("catalog_page")))
        ->set("custom_furniture_page_uuid", $this->uuidFromNid($form_state->getValue("custom_furniture_page")))
        ->set("materials_page_uuid", $this->uuidFromNid($form_state->getValue("materials_page")))
        ->set("portfolio_page_uuid", $this->uuidFromNid($form_state->getValue("portfolio_page")))
        ->set("show_language_switcher", (bool) $form_state->getValue("show_language_switcher"))
        ->set("manager_emails", $managerEmails)
        ->set("image_quality.webp", (int) $form_state->getValue("image_quality_webp"))
        ->set("image_quality.avif", (int) $form_state->getValue("image_quality_avif"))
        ->set("erp.endpoint_url", (string) $form_state->getValue("erp_endpoint_url"))
        ->set("erp.timeout", (int) $form_state->getValue("erp_timeout"));
    }

    $config
      ->set("legal.company_name", (string) $form_state->getValue("legal_company_name"))
      ->set("legal.tax_id", (string) $form_state->getValue("legal_tax_id"))
      ->set("legal.vat_id", (string) $form_state->getValue("legal_vat_id"))
      ->set("legal.address", (string) $form_state->getValue("legal_address"))
      ->set("legal.legal_address", (string) $form_state->getValue("legal_legal_address"))
      ->set("legal.bank", (string) $form_state->getValue("legal_bank"))
      ->set("legal.iban", (string) $form_state->getValue("legal_iban"))
      ->set("legal.bank_code", (string) $form_state->getValue("legal_bank_code"))
      ->set("chrome.topbar_text", (string) $form_state->getValue("chrome_topbar_text"))
      ->set("chrome.hours_label", (string) $form_state->getValue("chrome_hours_label"))
      ->set("chrome.cta_label", (string) $form_state->getValue("chrome_cta_label"))
      ->set("chrome.cta_fragment", trim((string) $form_state->getValue("chrome_cta_fragment"), "#"))
      ->set("chrome.footer_brand", (string) $form_state->getValue("chrome_footer_brand"))
      ->set("chrome.logo_label", (string) $form_state->getValue("chrome_logo_label"))
      ->set("chrome.visit_address", (string) $form_state->getValue("chrome_visit_address"))
      ->set("chrome.manifest_line", (string) $form_state->getValue("chrome_manifest_line"))
      ->set("chrome.skip_label", (string) $form_state->getValue("chrome_skip_label"))
      ->set("chrome.menu_open_label", (string) $form_state->getValue("chrome_menu_open_label"))
      ->set("chrome.menu_close_label", (string) $form_state->getValue("chrome_menu_close_label"))
      ->set("chrome.nav_label", (string) $form_state->getValue("chrome_nav_label"))
      ->set("chrome.drawer_nav_label", (string) $form_state->getValue("chrome_drawer_nav_label"))
      ->set("chrome.messenger_toggle", (string) $form_state->getValue("chrome_messenger_toggle"))
      ->set("chrome.messenger_call", (string) $form_state->getValue("chrome_messenger_call"))
      ->set("messenger.viber", (string) $form_state->getValue("messenger_viber"))
      ->set("messenger.whatsapp", (string) $form_state->getValue("messenger_whatsapp"))
      ->set("messenger.telegram", (string) $form_state->getValue("messenger_telegram"))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Load a page node from a stored UUID.
   */
  private function nodeFromUuid(string $uuid): ?NodeInterface {
    $uuid = trim($uuid);
    if ($uuid === "") {
      return NULL;
    }
    $entity = \Drupal::service("entity.repository")->loadEntityByUuid("node", $uuid);
    return $entity instanceof NodeInterface ? $entity : NULL;
  }

  /**
   * Persist the UUID for an autocomplete nid value.
   */
  private function uuidFromNid(mixed $nid): string {
    $id = (int) $nid;
    if ($id <= 0) {
      return "";
    }
    $node = \Drupal::entityTypeManager()->getStorage("node")->load($id);
    return $node instanceof NodeInterface ? $node->uuid() : "";
  }

}
