<?php

/**
 * @file
 * Writes docs/editor-fields.md from config/sync field instances.
 *
 * Run: ddev exec php scripts/editor-fields.php
 */

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$sync = $root . '/config/sync';
$ruDir = $sync . '/language/ru';

$hidden = [];
foreach (glob($sync . '/core.entity_form_display.*.yml') as $file) {
  $display = Yaml::parseFile($file);
  $bundle = (string) ($display['bundle'] ?? '');
  $entity = (string) ($display['targetEntityType'] ?? '');
  foreach (($display['hidden'] ?? []) as $name => $flag) {
    if ($flag) {
      $hidden[$entity . '.' . $bundle . '.' . $name] = TRUE;
    }
  }
  foreach (($display['content'] ?? []) as $name => $component) {
    $widgets[$entity . '.' . $bundle . '.' . $name] = (string) ($component['type'] ?? '');
  }
}

$who = static function (string $field): string {
  if (preg_match('/demo|erp_item|default_option_index|section_class|lightbox|map_query|needs_translation/', $field)) {
    return 'sistem';
  }
  if (preg_match('/price|dimensions|weight/', $field)) {
    return 'editor';
  }
  return 'editor';
};

$decision = static function (string $key, string $field) use ($hidden, $who): string {
  if (isset($hidden[$key])) {
    return 'ascuns';
  }
  if (str_contains($field, 'erp_item')) {
    return 'păstrat, doar citire pentru editor';
  }
  if (str_contains($field, 'demo') || str_contains($field, 'default_option_index')) {
    return 'ascuns';
  }
  return 'păstrat';
};

$rows = [];
foreach (glob($sync . '/field.field.*.yml') as $file) {
  $field = Yaml::parseFile($file);
  $name = (string) ($field['field_name'] ?? '');
  $entity = (string) ($field['entity_type'] ?? '');
  $bundle = (string) ($field['bundle'] ?? '');
  if (!in_array($entity, ['node', 'taxonomy_term', 'paragraph', 'media', 'block_content'], TRUE)) {
    continue;
  }
  $key = $entity . '.' . $bundle . '.' . $name;
  $ruFile = $ruDir . '/' . basename($file);
  $ru = is_file($ruFile) ? Yaml::parseFile($ruFile) : [];
  $rows[] = [
    $entity,
    $bundle,
    $name,
    (string) ($field['label'] ?? ''),
    (string) ($ru['label'] ?? ''),
    (string) ($field['description'] ?? ''),
    (string) ($ru['description'] ?? ''),
    $widgets[$key] ?? '',
    $who($name),
    $decision($key, $name),
  ];
}

usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

$out = "# Câmpurile editorului\n\n";
$out .= "Generat din `config/sync` de `scripts/editor-fields.php`. Un rând este o instanță de câmp.\n\n";
$out .= "| Entitate | Tip | Mașină | Label RO | Label RU | Descriere RO | Descriere RU | Widget | Cine | Decizie |\n";
$out .= "|---|---|---|---|---|---|---|---|---|---|\n";
$cell = static function (string $value): string {
  $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
  return str_replace('|', '\\|', $value);
};
foreach ($rows as $row) {
  $out .= '| ' . implode(' | ', array_map($cell, $row)) . " |\n";
}

file_put_contents($root . '/docs/editor-fields.md', $out);
echo 'rows ' . count($rows) . "\n";
