<?php

declare(strict_types=1);

namespace Drupal\indart_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSV of leads. The IP address is not included.
 */
final class LeadsController extends ControllerBase {

  /**
   * Download the lead list.
   */
  public function csv(): Response {
    $storage = $this->entityTypeManager()->getStorage('webform_submission');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->execute();
    $lines = ["data,formular,sursa,nume,telefon,produs,stare"];
    foreach ($storage->loadMultiple($ids) as $submission) {
      if (!$submission instanceof WebformSubmissionInterface) {
        continue;
      }
      $data = $submission->getData();
      $product = trim((string) ($data['product'] ?? ''));
      $variant = trim((string) ($data['variant'] ?? $data['variant_name'] ?? ''));
      $lines[] = implode(',', array_map(
        $this->csvCell(...),
        [
          date('Y-m-d H:i', (int) $submission->getCreatedTime()),
          $submission->getWebform()->label(),
          (string) ($data['page_url'] ?? ''),
          (string) ($data['name'] ?? ''),
          (string) ($data['phone'] ?? ''),
          trim($product . ($variant !== '' ? ' / ' . $variant : '')),
          $submission->hasField('indart_lead_status') ? (string) $submission->get('indart_lead_status')->value : 'new',
        ],
      ));
    }
    return new Response(implode("\n", $lines) . "\n", 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="leaduri.csv"',
    ]);
  }

  /**
   * One CSV cell.
   */
  private function csvCell(string $value): string {
    return '"' . str_replace('"', '""', $value) . '"';
  }

}
