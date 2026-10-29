<?php

/**
 * @file
 * Dump paragraph field inventory: type, widget, template usage.
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;

$fieldManager = \Drupal::service('entity_field.manager');
$bundleInfo = \Drupal::service('entity_type.bundle.info')->getBundleInfo('paragraph');
$themeRoot = DRUPAL_ROOT . '/themes/custom/indart';
$phpRoot = DRUPAL_ROOT . '/modules/custom';

$twigFiles = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($themeRoot));
foreach ($iterator as $file) {
  if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) {
    $twigFiles[] = file_get_contents($file->getPathname());
  }
}
$phpFiles = [];
$phpIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($phpRoot));
foreach ($phpIterator as $file) {
  if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
    $phpFiles[] = file_get_contents($file->getPathname());
  }
}
$haystack = implode("\n", array_merge($twigFiles, $phpFiles));

$rows = [];
foreach (array_keys($bundleInfo) as $bundle) {
  $display = EntityFormDisplay::load("paragraph.$bundle.default");
  $defs = $fieldManager->getFieldDefinitions('paragraph', $bundle);
  foreach ($defs as $name => $def) {
    if (!str_starts_with($name, 'field_')) {
      continue;
    }
    $comp = $display ? $display->getComponent($name) : NULL;
    $used = str_contains($haystack, $name);
    $rows[] = [
      'bundle' => $bundle,
      'field' => $name,
      'type' => $def->getType(),
      'target' => (string) ($def->getSetting('target_type') ?? ''),
      'widget' => $comp['type'] ?? 'HIDDEN',
      'used' => $used ? 'yes' : 'NO',
      'label' => (string) $def->getLabel(),
    ];
  }
}

foreach ($rows as $row) {
  $flag = '';
  if ($row['type'] === 'entity_reference' && $row['target'] === 'media' && $row['widget'] !== 'media_library_widget' && $row['widget'] !== 'HIDDEN') {
    $flag = ' MEDIA_WIDGET';
  }
  if ($row['type'] === 'entity_reference_revisions' && $row['target'] === 'paragraph' && $row['widget'] !== 'entity_reference_paragraphs') {
    $flag = ' PARA_WIDGET';
  }
  if ($row['type'] === 'text_long' && $row['widget'] !== 'text_textarea' && $row['widget'] !== 'text_textarea_with_summary') {
    $flag .= ' TEXT_WIDGET';
  }
  if ($row['used'] === 'NO') {
    $flag .= ' UNUSED';
  }
  print sprintf("%-22s %-32s %-28s %-32s %-4s%s\n", $row['bundle'], $row['field'], $row['type'] . ($row['target'] ? ':' . $row['target'] : ''), $row['widget'], $row['used'], $flag);
}
