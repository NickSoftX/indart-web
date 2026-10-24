<?php

declare(strict_types=1);

use Drupal\webform\Entity\Webform;

$webform = Webform::load('calcul_pret');
if (!$webform) {
  $webform = Webform::create([
    'id' => 'calcul_pret',
    'title' => 'Calculează prețul',
    'status' => Webform::STATUS_OPEN,
  ]);
}

$webform->setElements([
  'name' => [
    '#type' => 'textfield',
    '#title' => 'Nume',
    '#required' => TRUE,
    '#title_display' => 'before',
    '#wrapper_attributes' => ['class' => ['row']],
    '#attributes' => ['class' => ['in']],
  ],
  'phone' => [
    '#type' => 'tel',
    '#title' => 'Telefon',
    '#required' => TRUE,
    '#wrapper_attributes' => ['class' => ['row']],
    '#attributes' => ['class' => ['in']],
  ],
  'category' => [
    '#type' => 'checkboxes',
    '#title' => 'Ce doriți să comandați?',
    '#title_display' => 'before',
    '#options' => [
      'bucatarie' => 'Bucătărie',
      'copii' => 'Camera copiilor',
      'birou' => 'Mobilier de birou',
      'hol' => 'Holul de intrare',
      'dulapuri' => 'Dulapuri, depozitare',
      'altceva' => 'Altceva',
    ],
    '#wrapper_attributes' => ['class' => ['row']],
  ],
  'attachment' => [
    '#type' => 'managed_file',
    '#title' => 'Schiță sau fotografie',
    '#description' => '',
    '#upload_location' => 'private://calcul-pret',
    '#file_extensions' => 'jpg jpeg png webp pdf dwg dxf skp doc docx',
    '#max_filesize' => '20 MB',
    '#required' => FALSE,
    '#upload_button_label' => 'Încarcă fișierul',
    '#wrapper_attributes' => ['class' => ['row']],
    '#attributes' => ['class' => ['upload']],
  ],
  'message' => [
    '#type' => 'textarea',
    '#title' => 'Scurtă descriere',
    '#rows' => 3,
    '#wrapper_attributes' => ['class' => ['row']],
    '#attributes' => ['class' => ['in']],
  ],
  'language' => [
    '#type' => 'hidden',
    '#title' => 'Limba',
  ],
  'page_url' => [
    '#type' => 'hidden',
    '#title' => 'URL',
  ],
  'source' => [
    '#type' => 'hidden',
    '#title' => 'Sursă',
  ],
  'company_website' => [
    '#type' => 'textfield',
    '#title' => 'Website',
    '#title_display' => 'invisible',
    '#wrapper_attributes' => ['class' => ['visually-hidden']],
    '#attributes' => ['autocomplete' => 'off'],
  ],
  'consent' => [
    '#type' => 'checkbox',
    '#title' => 'Sunt de acord cu prelucrarea datelor personale conform <a href="/politica-de-confidentialitate">politicii de confidențialitate</a>',
    '#required' => TRUE,
    '#wrapper_attributes' => ['class' => ['row']],
  ],
  'actions' => [
    '#type' => 'webform_actions',
    '#submit__label' => 'Trimite',
  ],
]);

$settings = $webform->getSettings();
$settings['ajax'] = TRUE;
$settings['form_prepopulate'] = TRUE;
$settings['confirmation_type'] = 'inline';
$settings['confirmation_message'] = '<p>Mulțumim! Revenim cu estimarea în cel mai scurt timp.</p>';
$settings['purge'] = 'days';
$settings['purge_days'] = 180;
$webform->setSettings($settings);
$webform->set('description', '');
$webform->save();

if (function_exists('indart_site_sync_calcul_pret_email_handler')) {
  indart_site_sync_calcul_pret_email_handler();
  $webform->save();
}

print "calcul_pret webform configured.\n";
