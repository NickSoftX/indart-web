<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\layout_paragraphs\Event\LayoutParagraphsComponentDefaultsEvent;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Fills a new page with the sections of a chosen template.
 */
final class PageTemplateBuilder {

  public function __construct(
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {
  }

  /**
   * Adds the template sections when the page does not have any yet.
   */
  public function apply(NodeInterface $node, string $template): void {
    if ($node->bundle() !== 'page' || !$node->hasField('field_components') || !$node->get('field_components')->isEmpty()) {
      return;
    }
    $types = match ($template) {
      'service' => ['hero_banner', 'card_grid', 'image_text', 'image_grid', 'accordion_steps', 'cta_banner', 'faq_list', 'lead_form'],
      'presentation' => ['page_header', 'image_grid', 'icon_grid', 'accordion_steps', 'cta_banner'],
      default => [],
    };
    if ($types === []) {
      return;
    }
    $items = [];
    foreach ($types as $type) {
      $event = new LayoutParagraphsComponentDefaultsEvent($type, []);
      $this->eventDispatcher->dispatch($event, LayoutParagraphsComponentDefaultsEvent::EVENT_NAME);
      $paragraph = Paragraph::create(['type' => $type] + $event->getDefaultValues());
      if ($type === 'icon_grid' && $paragraph->hasField('field_grid_variant')) {
        $paragraph->set('field_grid_variant', 'timeline');
      }
      $paragraph->save();
      $items[] = [
        'target_id' => $paragraph->id(),
        'target_revision_id' => $paragraph->getRevisionId(),
      ];
    }
    $node->set('field_components', $items);
  }

}
