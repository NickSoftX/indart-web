<?php

declare(strict_types=1);

namespace Drupal\indart_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * The page an editor sees after signing in.
 */
final class EditorDashboardController extends ControllerBase {

  /**
   * Page title.
   */
  public function title(): TranslatableMarkup {
    return $this->t('De unde începi', [], ['context' => 'indart']);
  }

  /**
   * Large links to the places an editor works.
   */
  public function build(): array {
    $items = [];
    foreach ($this->links() as $link) {
      $items[] = [
        '#type' => 'link',
        '#title' => $link['title'],
        '#url' => $link['url'],
        '#attributes' => ['class' => ['ds-editor-home__link']],
      ];
    }

    return [
      '#theme' => 'item_list',
      '#items' => $items,
      '#attributes' => [
        'class' => ['ds-editor-home'],
        'data-ds' => 'editor-home',
      ],
      '#attached' => [
        'library' => ['indart_site/editor_dashboard'],
      ],
      '#cache' => [
        'contexts' => ['languages:language_interface', 'user.permissions'],
      ],
    ];
  }

  /**
   * Destinations, in the order the editor reads them.
   *
   * @return list<array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, url: \Drupal\Core\Url}>
   */
  private function links(): array {
    $content = static fn (string $type): Url => Url::fromRoute('view.content.page_1', [], ['query' => ['type' => $type]]);
    $terms = static fn (string $vocabulary): Url => Url::fromRoute('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => $vocabulary]);

    return [
      ['title' => $this->t('Pagini', [], ['context' => 'indart']), 'url' => $content('page')],
      ['title' => $this->t('Produse', [], ['context' => 'indart']), 'url' => $content('product')],
      ['title' => $this->t('Categorii', [], ['context' => 'indart']), 'url' => $terms('category')],
      ['title' => $this->t('Proiecte portofoliu', [], ['context' => 'indart']), 'url' => $content('project')],
      ['title' => $this->t('Țesături', [], ['context' => 'indart']), 'url' => $terms('fabric_collection')],
      ['title' => $this->t('Întrebări frecvente', [], ['context' => 'indart']), 'url' => $content('faq')],
      ['title' => $this->t('Showroom-uri', [], ['context' => 'indart']), 'url' => $content('showroom')],
      ['title' => $this->t('Meniuri', [], ['context' => 'indart']), 'url' => Url::fromRoute('entity.menu.collection')],
      ['title' => $this->t('Leaduri', [], ['context' => 'indart']), 'url' => Url::fromRoute('entity.webform_submission.collection')],
      ['title' => $this->t('Setări site', [], ['context' => 'indart']), 'url' => Url::fromRoute('indart_site.settings')],
    ];
  }

}
