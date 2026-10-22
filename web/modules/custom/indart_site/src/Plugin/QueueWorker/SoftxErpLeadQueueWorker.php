<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\QueueWorker;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\RequeueException;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\Queue\QueueWorkerBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Queues lead payloads for the upcoming softxERP integration.
 *
 * @QueueWorker(
 *   id = "indart_site_softxerp_lead",
 *   title = @Translation("INDART softxERP lead queue"),
 *   cron = {"time" = 15}
 * )
 */
final class SoftxErpLeadQueueWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ClientInterface $httpClient,
    private readonly LoggerInterface $logger,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('http_client'),
      $container->get('logger.factory')->get('indart_erp'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    $submissionId = (int) ($data['sid'] ?? 0);
    $config = $this->configFactory->get('indart_site.settings');
    $endpoint = trim((string) ($config->get('erp.endpoint_url') ?? ''));
    $timeout = max(1, (int) ($config->get('erp.timeout') ?? 10));

    if ($endpoint === '') {
      $this->logger->warning('ERP endpoint missing; keeping queue item for submission @sid.', [
        '@sid' => (string) $submissionId,
      ]);
      throw new SuspendQueueException('softxERP endpoint is not configured.');
    }

    try {
      $response = $this->httpClient->request('POST', $endpoint, [
        'json' => $data,
        'timeout' => $timeout,
        'connect_timeout' => $timeout,
      ]);
    }
    catch (TransferException $exception) {
      $this->logger->error('ERP request failed for submission @sid: @message', [
        '@sid' => (string) $submissionId,
        '@message' => $exception->getMessage(),
      ]);
      throw new RequeueException('ERP request failed.', 0, $exception);
    }

    $status = $response->getStatusCode();
    if ($status < 200 || $status >= 300) {
      $this->logger->error('ERP response @status for submission @sid; queue item retained.', [
        '@status' => (string) $status,
        '@sid' => (string) $submissionId,
      ]);
      throw new RequeueException('ERP response was not successful.');
    }

    $this->logger->notice('ERP accepted lead submission @sid (HTTP @status).', [
      '@sid' => (string) $submissionId,
      '@status' => (string) $status,
    ]);
  }

}
