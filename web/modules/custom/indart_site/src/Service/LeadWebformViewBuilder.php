<?php

declare(strict_types=1);

namespace Drupal\indart_site\Service;

use Drupal\Core\Entity\EntityFormBuilderInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\webform\WebformInterface;

/**
 * Builds and normalizes lead webforms for custom-furniture/contact UI.
 */
final class LeadWebformViewBuilder {

  private readonly EntityStorageInterface $webformStorage;

  private readonly EntityStorageInterface $webformSubmissionStorage;

  public function __construct(
    private readonly EntityFormBuilderInterface $entityFormBuilder,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly PageContextResolver $pageContextResolver,
  ) {
    $this->webformStorage = $this->entityTypeManager->getStorage("webform");
    $this->webformSubmissionStorage = $this->entityTypeManager->getStorage("webform_submission");
  }

  /**
   * Build configured custom-furniture webform payload.
   *
   * @param object $paragraph
   *   Paragraph entity with `field_webform`.
   * @param string $langcode
   *   Active content language.
   * @param \Drupal\node\NodeInterface|null $sourceNode
   *   Optional source page node.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function buildCustomFurnitureWebform(object $paragraph, string $langcode, ?NodeInterface $sourceNode = NULL): array {
    $webform = (method_exists($paragraph, "get") && method_exists($paragraph, "hasField") && $paragraph->hasField("field_webform"))
      ? $paragraph->get("field_webform")->entity
      : NULL;
    if (!$webform instanceof WebformInterface) {
      return [];
    }

    $source = $sourceNode instanceof NodeInterface ? $this->pageContextResolver->sourceSlug($sourceNode) : "";

    return $this->withConfigLanguage($langcode, function () use ($webform, $paragraph, $langcode, $source): array {
      $submission = $this->submissionForLead($webform, $paragraph, $langcode, $source);
      $form = $this->entityFormBuilder->getForm($submission, "add");
      if (!is_array($form)) {
        return [];
      }
      return $this->prepareLeadForm($form, "calcul_pret", $langcode, $source);
    });
  }

  /**
   * Build contact-page webform payload.
   *
   * @param object $paragraph
   *   Paragraph entity with optional `field_webform`.
   * @param string $langcode
   *   Active content language.
   * @param \Drupal\node\NodeInterface|null $sourceNode
   *   Optional source page node.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function buildContactWebform(object $paragraph, string $langcode, ?NodeInterface $sourceNode = NULL): array {
    $webform = (method_exists($paragraph, "get") && method_exists($paragraph, "hasField") && $paragraph->hasField("field_webform"))
      ? $paragraph->get("field_webform")->entity
      : NULL;
    if (!$webform instanceof WebformInterface) {
      $loaded = $this->webformStorage->load("contact");
      $webform = $loaded instanceof WebformInterface ? $loaded : NULL;
    }
    if (!$webform instanceof WebformInterface) {
      return [];
    }

    $source = $sourceNode instanceof NodeInterface ? $this->pageContextResolver->sourceSlug($sourceNode) : "contacte";

    return $this->withConfigLanguage($langcode, function () use ($webform, $paragraph, $langcode, $source): array {
      $submission = $this->submissionForLead($webform, $paragraph, $langcode, $source);
      $form = $this->entityFormBuilder->getForm($submission, "add");
      if (!is_array($form)) {
        return [];
      }
      return $this->prepareLeadForm($form, "contact", $langcode, $source);
    });
  }

  /**
   * Build consultation form payload (`comanda`) for dialog CTA.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function buildConsultationWebform(NodeInterface $node, string $langcode): array {
    $loaded = $this->webformStorage->load("comanda");
    $webform = $loaded instanceof WebformInterface ? $loaded : NULL;
    if (!$webform instanceof WebformInterface) {
      return [];
    }

    $source = $this->pageContextResolver->sourceSlug($node);

    return $this->withConfigLanguage($langcode, function () use ($langcode, $source): array {
      $submission = $this->webformSubmissionStorage->create([
        "webform_id" => "comanda",
        "langcode" => $langcode,
      ]);
      $submission->setData([
        "variant_id" => "",
        "language" => $langcode,
        "page_url" => $this->pageContextResolver->currentPageUrl(),
        "source" => $source,
      ]);
      $form = $this->entityFormBuilder->getForm($submission, "add");
      if (!is_array($form)) {
        return [];
      }
      return $this->prepareLeadForm($form, "comanda", $langcode, $source);
    });
  }

  /**
   * Normalize webform build to shared CF/Contact component contract.
   *
   * @param array<string, mixed> $form
   *   Raw webform render array.
   *
   * @return array<string, mixed>
   *   Mutated render array.
   */
  /**
   * Submission whose source token reads the paragraph lead-source field.
   */
  private function submissionForLead(WebformInterface $webform, object $paragraph, string $langcode, string $fallbackSource): object {
    $leadSource = "";
    if (method_exists($paragraph, "hasField") && $paragraph->hasField("field_lead_source")) {
      $leadSource = trim((string) $paragraph->get("field_lead_source")->value);
    }
    $values = ["webform_id" => $webform->id()];
    if ($leadSource !== "" && method_exists($paragraph, "getEntityTypeId") && method_exists($paragraph, "id")) {
      $values["entity_type"] = $paragraph->getEntityTypeId();
      $values["entity_id"] = $paragraph->id();
    }
    $submission = $this->webformSubmissionStorage->create($values);
    $data = [
      "language" => $langcode,
      "page_url" => $this->pageContextResolver->currentPageUrl(),
    ];
    if ($leadSource === "") {
      $data["source"] = $fallbackSource;
    }
    $submission->setData($data);
    return $submission;
  }

  private function prepareLeadForm(array $form, string $webformId, string $langcode, string $source = ""): array {
    indart_site_normalize_lead_webform_form($form, $webformId, $langcode, $source);
    return $form;
  }

  /**
   * Execute a callback with configured content language overrides.
   *
   * @param callable(): array<string, mixed> $callback
   *   Builder callback.
   *
   * @return array<string, mixed>
   *   Callback result.
   */
  private function withConfigLanguage(string $langcode, callable $callback): array {
    $originalOverride = $this->languageManager->getConfigOverrideLanguage();
    $language = $this->languageManager->getLanguage($langcode);
    if ($language) {
      $this->languageManager->setConfigOverrideLanguage($language);
    }
    try {
      return $callback();
    }
    finally {
      $this->languageManager->setConfigOverrideLanguage($originalOverride);
    }
  }

}
