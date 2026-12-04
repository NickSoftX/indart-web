<?php

declare(strict_types=1);

/**
 * Implements hook_views_data().
 */
function indart_site_views_data(): array {
  $data = [];

  $data['indart_translation_todo']['table'] = [
    'group' => t('INDART'),
    'provider' => 'indart_site',
    'base' => [
      'field' => 'id',
      'title' => t('Translation TODO'),
      'help' => t('Entities flagged as needing translation.'),
    ],
  ];

  $fields = [
    'id' => t('ID'),
    'entity_type' => t('Entity type'),
    'bundle' => t('Bundle'),
    'entity_id' => t('Entity ID'),
    'langcode' => t('Language'),
    'entity_label' => t('Entity label'),
    'field_name' => t('Field'),
    'todo_type' => t('TODO type'),
    'field_value' => t('Current value'),
    'changed' => t('Updated'),
  ];

  foreach ($fields as $column => $title) {
    $data['indart_translation_todo'][$column] = [
      'title' => $title,
      'help' => $title,
      'field' => ['id' => $column === 'changed' ? 'date' : 'standard'],
      'filter' => ['id' => in_array($column, ['entity_id', 'changed'], TRUE) ? 'numeric' : 'string'],
      'sort' => ['id' => 'standard'],
    ];
  }

  $data['indart_translation_todo']['changed']['field']['id'] = 'timestamp';
  $data['indart_translation_todo']['changed']['filter']['id'] = 'date';
  $data['indart_translation_todo']['changed']['sort']['id'] = 'date';

  $data['views']['indart_ru_translation'] = [
    'title' => t('Traducere RU', [], ['context' => 'indart']),
    'field' => [
      'title' => t('Traducere RU', [], ['context' => 'indart']),
      'id' => 'indart_ru_translation',
    ],
  ];

  return $data;
}
