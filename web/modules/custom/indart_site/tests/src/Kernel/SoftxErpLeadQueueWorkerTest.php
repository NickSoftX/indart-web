<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\Core\Queue\RequeueException;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\KernelTests\KernelTestBase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * Verifies queue safety behavior for ERP lead delivery.
 */
final class SoftxErpLeadQueueWorkerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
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
    $this->installConfig(['indart_site']);
    $this->installQueueTable();
  }

  public function testMissingEndpointLeavesQueueItem(): void {
    $this->config('indart_site.settings')
      ->set('erp.endpoint_url', '')
      ->set('erp.timeout', 3)
      ->save();

    $this->createQueueItem();
    $this->assertSame(1, $this->queueCount());

    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('indart_site_softxerp_lead');
    $queue = $this->container->get('queue')->get('indart_site_softxerp_lead');
    $item = $queue->claimItem();
    $this->assertNotFalse($item);

    try {
      $worker->processItem($item->data);
      $this->fail('Expected SuspendQueueException when ERP endpoint is missing.');
    }
    catch (SuspendQueueException) {
      $queue->releaseItem($item);
    }

    $this->assertSame(1, $this->queueCount());
  }

  public function testSuccessfulResponseDeletesQueueItem(): void {
    $this->config('indart_site.settings')
      ->set('erp.endpoint_url', 'https://erp.example.test/leads')
      ->set('erp.timeout', 3)
      ->save();

    $mock = new MockHandler([
      new Response(201, ['content-type' => 'application/json'], '{"ok":true}'),
    ]);
    $client = new Client(['handler' => HandlerStack::create($mock)]);
    $this->container->set('http_client', $client);

    $this->createQueueItem();
    $this->assertSame(1, $this->queueCount());

    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('indart_site_softxerp_lead');
    $queue = $this->container->get('queue')->get('indart_site_softxerp_lead');
    $item = $queue->claimItem();
    $this->assertNotFalse($item);
    $worker->processItem($item->data);
    $queue->deleteItem($item);

    $this->assertSame(0, $this->queueCount());
  }

  public function testNon2xxResponseKeepsQueueItem(): void {
    $this->config('indart_site.settings')
      ->set('erp.endpoint_url', 'https://erp.example.test/leads')
      ->set('erp.timeout', 3)
      ->save();

    $mock = new MockHandler([
      new Response(500, ['content-type' => 'application/json'], '{"ok":false}'),
    ]);
    $client = new Client(['handler' => HandlerStack::create($mock)]);
    $this->container->set('http_client', $client);

    $this->createQueueItem();
    $this->assertSame(1, $this->queueCount());

    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('indart_site_softxerp_lead');
    $queue = $this->container->get('queue')->get('indart_site_softxerp_lead');
    $item = $queue->claimItem();
    $this->assertNotFalse($item);

    try {
      $worker->processItem($item->data);
      $this->fail('Expected RequeueException for a non-2xx ERP response.');
    }
    catch (RequeueException) {
      $queue->releaseItem($item);
    }

    $this->assertSame(1, $this->queueCount());
  }

  private function createQueueItem(): void {
    $this->container->get('queue')->get('indart_site_softxerp_lead')->createItem([
      'sid' => 42,
      'webform_id' => 'comanda',
      'data' => ['variant_id' => '99'],
      'created' => 1700000000,
    ]);
  }

  private function queueCount(): int {
    return (int) $this->container->get('database')->query(
      'SELECT COUNT(*) FROM {queue} WHERE name = :name',
      [':name' => 'indart_site_softxerp_lead']
    )->fetchField();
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
