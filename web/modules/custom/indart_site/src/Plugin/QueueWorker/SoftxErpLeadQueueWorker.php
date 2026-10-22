<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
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
      $container->get('logger.factory')->get('indart_site'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    // Placeholder worker: the remote ERP endpoint will be wired in a follow-up.
    $submissionId = (int) ($data['sid'] ?? 0);
    $this->logger->notice('softxERP lead queue received webform submission @sid.', [
      '@sid' => (string) $submissionId,
    ]);
  }

}
