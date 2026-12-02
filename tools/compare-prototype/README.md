# compare-prototype

Compară paginile Drupal cu prototipul aprobat din `docs/design-final/`, secțiune cu secțiune, la 1440 / 1000 / 390 px, RO și RU.

## Instalare (o dată)

```bash
cd tools/compare-prototype
npm install
npx playwright install chromium
```

## Rulare

```bash
# pe server
node compare.mjs --base https://indart-web.softx.pro --page home
# local (ddev)
node compare.mjs --base https://indart-site.ddev.site --page home,contacts --vw 1440,390 --lang ro
```

Opțiuni: `--page` (chei din `pages.json`, implicit toate), `--vw` (lățimi), `--lang` (`ro,ru`), `--tol-height` (%, implicit 5), `--tol-x` (px, 6), `--tol-pad` (px, 12).

Rezultat: `report/index.html` (tabel + capturi prototip/Drupal una lângă alta pentru fiecare secțiune) și `report/report.json`. Codul de ieșire e `1` dacă sunt diferențe peste toleranță.

## Ce verifică, pe fiecare secțiune

- înălțimea (±5%, minim ±24px);
- spațiul de sus până la primul text (±12px) — prinde lipsa padding-ului de secțiune;
- poziția x a primului text (±6px) — prinde lipsa containerului `.ds-wrap`;
- mărimea titlului (±2px) și culoarea de fundal;
- imaginile: container `.ds-media` fără `<img>` (sau cu `src` gol), neîncărcate, sau care nu umplu containerul (<95%);
- scroll orizontal pe pagină și numărul de secțiuni.

## Contractul cu tema Drupal

Fiecare secțiune de nivel 1 din `<main>` (paragraf, template de nod, view) are pe rădăcină `data-ds="<numele componentei>"`, de exemplu `<section class="ds-section ds-section--soft" data-ds="card-grid">`. Secțiunile apar în aceeași ordine ca în prototip; numele din `pages.json` sunt doar etichete pentru raport. Breadcrumb-ul nu are `data-ds` (sau se exclude cu `drupalSkip`).

## Regula

Nu dai push la o etapă de design până când `node compare.mjs --page <paginile atinse>` nu iese cu `✓ Totul în toleranță`. După un deploy verde, aceeași comandă se rulează și pe server (`--base https://indart-web.softx.pro`). Gata înseamnă ✓ pe server. Dacă o diferență e intenționată (de exemplu, conținut real mai lung decât în prototip), o notezi în commit cu motivul.
