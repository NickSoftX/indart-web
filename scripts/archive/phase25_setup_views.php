<?php

declare(strict_types=1);

use Drupal\views\Entity\View;

/**
 * Phase 2.5: required views bootstrap.
 */
final class IndartViewsSetup {

  public function run(): void {
    $this->createCategoryCards();
    $this->createCategoryProducts();
    $this->createProjects();
    $this->createFaq();
    $this->createShowrooms();
    $this->createTranslationTodo();
  }

  private function createCategoryCards(): void {
    $view = $this->loadOrCreate('category_cards', 'Category cards', 'taxonomy_term_field_data', 'tid', 'taxonomy');

    $default = $this->defaultDisplayOptions('entity:taxonomy_term', 'card');
    $default['title'] = 'Category cards';
    $default['filters'] = [
      'vid' => [
        'id' => 'vid',
        'table' => 'taxonomy_term_field_data',
        'field' => 'vid',
        'plugin_id' => 'bundle',
        'operator' => 'in',
        'value' => ['category' => 'category'],
      ],
      'langcode' => $this->langcodeFilter('taxonomy_term_field_data', 'taxonomy_term'),
      'parent_target_id' => [
        'id' => 'parent_target_id',
        'table' => 'taxonomy_term__parent',
        'field' => 'parent_target_id',
        'plugin_id' => 'numeric',
        'operator' => '=',
        'value' => '0',
      ],
    ];
    $default['sorts'] = [
      'weight' => [
        'id' => 'weight',
        'table' => 'taxonomy_term_field_data',
        'field' => 'weight',
        'plugin_id' => 'standard',
        'order' => 'ASC',
      ],
    ];
    $default['pager'] = [
      'type' => 'none',
      'options' => ['offset' => 0],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'block_home' => $this->displayConfig('block_home', 'block', 'Home categories', 1, [
        'filters' => [
          'field_show_on_home_value' => [
            'id' => 'field_show_on_home_value',
            'table' => 'taxonomy_term__field_show_on_home',
            'field' => 'field_show_on_home_value',
            'plugin_id' => 'boolean',
            'operator' => '=',
            'value' => '1',
          ],
        ],
      ]),
      'block_catalog' => $this->displayConfig('block_catalog', 'block', 'Catalog categories', 2, []),
    ]);
    $view->save();
  }

  private function createCategoryProducts(): void {
    $view = $this->loadOrCreate('category_products', 'Category products', 'node_field_data', 'nid', 'node');
    $default = $this->defaultDisplayOptions('entity:node', 'card');
    $default['title'] = 'Category products';
    $default['filters'] = [
      'status' => $this->statusFilter(),
      'type' => $this->bundleFilter('node_field_data', 'type', 'node', ['product' => 'product']),
      'langcode' => $this->langcodeFilter('node_field_data', 'node'),
    ];
    $default['sorts'] = [
      'created' => [
        'id' => 'created',
        'table' => 'node_field_data',
        'field' => 'created',
        'plugin_id' => 'date',
        'order' => 'DESC',
      ],
    ];
    $default['arguments'] = [
      'field_category_target_id' => [
        'id' => 'field_category_target_id',
        'table' => 'node__field_category',
        'field' => 'field_category_target_id',
        'plugin_id' => 'numeric',
        'default_action' => 'ignore',
        'default_argument_type' => 'fixed',
        'default_argument_options' => ['argument' => ''],
      ],
    ];
    $default['pager'] = [
      'type' => 'none',
      'options' => ['offset' => 0],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'block_by_category' => $this->displayConfig('block_by_category', 'block', 'By category', 1, []),
    ]);
    $view->save();
  }

  private function createProjects(): void {
    $view = $this->loadOrCreate('projects', 'Projects', 'node_field_data', 'nid', 'node');
    $default = $this->defaultDisplayOptions('entity:node', 'teaser');
    $default['title'] = 'Projects';
    $default['filters'] = [
      'status' => $this->statusFilter(),
      'type' => $this->bundleFilter('node_field_data', 'type', 'node', ['project' => 'project']),
      'langcode' => $this->langcodeFilter('node_field_data', 'node'),
      'tid' => [
        'id' => 'tid',
        'table' => 'taxonomy_index',
        'field' => 'tid',
        'plugin_id' => 'taxonomy_index_tid',
        'exposed' => TRUE,
        'operator' => 'or',
        'value' => [],
        'vid' => 'category',
        'type' => 'select',
        'limit' => TRUE,
        'hierarchy' => TRUE,
        'reduce_duplicates' => FALSE,
        'expose' => [
          'identifier' => 'category',
          'label' => 'Category',
        ],
      ],
    ];
    $default['sorts'] = [
      'created' => [
        'id' => 'created',
        'table' => 'node_field_data',
        'field' => 'created',
        'plugin_id' => 'date',
        'order' => 'DESC',
      ],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'page_portofoliu' => $this->displayConfig('page_portofoliu', 'page', 'Portofoliu page', 1, [
        'path' => 'portofoliu',
      ]),
      'block_by_category' => $this->displayConfig('block_by_category', 'block', 'By category', 2, [
        'arguments' => [
          'field_category_target_id' => [
            'id' => 'field_category_target_id',
            'table' => 'node__field_category',
            'field' => 'field_category_target_id',
            'plugin_id' => 'numeric',
            'default_action' => 'ignore',
            'default_argument_type' => 'fixed',
            'default_argument_options' => ['argument' => ''],
          ],
        ],
        'filters' => [
          'field_category_target_id' => [
            'id' => 'field_category_target_id',
            'table' => 'node__field_category',
            'field' => 'field_category_target_id',
            'plugin_id' => 'numeric',
            'operator' => '=',
            'value' => '',
            'exposed' => FALSE,
          ],
        ],
      ]),
    ]);
    $view->save();
  }

  private function createFaq(): void {
    $view = $this->loadOrCreate('faq', 'FAQ', 'node_field_data', 'nid', 'node');
    $default = $this->defaultDisplayOptions('entity:node', 'teaser');
    $default['title'] = 'FAQ';
    $default['filters'] = [
      'status' => $this->statusFilter(),
      'type' => $this->bundleFilter('node_field_data', 'type', 'node', ['faq' => 'faq']),
      'langcode' => $this->langcodeFilter('node_field_data', 'node'),
    ];
    $default['sorts'] = [
      'field_faq_group_target_id' => [
        'id' => 'field_faq_group_target_id',
        'table' => 'node__field_faq_group',
        'field' => 'field_faq_group_target_id',
        'plugin_id' => 'standard',
        'order' => 'ASC',
      ],
      'field_weight_value' => [
        'id' => 'field_weight_value',
        'table' => 'node__field_weight',
        'field' => 'field_weight_value',
        'plugin_id' => 'standard',
        'order' => 'ASC',
      ],
    ];
    $default['pager'] = [
      'type' => 'none',
      'options' => ['offset' => 0],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'block_grouped' => $this->displayConfig('block_grouped', 'block', 'Grouped FAQ', 1, []),
      'block_by_group' => $this->displayConfig('block_by_group', 'block', 'By FAQ group', 2, [
        'arguments' => [
          'field_faq_group_target_id' => [
            'id' => 'field_faq_group_target_id',
            'table' => 'node__field_faq_group',
            'field' => 'field_faq_group_target_id',
            'plugin_id' => 'numeric',
            'default_action' => 'ignore',
            'default_argument_type' => 'fixed',
            'default_argument_options' => ['argument' => ''],
          ],
        ],
      ]),
    ]);
    $view->save();
  }

  private function createShowrooms(): void {
    $view = $this->loadOrCreate('showrooms', 'Showrooms', 'node_field_data', 'nid', 'node');
    $default = $this->defaultDisplayOptions('entity:node', 'teaser');
    $default['title'] = 'Showrooms';
    $default['filters'] = [
      'status' => $this->statusFilter(),
      'type' => $this->bundleFilter('node_field_data', 'type', 'node', ['showroom' => 'showroom']),
      'langcode' => $this->langcodeFilter('node_field_data', 'node'),
    ];
    $default['sorts'] = [
      'field_weight_value' => [
        'id' => 'field_weight_value',
        'table' => 'node__field_weight',
        'field' => 'field_weight_value',
        'plugin_id' => 'standard',
        'order' => 'ASC',
      ],
    ];
    $default['pager'] = [
      'type' => 'none',
      'options' => ['offset' => 0],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'page_contacte' => $this->displayConfig('page_contacte', 'page', 'Contacte page', 1, [
        'path' => 'contacte',
      ]),
    ]);
    $view->save();
  }

  private function createTranslationTodo(): void {
    $view = $this->loadOrCreate('translation_todo', 'Translation TODO', 'indart_translation_todo', 'id', 'views');
    $default = $this->defaultDisplayOptions('fields', 'default');
    $default['title'] = 'Translation TODO';
    $default['fields'] = [
      'entity_type' => ['id' => 'entity_type', 'table' => 'indart_translation_todo', 'field' => 'entity_type', 'plugin_id' => 'standard', 'label' => 'Entity'],
      'bundle' => ['id' => 'bundle', 'table' => 'indart_translation_todo', 'field' => 'bundle', 'plugin_id' => 'standard', 'label' => 'Bundle'],
      'entity_id' => ['id' => 'entity_id', 'table' => 'indart_translation_todo', 'field' => 'entity_id', 'plugin_id' => 'numeric', 'label' => 'ID'],
      'langcode' => ['id' => 'langcode', 'table' => 'indart_translation_todo', 'field' => 'langcode', 'plugin_id' => 'standard', 'label' => 'Lang'],
      'entity_label' => ['id' => 'entity_label', 'table' => 'indart_translation_todo', 'field' => 'entity_label', 'plugin_id' => 'standard', 'label' => 'Label'],
      'field_name' => ['id' => 'field_name', 'table' => 'indart_translation_todo', 'field' => 'field_name', 'plugin_id' => 'standard', 'label' => 'Field'],
      'todo_type' => ['id' => 'todo_type', 'table' => 'indart_translation_todo', 'field' => 'todo_type', 'plugin_id' => 'standard', 'label' => 'Type'],
      'field_value' => ['id' => 'field_value', 'table' => 'indart_translation_todo', 'field' => 'field_value', 'plugin_id' => 'standard', 'label' => 'Value'],
      'changed' => ['id' => 'changed', 'table' => 'indart_translation_todo', 'field' => 'changed', 'plugin_id' => 'timestamp', 'label' => 'Updated'],
    ];
    $default['filters'] = [];
    $default['sorts'] = [
      'changed' => ['id' => 'changed', 'table' => 'indart_translation_todo', 'field' => 'changed', 'plugin_id' => 'date', 'order' => 'DESC'],
    ];
    $default['pager'] = [
      'type' => 'full',
      'options' => ['items_per_page' => 50],
    ];
    $default['style'] = [
      'type' => 'table',
      'options' => ['columns' => [], 'default' => '-1', 'info' => []],
    ];
    $default['row'] = ['type' => 'fields', 'options' => []];
    $default['access'] = [
      'type' => 'perm',
      'options' => ['perm' => 'administer nodes'],
    ];

    $view->set('display', [
      'default' => $this->displayConfig('default', 'default', 'Default', 0, $default),
      'page_admin' => $this->displayConfig('page_admin', 'page', 'Admin page', 1, [
        'path' => 'admin/content/translation-todo',
        'menu' => [
          'type' => 'normal',
          'title' => 'Translation TODO',
          'description' => '',
          'weight' => 30,
          'name' => 'admin',
        ],
      ]),
    ]);
    $view->save();
  }

  private function loadOrCreate(
    string $id,
    string $label,
    string $baseTable,
    string $baseField,
    string $module,
  ): View {
    $view = View::load($id);
    if (!$view) {
      $view = View::create([
        'id' => $id,
        'label' => $label,
        'description' => '',
        'tag' => 'indart',
        'module' => $module,
        'base_table' => $baseTable,
        'base_field' => $baseField,
        'display' => [],
      ]);
    }
    else {
      $view->set('label', $label);
      $view->set('base_table', $baseTable);
      $view->set('base_field', $baseField);
      $view->set('module', $module);
      $view->set('tag', 'indart');
    }
    return $view;
  }

  private function defaultDisplayOptions(string $rowType, string $viewMode): array {
    return [
      'title' => '',
      'fields' => [],
      'pager' => [
        'type' => 'none',
        'options' => ['offset' => 0],
      ],
      'exposed_form' => [
        'type' => 'basic',
        'options' => [
          'submit_button' => 'Apply',
          'reset_button' => FALSE,
          'reset_button_label' => 'Reset',
          'exposed_sorts_label' => 'Sort by',
          'sort_asc_label' => 'Asc',
          'sort_desc_label' => 'Desc',
        ],
      ],
      'access' => [
        'type' => 'perm',
        'options' => ['perm' => 'access content'],
      ],
      'cache' => [
        'type' => 'tag',
        'options' => [],
      ],
      'filters' => [],
      'sorts' => [],
      'arguments' => [],
      'style' => [
        'type' => 'default',
        'options' => [
          'grouping' => [],
          'row_class' => '',
          'default_row_class' => TRUE,
          'uses_fields' => FALSE,
        ],
      ],
      'row' => [
        'type' => $rowType,
        'options' => [
          'view_mode' => $viewMode,
        ],
      ],
      'query' => [
        'type' => 'views_query',
        'options' => [],
      ],
      'relationships' => [],
      'header' => [],
      'footer' => [],
      'empty' => [],
      'display_extenders' => [],
    ];
  }

  private function displayConfig(
    string $id,
    string $plugin,
    string $title,
    int $position,
    array $displayOptions,
  ): array {
    return [
      'id' => $id,
      'display_title' => $title,
      'display_plugin' => $plugin,
      'position' => $position,
      'display_options' => $displayOptions,
    ];
  }

  private function statusFilter(): array {
    return [
      'id' => 'status',
      'table' => 'node_field_data',
      'field' => 'status',
      'plugin_id' => 'boolean',
      'entity_type' => 'node',
      'entity_field' => 'status',
      'operator' => '=',
      'value' => '1',
    ];
  }

  private function bundleFilter(string $table, string $field, string $entityType, array $bundles): array {
    return [
      'id' => $field,
      'table' => $table,
      'field' => $field,
      'plugin_id' => 'bundle',
      'entity_type' => $entityType,
      'entity_field' => $field,
      'operator' => 'in',
      'value' => $bundles,
    ];
  }

  private function langcodeFilter(string $table, string $entityType): array {
    return [
      'id' => 'langcode',
      'table' => $table,
      'field' => 'langcode',
      'plugin_id' => 'language',
      'entity_type' => $entityType,
      'entity_field' => 'langcode',
      'operator' => 'in',
      'value' => ['***LANGUAGE_language_content***' => '***LANGUAGE_language_content***'],
    ];
  }

}

(new IndartViewsSetup())->run();
print "Phase 2.5 views setup complete.\n";
