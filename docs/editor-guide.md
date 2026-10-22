# Ghid editor Mercury (RO/RU)

Acest ghid descrie fluxul standard pentru pagini `page` in Mercury Editor pe INDART.

## 1) Accesare si context

- Rol recomandat: `editor` sau `administrator`.
- Pagina Home este un nod `page` cu componente in `field_components`.
- Front page este setata pe `/home` (RO) si `/ru/home` (RU).

![Mercury editor](../artifacts/phase4b/mercury-node26-editor.png)

## 2) Editare componenta

1. Deschide pagina in Mercury (butonul **Editare** din toolbar).
2. Click pe componenta dorita in preview iframe.
3. Editeaza campurile in tray-ul din dreapta.
4. Inchide tray-ul (`X`) dupa editare, apoi asteapta sa dispara starea **Updating...**.
5. Apasa in bara de sus **Salvare modificari**.

> Pentru componente existente in translation mode, salvarea se face din top bar, nu dintr-un dialog separat al componentei.

![Preview iframe](../artifacts/phase4b/mercury-node26-preview-iframe.png)
![Single sidebar](../artifacts/phase4b/mercury-node26-editor-single-sidebar.png)

## 3) Adaugare componente pe Home

Componente utilizate pe Home:
- `hero_video`
- `icon_grid`
- `image_card_pair`
- `section_heading`
- `views_block`

Recomandare:
- Pastreaza ordinea componentelor conform layout-ului existent.
- Nu introduce texte hardcodate in Twig; continutul se modifica doar din campuri.

## 4) Traducere RO -> RU

1. In tab-ul **Translate**, creeaza/deschide traducerea RU pentru pagina.
2. In Mercury RU, actualizeaza doar textele/campurile traductibile.
3. Pentru componente noi propagate din RO, completeaza valorile RU in campurile aferente.
4. Inchide tray-ul si asteapta **Updating...** inainte de **Salvare modificari**.
5. Verifica rezultat in frontend:
   - RO: `/<alias>`
   - RU: `/ru/<alias>`

![Translation add](../artifacts/phase4b/debug-mercury-translation-add.png)

## 5) Verificare rapida dupa salvare

- Header si blocurile principale se afiseaza corect.
- Nu apar sidebars duplicate in editor.
- Home RO si RU se incarca fara regresii vizuale.
- Daca ai editat traduceri, valorile RO si RU raman izolate.

![Postfix check](../artifacts/phase4b/mercury-node26-editor-postfix.png)

## 6) Troubleshooting scurt

- **Nu se aplica textul dupa Save**: inchide tray (`X`), asteapta finalizarea `Updating...`, apoi salveaza din top bar.
- **Componenta nu apare**: verifica daca bundle-ul este permis pe `field_components`.
- **Continutul nu se reflecta pe frontend**: ruleaza `drush cr` si reincarca pagina.
