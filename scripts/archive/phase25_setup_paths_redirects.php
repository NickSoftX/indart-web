<?php

declare(strict_types=1);

use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\redirect\Entity\Redirect;

/**
 * Phase 2.5: pathauto patterns + Wix redirect mapping CSV/entities.
 */
final class IndartPathsRedirectsSetup {

  private const REDIRECT_MAP = [
    '/' => '/',
    '/catalog' => '/catalog',
    '/catalog/mobilier-tapițat' => '/catalog/mobilier-tapitat',
    '/catalog/mobilă-pentru-dormitor' => '/catalog/mobila-pentru-dormitor',
    '/catalog/mobilier-tapițat/pat-veneția' => '/catalog/mobilier-tapitat/venezia',
    '/catalog/mobilier-tapițat/pat-veneția-1' => '/catalog/mobilier-tapitat/dulap-basic',
    '/catalog/mobilă-pentru-dormitor/pat-z' => '/catalog/mobila-pentru-dormitor/pat-z',
    '/category/all-products' => '/catalog',
    '/product-page/ваш-товар-11' => '/catalog',
    '/blank-9' => '/mobila-la-comanda',
    '/blank-3' => '/faq',
    '/blank-6' => '/contacte',
    '/blank-13' => '/bucatarii-la-comanda',
    '/blank-12-1-2' => '/paturi',
    '/blank-23' => '/materiale-pentru-tapiterie',
    '/blank-16' => '/despre-noi',
    '/blank-19-1-2' => '/garantia',
    '/blank-19' => '/plata',
    '/blank-19-1' => '/livrare',
    '/blank-20' => '/arhitecti-designeri',
    '/blank' => '/parteneriate-b2b',
    '/blank-21' => '/termeni-si-conditii',
    '/blank-11' => '/sitemap',
  ];

  public function run(): void {
    $this->upsertPathautoPatterns();
    $pages = $this->loadCapturePages();
    $rows = $this->buildRedirectRows($pages);
    $this->writeRedirectCsv($rows);
    $this->upsertRedirectEntities($rows);
  }

  private function upsertPathautoPatterns(): void {
    $this->upsertPattern(
      id: 'indart_category',
      label: 'Category aliases',
      type: 'canonical_entities:taxonomy_term',
      pattern: 'catalog/[term:parents:join-path]/[term:name]',
      criteriaPluginId: 'entity_bundle:taxonomy_term',
      contextKey: 'taxonomy_term',
      bundles: ['category' => 'category'],
      weight: -20,
    );

    $this->upsertPattern(
      id: 'indart_product',
      label: 'Product aliases',
      type: 'canonical_entities:node',
      pattern: 'catalog/[node:field_category:entity:name]/[node:title]',
      criteriaPluginId: 'entity_bundle:node',
      contextKey: 'node',
      bundles: ['product' => 'product'],
      weight: -10,
    );

    $this->upsertPattern(
      id: 'indart_project',
      label: 'Project aliases',
      type: 'canonical_entities:node',
      pattern: 'portofoliu/[node:title]',
      criteriaPluginId: 'entity_bundle:node',
      contextKey: 'node',
      bundles: ['project' => 'project'],
      weight: -5,
    );

    $this->upsertPattern(
      id: 'indart_page',
      label: 'Page aliases',
      type: 'canonical_entities:node',
      pattern: '[node:title]',
      criteriaPluginId: 'entity_bundle:node',
      contextKey: 'node',
      bundles: ['page' => 'page'],
      weight: 0,
    );

    $this->upsertPattern(
      id: 'indart_basic_page',
      label: 'Basic page aliases',
      type: 'canonical_entities:node',
      pattern: '[node:title]',
      criteriaPluginId: 'entity_bundle:node',
      contextKey: 'node',
      bundles: ['basic_page' => 'basic_page'],
      weight: 1,
    );
  }

  private function upsertPattern(
    string $id,
    string $label,
    string $type,
    string $pattern,
    string $criteriaPluginId,
    string $contextKey,
    array $bundles,
    int $weight,
  ): void {
    $uuid = \Drupal::service('uuid');
    $patternEntity = PathautoPattern::load($id) ?? PathautoPattern::create(['id' => $id]);
    $patternEntity->set('label', $label);
    $patternEntity->set('type', $type);
    $patternEntity->set('pattern', $pattern);
    $patternEntity->set('weight', $weight);
    $patternEntity->set('selection_logic', 'and');

    $patternEntity->set('selection_criteria', [
      $uuid->generate() => [
        'id' => $criteriaPluginId,
        'negate' => FALSE,
        'context_mapping' => [$contextKey => $contextKey],
        'bundles' => $bundles,
        'uuid' => $uuid->generate(),
      ],
    ]);
    $patternEntity->save();
  }

  private function loadCapturePages(): array {
    $path = DRUPAL_ROOT . '/../capture/pages.json';
    if (!is_file($path)) {
      throw new RuntimeException('Missing capture/pages.json.');
    }
    $decoded = json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    return is_array($decoded) ? $decoded : [];
  }

  private function buildRedirectRows(array $pages): array {
    $rows = [];
    foreach ($pages as $page) {
      if (!is_array($page) || empty($page['slug'])) {
        continue;
      }
      $slug = (string) $page['slug'];
      $target = self::REDIRECT_MAP[$slug] ?? '/';
      $rows[] = [
        'source' => ltrim($slug, '/'),
        'target' => $target,
        'status' => (int) ($page['status'] ?? 0),
        'fromSeed' => !empty($page['fromSeed']) ? '1' : '0',
      ];
    }
    return $rows;
  }

  private function writeRedirectCsv(array $rows): void {
    $captureDir = DRUPAL_ROOT . '/../capture';
    if (!is_dir($captureDir)) {
      mkdir($captureDir, 0775, TRUE);
    }
    $csvPath = $captureDir . '/redirects.csv';
    $handle = fopen($csvPath, 'wb');
    if (!$handle) {
      throw new RuntimeException('Cannot open capture/redirects.csv for writing.');
    }
    fputcsv($handle, ['source', 'target', 'status', 'from_seed']);
    foreach ($rows as $row) {
      fputcsv($handle, [$row['source'], $row['target'], $row['status'], $row['fromSeed']]);
    }
    fclose($handle);
    print "Wrote {$csvPath}\n";
  }

  private function upsertRedirectEntities(array $rows): void {
    $languageManager = \Drupal::languageManager();
    $storage = \Drupal::entityTypeManager()->getStorage('redirect');
    foreach ($rows as $row) {
      $sourcePath = trim((string) $row['source'], '/');
      if ($sourcePath === '') {
        // Do not redirect home to itself.
        continue;
      }

      $target = (string) $row['target'];
      $targetPath = trim(parse_url($target, PHP_URL_PATH) ?: $target, '/');
      $existing = $storage->loadByProperties([
        'redirect_source.path' => $sourcePath,
        'language' => 'ro',
      ]);

      if ($targetPath === $sourcePath) {
        foreach ($existing as $redirect) {
          $redirect->delete();
        }
        continue;
      }

      $internalTarget = str_starts_with($target, '/') ? 'internal:' . $target : 'internal:/' . $target;

      /** @var \Drupal\redirect\RedirectInterface $redirect */
      $redirect = $existing ? reset($existing) : Redirect::create();
      $redirect->setSource($sourcePath);
      $redirect->setRedirect($internalTarget, []);
      $redirect->setStatusCode(301);
      $redirect->setLanguage($languageManager->getLanguage('ro'));
      $redirect->save();
    }
    print 'Redirect entities upserted.' . PHP_EOL;
  }

}

(new IndartPathsRedirectsSetup())->run();
print "Phase 2.5 paths/redirects setup complete.\n";
