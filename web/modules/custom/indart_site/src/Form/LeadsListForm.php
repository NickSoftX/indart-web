<?php

declare(strict_types=1);

namespace Drupal\indart_site\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Lead list for the editor. The visitor IP is not shown.
 */
final class LeadsListForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'indart_leads_list';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $request = $this->getRequest();
    $form['filters'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ds-leads-filters']],
    ];
    $form['filters']['webform'] = [
      '#type' => 'select',
      '#title' => $this->t('Formularul', [], ['context' => 'indart']),
      '#options' => ['' => $this->t('Toate', [], ['context' => 'indart'])] + $this->webformOptions(),
      '#default_value' => (string) $request->query->get('webform', ''),
    ];
    $form['filters']['from'] = [
      '#type' => 'date',
      '#title' => $this->t('De la', [], ['context' => 'indart']),
      '#default_value' => (string) $request->query->get('from', ''),
    ];
    $form['filters']['to'] = [
      '#type' => 'date',
      '#title' => $this->t('Până la', [], ['context' => 'indart']),
      '#default_value' => (string) $request->query->get('to', ''),
    ];
    $form['filters']['apply'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filtrează', [], ['context' => 'indart']),
      '#submit' => ['::applyFilters'],
      '#limit_validation_errors' => [],
    ];
    $form['export'] = [
      '#type' => 'link',
      '#title' => $this->t('Export CSV', [], ['context' => 'indart']),
      '#url' => Url::fromRoute('indart_site.leads_csv', [], ['query' => $request->query->all()]),
    ];

    $header = [
      $this->t('Data', [], ['context' => 'indart']),
      $this->t('Formularul', [], ['context' => 'indart']),
      $this->t('Sursa', [], ['context' => 'indart']),
      $this->t('Nume', [], ['context' => 'indart']),
      $this->t('Telefon', [], ['context' => 'indart']),
      $this->t('Produs sau variantă', [], ['context' => 'indart']),
      $this->t('Stare', [], ['context' => 'indart']),
    ];
    $options = [
      'new' => $this->t('Nou', [], ['context' => 'indart']),
      'progress' => $this->t('În lucru', [], ['context' => 'indart']),
    ];
    $rows = [];
    foreach ($this->submissions() as $submission) {
      $data = $submission->getData();
      $product = trim((string) ($data['product'] ?? ''));
      $variant = trim((string) ($data['variant'] ?? $data['variant_name'] ?? ''));
      $sid = (string) $submission->id();
      $rows[$sid] = [
        date('Y-m-d H:i', (int) $submission->getCreatedTime()),
        $submission->getWebform()->label(),
        (string) ($data['page_url'] ?? ''),
        (string) ($data['name'] ?? ''),
        (string) ($data['phone'] ?? ''),
        trim($product . ($variant !== '' ? ' / ' . $variant : '')),
        [
          'data' => [
            '#type' => 'select',
            '#options' => $options,
            '#default_value' => $submission->get('indart_lead_status')->value ?: 'new',
            '#parents' => ['status', $sid],
          ],
        ],
      ];
    }
    $form['leads'] = [
      '#type' => 'tableselect',
      '#header' => $header,
      '#options' => $rows,
      '#empty' => $this->t('Niciun lead.', [], ['context' => 'indart']),
      '#js_select' => FALSE,
    ];
    $form['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Salvează stările', [], ['context' => 'indart']),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager()->getStorage('webform_submission');
    foreach ((array) $form_state->getValue('status') as $sid => $status) {
      $submission = $storage->load($sid);
      if ($submission instanceof WebformSubmissionInterface && $submission->hasField('indart_lead_status')) {
        $submission->set('indart_lead_status', (string) $status);
        $submission->save();
      }
    }
    $this->messenger()->addStatus($this->t('Stările au fost salvate.', [], ['context' => 'indart']));
  }

  /**
   * Applies the filters by redirecting with the query.
   */
  public function applyFilters(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('indart_site.leads', [], [
      'query' => array_filter([
        'webform' => (string) $form_state->getValue('webform'),
        'from' => (string) $form_state->getValue('from'),
        'to' => (string) $form_state->getValue('to'),
      ]),
    ]);
  }

  /**
   * Webform titles for the filter.
   *
   * @return array<string, string>
   */
  private function webformOptions(): array {
    $options = [];
    foreach ($this->entityTypeManager()->getStorage('webform')->loadMultiple() as $webform) {
      $options[$webform->id()] = $webform->label();
    }
    return $options;
  }

  /**
   * Submissions matching the request filters.
   *
   * @return \Drupal\webform\WebformSubmissionInterface[]
   */
  private function submissions(): array {
    $request = $this->getRequest();
    $query = $this->entityTypeManager()->getStorage('webform_submission')->getQuery()->accessCheck(FALSE);
    $webform = (string) $request->query->get('webform', '');
    if ($webform !== '') {
      $query->condition('webform_id', $webform);
    }
    $from = (string) $request->query->get('from', '');
    if ($from !== '') {
      $query->condition('created', strtotime($from . ' 00:00:00'), '>=');
    }
    $to = (string) $request->query->get('to', '');
    if ($to !== '') {
      $query->condition('created', strtotime($to . ' 23:59:59'), '<=');
    }
    $query->sort('created', 'DESC');
    $query->range(0, 200);
    $submissions = $this->entityTypeManager()->getStorage('webform_submission')->loadMultiple($query->execute());
    return array_filter($submissions, static fn ($submission): bool => $submission instanceof WebformSubmissionInterface);
  }

  /**
   * The entity type manager.
   */
  private function entityTypeManager(): \Drupal\Core\Entity\EntityTypeManagerInterface {
    return \Drupal::entityTypeManager();
  }

}
