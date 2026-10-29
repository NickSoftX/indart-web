<?php

declare(strict_types=1);

namespace Drupal\indart_demo\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\pathauto\PathautoGeneratorInterface;
use Drupal\redirect\Entity\Redirect;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Idempotent generate/remove for YAML-driven demo catalog products.
 */
final class DemoContentGenerator {

  private const DATA_FILE = "demo/products.yml";

  private const SUBJECTS_FILE = "demo/media-subjects.yml";

  private const TEMPLATE_TITLE = "Venezia";

  private const SUBJECT_VOCAB = "media_subject";

  /**
   * Real catalog titles that must never be adopted as demo.
   */
  private const PROTECTED_TITLES = [
    "Venezia",
    "Pat Z",
    "Dulap Basic",
  ];

  /**
   * Default image subject per product type.
   */
  private const SUBJECT_BY_TYPE = [
    "bed" => "pat_tapitat",
    "set" => "pat_tapitat",
    "dressing" => "dressing",
    "living" => "living_tv",
    "office" => "birou",
    "commercial" => "comercial",
  ];

  /**
   * Extra subjects allowed on a product type (still not stofa/alt).
   */
  private const SUBJECT_ALIASES = [
    "pat_tapitat" => ["pat_tapitat", "pat"],
    "dressing" => ["dressing", "dulap"],
    "living_tv" => ["living_tv"],
    "birou" => ["birou"],
    "comercial" => ["comercial"],
  ];

  /**
   * Media IDs already assigned in the current generate run, keyed by term id.
   *
   * @var array<int, array<int, true>>
   */
  private array $claimedMedia = [];

  /**
   * Constructs the generator.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly PathautoGeneratorInterface $pathautoGenerator,
    private readonly AliasManagerInterface $aliasManager,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * Create or update demo products from YAML.
   *
   * @return array{created: int, updated: int, skipped: int, pruned: int, log: array<int, string>}
   *   Counters and human-readable log lines.
   */
  public function generate(): array {
    $this->claimedMedia = [];
    $stats = [
      "created" => 0,
      "updated" => 0,
      "skipped" => 0,
      "pruned" => 0,
      "log" => [],
    ];

    $subjectsData = $this->loadSubjectsData();
    $this->ensureSubjectTerms(is_array($subjectsData["subjects"] ?? NULL) ? $subjectsData["subjects"] : []);
    $tagged = $this->tagAllMedia(is_array($subjectsData["media"] ?? NULL) ? $subjectsData["media"] : []);
    $stats["log"][] = "Tagged " . $tagged . " media images with field_media_subject.";
    $inventoryPath = $this->writeMediaInventory();
    $stats["log"][] = "Wrote media inventory: " . $inventoryPath;

    $this->ensureCategoryChild("Mobilier tapițat", "Paturi tapițate", "Мягкие кровати", -10);

    $data = $this->loadData();
    $defaults = is_array($data["defaults"] ?? NULL) ? $data["defaults"] : [];
    $products = is_array($data["products"] ?? NULL) ? $data["products"] : [];
    $keepKeys = [];
    foreach ($products as $row) {
      if (is_array($row) && trim((string) ($row["key"] ?? "")) !== "") {
        $keepKeys[] = trim((string) $row["key"]);
      }
    }
    $stats["pruned"] = $this->pruneOrphans($keepKeys);
    if ($stats["pruned"] > 0) {
      $stats["log"][] = "Pruned " . $stats["pruned"] . " demo products not in YAML.";
    }

    $template = $this->loadTemplate();
    if (!$template instanceof NodeInterface) {
      $stats["log"][] = "Template product " . self::TEMPLATE_TITLE . " is missing.";
      return $stats;
    }

    foreach ($products as $row) {
      if (!is_array($row)) {
        continue;
      }
      $key = trim((string) ($row["key"] ?? ""));
      if ($key === "") {
        $stats["skipped"]++;
        continue;
      }
      $type = trim((string) ($row["type"] ?? "bed"));
      $merged = $this->mergeDefaults(is_array($defaults[$type] ?? NULL) ? $defaults[$type] : [], $row);
      $existing = $this->loadByKey($key) ?? $this->loadByTitle((string) ($merged["title"]["ro"] ?? ""));
      $isNew = !$existing instanceof NodeInterface;
      $node = $isNew ? $this->duplicateTemplate($template) : $existing;
      $this->copySharedReferences($template, $node, !empty($merged["fabrics"]));
      $missing = $this->applyProduct($node, $key, $merged);
      $stats[$isNew ? "created" : "updated"]++;
      $stats["log"][] = ($isNew ? "Created" : "Updated") . " demo:" . $key;
      foreach ($missing as $token) {
        $stats["log"][] = "Rejected media demo:" . $key . " token=" . $token;
      }
    }

    $this->repairRealCatalogProducts($stats["log"]);
    $this->refreshRealProductAliases($stats["log"]);
    return $stats;
  }

  /**
   * Delete every product with field_is_demo = TRUE.
   *
   * @return int
   *   Number of nodes deleted.
   */
  public function remove(): int {
    $storage = $this->entityTypeManager->getStorage("node");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("field_is_demo", 1)
      ->execute();
    if ($ids === []) {
      return 0;
    }
    $nodes = $storage->loadMultiple($ids);
    $storage->delete($nodes);
    return count($nodes);
  }

  /**
   * Load and parse the YAML data file.
   *
   * @return array<string, mixed>
   *   Decoded YAML.
   */
  private function loadData(): array {
    $path = dirname(__DIR__, 2) . "/" . self::DATA_FILE;
    if (!is_file($path)) {
      return [];
    }
    $parsed = Yaml::parseFile($path);
    return is_array($parsed) ? $parsed : [];
  }

  /**
   * Load media subject map.
   *
   * @return array<string, mixed>
   *   Decoded YAML.
   */
  private function loadSubjectsData(): array {
    $path = dirname(__DIR__, 2) . "/" . self::SUBJECTS_FILE;
    if (!is_file($path)) {
      return [];
    }
    $parsed = Yaml::parseFile($path);
    return is_array($parsed) ? $parsed : [];
  }

  /**
   * Ensure media_subject terms exist (RO + RU).
   *
   * @param array<string, mixed> $subjects
   *   Machine name to labels.
   */
  private function ensureSubjectTerms(array $subjects): void {
    $storage = $this->entityTypeManager->getStorage("taxonomy_term");
    foreach ($subjects as $machine => $labels) {
      $machine = (string) $machine;
      $nameRo = is_array($labels) ? (string) ($labels["ro"] ?? $machine) : (string) $labels;
      $nameRu = is_array($labels) ? (string) ($labels["ru"] ?? $nameRo) : $nameRo;
      $existing = $storage->loadByProperties([
        "vid" => self::SUBJECT_VOCAB,
        "name" => $nameRo,
      ]);
      $term = $existing ? reset($existing) : NULL;
      if (!$term instanceof TermInterface) {
        $term = $storage->create([
          "vid" => self::SUBJECT_VOCAB,
          "name" => $nameRo,
          "langcode" => "ro",
        ]);
        $term->save();
      }
      if (!$term->hasTranslation("ru")) {
        $term->addTranslation("ru", ["name" => $nameRu])->save();
      }
    }
  }

  /**
   * Tag every image media entity from the visual map + URI inheritance.
   *
   * @param array<int|string, string> $map
   *   Canonical mid → subject machine name.
   *
   * @return int
   *   Number of media saved.
   */
  private function tagAllMedia(array $map): int {
    $termByMachine = $this->subjectTermsByMachine();
    $storage = $this->entityTypeManager->getStorage("media");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("bundle", "image")
      ->execute();
    $medias = $storage->loadMultiple($ids);
    $uriSubject = [];
    foreach ($map as $mid => $subject) {
      $media = $medias[(int) $mid] ?? NULL;
      if (!$media instanceof MediaInterface) {
        continue;
      }
      $uri = $this->mediaUri($media);
      if ($uri !== "") {
        $uriSubject[$uri] = (string) $subject;
      }
    }

    $saved = 0;
    foreach ($medias as $media) {
      if (!$media instanceof MediaInterface || !$media->hasField("field_media_subject")) {
        continue;
      }
      $uri = $this->mediaUri($media);
      $filename = $this->mediaFilename($media);
      $subject = $uriSubject[$uri] ?? $this->heuristicSubject($filename, $uri);
      $term = $termByMachine[$subject] ?? $termByMachine["alt"] ?? NULL;
      if (!$term instanceof TermInterface) {
        continue;
      }
      $current = (int) ($media->get("field_media_subject")->target_id ?? 0);
      if ($current === (int) $term->id()) {
        continue;
      }
      $media->set("field_media_subject", ["target_id" => (int) $term->id()]);
      $media->save();
      $saved++;
    }
    return $saved;
  }

  /**
   * Filename/URI fallback when the visual map has no URI match.
   */
  private function heuristicSubject(string $filename, string $uri): string {
    $haystack = strtolower($filename . " " . $uri);
    if (str_contains($haystack, "11062b_") || str_contains($haystack, "8bb438_")) {
      return "alt";
    }
    if (str_contains($haystack, "placeholder") || str_contains($haystack, "hero-poster")) {
      return "alt";
    }
    if (str_contains($uri, "custom-furniture")) {
      return "bucatarie";
    }
    return "alt";
  }

  /**
   * Write docs/qa/media-inventory.md (fid, file, subject, resolution).
   */
  private function writeMediaInventory(): string {
    $storage = $this->entityTypeManager->getStorage("media");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("bundle", "image")
      ->sort("mid")
      ->execute();
    $lines = [
      "# Media inventory",
      "",
      "Tagged by looking at the files (duplicates inherit the same URI tag). Generated by `drush indart:demo-generate`.",
      "",
      "| mid | fid | fișier | subject | rezoluție |",
      "| ---: | ---: | --- | --- | --- |",
    ];
    foreach ($storage->loadMultiple($ids) as $media) {
      if (!$media instanceof MediaInterface) {
        continue;
      }
      $fid = (int) ($media->get("field_media_image")->target_id ?? 0);
      $file = $this->mediaFile($media);
      $filename = $file instanceof FileInterface ? $file->getFilename() : "";
      $subject = $this->mediaSubjectMachine($media);
      $resolution = "—";
      if ($file instanceof FileInterface) {
        $realpath = $this->fileSystem->realpath($file->getFileUri());
        if (is_string($realpath) && is_file($realpath)) {
          $size = @getimagesize($realpath);
          if (is_array($size)) {
            $resolution = $size[0] . "×" . $size[1];
          }
        }
      }
      $lines[] = "| " . $media->id() . " | " . $fid . " | `" . str_replace("|", "\\|", $filename) . "` | " . $subject . " | " . $resolution . " |";
    }
    $path = dirname(DRUPAL_ROOT) . "/docs/qa/media-inventory.md";
    $dir = dirname($path);
    if (!is_dir($dir)) {
      mkdir($dir, 0775, TRUE);
    }
    file_put_contents($path, implode("\n", $lines) . "\n");
    return $path;
  }

  /**
   * Delete demo products whose key is not in the YAML list.
   *
   * @param array<int, string> $keepKeys
   *   Keys to keep.
   *
   * @return int
   *   Deleted count.
   */
  private function pruneOrphans(array $keepKeys): int {
    $storage = $this->entityTypeManager->getStorage("node");
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("field_is_demo", 1)
      ->execute();
    if ($ids === []) {
      return 0;
    }
    $delete = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      if (!$node instanceof NodeInterface) {
        continue;
      }
      $key = trim((string) ($node->get("field_demo_key")->value ?? ""));
      if ($key === "" || !in_array($key, $keepKeys, TRUE)) {
        $delete[] = $node;
      }
    }
    if ($delete === []) {
      return 0;
    }
    $storage->delete($delete);
    return count($delete);
  }

  /**
   * Create a child category term if missing, then refresh aliases.
   */
  private function ensureCategoryChild(string $parentName, string $nameRo, string $nameRu, int $weight): void {
    $storage = $this->entityTypeManager->getStorage("taxonomy_term");
    $parents = $storage->loadByProperties(["vid" => "category", "name" => $parentName]);
    $parent = $parents ? reset($parents) : NULL;
    if (!$parent instanceof TermInterface) {
      return;
    }
    $existing = $storage->loadByProperties([
      "vid" => "category",
      "name" => $nameRo,
      "parent" => $parent->id(),
    ]);
    $term = $existing ? reset($existing) : NULL;
    if (!$term instanceof TermInterface) {
      $term = $storage->create([
        "vid" => "category",
        "name" => $nameRo,
        "parent" => [$parent->id()],
        "weight" => $weight,
        "langcode" => "ro",
        "status" => 1,
      ]);
      $term->save();
    }
    else {
      $term->set("weight", $weight);
      $term->save();
    }
    if (!$term->hasTranslation("ru")) {
      $term->addTranslation("ru", ["name" => $nameRu, "status" => 1])->save();
    }
    else {
      $ru = $term->getTranslation("ru");
      $ru->setName($nameRu);
      $ru->save();
    }
    $this->pathautoGenerator->updateEntityAlias($term, "update");
    if ($term->hasTranslation("ru")) {
      $this->pathautoGenerator->updateEntityAlias($term->getTranslation("ru"), "update");
    }
  }

  /**
   * Move Venezia, fix Dulap Basic / Pat Z gallery fabrics, then save.
   *
   * @param array<int, string> $log
   *   Log lines (by ref).
   */
  private function repairRealCatalogProducts(array &$log): void {
    $venezia = $this->loadRealByTitle("Venezia");
    $beds = $this->entityTypeManager->getStorage("taxonomy_term")->loadByProperties([
      "vid" => "category",
      "name" => "Paturi tapițate",
    ]);
    $bedsTerm = $beds ? reset($beds) : NULL;
    if ($venezia instanceof NodeInterface && $bedsTerm instanceof TermInterface && $venezia->hasField("field_category")) {
      $current = (int) ($venezia->get("field_category")->target_id ?? 0);
      if ($current !== (int) $bedsTerm->id()) {
        $old = $this->currentAliases($venezia);
        $venezia->set("field_category", ["target_id" => (int) $bedsTerm->id()]);
        $venezia->save();
        $this->pathautoGenerator->updateEntityAlias($venezia, "update");
        if ($venezia->hasTranslation("ru")) {
          $this->pathautoGenerator->updateEntityAlias($venezia->getTranslation("ru"), "update");
        }
        $this->aliasManager->cacheClear();
        $this->ensureRedirects($venezia, $old);
        $this->ensureParentPathRedirects($venezia, $bedsTerm);
        $log[] = "Moved Venezia to Paturi tapițate.";
      }
    }

    $dulap = $this->loadRealByTitle("Dulap Basic");
    if ($dulap instanceof NodeInterface) {
      $this->stripStofaFromGallery($dulap, TRUE);
      $log[] = "Repaired Dulap Basic hero/gallery fabrics.";
    }
    $patZ = $this->loadRealByTitle("Pat Z");
    if ($patZ instanceof NodeInterface) {
      $this->stripStofaFromGallery($patZ, FALSE);
      $log[] = "Moved Pat Z gallery fabrics to materials.";
    }
  }

  /**
   * Load a non-demo product by Romanian title.
   */
  private function loadRealByTitle(string $title): ?NodeInterface {
    $ids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("title", $title)
      ->range(0, 5)
      ->execute();
    foreach ($this->entityTypeManager->getStorage("node")->loadMultiple($ids) as $node) {
      if (!$node instanceof NodeInterface) {
        continue;
      }
      if ($node->hasField("field_is_demo") && (int) $node->get("field_is_demo")->value === 1) {
        continue;
      }
      return $node;
    }
    return NULL;
  }

  /**
   * Remove stofă media from gallery; optionally replace a fabric hero.
   */
  private function stripStofaFromGallery(NodeInterface $node, bool $fixHero): void {
    $kept = [];
    $wardrobe = NULL;
    if ($node->hasField("field_gallery")) {
      foreach ($node->get("field_gallery")->referencedEntities() as $media) {
        if (!$media instanceof MediaInterface) {
          continue;
        }
        $subject = $this->mediaSubjectMachine($media);
        if ($subject === "stofa") {
          continue;
        }
        $kept[] = ["target_id" => (int) $media->id()];
        if (!$wardrobe instanceof MediaInterface && in_array($subject, ["dulap", "dressing"], TRUE)) {
          $wardrobe = $media;
        }
      }
      $node->set("field_gallery", $kept);
    }
    if ($fixHero && $node->hasField("field_hero_image")) {
      $hero = $node->get("field_hero_image")->entity;
      $heroSubject = $hero instanceof MediaInterface ? $this->mediaSubjectMachine($hero) : "";
      if ($heroSubject === "stofa" && $wardrobe instanceof MediaInterface) {
        $node->set("field_hero_image", ["target_id" => (int) $wardrobe->id()]);
      }
    }
    $node->save();
  }

  /**
   * Refresh pathauto + 301 for the three real catalog products.
   *
   * @param array<int, string> $log
   *   Log lines (by ref).
   */
  private function refreshRealProductAliases(array &$log): void {
    foreach (self::PROTECTED_TITLES as $title) {
      $ids = $this->entityTypeManager->getStorage("node")->getQuery()
        ->accessCheck(FALSE)
        ->condition("type", "product")
        ->condition("title", $title)
        ->range(0, 1)
        ->execute();
      $node = $ids ? $this->entityTypeManager->getStorage("node")->load((int) reset($ids)) : NULL;
      if (!$node instanceof NodeInterface) {
        continue;
      }
      if ($node->hasField("field_is_demo") && (int) $node->get("field_is_demo")->value === 1) {
        continue;
      }
      $old = $this->currentAliases($node);
      $this->pathautoGenerator->updateEntityAlias($node, "update");
      if ($node->hasTranslation("ru")) {
        $this->pathautoGenerator->updateEntityAlias($node->getTranslation("ru"), "update");
      }
      $this->aliasManager->cacheClear();
      $this->ensureRedirects($node, $old);
      $term = $node->hasField("field_category") ? $node->get("field_category")->entity : NULL;
      if ($term instanceof TermInterface) {
        $this->ensureParentPathRedirects($node, $term);
      }
      $log[] = "Refreshed aliases for real product " . $title . ".";
    }
  }

  /**
   * Load the Venezia template node.
   */
  private function loadTemplate(): ?NodeInterface {
    $ids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("title", self::TEMPLATE_TITLE)
      ->condition("field_is_demo", 1, "<>")
      ->range(0, 1)
      ->execute();
    if ($ids === []) {
      $ids = $this->entityTypeManager->getStorage("node")->getQuery()
        ->accessCheck(FALSE)
        ->condition("type", "product")
        ->condition("title", self::TEMPLATE_TITLE)
        ->range(0, 1)
        ->execute();
    }
    $node = $ids ? $this->entityTypeManager->getStorage("node")->load((int) reset($ids)) : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Find a demo product by YAML key.
   */
  private function loadByKey(string $key): ?NodeInterface {
    $ids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("field_demo_key", $key)
      ->range(0, 1)
      ->execute();
    $node = $ids ? $this->entityTypeManager->getStorage("node")->load((int) reset($ids)) : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Find a product by Romanian title (adopt existing skeletons).
   */
  private function loadByTitle(string $title): ?NodeInterface {
    $title = trim($title);
    if ($title === "" || in_array($title, self::PROTECTED_TITLES, TRUE)) {
      return NULL;
    }
    $ids = $this->entityTypeManager->getStorage("node")->getQuery()
      ->accessCheck(FALSE)
      ->condition("type", "product")
      ->condition("title", $title)
      ->range(0, 1)
      ->execute();
    $node = $ids ? $this->entityTypeManager->getStorage("node")->load((int) reset($ids)) : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Deep-clone the template node, including paragraph translations.
   */
  private function duplicateTemplate(NodeInterface $template): NodeInterface {
    $clone = $template->createDuplicate();
    $clone->setPublished(TRUE);
    $clone->set("field_is_demo", TRUE);
    foreach (["field_specs", "field_variants"] as $fieldName) {
      if ($clone->hasField($fieldName)) {
        $clone->set($fieldName, []);
      }
    }
    if ($template->hasField("field_components") && $clone->hasField("field_components")) {
      $clone->set("field_components", $this->cloneParagraphItems($template, "field_components"));
    }
    if ($clone->hasField("field_video")) {
      $clone->set("field_video", []);
    }
    return $clone;
  }

  /**
   * Copy projects from Venezia; fabrics only for upholstered products.
   */
  private function copySharedReferences(NodeInterface $template, NodeInterface $node, bool $fabrics): void {
    if ($template->hasField("field_projects") && $node->hasField("field_projects")) {
      $node->set("field_projects", $template->get("field_projects")->getValue());
    }
    if ($node->hasField("field_fabric_collections")) {
      if ($fabrics && $template->hasField("field_fabric_collections")) {
        $node->set("field_fabric_collections", $template->get("field_fabric_collections")->getValue());
      }
      else {
        $node->set("field_fabric_collections", []);
      }
    }
    if ($template->hasField("field_components") && $node->hasField("field_components") && $node->get("field_components")->isEmpty()) {
      $node->set("field_components", $this->cloneParagraphItems($template, "field_components"));
    }
  }

  /**
   * Deep clone entity-reference-revision items on a node field.
   *
   * @return array<int, array{target_id: int, target_revision_id: int}>
   *   New paragraph references.
   */
  private function cloneParagraphItems(NodeInterface $source, string $fieldName): array {
    $items = [];
    foreach ($source->get($fieldName)->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof ParagraphInterface) {
        continue;
      }
      $clone = $this->cloneParagraphTree($paragraph);
      $items[] = [
        "target_id" => (int) $clone->id(),
        "target_revision_id" => (int) $clone->getRevisionId(),
      ];
    }
    return $items;
  }

  /**
   * Clone a paragraph and nested paragraphs, copying RU translations.
   */
  private function cloneParagraphTree(ParagraphInterface $paragraph): ParagraphInterface {
    $clone = $paragraph->createDuplicate();
    foreach ($paragraph->getFieldDefinitions() as $fieldName => $definition) {
      if ($definition->getType() !== "entity_reference_revisions") {
        continue;
      }
      if (($definition->getSettings()["target_type"] ?? "") !== "paragraph") {
        continue;
      }
      $references = [];
      foreach ($paragraph->get($fieldName)->referencedEntities() as $child) {
        if (!$child instanceof ParagraphInterface) {
          continue;
        }
        $childClone = $this->cloneParagraphTree($child);
        $references[] = [
          "target_id" => (int) $childClone->id(),
          "target_revision_id" => (int) $childClone->getRevisionId(),
        ];
      }
      $clone->set($fieldName, $references);
    }
    $clone->save();
    foreach ($paragraph->getTranslationLanguages(FALSE) as $language) {
      $langcode = $language->getId();
      if ($langcode === $paragraph->language()->getId() || !$paragraph->hasTranslation($langcode)) {
        continue;
      }
      $sourceTranslation = $paragraph->getTranslation($langcode);
      $target = $clone->hasTranslation($langcode) ? $clone->getTranslation($langcode) : $clone->addTranslation($langcode, []);
      foreach ($clone->getFieldDefinitions() as $fieldName => $definition) {
        if (!$definition->isTranslatable() || in_array($fieldName, ["type", "langcode", "status"], TRUE)) {
          continue;
        }
        $target->set($fieldName, $sourceTranslation->get($fieldName)->getValue());
      }
      $target->save();
    }
    return $clone;
  }

  /**
   * Overlay YAML values onto the (cloned or existing) product.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Product node.
   * @param string $key
   *   Stable YAML key stored in field_demo_key.
   * @param array<string, mixed> $row
   *   Merged product row.
   *
   * @return array<int, string>
   *   Unresolved / rejected image tokens.
   */
  private function applyProduct(NodeInterface $node, string $key, array $row): array {
    $titleRo = trim((string) ($row["title"]["ro"] ?? ""));
    $titleRu = trim((string) ($row["title"]["ru"] ?? $titleRo));
    $oldAliases = $this->currentAliases($node);
    $expectedSubject = (string) ($row["subject"] ?? self::SUBJECT_BY_TYPE[(string) ($row["type"] ?? "")] ?? "pat_tapitat");

    $node->setTitle($titleRo);
    $node->setPublished(TRUE);
    $node->set("langcode", "ro");
    if ($node->hasField("field_is_demo")) {
      $node->set("field_is_demo", TRUE);
    }
    if ($node->hasField("field_demo_key")) {
      $node->set("field_demo_key", $key);
    }
    if ($node->hasField("field_weight")) {
      $node->set("field_weight", (int) ($row["weight"] ?? 0));
    }
    if ($node->hasField("field_kicker")) {
      $node->set("field_kicker", (string) ($row["kicker"]["ro"] ?? ""));
    }
    $leadRo = (string) ($row["lead"]["ro"] ?? "");
    if ($node->hasField("field_lead")) {
      $node->set("field_lead", ["value" => $leadRo, "format" => "basic_html"]);
    }
    if ($node->hasField("field_intro")) {
      $node->set("field_intro", ["value" => $leadRo, "format" => "basic_html"]);
    }
    if ($node->hasField("field_price_note")) {
      $node->set("field_price_note", !empty($row["price_note"]["ro"]) ? $this->plainNote((string) $row["price_note"]["ro"]) : "");
    }

    $term = $this->resolveCategory((string) ($row["subcategory"] ?? ""), (string) ($row["category"] ?? ""));
    $tid = $term instanceof TermInterface ? (int) $term->id() : 0;
    if ($term instanceof TermInterface && $node->hasField("field_category")) {
      $node->set("field_category", ["target_id" => $tid]);
    }

    $rejected = [];
    $local = [];
    $hero = $this->claimMedia((string) ($row["hero"] ?? ""), $expectedSubject, $tid, $rejected, $local);
    if ($hero instanceof MediaInterface && $node->hasField("field_hero_image")) {
      $node->set("field_hero_image", ["target_id" => (int) $hero->id()]);
      $this->ensureMediaAlt($hero, $titleRo, $titleRu);
    }
    elseif ($node->hasField("field_hero_image")) {
      $node->set("field_hero_image", []);
    }

    $gallery = $this->claimMediaList($row["gallery"] ?? [], $expectedSubject, $tid, $rejected, $titleRo, $titleRu, $local);
    if ($node->hasField("field_gallery")) {
      $node->set("field_gallery", $gallery);
    }
    $interior = $this->claimMediaList($row["interior"] ?? [], $expectedSubject, $tid, $rejected, $titleRo, $titleRu, $local);
    if ($node->hasField("field_interior_gallery")) {
      $node->set("field_interior_gallery", $interior);
    }
    if ($node->hasField("field_video") && empty($row["video"])) {
      $node->set("field_video", []);
    }

    $this->replaceSpecs($node, is_array($row["specs"] ?? NULL) ? $row["specs"] : []);
    $this->replaceVariants($node, is_array($row["variants"] ?? NULL) ? $row["variants"] : [], $hero);
    $node->save();

    $ru = $node->hasTranslation("ru") ? $node->getTranslation("ru") : $node->addTranslation("ru", []);
    $ru->setTitle($titleRu);
    $ru->set("status", 1);
    if ($ru->hasField("field_kicker")) {
      $ru->set("field_kicker", (string) ($row["kicker"]["ru"] ?? ""));
    }
    $leadRu = (string) ($row["lead"]["ru"] ?? $leadRo);
    if ($ru->hasField("field_lead")) {
      $ru->set("field_lead", ["value" => $leadRu, "format" => "basic_html"]);
    }
    if ($ru->hasField("field_intro")) {
      $ru->set("field_intro", ["value" => $leadRu, "format" => "basic_html"]);
    }
    if ($ru->hasField("field_price_note")) {
      $ru->set("field_price_note", !empty($row["price_note"]["ru"]) ? $this->plainNote((string) $row["price_note"]["ru"]) : "");
    }
    $ru->save();

    $this->pathautoGenerator->updateEntityAlias($node, "update");
    if ($node->hasTranslation("ru")) {
      $this->pathautoGenerator->updateEntityAlias($node->getTranslation("ru"), "update");
    }
    $this->aliasManager->cacheClear();
    $this->ensureRedirects($node, $oldAliases);
    if ($term instanceof TermInterface) {
      $this->ensureParentPathRedirects($node, $term);
    }
    foreach ($this->missingMediaTokens($row) as $token) {
      if (!in_array($token, $rejected, TRUE)) {
        $rejected[] = $token;
      }
    }
    return $rejected;
  }

  /**
   * Claim a list of media tokens for a product.
   *
   * @param mixed $tokens
   *   YAML tokens.
   * @param array<int, string> $rejected
   *   Rejected tokens (by ref).
   *
   * @return array<int, array{target_id: int}>
   *   Media references.
   */
  private function claimMediaList(mixed $tokens, string $expectedSubject, int $tid, array &$rejected, string $altRo, string $altRu, array &$local): array {
    if (!is_array($tokens)) {
      return [];
    }
    $items = [];
    foreach ($tokens as $token) {
      $media = $this->claimMedia((string) $token, $expectedSubject, $tid, $rejected, $local);
      if (!$media instanceof MediaInterface) {
        continue;
      }
      $this->ensureMediaAlt($media, $altRo, $altRu);
      $items[] = ["target_id" => (int) $media->id()];
    }
    return $items;
  }

  /**
   * Resolve media, validate subject, and mark it used in this category.
   *
   * Same product may reuse a mid on hero + gallery. Neighbours may not.
   *
   * @param array<int, string> $rejected
   *   Rejected tokens (by ref).
   * @param array<int, true> $local
   *   Mids already used on this product (by ref).
   */
  private function claimMedia(string $token, string $expectedSubject, int $tid, array &$rejected, array &$local): ?MediaInterface {
    $token = trim($token);
    if ($token === "") {
      return NULL;
    }
    $media = $this->findMedia($token);
    if (!$media instanceof MediaInterface) {
      $rejected[] = $token;
      return NULL;
    }
    if (!$this->mediaAllowed($media, $expectedSubject)) {
      $rejected[] = $token . "(" . $this->mediaSubjectMachine($media) . ")";
      return NULL;
    }
    $mid = (int) $media->id();
    if (isset($local[$mid])) {
      return $media;
    }
    if ($tid > 0 && isset($this->claimedMedia[$tid][$mid])) {
      $rejected[] = $token . "(reuse)";
      return NULL;
    }
    $local[$mid] = TRUE;
    if ($tid > 0) {
      $this->claimedMedia[$tid][$mid] = TRUE;
    }
    return $media;
  }

  /**
   * Whether media may be used as hero/gallery for this product type.
   */
  private function mediaAllowed(MediaInterface $media, string $expectedSubject): bool {
    $filename = strtolower($this->mediaFilename($media));
    if (str_contains($filename, "11062b_") || str_contains($filename, "8bb438_")) {
      return FALSE;
    }
    $subject = $this->mediaSubjectMachine($media);
    if (in_array($subject, ["stofa", "alt", "bucatarie"], TRUE)) {
      return FALSE;
    }
    $allowed = self::SUBJECT_ALIASES[$expectedSubject] ?? [$expectedSubject];
    return in_array($subject, $allowed, TRUE);
  }

  /**
   * Tokens from the row that did not resolve to media.
   *
   * @param array<string, mixed> $row
   *   Product row.
   *
   * @return array<int, string>
   *   Missing tokens.
   */
  private function missingMediaTokens(array $row): array {
    $tokens = [];
    if (!empty($row["hero"])) {
      $tokens[] = (string) $row["hero"];
    }
    foreach (["gallery", "interior"] as $key) {
      if (!is_array($row[$key] ?? NULL)) {
        continue;
      }
      foreach ($row[$key] as $token) {
        $tokens[] = (string) $token;
      }
    }
    $missing = [];
    foreach (array_unique($tokens) as $token) {
      if ($token !== "" && !$this->findMedia($token) instanceof MediaInterface) {
        $missing[] = $token;
      }
    }
    return $missing;
  }

  /**
   * Replace spec paragraphs with YAML rows.
   *
   * @param array<int, mixed> $rows
   *   Spec definitions.
   */
  private function replaceSpecs(NodeInterface $node, array $rows): void {
    if (!$node->hasField("field_specs")) {
      return;
    }
    $this->deleteReferencedParagraphs($node, "field_specs");
    $items = [];
    foreach ($rows as $row) {
      if (!is_array($row)) {
        continue;
      }
      $paragraph = $this->entityTypeManager->getStorage("paragraph")->create([
        "type" => "spec_row",
        "langcode" => "ro",
        "field_label" => (string) ($row["label"]["ro"] ?? ""),
        "field_value" => $this->formatSpecValue((string) ($row["value"]["ro"] ?? "")),
      ]);
      $paragraph->save();
      $ru = $paragraph->addTranslation("ru", [
        "field_label" => (string) ($row["label"]["ru"] ?? $row["label"]["ro"] ?? ""),
        "field_value" => $this->formatSpecValue((string) ($row["value"]["ru"] ?? $row["value"]["ro"] ?? "")),
      ]);
      $ru->save();
      $items[] = [
        "target_id" => (int) $paragraph->id(),
        "target_revision_id" => (int) $paragraph->getRevisionId(),
      ];
    }
    $node->set("field_specs", $items);
  }

  /**
   * Normalize multi-value spec strings: "1000 / 1600 mm", not "1000 , 1600".
   */
  private function formatSpecValue(string $value): string {
    $value = preg_replace("/(\d)\s*,\s*(\d)/", "$1 / $2", $value) ?? $value;
    $value = preg_replace("/\s+\/\s+/", " / ", $value) ?? $value;
    return trim($value);
  }

  /**
   * Replace variant paragraphs with YAML rows.
   *
   * @param array<int, mixed> $rows
   *   Variant definitions.
   */
  private function replaceVariants(NodeInterface $node, array $rows, ?MediaInterface $fallbackImage): void {
    if (!$node->hasField("field_variants")) {
      return;
    }
    $this->deleteReferencedParagraphs($node, "field_variants");
    $items = [];
    foreach ($rows as $row) {
      if (!is_array($row)) {
        continue;
      }
      $image = $this->findMedia((string) ($row["image"] ?? "")) ?? $fallbackImage;
      $values = [
        "type" => "product_variant",
        "langcode" => "ro",
        "field_name" => (string) ($row["name"]["ro"] ?? ""),
        "field_dimensions" => (string) ($row["dimensions"] ?? ""),
        "field_price" => (string) ($row["price"] ?? ""),
      ];
      $paragraph = $this->entityTypeManager->getStorage("paragraph")->create($values);
      if ($image instanceof MediaInterface && $paragraph->hasField("field_image")) {
        $paragraph->set("field_image", ["target_id" => (int) $image->id()]);
      }
      $paragraph->save();
      $ru = $paragraph->addTranslation("ru", [
        "field_name" => (string) ($row["name"]["ru"] ?? $row["name"]["ro"] ?? ""),
        "field_dimensions" => (string) ($row["dimensions"] ?? ""),
        "field_price" => (string) ($row["price"] ?? ""),
      ]);
      $ru->save();
      $items[] = [
        "target_id" => (int) $paragraph->id(),
        "target_revision_id" => (int) $paragraph->getRevisionId(),
      ];
    }
    $node->set("field_variants", $items);
  }

  /**
   * Resolve category term by subcategory name, then parent name.
   */
  private function resolveCategory(string $subcategory, string $category): ?TermInterface {
    foreach ([$subcategory, $category] as $name) {
      $name = trim($name);
      if ($name === "") {
        continue;
      }
      $terms = $this->entityTypeManager->getStorage("taxonomy_term")->loadByProperties([
        "vid" => "category",
        "name" => $name,
      ]);
      $term = $terms ? reset($terms) : NULL;
      if ($term instanceof TermInterface) {
        return $term;
      }
    }
    return NULL;
  }

  /**
   * Find image media by ID or filename/name fragment.
   */
  private function findMedia(string $token): ?MediaInterface {
    $token = trim($token);
    if ($token === "") {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage("media");
    if (ctype_digit($token)) {
      $media = $storage->load((int) $token);
      return $media instanceof MediaInterface && $media->bundle() === "image" ? $media : NULL;
    }
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition("bundle", "image")
      ->condition("name", $token, "CONTAINS")
      ->range(0, 1)
      ->execute();
    if ($ids) {
      $media = $storage->load((int) reset($ids));
      return $media instanceof MediaInterface ? $media : NULL;
    }
    $fileIds = $this->entityTypeManager->getStorage("file")->getQuery()
      ->accessCheck(FALSE)
      ->condition("filename", $token, "CONTAINS")
      ->range(0, 3)
      ->execute();
    if ($fileIds === []) {
      return NULL;
    }
    $files = $this->entityTypeManager->getStorage("file")->loadMultiple($fileIds);
    foreach ($files as $file) {
      if (!$file instanceof FileInterface) {
        continue;
      }
      $mediaIds = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition("bundle", "image")
        ->condition("field_media_image.target_id", (int) $file->id())
        ->range(0, 1)
        ->execute();
      if ($mediaIds) {
        $media = $storage->load((int) reset($mediaIds));
        if ($media instanceof MediaInterface) {
          return $media;
        }
      }
    }
    return NULL;
  }

  /**
   * Strip HTML from a price-note string (field is string_long).
   */
  private function plainNote(string $html): string {
    $text = str_replace(["<br>", "<br/>", "<br />", "</p>"], "\n", $html);
    $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
    return preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
  }

  /**
   * Always set RO/RU alt from the product title (never from source media).
   */
  private function ensureMediaAlt(MediaInterface $media, string $altRo, string $altRu): void {
    if (!$media->hasField("field_media_image") || $altRo === "") {
      return;
    }
    $targetId = $media->get("field_media_image")->target_id;
    $media->set("field_media_image", [
      "target_id" => $targetId,
      "alt" => $altRo,
      "title" => $altRo,
    ]);
    $media->save();
    if ($altRu === "") {
      return;
    }
    $ru = $media->hasTranslation("ru") ? $media->getTranslation("ru") : $media->addTranslation("ru", []);
    $ru->set("field_media_image", [
      "target_id" => $targetId,
      "alt" => $altRu,
      "title" => $altRu,
    ]);
    $ru->save();
  }

  /**
   * Delete previously referenced paragraphs so regenerate does not leak entities.
   */
  private function deleteReferencedParagraphs(NodeInterface $node, string $fieldName): void {
    if ($node->isNew() || !$node->hasField($fieldName)) {
      return;
    }
    $paragraphs = $node->get($fieldName)->referencedEntities();
    if ($paragraphs === []) {
      return;
    }
    $this->entityTypeManager->getStorage("paragraph")->delete($paragraphs);
  }

  /**
   * Merge type defaults under a product row (row wins).
   *
   * @param array<string, mixed> $defaults
   *   Type defaults.
   * @param array<string, mixed> $row
   *   Product row.
   *
   * @return array<string, mixed>
   *   Merged row.
   */
  private function mergeDefaults(array $defaults, array $row): array {
    foreach (["kicker", "price_note", "lead", "fabrics", "subject"] as $key) {
      if (!array_key_exists($key, $row) && array_key_exists($key, $defaults)) {
        $row[$key] = $defaults[$key];
      }
    }
    return $row;
  }

  /**
   * Current aliases keyed by langcode.
   *
   * @return array<string, string>
   *   Langcode to alias.
   */
  private function currentAliases(NodeInterface $node): array {
    if ($node->isNew() || !$node->id()) {
      return [];
    }
    $aliases = [];
    foreach (["ro", "ru"] as $langcode) {
      $path = "/node/" . $node->id();
      $alias = $this->aliasManager->getAliasByPath($path, $langcode);
      if (is_string($alias) && $alias !== $path) {
        $aliases[$langcode] = $alias;
      }
    }
    return $aliases;
  }

  /**
   * 301 from previous aliases after pathauto rewrite.
   *
   * @param array<string, string> $oldAliases
   *   Previous aliases.
   */
  private function ensureRedirects(NodeInterface $node, array $oldAliases): void {
    if (!$this->entityTypeManager->hasDefinition("redirect")) {
      return;
    }
    foreach ($oldAliases as $langcode => $oldAlias) {
      $newAlias = $this->aliasManager->getAliasByPath("/node/" . $node->id(), $langcode);
      $source = ltrim((string) $oldAlias, "/");
      $target = (string) $newAlias;
      if ($source === "" || $target === "" || "/" . $source === $target) {
        continue;
      }
      $storage = $this->entityTypeManager->getStorage("redirect");
      $existing = $storage->loadByProperties([
        "redirect_source.path" => $source,
        "language" => $langcode,
      ]);
      if ($existing) {
        continue;
      }
      $redirect = Redirect::create();
      $redirect->setSource($source);
      $redirect->setRedirect($target, []);
      $redirect->setStatusCode(301);
      $language = $this->languageManager->getLanguage($langcode);
      if ($language) {
        $redirect->setLanguage($language);
      }
      $redirect->save();
    }
  }

  /**
   * 301 from /catalog/[parent]/[product] when the product sits on a child term.
   */
  private function ensureParentPathRedirects(NodeInterface $node, TermInterface $term): void {
    $parents = $this->entityTypeManager->getStorage("taxonomy_term")->loadParents((int) $term->id());
    $parent = $parents ? reset($parents) : NULL;
    if (!$parent instanceof TermInterface) {
      return;
    }
    foreach (["ro", "ru"] as $langcode) {
      $translated = $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
      $newAlias = $this->aliasManager->getAliasByPath("/node/" . $node->id(), $langcode);
      $parentAlias = $this->aliasManager->getAliasByPath("/taxonomy/term/" . $parent->id(), $langcode);
      if (!is_string($newAlias) || !is_string($parentAlias) || str_starts_with($newAlias, "/node/")) {
        continue;
      }
      $slug = basename($newAlias);
      if ($slug === "" || $slug === "/") {
        continue;
      }
      $this->ensureRedirects($translated, [$langcode => rtrim($parentAlias, "/") . "/" . $slug]);
    }
  }

  /**
   * Subject terms keyed by machine name (Romanian term name slug).
   *
   * @return array<string, \Drupal\taxonomy\TermInterface>
   *   Machine name to term.
   */
  private function subjectTermsByMachine(): array {
    $terms = $this->entityTypeManager->getStorage("taxonomy_term")->loadByProperties([
      "vid" => self::SUBJECT_VOCAB,
    ]);
    $map = [];
    $labels = [
      "Pat" => "pat",
      "Pat tapițat" => "pat_tapitat",
      "Canapea" => "canapea",
      "Saltea" => "saltea",
      "Dulap" => "dulap",
      "Dressing" => "dressing",
      "Bucătărie" => "bucatarie",
      "Living / TV" => "living_tv",
      "Birou" => "birou",
      "Comercial" => "comercial",
      "Stofă" => "stofa",
      "Detaliu" => "detaliu",
      "Alt" => "alt",
    ];
    foreach ($terms as $term) {
      if (!$term instanceof TermInterface) {
        continue;
      }
      $name = (string) $term->label();
      $machine = $labels[$name] ?? preg_replace("/[^a-z0-9_]+/", "_", strtolower($name));
      $map[(string) $machine] = $term;
    }
    return $map;
  }

  /**
   * Machine name of the media subject term.
   */
  private function mediaSubjectMachine(MediaInterface $media): string {
    if (!$media->hasField("field_media_subject") || $media->get("field_media_subject")->isEmpty()) {
      return "";
    }
    $term = $media->get("field_media_subject")->entity;
    if (!$term instanceof TermInterface) {
      return "";
    }
    foreach ($this->subjectTermsByMachine() as $machine => $candidate) {
      if ((int) $candidate->id() === (int) $term->id()) {
        return $machine;
      }
    }
    return "";
  }

  /**
   * File URI for image media.
   */
  private function mediaUri(MediaInterface $media): string {
    $file = $this->mediaFile($media);
    return $file instanceof FileInterface ? (string) $file->getFileUri() : "";
  }

  /**
   * Filename for image media.
   */
  private function mediaFilename(MediaInterface $media): string {
    $file = $this->mediaFile($media);
    return $file instanceof FileInterface ? (string) $file->getFilename() : "";
  }

  /**
   * Referenced file on image media.
   */
  private function mediaFile(MediaInterface $media): ?FileInterface {
    if (!$media->hasField("field_media_image") || $media->get("field_media_image")->isEmpty()) {
      return NULL;
    }
    $file = $media->get("field_media_image")->entity;
    return $file instanceof FileInterface ? $file : NULL;
  }

}
