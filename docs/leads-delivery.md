# Product Leads Delivery (`comanda`)

## Flow

- `webform` submission (`comanda`) is stored in Drupal first.
- `indart_softxerp_lead` Webform handler sanitizes payload server-side:
  - accepts client-side `variant_id`, `page_url`, `language`
  - resolves trusted `product`, `variant_name`, `erp_item_code`, `price` from `paragraph.product_variant`
  - ignores any client-provided `price` / `erp_item_code` spoofing
- The same handler enqueues payload to `indart_site_softxerp_lead`.
- Queue worker `SoftxErpLeadQueueWorker` sends the payload to softxERP endpoint.

## Safety Rules

- Missing ERP endpoint (`indart_site.settings: erp.endpoint_url`) => `SuspendQueueException`; item stays in queue.
- Transport error / timeout / non-2xx ERP response => `RequeueException`; item stays in queue.
- Queue item is deleted only after a successful ERP 2xx response.
- ERP logs are written to logger channel `indart_erp` with submission id.

## Email Fallback

- Webform handler `manager_notification` is config-driven (`webform.webform.comanda.yml`) and sends manager notifications.
- `to_mail` uses token `[indart:manager_emails]`, resolved from `indart_site.settings: manager_emails`.

## Retention

- `webform.webform.comanda` uses:
  - `settings.purge: days`
  - `settings.purge_days: 180`
- Submissions older than 180 days are purged by Webform's retention workflow.
