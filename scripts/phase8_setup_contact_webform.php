<?php

declare(strict_types=1);

use Drupal\webform\Entity\Webform;

$webform = Webform::load("contact");
if (!$webform) {
  $webform = Webform::create([
    "id" => "contact",
    "title" => "Contact",
    "status" => Webform::STATUS_OPEN,
  ]);
}

$webform->setElements([
  "name" => [
    "#type" => "textfield",
    "#title" => "Nume",
    "#required" => TRUE,
    "#title_display" => "before",
    "#wrapper_attributes" => ["class" => ["lf__row"]],
    "#attributes" => ["class" => ["lf__input"]],
  ],
  "phone" => [
    "#type" => "tel",
    "#title" => "Telefon",
    "#required" => TRUE,
    "#title_display" => "before",
    "#wrapper_attributes" => ["class" => ["lf__row"]],
    "#attributes" => [
      "class" => ["lf__input"],
      "inputmode" => "tel",
      "autocomplete" => "tel",
      "placeholder" => "+373 ___ __ ___",
    ],
  ],
  "message" => [
    "#type" => "textarea",
    "#title" => "Mesaj",
    "#required" => TRUE,
    "#rows" => 4,
    "#title_display" => "before",
    "#wrapper_attributes" => ["class" => ["lf__row"]],
    "#attributes" => [
      "class" => ["lf__input"],
      "placeholder" => "Cu ce vă putem ajuta?",
    ],
  ],
  "language" => [
    "#type" => "hidden",
    "#title" => "Limba",
  ],
  "page_url" => [
    "#type" => "hidden",
    "#title" => "URL",
  ],
  "source" => [
    "#type" => "hidden",
    "#title" => "Sursă",
    "#default_value" => "contacte",
  ],
  "company_website" => [
    "#type" => "textfield",
    "#title" => "",
    "#title_display" => "invisible",
    "#wrapper_attributes" => [
      "class" => ["visually-hidden"],
      "aria-hidden" => "true",
      "hidden" => "hidden",
    ],
    "#attributes" => [
      "autocomplete" => "off",
      "tabindex" => "-1",
      "aria-hidden" => "true",
    ],
  ],
  "consent" => [
    "#type" => "checkbox",
    "#title" => 'Sunt de acord cu prelucrarea datelor personale conform <a href="/politica-de-confidentialitate">politicii de confidențialitate</a>.',
    "#required" => TRUE,
    "#wrapper_attributes" => ["class" => ["lf__row"]],
  ],
  "actions" => [
    "#type" => "webform_actions",
    "#submit__label" => "Trimite mesajul",
  ],
]);

$settings = $webform->getSettings();
$settings["ajax"] = TRUE;
$settings["form_prepopulate"] = TRUE;
$settings["confirmation_type"] = "inline";
$settings["confirmation_message"] = "<p>Mulțumim! Am primit mesajul și revenim în curând.</p>";
$settings["purge"] = "days";
$settings["purge_days"] = 180;
$webform->setSettings($settings);
$webform->set("description", "");
$webform->save();

print "contact webform configured.\n";
