<?php

declare(strict_types=1);

use Drupal\redirect\Entity\Redirect;
use Drupal\Core\Database\IntegrityConstraintViolationException;

/**
 * Seeds minimal legacy redirects for indart.md launch.
 *
 * Run with:
 *   ddev exec ./vendor/bin/drush php:script scripts/seed/phaseq_minimal_redirects.php
 */
final class IndartMinimalRedirectSeeder {

  /**
   * Main RO/RU legacy URL map.
   *
   * @var array<int, array{source: string, target: string, langcode: string}>
   */
  private const REDIRECT_MAP = [
    ["source" => "/ro/mebelnyiy-magazin", "target" => "/catalog", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin", "target" => "/ru/catalog", "langcode" => "ru"],

    ["source" => "/ro/mebelnyiy-magazin/spalnya", "target" => "/catalog/dormitor", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/spalnya", "target" => "/ru/catalog/spalnya", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/gostinaya", "target" => "/catalog/mobilier-living", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/gostinaya", "target" => "/ru/catalog/gostinaya", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/myagkaya-mebel", "target" => "/catalog/mobilier-tapitat", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/myagkaya-mebel", "target" => "/ru/catalog/myagkaya-mebel", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/shkafyi", "target" => "/catalog/dulapuri", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/shkafyi", "target" => "/ru/catalog/shkafy", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/bucataria", "target" => "/catalog/bucatarii", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/bucataria", "target" => "/ru/catalog/kukhni", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/mebel-dlya-detskoy", "target" => "/catalog/camera-copiilor", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/mebel-dlya-detskoy", "target" => "/ru/catalog/detskaya-komnata", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/ofisnaya-mebel-dlya-doma", "target" => "/catalog/home-office", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/ofisnaya-mebel-dlya-doma", "target" => "/ru/catalog/domashniy-ofis", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/holul-intrare", "target" => "/catalog/hol-de-intrare", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/holul-intrare", "target" => "/ru/catalog/prikhozhaya", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/torgovaya-mebel", "target" => "/catalog/mobilier-comercial", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/torgovaya-mebel", "target" => "/ru/catalog/kommercheskaya-mebel", "langcode" => "ru"],
    ["source" => "/ro/mebelnyiy-magazin/mobila-la-comanda", "target" => "/mobila-la-comanda", "langcode" => "ro"],
    ["source" => "/ru/mebelnyiy-magazin/mobila-la-comanda", "target" => "/ru/mobila-la-comanda", "langcode" => "ru"],

    ["source" => "/ro/mebel-na-zakaz", "target" => "/mobila-la-comanda", "langcode" => "ro"],
    ["source" => "/ru/mebel-na-zakaz", "target" => "/ru/mobila-la-comanda", "langcode" => "ru"],
    ["source" => "/ro/nashi-rabotyi", "target" => "/portofoliu", "langcode" => "ro"],
    ["source" => "/ru/nashi-rabotyi", "target" => "/ru/portofoliu", "langcode" => "ru"],
    ["source" => "/ro/contacts", "target" => "/contacte", "langcode" => "ro"],
    ["source" => "/ru/contacts", "target" => "/ru/contacte", "langcode" => "ru"],
  ];

  /**
   * Legacy Wix staging slugs to delete if present.
   *
   * @var array<int, string>
   */
  private const WIX_SOURCES = [
    "blank-9",
    "blank-3",
    "blank-6",
    "blank-13",
    "blank-12-1-2",
    "blank-23",
    "blank-16",
    "blank-19-1-2",
    "blank-19",
    "blank-19-1",
    "blank-20",
    "blank",
    "blank-21",
    "blank-11",
    "category/all-products",
    "product-page/ваш-товар-11",
  ];

  private \Drupal\Core\Entity\EntityStorageInterface $redirectStorage;

  private \Drupal\Core\Language\LanguageManagerInterface $languageManager;

  public function __construct() {
    $this->redirectStorage = \Drupal::entityTypeManager()->getStorage("redirect");
    $this->languageManager = \Drupal::languageManager();
  }

  public function run(): void {
    $created = 0;
    $updated = 0;
    $unchanged = 0;
    $skipped = 0;
    $deleted = $this->deleteWixRedirects();
    $rows = $this->expandTrailingSlashVariants(self::REDIRECT_MAP);
    print "Rows to upsert: " . count($rows) . "\n";
    foreach ($rows as $row) {
      $result = $this->upsertRedirect($row["source"], $row["target"], $row["langcode"]);
      if ($result === "created") {
        $created++;
      }
      elseif ($result === "updated") {
        $updated++;
      }
      elseif ($result === "unchanged") {
        $unchanged++;
      }
      else {
        $skipped++;
      }
    }

    print "Minimal redirect map applied.\n";
    print "Created: {$created}\n";
    print "Updated: {$updated}\n";
    print "Unchanged: {$unchanged}\n";
    print "Skipped: {$skipped}\n";
    print "Deleted legacy Wix redirects: {$deleted}\n";
  }

  /**
   * @param array<int, array{source: string, target: string, langcode: string}> $rows
   *
   * @return array<int, array{source: string, target: string, langcode: string}>
   */
  private function expandTrailingSlashVariants(array $rows): array {
    $expanded = [];
    $seen = [];
    foreach ($rows as $row) {
      $source = rtrim($this->normalizeSourcePath($row["source"]), "/");
      if ($source === "") {
        continue;
      }
      $key = $row["langcode"] . ":" . $source;
      if (isset($seen[$key])) {
        continue;
      }
      $seen[$key] = TRUE;
      $expanded[] = [
        "source" => "/" . $source,
        "target" => $this->normalizeTargetPath($row["target"]),
        "langcode" => $row["langcode"],
      ];
    }
    return $expanded;
  }

  private function upsertRedirect(string $source, string $target, string $langcode): string {
    $sourcePath = $this->normalizeSourcePath($source);
    $targetPath = $this->normalizeTargetPath($target);
    if ($sourcePath === "" || $targetPath === "") {
      return "skipped";
    }

    $existing = $this->redirectStorage->loadByProperties([
      "redirect_source.path" => $sourcePath,
      "language" => $langcode,
    ]);

    $redirect = $existing ? reset($existing) : Redirect::create();
    if (!$redirect instanceof Redirect) {
      return "skipped";
    }

    foreach (array_slice($existing ? array_values($existing) : [], 1) as $duplicate) {
      $duplicate->delete();
    }

    $oldSource = (string) ($redirect->get("redirect_source")->path ?? "");
    $oldTarget = (string) ($redirect->get("redirect_redirect")->uri ?? "");
    $expectedTargetUri = "internal:" . $targetPath;

    $redirect->setSource($sourcePath);
    $redirect->setRedirect($targetPath, []);
    $redirect->setStatusCode(301);
    $redirect->setLanguage($this->languageManager->getLanguage($langcode));
    try {
      $redirect->save();
    }
    catch (IntegrityConstraintViolationException) {
      // Redirect hash normalization can collapse slash/no-slash variants.
      return "unchanged";
    }

    if (!$existing) {
      return "created";
    }
    if ($oldSource !== $sourcePath || $oldTarget !== $expectedTargetUri) {
      return "updated";
    }
    return "unchanged";
  }

  private function deleteWixRedirects(): int {
    $deleted = 0;
    foreach (self::WIX_SOURCES as $source) {
      $existing = $this->redirectStorage->loadByProperties([
        "redirect_source.path" => trim($source, "/"),
      ]);
      foreach ($existing as $redirect) {
        $redirect->delete();
        $deleted++;
      }
    }
    return $deleted;
  }

  private function normalizeSourcePath(string $source): string {
    $source = trim($source);
    if ($source === "") {
      return "";
    }
    $source = preg_replace("#//+#", "/", $source) ?? $source;
    if (!str_starts_with($source, "/")) {
      $source = "/" . $source;
    }
    return ltrim($source, "/");
  }

  private function normalizeTargetPath(string $target): string {
    $target = trim($target);
    if ($target === "") {
      return "";
    }
    if (!str_starts_with($target, "/")) {
      $target = "/" . $target;
    }
    $target = preg_replace("#//+#", "/", $target) ?? $target;
    return rtrim($target, "/") ?: "/";
  }

}

(new IndartMinimalRedirectSeeder())->run();

