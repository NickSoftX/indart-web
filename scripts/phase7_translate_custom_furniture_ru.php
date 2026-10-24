<?php

declare(strict_types=1);

use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

/**
 * Phase 7 RU translation repair for custom furniture content + shared FAQ nodes.
 */
final class IndartPhase7TranslateCustomFurnitureRu {

  /**
   * @var array<string, string>
   */
  private array $cache = [];

  public function run(): void {
    $this->translateCustomFurnitureNode(12);
    $this->translateFaqCategories();
    $this->translateFaqNodes();
    print "Phase 7 RU translation repair complete.\n";
  }

  private function translateCustomFurnitureNode(int $nid): void {
    $node = Node::load($nid);
    if (!$node || !$node->hasField('field_components')) {
      return;
    }

    foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
      $ru = $paragraph->hasTranslation('ru') ? $paragraph->getTranslation('ru') : $paragraph->addTranslation('ru', []);
      $this->translateTextField($paragraph, $ru, 'field_title');
      $this->translateTextField($paragraph, $ru, 'field_subtitle');
      $this->translateTextField($paragraph, $ru, 'field_section_title');
      $this->translateLongTextField($paragraph, $ru, 'field_lead');
      $this->translateLongTextField($paragraph, $ru, 'field_text');
      $this->translateLongTextField($paragraph, $ru, 'field_section_intro');
      $this->translateLinkField($paragraph, $ru, 'field_link');
      $ru->save();

      if ($paragraph->hasField('field_items')) {
        foreach ($paragraph->get('field_items')->referencedEntities() as $item) {
          $itemRu = $item->hasTranslation('ru') ? $item->getTranslation('ru') : $item->addTranslation('ru', []);
          $this->translateTextField($item, $itemRu, 'field_title');
          $this->translateTextField($item, $itemRu, 'field_label');
          $this->translateLongTextField($item, $itemRu, 'field_text');
          $this->translateLinkField($item, $itemRu, 'field_link');
          $itemRu->save();
        }
      }
    }

    if ($node->hasTranslation('ru')) {
      $nodeRu = $node->getTranslation('ru');
      $nodeRu->setTitle($this->translateText($node->label()));
      $nodeRu->save();
    }
  }

  private function translateFaqCategories(): void {
    $ids = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->getQuery()
      ->condition('vid', 'faq_category')
      ->sort('weight', 'ASC')
      ->sort('tid', 'ASC')
      ->accessCheck(TRUE)
      ->execute();
    foreach (Term::loadMultiple($ids) as $term) {
      $ru = $term->hasTranslation('ru') ? $term->getTranslation('ru') : $term->addTranslation('ru', []);
      $ru->setName($this->translateText($term->label()));
      $ru->save();
    }
  }

  private function translateFaqNodes(): void {
    $ids = \Drupal::entityTypeManager()->getStorage('node')->getQuery()
      ->condition('type', 'faq')
      ->condition('status', 1)
      ->sort('nid', 'ASC')
      ->accessCheck(TRUE)
      ->execute();

    foreach (Node::loadMultiple($ids) as $node) {
      $ru = $node->hasTranslation('ru') ? $node->getTranslation('ru') : $node->addTranslation('ru', []);
      $ru->setTitle($this->translateText($node->label()));
      if ($node->hasField('field_answer') && !$node->get('field_answer')->isEmpty()) {
        $item = $node->get('field_answer')->first();
        $ru->set('field_answer', [
          'value' => $this->translateHtml((string) ($item->value ?? '')),
          'format' => (string) ($item->format ?: 'basic_html'),
        ]);
      }
      $ru->save();
    }
  }

  private function translateTextField(object $source, object $target, string $fieldName): void {
    if (!method_exists($source, 'hasField') || !$source->hasField($fieldName) || $source->get($fieldName)->isEmpty()) {
      return;
    }
    $text = (string) ($source->get($fieldName)->value ?? '');
    if (trim($text) === '') {
      return;
    }
    $target->set($fieldName, $this->translateText($text));
  }

  private function translateLongTextField(object $source, object $target, string $fieldName): void {
    if (!method_exists($source, 'hasField') || !$source->hasField($fieldName) || $source->get($fieldName)->isEmpty()) {
      return;
    }
    $rows = [];
    foreach ($source->get($fieldName) as $item) {
      $value = (string) ($item->value ?? '');
      if (trim($value) === '') {
        continue;
      }
      $rows[] = [
        'value' => $this->translateHtml($value),
        'format' => (string) ($item->format ?: 'basic_html'),
      ];
    }
    if ($rows !== []) {
      $target->set($fieldName, $rows);
    }
  }

  private function translateLinkField(object $source, object $target, string $fieldName): void {
    if (!method_exists($source, 'hasField') || !$source->hasField($fieldName) || $source->get($fieldName)->isEmpty()) {
      return;
    }
    $row = $source->get($fieldName)->first()?->getValue();
    if (!$row || empty($row['uri'])) {
      return;
    }
    $title = trim((string) ($row['title'] ?? ''));
    $target->set($fieldName, [[
      'uri' => (string) $row['uri'],
      'title' => $title === '' ? '' : $this->translateText($title),
    ]]);
  }

  private function translateHtml(string $html): string {
    $html = trim($html);
    if ($html === '') {
      return '';
    }
    if (!str_contains($html, '<')) {
      return $this->translateText($html);
    }

    $dom = new \DOMDocument();
    libxml_use_internal_errors(TRUE);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="root">' . $html . '</div>');
    libxml_clear_errors();
    $root = $dom->getElementById('root');
    if (!$root) {
      return $this->translateText($html);
    }

    $walker = new \DOMXPath($dom);
    $nodes = $walker->query('//text()', $root);
    if ($nodes) {
      foreach ($nodes as $node) {
        $value = $node->nodeValue ?? '';
        if (trim($value) === '') {
          continue;
        }
        $node->nodeValue = $this->translateText($value);
      }
    }

    $output = '';
    foreach ($root->childNodes as $child) {
      $output .= $dom->saveHTML($child);
    }
    return trim($output);
  }

  private function translateText(string $text): string {
    $text = trim($text);
    if ($text === '') {
      return '';
    }
    $normalized = preg_replace('/\s+/u', ' ', $text) ?? $text;
    if ($normalized === '') {
      return '';
    }
    if (isset($this->cache[$normalized])) {
      return $this->cache[$normalized];
    }
    if (preg_match('/\p{Cyrillic}/u', $normalized)) {
      $this->cache[$normalized] = $normalized;
      return $normalized;
    }

    $manual = [
      'Mobila la comanda' => 'Мебель на заказ',
      'Mobila la comandă' => 'Мебель на заказ',
      'MOBILIER PENTRU CAMERA COPIILOR' => 'МЕБЕЛЬ ДЛЯ ДЕТСКОЙ КОМНАТЫ',
      'MOBILIER DE BIROU' => 'ОФИСНАЯ МЕБЕЛЬ',
      'HOLUL DE INTRARE' => 'ПРИХОЖАЯ',
      'DULAPURI' => 'ШКАФЫ',
      'DEPOZITARE' => 'ХРАНЕНИЕ',
      'DULAPURI, DEPOZITARE' => 'ШКАФЫ, ХРАНЕНИЕ',
      'Altceva' => 'Другое',
      'Calculul prețului' => 'Расчет стоимости',
      'Calculul costului' => 'Расчет стоимости',
      'Showroom / producție' => 'Шоурум / производство',
      'Realizate proiecte' => 'Реализованные проекты',
      'Realizate proiecte video' => 'Реализованные проекты (видео)',
      'Răspunsuri la întrebări frecvente' => 'Ответы на часто задаваемые вопросы',
      'Solicită o consultație gratuită' => 'Получите бесплатную консультацию',
      '3. Cât durează fabricarea mobilierului?' => '3. Сколько длится изготовление мебели?',
    ];
    if (isset($manual[$normalized])) {
      $this->cache[$normalized] = $manual[$normalized];
      return $manual[$normalized];
    }

    $translated = $this->translateViaGoogle($normalized);
    if ($translated === '') {
      $translated = $normalized;
    }
    $this->cache[$normalized] = $translated;
    return $translated;
  }

  private function translateViaGoogle(string $text): string {
    try {
      $response = \Drupal::httpClient()->request('GET', 'https://translate.googleapis.com/translate_a/single', [
        'query' => [
          'client' => 'gtx',
          'sl' => 'ro',
          'tl' => 'ru',
          'dt' => 't',
          'q' => $text,
        ],
        'timeout' => 20,
      ]);
      if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
        return '';
      }
      $decoded = json_decode((string) $response->getBody(), TRUE);
      if (!is_array($decoded) || !isset($decoded[0]) || !is_array($decoded[0])) {
        return '';
      }
      $chunks = [];
      foreach ($decoded[0] as $part) {
        if (is_array($part) && isset($part[0]) && is_string($part[0])) {
          $chunks[] = $part[0];
        }
      }
      return trim(implode('', $chunks));
    }
    catch (\Throwable) {
      return '';
    }
  }

}

(new IndartPhase7TranslateCustomFurnitureRu())->run();

