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
    $phones = $config->get("phones") ?? [];
    $emails = $config->get("emails") ?? [];
    $stores = $config->get("stores") ?? [];
    $footerDisplayPhones = $config->get("footer_display.phones") ?? [];
    $footerDisplayEmails = $config->get("footer_display.emails") ?? [];

    $phoneOptions = [];
    foreach ($stores as $store) {
      if (!is_array($store)) {
        continue;
      }
      foreach (($store["phones"] ?? []) as $phone) {
        if (!is_array($phone)) {
          continue;
        }
        $label = trim((string) ($phone["label"] ?? ""));
        if ($label !== "") {
          $phoneOptions[$label] = $label;
        }
      }
    }
    foreach ($phones as $phone) {
      $value = trim((string) $phone);
      if ($value !== "") {
        $phoneOptions[$value] = $value;
      }
    }

    $emailOptions = [];
    foreach ($stores as $store) {
      if (!is_array($store)) {
        continue;
      }
      foreach (($store["emails"] ?? []) as $email) {
        $value = trim((string) $email);
        if ($value !== "") {
          $emailOptions[$value] = $value;
        }
      }
    }
    foreach ($emails as $email) {
      $value = trim((string) $email);
      if ($value !== "") {
        $emailOptions[$value] = $value;
      }
    }

    $form["contact"] = [
      "#type" => "details",
      "#title" => $this->t("Contact"),
      "#open" => TRUE,
    ];
    $form["contact"]["phones"] = [
      "#type" => "textarea",
      "#title" => $this->t("Phones"),
      "#description" => $this->t("One number per line."),
      "#default_value" => implode("\n", $phones),
    ];
    $form["contact"]["emails"] = [
      "#type" => "textarea",
      "#title" => $this->t("Emails"),
      "#description" => $this->t("One email per line."),
      "#default_value" => implode("\n", $emails),
    ];
    $form["contact"]["footer_display"] = [
      "#type" => "details",
      "#title" => $this->t("Footer visibility"),
      "#open" => TRUE,
      "#description" => $this->t("Choose which phone numbers and emails are displayed in footer."),
    ];
    $form["contact"]["footer_display"]["footer_display_phones"] = [
      "#type" => "checkboxes",
      "#title" => $this->t("Footer phones"),
      "#options" => $phoneOptions,
      "#default_value" => $footerDisplayPhones,
    ];
    $form["contact"]["footer_display"]["footer_display_emails"] = [
      "#type" => "checkboxes",
      "#title" => $this->t("Footer emails"),
      "#options" => $emailOptions,
      "#default_value" => $footerDisplayEmails,
    ];
    $form["contact"]["main_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Address label"),
      "#default_value" => $config->get("main_address") ?? "",
    ];
    $form["contact"]["map_url"] = [
      "#type" => "url",
      "#title" => $this->t("Map URL"),
      "#default_value" => $config->get("map_url") ?? "",
    ];
    $form["contact"]["copyright"] = [
      "#type" => "textfield",
      "#title" => $this->t("Copyright"),
      "#default_value" => $config->get("copyright") ?? "",
    ];
    $form["contact"]["legal_data"] = [
      "#type" => "textarea",
      "#title" => $this->t("Legal data block"),
      "#default_value" => $config->get("legal_data") ?? "",
    ];

    $form["social"] = [
      "#type" => "details",
      "#title" => $this->t("Social links"),
      "#open" => TRUE,
    ];
    $form["social"]["social_facebook"] = [
      "#type" => "url",
      "#title" => $this->t("Facebook URL"),
      "#default_value" => $config->get("social.facebook") ?? "",
    ];
    $form["social"]["social_instagram"] = [
      "#type" => "url",
      "#title" => $this->t("Instagram URL"),
      "#default_value" => $config->get("social.instagram") ?? "",
    ];
    $form["social"]["social_youtube"] = [
      "#type" => "url",
      "#title" => $this->t("YouTube URL"),
      "#default_value" => $config->get("social.youtube") ?? "",
    ];
    $form["social"]["social_tiktok"] = [
      "#type" => "url",
      "#title" => $this->t("TikTok URL"),
      "#default_value" => $config->get("social.tiktok") ?? "",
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
    $phones = array_values(array_filter(array_map("trim", preg_split("/\\R+/", (string) $form_state->getValue("phones")) ?: [])));
    $emails = array_values(array_filter(array_map("trim", preg_split("/\\R+/", (string) $form_state->getValue("emails")) ?: [])));
    $footerPhones = array_values(array_filter(array_map("trim", (array) $form_state->getValue("footer_display_phones", []))));
    $footerEmails = array_values(array_filter(array_map("trim", (array) $form_state->getValue("footer_display_emails", []))));

    $this->configFactory()->getEditable("indart_site.settings")
      ->set("phones", $phones)
      ->set("emails", $emails)
      ->set("footer_display.phones", $footerPhones)
      ->set("footer_display.emails", $footerEmails)
      ->set("main_address", (string) $form_state->getValue("main_address"))
      ->set("map_url", (string) $form_state->getValue("map_url"))
      ->set("copyright", (string) $form_state->getValue("copyright"))
      ->set("legal_data", (string) $form_state->getValue("legal_data"))
      ->set("social.facebook", (string) $form_state->getValue("social_facebook"))
      ->set("social.instagram", (string) $form_state->getValue("social_instagram"))
      ->set("social.youtube", (string) $form_state->getValue("social_youtube"))
      ->set("social.tiktok", (string) $form_state->getValue("social_tiktok"))
      ->set("image_quality.webp", (int) $form_state->getValue("image_quality_webp"))
      ->set("image_quality.avif", (int) $form_state->getValue("image_quality_avif"))
      ->set("messenger.viber", (string) $form_state->getValue("messenger_viber"))
      ->set("messenger.whatsapp", (string) $form_state->getValue("messenger_whatsapp"))
      ->set("messenger.telegram", (string) $form_state->getValue("messenger_telegram"))
      ->set("erp.endpoint_url", (string) $form_state->getValue("erp_endpoint_url"))
      ->set("erp.timeout", (int) $form_state->getValue("erp_timeout"))
      ->save();
    if (function_exists('indart_site_sync_comanda_email_handler')) {
      indart_site_sync_comanda_email_handler($emails);
    }
    if (function_exists('indart_site_sync_calcul_pret_email_handler')) {
      indart_site_sync_calcul_pret_email_handler($emails);
    }
    if (function_exists('indart_site_sync_contact_email_handler')) {
      indart_site_sync_contact_email_handler($emails);
    }
    parent::submitForm($form, $form_state);
  }

}
