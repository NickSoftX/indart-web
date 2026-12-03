<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Renders a lead form outside the cacheable page shell.
 */
final class LeadFormLazyBuilder implements TrustedCallbackInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LeadWebformViewBuilder $leadWebformViewBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['build'];
  }

  /**
   * Build one lead form for a placeholder.
   *
   * @return array<string, mixed>
   *   Form render array.
   */
  public function build(string $kind, string $paragraphId, string $nodeId, string $langcode): array {
    $paragraph = NULL;
    if ($paragraphId !== '0') {
      $loaded = $this->entityTypeManager->getStorage('paragraph')->load($paragraphId);
      $paragraph = $loaded instanceof ParagraphInterface ? $loaded : NULL;
    }
    $node = NULL;
    if ($nodeId !== '0') {
      $loadedNode = $this->entityTypeManager->getStorage('node')->load($nodeId);
      $node = $loadedNode instanceof NodeInterface ? $loadedNode : NULL;
    }

    return match ($kind) {
      'contact' => $paragraph instanceof ParagraphInterface
        ? $this->leadWebformViewBuilder->buildContactWebformNow($paragraph, $langcode, $node)
        : [],
      'calcul_pret' => $paragraph instanceof ParagraphInterface
        ? $this->leadWebformViewBuilder->buildCustomFurnitureWebformNow($paragraph, $langcode, $node)
        : [],
      'comanda' => $node instanceof NodeInterface
        ? $this->leadWebformViewBuilder->buildConsultationWebformNow($node, $langcode)
        : [],
      default => [],
    };
  }

}
