<?php

declare(strict_types=1);

$config = \Drupal::configFactory()->getEditable('language.types');
$config->set('negotiation.language_interface.enabled', [
  'language-url' => -8,
  'language-selected' => -6,
]);
$config->set('negotiation.language_content.enabled', [
  'language-interface' => -10,
  'language-url' => -8,
]);
$config->set('negotiation.language_url.enabled', [
  'language-url' => -10,
  'language-url-fallback' => -1,
]);
$config->save(TRUE);

print "Language negotiation weights updated.\n";
