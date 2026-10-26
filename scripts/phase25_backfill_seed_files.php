<?php

declare(strict_types=1);

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileInterface;

final class Phase25BackfillSeedFiles {

  /**
   * @var array<string, string>
   */
  private array $mediaUrlById = [];
  /**
   * @var array<string, string>
   */
  private array $hashUrlBySha1 = [];
  private bool $forceRefresh = FALSE;

  public function run(): void {
    $this->forceRefresh = in_array('--force', $_SERVER['argv'] ?? [], TRUE);
    $this->loadMediaIndex();
    $this->loadReferenceHashIndex();

    $fileStorage = \Drupal::entityTypeManager()->getStorage('file');
    $ids = \Drupal::entityQuery('file')
      ->condition('uri', 'public://seed/%', 'LIKE')
      ->accessCheck(FALSE)
      ->execute();
    if ($ids === []) {
      print "No seed files found.\n";
      return;
    }

    $files = $fileStorage->loadMultiple($ids);
    $missing = 0;
    $refreshed = 0;
    $downloaded = 0;
    $failed = [];
    $skipped = [];

    foreach ($files as $file) {
      if (!$file instanceof FileInterface) {
        continue;
      }
      $uri = (string) $file->getFileUri();
      $realpath = \Drupal::service('file_system')->realpath($uri);
      $exists = is_string($realpath) && is_file($realpath);
      if ($exists && !$this->forceRefresh) {
        continue;
      }
      if ($exists) {
        $refreshed++;
      }
      else {
        $missing++;
      }

      $sourceUrl = $this->resolveSourceUrl($uri);
      if ($sourceUrl === '') {
        $skipped[] = $uri;
        continue;
      }

      if ($this->downloadToUri($sourceUrl, $uri)) {
        $downloaded++;
        continue;
      }

      $failed[] = $uri . ' <- ' . $sourceUrl;
    }

    print sprintf(
      "Backfill done: missing=%d, refreshed=%d, downloaded=%d, failed=%d, unresolved=%d\n",
      $missing,
      $refreshed,
      $downloaded,
      count($failed),
      count($skipped)
    );

    if ($failed !== []) {
      print "Failed downloads:\n";
      foreach ($failed as $line) {
        print " - {$line}\n";
      }
    }
    if ($skipped !== []) {
      print "Unresolved URIs:\n";
      foreach ($skipped as $uri) {
        print " - {$uri}\n";
      }
    }
  }

  private function loadMediaIndex(): void {
    $path = DRUPAL_ROOT . '/../capture/media.json';
    if (!is_file($path)) {
      return;
    }

    $json = json_decode((string) file_get_contents($path), TRUE);
    if (!is_array($json)) {
      return;
    }

    foreach ($json as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $mediaId = trim((string) ($entry['mediaId'] ?? ''));
      $originalUrl = $this->normalizeWixOriginalUrl((string) ($entry['originalUrl'] ?? ''));
      if ($mediaId === '' || $originalUrl === '' || !preg_match('#^https?://#i', $originalUrl)) {
        continue;
      }
      foreach ($this->candidateIds($mediaId) as $candidate) {
        if (!isset($this->mediaUrlById[$candidate])) {
          $this->mediaUrlById[$candidate] = $originalUrl;
        }
      }
      $hash = sha1($originalUrl);
      if (!isset($this->hashUrlBySha1[$hash])) {
        $this->hashUrlBySha1[$hash] = $originalUrl;
      }
    }
  }

  private function resolveSourceUrl(string $seedUri): string {
    $basename = basename($seedUri);

    if (preg_match('/^([a-f0-9]{40})\.(jpg|jpeg|png|webp|avif)$/i', $basename, $hashMatch) === 1) {
      $hash = strtolower((string) ($hashMatch[1] ?? ""));
      if ($hash !== "" && isset($this->hashUrlBySha1[$hash])) {
        return $this->hashUrlBySha1[$hash];
      }
    }

    $heroVideoMap = [
      'hero-video-desktop-1920.mp4' => 'https://video.wixstatic.com/video/362318_6a134b820f214fe4a0a5958e3c33bceb/1080p/mp4/file.mp4',
      'hero-video-desktop-1280.mp4' => 'https://video.wixstatic.com/video/362318_6a134b820f214fe4a0a5958e3c33bceb/720p/mp4/file.mp4',
      'hero-video-mobile-720.mp4' => 'https://video.wixstatic.com/video/362318_6a134b820f214fe4a0a5958e3c33bceb/480p/mp4/file.mp4',
      'hero-poster-source.jpg' => 'https://static.wixstatic.com/media/362318_6a134b820f214fe4a0a5958e3c33bcebf000.jpg',
    ];
    if (isset($heroVideoMap[$basename])) {
      return $heroVideoMap[$basename];
    }

    foreach ($this->candidateIds($basename) as $candidate) {
      if (isset($this->mediaUrlById[$candidate])) {
        return $this->mediaUrlById[$candidate];
      }
    }

    foreach ($this->candidateIds($basename) as $candidate) {
      if (preg_match('/^[a-z0-9_~.-]+\.(jpg|jpeg|png|webp|avif)$/i', $candidate)) {
        return 'https://static.wixstatic.com/media/' . $candidate;
      }
    }

    return '';
  }

  private function loadReferenceHashIndex(): void {
    $referenceFiles = glob(DRUPAL_ROOT . '/../docs/reference/*.html') ?: [];
    foreach ($referenceFiles as $path) {
      $contents = (string) file_get_contents($path);
      if ($contents === '') {
        continue;
      }
      if (preg_match_all('#https://(?:static|video)\.wixstatic\.com/(?:media|video)/[^"\'\s<>()]+#i', $contents, $matches) < 1) {
        continue;
      }
      foreach (($matches[0] ?? []) as $url) {
        $normalized = $this->normalizeWixOriginalUrl((string) $url);
        if ($normalized === '') {
          continue;
        }
        $hash = sha1($normalized);
        if (!isset($this->hashUrlBySha1[$hash])) {
          $this->hashUrlBySha1[$hash] = $normalized;
        }
      }
    }
  }

  private function normalizeWixOriginalUrl(string $url): string {
    $url = trim($url);
    if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
      return $url;
    }
    if (preg_match('#^https://video\.wixstatic\.com/video/([^/?\#]+/.+)$#i', $url, $videoMatch) === 1) {
      return 'https://video.wixstatic.com/video/' . trim((string) ($videoMatch[1] ?? ''));
    }
    if (preg_match('#^https://static\.wixstatic\.com/media/([^/?\#]+)#i', $url, $mediaMatch) === 1) {
      return 'https://static.wixstatic.com/media/' . trim((string) ($mediaMatch[1] ?? ''));
    }
    return $url;
  }

  /**
   * @return array<int, string>
   */
  private function candidateIds(string $value): array {
    $value = trim(rawurldecode($value));
    $value = preg_replace('/[?#].*$/', '', $value) ?? $value;
    $candidates = [$value];

    $trimmedPrefix = preg_replace('/^[a-f0-9]{8,16}-/i', '', $value) ?? $value;
    $candidates[] = $trimmedPrefix;

    $normalized = $this->normalizeMediaId($value);
    $candidates[] = $normalized;
    $candidates[] = $this->normalizeMediaId($trimmedPrefix);

    $out = [];
    foreach ($candidates as $candidate) {
      $candidate = trim($candidate);
      if ($candidate === '') {
        continue;
      }
      $out[] = $candidate;
    }
    return array_values(array_unique($out));
  }

  private function normalizeMediaId(string $value): string {
    $normalized = trim($value);
    $normalized = preg_replace('/^[a-f0-9]{8,16}-/i', '', $normalized) ?? $normalized;
    $normalized = preg_replace('/-mv2(\.(?:jpg|jpeg|png|webp|avif))$/i', '~mv2$1', $normalized) ?? $normalized;

    do {
      $previous = $normalized;
      $normalized = preg_replace('/\.(jpg|jpeg|png|webp|avif|mp4|mov)\.\1$/i', '.$1', $normalized) ?? $normalized;
    } while ($normalized !== $previous);
    $normalized = preg_replace('/-mv2(\.(?:jpg|jpeg|png|webp|avif))$/i', '~mv2$1', $normalized) ?? $normalized;

    return $normalized;
  }

  private function downloadToUri(string $url, string $uri): bool {
    try {
      $response = \Drupal::httpClient()->request('GET', $url, [
        'timeout' => 25,
        'connect_timeout' => 10,
      ]);
    }
    catch (\Throwable) {
      return FALSE;
    }

    if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
      return FALSE;
    }
    $bytes = (string) $response->getBody();
    if ($bytes === '') {
      return FALSE;
    }

    \Drupal::service('file_system')->prepareDirectory(
      dirname($uri),
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS
    );
    $saved = \Drupal::service('file_system')->saveData($bytes, $uri, FileSystemInterface::EXISTS_REPLACE);
    return is_string($saved) && $saved !== '';
  }

}

(new Phase25BackfillSeedFiles())->run();
