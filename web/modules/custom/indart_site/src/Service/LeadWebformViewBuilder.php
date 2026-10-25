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

    return $this->withConfigLanguage($langcode, function () use ($webform, $langcode, $source): array {
      $submission = $this->webformSubmissionStorage->create([
        "webform_id" => $webform->id(),
      ]);
      $submission->setData([
        "language" => $langcode,
        "page_url" => $this->pageContextResolver->currentPageUrl(),
        "source" => $source,
      ]);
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

    return $this->withConfigLanguage($langcode, function () use ($webform, $langcode, $source): array {
      $submission = $this->webformSubmissionStorage->create([
        "webform_id" => $webform->id(),
      ]);
      $submission->setData([
        "language" => $langcode,
        "page_url" => $this->pageContextResolver->currentPageUrl(),
        "source" => $source,
      ]);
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
  private function prepareLeadForm(array $form, string $webformId, string $langcode, string $source = ""): array {
    $form["#attributes"]["class"] = array_merge($form["#attributes"]["class"] ?? [], ["lf", "calc-form"]);
    $form["#attributes"]["data-lead-form"] = $webformId;
    $elements =& $form;
    if (isset($form["elements"]) && is_array($form["elements"])) {
      $elements =& $form["elements"];
    }

    if (isset($elements["name"]) && is_array($elements["name"])) {
      $elements["name"]["#wrapper_attributes"]["class"] = array_merge($elements["name"]["#wrapper_attributes"]["class"] ?? [], ["lf__row"]);
      $elements["name"]["#attributes"]["class"] = array_merge($elements["name"]["#attributes"]["class"] ?? [], ["lf__input"]);
      if ($webformId === "contact" && $langcode === "ru") {
        $elements["name"]["#title"] = "Имя";
      }
    }
    if (isset($elements["phone"]) && is_array($elements["phone"])) {
      $elements["phone"]["#wrapper_attributes"]["class"] = array_merge($elements["phone"]["#wrapper_attributes"]["class"] ?? [], ["lf__row"]);
      $elements["phone"]["#attributes"]["class"] = array_merge($elements["phone"]["#attributes"]["class"] ?? [], ["lf__input"]);
      if ($webformId === "contact") {
        if ($langcode === "ru") {
          $elements["phone"]["#title"] = "Телефон";
        }
        $elements["phone"]["#attributes"]["placeholder"] = "+373 ___ __ ___";
      }
    }

    if ($webformId === "contact" && isset($elements["name"], $elements["phone"]) && is_array($elements["name"]) && is_array($elements["phone"])) {
      $elements["name"]["#prefix"] = ($elements["name"]["#prefix"] ?? "") . '<div class="lf__grid2">';
      $elements["phone"]["#suffix"] = ($elements["phone"]["#suffix"] ?? "") . "</div>";
    }
    if (isset($elements["message"]) && is_array($elements["message"])) {
      $elements["message"]["#wrapper_attributes"]["class"] = array_merge($elements["message"]["#wrapper_attributes"]["class"] ?? [], ["lf__row"]);
      if (in_array($webformId, ["calcul_pret", "comanda"], TRUE)) {
        $elements["message"]["#title"] = $langcode === "ru" ? "Краткое описание" : "Scurtă descriere";
      }
      $elements["message"]["#attributes"]["class"] = array_merge($elements["message"]["#attributes"]["class"] ?? [], ["lf__input"]);
      if (in_array($webformId, ["calcul_pret", "comanda"], TRUE)) {
        $elements["message"]["#attributes"]["placeholder"] = $langcode === "ru"
          ? "Размеры, материалы, желаемые сроки…"
          : "Dimensiuni, materiale, termen dorit…";
      }
      if ($webformId === "contact") {
        $elements["message"]["#title"] = $langcode === "ru" ? "Сообщение" : "Mesaj";
        $elements["message"]["#attributes"]["placeholder"] = $langcode === "ru"
          ? "Чем можем вам помочь?"
          : "Cu ce vă putem ajuta?";
      }
    }

    if (isset($elements["category"]) && is_array($elements["category"])) {
      $elements["category"]["#wrapper_attributes"]["class"] = array_merge($elements["category"]["#wrapper_attributes"]["class"] ?? [], ["lf__row", "lf__row--chips"]);
      $elements["category"]["#attributes"]["class"] = array_merge($elements["category"]["#attributes"]["class"] ?? [], ["lf__chips"]);
      $elements["category"]["#title"] = $langcode === "ru" ? "Что вы хотите заказать?" : "Ce doriți să comandați?";
      $elements["category"]["#title_display"] = "before";
    }

    if (isset($elements["company_website"]) && is_array($elements["company_website"])) {
      $elements["company_website"]["#title"] = "";
      $elements["company_website"]["#title_display"] = "invisible";
      $elements["company_website"]["#wrapper_attributes"] = array_merge(
        $elements["company_website"]["#wrapper_attributes"] ?? [],
        [
          "class" => array_merge($elements["company_website"]["#wrapper_attributes"]["class"] ?? [], ["visually-hidden", "indart-hp"]),
          "aria-hidden" => "true",
          "hidden" => "hidden",
        ]
      );
      $elements["company_website"]["#attributes"] = array_merge(
        $elements["company_website"]["#attributes"] ?? [],
        [
          "autocomplete" => "off",
          "tabindex" => "-1",
          "aria-hidden" => "true",
        ]
      );
      $elements["company_website"]["#weight"] = 999;
    }

    if (isset($elements["attachment"]) && is_array($elements["attachment"])) {
      $dropLabel = $langcode === "ru" ? "Загрузите файл" : "Încarcă fișierul";
      $dropHint = $langcode === "ru" ? "JPG, PNG, PDF, DWG · макс. 20 MB" : "JPG, PNG, PDF, DWG · max. 20 MB";
      $closeLabel = $langcode === "ru" ? "Удалить файл" : "Elimină fișierul";
      $fieldLabel = $langcode === "ru" ? "эскиз или фото" : "Schiță sau fotografie";
      $elements["attachment"]["#title"] = $fieldLabel;
      $elements["attachment"]["#title_display"] = "invisible";
      $elements["attachment"]["#upload_button_label"] = $dropLabel;
      $elements["attachment"]["#description"] = "";
      $elements["attachment"]["#prefix"] = '<div class="lf__row lf__row--upload"><span class="lf__label lf__label--upload">' . $fieldLabel . '</span><div class="lf__drop"><span><b>' . $dropLabel . '</b><small>' . $dropHint . '</small></span>';
      $elements["attachment"]["#suffix"] = '</div><div class="lf__file" aria-live="polite"><span class="upload__name"></span><span class="lf__file-clear" role="button" tabindex="0" aria-label="' . $closeLabel . '">×</span></div></div>';
    }

    if ($source !== "" && isset($elements["source"]) && is_array($elements["source"])) {
      $elements["source"]["#default_value"] = $source;
      $elements["source"]["#value"] = $source;
    }
    if (isset($elements["page_url"]) && is_array($elements["page_url"])) {
      $pageUrl = $this->pageContextResolver->currentPageUrl();
      $elements["page_url"]["#default_value"] = $pageUrl;
      $elements["page_url"]["#value"] = $pageUrl;
    }
    if (isset($elements["consent"]) && is_array($elements["consent"])) {
      $elements["consent"]["#wrapper_attributes"]["class"] = array_merge($elements["consent"]["#wrapper_attributes"]["class"] ?? [], ["lf__row", "lf__consent-wrap"]);
      if ($webformId === "contact" && $langcode === "ru") {
        $elements["consent"]["#title"] = 'Согласен(на) с обработкой персональных данных согласно <a href="/ru/politika-konfidencialnosti">политике конфиденциальности</a>.';
      }
    }

    if (isset($elements["actions"]["submit"]) && is_array($elements["actions"]["submit"])) {
      $elements["actions"]["submit"]["#attributes"]["class"] = array_merge($elements["actions"]["submit"]["#attributes"]["class"] ?? [], ["lf__submit"]);
    }
    if (isset($form["actions"]["submit"]) && is_array($form["actions"]["submit"])) {
      $form["actions"]["submit"]["#attributes"]["class"] = array_merge($form["actions"]["submit"]["#attributes"]["class"] ?? [], ["lf__submit"]);
    }
    if ($webformId === "contact") {
      $form["#attributes"]["class"] = array_merge($form["#attributes"]["class"] ?? [], ["lf--contact"]);
      if (isset($elements["actions"]["submit"]) && is_array($elements["actions"]["submit"])) {
        $elements["actions"]["submit"]["#value"] = $langcode === "ru" ? "Отправить сообщение" : "Trimite mesajul";
      }
      if (isset($form["actions"]["submit"]) && is_array($form["actions"]["submit"])) {
        $form["actions"]["submit"]["#value"] = $langcode === "ru" ? "Отправить сообщение" : "Trimite mesajul";
      }
      if (isset($elements["name"]) && is_array($elements["name"])) {
        $elements["name"]["#wrapper_attributes"]["class"] = array_merge($elements["name"]["#wrapper_attributes"]["class"] ?? [], ["js-form-item-name"]);
      }
      if (isset($elements["phone"]) && is_array($elements["phone"])) {
        $elements["phone"]["#wrapper_attributes"]["class"] = array_merge($elements["phone"]["#wrapper_attributes"]["class"] ?? [], ["js-form-item-phone"]);
      }
    }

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
