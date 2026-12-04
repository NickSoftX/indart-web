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
   * Cards for the places an editor works.
   */
  public function build(): array {
    $build = [
      '#type' => 'container',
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
    foreach ($this->links() as $index => $link) {
      $build['card_' . $index] = [
        '#type' => 'inline_template',
        '#template' => '<a class="ds-editor-home__link" href="{{ url }}"><span class="ds-editor-home__mark" aria-hidden="true">{{ icon }}</span><span><strong>{{ title }}</strong><small>{{ text }}</small></span></a>',
        '#context' => [
          'url' => $link['url']->toString(),
          'icon' => $link['icon'],
          'title' => $link['title'],
          'text' => $link['text'],
        ],
      ];
    }
    return $build;
  }

  /**
   * Destinations, in the order the editor reads them.
   *
   * @return list<array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, text: \Drupal\Core\StringTranslation\TranslatableMarkup, icon: string, url: \Drupal\Core\Url}>
   */
  private function links(): array {
    $content = static fn (string $type): Url => Url::fromRoute('view.content.page_1', [], ['query' => ['type' => $type]]);
    $terms = static fn (string $vocabulary): Url => Url::fromRoute('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => $vocabulary]);
    $t = fn (string $text): TranslatableMarkup => $this->t($text, [], ['context' => 'indart']);

    return [
      ['icon' => '☰', 'title' => $t('Pagini'), 'text' => $t('Paginile site-ului, cu traducerea în rusă.'), 'url' => $content('page')],
      ['icon' => '▣', 'title' => $t('Produse'), 'text' => $t('Fișele de produs, prețuri și imagini.'), 'url' => $content('product')],
      ['icon' => '▤', 'title' => $t('Categorii'), 'text' => $t('Categoriile din catalog și cardurile lor.'), 'url' => $terms('category')],
      ['icon' => '▦', 'title' => $t('Proiecte portofoliu'), 'text' => $t('Proiectele arătate în portofoliu.'), 'url' => $content('project')],
      ['icon' => '▩', 'title' => $t('Țesături'), 'text' => $t('Colecțiile de stofe și mostrele de culoare.'), 'url' => $terms('fabric_collection')],
      ['icon' => '?', 'title' => $t('Întrebări frecvente'), 'text' => $t('Întrebarea, răspunsul și tema.'), 'url' => $content('faq')],
      ['icon' => '⌂', 'title' => $t('Showroom-uri'), 'text' => $t('Adresa, programul, telefonul și harta.'), 'url' => $content('showroom')],
      ['icon' => '≡', 'title' => $t('Meniuri'), 'text' => $t('Linkurile din meniul de sus.'), 'url' => Url::fromRoute('entity.menu.collection')],
      ['icon' => '✉', 'title' => $t('Leaduri'), 'text' => $t('Cererile primite din formulare.'), 'url' => Url::fromRoute('indart_site.leads')],
      ['icon' => '⚙', 'title' => $t('Setări site'), 'text' => $t('Telefoane, program, messengers și date juridice.'), 'url' => Url::fromRoute('indart_site.settings')],
    ];
  }

}
