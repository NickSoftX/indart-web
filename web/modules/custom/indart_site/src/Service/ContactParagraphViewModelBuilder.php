<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;

/**
 * Builds contact-page paragraph view models for theme preprocessing.
 */
final class ContactParagraphViewModelBuilder {

  public function __construct(
    private readonly TranslationInterface $stringTranslation,
    private readonly PageContextResolver $pageContextResolver,
  ) {}

  /**
   * Build template variables for contact-page paragraph bundles.
   *
   * @param object $paragraph
   *   Paragraph entity in language context.
   * @param string $langcode
   *   Active content language.
   *
   * @return array<string, mixed>
   *   Variables to merge in preprocess scope.
   */
  public function build(object $paragraph, string $langcode): array {
    if (!method_exists($paragraph, "bundle")) {
      return [];
    }

    return match ((string) $paragraph->bundle()) {
      "store_location" => $this->buildStoreLocationPayload($paragraph, $langcode),
      default => [],
    };
  }

  /**
   * Build store location payload.
   *
   * @param object $paragraph
   *   Paragraph entity.
   * @param string $langcode
   *   Active language code.
   *
   * @return array<string, mixed>
   *   Store variables.
   */
  private function buildStoreLocationPayload(object $paragraph, string $langcode): array {
    $storeKey = trim((string) ($this->fieldValue($paragraph, "field_store_key") ?? ""));
    $title = trim((string) ($this->fieldValue($paragraph, "field_title") ?? ""));
    $title = str_replace(["\r\n", "\r", "\n"], " / ", $title);
    $title = preg_replace('/\s+\/\s+/', ' / ', trim($title)) ?? trim($title);

    $contactLines = [];
    $phoneLinks = [];
    if ($paragraph instanceof FieldableEntityInterface && $paragraph->hasField("field_links")) {
      foreach ($paragraph->get("field_links")->getValue() as $linkItem) {
        $label = trim((string) ($linkItem["title"] ?? ""));
        $uri = trim((string) ($linkItem["uri"] ?? ""));
        if ($label === "" && $uri === "") {
          continue;
        }
        $url = $this->linkUriToUrl($uri);
        $text = trim($label !== "" ? $label : $url);
        if ($text === "") {
          continue;
        }
        if (str_starts_with($uri, "tel:")) {
          $phoneLinks[] = [
            "text" => $text,
            "href" => $url,
          ];
          continue;
        }
        $contactLines[] = [
          "text" => $text,
          "href" => $url,
        ];
      }
    }
    if ($phoneLinks !== []) {
      for ($index = 0; $index < count($phoneLinks); $index += 2) {
        $contactLines[] = [
          "parts" => array_slice($phoneLinks, $index, 2),
        ];
      }
    }

    if ($paragraph instanceof FieldableEntityInterface && $paragraph->hasField("field_emails")) {
      foreach ($paragraph->get("field_emails")->getValue() as $emailItem) {
        $email = trim((string) ($emailItem["value"] ?? ""));
        if ($email === "") {
          continue;
        }
        $contactLines[] = [
          "text" => $email,
          "href" => "mailto:" . $email,
        ];
      }
    }

    $extraLines = [];
    if ($paragraph instanceof FieldableEntityInterface && $paragraph->hasField("field_text")) {
      foreach ($paragraph->get("field_text")->getValue() as $textItem) {
        $line = trim((string) ($textItem["value"] ?? ""));
        if ($line !== "") {
          $extraLines[] = $line;
        }
      }
    }

    $mapOpen = "";
    $mapTitle = "";
    if ($paragraph instanceof FieldableEntityInterface && $paragraph->hasField("field_geo") && !$paragraph->get("field_geo")->isEmpty()) {
      $mapItem = $paragraph->get("field_geo")->first();
      $mapOpen = $this->linkUriToUrl((string) ($mapItem?->uri ?? ""));
      $mapTitle = trim((string) ($mapItem?->title ?? ""));
    }
    if ($mapTitle === "") {
      $mapTitle = (string) $this->stringTranslation->translate("Map", [], ["langcode" => $langcode]);
    }

    $isPrimary = (bool) ($this->fieldValue($paragraph, "field_is_primary") ?? FALSE);
    $paragraphId = method_exists($paragraph, "id") ? (string) $paragraph->id() : "entry";
    $mapQuery = trim((string) ($this->fieldValue($paragraph, "field_map_query") ?? ""));
    $hoursRows = $this->buildOfficeHoursRows($paragraph, $langcode);

    return [
      "indart_store_id" => $storeKey !== "" ? $storeKey : ("store-" . $paragraphId),
      "indart_store_modifier" => $this->storeModifierForKey($storeKey, $isPrimary),
      "indart_store_title" => $title,
      "indart_store_address" => trim((string) ($this->fieldValue($paragraph, "field_address") ?? "")),
      "indart_store_contact_lines" => $contactLines,
      "indart_store_extra_lines" => $extraLines,
      "indart_store_hours_title" => (string) $this->stringTranslation->translate("Program de lucru", [], ["langcode" => $langcode]),
      "indart_store_hours_render" => ($paragraph instanceof FieldableEntityInterface && $paragraph->hasField("field_hours")) ? $paragraph->get("field_hours")->view(["label" => "hidden"]) : [],
      "indart_store_hours_rows" => $hoursRows,
      "indart_store_map_embed" => $mapQuery !== "" ? $this->googleMapEmbedUrl($mapQuery) : "",
      "indart_store_map_open" => $mapOpen,
      "indart_store_map_title" => $mapTitle,
      "indart_store_map_open_label" => (string) $this->stringTranslation->translate("Deschide in Google Maps", [], ["langcode" => $langcode]),
    ];
  }

  /**
   * Build display rows for Office Hours field values.
   *
   * @return array<int, array{day: string, hours: string}>
   *   Normalized rows in Monday -> Sunday order.
   */
  private function buildOfficeHoursRows(object $paragraph, string $langcode): array {
    if (!$paragraph instanceof FieldableEntityInterface || !$paragraph->hasField("field_hours") || $paragraph->get("field_hours")->isEmpty()) {
      return [];
    }

    $values = $paragraph->get("field_hours")->getValue();
    if (!is_array($values) || $values === []) {
      return [];
    }

    $closedLabel = (string) $this->stringTranslation->translate("Închis", [], [
      "context" => "indart",
      "langcode" => $langcode,
    ]);
    $slotsByDay = array_fill(0, 7, []);
    $hasValues = FALSE;

    foreach ($values as $item) {
      if (!is_array($item)) {
        continue;
      }
      $day = isset($item["day"]) ? (int) $item["day"] : -1;
      if ($day < 0 || $day > 6) {
        continue;
      }
      $hasValues = TRUE;
      $start = isset($item["starthours"]) && $item["starthours"] !== "" ? (int) $item["starthours"] : NULL;
      $end = isset($item["endhours"]) && $item["endhours"] !== "" ? (int) $item["endhours"] : NULL;
      if ($start === NULL || $end === NULL) {
        continue;
      }
      $slotsByDay[$day][] = $this->formatOfficeHoursTime($start) . "–" . $this->formatOfficeHoursTime($end);
    }

    if (!$hasValues) {
      return [];
    }

    $dailyRows = [];
    foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
      $dailyRows[] = [
        "day_index" => $day,
        "day" => $this->weekdayLabel($day, $langcode),
        "hours" => $slotsByDay[$day] !== [] ? implode(", ", $slotsByDay[$day]) : $closedLabel,
      ];
    }

    return $this->groupOfficeHoursRows($dailyRows);
  }

  /**
   * Localized weekday label for an Office Hours day index (0 = Sunday).
   */
  private function weekdayLabel(int $dayIndex, string $langcode): string {
    $date = (new \DateTimeImmutable('Sunday'))->modify('+' . $dayIndex . ' days');
    $formatter = new \IntlDateFormatter(
      $langcode,
      \IntlDateFormatter::NONE,
      \IntlDateFormatter::NONE,
      $date->getTimezone(),
      \IntlDateFormatter::GREGORIAN,
      'EEEE',
    );
    $label = $formatter->format($date);
    if (!is_string($label) || $label === '') {
      return '';
    }
    return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
  }

  /**
   * Convert Office Hours integer storage value to HH:MM.
   */
  private function formatOfficeHoursTime(int $value): string {
    $hours = (int) floor($value / 100);
    $minutes = $value % 100;
    return sprintf("%02d:%02d", $hours, $minutes);
  }

  /**
   * Group consecutive days with the same hours into one display row.
   *
   * @param array<int, array{day_index:int, day:string, hours:string}> $rows
   *   Day-by-day rows in display order.
   *
   * @return array<int, array{day:string, hours:string}>
   *   Grouped day rows.
   */
  private function groupOfficeHoursRows(array $rows): array {
    if ($rows === []) {
      return [];
    }

    $grouped = [];
    $groupStart = $rows[0];
    $groupEnd = $rows[0];
    $groupHours = $rows[0]["hours"];

    for ($index = 1; $index < count($rows); $index++) {
      $current = $rows[$index];
      $isConsecutive = $current["day_index"] === (($groupEnd["day_index"] + 1) % 7);
      $isWeekdayMerge = $groupEnd["day_index"] >= 1 && $groupEnd["day_index"] <= 5 && $current["day_index"] >= 1 && $current["day_index"] <= 5;
      if ($isConsecutive && $isWeekdayMerge && $current["hours"] === $groupHours) {
        $groupEnd = $current;
        continue;
      }

      $grouped[] = [
        "day" => $groupStart["day"] === $groupEnd["day"] ? $groupStart["day"] : ($groupStart["day"] . " – " . $groupEnd["day"]),
        "hours" => $groupHours,
      ];
      $groupStart = $current;
      $groupEnd = $current;
      $groupHours = $current["hours"];
    }

    $grouped[] = [
      "day" => $groupStart["day"] === $groupEnd["day"] ? $groupStart["day"] : ($groupStart["day"] . " – " . $groupEnd["day"]),
      "hours" => $groupHours,
    ];

    return $grouped;
  }

  /**
   * Resolve a field scalar value from first item.
   *
   * @param object $entity
   *   Entity object.
   * @param string $fieldName
   *   Field machine name.
   *
   * @return mixed
   *   First item value or NULL when unavailable.
   */
  private function fieldValue(object $entity, string $fieldName): mixed {
    if (!$entity instanceof FieldableEntityInterface || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $item = $entity->get($fieldName)->first();
    if (!$item) {
      return NULL;
    }
    return $item->value ?? NULL;
  }

  /**
   * Convert Drupal link URI values to output URLs.
   */
  private function linkUriToUrl(string $uri): string {
    $uri = trim($uri);
    if ($uri === "" || $uri === "internal:/" || $uri === "internal:" || $uri === "route:<front>") {
      return "";
    }
    try {
      $url = trim(Url::fromUri($uri)->toString());
    }
    catch (\Throwable) {
      return "";
    }
    return $this->pageContextResolver->isFrontUrl($url) ? "" : $url;
  }

  /**
   * Build Google Maps embed URL from query text.
   */
  private function googleMapEmbedUrl(string $query): string {
    $query = trim($query);
    if ($query === "") {
      return "";
    }
    return "https://maps.google.com/maps?q=" . rawurlencode($query) . "&z=16&output=embed";
  }

  /**
   * Showroom hours from the office-hours field, days via IntlDateFormatter.
   *
   * @return list<string>
   *   Lines such as "Lu–Vi 09:00–18:00".
   */
  public function showroomHourLines(object $node, string $langcode): array {
    if (!$node instanceof FieldableEntityInterface || !$node->hasField("field_hours") || $node->get("field_hours")->isEmpty()) {
      return [];
    }
    $values = $node->get("field_hours")->getValue();
    if (!is_array($values) || $values === []) {
      return [];
    }
    $closedLabel = mb_strtolower((string) $this->stringTranslation->translate("Închis", [], [
      "context" => "indart",
      "langcode" => $langcode,
    ]));
    $slotsByDay = array_fill(0, 7, []);
    foreach ($values as $item) {
      if (!is_array($item)) {
        continue;
      }
      $day = isset($item["day"]) ? (int) $item["day"] : -1;
      if ($day < 0 || $day > 6) {
        continue;
      }
      $start = isset($item["starthours"]) && $item["starthours"] !== "" ? (int) $item["starthours"] : NULL;
      $end = isset($item["endhours"]) && $item["endhours"] !== "" ? (int) $item["endhours"] : NULL;
      if ($start === NULL || $end === NULL) {
        continue;
      }
      $slotsByDay[$day][] = $this->formatOfficeHoursTime($start) . "–" . $this->formatOfficeHoursTime($end);
    }
    $rows = [];
    foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
      $rows[] = [
        "day_index" => $day,
        "day" => $this->weekdayShort($day, $langcode),
        "hours" => $slotsByDay[$day] !== [] ? implode(", ", $slotsByDay[$day]) : $closedLabel,
      ];
    }
    $lines = [];
    foreach ($this->groupOfficeHoursRows($rows) as $row) {
      $day = str_replace(" – ", "–", $row["day"]);
      $lines[] = $day . " " . $row["hours"];
    }
    return $lines;
  }

  /**
   * Two-letter weekday from Intl, so the label is not a hardcoded map.
   */
  private function weekdayShort(int $dayIndex, string $langcode): string {
    $date = (new \DateTimeImmutable('Sunday'))->modify('+' . $dayIndex . ' days');
    $formatter = new \IntlDateFormatter(
      $langcode,
      \IntlDateFormatter::NONE,
      \IntlDateFormatter::NONE,
      $date->getTimezone(),
      \IntlDateFormatter::GREGORIAN,
      'EEE',
    );
    $label = $formatter->format($date);
    if (!is_string($label) || $label === '') {
      return '';
    }
    $short = mb_substr(rtrim($label, '.'), 0, 2);
    return mb_strtoupper(mb_substr($short, 0, 1)) . mb_substr($short, 1);
  }

  /**
   * Resolve store modifier class for existing layout parity.
   */
  private function storeModifierForKey(string $storeKey, bool $isPrimary): string {
    $storeKey = trim($storeKey);
    if ($isPrimary || $storeKey === "hq") {
      return "store--1";
    }
    if ($storeKey === "creator") {
      return "store--2";
    }
    return "";
  }

}
