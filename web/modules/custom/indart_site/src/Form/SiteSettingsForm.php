<?php

declare(strict_types=1);

namespace Drupal\indart_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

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
    $form["site"]["contact_page_nid"] = [
      "#type" => "number",
      "#title" => $this->t("Contact page node ID"),
      "#description" => $this->t("Node ID used for Contact links and contact-page detection."),
      "#default_value" => (int) ($config->get("contact_page_nid") ?? 0),
      "#min" => 0,
      "#step" => 1,
      "#required" => TRUE,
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
      "#title" => $this->t("Header and footer"),
      "#open" => TRUE,
    ];
    $form["chrome"]["chrome_topbar_text"] = [
      "#type" => "textfield",
      "#title" => $this->t("Top bar text"),
      "#default_value" => $config->get("chrome.topbar_text") ?? "",
    ];
    $form["chrome"]["chrome_hours_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Opening hours label"),
      "#default_value" => $config->get("chrome.hours_label") ?? "",
    ];
    $form["chrome"]["chrome_cta_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Header CTA label"),
      "#default_value" => $config->get("chrome.cta_label") ?? "",
    ];
    $form["chrome"]["chrome_cta_fragment"] = [
      "#type" => "textfield",
      "#title" => $this->t("Header CTA URL fragment"),
      "#description" => $this->t("Appended to the contact page URL, without #. Example: mesaj"),
      "#default_value" => $config->get("chrome.cta_fragment") ?? "mesaj",
    ];
    $form["chrome"]["chrome_logo_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Logo label"),
      "#default_value" => $config->get("chrome.logo_label") ?? "",
    ];
    $form["chrome"]["chrome_visit_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Visit address"),
      "#default_value" => $config->get("chrome.visit_address") ?? "",
    ];
    $form["chrome"]["chrome_manifest_line"] = [
      "#type" => "textfield",
      "#title" => $this->t("Manifest line"),
      "#default_value" => $config->get("chrome.manifest_line") ?? "",
    ];
    $form["chrome"]["chrome_footer_brand"] = [
      "#type" => "textarea",
      "#title" => $this->t("Footer brand text"),
      "#rows" => 3,
      "#default_value" => $config->get("chrome.footer_brand") ?? "",
    ];
    $form["chrome"]["chrome_skip_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Skip to content label"),
      "#default_value" => $config->get("chrome.skip_label") ?? "",
    ];
    $form["chrome"]["chrome_menu_open_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Open menu label"),
      "#default_value" => $config->get("chrome.menu_open_label") ?? "",
    ];
    $form["chrome"]["chrome_menu_close_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Close menu label"),
      "#default_value" => $config->get("chrome.menu_close_label") ?? "",
    ];
    $form["chrome"]["chrome_nav_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Main navigation label"),
      "#default_value" => $config->get("chrome.nav_label") ?? "",
    ];
    $form["chrome"]["chrome_drawer_nav_label"] = [
      "#type" => "textfield",
      "#title" => $this->t("Mobile navigation label"),
      "#default_value" => $config->get("chrome.drawer_nav_label") ?? "",
    ];
    $form["chrome"]["chrome_messenger_toggle"] = [
      "#type" => "textfield",
      "#title" => $this->t("Messenger toggle label"),
      "#default_value" => $config->get("chrome.messenger_toggle") ?? "",
    ];
    $form["chrome"]["chrome_messenger_call"] = [
      "#type" => "textfield",
      "#title" => $this->t("Messenger call label"),
      "#default_value" => $config->get("chrome.messenger_call") ?? "",
    ];

    $form["messenger"] = [
      "#type" => "details",
      "#title" => $this->t("Messenger links"),
      "#open" => TRUE,
    ];
    $form["messenger"]["messenger_viber"] = [
      "#type" => "textfield",
      "#title" => $this->t("Viber number"),
      "#description" => $this->t("Example: +37367200500"),
      "#default_value" => $config->get("messenger.viber") ?? "",
    ];
    $form["messenger"]["messenger_whatsapp"] = [
      "#type" => "textfield",
      "#title" => $this->t("WhatsApp number"),
      "#description" => $this->t("Example: 37367200500"),
      "#default_value" => $config->get("messenger.whatsapp") ?? "",
    ];
    $form["messenger"]["messenger_telegram"] = [
      "#type" => "textfield",
      "#title" => $this->t("Telegram username"),
      "#description" => $this->t("Example: indart"),
      "#default_value" => $config->get("messenger.telegram") ?? "",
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

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $managerEmails = array_values(array_filter(array_map("trim", preg_split("/\\R+/", (string) $form_state->getValue("manager_emails")) ?: [])));

    $this->configFactory()->getEditable("indart_site.settings")
      ->set("contact_page_nid", (int) $form_state->getValue("contact_page_nid"))
      ->set("show_language_switcher", (bool) $form_state->getValue("show_language_switcher"))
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
      ->set("manager_emails", $managerEmails)
      ->set("image_quality.webp", (int) $form_state->getValue("image_quality_webp"))
      ->set("image_quality.avif", (int) $form_state->getValue("image_quality_avif"))
      ->set("messenger.viber", (string) $form_state->getValue("messenger_viber"))
      ->set("messenger.whatsapp", (string) $form_state->getValue("messenger_whatsapp"))
      ->set("messenger.telegram", (string) $form_state->getValue("messenger_telegram"))
      ->set("erp.endpoint_url", (string) $form_state->getValue("erp_endpoint_url"))
      ->set("erp.timeout", (int) $form_state->getValue("erp_timeout"))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
