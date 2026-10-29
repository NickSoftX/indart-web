# Demo catalog — conținut corectat

Generat din `web/modules/custom/indart_demo/demo/products.yml` + `demo/media-subjects.yml` prin `drush indart:demo-generate`. Marcaj: `field_is_demo` + `field_demo_key`. Inventar vizual: `docs/qa/media-inventory.md`.

Comenzi:

- `ddev drush indart:demo-generate` — idempotent (a doua rulare: 0 created / 20 updated / 0 pruned)
- `ddev drush indart:demo-remove` — lasă doar Venezia, Pat Z, Dulap Basic

Nu rula `demo-remove` pe mediul de prezentare dacă vrei catalogul plin.

## Verificare (2026-10-29)

- Generate ×2: **0 duplicate**. 23 produse total = 3 reale + 20 demo.
- `ddev drush cr` + `ddev drush image:flush --all`.
- Pathauto produs: `[node:field_category:entity:url:path]/[node:title]` (același pattern RO+RU). `update_action: 2` (alias nou + 301 de la cel vechi).
- `/catalog/mobilier-tapitat/venezia` → 301 → `/catalog/mobilier-tapitat/paturi-tapitate/venezia`
- `/catalog/mobilier-tapitat/mia` → 301 → `/catalog/mobilier-tapitat/paturi-tapitate/mia`
- `/catalog/paturi/pat-z` → 301 → `/catalog/dormitor/paturi/pat-z`
- `/ru/catalog/spalnya/krovat-z` → 301 → `/ru/catalog/spalnya/krovati/krovat-z`
- Specs din YAML, complete, unice (Mia ≠ Kubo; fără click-clack pe paturi). Dimensiuni aliniate cu variantele. Valori multiple: `1600 × 2000 / 1800 × 2000 mm`.
- Tapițerie (`field_fabric_collections`) doar pe paturi/set; dulap / living / birou / comercial = 0.
- Alt pe imagini = titlul produsului, nu alt-ul sursă.
- Video: doar Venezia.

## Categorii ascunse / goale

Taburile copil cu 0 produse sunt omise (rămâne Toate/Все). Pagina termenului există, dar e goală („În curând…” doar dacă categoria e complet goală).

| Categorie | Stare | De ce |
| --- | --- | --- |
| Canapele extensibile / lounge / modulare | taburi **ascunse** | 2 poze reale de canapea (mid 1, 42); restul sunt living-uri. Sub minim 3 poze **de produs** → nu inventăm SKU-uri. |
| Saltele | tab **ascuns** | 0 poze de saltea. Wix `11062b_*` = stock interzis. |
| Bucătării | goală, „În curând…” | Aura/Nord erau bucătării puse greșit pe canapele → scoase. CF are multe bucătării, dar nu carduri de catalog. |
| Camera copiilor | goală | poze de cameră copil în portofoliu, nu linie de produs. |
| Hol de intrare | goală | 1 hol (mid 278), sub minim 3. |
| Nova | **scos** | aceeași poză ca Pat Z (mid 377). |
| Milana | **scos** (demo) | aceleași poze turcoaz ca galeria Venezia/Pat Z. Revenim când avem poze proprii. |
| Mobilier tapițat tabs | **ascunse** | un singur subcopil cu produse (Paturi tapițate). Bara Toate/subtab dispare. |

## Poze de cerut de la client

Fără stock Wix (`11062b_*`, `8bb438_*`), fără peisaje, fără stofe ca hero/card.

1. **Canapele** — min. 3 fotografii de produs (hero + 2 unghiuri) per model, ca să apară taburile extensibile/lounge/modulare.
2. **Saltele** — fotografii de produs (nu close-up de stofă). Până atunci tab Saltele rămâne ascuns.
3. **Paturi tapițate (unghiuri)** — Corina, Mia, Kubo, Vellora, Gracia, Lira, Mona Liza, Eliza, Loft, Newday au **1 imagine** (galeria se ascunde sub 2 extra). Galerie 4–6 cere ~2 extra / SKU. **Milana** — poze proprii (nu familia turcoaz Venezia).
4. **Dulapuri** — Dulap Basic: hero din galerie (dulap), stofele mutate în Materiale. Demo: 2 dressing-uri. Lipsește un dulap cu uși glisante fotografiat ca produs.
5. **Home office / comercial** — avem 3 birouri + 1 recepție din portofoliu. Pentru mai multe SKU-uri: birouri, mese meeting, bar Horeca, fotografiate ca produs (nu living).
6. **Bucătării / copii / hol** — catalogul rămâne „În curând…” până există min. 3 poze de acel tip, de produs.

## Produse (RO + RU) — imagini reale unice

Hero + galerie + interior, fără repetare între vecini de categorie. Subject-ul imaginii = tipul produsului.

### Mobilier tapițat / Paturi tapițate

Taburi: **ascunse** (un singur subcopil cu produse). Gridul de pe `/catalog/mobilier-tapitat` include totuși paturile din copil.

| Produs | Categorie | URL RO | URL RU | Imagini reale |
| --- | --- | --- | --- | ---: |
| Venezia (real) | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/venezia` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/veneciya` | 5 (mid 375 + galerie) |
| Corina | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/corina` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/korina` | 1 |
| Mia | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/mia` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/mia` | 1 |
| Kubo | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/kubo` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/kubo` | 1 |
| Vellora | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/vellora` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/vellora` | 1 |
| Gracia | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/gracia` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/graciya` | 1 |
| Lira | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/lira` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/lira` | 1 |
| Mona Liza | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/mona-liza` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/mona-liza` | 1 |
| Eliza | Paturi tapițate | `/catalog/mobilier-tapitat/paturi-tapitate/eliza` | `/ru/catalog/myagkaya-mebel/myagkie-krovati/eliza` | 1 |

Texte și specs de **pat** (bază, ladă, loc de dormit). Nu canapea.

### Dormitor

| Produs | Sub | URL RO | URL RU | Imagini |
| --- | --- | --- | --- | ---: |
| Pat Z (real) | Paturi | `/catalog/dormitor/paturi/pat-z` | `/ru/catalog/spalnya/krovati/krovat-z` | 1+ (mid 377) |
| Loft | Paturi | `/catalog/dormitor/paturi/loft` | `/ru/catalog/spalnya/krovati/loft` | 1 |
| Newday | Paturi | `/catalog/dormitor/paturi/newday` | `/ru/catalog/spalnya/krovati/nyudey` | 1 |
| Set Alba | Seturi | `/catalog/dormitor/seturi/set-alba` | `/ru/catalog/spalnya/garnitury/garnitur-alba` | 4 |

### Dulapuri

| Produs | URL RO | URL RU | Imagini |
| --- | --- | --- | ---: |
| Dulap Basic (real) | `/catalog/dulapuri/dulap-basic` | `/ru/catalog/shkafy/dulap-basic` | hero dulap din galerie; stofe în Materiale |
| Dressing Loft | `/catalog/dulapuri/dressing-loft` | `/ru/catalog/shkafy/dressing-loft` | 2 |
| Walk-In Atelier | `/catalog/dulapuri/walk-atelier` | `/ru/catalog/shkafy/walk-atelier` | 3 |

### Mobilier living / Home office / Comercial

Doar SKU-uri cu poze `living_tv` / `birou` / `comercial` din portofoliu. Fără paturi sau stofe.

| Produs | Categorie | URL RO | URL RU | Imagini |
| --- | --- | --- | --- | ---: |
| Comoara | Mobilier living | `/catalog/mobilier-living/comoara` | `/ru/catalog/gostinaya/komoda` | 3 |
| Nubo | Mobilier living | `/catalog/mobilier-living/nubo` | `/ru/catalog/gostinaya/nubo` | 3 |
| Linea | Mobilier living | `/catalog/mobilier-living/linea` | `/ru/catalog/gostinaya/linea` | 3 |
| Desk One | Home office | `/catalog/home-office/desk-one` | `/ru/catalog/domashniy-ofis/desk-one` | 3 |
| Arco | Home office | `/catalog/home-office/arco` | `/ru/catalog/domashniy-ofis/arko` | 3 |
| Studio | Home office | `/catalog/home-office/studio` | `/ru/catalog/domashniy-ofis/studio` | 3 |
| Reception L | Mobilier comercial | `/catalog/mobilier-comercial/reception-l` | `/ru/catalog/kommercheskaya-mebel/reception-l` | 3 |

## Specs / prețuri

Specs = overlay YAML, nu clone Venezia. Câmpuri irelevante omise (dulap/birou fără mecanism/umplutură; pat cu bază/ladă).

Prețuri demo, de confirmat. Milana 4 000 / 4 600 din Wix; restul 34 000 / 36 500 pe paturile Wix, living/office/comercial plauzibile atelier MD.

## Imagini — reguli

- Subject pe Media image: vocab `media_subject` (`field_media_subject`). Etichetat vizual, nu după nume. Vezi `docs/qa/media-inventory.md`.
- Produsul ia imagini **doar** din subject-ul lui. Interzis: `11062b_*`, peisaje, `stofa` ca hero/card.
- Stofele rămân în blocul de materiale (copiate de la Venezia) numai la paturi tapițate + set.

## Ordine

`field_weight` pe produs. Listarea: weight ASC, apoi titlu.

## Țesături — o singură sursă

Taxonomie **Colecții țesături** (`fabric_collection`): termen = colecție (nume, Martindale/tip/hidrofugă, număr variante) + mostre `fabric_swatch` (nume nuanță obligatoriu, cod, imagine). Produsul referă termenii (`field_fabric_collections`). `/materiale` = componenta Mercury `fabric_collection_list` (gol = toate colecțiile).

Migrație 2026-10-29: scos duplicatul Allure Light Grey (aceeași imagine de 2 ori) și duplicatul Great mid 221. Nu am inventat nume de culori.

### Nume nuanțe de cerut de la client

Placeholder vizibil **doar în admin** (`nume lipsă`). Front: fallback `{Colecție} · {cod sau 01}` la hover/touch.

| Colecție | Mid | Fișier | Nume acum | De cerut |
| --- | ---: | --- | --- | --- |
| Great | 198 | `362318_c4bc5f1d…` | — | nume nuanță RO + RU |
| Great | 221 | `362318_9f857634…` | — | nume nuanță RO + RU |
| Great | 205 | `362318_72ea3eeb…` | — | nume nuanță RO + RU |
| Great | 200 | `362318_cf020889…` | — | nume nuanță RO + RU |
| Great | 201 | `362318_c54a1679…` | Great Light Grey | confirmare nume RU (acum identic cu RO) |

Allure (5 mostre unice): Light Grey, Beige, Latte, Grey, Graphite — nume OK.

### Poze de mostre lipsă vs. numărul declarat

Proprietățile Wix rămân („15 variante” / „12 variante”). Avem doar fotografiile de mai sus. Nu inventăm nuanțe.

| Colecție | Declarat | Mostre cu poză | Lipsă |
| --- | ---: | ---: | ---: |
| Allure | 15 | 5 | 10 fotografii + nume |
| Great | 12 | 5 | 7 fotografii + nume |
