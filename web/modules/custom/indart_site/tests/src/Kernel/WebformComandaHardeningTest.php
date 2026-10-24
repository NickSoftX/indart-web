<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;

/**
 * Verifies server-side hardening for product lead submissions.
 */
final class WebformComandaHardeningTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'field',
    'text',
    'node',
    'paragraphs',
    'entity_reference_revisions',
    'webform',
    'indart_site',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('system', ['sequences']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('webform_submission');
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['node', 'webform', 'indart_site']);
    $this->installQueueTable();
    $this->createProductVariantModel();
    $this->createComandaWebform();
  }

  public function testTamperedPriceDoesNotReachQueue(): void {
    $variant = Paragraph::create([
      'type' => 'product_variant',
      'langcode' => 'ro',
      'field_name' => [['value' => 'Venezia 1.4']],
      'field_price' => [['value' => '20990.00']],
      'field_erp_item_code' => [['value' => 'VNZ14']],
    ]);
    $variant->save();

    $node = Node::create([
      'type' => 'product',
      'title' => 'Venezia',
      'status' => 1,
      'field_variants' => [
        [
          'target_id' => $variant->id(),
          'target_revision_id' => $variant->getRevisionId(),
        ],
      ],
    ]);
    $node->save();

    $submission = WebformSubmission::create([
      'webform_id' => 'comanda',
      'data' => [
        'name' => 'Tamper Test',
        'phone' => '+37367000000',
        'variant_id' => (string) $variant->id(),
        'variant_name' => 'MALICIOUS_VARIANT',
        'price' => '1.00',
        'erp_item_code' => 'MALICIOUS',
        'product' => 'Fake product',
        'language' => 'ro',
        'page_url' => 'https://example.test/fake',
        'consent' => 1,
      ],
      'langcode' => 'ro',
    ]);
    $submission->save();

    $queue = $this->container->get('queue')->get('indart_site_softxerp_lead');
    $item = $queue->claimItem();
    $this->assertNotFalse($item);
    $payload = (array) ($item->data['data'] ?? []);

    $this->assertNotSame('Fake product', (string) ($payload['product'] ?? ''));
    $this->assertNotSame('MALICIOUS_VARIANT', (string) ($payload['variant_name'] ?? ''));
    $this->assertNotSame('MALICIOUS', (string) ($payload['erp_item_code'] ?? ''));
    $this->assertNotSame('1.00', (string) ($payload['price'] ?? ''));
    $this->assertNotSame('MALICIOUS', (string) ($payload['erp_item_code'] ?? ''));

    $queue->deleteItem($item);
  }

  private function createProductVariantModel(): void {
    NodeType::create([
      'type' => 'product',
      'name' => 'Product',
    ])->save();

    ParagraphsType::create([
      'id' => 'product_variant',
      'label' => 'Product variant',
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_name',
      'entity_type' => 'paragraph',
      'type' => 'string',
      'cardinality' => 1,
      'translatable' => TRUE,
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_price',
      'entity_type' => 'paragraph',
      'type' => 'decimal',
      'settings' => ['precision' => 12, 'scale' => 2],
      'cardinality' => 1,
      'translatable' => TRUE,
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_erp_item_code',
      'entity_type' => 'paragraph',
      'type' => 'string',
      'cardinality' => 1,
      'translatable' => TRUE,
    ])->save();

    FieldConfig::create([
      'field_name' => 'field_name',
      'entity_type' => 'paragraph',
      'bundle' => 'product_variant',
      'label' => 'Name',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_price',
      'entity_type' => 'paragraph',
      'bundle' => 'product_variant',
      'label' => 'Price',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_erp_item_code',
      'entity_type' => 'paragraph',
      'bundle' => 'product_variant',
      'label' => 'ERP item code',
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_variants',
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'cardinality' => -1,
      'translatable' => TRUE,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_variants',
      'entity_type' => 'node',
      'bundle' => 'product',
      'label' => 'Variants',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => [
            'product_variant' => 'product_variant',
          ],
        ],
      ],
    ])->save();

    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  }

  private function createComandaWebform(): void {
    $webform = Webform::create([
      'id' => 'comanda',
      'title' => 'Comanda',
      'status' => Webform::STATUS_OPEN,
    ]);
    $webform->setElements([
      'name' => ['#type' => 'textfield', '#title' => 'Name', '#required' => TRUE],
      'phone' => ['#type' => 'textfield', '#title' => 'Phone', '#required' => TRUE],
      'variant_id' => ['#type' => 'hidden', '#title' => 'Variant ID'],
      'product' => ['#type' => 'hidden', '#title' => 'Product'],
      'variant_name' => ['#type' => 'hidden', '#title' => 'Variant name'],
      'erp_item_code' => ['#type' => 'hidden', '#title' => 'ERP item code'],
      'price' => ['#type' => 'hidden', '#title' => 'Price'],
      'language' => ['#type' => 'hidden', '#title' => 'Language'],
      'page_url' => ['#type' => 'hidden', '#title' => 'URL'],
      'consent' => ['#type' => 'checkbox', '#title' => 'Consent', '#required' => TRUE],
      'actions' => ['#type' => 'webform_actions'],
    ]);
    $webform->set('handlers', [
      'softxerp_lead_queue' => [
        'id' => 'indart_softxerp_lead',
        'handler_id' => 'softxerp_lead_queue',
        'label' => 'INDART softxERP lead queue',
        'status' => TRUE,
        'weight' => 20,
        'settings' => [
          'lead_type' => 'order',
          'states' => ['completed'],
          'field_map' => [
            'name' => 'name',
            'phone' => 'phone',
            'message' => 'message',
            'language' => 'language',
            'page_url' => 'page_url',
            'source' => 'source',
            'variant_id' => 'variant_id',
            'category' => 'category',
            'attachment' => 'attachment',
          ],
        ],
      ],
    ]);
    $webform->save();
  }

  private function installQueueTable(): void {
    $schema = $this->container->get('database')->schema();
    if ($schema->tableExists('queue')) {
      return;
    }
    $schema->createTable('queue', [
      'description' => 'Stores items in queues.',
      'fields' => [
        'item_id' => [
          'type' => 'serial',
          'unsigned' => TRUE,
          'not null' => TRUE,
        ],
        'name' => [
          'type' => 'varchar_ascii',
          'length' => 255,
          'not null' => TRUE,
          'default' => '',
        ],
        'data' => [
          'type' => 'blob',
          'not null' => FALSE,
          'size' => 'big',
          'serialize' => TRUE,
        ],
        'expire' => [
          'type' => 'int',
          'not null' => TRUE,
          'default' => 0,
          'size' => 'big',
        ],
        'created' => [
          'type' => 'int',
          'not null' => TRUE,
          'default' => 0,
          'size' => 'big',
        ],
      ],
      'primary key' => ['item_id'],
      'indexes' => [
        'name_created' => ['name', 'created'],
        'expire' => ['expire'],
      ],
    ]);
  }

}
