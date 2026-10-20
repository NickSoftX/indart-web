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

    $form["contact"] = [
      "#type" => "details",
      "#title" => $this->t("Contact"),
      "#open" => TRUE,
    ];
    $form["contact"]["contact_phone"] = [
      "#type" => "textfield",
      "#title" => $this->t("Primary phone"),
      "#default_value" => $config->get("contact_phone") ?? "",
    ];
    $form["contact"]["contact_email"] = [
      "#type" => "email",
      "#title" => $this->t("Contact email"),
      "#default_value" => $config->get("contact_email") ?? "",
    ];
    $form["contact"]["contact_address"] = [
      "#type" => "textfield",
      "#title" => $this->t("Address label"),
      "#default_value" => $config->get("contact_address") ?? "",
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

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->configFactory()->getEditable("indart_site.settings")
      ->set("contact_phone", (string) $form_state->getValue("contact_phone"))
      ->set("contact_email", (string) $form_state->getValue("contact_email"))
      ->set("contact_address", (string) $form_state->getValue("contact_address"))
      ->set("map_url", (string) $form_state->getValue("map_url"))
      ->set("copyright", (string) $form_state->getValue("copyright"))
      ->set("social.facebook", (string) $form_state->getValue("social_facebook"))
      ->set("social.instagram", (string) $form_state->getValue("social_instagram"))
      ->set("social.youtube", (string) $form_state->getValue("social_youtube"))
      ->set("messenger.viber", (string) $form_state->getValue("messenger_viber"))
      ->set("messenger.whatsapp", (string) $form_state->getValue("messenger_whatsapp"))
      ->set("messenger.telegram", (string) $form_state->getValue("messenger_telegram"))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
