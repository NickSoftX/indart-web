# QA Custom Furniture (Faza 7)

- Referință: `docs/reference/indart-custom-furniture-reference.html`
- Pagini testate: `/mobila-la-comanda`, `/ru/mebel-na-zakaz`
- Reguli de măsurare: viewport anonim, fonturi așteptate (`document.fonts.ready`)
- Artefact măsurare: `artifacts/phase7/custom-measure.json`

## Rezumat

- Update 2026-10-24 (regresie post-ștergere pagină de test, remediată):
  - Cauză confirmată în DB: componentele reutilizate pe pagina de test au fost reparentate pe nodul temporar (`parent_id=85`), apoi nodul a fost șters; pentru acele paragrafe `getParentEntity()` nu mai indica nodul live (`12`), iar payload-urile CF din preprocess nu se mai populau (accordion/design-grid/form/faq goale).
  - Restaurare: rerulat seed Phase 7 (rebuild complet `field_components` pentru nodul `/mobila-la-comanda`), toate componentele regenerate cu `parent_id=12` pe RO+RU.
  - Prevenție: test Kernel nou `CustomFurnitureTestPageIsolationTest` validează fluxul clone->create test page->delete test page, fără mutarea/referințierea arborelui sursă.

- Update 2026-10-23 (fixuri post-ngrok + lead-form/dialog):
  - `npx playwright test -c tools/wix-capture/playwright.config.ts custom-furniture.spec.ts` -> **2 passed**.
  - `npm run check:images-dpr` -> **pass=true, failures=0**.
  - `npm run measure:custom` rerulat; secțiunea `c-calc` rămâne intenționat în afara parității stricte din cauza deviației 15 (lead-form redesign) și deplasează segmentele următoare.
  - Screenshots regenerate: `artifacts/phase7/screenshots/custom-ro-1440.png`, `artifacts/phase7/screenshots/custom-ro-390.png`, `artifacts/phase7/screenshots/custom-ru-1440.png`, `artifacts/phase7/screenshots/custom-ru-390.png`.

- 1440px: RO în toleranță 21/31, overflow RO=0px, RU=0px, RU-vs-RO outliers=15
- 1200px: RO în toleranță 23/31, overflow RO=0px, RU=0px, RU-vs-RO outliers=24
- 875px: RO în toleranță 19/31, overflow RO=0px, RU=0px, RU-vs-RO outliers=29
- 390px: RO în toleranță 19/31, overflow RO=0px, RU=0px, RU-vs-RO outliers=26

## Diff RO vs referință pe breakpoint-uri

### 1440px

| Element | Ref | Drupal | Δ | Status |
|---|---|---|---|---|
| section.hero | x:0 y:75 w:1440 h:545 fs:16 | x:0 y:75 w:1440 h:545 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.intro | x:0 y:620 w:1440 h:291 fs:16 | x:0 y:620 w:1440 h:291 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.acc | x:0 y:911 w:1440 h:545 fs:16 | x:0 y:911 w:1440 h:545 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.video | x:0 y:1456 w:1440 h:763 fs:16 | x:0 y:1456 w:1440 h:763 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps-head | x:0 y:2219 w:1440 h:154 fs:16 | x:0 y:2219 w:1440 h:154 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps | x:0 y:2373 w:1440 h:602 fs:16 | x:0 y:2373 w:1440 h:602 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-head | x:0 y:2975 w:1440 h:260 fs:16 | x:0 y:2975 w:1440 h:260 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design | x:0 y:3235 w:1440 h:727 fs:16 | x:0 y:3235 w:1440 h:727 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-grid | x:0 y:3962 w:1440 h:5154 fs:16 | x:0 y:3962 w:1440 h:5154 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.proj-head | x:0 y:9116 w:1440 h:273 fs:16 | x:0 y:9116 w:1440 h:273 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.projects-grid | x:0 y:9389 w:1440 h:1459 fs:16 | x:0 y:9389 w:1440 h:1459 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.cta2 | x:0 y:10847 w:1440 h:222 fs:16 | x:0 y:10847 w:1440 h:222 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.mat-head | x:0 y:11069 w:1440 h:241 fs:16 | x:0 y:11069 w:1440 h:241 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.logos | x:0 y:11310 w:1440 h:275 fs:16 | x:0 y:11310 w:1440 h:275 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.brands | x:0 y:11585 w:1440 h:372 fs:16 | x:0 y:11585 w:1440 h:372 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show-head | x:0 y:11957 w:1440 h:318 fs:16 | x:0 y:11957 w:1440 h:318 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show | x:0 y:12275 w:1440 h:700 fs:16 | x:0 y:12275 w:1440 h:700 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.calc | x:0 y:12974 w:1440 h:999 fs:16 | x:0 y:12974 w:1440 h:1082 fs:16 | x:0, y:0, w:0, h:83, fs:0 | DIFF |
| section.faq-head | x:0 y:13973 w:1440 h:181 fs:16 | x:0 y:14056 w:1440 h:181 fs:16 | x:0, y:83, w:0, h:0, fs:0 | DIFF |
| section.faq | x:120 y:14155 w:1200 h:1200 fs:16 | x:120 y:14238 w:1200 h:1112 fs:16 | x:0, y:83, w:0, h:-88, fs:0 | DIFF |
| section.final | x:0 y:15355 w:1440 h:472 fs:16 | x:0 y:15350 w:1440 h:472 fs:16 | x:0, y:-5, w:0, h:0, fs:0 | DIFF |
| hero.title | x:0 y:75 w:1440 h:159 fs:90.85 | x:0 y:75 w:1440 h:159 fs:90.85 | x:0, y:0, w:0, h:0, fs:0 | OK |
| intro.lead | x:180 y:710 w:1080 h:87 fs:18.17 | x:180 y:710 w:1080 h:87 fs:18.17 | x:0, y:0, w:0, h:0, fs:0 | OK |
| acc.first-item | x:180 y:964 w:1080 h:58 fs:16 | x:180 y:964 w:1080 h:58 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| grid.first-card | x:0 y:3962 w:467 h:350 fs:13.33 | x:0 y:3962 w:467 h:350 fs:13.33 | x:0, y:0, w:0, h:0, fs:0 | OK |
| form.name | x:512 y:13198 w:416 h:47 fs:25 | x:512 y:13187 w:416 h:47 fs:25 | x:0, y:-11, w:0, h:0, fs:0 | DIFF |
| form.phone | x:512 y:13305 w:416 h:47 fs:25 | x:512 y:13283 w:416 h:47 fs:25 | x:0, y:-22, w:0, h:0, fs:0 | DIFF |
| form.category | x:512 y:13382 w:416 h:31 fs:25 | x:512 y:13379 w:416 h:19 fs:16 | x:0, y:-3, w:0, h:-12, fs:-9 | DIFF |
| faq.q1 | x:152 y:14293 w:1136 h:87 fs:22 | x:152 y:14376 w:1136 h:87 fs:22 | x:0, y:83, w:0, h:0, fs:0 | DIFF |
| faq.q2 | x:152 y:14582 w:1136 h:87 fs:22 | x:152 y:14665 w:1136 h:87 fs:22 | x:0, y:83, w:0, h:0, fs:0 | DIFF |
| final.button | x:585 y:15654 w:270 h:56 fs:16.35 | x:585 y:15649 w:270 h:56 fs:16.35 | x:0, y:-5, w:0, h:0, fs:0 | DIFF |

### 1200px

| Element | Ref | Drupal | Δ | Status |
|---|---|---|---|---|
| section.hero | x:0 y:75 w:1200 h:472 fs:16 | x:0 y:75 w:1200 h:472 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.intro | x:0 y:547 w:1200 h:242 fs:16 | x:0 y:547 w:1200 h:242 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.acc | x:0 y:789 w:1200 h:453 fs:16 | x:0 y:789 w:1200 h:453 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.video | x:0 y:1242 w:1200 h:636 fs:16 | x:0 y:1242 w:1200 h:636 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps-head | x:0 y:1877 w:1200 h:134 fs:16 | x:0 y:1877 w:1200 h:134 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps | x:0 y:2012 w:1200 h:602 fs:16 | x:0 y:2012 w:1200 h:602 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-head | x:0 y:2614 w:1200 h:217 fs:16 | x:0 y:2614 w:1200 h:217 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design | x:0 y:2830 w:1200 h:606 fs:16 | x:0 y:2830 w:1200 h:606 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-grid | x:0 y:3436 w:1200 h:4314 fs:16 | x:0 y:3436 w:1200 h:4314 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.proj-head | x:0 y:7750 w:1200 h:227 fs:16 | x:0 y:7750 w:1200 h:227 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.projects-grid | x:0 y:7977 w:1200 h:1219 fs:16 | x:0 y:7977 w:1200 h:1219 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.cta2 | x:0 y:9195 w:1200 h:185 fs:16 | x:0 y:9195 w:1200 h:185 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.mat-head | x:0 y:9380 w:1200 h:201 fs:16 | x:0 y:9380 w:1200 h:201 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.logos | x:0 y:9581 w:1200 h:229 fs:16 | x:0 y:9581 w:1200 h:229 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.brands | x:0 y:9810 w:1200 h:340 fs:16 | x:0 y:9810 w:1200 h:340 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show-head | x:0 y:10150 w:1200 h:265 fs:16 | x:0 y:10150 w:1200 h:265 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show | x:0 y:10415 w:1200 h:583 fs:16 | x:0 y:10415 w:1200 h:583 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.calc | x:0 y:10998 w:1200 h:1008 fs:16 | x:0 y:10998 w:1200 h:1098 fs:16 | x:0, y:0, w:0, h:90, fs:0 | DIFF |
| section.faq-head | x:0 y:12007 w:1200 h:151 fs:16 | x:0 y:12097 w:1200 h:151 fs:16 | x:0, y:90, w:0, h:0, fs:0 | DIFF |
| section.faq | x:0 y:12158 w:1200 h:1200 fs:16 | x:0 y:12248 w:1200 h:1112 fs:16 | x:0, y:90, w:0, h:-88, fs:0 | DIFF |
| section.final | x:0 y:13358 w:1200 h:393 fs:16 | x:0 y:13360 w:1200 h:393 fs:16 | x:0, y:2, w:0, h:0, fs:0 | OK |
| hero.title | x:0 y:75 w:1200 h:132 fs:75.71 | x:0 y:75 w:1200 h:132 fs:75.71 | x:0, y:0, w:0, h:0, fs:0 | OK |
| intro.lead | x:150 y:628 w:900 h:73 fs:15.14 | x:150 y:628 w:900 h:73 fs:15.14 | x:0, y:0, w:0, h:0, fs:0 | OK |
| acc.first-item | x:150 y:833 w:900 h:51 fs:16 | x:150 y:833 w:900 h:51 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| grid.first-card | x:0 y:3436 w:387 h:290 fs:13.33 | x:0 y:3436 w:387 h:290 fs:13.33 | x:0, y:0, w:0, h:0, fs:0 | OK |
| form.name | x:433 y:11201 w:335 h:47 fs:25 | x:433 y:11190 w:335 h:47 fs:25 | x:0, y:-11, w:0, h:0, fs:0 | DIFF |
| form.phone | x:433 y:11308 w:335 h:47 fs:25 | x:433 y:11286 w:335 h:47 fs:25 | x:0, y:-22, w:0, h:0, fs:0 | DIFF |
| form.category | x:433 y:11385 w:335 h:31 fs:25 | x:433 y:11382 w:335 h:19 fs:16 | x:0, y:-3, w:0, h:-12, fs:-9 | DIFF |
| faq.q1 | x:32 y:12296 w:1136 h:87 fs:22 | x:32 y:12386 w:1136 h:87 fs:22 | x:0, y:90, w:0, h:0, fs:0 | DIFF |
| faq.q2 | x:32 y:12585 w:1136 h:87 fs:22 | x:32 y:12675 w:1136 h:87 fs:22 | x:0, y:90, w:0, h:0, fs:0 | DIFF |
| final.button | x:488 y:13607 w:225 h:47 fs:13.63 | x:488 y:13609 w:225 h:47 fs:13.63 | x:0, y:2, w:0, h:0, fs:0 | OK |

### 875px

| Element | Ref | Drupal | Δ | Status |
|---|---|---|---|---|
| section.hero | x:0 y:75 w:875 h:374 fs:16 | x:0 y:75 w:875 h:374 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.intro | x:0 y:449 w:875 h:291 fs:16 | x:0 y:449 w:875 h:291 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.acc | x:0 y:740 w:875 h:368 fs:16 | x:0 y:740 w:875 h:368 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.video | x:0 y:1108 w:875 h:581 fs:16 | x:0 y:1108 w:875 h:581 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps-head | x:0 y:1689 w:875 h:95 fs:16 | x:0 y:1689 w:875 h:95 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps | x:0 y:1784 w:875 h:784 fs:16 | x:0 y:1784 w:875 h:784 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-head | x:0 y:2568 w:875 h:349 fs:16 | x:0 y:2568 w:875 h:349 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design | x:0 y:2918 w:875 h:697 fs:16 | x:0 y:2918 w:875 h:697 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-grid | x:0 y:3614 w:875 h:3081 fs:16 | x:0 y:3614 w:875 h:3081 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.proj-head | x:0 y:6695 w:875 h:349 fs:16 | x:0 y:6695 w:875 h:349 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.projects-grid | x:0 y:7045 w:875 h:866 fs:16 | x:0 y:7045 w:875 h:866 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.cta2 | x:0 y:7911 w:875 h:174 fs:16 | x:0 y:7911 w:875 h:174 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.mat-head | x:0 y:8085 w:875 h:284 fs:16 | x:0 y:8085 w:875 h:284 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.logos | x:0 y:8369 w:875 h:467 fs:16 | x:0 y:8369 w:875 h:467 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.brands | x:0 y:8836 w:875 h:655 fs:16 | x:0 y:8836 w:875 h:655 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show-head | x:0 y:9491 w:875 h:256 fs:16 | x:0 y:9491 w:875 h:226 fs:16 | x:0, y:0, w:0, h:-30, fs:0 | DIFF |
| section.show | x:0 y:9747 w:875 h:490 fs:16 | x:0 y:9717 w:875 h:490 fs:16 | x:0, y:-30, w:0, h:0, fs:0 | DIFF |
| section.calc | x:0 y:10237 w:875 h:1148 fs:16 | x:0 y:10207 w:875 h:1250 fs:16 | x:0, y:-30, w:0, h:102, fs:0 | DIFF |
| section.faq-head | x:0 y:11384 w:875 h:174 fs:16 | x:0 y:11456 w:875 h:174 fs:16 | x:0, y:72, w:0, h:0, fs:0 | DIFF |
| section.faq | x:0 y:11558 w:875 h:1201 fs:16 | x:0 y:11630 w:875 h:1113 fs:16 | x:0, y:72, w:0, h:-88, fs:0 | DIFF |
| section.final | x:0 y:12759 w:875 h:271 fs:16 | x:0 y:12743 w:875 h:271 fs:16 | x:0, y:-16, w:0, h:0, fs:0 | DIFF |
| hero.title | x:0 y:75 w:875 h:89 fs:55.2 | x:0 y:75 w:875 h:89 fs:55.2 | x:0, y:0, w:0, h:0, fs:0 | OK |
| intro.lead | x:89 y:520 w:698 h:119 fs:18.59 | x:89 y:520 w:698 h:119 fs:18.59 | x:0, y:0, w:0, h:0, fs:0 | OK |
| acc.first-item | x:88 y:772 w:698 h:42 fs:16 | x:88 y:772 w:698 h:42 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| grid.first-card | x:13 y:3614 w:270 h:202 fs:13.33 | x:13 y:3614 w:270 h:202 fs:13.33 | x:0, y:0, w:0, h:0, fs:0 | OK |
| form.name | x:240 y:10433 w:395 h:47 fs:25 | x:240 y:10392 w:395 h:47 fs:25 | x:0, y:-41, w:0, h:0, fs:0 | DIFF |
| form.phone | x:240 y:10540 w:395 h:47 fs:25 | x:240 y:10488 w:395 h:47 fs:25 | x:0, y:-52, w:0, h:0, fs:0 | DIFF |
| form.category | x:240 y:10617 w:395 h:31 fs:25 | x:240 y:10584 w:395 h:19 fs:16 | x:0, y:-33, w:0, h:-12, fs:-9 | DIFF |
| faq.q1 | x:32 y:11696 w:811 h:87 fs:22 | x:32 y:11768 w:811 h:87 fs:22 | x:0, y:72, w:0, h:0, fs:0 | DIFF |
| faq.q2 | x:32 y:12012 w:811 h:87 fs:22 | x:32 y:12084 w:811 h:87 fs:22 | x:0, y:72, w:0, h:0, fs:0 | DIFF |
| final.button | x:331 y:12962 w:214 h:46 fs:20.42 | x:331 y:12946 w:214 h:46 fs:20.42 | x:0, y:-16, w:0, h:0, fs:0 | DIFF |

### 390px

| Element | Ref | Drupal | Δ | Status |
|---|---|---|---|---|
| section.hero | x:0 y:75 w:390 h:497 fs:16 | x:0 y:75 w:390 h:497 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.intro | x:0 y:572 w:390 h:418 fs:16 | x:0 y:572 w:390 h:418 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.acc | x:0 y:990 w:390 h:409 fs:16 | x:0 y:990 w:390 h:409 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.video | x:0 y:1399 w:390 h:284 fs:16 | x:0 y:1399 w:390 h:284 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps-head | x:0 y:1683 w:390 h:164 fs:16 | x:0 y:1683 w:390 h:164 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.steps | x:0 y:1847 w:390 h:561 fs:16 | x:0 y:1847 w:390 h:561 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-head | x:0 y:2408 w:390 h:416 fs:16 | x:0 y:2408 w:390 h:416 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design | x:0 y:2824 w:390 h:473 fs:16 | x:0 y:2824 w:390 h:473 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.design-grid | x:0 y:3297 w:390 h:2681 fs:16 | x:0 y:3297 w:390 h:2681 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.proj-head | x:0 y:5978 w:390 h:238 fs:16 | x:0 y:5978 w:390 h:238 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.projects-grid | x:0 y:6216 w:390 h:3491 fs:16 | x:0 y:6216 w:390 h:3491 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.cta2 | x:0 y:9707 w:390 h:172 fs:16 | x:0 y:9707 w:390 h:172 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.mat-head | x:0 y:9879 w:390 h:357 fs:16 | x:0 y:9879 w:390 h:357 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.logos | x:0 y:10236 w:390 h:273 fs:16 | x:0 y:10236 w:390 h:273 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.brands | x:0 y:10508 w:390 h:461 fs:16 | x:0 y:10508 w:390 h:461 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| section.show-head | x:0 y:10970 w:390 h:399 fs:16 | x:0 y:10970 w:390 h:372 fs:16 | x:0, y:0, w:0, h:-27, fs:0 | DIFF |
| section.show | x:0 y:11369 w:390 h:262 fs:16 | x:0 y:11342 w:390 h:262 fs:16 | x:0, y:-27, w:0, h:0, fs:0 | DIFF |
| section.calc | x:0 y:11631 w:390 h:1121 fs:16 | x:0 y:11604 w:390 h:1211 fs:16 | x:0, y:-27, w:0, h:90, fs:0 | DIFF |
| section.faq-head | x:0 y:12751 w:390 h:175 fs:16 | x:0 y:12815 w:390 h:175 fs:16 | x:0, y:64, w:0, h:0, fs:0 | DIFF |
| section.faq | x:0 y:12926 w:390 h:1422 fs:16 | x:0 y:12990 w:390 h:1325 fs:16 | x:0, y:64, w:0, h:-97, fs:0 | DIFF |
| section.final | x:0 y:14348 w:390 h:602 fs:16 | x:0 y:14314 w:390 h:602 fs:16 | x:0, y:-34, w:0, h:0, fs:0 | DIFF |
| hero.title | x:0 y:75 w:390 h:139 fs:52 | x:0 y:75 w:390 h:139 fs:52 | x:0, y:0, w:0, h:0, fs:0 | OK |
| intro.lead | x:26 y:639 w:311 h:213 fs:16.64 | x:26 y:639 w:311 h:213 fs:16.64 | x:0, y:0, w:0, h:0, fs:0 | OK |
| acc.first-item | x:13 y:1004 w:364 h:42 fs:16 | x:13 y:1004 w:364 h:42 fs:16 | x:0, y:0, w:0, h:0, fs:0 | OK |
| grid.first-card | x:13 y:3297 w:364 h:273 fs:13.33 | x:13 y:3297 w:364 h:273 fs:13.33 | x:0, y:0, w:0, h:0, fs:0 | OK |
| form.name | x:32 y:11918 w:330 h:47 fs:25 | x:32 y:11881 w:330 h:47 fs:25 | x:0, y:-37, w:0, h:0, fs:0 | DIFF |
| form.phone | x:32 y:12025 w:330 h:47 fs:25 | x:32 y:11977 w:330 h:47 fs:25 | x:0, y:-48, w:0, h:0, fs:0 | DIFF |
| form.category | x:32 y:12102 w:330 h:31 fs:25 | x:32 y:12073 w:330 h:19 fs:16 | x:0, y:-29, w:0, h:-12, fs:-9 | DIFF |
| faq.q1 | x:16 y:13055 w:358 h:98 fs:20 | x:16 y:13118 w:358 h:98 fs:20 | x:0, y:63, w:0, h:0, fs:0 | DIFF |
| faq.q2 | x:16 y:13435 w:358 h:124 fs:20 | x:16 y:13498 w:358 h:124 fs:20 | x:0, y:63, w:0, h:0, fs:0 | DIFF |
| final.button | x:79 y:14749 w:233 h:39 fs:21.4 | x:79 y:14715 w:233 h:39 fs:21.4 | x:0, y:-34, w:0, h:0, fs:0 | DIFF |

## RU structură (vs RO)

### 1440px

- Overflow RU: 0px
- Outliers (>4px): 15

### 1200px

- Overflow RU: 0px
- Outliers (>4px): 24

### 875px

- Overflow RU: 0px
- Outliers (>4px): 29

### 390px

- Overflow RU: 0px
- Outliers (>4px): 26

## Artefacte

- Screenshots:
  - `artifacts/phase7/screenshots/custom-ro-1440.png`
  - `artifacts/phase7/screenshots/custom-ro-390.png`
  - `artifacts/phase7/screenshots/custom-ru-1440.png`
  - `artifacts/phase7/screenshots/custom-ru-390.png`
  - Component reuse test page (created in Mercury, captured, then deleted): `artifacts/phase7/component-test/tmp-components-1440.png`, `artifacts/phase7/component-test/tmp-components-390.png`
- Lighthouse accessibility:
  - `artifacts/phase7/lighthouse-custom-ro.json` (score: 95)
  - `artifacts/phase7/lighthouse-custom-ru.json` (score: 95)
- E2E:
  - `npx playwright test -c tools/wix-capture/playwright.config.ts tests/e2e/custom-furniture.spec.ts` → 2 passed
- DPR check:
  - `npm run check:images-dpr` → pass=true, failures=0
