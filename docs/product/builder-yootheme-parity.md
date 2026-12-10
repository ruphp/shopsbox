# Паритет Native Builder С YOOtheme

Дата сверки: 2026-12-10. Базовый HEAD исходной инвентаризации: `447889d`, поверх него есть совместные изменения. Это инвентаризация и чеклист, не отчёт о production и не заявление о полном паритете. Ниже отдельно отмечены последующие source/UI-обновления и границы их проверки.

## Границы И Статусы

- Цель пользователя: полноценная модель `секция -> строка -> колонка -> элемент`, полный согласованный набор элементов и настройки контейнеров, а не 12 кнопок, названных полным набором YOOtheme.
- `[x]` означает конкретную узкую возможность, найденную в текущем коде. Это не означает полного соответствия всем настройкам YOOtheme, пользовательского одобрения или публикации.
- `[ ] Частично` означает, что аналог есть, но у него отсутствуют перечисленные возможности. Такой пункт нельзя закрывать целиком по наличию имени типа или похожего demo-блока.
- `[ ] Schema-only` означает, что найдена серверная схема, но не подтверждена полная цепочка Add Element -> настройки -> preview -> сохранение -> reload -> публичный renderer.
- `[ ] Нет` означает, что самостоятельного элемента/контрола в проверенной цепочке нет. Возможность вручную собрать похожее из текста/HTML не закрывает пункт.
- `[ ] Решение` означает отдельное продуктовое, техническое или безопасностное согласование. Общая просьба о YOO-подобном builder не отменяет прежние явные ограничения автоматически.
- Текущий worktree меняется параллельно. Перед закрытием каждого пункта повторно сверить все слои, а не только данный снимок.

## Источники

Официальные страницы сверены 2026-12-10:

- [Element Library](https://yootheme.com/docs/joomla/element-library) - каталог и границы библиотек.
- [Basic Elements](https://yootheme.com/docs/joomla/basic-elements), [Multiple Items Elements](https://yootheme.com/docs/joomla/multiple-items-elements) - сверка имён типов.
- [System Elements](https://yootheme.com/docs/joomla/system-elements) - отдельная CMS-зависимая группа.
- [Sections](https://yootheme.com/docs/joomla/sections), [Rows](https://yootheme.com/docs/joomla/rows), [Elements](https://yootheme.com/docs/joomla/elements) - сверка групп настроек и актуальных отличий от старого локального снимка.

Локальный исходный референс, прочитан без запуска и копирования vendor:

```text
D:/Projects/roofperm/migration/fjord_demo/web/templates/yootheme/vendor/yootheme/
  builder/elements/<type>/element.json
  builder/elements/<type>/element.php
  builder/elements/<type>/templates/
  builder-joomla/elements/
  builder-joomla-source/elements/pagination/
  builder-newsletter/elements/newsletter/
```

Перечень полей контейнеров ниже основан прежде всего на этих локальных схемах и шаблонах. Актуальная документация дополнительно описывает, например, произвольную высоту, focal point, семантический HTML, шесть колонок, Menu и Search Ordering. Старый локальный снимок не равен полной текущей версии YOOtheme.

Дополнительное подтверждение композиционной модели: четыре предоставленных ZIP Tomsen Brody, Gravity Tower, Circle и Framerate. Исследованы в памяти, Joomla не устанавливалась. В каждом есть `installation/sql/mysql/custom.sql`; home menu 101 ведёт на article 1; layout JSON находится в комментарии `#__content.fulltext`, глобальная конфигурация - в `#__template_styles.params.config`, модульные деревья - в `#__modules.content`. У четырёх homepages соответственно 6/7/7/6 секций. Ни один их hero не требует трёх слайдов. Это референсы структуры, не материал для копирования фото, vendor или видеофункций.

## Фактическая Native База

Проверяемая цепочка:

- [LayoutDocumentNormalizer.php](../../backend/src/Tenant/Application/Service/LayoutDocumentNormalizer.php) - allowlist типов, значения, ссылки на media, структурные лимиты, responsive и `source_preset`.
- [layout-editor.js](../../backend/public/assets/layout-editor.js) - Add Element, значения новых элементов и настройки.
- [layout-structure.js](../../backend/public/assets/layout-structure.js), [editor-navigation.js](../../backend/public/assets/editor-navigation.js), [page-layout-editor.js](../../backend/public/assets/page-layout-editor.js) - дерево, навигация, команды и подсветка.
- [_layout_section.html.twig](../../backend/templates/storefront/_layout_section.html.twig), [layout-blocks.css](../../backend/public/assets/layout-blocks.css) - публичная отрисовка контейнеров и элементов.
- [UpdateStoreAppearanceUseCase.php](../../backend/src/Tenant/Application/UseCase/UpdateStoreAppearanceUseCase.php), [MerchantPageLayout.php](../../backend/src/Tenant/Application/Service/MerchantPageLayout.php) - round-trip и ограничения поверхностей.
- [LandingSectionPresets.php](../../backend/src/Tenant/Application/Service/LandingSectionPresets.php), [landing-section-presets.js](../../backend/public/assets/landing-section-presets.js) - библиотека готовых страниц/секций и restore, не каталог отдельных типов.

На входе сверки Add Element содержал 12 типов: `heading`, `text`, `image`, `button`, `products`, `categories`, `accordion`, `form`, `quiz`, `promotion`, `html`, `divider`. Это native subset, НЕ полный YOO-каталог.

После исходных 12 типов добавлены семь presentational типов (`list`, `quotation`, `alert`, `code`, `icon`, `description_list`, `table`), четыре media-типа (`panel`, `overlay`, `grid`, `gallery`) и `contacts`. Текущий Add Element, дерево главной/страниц и preflight регистрируют 24 native типа. Это не полный набор YOOtheme, в том числе потому, что шесть наших типов относятся к commerce/lead/public-store данным: products, categories, contacts, form, quiz, promotion.

Обновление contacts/text/типографики: `contacts` имеет пустой title и три включённых по умолчанию переключателя show_phone/show_email/show_address. Значения всегда динамические из публичного StorefrontStoreView; полей частного аккаунта и редактирования телефона/email/адреса внутри элемента нет. `text.format` выбирается plain/html, исходный текст сохраняется без преобразования; html выводится через sanitize_html('app.hero'), не raw. Предел native text - 5000 символов. Для heading/text доступен optional font_weight 300/400/500/600/700/800; отсутствие поля наследует стиль. В инспекторе и preflight есть соответствующие контроли/проверки. Подготовленный browser-сценарий проверяет библиотеку из 24 типов, пустое создание, contacts, format и font_weight при сохранении/reload. DB/browser fixtures до согласованного FREEZE не запускались; полный runtime-паритет этим обновлением не заявлен.

Структурные ограничения снимка: документ version 1, JSON до 131072 bytes, до 16 секций на поверхность, до 48 в документе storefront; до 6 строк в секции, 4 колонок в строке, сумма desktop span = 12; до 12 элементов в колонке и 100 в документе. Эти ограничения - наши серверные правила, не заявленный лимит YOOtheme. Их изменение требует собственного анализа совместимости.

Native products: inspector и schema поддерживают 1-5 карточек в ряд, в том числе сохранение 4/5 без clamping к 3. Это число карточек внутри элемента, не изменение лимита четырёх структурных колонок строки. Контрол native converter появляется только из template в дереве главной; клик проходит unsaved guard. JS-контрол сам ничего не конвертирует и не сохраняет: controller открывает readonly converted candidate, сырой legacy доступен через ?legacy=1, запись происходит только после Save.

## Полный Перечень Типов

Сверенная область: 16 Basic + 16 Multiple Items + 7 System = 39 пользовательских элементов актуальной документации. В локальном `builder/elements` 51 описание: 31 библиотечный элемент, 16 дочерних items и 4 структурных узла. Newsletter находится в отдельном пакете, поэтому не входит в локальные 31.

Все пункты полного паритета пока открыты. Наличие базовой реализации отмечается отдельно в тексте каждого пункта.

### Basic: Все 16

- [ ] **Alert** (`alert`) - Частичный новый аналог: найдены schema/UI/Twig для текста и tone info/success/warning/danger. Runtime-приёмка не подтверждена; нет dismiss/links/title и полного style-набора.
- [ ] **Code** (`code`) - Частичный новый аналог: code/language, ограничения текста, inspector и escaped pre/code renderer найдены. Runtime-приёмка и подсветка синтаксиса не подтверждены; HTML iframe не является Code.
- [ ] **Countdown** (`countdown`) - Нет самостоятельного таймера с датой/timezone/labels и поведением по истечении. Таймер купона в `promotion` не закрывает общий элемент.
- [ ] **Divider** (`divider`) - Частично: native линия с цветом есть. Нет полного набора оформления, малой длины, самостоятельного семантического тега и breakpoint-зависимого выравнивания.
- [ ] **Headline** (`headline` -> native `heading`) - Частично: plain text, H2-H4, контролируемый H1 на home/free, цвет/три размера/выравнивание и font_weight 300-800 по allowlist есть. Нет самостоятельных link/image/icon/decorations/font-family/outline и полного style-набора.
- [ ] **HTML** (`html`) - Частично, намеренно безопасный аналог: sandbox iframe с отдельным документом и ограниченной высотой, не произвольный исполняемый HTML основного DOM. Паритет script/attributes нельзя включать без отдельной модели безопасности.
- [ ] **Icon** (`icon`) - Частичный новый аналог: локальный allowlist, size/color/url, inspector и mask renderer найдены. UI предлагает подмножество server allowlist; полный выбор/паритет настроек и runtime-приёмка не подтверждены. Иконки toolbar сами по себе не закрывают Icon.
- [ ] **Image** (`image`) - Частично: media ID, alt/decorative, ratio и cover/contain есть. Optional max_width - целое 0..1600; optional mobile_image_id разрешается в канонический mobile_image_url из авторизованной медиатеки и выводится через picture/source для max-width: 640px. Отсутствие мобильного поля сохраняет прежний img-output. Это не полный набор YOO Image: нет всего набора link/modal, focal point, width/height transforms, SVG-поведения, shadows/decorations/hover transitions и loading-контрола на элементе.
- [ ] **Newsletter** (`newsletter`, отдельный пакет) - Нет подписки/провайдера/списков/double opt-in/after-submit. Форма обращения не подписывает на рассылку. Согласовать consent, хранение и внешнего провайдера отдельно.
- [ ] **Overlay** (`overlay`) - Частичный native аналог: canonical image, title/meta/text/link/button, ratio/fit, tone и overlay 0-90, inspector и renderer. Нет полного hover/animation/modal-набора. Изолированные media PHP/render и Chromium 1440/390/320 проверки выполнены; это не runtime-приёмка всего редактора.
- [ ] **Panel** (`panel`) - Частичный native аналог: title/meta/text/image/alt/link/button, plain/card, top/left/right, ratio/fit. Самостоятельный Add Element и inspector есть; icon/полный style-набор и весь runtime-паритет не закрыты.
- [ ] **Quotation** (`quotation`) - Частичный новый аналог: text/author, inspector и blockquote/figcaption renderer найдены. Runtime-приёмка не подтверждена; author link/footer и полный набор типографики отсутствуют.
- [ ] **Sublayout** (`fragment`) - Нет вложенных rows/columns как элемента. Текущее дерево фиксировано; Gravity содержит такой fragment. Не подменять его ещё одной верхнеуровневой секцией.
- [ ] **Text** (`text`) - Частично: plain/html до 5000 символов, серверный app.hero sanitizer для html, цвет/размер/выравнивание/font_weight. Выбор формата не переписывает source. Нет WYSIWYG toolbar и полного rich-text/style/drop-cap/text-columns/divider/breakpoint-набора.
- [ ] **Totop** (`totop`) - Нет самостоятельного управляемого элемента возврата наверх с подписью/иконкой и настройками.
- [ ] **Video** (`video`) - Решение V1 ниже. Сейчас не считать реализованным или разрешённым.

### Multiple Items: Все 16

- [ ] **Accordion** (`accordion` + `accordion_item`) - Частично: до 12 title/plain-text пунктов, native details/summary. Нет всего image/link/layout/style-набора и явных настроек initially-open/single-open/multiple-open.
- [ ] **Button** (`button` + `button_item`) - Частично: один label/url/style/new-tab есть. Нет группы item-кнопок с независимыми icons, размерами, full-width, gaps, dialog/offcanvas и модальными целями.
- [ ] **Description List** (`description_list` + item) - Частичный новый аналог: title/text, stacked/horizontal, inspector и dl/dt/dd renderer найдены. Runtime-приёмка и весь набор оформления не подтверждены.
- [ ] **Gallery** (`gallery` + item) - Частичный native аналог: до 24 стабильных item ID, canonical image с необязательной подписью/ссылкой, 1-4 desktop/1-2 mobile columns, ratio/fit/plain/card. Без lightbox, filters и slider; product gallery остаётся отдельным commerce-компонентом.
- [ ] **Grid** (`grid` + item) - Частичный native repeatable panel-grid: до 24 title/meta/text/image/link items, desktop/mobile columns, ratio/fit/plain/card. Нет полного YOO item/style-набора; товары и категории не подменяют этот тип.
- [ ] **List** (`list` + item) - Частичный новый аналог: text/url, plain/bullet/numbered, inspector и ul/ol renderer найдены. Runtime-приёмка не подтверждена; полного icon/image/style/grid-набора нет.
- [ ] **Map** (`map` + item) - Нет карты с несколькими location/marker/popup, viewport/zoom/cluster. Согласовать provider, privacy/consent, ключи и загрузку отдельно; не импортировать настройки из демо.
- [ ] **Nav** (`nav` + item) - Нет свободно вставляемого меню ссылок с items, icons/images/meta, style/grid и active-state. Меню в шапке не равно этому элементу.
- [ ] **Overlay Slider** (`overlay-slider` + item) - Нет универсального overlay-carousel с item-данными и независимыми controls/navigation/responsive параметрами.
- [ ] **Panel Slider** (`panel-slider` + item) - Нет универсального panel-carousel. Слайдер товаров/отзывов не закрывает его поля и настройки.
- [ ] **Popover** (`popover` + item) - Нет background-image с позиционируемыми hotspot items и настройками открытия/drop. Gravity использует такой hero, не три баннера.
- [ ] **Slideshow** (`slideshow` + item) - Частично только как старый отдельный hero-компонент, не общий layout element. Нет свободной вставки, полного item/media/overlay/nav/thumbnail/animation-набора. Не принуждать все оформления к Slideshow.
- [ ] **Social** (`social` + item) - Нет общего repeatable social icon/link элемента с grid/layout/target-настройками. Отдельные системные кнопки не закрывают тип.
- [ ] **Subnav** (`subnav` + item) - Нет самостоятельного горизонтального набора link/active items с вариантами оформления.
- [ ] **Switcher** (`switcher` + item) - Нет tabs/switcher с набором content items, responsive navigation, images/thumbnails и высотой/анимациями.
- [ ] **Table** (`table` + item) - Частичный новый аналог: до 6 columns/20 rows, text cells/striped, inspector, th/td и scroll-wrapper найдены. Runtime-приёмка не подтверждена; весь responsive/media/link/header/style-набор не реализован.

### System: Все 7, Адаптация Не Буквальный Перенос

В локальных пакетах найдены `breadcrumbs`, `module`, `module_position`, `search`, `pagination`. Актуальная документация дополнительно содержит самостоятельные Menu и Search Ordering. Нельзя объявить список полным, сверившись только с локальной core-папкой.

- [ ] **Breadcrumbs** - Нет общего вставляемого layout element с настройками home/current/labels. Использовать нашу store/page/category/product иерархию, не Joomla menu IDs.
- [ ] **Menu** - Наш header navigation уже существует, но не произвольный builder element. Нужен контракт native ссылок/категорий/страниц и active state; Joomla menu tree/module не импортировать.
- [ ] **Module** - Прямого аналога Joomla extension/module registry нет и не требуется. Решить, нужен ли ограниченный реестр наших компонентов; не исполнять чужой PHP/module code и не подменять им commerce.
- [ ] **Pagination** - Native каталог уже пагинируется; свободного элемента, привязанного к разрешённому источнику/запросу, нет. Сохранять текущие query/pagination правила каталога.
- [ ] **Position** (`module_position` в старом снимке) - Joomla module positions не являются нашими слотами автоматически. При необходимости отдельно спроектировать store-scoped slots; не переносить module assignments и системные позиции буквально.
- [ ] **Search** - Native поиск каталога и search-header есть, но произвольного layout element нет. Подключать наш каталог, не Joomla Smart Search и не глобальный поиск чужих магазинов.
- [ ] **Search Ordering** - Native сортировка каталога существует, отдельного builder-контрола нет. Не требовать Joomla hidden menu item; использовать наш allowlist сортировок и тот же источник выдачи.

### Внутренние Items И Контейнеры

Не считать их дополнительными самостоятельными кнопками каталога:

```text
16 дочерних типов локального снимка:
accordion_item, button_item, description_list_item, gallery_item,
grid_item, list_item, map_item, nav_item, overlay-slider_item,
panel-slider_item, popover_item, slideshow_item, social_item,
subnav_item, switcher_item, table_item

4 структурных узла:
layout, section, row, column

fragment = Sublayout, уже учтён среди 32 общих элементов.
```

- [x] Наши `accordion.items` имеют собственные IDs и валидацию текста/лимитов.
- [ ] Общая item-модель: пустой draft, reorder/copy/delete, ID uniqueness в нужном scope, item-level visibility/status и сохранение неизвестных старых данных при миграции.
- [ ] Shared content-item editor и динамическое повторение не реализованы только потому, что есть массив `items` у одного типа.

## Настройки Секции

Ниже чеклист возможностей и всех групп локальных полей section, включая media-panel. Совпадение названий не означает одинаковые единицы, семантику или responsive-наследование.

- [x] S01. Название в дереве: native `label`; стабильный structural `id`. Это не декоративный YOO `title` на странице.
- [x] S02. Собственный HEX фон секции: `background`.
- [ ] S03. Именованные стили default/muted/primary/secondary (`style`) и согласованная inverse-палитра.
- [ ] S04. `preserve_color`: сохранение цветов вложенных элементов поверх inverse-стиля.
- [ ] S05. Gradient/color animation. Актуальная документация расширяет старый снимок; не считать HEX picker полной поддержкой фоновых цветов.
- [x] S06. Авторизованная media-ссылка `background_image_id` и серверное разрешение URL; опубликованный и черновой media usage должны сохраняться.
- [ ] S07. `video`, `video_width`, `video_height`: отдельное решение V1, не активировать через общий background control.
- [ ] S08. `image_width`, `image_height`: управляемая обработка/размеры медиа на уровне секции.
- [ ] S09. `image_loading`: отдельный eager/lazy control; текущее автоматическое поведение не является этим контролом.
- [x] S10. Background renderer использует cover, сохраняя значимую высоту секции.
- [ ] S11. `image_size`: выбор auto/cover/contain/100% width/100% height, а не только фиксированный cover.
- [x] S12. `background_position`: center/top/bottom/left/right.
- [ ] S13. Полная сетка локального `image_position` и произвольный focal point из актуальной документации.
- [ ] S14. `image_effect`: fixed/parallax; `image_parallax_bgx/bgy/easing/breakpoint` и offsets актуальной модели.
- [ ] S15. `media_visibility`: показывать/скрывать только фон по устройству, независимо от содержимого секции.
- [ ] S16. `media_background`, `media_blend_mode`: подложка и режим смешивания; существующий общий HEX фон - только часть задачи.
- [x] S17. Числовое затемнение `background_overlay` 0..90.
- [ ] S18. `media_overlay` / `media_overlay_gradient`: цветной или градиентный overlay, не только чёрное затемнение.
- [x] S19. `text_tone`: auto/light/dark для текста поверх фона.
- [x] S20. `content_width`: inherit/narrow/standard/wide/full; текущие варианты ширины есть.
- [ ] S21. Полный `width` и `padding_remove_horizontal`: независимая ширина/горизонтальные поля; full не закрывает весь набор YOO.
- [ ] S22. `width_expand`: раскрыть только левую или правую сторону, сохраняя противоположную границу контейнера.
- [x] S23. `min_height`: auto/compact/regular/tall/viewport как наши предопределённые минимальные высоты.
- [ ] S24. Полный `height`: произвольные px/vh, viewport minus next section, expand short page и фактический учёт высоты header. Наш preset viewport с фиксированной поправкой - не полный аналог.
- [x] S25. `vertical_alignment`: top/center/bottom. Для эффекта высота должна превышать содержимое.
- [x] S26. Симметричный vertical `padding`: по теме или 0/16/32/48/64.
- [ ] S27. Независимые верхний/нижний padding, `padding_remove_top`, `padding_remove_bottom`; горизонтальные padding отдельно.
- [ ] S28. `overlap`: управляемое перекрытие соседних секций с безопасной мобильной геометрией.
- [ ] S29. `sticky`: section cover/reveal.
- [ ] S30. `header_transparent` и `header_transparent_noplaceholder`: интеграция именно первой секции с шапкой. Существующий прозрачный фон header сам по себе этого не делает.
- [ ] S31. `animation`, `animation_delay`: анимации содержимого секции, задержки и исключения для дочерних элементов; reduced-motion обязателен.
- [ ] S32. Декоративный `title`, `title_position`, `title_rotation`, `title_breakpoint`; не заменять им semantic heading.
- [x] S33. Секция может не входить в список включённых storefront sections; у обычных страниц есть `enabled`. Это существующее скрытие, не все варианты YOO draft/status.
- [ ] S34. Единый `status` контейнеров/элементов/items с согласованным editor-only отображением.
- [ ] S35. `source`: общая авторизованная привязка динамических полей секции. Существующие products/categories не равны общему field resolver.
- [ ] S36. Пользовательские DOM anchor `id`, `class`, `attributes`, scoped `css`, semantic HTML tag. Внутренние IDs уже есть, но произвольный исполняемый ввод запрещено объявлять поддержанным.

Поля `_media` и другие служебные кнопки схемы являются способом открыть inspector, не самостоятельными визуальными возможностями. Все section media-настройки должны редактироваться через реальные контролы; наличие свойства в demo JSON недостаточно.

## Строки И Колонки

### Строка

- [x] R01. Пустая строка с одной колонкой; состав 1/2/3/4 колонки и асимметричные desktop spans из 12.
- [x] R02. Ручная смена desktop span с балансировкой соседей и сохранением содержимого.
- [ ] R03. Полный `layout` / `_layout`: пятые/шестые доли, до шести колонок в актуальной документации; старый локальный снимок содержит пятые доли. Native max 4 и сетку из 12 нельзя молча округлять до 1/5.
- [ ] R04. Fixed/auto/expand widths, минимумы/максимумы, а не только доли.
- [x] R05. Native responsive row: tablet/mobile count и gap, наследование, mobile inherit.
- [ ] R06. Полная breakpoint-модель `width_default/small/medium/large/xlarge`, `order_first` и её семантика наследования. Наши desktop/tablet/mobile - не все пять уровней YOO.
- [x] R07. `gap` 8/16/24/32 и overrides tablet/mobile.
- [ ] R08. Независимые `column_gap` и `row_gap`, включая collapse/0. Сейчас одно значение не закрывает оба направления.
- [ ] R09. `divider` между колонками.
- [ ] R10. Горизонтальное выравнивание/распределение колонок в строке, описанное актуальной документацией.
- [ ] R11. Собственный `width`, `padding_remove_horizontal`, `width_expand` строки, не превышающий секцию.
- [ ] R12. Собственный `height` / fixed px / viewport для ряда колонок.
- [ ] R13. `margin`, `margin_remove_top`, `margin_remove_bottom`: независимые интервалы строк. Текущий CSS gap между строками не является inspector-контролом.
- [ ] R14. `match`: одинаковая высота вложенных panel/card items. Растяжение grid tracks само по себе этого не гарантирует.
- [ ] R15. Column parallax из актуальной документации: начало/конец/offsets и конфликт с вертикальным alignment.
- [ ] R16. `status`, публичный `id`, `class`, `attributes`, scoped `css`, HTML tag строки.
- [x] R17. Строки можно перемещать, копировать и удалять в native структуре; последний обязательный контейнер не должен терять содержимое.

### Колонка

- [x] C01. `align`: top/center/bottom для содержимого колонки.
- [x] C02. HEX `background` и media ID/URL для фона колонки.
- [x] C03. `padding`: 0/16/32/48/64 либо без override; `min_height`: auto/compact/regular/tall.
- [ ] C04. `style`, `preserve_color`, `text_color`: собственные theme/inverse/text правила колонки.
- [ ] C05. Полный image media-panel колонки: width/height/loading/size/position/effect/parallax/visibility/background/blend/overlay. Сейчас renderer использует cover/center; отдельного набора таких контролов нет.
- [ ] C06. Column video: решение V1. Фоновые изображения не разрешают видео автоматически.
- [x] C07. Tablet/mobile `span`, `order`, `hidden` в native responsive schema и inspector.
- [ ] C08. Полный набор breakpoint/fixed/auto/expand widths, не только span 0..12 и order 0..4.
- [ ] C09. `position_sticky`: elements within column / column within row / column within section; offset и breakpoint.
- [ ] C10. Новые из документации sticky top/bottom offsets, empty dynamic content и sticky/parallax combinations.
- [ ] C11. Независимые gradient, radius и color animation колонки; global design tokens не дают полного per-column контроля.
- [ ] C12. `source`, публичный `id`, `class`, `attributes`, scoped `css`, semantic tag колонки.
- [ ] C13. Пустые динамические колонки: формально определить collapse-policy без удаления structural IDs и недоступных для редактирования нулевых областей.

## Общие Настройки Элементов

- [x] Простое выравнивание left/center/right, размеры small/normal/large для heading/text; интервалы before/after 0/8/16/24/32/48/64.
- [x] Optional font_weight для heading/text: 300/400/500/600/700/800, с наследованием при отсутствии поля. Native text plain/html с app.hero sanitization; это не arbitrary HTML и не весь rich-text API.
- [x] Их native tablet/mobile overrides и отдельные hidden flags существуют. Полный набор разных breakpoint-наследований YOO не заявляется.
- [ ] Общая модель title/meta/content/image/link с отдельными inspector-настройками частей.
- [ ] Управляемые maxwidth/block alignment и fallback breakpoint, width/height каждого подходящего элемента.
- [ ] Position relative/absolute, offsets и z-index с проверкой наложений и мобильного fallback.
- [ ] Семантический HTML tag независимо от визуального стиля, в том числе H5/H6 там, где это разрешено политикой страницы. Автоматически разрешать несколько H1 нельзя.
- [ ] Общие Name/Status/visibility для элемента и его items; динамические источники с ограничениями tenancy.
- [ ] Анимации, parallax, easing/start/end/offsets/target/breakpoint, управление reduced motion и отключением эффектов.
- [ ] Scoped CSS/classes/attributes: разрешённые формы ввода, CSP, sanitization, отсутствие script/event-handler/URL обходов. HTML iframe не заменяет эти контроли.
- [ ] Безопасное преобразование одного типа в другой с предупреждением об утрате полей. Отдельный explicit converter готовится родителем как ручной preview + Save для тестового магазина, без reset аккаунта/товаров. Это не автозапуск, не миграция и не основание молча терять source HTML.
- [ ] Полный per-element checklist перед реализацией: сверить локальные `fields`, `defaults`, `panels`, imported `element.php`, шаблоны и общие поля `builder/config`. Этот документ полон по инвентарю типов и контейнерным группам, но НЕ выдаёт краткое описание типа за исчерпывающий список сотен его индивидуальных параметров.

## Синяя Подсветка: Обязательный Контракт

Явная просьба пользователя сохраняется независимо от расширения каталога. Нельзя заменить её подсветкой только элемента или только карточки в дереве.

Уточнение владельца: hover подсвечивает только соответствующий объект на противоположной стороне редактора. Левая панель под курсором -> контур только справа; правый предпросмотр под курсором -> контур только слева. На стороне под курсором синей рамки нет, в том числе оставшейся от предыдущего наведения. Обе стороны одновременно не обводить. Это правило наведения, а не изменение поведения клика или инспектора.

- [x] В source есть selectors и обработчики для section/row/column/element в основной навигации и редакторе страниц, `navigation-highlight`, `navigation-tree-highlight`, `data-builder-outline-label`.
- [x] Локальная доводка использует синюю рамку `#1e87f0`, 1px, inset outline без подписи. При hover на активной стороне открываются действия, на пассивной остаётся только рамка. Прокрутка в обе стороны - отдельная команда с иконкой мишени. Это не полная runtime-приёмка всех комбинаций.
- [ ] Hover/focus на **секции** слева -> ровно соответствующая секция справа; hover справа -> соответствующий узел слева.
- [ ] Та же двусторонняя проверка для **строки**.
- [ ] Та же двусторонняя проверка для **колонки**.
- [ ] Та же двусторонняя проверка для **элемента**.
- [ ] У вложенных узлов подсвечивается ближайший действительный уровень; рамки всех предков не накладываются одновременно. Подпись не закрывает content/controls.
- [ ] Hover не прокручивает страницу. Отдельная команда «Показать в предпросмотре» прокручивает явно; click/select открывает нужный inspector.
- [ ] После mouseleave/focusout корректно восстанавливается selection; нет залипания старого ID после rerender/undo/смены поверхности/iframe.
- [ ] Keyboard focus и touch доступны без зависимости от hover; скрытые/пустые nodes можно найти и выбрать в дереве, не создавая публичных пустых блоков.
- [ ] Проверить все четыре уровня на home/catalog/product и обычной странице, Chrome 1440/390/320 и Firefox 390, с background-only и пустыми колонками.

Доказательства source: [appearance-canvas.css](../../backend/public/assets/appearance-canvas.css), [layout-canvas.css](../../backend/public/assets/layout-canvas.css), [editor-navigation.css](../../backend/public/assets/editor-navigation.css), `layout-structure.js`, `editor-navigation.js`, `page-layout-editor.js`. Существующие assertions hover для отдельных элементов не закрывают четыре полные двусторонние матрицы.

## Сохранить Native Commerce И Библиотеки

- [x] `products` остаётся ссылкой на нашу товарную подборку; `categories` использует категории текущего магазина. Они не являются Joomla Grid/Module.
- [x] `form`, `quiz`, `promotion` - наши отдельные компоненты обращений, вопросов и купонов. Не удалять их ради совпадения с 39 именами.
- [ ] При расширении не менять SKU/variant IDs, цены, остатки, checkout receipts, обычную корзину и отдельный quick-order draft.
- [ ] Сохранить закрытые/non-orderable preview, moderation/noindex, consent документов, tenant/media authorization и лимиты. Демонстрация формы не даёт разрешения отправлять заявки.
- [x] Создание пустой секции и Add Element отделены от ready library. «Оформление» - вариант внутри «Тематики», не ещё одна тематика; ключ `style` остаётся прежним.
- [x] Новая flowers library берёт реальные native секции страниц, включая контейнерные фоны/медиа; архивные пять оформлений и их `source_preset` не подменяются новыми рецептами.
- [ ] При будущем изменении системных originals сохранять версии/ID и смысл restore; не мигрировать чужие страницы автоматически.
- [ ] Личная «Моя библиотека» / element presets / export-import: отдельное решение, не обязательная часть текущего system library. Прежнее ограничение на высший тариф из [backlog](backlog.md) не отменено общим запросом.

## Отдельные Решения

- [ ] **V1 - видео.** В [backlog](backlog.md) оно явно отложено после всех 35 тематик. Новый общий запрос «полный YOO-like builder» неоднозначен и сам по себе не отменяет этот запрет. До отдельного ответа владельца не реализовывать video element, section/column video backgrounds, видео в slideshow/overlay/modal, загрузку/автовоспроизведение или demo-видео. При снятии ограничения отдельно согласовать media ownership/quota/storage, poster, consent внешних embeds, controls, captions, no-autoplay/preload defaults и QA.
- [ ] **S1 - Joomla system adaptation.** Утвердить native контракт Menu/Module/Position/источников, не CMS compatibility layer и не импорт PHP-расширений.
- [ ] **S2 - внешние сервисы.** Newsletter/Map/remote embeds требуют отдельного provider/privacy/cost решения; наличие кнопки не означает готовность сервиса.
- [ ] **S3 - расширенный HTML/CSS.** Утвердить допустимую authoring surface и модель изоляции до добавления произвольных attributes/scripts/style.
- [ ] **S4 - Sublayout и лимиты.** Разрешение на изучение YOO-like структуры не задаёт автоматически глубину вложенности, quotas и модель IDs. Нужен явный контракт без потери старых документов.

## Критерий Закрытия Паритета

Каждый открытый тип и каждый контейнерный control закрывается только после полного цикла:

- [ ] Поля и defaults согласованы с этим checklist; пустой элемент не создаёт marketing/demo text автоматически.
- [ ] Значения доступны в inspector, валидируются сервером и действительно влияют на renderer; неизвестные/поддельные media/source/URL отклоняются.
- [ ] Сохранение/reload, draft/public isolation, undo/redo/copy/reorder/delete и round-trip не теряют данные и IDs.
- [ ] Независимые desktop/tablet/mobile состояния и их inheritance проверены; длинный текст не выходит за границы.
- [ ] Real preview и публичный renderer совпадают; изображения/фоны декодируются, эффекты не скрывают фактическое содержимое, нет blank canvas.
- [ ] Тип с items имеет отдельные тесты на пустые items, лимиты, duplicate IDs, reorder и безопасный контент.
- [ ] Повторный запуск и обновление библиотеки не меняют магазины на GET; архив и source restore работают.
- [ ] Двусторонняя синяя подсветка работает для всех четырёх уровней и после структурных операций.
- [ ] В QA нет реальных order/support/payment/SMS POST; внешняя аналитика и marketing requests не запускаются без согласия.
- [ ] Есть проверенный список фактически реализованных controls, отдельные остаточные gaps и отдельное пользовательское одобрение. Только после этого допустима формулировка о готовом согласованном наборе.

## Доступные Тесты И Ограничение Этой Сверки

Исходники тестов для повторной проверки, а не обещание, что все они проходят на текущем параллельно меняющемся worktree:

- [LayoutDocumentNormalizerTest.php](../../backend/tests/Tenant/Application/Service/LayoutDocumentNormalizerTest.php), [LayoutDocumentNativeElementsTest.php](../../backend/tests/Tenant/Application/Service/LayoutDocumentNativeElementsTest.php), [MerchantPageLayoutTest.php](../../backend/tests/Tenant/Application/Service/MerchantPageLayoutTest.php).
- [LandingSectionPresetsTest.php](../../backend/tests/Tenant/Application/Service/LandingSectionPresetsTest.php), [NativeFlowerKitCompositionTest.php](../../backend/tests/Tenant/Application/Service/NativeFlowerKitCompositionTest.php), [TemplateDemoFactoryTest.php](../../backend/tests/Storefront/Application/TemplateDemoFactoryTest.php).
- [editor-structure.cjs](../../backend/tests/Browser/editor-structure.cjs), [builder-clean-creation.cjs](../../backend/tests/Browser/builder-clean-creation.cjs), [flower-compositions.cjs](../../backend/tests/Browser/flower-compositions.cjs), [layout-preflight-scan.cjs](../../backend/tests/Browser/layout-preflight-scan.cjs).

В `builder-clean-creation.cjs` на момент чтения есть жёсткое ожидание 12 кнопок Add Element. После параллельного расширения каталога это ожидание требует пересмотра владельцем теста; замена числа сама по себе не является приёмкой новых типов.

В этой documentation-only задаче тесты приложения не запускались, схемы/типы/код этим агентом не добавлялись, данные магазинов и vendor/assets не менялись. Ранее полученные 7 tests / 1446 assertions относятся к отдельному срезу library compatibility и не являются доказательством полного паритета YOOtheme.

## Native Conversion Review - 2026-12-10

Отдельная последующая проверка текущего converter/controller/24-type integration во время runtime freeze. Это локальный source review, не production-приемка и не полный паритет YOOtheme.

- Подтверждено по коду: обычный owner GET автоматически собирает native-кандидат для legacy-главной, но не сохраняет оформление. `?legacy=1` обходит конвертер. Изменение theme_settings выполняется только через явное сохранение; preview POST вызывает preview-use-case. GET создает только editor-session token.
- Проверка доступа опирается на owner session и store-scoped settings/media repositories. Контакты используют публичные поля StorefrontStoreView без account fallback; native HTML-текст проходит `app.hero`, а sandbox HTML остается отдельным типом.
- Исправлен отдельно согласованный баг: converted product section содержит один products node, без второго heading с названием подборки. Колонки 1..5 сохраняются без clamp.
- Совместный локальный прогон converter, contacts/text normalizer, contacts/text Twig и UpdateStoreAppearanceUseCase после согласованных исправлений: 119 tests / 1018 assertions PASS. Покрыты authorized images, HTML до 5000 символов, source_preset/custom IDs, canonical normalization и idempotence.
- Исправлено и проверено: convert принимает необязательный третий аргумент storeName. При отсутствии слайдов fallback соответствует home.html.twig: имя магазина, стандартный текст, кнопка каталога и overlay 60 по умолчанию. Исходные hero-поля не дополняются и не переписываются.
- Исправлено и проверено: дополнительные слайды содержат по одному native image с optional mobile_image_id, без responsive-hidden дублирования. URL обеих картинок канонизируются по разрешенным ID. Для mobile-only источника его ID используется и как desktop fallback. В runtime 8611f46 реализованы соответствующие normalizer/picture/media-usage слои; новые 5 исходных оформлений конвертер не заменяет.
- Исправлено и проверено: если в активных home native-секциях уже есть H1, hero получает H2 независимо от порядка секций; иначе H1. Existing nodes не изменяются. Кандидаты проходят настоящий preview-use-case; mocks подтверждают отсутствие записей и flush. Шесть и больше слайдов отклоняются DomainException без усечения исходного hero_slides, согласно текущему save-контракту до 5.
- Исправлено и проверено: ровно 16 home sections и 100 elements допускаются, 17/101 отклоняются. Лимиты учитывают существующие узлы; idempotence проверена на граничных документах.
- QA gap: native-elements-roundtrip.cjs проверяет значения 24 добавленных узлов, но не весь initial document; его generation hash не включает converter/controller/form/sanitizer. Сам этот mutating browser script в данном review не запускался. Нужен отдельный согласованный fixture run после окончательного freeze.

После первоначального read-only review пользователь отдельно разрешил четыре исправления в converter и focused tests; они выполнены и проверены выше. Другие runtime-файлы этим агентом не менялись. Нет commit/deploy, business POST, сброса аккаунта/товаров или изменения merchant stores. Новый release-документ остается у parent.

### Image Verification - Runtime 8611f46

- Дополнительный согласованный visual fix использует редактируемое native-свойство image.max_width: 48 для изображений преимуществ, 64 для аватаров отзывов. Остальным изображениям конвертер это поле не добавляет; legacy-данные не переписывает.
- Последний focused converter run: 44 tests / 655 assertions PASS, включая системные/загруженные изображения, размеры, отсутствие max_width на hero/content и idempotence. Это отдельный более поздний прогон, не замена приведенного выше совместного результата 119/1018.
- По переданному parent результату legacy E2E: фактические размеры изображений преимуществ 48px и аватаров 64px PASS; переключение мобильного изображения подтверждено через currentSrc. В этой documentation-only правке E2E повторно не запускался.
- Runtime зафиксирован в 8611f46. Эта запись меняет только inventory; полный паритет YOO Image или всего YOOtheme не заявляется. Runtime и тесты не редактировались, публикация не выполнялась.
