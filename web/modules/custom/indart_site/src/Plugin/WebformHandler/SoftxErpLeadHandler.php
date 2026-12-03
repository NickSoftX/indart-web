<?php

declare(strict_types=1);

namespace Drupal\indart_site\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Queue lead submissions for softxERP delivery.
 *
 * @WebformHandler(
 *   id = "indart_softxerp_lead",
 *   label = @Translation("INDART softxERP lead queue"),
 *   category = @Translation("INDART"),
 *   description = @Translation("Sanitizes lead payloads and enqueues them for softxERP delivery."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_IGNORED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 * )
 */
final class SoftxErpLeadHandler extends WebformHandlerBase implements ContainerFactoryPluginInterface {

  /**
   * Allowed categories for "calcul_pret" submissions.
   *
   * @var array<int, string>
   */
  private const ESTIMATE_CATEGORIES = [
    'bucatarie',
    'copii',
    'birou',
    'hol',
    'dulapuri',
    'altceva',
    'unknown',
    'liniara',
    'colt',
    'insula',
  ];

  protected QueueFactory $queueFactory;

  protected LanguageManagerInterface $languageManager;

  protected TimeInterface $time;
  protected LoggerChannelInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->queueFactory = $container->get('queue');
    $instance->languageManager = $container->get('language_manager');
    $instance->time = $container->get('datetime.time');
    $instance->logger = $container->get('logger.factory')->get('indart_site');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'lead_type' => 'order',
      'states' => ['completed'],
      'field_map' => [
        'name' => 'name',
        'phone' => 'phone',
        'message' => 'message',
        'language' => 'language',
        'page_url' => 'page_url',
        'source' => 'source',
        'variant_id' => 'variant_id',
        'fabric' => 'fabric',
        'category' => 'category',
        'attachment' => 'attachment',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['lead_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Lead type'),
      '#options' => [
        'order' => $this->t('Order (comanda)'),
        'estimate' => $this->t('Estimate (calcul_pret)'),
        'contact' => $this->t('Contact'),
      ],
      '#default_value' => $this->configuration['lead_type'] ?? 'order',
      '#required' => TRUE,
    ];

    $form['states'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Submission states'),
      '#description' => $this->t('Only submissions in selected states are queued.'),
      '#options' => [
        'completed' => $this->t('Completed'),
        'updated' => $this->t('Updated'),
      ],
      '#default_value' => $this->configuration['states'] ?? ['completed'],
    ];

    $fieldMap = $this->configuration['field_map'] ?? [];
    $form['field_map'] = [
      '#type' => 'details',
      '#title' => $this->t('Field mapping'),
      '#open' => TRUE,
    ];
    foreach ([
      'name' => $this->t('Name'),
      'phone' => $this->t('Phone'),
      'message' => $this->t('Message'),
      'language' => $this->t('Language'),
      'page_url' => $this->t('Page URL'),
      'source' => $this->t('Source'),
      'variant_id' => $this->t('Variant ID'),
      'fabric' => $this->t('Fabric'),
      'category' => $this->t('Category'),
      'attachment' => $this->t('Attachment'),
    ] as $target => $label) {
      $form['field_map'][$target] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#default_value' => (string) ($fieldMap[$target] ?? $target),
      ];
    }

    return $this->setSettingsParents($form);
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);

    $states = array_values(array_filter((array) $form_state->getValue('states', [])));
    $fieldMap = [];
    foreach ([
      'name',
      'phone',
      'message',
      'language',
      'page_url',
      'source',
      'variant_id',
      'fabric',
      'category',
      'attachment',
    ] as $target) {
      $fieldMap[$target] = trim((string) $form_state->getValue($target, $target));
    }

    $this->configuration['lead_type'] = (string) $form_state->getValue('lead_type');
    $this->configuration['states'] = $states === [] ? ['completed'] : $states;
    $this->configuration['field_map'] = $fieldMap;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE): void {
    if ($update && !in_array('updated', $this->configuration['states'] ?? [], TRUE)) {
      return;
    }
    if (!$update && !in_array('completed', $this->configuration['states'] ?? [], TRUE)) {
      return;
    }
    if ($webform_submission->getState() !== WebformSubmissionInterface::STATE_COMPLETED) {
      return;
    }

    $leadType = (string) ($this->configuration['lead_type'] ?? 'order');
    $data = (array) $webform_submission->getData();
    $langcode = trim((string) $this->mappedValue($data, 'language', $this->languageManager->getCurrentLanguage()->getId()));
    $payload = $this->sanitizePayload($leadType, $data, $langcode, $webform_submission);

    $this->queueFactory->get('indart_site_softxerp_lead')->createItem([
      'sid' => (int) $webform_submission->id(),
      'webform_id' => $webform_submission->getWebform()->id(),
      'lead_type' => $leadType,
      'data' => $payload,
      'created' => $this->time->getRequestTime(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(WebformSubmissionInterface $webform_submission): void {
    $leadType = (string) ($this->configuration['lead_type'] ?? 'order');
    if ($leadType !== 'order') {
      return;
    }
    $data = (array) $webform_submission->getData();
    $langcode = trim((string) $this->mappedValue($data, 'language', $this->languageManager->getCurrentLanguage()->getId()));
    $sourceNode = $this->resolveSourceProductNode($webform_submission);
    $variantId = (int) $this->mappedValue($data, 'variant_id', 0);
    $resolved = $this->resolveVariantPayload($variantId, $langcode, $sourceNode, (int) $webform_submission->id());
    $resolvedFabric = $this->resolveFabricLabel(
      $sourceNode,
      $langcode,
      trim((string) $this->mappedValue($data, 'fabric', '')),
      (int) $webform_submission->id()
    );

    $data['variant_id'] = $resolved['variant_id'];
    $data['variant_name'] = $resolved['variant_name'];
    $data['dimensions'] = $resolved['dimensions'];
    $data['erp_item_code'] = $resolved['erp_item_code'];
    $data['price'] = $resolved['price'];
    $data['fabric'] = $resolvedFabric;

    $productSummary = array_values(array_filter([
      trim((string) ($resolved['product'] ?? '')),
      trim((string) ($resolved['variant_name'] ?? '')),
      trim((string) $resolvedFabric),
      $resolved['price'] !== '' ? (string) $this->t('@amount lei', ['@amount' => $resolved['price']], ['context' => 'indart', 'langcode' => $langcode]) : '',
    ], static fn(string $value): bool => $value !== ''));
    if ($productSummary !== []) {
      $data['product'] = implode(' · ', $productSummary);
    }

    $webform_submission->setData($data);
  }

  /**
   * Build sanitized payload per lead type.
   *
   * @param string $leadType
   *   Handler lead type.
   * @param array<string, mixed> $data
   *   Submission data.
   * @param string $langcode
   *   Submission language.
   *
   * @return array<string, mixed>
   *   Sanitized queue payload.
   */
  private function sanitizePayload(string $leadType, array $data, string $langcode, WebformSubmissionInterface $submission): array {
    return match ($leadType) {
      'estimate' => $this->sanitizeEstimatePayload($data, $langcode),
      'contact' => $this->sanitizeContactPayload($data, $langcode),
      default => $this->sanitizeOrderPayload($data, $langcode, $submission),
    };
  }

  /**
   * Sanitize order payload.
   *
   * @param array<string, mixed> $data
   *   Raw submission data.
   * @param string $langcode
   *   Submission language.
   *
   * @return array<string, mixed>
   *   Trusted queue payload.
   */
  private function sanitizeOrderPayload(array $data, string $langcode, WebformSubmissionInterface $submission): array {
    $variantId = (int) $this->mappedValue($data, 'variant_id', 0);
    $sourceNode = $this->resolveSourceProductNode($submission);
    $resolved = $this->resolveVariantPayload($variantId, $langcode, $sourceNode, (int) $submission->id());
    $pageUrl = $this->sourcePageUrl($sourceNode, $langcode);
    $fabric = $this->resolveFabricLabel($sourceNode, $langcode, trim((string) $this->mappedValue($data, 'fabric', '')), (int) $submission->id());

    return [
      'name' => trim((string) $this->mappedValue($data, 'name', '')),
      'phone' => trim((string) $this->mappedValue($data, 'phone', '')),
      'message' => trim((string) $this->mappedValue($data, 'message', '')),
      'language' => $langcode,
      'page_url' => $pageUrl,
      'source' => $this->resolveLeadSource($pageUrl),
      'variant_id' => $resolved['variant_id'],
      'product' => $resolved['product'],
      'variant_name' => $resolved['variant_name'],
      'dimensions' => $resolved['dimensions'],
      'erp_item_code' => $resolved['erp_item_code'],
      'price' => $resolved['price'],
      'fabric' => $fabric,
    ];
  }

  /**
   * Sanitize estimate payload.
   *
   * @param array<string, mixed> $data
   *   Raw submission data.
   * @param string $langcode
   *   Submission language.
   *
   * @return array<string, mixed>
   *   Trusted queue payload.
   */
  private function sanitizeEstimatePayload(array $data, string $langcode): array {
    $categoryValues = $this->mappedValue($data, 'category', []);
    if (!is_array($categoryValues)) {
      $categoryValues = $categoryValues !== '' ? [(string) $categoryValues] : [];
    }
    $categoryValues = array_values(array_filter(array_map(
      static fn(string $value): string => trim($value),
      $categoryValues
    ), static fn(string $value): bool => in_array($value, self::ESTIMATE_CATEGORIES, TRUE)));

    $source = trim((string) $this->mappedValue($data, 'source', ''));
    $attachmentValue = $this->mappedValue($data, 'attachment', NULL);
    $fileId = 0;
    if (is_array($attachmentValue)) {
      $fileId = (int) (reset($attachmentValue) ?: 0);
    }
    else {
      $fileId = (int) $attachmentValue;
    }
    $fileStorage = $this->entityTypeManager->getStorage('file');
    $file = $fileId > 0 ? $fileStorage->load($fileId) : NULL;
    $privateUri = '';
    $privateLink = '';
    if ($file && str_starts_with((string) $file->getFileUri(), 'private://')) {
      $privateUri = (string) $file->getFileUri();
      $privateLink = Url::fromRoute('system.private_file_download', [
        'filepath' => substr($privateUri, 10),
      ], ['absolute' => TRUE])->toString();
    }

    return [
      'name' => trim((string) $this->mappedValue($data, 'name', '')),
      'phone' => trim((string) $this->mappedValue($data, 'phone', '')),
      'category' => $categoryValues,
      'message' => trim((string) $this->mappedValue($data, 'message', '')),
      'attachment' => $fileId > 0 ? [$fileId] : [],
      'attachment_filename' => $file ? $file->getFilename() : '',
      'attachment_private_uri' => $privateUri,
      'attachment_private_link' => $privateLink,
      'language' => $langcode,
      'page_url' => trim((string) $this->mappedValue($data, 'page_url', '')),
      'source' => $source,
      'dimensions' => trim((string) $this->mappedValue($data, 'dimensions', '')),
    ];
  }

  /**
   * Sanitize contact payload.
   *
   * @param array<string, mixed> $data
   *   Raw submission data.
   * @param string $langcode
   *   Submission language.
   *
   * @return array<string, mixed>
   *   Trusted queue payload.
   */
  private function sanitizeContactPayload(array $data, string $langcode): array {
    $pageUrl = trim((string) $this->mappedValue($data, 'page_url', ''));
    $source = trim((string) $this->mappedValue($data, 'source', ''));
    if ($source === '') {
      $source = $this->resolveLeadSource($pageUrl);
    }
    if ($source === '') {
      $source = 'contacte';
    }

    return [
      'name' => trim((string) $this->mappedValue($data, 'name', '')),
      'phone' => trim((string) $this->mappedValue($data, 'phone', '')),
      'message' => trim((string) $this->mappedValue($data, 'message', '')),
      'language' => $langcode,
      'page_url' => $pageUrl,
      'source' => $source,
      'subject' => trim((string) $this->mappedValue($data, 'subject', '')),
      'lead_type' => 'contact',
    ];
  }

  /**
   * Absolute canonical URL of the source product node.
   */
  private function sourcePageUrl(?NodeInterface $sourceNode, string $langcode): string {
    if (!$sourceNode instanceof NodeInterface) {
      return "";
    }
    if ($sourceNode->hasTranslation($langcode)) {
      $sourceNode = $sourceNode->getTranslation($langcode);
    }
    return $sourceNode->toUrl('canonical', ['absolute' => TRUE])->toString();
  }

  /**
   * Resolve trusted product+variant payload.
   *
   * @return array{variant_id: string, product: string, variant_name: string, dimensions: string, erp_item_code: string, price: string}
   *   Trusted values.
   */
  private function resolveVariantPayload(int $variantId, string $langcode, ?NodeInterface $sourceNode, int $submissionId): array {
    $empty = [
      'variant_id' => '',
      'product' => '',
      'variant_name' => '',
      'dimensions' => '',
      'erp_item_code' => '',
      'price' => '',
    ];
    if ($variantId <= 0) {
      return $empty;
    }

    /** @var \Drupal\paragraphs\ParagraphInterface|null $variant */
    $variant = $this->entityTypeManager->getStorage('paragraph')->load($variantId);
    if (!$variant || $variant->bundle() !== 'product_variant') {
      return $empty;
    }
    if ($variant->hasTranslation($langcode)) {
      $variant = $variant->getTranslation($langcode);
    }

    $ids = $this->entityTypeManager->getStorage('node')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'product')
      ->condition('field_variants.target_id', $variantId)
      ->range(0, 1)
      ->execute();
    /** @var \Drupal\node\NodeInterface|null $product */
    $product = $ids ? $this->entityTypeManager->getStorage('node')->load((int) reset($ids)) : NULL;
    if ($sourceNode instanceof NodeInterface) {
      $allowedVariantIds = [];
      if ($sourceNode->hasField('field_variants') && !$sourceNode->get('field_variants')->isEmpty()) {
        $allowedVariantIds = array_map(static fn(array $item): int => (int) ($item['target_id'] ?? 0), $sourceNode->get('field_variants')->getValue());
      }
      if (!in_array($variantId, $allowedVariantIds, TRUE)) {
        $this->logger->warning('Lead submission @sid ignored variant @variant because it does not belong to source product @nid.', [
          '@sid' => $submissionId,
          '@variant' => $variantId,
          '@nid' => (int) $sourceNode->id(),
        ]);
        return $empty;
      }
      $product = $sourceNode;
    }
    if ($product instanceof NodeInterface && $product->hasTranslation($langcode)) {
      $product = $product->getTranslation($langcode);
    }

    $priceRaw = str_replace(',', '.', trim((string) ($variant->get('field_price')->value ?? '')));
    $price = (float) preg_replace('/[^0-9.\-]/', '', $priceRaw);

    return [
      'variant_id' => (string) $variantId,
      'product' => $product instanceof NodeInterface ? (string) $product->label() : '',
      'variant_name' => trim((string) ($variant->get('field_name')->value ?? '')),
      'dimensions' => trim((string) ($variant->get('field_dimensions')->value ?? '')),
      'erp_item_code' => trim((string) ($variant->get('field_erp_item_code')->value ?? '')),
      'price' => $price > 0 ? number_format($price, 2, '.', '') : '',
    ];
  }

  /**
   * Resolve source product node from webform source entity.
   */
  private function resolveSourceProductNode(WebformSubmissionInterface $submission): ?NodeInterface {
    $source = method_exists($submission, 'getSourceEntity') ? $submission->getSourceEntity() : NULL;
    if ($source instanceof NodeInterface && $source->bundle() === 'product') {
      return $source->getUntranslated();
    }
    return NULL;
  }

  /**
   * Resolve trusted fabric label from product collections.
   */
  private function resolveFabricLabel(?NodeInterface $sourceNode, string $langcode, string $submittedLabel, int $submissionId): string {
    $submittedLabel = trim($submittedLabel);
    if (!$sourceNode instanceof NodeInterface || $submittedLabel === '') {
      return $submittedLabel;
    }
    if (!$sourceNode->hasField('field_fabric_collections') || $sourceNode->get('field_fabric_collections')->isEmpty()) {
      return $submittedLabel;
    }

    $matchKey = mb_strtolower($submittedLabel);
    foreach ($sourceNode->get('field_fabric_collections')->referencedEntities() as $collection) {
      if (!$collection instanceof TermInterface) {
        continue;
      }
      $collection = $collection->hasTranslation($langcode) ? $collection->getTranslation($langcode) : $collection;
      $collectionName = trim((string) $collection->label());
      $collectionKey = mb_strtolower($collectionName);
      if (!$collection->hasField('field_swatches') || $collection->get('field_swatches')->isEmpty()) {
        continue;
      }
      foreach ($collection->get('field_swatches')->referencedEntities() as $swatch) {
        if (!$swatch instanceof ParagraphInterface) {
          continue;
        }
        $swatch = $swatch->hasTranslation($langcode) ? $swatch->getTranslation($langcode) : $swatch;
        $label = trim((string) ($swatch->get('field_name')->value ?? ''));
        if ($label === '') {
          continue;
        }
        $labelKey = mb_strtolower($label);
        $fullKey = trim($collectionKey . ' ' . $labelKey);
        if ($labelKey === $matchKey || $fullKey === $matchKey) {
          return $label;
        }
      }
    }

    $this->logger->warning('Lead submission @sid sent unknown fabric label "@fabric" for source product @nid.', [
      '@sid' => $submissionId,
      '@fabric' => $submittedLabel,
      '@nid' => (int) $sourceNode->id(),
    ]);
    return '';
  }

  /**
   * Resolve source slug from page URL.
   */
  private function resolveLeadSource(string $pageUrl): string {
    $path = trim((string) parse_url($pageUrl, PHP_URL_PATH), '/');
    if ($path === '') {
      return '';
    }
    if (str_starts_with($path, 'ru/')) {
      $path = substr($path, 3);
    }
    return trim($path, '/');
  }

  /**
   * Read mapped value from submission data.
   *
   * @param array<string, mixed> $data
   *   Submission data.
   * @param string $target
   *   Target payload key.
   * @param mixed $default
   *   Default value.
   */
  private function mappedValue(array $data, string $target, mixed $default): mixed {
    $source = trim((string) ($this->configuration['field_map'][$target] ?? $target));
    if ($source === '') {
      return $default;
    }
    return $data[$source] ?? $default;
  }

}
