# Câmpurile editorului

Generat din `config/sync` de `scripts/editor-fields.php`. Un rând este o instanță de câmp.

| Entitate | Tip | Mașină | Label RO | Label RU | Descriere RO | Descriere RU | Widget | Cine | Decizie |
|---|---|---|---|---|---|---|---|---|---|
| block_content | basic | body | Conținut | Содержимое |  |  | text_textarea | editor | păstrat |
| block_content | brand_logos | field_logos | Logos |  |  |  |  | editor | ascuns |
| block_content | cta_banner | field_image | Image |  |  |  |  | editor | ascuns |
| block_content | cta_banner | field_link | Link |  |  |  |  | editor | ascuns |
| block_content | cta_banner | field_needs_translation | Needs translation |  |  |  |  | sistem | ascuns |
| block_content | cta_banner | field_text | Text |  |  |  |  | editor | ascuns |
| block_content | hero_slider | field_needs_translation | Needs translation |  |  |  |  | sistem | păstrat |
| block_content | hero_slider | field_slides | Slides |  |  |  |  | editor | păstrat |
| block_content | hero_slider | field_video_url | Video URL |  |  |  |  | editor | păstrat |
| block_content | icon_grid | field_icon_heading | Heading |  |  |  |  | editor | păstrat |
| block_content | icon_grid | field_icon_intro | Intro text |  |  |  |  | editor | păstrat |
| block_content | icon_grid | field_icon_items | Items |  |  |  |  | editor | păstrat |
| block_content | icon_grid | field_icon_variant | Variant |  |  |  |  | editor | păstrat |
| block_content | icon_grid | field_needs_translation | Needs translation |  |  |  |  | sistem | păstrat |
| block_content | info_tabs | field_assembly | Montare | Монтаж |  |  | text_textarea | editor | păstrat |
| block_content | info_tabs | field_delivery | Livrare | Доставка |  |  | text_textarea | editor | păstrat |
| block_content | info_tabs | field_payment | Plată | Оплата |  |  | text_textarea | editor | păstrat |
| block_content | stats_counters | field_items | Items |  |  |  |  | editor | ascuns |
| media | audio | field_media_audio_file | Fișier audio | Аудио файл |  |  | file_generic | editor | ascuns |
| media | document | field_media_document | Document | Документ |  |  | file_generic | editor | ascuns |
| media | image | field_media_image | Imagine | Изображение | Descrie fotografia, pe scurt, pentru cine nu o vede. De exemplu: pat tapițat într-un dormitor luminos. | Коротко опишите фото для тех, кто его не видит. Например: мягкая кровать в светлой спальне. | image_focal_point | editor | păstrat |
| media | image | field_media_subject | Subject |  | What this image shows (tagged visually, not by filename). |  | options_select | editor | ascuns |
| media | image | field_proj_caption_desc | Project caption description |  |  |  | string_textarea | editor | ascuns |
| media | image | field_proj_caption_title | Project caption title |  |  |  | string_textfield | editor | ascuns |
| media | remote_video | field_media_oembed_video | Video URL | URL-адрес видео |  |  | oembed_textfield | editor | ascuns |
| media | video | field_media_video_file | Fișier video | Видео файл |  |  | file_generic | editor | ascuns |
| node | basic_page | body | Body |  |  |  |  | editor | ascuns |
| node | faq | field_answer | Răspuns | Ответ | Textul care se deschide sub întrebare. | Текст, который открывается под вопросом. | text_textarea | editor | păstrat |
| node | faq | field_faq_category | Temă | Тема | Grupa în care apare întrebarea pe site. | Группа, в которой вопрос показывается на сайте. | options_select | editor | păstrat |
| node | faq | field_faq_group | FAQ group |  |  |  |  | editor | ascuns |
| node | faq | field_weight | Weight |  |  |  |  | editor | ascuns |
| node | page | field_components | Components |  |  |  | layout_paragraphs | editor | păstrat |
| node | page | field_metatag | Titlu și descriere pentru Google | Заголовок и описание для Google | Dacă le lași goale, se completează din titlul paginii. | Если оставить пустыми, подставятся из названия страницы. | metatag_firehose | editor | păstrat |
| node | page | field_needs_translation | Needs translation |  |  |  | boolean_checkbox | sistem | păstrat |
| node | product | field_badge | Etichetă | Метка |  |  | options_select | editor | păstrat |
| node | product | field_category | Categorie | Категория | Locul din catalog în care apare produsul. Lista arată arborele, cu liniuțe. | Место в каталоге, где показывается товар. Список показывает дерево, с чёрточками. | options_select | editor | păstrat |
| node | product | field_complements | Produse care completează camera | Товары, которые дополняют комнату | Category cards shown in the “complete the room” section. Leave empty on products that should not suggest complements. |  | entity_reference_autocomplete | editor | păstrat |
| node | product | field_components | Secțiuni sub produs | Дополнительные секции под товаром | Secțiuni opționale afișate sub fișa produsului. | Необязательные секции под карточкой товара. | layout_paragraphs | editor | păstrat |
| node | product | field_demo_key | Demo key |  | Idempotency key from indart_demo YAML. Do not edit. |  |  | sistem | ascuns |
| node | product | field_fabric_collections | Colecții țesături |  | Referință la taxonomia Colecții țesături. Nu copia mostrele pe produs. |  | options_buttons | editor | păstrat |
| node | product | field_gallery | Galerie | Галерея |  |  | media_library_widget | editor | păstrat |
| node | product | field_hero_image | Imaginea principală | Главное изображение |  |  | media_library_widget | editor | păstrat |
| node | product | field_interior_gallery | Foto din interior | Фото интерьера |  |  | media_library_widget | editor | păstrat |
| node | product | field_intro | Introducere | Введение |  |  | text_textarea | editor | păstrat |
| node | product | field_is_demo | Demo |  | Demo catalog product. Hidden from storefront chrome; used to filter /admin/content and by drush indart:demo-remove. |  |  | sistem | ascuns |
| node | product | field_kicker | Linie deasupra titlului | Строка над заголовком |  |  | string_textfield | editor | păstrat |
| node | product | field_lead | Text scurt | Короткий текст |  |  | text_textarea | editor | păstrat |
| node | product | field_metatag | Metatags |  |  |  | metatag_firehose | editor | păstrat |
| node | product | field_price_note | Notă la preț | Примечание к цене |  |  | string_textarea | editor | păstrat |
| node | product | field_projects | Proiecte în care apare | Проекты, в которых встречается | Proiectele de portofoliu legate de acest produs. | Проекты портфолио, связанные с этим товаром. | entity_reference_autocomplete_tags | editor | păstrat |
| node | product | field_specs | Caracteristici | Характеристики |  |  | paragraphs | editor | păstrat |
| node | product | field_variant_label | Titlu grup variante |  | Titlul butoanelor de variantă, ex. „Loc de dormit”, „Număr de uși”. |  | string_textfield | editor | păstrat |
| node | product | field_variants | Variante și prețuri | Варианты и цены |  |  | paragraphs | editor | păstrat |
| node | product | field_video | Film | Видео |  |  | media_library_widget | editor | păstrat |
| node | product | field_weight | Weight |  | Catalog listing order (lower first). |  |  | editor | ascuns |
| node | project | field_category | Category |  |  |  | entity_reference_autocomplete_tags | editor | păstrat |
| node | project | field_description | Description |  |  |  | text_textarea | editor | păstrat |
| node | project | field_images | Images |  |  |  | media_library_widget | editor | păstrat |
| node | project | field_space | Space type |  |  |  |  | editor | păstrat |
| node | project | field_video | Video |  |  |  | media_library_widget | editor | păstrat |
| node | showroom | field_address | Adresă | Адрес | Adresa afișată sub numele showroom-ului. O linie nouă rupe rândul. | Адрес под названием шоурума. Новая строка переносит строку. | string_textarea | editor | păstrat |
| node | showroom | field_emails | Email | Email | Adresa de email afișată lângă telefon. | Адрес почты рядом с телефоном. | email_default | editor | păstrat |
| node | showroom | field_geo | Link către traseu | Ссылка на маршрут | Butonul care deschide traseul în hărți. | Кнопка, которая открывает маршрут в картах. | link_default | editor | păstrat |
| node | showroom | field_hours | Program | График работы | Orele pe zile, afișate în cardul showroom-ului. | Часы по дням, как на карточке шоурума. | office_hours_default | editor | păstrat |
| node | showroom | field_kicker | Etichetă | Метка | Insigna de pe hartă, de exemplu 01 / Sediu central. | Значок на карте, например 01 / Главный офис. | string_textfield | editor | păstrat |
| node | showroom | field_map_embed | URL-ul hărții | Ссылка на карту | Linkul de încorporare Google Maps, fără cheie API. Apare în locul hărții. | Ссылка для встраивания Google Maps, без ключа API. Показывается вместо карты. | string_textarea | editor | păstrat |
| node | showroom | field_phones | Telefon | Телефон | Numărul pe care vizitatorul îl sună din card. | Номер, по которому посетитель звонит из карточки. | telephone_default | editor | păstrat |
| node | showroom | field_weight | Ordine | Порядок | Număr mai mic = showroom mai sus în listă. | Меньшее число — шоурум выше в списке. | number | editor | păstrat |
| paragraph | accordion_gallery | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | accordion_gallery | field_heading | Titlu de secțiune | Заголовок секции |  |  |  | editor | păstrat |
| paragraph | accordion_gallery | field_items | Elemente | Элементы |  |  | paragraphs | editor | păstrat |
| paragraph | accordion_gallery_item | field_gallery | Fotografii | Фотографии |  |  | media_library_widget | editor | păstrat |
| paragraph | accordion_gallery_item | field_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | accordion_gallery_item | field_text | Text |  |  |  | text_textarea | editor | păstrat |
| paragraph | accordion_gallery_item | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | accordion_step_item | field_step_label | Step label |  |  |  | string_textfield | editor | păstrat |
| paragraph | accordion_step_item | field_text | Text |  |  |  | text_textarea | editor | păstrat |
| paragraph | accordion_step_item | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | accordion_steps | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | accordion_steps | field_heading | Titlu de secțiune | Заголовок секции |  |  | paragraphs | editor | păstrat |
| paragraph | accordion_steps | field_items | Elemente | Элементы |  |  | paragraphs | editor | păstrat |
| paragraph | brand_list | field_brand_names | Brand names |  |  |  | string_textfield | editor | păstrat |
| paragraph | brand_list | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | brand_list | field_items | Brand names |  |  |  | paragraphs | editor | păstrat |
| paragraph | card_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | card_grid | field_heading | Titlu de secțiune | Заголовок секции |  |  | paragraphs | editor | păstrat |
| paragraph | card_grid | field_items | Carduri | Карточки |  |  | paragraphs | editor | păstrat |
| paragraph | category_cards | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | category_cards | field_heading | Titlu de secțiune | Заголовок секции | Opțional. Titlul afișat deasupra listei. | Необязательно. Заголовок над списком. | paragraphs | editor | păstrat |
| paragraph | contact_card | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | contact_card | field_email | E-mail | Эл. почта |  |  | email_default | editor | păstrat |
| paragraph | contact_card | field_links | Telefoane | Телефоны |  |  | link_default | editor | păstrat |
| paragraph | contact_card | field_title | Numele firmei | Название фирмы |  |  | string_textfield | editor | păstrat |
| paragraph | contact_help | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | contact_help | field_lead | Text |  |  |  | text_textarea | editor | păstrat |
| paragraph | contact_help | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | cta_banner | field_action | Acțiune | Действие |  |  | options_select | editor | păstrat |
| paragraph | cta_banner | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | cta_banner | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | cta_banner | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | cta_banner | field_image | Imagine | Изображение |  |  | media_library_widget | editor | păstrat |
| paragraph | cta_banner | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | cta_banner | field_link | Button link |  |  |  | link_default | editor | păstrat |
| paragraph | cta_banner | field_title | Titlu de secțiune | Заголовок секции |  |  | string_textfield | editor | păstrat |
| paragraph | cta_button_item | field_action | Acțiune | Действие |  |  | options_select | editor | păstrat |
| paragraph | cta_button_item | field_button_style | Aspectul butonului | Вид кнопки | Închis pe fundal deschis. Deschis pe fundal închis. | Тёмная на светлом фоне. Светлая на тёмном фоне. | options_select | editor | păstrat |
| paragraph | cta_button_item | field_label | Etichetă | Подпись |  |  | string_textfield | editor | păstrat |
| paragraph | cta_button_item | field_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | cta_buttons | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | cta_buttons | field_items | Butoane | Кнопки |  |  | paragraphs | editor | păstrat |
| paragraph | directions_hero | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | directions_hero | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | directions_hero | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | directions_hero | field_index_label | Textul de lângă săgeată | Текст у стрелки |  |  | string_textfield | editor | păstrat |
| paragraph | directions_hero | field_items | Direcții | Направления |  |  | paragraphs | editor | păstrat |
| paragraph | directions_hero | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | directions_hero | field_rich_title | Titlu | Заголовок |  |  | text_textarea | editor | păstrat |
| paragraph | fabric_collection_list | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | fabric_collection_list | field_fabric_collections | Colecții țesături |  | Lasă nebifate pentru toate colecțiile publicate. Mostrele (nuanțe, poze, cod) se editează la Structură → Taxonomie → Colecții țesături. |  | options_buttons | editor | păstrat |
| paragraph | fabric_collection_list | field_heading | Titlu de secțiune | Заголовок секции |  |  | paragraphs | editor | păstrat |
| paragraph | fabric_swatch | field_code | Cod |  | Cod intern al nuanței, dacă există. Nu se afișează pe site. |  | string_textfield | editor | păstrat |
| paragraph | fabric_swatch | field_media | Imagine |  |  |  | media_library_widget | editor | păstrat |
| paragraph | fabric_swatch | field_name | Nume nuanță |  | Obligatoriu. Dacă lipsește, cere numele de la client — nu inventa. |  | string_textfield | editor | păstrat |
| paragraph | faq_accordion | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | faq_accordion | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | faq_accordion | field_intro | Introducere | Вступление |  |  | text_textarea | editor | păstrat |
| paragraph | faq_accordion | field_items | Elemente | Элементы |  |  | paragraphs | editor | păstrat |
| paragraph | faq_accordion | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | faq_list | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | faq_list | field_eyebrow | Text deasupra titlului | Текст над заголовком | Rândul scurt de deasupra titlului. | Короткая строка над заголовком. | string_textfield | editor | păstrat |
| paragraph | faq_list | field_faq_category | Temă | Тема | Tema de întrebări afișată. Gol înseamnă toate temele. | Тема вопросов. Пусто — все темы. | options_select | editor | păstrat |
| paragraph | faq_list | field_first_open | Prima întrebare deschisă | Первый вопрос открыт | Deschide prima întrebare când pagina se încarcă. | Открывает первый вопрос при загрузке страницы. | boolean_checkbox | editor | păstrat |
| paragraph | faq_list | field_intro | Introducere | Вступление | Textul de sub titlu. | Текст под заголовком. | text_textarea | editor | păstrat |
| paragraph | faq_list | field_title | Titlu | Заголовок | Titlul listei de întrebări. | Заголовок списка вопросов. | string_textfield | editor | păstrat |
| paragraph | faq_tabs | field_categories | Teme | Темы |  |  | entity_reference_autocomplete | editor | păstrat |
| paragraph | faq_tabs | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | faq_tabs | field_limit | Câte întrebări pe temă | Сколько вопросов в теме |  |  | number | editor | păstrat |
| paragraph | hero_banner | field_actions | Butoane | Кнопки |  |  |  | editor | păstrat |
| paragraph | hero_banner | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | hero_banner | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  |  | editor | păstrat |
| paragraph | hero_banner | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | hero_banner | field_items | Cifre | Цифры |  |  | paragraphs | editor | păstrat |
| paragraph | hero_banner | field_media | Imagine | Изображение |  |  | media_library_widget | editor | păstrat |
| paragraph | hero_banner | field_overlay | Întunecarea fotografiei | Затемнение фото | Întunecă imaginea ca textul alb să fie lizibil. |  | options_select | editor | păstrat |
| paragraph | hero_banner | field_subtitle | Subtitlu | Подзаголовок |  |  | string_textfield | editor | păstrat |
| paragraph | hero_banner | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | hero_video | field_caption | Text pe imagine | Текст на изображении |  |  | string_textfield | editor | păstrat |
| paragraph | hero_video | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | hero_video | field_hero_image_media | Imaginea de copertă | Обложка |  |  | media_library_widget | editor | păstrat |
| paragraph | hero_video | field_hero_video_desktop | Hero video desktop (1920) |  |  |  | media_library_widget | editor | păstrat |
| paragraph | hero_video | field_hero_video_mobile | Hero video mobile (720) |  |  |  | media_library_widget | editor | păstrat |
| paragraph | hero_video | field_hero_video_tablet | Film pentru tabletă | Видео для планшета |  |  | media_library_widget | editor | păstrat |
| paragraph | hero_video | field_hero_video_url | Video URL |  |  |  |  | editor | ascuns |
| paragraph | icon_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | icon_grid | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  |  | editor | păstrat |
| paragraph | icon_grid | field_grid_heading | Titlu de secțiune | Заголовок секции |  |  | string_textfield | editor | păstrat |
| paragraph | icon_grid | field_grid_intro | Introducere | Вступление |  |  | text_textarea | editor | păstrat |
| paragraph | icon_grid | field_grid_items | Elemente | Элементы |  |  | paragraphs | editor | păstrat |
| paragraph | icon_grid | field_grid_variant | Aranjare | Расположение | Cum se așază pictogramele în secțiune. | Как располагаются значки в секции. | options_select | editor | păstrat |
| paragraph | icon_item | field_icon_media | Pictogramă | Иконка |  |  | media_library_widget | editor | păstrat |
| paragraph | icon_item | field_icon_text | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | icon_item | field_icon_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | icon_item | field_show_icon | Arată pictograma | Показывать иконку |  |  | boolean_checkbox | editor | păstrat |
| paragraph | image_card | field_card_image_media | Imagine | Изображение |  |  | media_library_widget | editor | păstrat |
| paragraph | image_card | field_card_kicker | Text mic deasupra | Малый текст сверху |  |  | string_textfield | editor | păstrat |
| paragraph | image_card | field_card_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | image_card | field_card_subtitle | Text | Текст |  |  | string_textarea | editor | păstrat |
| paragraph | image_card | field_card_tag | Etichetă | Метка |  |  | string_textfield | editor | păstrat |
| paragraph | image_card | field_card_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | image_card_pair | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | image_card_pair | field_pair_cards | Carduri | Карточки |  |  | paragraphs | editor | păstrat |
| paragraph | image_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | image_grid | field_heading | Titlu de secțiune | Заголовок секции |  |  | paragraphs | editor | păstrat |
| paragraph | image_grid | field_images | Imagini | Изображения |  |  | media_library_widget | editor | păstrat |
| paragraph | image_grid | field_lightbox_group | Grup de fotografii | Группа фотографий |  |  |  | sistem | ascuns |
| paragraph | image_grid | field_mobile_limit | Câte fotografii pe telefon | Сколько фото на телефоне |  |  | number | editor | păstrat |
| paragraph | image_grid | field_title | Descrierea galeriei | Описание галереи |  |  | string_textfield | editor | păstrat |
| paragraph | image_text | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | image_text | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | image_text | field_facts | Cifre lângă text | Цифры рядом с текстом |  |  | paragraphs | editor | păstrat |
| paragraph | image_text | field_heading | Titlu de secțiune | Заголовок секции |  |  | paragraphs | editor | păstrat |
| paragraph | image_text | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | image_text | field_image | Imagine | Изображение |  |  | media_library_widget | editor | păstrat |
| paragraph | image_text | field_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | image_text | field_rich_title | Titlu | Заголовок |  |  | text_textarea | editor | păstrat |
| paragraph | image_text | field_stat_label | Eticheta cifrei | Подпись цифры | Optional badge label over the image. |  |  | editor | păstrat |
| paragraph | image_text | field_stat_value | Stat value |  | Optional badge number over the image, for example 20+. |  |  | editor | păstrat |
| paragraph | image_text | field_text | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | lead_form | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | lead_form | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | lead_form | field_form_title | Titlul formularului | Заголовок формы |  |  | string_textfield | editor | păstrat |
| paragraph | lead_form | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | lead_form | field_lead_source | De unde vine cererea | Откуда заявка | Value sent to the ERP as the lead source. The webform reads it from this paragraph. |  |  | editor | păstrat |
| paragraph | lead_form | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | lead_form | field_webform | Webform |  |  |  | options_select | editor | păstrat |
| paragraph | legal_data | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | legal_data | field_items | Rânduri | Строки |  |  | paragraphs | editor | păstrat |
| paragraph | legal_data | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | logo_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | logo_grid | field_items | Logouri | Логотипы |  |  | paragraphs | editor | păstrat |
| paragraph | logo_item | field_media | Logo | Логотип |  |  | media_library_widget | editor | păstrat |
| paragraph | logo_item | field_name | Nume, dacă lipsește logo-ul | Имя, если нет логотипа |  |  | string_textfield | editor | păstrat |
| paragraph | page_header | field_actions | Butoane | Кнопки |  |  |  | editor | păstrat |
| paragraph | page_header | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | page_header | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | page_header | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | page_header | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | page_header | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | portfolio_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | portfolio_grid | field_heading | Titlu de secțiune | Заголовок секции | Opțional. Titlul afișat deasupra listei. | Необязательно. Заголовок над списком. | paragraphs | editor | păstrat |
| paragraph | portfolio_grid | field_item_count | Număr de proiecte | Количество проектов | Lasă gol pentru toate proiectele. | Оставьте пустым, чтобы показать все проекты. | number | editor | păstrat |
| paragraph | portfolio_grid | field_show_filters | Filtre vizibile | Показывать фильтры | Afișează filtrele de deasupra proiectelor. | Показывает фильтры над проектами. | boolean_checkbox | editor | păstrat |
| paragraph | product_variant | field_dimensions | Dimensiuni | Размеры |  |  | string_textfield | editor | păstrat |
| paragraph | product_variant | field_erp_item_code | Cod articol în ERP | Код товара в ERP | Codul din softxERP. Îl completează sincronizarea. | Код из softxERP. Его заполнит синхронизация. | string_textfield | sistem | păstrat, doar citire pentru editor |
| paragraph | product_variant | field_image | Imagine | Изображение |  |  | media_library_widget | editor | păstrat |
| paragraph | product_variant | field_is_default | Varianta implicită | Вариант по умолчанию | O singură variantă pe produs. Ea se deschide prima. | Только один вариант у товара. Он открывается первым. | boolean_checkbox | editor | păstrat |
| paragraph | product_variant | field_name | Nume | Имя |  |  | string_textfield | editor | păstrat |
| paragraph | product_variant | field_old_price | Preț vechi | Старая цена |  |  | number | editor | păstrat |
| paragraph | product_variant | field_option_label | Etichetă selecție |  | Textul afișat lângă titlul grupului după alegere, ex. „140 × 200 cm”. |  | string_textfield | editor | păstrat |
| paragraph | product_variant | field_price | Preț | Цена |  |  | number | editor | păstrat |
| paragraph | product_variant | field_short_label | Etichetă scurtă (buton) |  | Textul din butonul de alegere, ex. „140 × 200” sau „2 uși”. |  | string_textfield | editor | păstrat |
| paragraph | project_mosaic | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | project_mosaic | field_heading | Titlu de secțiune | Заголовок секции | Opțional. Titlul afișat deasupra listei. | Необязательно. Заголовок над списком. | paragraphs | editor | păstrat |
| paragraph | project_mosaic | field_item_count | Număr de cadre | Количество кадров | Câte proiecte apar în mozaic. | Сколько проектов в мозаике. | number | editor | păstrat |
| paragraph | project_mosaic | field_space | Tip de spațiu | Тип помещения | Arată doar proiectele din acest tip de spațiu. Gol înseamnă toate. | Только проекты этого типа помещения. Пусто — все. | options_select | editor | păstrat |
| paragraph | rich_text | field_body | Body |  |  |  | text_textarea | editor | păstrat |
| paragraph | rich_text | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | section_heading | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | section_heading | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | section_heading | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | section_heading | field_intro_variant | Mărimea textului introductiv | Размер вводного текста | Standard sau textul mare de sub titlu. | Стандарт или крупный текст под заголовком. | options_select | editor | păstrat |
| paragraph | section_heading | field_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | section_heading | field_rich_title | Formatted title |  |  |  | text_textarea | editor | păstrat |
| paragraph | section_heading | field_section_class | Aranjarea titlului | Расположение заголовка | Layout preset for this heading. Style options (background, width, spacing, anchor) are separate pickers. |  |  | sistem | ascuns |
| paragraph | section_heading | field_section_intro | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | section_heading | field_section_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | section_heading | field_tight_letter_spacing | Litere mai apropiate | Буквы ближе |  |  | boolean_checkbox | editor | păstrat |
| paragraph | showroom_list | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | showroom_list | field_heading | Titlu de secțiune | Заголовок секции | Opțional. Titlul afișat deasupra listei. | Необязательно. Заголовок над списком. | paragraphs | editor | păstrat |
| paragraph | signal_strip | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | signal_strip | field_items | Elemente | Элементы |  |  | paragraphs | editor | păstrat |
| paragraph | slide | field_slide_image | Slide image |  |  |  | media_library_widget | editor | păstrat |
| paragraph | slide | field_slide_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | slide | field_slide_text | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | slide | field_slide_theme | Fundalul slide-ului | Фон слайда |  |  | options_select | editor | păstrat |
| paragraph | slide | field_slide_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | spec_row | field_always_available | Toate valorile sunt disponibile | Все значения доступны (без серых) | Bifat, nici o valoare nu apare gri. Exemplu: picioarele sunt mereu incluse. | Если включено, ни одно значение не серое. Пример: ножки всегда входят в комплект. | boolean_checkbox | editor | păstrat |
| paragraph | spec_row | field_default_option | Opțiune implicită | Вариант по умолчанию | Varianta marcată când pagina se încarcă. Gol înseamnă prima din listă. | Вариант, отмеченный при загрузке страницы. Пусто — первый в списке. | string_textfield | editor | păstrat |
| paragraph | spec_row | field_default_option_index | Default option index |  |  |  |  | sistem | ascuns |
| paragraph | spec_row | field_label | Etichetă | Подпись |  |  | string_textfield | editor | păstrat |
| paragraph | spec_row | field_link | Legătură | Ссылка |  |  |  | editor | ascuns |
| paragraph | spec_row | field_value | Value |  |  |  | string_textarea | editor | păstrat |
| paragraph | stat_item | field_label | Etichetă | Подпись |  |  | string_textfield | editor | păstrat |
| paragraph | stat_item | field_number | Cifră | Цифра |  |  | string_textfield | editor | păstrat |
| paragraph | stats_band | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | stats_band | field_eyebrow | Text deasupra titlului | Текст над заголовком |  |  | string_textfield | editor | păstrat |
| paragraph | stats_band | field_highlight | Cuvânt evidențiat | Выделенное слово | Cuvântul din titlu care apare verde. Scrie doar cuvântul. | Слово из заголовка, которое станет зелёным. Напишите только слово. | string_textfield | editor | păstrat |
| paragraph | stats_band | field_items | Cifre | Цифры |  |  | paragraphs | editor | păstrat |
| paragraph | stats_band | field_link | Legătură | Ссылка |  |  | link_default | editor | păstrat |
| paragraph | stats_band | field_rich_title | Titlu | Заголовок |  |  | text_textarea | editor | păstrat |
| paragraph | store_location | field_address | Address |  |  |  | text_textarea | editor | păstrat |
| paragraph | store_location | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | store_location | field_emails | E-mailuri | Эл. почта |  |  | email_default | editor | păstrat |
| paragraph | store_location | field_geo | Link către hartă | Ссылка на карту | Public map URL for Open in Maps action. |  | link_default | editor | păstrat |
| paragraph | store_location | field_hours | Program | График |  |  | office_hours_default | editor | păstrat |
| paragraph | store_location | field_is_primary | Showroom principal | Основной шоурум | Marks the main store location. |  | boolean_checkbox | editor | păstrat |
| paragraph | store_location | field_links | Telefoane | Телефоны | Store phone numbers as labeled tel links (E.164 URI). |  | link_default | editor | păstrat |
| paragraph | store_location | field_map_query | Căutare pe hartă | Поиск на карте | Query used to build embedded map URL. |  |  | sistem | ascuns |
| paragraph | store_location | field_store_key | Store key |  |  |  |  | editor | ascuns |
| paragraph | store_location | field_text | Rânduri în plus | Дополнительные строки | Additional text lines displayed in store details. |  | text_textarea | editor | păstrat |
| paragraph | store_location | field_title | Store title |  |  |  | string_textfield | editor | păstrat |
| paragraph | text_block | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | text_block | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | text_block | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | video | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | video | field_video_media | Film | Видео |  |  | media_library_widget | editor | păstrat |
| paragraph | video_grid | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | video_grid | field_videos | Filme | Видео |  |  | media_library_widget | editor | păstrat |
| paragraph | webform_block | field_editor_hidden | Ascunsă temporar | Скрыта временно | Nu o văd clienții. O poți arăta din nou de aici. | Клиенты её не видят. Здесь её можно снова показать. | boolean_checkbox | editor | păstrat |
| paragraph | webform_block | field_lead | Text | Текст |  |  | text_textarea | editor | păstrat |
| paragraph | webform_block | field_title | Titlu | Заголовок |  |  | string_textfield | editor | păstrat |
| paragraph | webform_block | field_webform | Webform |  |  |  | options_select | editor | păstrat |
| taxonomy_term | category | field_card_image | Card image |  |  |  | media_library_widget | editor | păstrat |
| taxonomy_term | category | field_card_subtitle | Card subtitle |  |  |  | string_textfield | editor | păstrat |
| taxonomy_term | category | field_card_tag | Card tag |  |  |  | string_textfield | editor | păstrat |
| taxonomy_term | category | field_card_tagline | Card tagline |  |  |  | string_textfield | editor | păstrat |
| taxonomy_term | category | field_complements | Complements |  | Fallback complement cards when a product in this category has no complements of its own. |  | entity_reference_autocomplete | editor | păstrat |
| taxonomy_term | category | field_components | Components |  |  |  | paragraphs | editor | păstrat |
| taxonomy_term | category | field_display_title | Titlu afișat |  | H1-ul paginii. O linie nouă rupe rândul. Gol înseamnă numele categoriei, fără un tipar adăugat. |  | string_textarea | editor | păstrat |
| taxonomy_term | category | field_intro | Intro |  |  |  | text_textarea | editor | păstrat |
| taxonomy_term | category | field_needs_translation | Needs translation |  |  |  |  | sistem | ascuns |
| taxonomy_term | category | field_show_on_home | Show on home |  |  |  | boolean_checkbox | editor | păstrat |
| taxonomy_term | category | field_title_emphasis | Cuvânt evidențiat |  | Fragmentul din titlul afișat care apare verde. Trebuie să fie scris identic în titlu. |  | string_textfield | editor | păstrat |
| taxonomy_term | fabric_collection | field_colors_count | Număr variante |  |  |  | number | editor | păstrat |
| taxonomy_term | fabric_collection | field_fabric_type | Tip |  |  |  | options_select | editor | păstrat |
| taxonomy_term | fabric_collection | field_martindale | Martindale |  |  |  | number | editor | păstrat |
| taxonomy_term | fabric_collection | field_properties | Proprietăți |  |  |  | string_textfield | editor | păstrat |
| taxonomy_term | fabric_collection | field_swatches | Mostre |  |  |  | paragraphs | editor | păstrat |
| taxonomy_term | space_type | field_card_subtitle | Card label |  | Short label on a portfolio card. The term name stays on the filter. |  |  | editor | păstrat |
