<?php

declare(strict_types=1);

namespace Drupal\indart_catalog\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\indart_site\Service\MediaRenderBuilder;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Builds the catalog category term page (tabs + product grid).
 */
final class CategoryTermViewModelBuilder {

  /**
   * Constructs a CategoryTermViewModelBuilder object.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly MediaRenderBuilder $mediaRenderBuilder,
    private readonly ProductContentBuilder $productContentBuilder,
    private readonly TranslationInterface $stringTranslation,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Build the category term page payload.
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   The category term.
   * @param string $langcode
   *   Language code.
   *
   * @return array<string, mixed>
   *   Title, description, subcategory tabs, and product cards.
   */
  public function build(TermInterface $term, string $langcode): array {
    $term = $this->translateTerm($term, $langcode);
    $parent = $this->parentTerm($term, $langcode);
    $tabSource = $parent ?? $term;
    $tabs = $this->childTabs($tabSource, $term, $langcode);
    $productTids = $this->productTermIds($term);
    $products = $this->products($productTids, $langcode);
    if ($tabs !== []) {
      $tabs[0]["count"] = count($products);
    }
    $subtitle = $term->hasField("field_card_subtitle") ? trim((string) $term->get("field_card_subtitle")->value) : "";
    $heading = $this->heading($term);
    $introLead = $this->introLead($term);
    $count = count($products);

    return [
      "title" => (string) $term->label(),
      "eyebrow" => $parent
        ? $parent->label() . " / " . $term->label()
        : (string) $this->stringTranslation->translate($langcode === "ru" ? "Коллекция / @name" : "Colecție / @name", [
          "@name" => (string) $term->label(),
        ], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
      "heading" => $heading,
      "lead" => $introLead !== "" ? $introLead : ($subtitle !== "" ? $subtitle : $this->plainDescription($term)),
      "count_label" => $this->countLabel($count, $langcode),
      "description" => $this->description($term),
      "tabs" => $tabs,
      "products" => $products,
      "custom_url" => $langcode === "ru" ? "/ru/mebel-na-zakaz" : "/mobila-la-comanda",
      "empty_html" => (string) $this->configFactory->get("indart_site.settings")->get("category_empty_text"),
      "empty_label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Скоро…" : "În curând…", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
    ];
  }

  /**
   * Child-term tabs for filtering the product grid.
   *
   * @param \Drupal\taxonomy\TermInterface $parent
   *   Term whose children become tabs.
   * @param \Drupal\taxonomy\TermInterface $current
   *   Active term.
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{label: string, url: string, active: bool}>
   *   Tab payloads linking to subcategory URLs.
   */
  private function childTabs(TermInterface $parent, TermInterface $current, string $langcode): array {
    $ids = $this->entityTypeManager->getStorage("taxonomy_term")->getQuery()
      ->condition("vid", "category")
      ->condition("parent", (int) $parent->id())
      ->condition("status", 1)
      ->sort("weight", "ASC")
      ->sort("name", "ASC")
      ->accessCheck(TRUE)
      ->execute();
    if ($ids === []) {
      return [];
    }
    $children = array_filter(
      $this->entityTypeManager->getStorage("taxonomy_term")->loadMultiple($ids),
      static fn ($child): bool => $child instanceof TermInterface,
    );
    usort($children, static function (TermInterface $left, TermInterface $right): int {
      return ($left->getWeight() <=> $right->getWeight()) ?: strcasecmp($left->label(), $right->label());
    });
    $childTabs = [];
    foreach ($children as $child) {
      if (!$child instanceof TermInterface) {
        continue;
      }
      $child = $this->translateTerm($child, $langcode);
      $childTabs[] = [
        "label" => (string) $child->label(),
        "url" => $child->toUrl()->toString(),
        "active" => (int) $child->id() === (int) $current->id(),
        "count" => $this->directProductCount($child),
        "id" => (string) $child->id(),
      ];
    }
    if ($childTabs === []) {
      return [];
    }
    array_unshift($childTabs, [
      "label" => (string) $this->stringTranslation->translate($langcode === "ru" ? "Все" : "Toate", [], [
        "context" => "indart",
        "langcode" => $langcode,
      ]),
      "url" => $parent->toUrl()->toString(),
      "active" => (int) $parent->id() === (int) $current->id(),
      "count" => 0,
      "id" => "all",
    ]);
    return $childTabs;
  }

  /**
   * Count products assigned directly to a term (not descendants).
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   Category term.
   *
   * @return int
   *   Published products pointing at this term.
   */
  private function directProductCount(TermInterface $term): int {
    return (int) $this->entityTypeManager->getStorage("node")->getQuery()
      ->condition("type", "product")
      ->condition("status", 1)
      ->condition("field_category.target_id", (int) $term->id())
      ->accessCheck(TRUE)
      ->count()
      ->execute();
  }

  /**
   * Term IDs used to query products (current term plus descendants).
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   Category term.
   *
   * @return array<int, int>
   *   Unique term IDs.
   */
  private function productTermIds(TermInterface $term): array {
    $ids = [(int) $term->id()];
    $children = $this->entityTypeManager->getStorage("taxonomy_term")->loadTree("category", (int) $term->id(), NULL, FALSE);
    foreach ($children as $child) {
      $ids[] = (int) $child->tid;
    }
    return array_values(array_unique($ids));
  }

  /**
   * Load product cards for the given category term IDs.
   *
   * @param array<int, int> $tids
   *   Category term IDs including descendants.
   * @param string $langcode
   *   Language code.
   *
   * @return array<int, array{url: string, title: string, price: string, image: mixed}>
   *   Product card payloads.
   */
  private function products(array $tids, string $langcode): array {
    if ($tids === []) {
      return [];
    }
    $nids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->condition("type", "product")
      ->condition("status", 1)
      ->condition("field_category.target_id", $tids, "IN")
      ->sort("field_weight", "ASC")
      ->sort("title", "ASC")
      ->accessCheck(TRUE)
      ->execute();
    if ($nids === []) {
      return [];
    }

    $items = [];
    foreach ($this->entityTypeManager->getStorage("node")->loadMultiple($nids) as $node) {
      if (!$node instanceof NodeInterface) {
        continue;
      }
      $node = $this->entityRepository->getTranslationFromContext($node, $langcode);
      $category = $node->hasField("field_category") ? $node->get("field_category")->entity : NULL;
      $kind = "";
      if ($node->hasField("field_kicker") && !$node->get("field_kicker")->isEmpty()) {
        $kind = trim((string) $node->get("field_kicker")->value);
      }
      elseif ($category instanceof TermInterface) {
        $category = $this->translateTerm($category, $langcode);
        $kind = mb_strtolower((string) $category->label());
      }
      $badge = "";
      $badgeLabel = "";
      $badgeNode = $node;
      if ($node->hasField("field_badge") && $node->get("field_badge")->isEmpty() && !$node->isDefaultTranslation()) {
        $badgeNode = $node->getUntranslated();
      }
      if ($badgeNode->hasField("field_badge") && !$badgeNode->get("field_badge")->isEmpty()) {
        $badge = trim((string) $badgeNode->get("field_badge")->value);
        $badgeLabel = $this->badgeLabel($badge, $langcode);
      }
      $catIds = [];
      if ($node->hasField("field_category")) {
        foreach ($node->get("field_category") as $categoryItem) {
          $catIds[] = (string) $categoryItem->target_id;
        }
      }
      $amount = $this->productContentBuilder->minVariantPrice($node);
      $items[] = [
        "url" => $node->toUrl()->toString(),
        "title" => (string) $node->label(),
        "price" => $amount > 0 ? $this->priceLabel($node, $langcode) : (string) $this->stringTranslation->translate($langcode === "ru" ? "Цена по запросу" : "Preț la cerere", [], [
          "context" => "indart",
          "langcode" => $langcode,
        ]),
        "price_amount" => $amount,
        "image" => $this->cardImage($node, $langcode),
        "kind" => $kind,
        "badge" => $badge,
        "badge_label" => $badgeLabel,
        "cat" => implode(" ", $catIds),
        "created" => (int) $node->getUntranslated()->getCreatedTime(),
        "order" => count($items),
      ];
    }
    return $items;
  }

  /**
   * Translated badge label for the product list values.
   */
  private function badgeLabel(string $value, string $langcode): string {
    $labels = [
      "bestseller" => $langcode === "ru" ? "Хит продаж" : "Bestseller",
      "nou" => $langcode === "ru" ? "Новинка" : "Nou",
      "new" => $langcode === "ru" ? "Новинка" : "Nou",
      "sale" => $langcode === "ru" ? "Скидка" : "Reducere",
    ];
    return $labels[$value] ?? $value;
  }

  /**
   * Format the lowest variant price as "de la X lei" / "от X лей".
   *
   * @param \Drupal\node\NodeInterface $node
   *   Product node.
   * @param string $langcode
   *   Language code.
   *
   * @return string
   *   Localized price label, or empty when no variant price exists.
   */
  private function priceLabel(NodeInterface $node, string $langcode): string {
    $amount = $this->productContentBuilder->minVariantPrice($node);
    if ($amount <= 0) {
      return "";
    }
    $formatted = number_format($amount, 0, ".", " ");
    return $langcode === "ru"
      ? "от <b>" . $formatted . " лей</b>"
      : "de la <b>" . $formatted . " lei</b>";
  }

  /**
   * Whether the category page shows at least one published product.
   *
   * Descendants count. An empty parent whose children have products is
   * indexable; an empty subcategory is not.
   */
  public function hasPublishedProducts(TermInterface $term): bool {
    $ids = $this->productTermIds($term);
    if ($ids === []) {
      return FALSE;
    }
    $nids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->condition("type", "product")
      ->condition("status", 1)
      ->condition("field_category.target_id", $ids, "IN")
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
    return $nids !== [];
  }

  /**
   * H1 lines from the display title, with the emphasis phrase wrapped.
   *
   * An empty display title falls back to the term name, with no prefix and
   * no emphasised word.
   *
   * @return list<array{before: string, em: string, after: string}>
   *   One entry per visual line. Empty when the term name should be used.
   */
  private function heading(TermInterface $term): array {
    if (!$term->hasField("field_display_title") || $term->get("field_display_title")->isEmpty()) {
      return [];
    }
    $title = trim((string) $term->get("field_display_title")->value);
    if ($title === "") {
      return [];
    }
    $emphasis = $term->hasField("field_title_emphasis") ? trim((string) $term->get("field_title_emphasis")->value) : "";
    $lines = preg_split("/\r\n|\n|\r/u", $title) ?: [];
    $wrapped = FALSE;
    $heading = [];
    foreach ($lines as $line) {
      $before = $line;
      $em = "";
      $after = "";
      if (!$wrapped && $emphasis !== "" && str_contains($line, $emphasis)) {
        $position = mb_strpos($line, $emphasis);
        $before = mb_substr($line, 0, $position);
        $em = $emphasis;
        $after = mb_substr($line, $position + mb_strlen($emphasis));
        $wrapped = TRUE;
      }
      $heading[] = [
        "before" => $before,
        "em" => $em,
        "after" => $after,
      ];
    }
    return $heading;
  }

  /**
   * Page lead from field_intro, kept apart from the catalog card subtitle.
   */
  private function introLead(TermInterface $term): string {
    if (!$term->hasField("field_intro") || $term->get("field_intro")->isEmpty()) {
      return "";
    }
    return trim(html_entity_decode(strip_tags((string) $term->get("field_intro")->value), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
  }

  /**
   * "13 modele" / "13 моделей", with the prototype's Russian plural.
   */
  private function countLabel(int $count, string $langcode): string {
    if ($langcode === "ru") {
      $n10 = $count % 10;
      $n100 = $count % 100;
      $word = ($n10 === 1 && $n100 !== 11)
        ? "модель"
        : (($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) ? "модели" : "моделей");
      return $count . " " . $word;
    }
    return $count . " " . ($count === 1 ? "model" : "modele");
  }

  /**
   * Responsive card image markup from the product hero or first gallery item.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Product node.
   * @param string $langcode
   *   Language code.
   *
   * @return mixed
   *   Media markup payload, or an empty array.
   */
  private function cardImage(NodeInterface $node, string $langcode): mixed {
    $media = $this->heroMedia($node);
    if (!$media) {
      return [];
    }
    return $this->mediaRenderBuilder->renderMediaMarkup($media, $langcode, "card", [
      "sizes" => "(max-width:680px) 50vw, (max-width:1100px) 33vw, 25vw",
      "loading" => "lazy",
      "alt" => (string) $node->label(),
    ]);
  }

  /**
   * Product cover media: hero/cover field, not gallery swatches.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Product node.
   *
   * @return object|null
   *   Media entity, if any.
   */
  private function heroMedia(NodeInterface $node): ?object {
    foreach (["field_hero_image", "field_interior_gallery"] as $fieldName) {
      if ($node->hasField($fieldName) && !$node->get($fieldName)->isEmpty()) {
        $media = $node->get($fieldName)->entity;
        if ($media) {
          return $media;
        }
      }
    }
    return NULL;
  }

  /**
   * Plain lead used when the card subtitle is empty.
   */
  private function plainDescription(TermInterface $term): string {
    $html = $this->description($term);
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
  }

  /**
   * Category description from the term description, then field_intro.
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   Category term.
   *
   * @return string
   *   Processed HTML, or empty string.
   */
  private function description(TermInterface $term): string {
    if ($term->hasField("description") && !$term->get("description")->isEmpty()) {
      $processed = $term->get("description")->processed ?? "";
      $text = trim(html_entity_decode(strip_tags((string) $processed), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
      if ($text !== "") {
        return (string) $processed;
      }
    }
    if ($term->hasField("field_intro") && !$term->get("field_intro")->isEmpty()) {
      return (string) ($term->get("field_intro")->processed ?? "");
    }
    return "";
  }

  /**
   * Parent category term, translated when available.
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   Category term.
   * @param string $langcode
   *   Language code.
   *
   * @return \Drupal\taxonomy\TermInterface|null
   *   Parent term, or NULL for a root category.
   */
  private function parentTerm(TermInterface $term, string $langcode): ?TermInterface {
    $parents = $this->entityTypeManager->getStorage("taxonomy_term")->loadParents((int) $term->id());
    $parent = $parents ? reset($parents) : NULL;
    return $parent instanceof TermInterface ? $this->translateTerm($parent, $langcode) : NULL;
  }

  /**
   * Return the term in the requested language when a translation exists.
   *
   * @param \Drupal\taxonomy\TermInterface $term
   *   Category term.
   * @param string $langcode
   *   Language code.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   Translated term, or the original term.
   */
  private function translateTerm(TermInterface $term, string $langcode): TermInterface {
    $translated = $this->entityRepository->getTranslationFromContext($term, $langcode);
    return $translated instanceof TermInterface ? $translated : $term;
  }

}
