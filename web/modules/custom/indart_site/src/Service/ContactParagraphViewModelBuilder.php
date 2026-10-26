<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;

/**
 * Builds contact-page paragraph view models for theme preprocessing.
 */
final class ContactParagraphViewModelBuilder {

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly TranslationInterface $stringTranslation,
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
      "section_heading" => $this->buildSectionHeadingPayload($paragraph),
      "page_header" => $this->buildPageHeaderPayload($paragraph),
      "contact_card" => $this->buildContactCardPayload($paragraph),
      "store_location" => $this->buildStoreLocationPayload($paragraph, $langcode),
      "legal_data" => $this->buildLegalDataPayload($paragraph, $langcode),
      default => [],
    };
  }

  /**
   * Build section heading payload for contact page.
   *
   * @param object $paragraph
   *   Paragraph entity.
   *
   * @return array<string, mixed>
   *   Contact heading variables.
   */
  private function buildSectionHeadingPayload(object $paragraph): array {
    $wrapperClass = trim((string) ($this->fieldValue($paragraph, "field_section_class") ?? ""));
    if (!str_starts_with($wrapperClass, "ct-")) {
      return [];
    }

    return [
      "indart_contact_section_heading" => [
        "title" => trim((string) ($this->fieldValue($paragraph, "field_section_title") ?? "")),
        "intro" => $this->fieldPlainText($paragraph, "field_section_intro"),
        "wrapper_class" => $wrapperClass,
        "tight" => (bool) ($this->fieldValue($paragraph, "field_tight_letter_spacing") ?? FALSE),
      ],
    ];
  }

  /**
   * Build page header payload.
   *
   * @param object $paragraph
   *   Paragraph entity.
   *
   * @return array<string, mixed>
   *   Header variables.
   */
  private function buildPageHeaderPayload(object $paragraph): array {
    return [
      "indart_contact_header_title" => trim((string) ($this->fieldValue($paragraph, "field_title") ?? "")),
      "indart_contact_header_lead" => $this->fieldPlainText($paragraph, "field_lead"),
    ];
  }

  /**
   * Build contact card payload.
   *
   * @param object $paragraph
   *   Paragraph entity.
   *
   * @return array<string, mixed>
   *   Contact card variables.
   */
  private function buildContactCardPayload(object $paragraph): array {
    $phones = [];
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_links")) {
      foreach ($paragraph->get("field_links")->getValue() as $linkItem) {
        $title = trim((string) ($linkItem["title"] ?? ""));
        $uri = trim((string) ($linkItem["uri"] ?? ""));
        if ($title === "" || $uri === "") {
          continue;
        }
        $raw = str_starts_with($uri, "tel:") ? substr($uri, 4) : $title;
        $href = $this->normalizePhoneHref($raw);
        if ($href === "") {
          continue;
        }
        $phones[] = [
          "label" => $title,
          "href" => $href,
        ];
      }
    }

    return [
      "indart_contact_company_name" => trim((string) ($this->fieldValue($paragraph, "field_title") ?? "")),
      "indart_contact_company_email" => trim((string) ($this->fieldValue($paragraph, "field_email") ?? "")),
      "indart_contact_company_phones" => $phones,
    ];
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
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_links")) {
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

    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_emails")) {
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
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_text")) {
      foreach ($paragraph->get("field_text")->getValue() as $textItem) {
        $line = trim((string) ($textItem["value"] ?? ""));
        if ($line !== "") {
          $extraLines[] = $line;
        }
      }
    }

    $mapOpen = "";
    $mapTitle = "";
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_geo") && !$paragraph->get("field_geo")->isEmpty()) {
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
      "indart_store_hours_render" => (method_exists($paragraph, "hasField") && $paragraph->hasField("field_hours")) ? $paragraph->get("field_hours")->view(["label" => "hidden"]) : [],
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
    if (!method_exists($paragraph, "hasField") || !$paragraph->hasField("field_hours") || $paragraph->get("field_hours")->isEmpty()) {
      return [];
    }

    $values = $paragraph->get("field_hours")->getValue();
    if (!is_array($values) || $values === []) {
      return [];
    }

    $dayLabels = $langcode === "ru"
      ? [0 => "Воскресенье", 1 => "Понедельник", 2 => "Вторник", 3 => "Среда", 4 => "Четверг", 5 => "Пятница", 6 => "Суббота"]
      : [0 => "Duminică", 1 => "Luni", 2 => "Marți", 3 => "Miercuri", 4 => "Joi", 5 => "Vineri", 6 => "Sâmbătă"];
    $closedLabel = $langcode === "ru" ? "Выходной" : "Închis";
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
        "day" => $dayLabels[$day],
        "hours" => $slotsByDay[$day] !== [] ? implode(", ", $slotsByDay[$day]) : $closedLabel,
      ];
    }

    return $this->groupOfficeHoursRows($dailyRows);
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
   * Build legal-data payload from nested rows.
   *
   * @param object $paragraph
   *   Paragraph entity.
   * @param string $langcode
   *   Active language code.
   *
   * @return array<string, mixed>
   *   Legal variables.
   */
  private function buildLegalDataPayload(object $paragraph, string $langcode): array {
    $rows = [];
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_items") && !$paragraph->get("field_items")->isEmpty()) {
      foreach ($paragraph->get("field_items")->referencedEntities() as $row) {
        $translatedRow = $this->translateEntity($row, $langcode);
        $label = trim((string) ($this->fieldValue($translatedRow, "field_label") ?? ""));
        $value = trim((string) ($this->fieldValue($translatedRow, "field_value") ?? ""));
        if ($label === "" || $value === "") {
          continue;
        }

        $url = "";
        if (method_exists($translatedRow, "hasField") && $translatedRow->hasField("field_link") && !$translatedRow->get("field_link")->isEmpty()) {
          $linkItem = $translatedRow->get("field_link")->first();
          $url = $this->linkUriToUrl((string) ($linkItem?->uri ?? ""));
        }

        $rows[] = [
          "label" => $label,
          "value" => $value,
          "url" => $url,
        ];
      }
    }

    return [
      "indart_legal_title" => trim((string) ($this->fieldValue($paragraph, "field_title") ?? "")),
      "indart_legal_rows" => $rows,
    ];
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
    if (!method_exists($entity, "hasField") || !$entity->hasField($fieldName) || $entity->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $item = $entity->get($fieldName)->first();
    if (!$item) {
      return NULL;
    }
    return $item->value ?? NULL;
  }

  /**
   * Build plain text value from a rich-text field.
   *
   * @param object $entity
   *   Entity object.
   * @param string $fieldName
   *   Field machine name.
   *
   * @return string
   *   Text stripped from HTML tags.
   */
  private function fieldPlainText(object $entity, string $fieldName): string {
    $value = $this->fieldValue($entity, $fieldName);
    return trim(strip_tags((string) ($value ?? "")));
  }

  /**
   * Resolve entity translation using Drupal translation context.
   *
   * @param object $entity
   *   Source entity object.
   * @param string $langcode
   *   Content language code.
   *
   * @return object
   *   Translated entity where possible.
   */
  private function translateEntity(object $entity, string $langcode): object {
    if (!$entity instanceof ContentEntityInterface) {
      return $entity;
    }
    return $this->entityRepository->getTranslationFromContext($entity, $langcode);
  }

  /**
   * Convert Drupal link URI values to output URLs.
   */
  private function linkUriToUrl(string $uri): string {
    $uri = trim($uri);
    if ($uri === "") {
      return "";
    }
    try {
      return Url::fromUri($uri)->toString();
    }
    catch (\Throwable) {
      return "";
    }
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

  /**
   * Normalize phone values to E.164 style with plus prefix.
   */
  private function normalizePhoneHref(string $rawPhone): string {
    $cleaned = preg_replace("/[^0-9+]/", "", $rawPhone) ?? "";
    if ($cleaned === "") {
      return "";
    }
    if (str_starts_with($cleaned, "+")) {
      return "+" . preg_replace("/[^0-9]/", "", substr($cleaned, 1));
    }
    if (str_starts_with($cleaned, "00")) {
      return "+" . substr($cleaned, 2);
    }
    if (str_starts_with($cleaned, "373")) {
      return "+" . $cleaned;
    }
    if (str_starts_with($cleaned, "0")) {
      return "+373" . ltrim($cleaned, "0");
    }
    return "+" . $cleaned;
  }

}
