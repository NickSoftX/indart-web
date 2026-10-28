# Ghid editor Mercury (RO)

Pagini `page` (Home, Mobilă la comandă, Contacte) se editează în Mercury Editor. Rol: `editor` sau `administrator`.

## 1) Cum editezi o componentă

1. Deschide pagina și apasă **Editare**.
2. Deschide `Component Outline`.
3. Selectează componenta, apoi `...` → `Edit`.
4. Modifică textul, imaginile și opțiunile în panoul din dreapta.
5. Închide panoul, așteaptă să dispară **Updating...**, apoi **Salvare modificări** în bara de sus.
6. Verifică pagina publică.

## 2) Cum adaugi o componentă

1. În `Component Outline`, folosește `+` între componente sau la final.
2. Alege tipul de paragraf.
3. Completează câmpurile obligatorii.
4. Salvează din bara de sus.

## 3) Cum muți / duplici / ștergi

- Mutare: `...` → `Move` (sus/jos).
- Duplicare: `...` → `Duplicate`.
- Ștergere: `...` → `Delete`. Dacă ai șters greșit, folosește undo/anulare înainte de salvare.
- După orice operație, salvează din bara de sus.

## 4) Limbi RO / RU

- RO: `/`, `/mobila-la-comanda`, `/contacte`.
- RU: `/ru`, `/ru/mebel-na-zakaz`, `/ru/kontakty`.
- Editează fiecare limbă pe ruta ei. Valorile RO și RU rămân separate.

## 5) Style options (pickere)

În formularul componentei, secțiunea **Opțiuni de stil**:

- **Background**: Default / White / Light (`#f2f2f2`) / Dark
- **Width**: Default / Narrow / Wide / Full
- **Spacing top / bottom**: Default / 0 / S / M / L
- **Anchor id**: id HTML opțional pentru linkuri interne (ex. `faq`)

Default = aspectul actual al paginii. Nu schimba aceste valori pe componentele existente decât dacă vrei un alt look.

Pentru **Titlu secțiune**, **Heading layout** este un select (catalog, pași, FAQ, magazine etc.), nu un câmp CSS liber.

## 6) Troubleshooting

- Textul nu se aplică după Save: închide tray-ul (`X`), așteaptă `Updating...`, apoi salvează din top bar.
- Componenta nu apare: verifică dacă bundle-ul e permis pe `field_components`.
- Frontend vechi: `ddev drush cr` și hard refresh.
