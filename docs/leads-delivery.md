# Product Leads Delivery (`comanda`)

## Flow

- `webform` submission (`comanda`) is stored in Drupal first.
- `indart_site_webform_submission_presave()` sanitizes payload server-side:
  - accepts client-side `variant_id`, `page_url`, `language`
  - resolves trusted `product`, `variant_name`, `erp_item_code`, `price` from `paragraph.product_variant`
  - ignores any client-provided `price` / `erp_item_code` spoofing
- `indart_site_webform_submission_insert()` enqueues payload to `indart_site_softxerp_lead`.
- Queue worker `SoftxErpLeadQueueWorker` sends the payload to softxERP endpoint.

## Safety Rules

- Missing ERP endpoint (`indart_site.settings: erp.endpoint_url`) => `SuspendQueueException`; item stays in queue.
- Transport error / timeout / non-2xx ERP response => `RequeueException`; item stays in queue.
- Queue item is deleted only after a successful ERP 2xx response.
- ERP logs are written to logger channel `indart_erp` with submission id.

## Email Fallback

- Webform handler `manager_notification` sends manager email notifications to addresses from `indart_site.settings: emails`.
- The handler is synced by `indart_site_sync_comanda_email_handler()` and refreshed whenever site settings are saved.

## Retention

- `webform.webform.comanda` uses:
  - `settings.purge: days`
  - `settings.purge_days: 180`
- Submissions older than 180 days are purged by Webform's retention workflow.
