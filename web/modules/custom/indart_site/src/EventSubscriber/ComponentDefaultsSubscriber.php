<?php

declare(strict_types=1);

namespace Drupal\indart_site\EventSubscriber;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\layout_paragraphs\Event\LayoutParagraphsComponentDefaultsEvent;
use Drupal\paragraphs\Entity\Paragraph;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * New Mercury sections open with example copy and a photograph.
 */
final class ComponentDefaultsSubscriber implements EventSubscriberInterface {

  /**
   * Constructs the subscriber.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      LayoutParagraphsComponentDefaultsEvent::EVENT_NAME => 'applyDefaults',
    ];
  }

  /**
   * Fills the paragraph create values for one component type.
   */
  public function applyDefaults(LayoutParagraphsComponentDefaultsEvent $event): void {
    $values = $this->valuesFor($event->getParagraphTypeId());
    if ($values === []) {
      return;
    }
    $event->setDefaultValues($values);
  }

  /**
   * Example field values, keyed by paragraph type.
   *
   * @return array<string, mixed>
   *   Values passed to the paragraph create call.
   */
  private function valuesFor(string $type): array {
    $image = $this->exampleImage();
    return match ($type) {
      'directions_hero' => [
        'field_eyebrow' => 'INDART',
        'field_rich_title' => $this->text('Mobilier pentru fiecare spațiu.'),
        'field_lead' => $this->text('Trei direcții, aceeași grijă pentru detalii: colecții, mobilier personalizat și bucătării.'),
        'field_index_label' => 'Alege ce ți se potrivește',
        'field_items' => [
          $this->card('01', 'Mobilier de colecție', 'Canapele, paturi și dulapuri din catalog.', $image),
          $this->card('02', 'Mobilier la comandă', 'Dulapuri, dressinguri și livinguri pe măsură.', $image),
          $this->card('03', 'Bucătării la comandă', 'Proiectare și finisaje adaptate casei.', $image),
        ],
      ],
      'hero_banner' => $this->withImage([
        'field_eyebrow' => 'INDART',
        'field_title' => 'Mobilier pentru fiecare spațiu.',
        'field_subtitle' => 'Colecții, mobilier personalizat și bucătării, în Chișinău.',
      ], 'field_media', $image),
      'hero_video' => $this->withImage([
        'field_caption' => 'Design actual. Confort autentic.',
      ], 'field_hero_image_media', $image),
      'page_header' => [
        'field_eyebrow' => 'INDART',
        'field_title' => 'Titlul paginii',
        'field_lead' => $this->text('Câteva rânduri care spun despre ce este pagina.'),
      ],
      'signal_strip' => [
        'field_items' => [
          $this->stat('2004', 'Din'),
          $this->stat('2', 'Showroom-uri'),
          $this->stat('3D', 'Proiect'),
          $this->stat('100%', 'Producție proprie'),
        ],
      ],
      'image_text' => $this->withImage([
        'field_eyebrow' => 'INDART',
        'field_rich_title' => $this->text('Mobilier gândit pentru spațiul tău.'),
        'field_text' => $this->text('Dimensiuni, materiale și finisaje alese împreună, înainte de producție.'),
      ], 'field_image', $image),
      'text_block' => [
        'field_title' => 'O idee, dusă până la capăt.',
        'field_lead' => $this->text('De la măsurători la montaj, același proiect.'),
      ],
      'rich_text' => [
        'field_body' => $this->text('Text de exemplu. Înlocuiește-l cu textul paginii.'),
      ],
      'section_heading' => [
        'field_eyebrow' => 'INDART',
        'field_section_title' => 'Titlu de secțiune',
        'field_section_intro' => $this->text('Câteva rânduri care explică secțiunea.'),
      ],
      'image_card_pair' => [
        'field_pair_cards' => [
          $this->card('01', 'Prima direcție', 'Un rând care spune ce găsește clientul aici.', $image),
          $this->card('02', 'A doua direcție', 'Un rând care spune ce găsește clientul aici.', $image),
        ],
      ],
      'card_grid' => [
        'field_heading' => $this->heading('Soluții pentru spațiul tău', 'Alege tipul de mobilier. Detaliile le stabilim împreună.'),
        'field_items' => [
          $this->card('', 'Dressing', 'Uși, sertare și organizare pe măsură.', $image),
          $this->card('', 'Living', 'Perete TV, comode și biblioteci.', $image),
          $this->card('', 'Birou', 'Mobilier pentru lucru, acasă sau la firmă.', $image),
        ],
      ],
      'image_grid' => $this->withImages([
        'field_heading' => $this->heading('Galerie', 'Fotografii din proiecte realizate.'),
      ], $image),
      'accordion_gallery' => [
        'field_heading' => $this->heading('Configurații', 'Deschide un rând ca să vezi fotografiile.'),
      ],
      'accordion_steps' => [
        'field_heading' => $this->heading('Cum lucrăm', 'Patru pași, de la idee la montaj.'),
        'field_items' => [
          $this->step('01', 'Discuție', 'Ne spui spațiul și ce vrei să obții.'),
          $this->step('02', 'Proiect', 'Măsurători și o propunere 3D.'),
          $this->step('03', 'Producție', 'Mobilierul se face în atelierul nostru.'),
          $this->step('04', 'Montaj', 'Echipa montează și predă lucrarea.'),
        ],
      ],
      'icon_grid' => [
        'field_eyebrow' => 'INDART',
        'field_grid_heading' => 'De ce INDART',
        'field_grid_intro' => $this->text('Câteva lucruri pe care te poți baza.'),
        'field_grid_variant' => 'usp_row',
        'field_grid_items' => [
          $this->icon('Din 2004', 'Producem mobilier în Chișinău.'),
          $this->icon('Proiect 3D', 'Vezi rezultatul înainte de producție.'),
          $this->icon('Montaj', 'Echipa noastră predă lucrarea gata.'),
        ],
      ],
      'stats_band' => [
        'field_eyebrow' => 'INDART',
        'field_rich_title' => $this->text('Cifre care țin de atelier, nu de reclamă.'),
        'field_items' => [
          $this->stat('2004', 'Anul în care am început'),
          $this->stat('2', 'Showroom-uri în Chișinău'),
          $this->stat('1', 'Atelier propriu'),
        ],
      ],
      'faq_list' => [
        'field_eyebrow' => 'Întrebări',
        'field_title' => 'Întrebări frecvente',
        'field_intro' => $this->text('Răspunsuri scurte, din tema aleasă.'),
        'field_first_open' => 1,
      ],
      'faq_accordion' => [
        'field_title' => 'Întrebări frecvente',
        'field_items' => [
          $this->step('', 'Cât durează?', 'Depinde de proiect. Îți spunem termenul după măsurători.'),
          $this->step('', 'Pot alege materialele?', 'Da. Le vezi în showroom, înainte de producție.'),
        ],
      ],
      'portfolio_grid' => [
        'field_heading' => $this->heading('Proiecte', 'Lucrări realizate de INDART.'),
        'field_show_filters' => 1,
      ],
      'category_cards' => [
        'field_heading' => $this->heading('Catalog', 'Alege categoria.'),
      ],
      'showroom_list' => [
        'field_heading' => $this->heading('Showroom-uri', 'Două adrese în Chișinău.'),
      ],
      'project_mosaic' => [
        'field_heading' => $this->heading('Proiecte', 'Câteva lucrări din aceeași familie.'),
        'field_item_count' => 5,
      ],
      'lead_form' => [
        'field_eyebrow' => 'Contact',
        'field_title' => 'Scrie-ne',
        'field_form_title' => 'Cere o ofertă',
        'field_lead' => $this->text('Lasă un mesaj. Îți răspundem în ziua lucrătoare.'),
        'field_webform' => ['target_id' => 'contact'],
      ],
      'webform_block' => [
        'field_webform' => ['target_id' => 'contact'],
      ],
      'cta_banner' => $this->withImage([
        'field_eyebrow' => 'INDART',
        'field_title' => 'Hai să discutăm proiectul.',
        'field_lead' => $this->text('Spune-ne ce îți trebuie. Revenim cu o propunere.'),
      ], 'field_image', $image),
      'cta_buttons' => [
        'field_items' => [
          ['entity' => Paragraph::create([
            'type' => 'cta_button_item',
            'field_label' => 'Solicită ofertă',
            'field_button_style' => 'dark',
            'field_link' => [
              'uri' => 'internal:/contacte',
              'title' => 'Solicită ofertă',
            ],
          ])],
        ],
      ],
      'contact_help' => [
        'field_title' => 'Cum te ajutăm',
        'field_lead' => $this->text('Sună, scrie sau vino în showroom.'),
      ],
      'legal_data' => [
        'field_title' => 'Date juridice',
      ],
      default => [],
    };
  }

  /**
   * A section heading paragraph, not yet saved.
   *
   * @return array<string, mixed>
   *   One entity-reference revision item.
   */
  private function heading(string $title, string $intro): array {
    return [
      'entity' => Paragraph::create([
        'type' => 'section_heading',
        'field_section_title' => $title,
        'field_section_intro' => $this->text($intro),
      ]),
    ];
  }

  /**
   * One image card.
   *
   * @param array{target_id: int}|null $image
   *   The example media reference.
   *
   * @return array<string, mixed>
   *   One entity-reference revision item.
   */
  private function card(string $kicker, string $title, string $subtitle, ?array $image): array {
    $values = [
      'type' => 'image_card',
      'field_card_title' => $title,
      'field_card_subtitle' => $subtitle,
    ];
    if ($kicker !== '') {
      $values['field_card_kicker'] = $kicker;
    }
    if ($image) {
      $values['field_card_image_media'] = $image;
    }
    return ['entity' => Paragraph::create($values)];
  }

  /**
   * One process step.
   *
   * @return array<string, mixed>
   *   One entity-reference revision item.
   */
  private function step(string $label, string $title, string $text): array {
    $values = [
      'type' => 'accordion_step_item',
      'field_title' => $title,
      'field_text' => $this->text($text),
    ];
    if ($label !== '') {
      $values['field_step_label'] = $label;
    }
    return ['entity' => Paragraph::create($values)];
  }

  /**
   * One number on a band.
   *
   * @return array<string, mixed>
   *   One entity-reference revision item.
   */
  private function stat(string $number, string $label): array {
    return [
      'entity' => Paragraph::create([
        'type' => 'stat_item',
        'field_number' => $number,
        'field_label' => $label,
      ]),
    ];
  }

  /**
   * One icon row, without a pictogram file.
   *
   * @return array<string, mixed>
   *   One entity-reference revision item.
   */
  private function icon(string $title, string $text): array {
    return [
      'entity' => Paragraph::create([
        'type' => 'icon_item',
        'field_icon_title' => $title,
        'field_icon_text' => $this->text($text),
        'field_show_icon' => 0,
      ]),
    ];
  }

  /**
   * Attaches the example photograph when one exists.
   *
   * @param array<string, mixed> $values
   *   Field values gathered so far.
   * @param array{target_id: int}|null $image
   *   The example media reference.
   *
   * @return array<string, mixed>
   *   The same values, plus the image field.
   */
  private function withImage(array $values, string $field, ?array $image): array {
    if ($image) {
      $values[$field] = $image;
    }
    return $values;
  }

  /**
   * Repeats the example photograph so a gallery is not empty.
   *
   * @param array<string, mixed> $values
   *   Field values gathered so far.
   * @param array{target_id: int}|null $image
   *   The example media reference.
   *
   * @return array<string, mixed>
   *   The same values, plus three images.
   */
  private function withImages(array $values, ?array $image): array {
    if ($image) {
      $values['field_images'] = [$image, $image, $image];
    }
    return $values;
  }

  /**
   * A long-text value in the restricted editor format.
   *
   * @return array{value: string, format: string}
   *   A formatted text item.
   */
  private function text(string $value): array {
    return [
      'value' => $value,
      'format' => 'basic_html',
    ];
  }

  /**
   * The hero poster, found by its file URI.
   *
   * @return array{target_id: int}|null
   *   A media reference, or NULL when the file is missing.
   */
  private function exampleImage(): ?array {
    $mid = $this->database->query("SELECT m.mid FROM {media_field_data} m INNER JOIN {media__field_media_image} i ON i.entity_id = m.mid INNER JOIN {file_managed} f ON f.fid = i.field_media_image_target_id WHERE f.uri LIKE :uri ORDER BY m.mid ASC", [
      ':uri' => '%hero-poster-source%',
    ])->fetchField();
    if (!$mid) {
      return NULL;
    }
    $media = $this->entityTypeManager->getStorage('media')->load((int) $mid);
    if (!$media) {
      return NULL;
    }
    return ['target_id' => (int) $media->id()];
  }

}
