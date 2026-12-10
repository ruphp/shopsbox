# Product Backlog

## Глоссарий конструктора

- **Тематика** - что продаёт магазин: цветы, косметику, подарки. **Шаблон** - как устроена витрина: композиция, навигация, подача товаров. Для каждой тематики планируем пять шаблонов. **Стиль** - как всё выглядит: цвета, шрифты, оформление кнопок.
- **Макет шаблона** - общие части витрины: шапка (включая мобильный вариант), подвал, мини-корзина, виджет связи. **Мини-корзина** - панель из шапки. **Виджет связи** - плавающая кнопка и открывающаяся по ней панель связи. Ни у того, ни у другого нет отдельной страницы.
- **Основная страница** - системный тип страницы: главная, каталог, карточка товара, корзина. На странице каталога, карточки и корзины есть обязательный компонент; выше и ниже можно добавлять секции. **Информационная страница** - страница с содержанием магазина, например «О магазине» или «Доставка и получение».
- **Секция → контейнер → колонка → элемент** - уровни конструктора. **Элемент** - то, что добавляется в колонку: заголовок, текст, изображение. **Компонент** - элемент со своими данными или сценарием работы. Название компонента не означает, что у него есть отдельная страница: «Купить в один клик» открывает форму для выбранного товара, а не новую страницу.
- **Товарная подборка** - какие товары и как показать в элементе «Товары». **Наименование подборки** помогает выбрать её в админке и сейчас также показывается над товарами. Это не название секции, в которую поставили элемент «Товары».
- **Значение стиля** - исходное значение выбранного стиля. **Ручное переопределение** - своё значение для одного поля. По умолчанию поле наследуется; ручная правка снимает галочку, а повторное включение удаляет переопределение и возвращает значение выбранного стиля.
- **Библиотека** - готовые страницы и секции для вставки. В меню «Добавить элемент» только типы элементов, без заполненных заготовок.
- **Сквозная позиция** - место в макете шаблона: над содержимым, сбоку или под ним. Позиция не привязана к странице сама по себе: страницы показа выбираются у секции в позиции. Если для страницы нет содержимого, позиция не занимает места. Будущие меню смогут назначаться на позиции без отдельного менеджера модулей.

## Native Builder - Текущая Работа 10.12.2026

- [x] Каталог и карточка товара в дереве, вставка без автооткрытия и «Наименование подборки» опубликованы в `ea56d80`. Только 19 файлов, без SEO, миграций и изменений данных магазина. Проверены 937 файлов, 122 Twig-шаблона, HTTPS-демо в Chrome на 1440/390 px и байты всех семи обновлённых ресурсов редактора. Резервная копия: `backend/var/shopsbox-builder-commerce-release/backup.tar.gz`, SHA256 `5e547d326935a118602e72cbb3e13a30f9ed376429a4e43401b0c168622f78b2`.

- [x] Локально: каталог и карточка товара представлены обязательными элементами в обычных секциях с одной колонкой. Настройки открываются по клику на элемент, контекстные плюсы добавляют секции выше и ниже, старые секции сохранены. «Каталог товаров» также можно добавить на Главную, отдельно от элемента «Товары». Поиск, сортировка и пагинация с Главной ведут на страницу каталога.
- [x] Локально: в настройках товарной подборки поле называется «Наименование подборки». Сохранённое значение по-прежнему используется в списке подборок и показывается над товарами.
- [x] Локально: после выбора типа окно закрывается, новый элемент виден на схеме в выбранной колонке, настройки открываются только по явному клику. Проверено на основной и информационной страницах.
- [x] Первый пакет доводки конструктора выложен на прод в `74d66b8`: 11 файлов редактора, без изменения шаблона и данных магазина. Проверены 936 файлов релиза, все 121 Twig-шаблон, демо и контрольные суммы восьми HTTPS-ресурсов. Резервная копия: `backend/var/shopsbox-builder-controls-release/backup.tar.gz`, SHA256 `2802961286b5f082030a7f25ec8849c588d441b35152b9107e38c379d2cb0f12`.
- [ ] После приёмки конструктора собрать новые заготовки с нуля в самом редакторе. Текущий шаблон магазина не переделывать ради проверки редактора.
- [x] Информационные страницы, публикация глазиком, «Макет шаблона» и первый пункт смены тематики и стиля выложены в `4b4ae68`. Резервная копия: `backend/var/shopsbox-builder-pages-release/backup.tar.gz`, SHA256 `64662f730033ede3bf78bcc570477a171469076c6f59a3321202d82a11c0c3f9`.
- [x] Страница «Корзина» выложена в `b248b97` как обязательный компонент с секциями выше и ниже. Предпросмотр пустой и заполненной корзины не отправляет заказ. Пункт «Мини-корзина» в макете шаблона отделён по названию. Проверены 937 файлов, 122 Twig-шаблона и сценарии корзины и информационных страниц на чистой сборке. Резервная копия: `backend/var/shopsbox-builder-cart-release/backup.tar.gz`, SHA256 `d6728ea35444ed69fec8a277a746e404b6286e1d3a580b616fbbbce991de5bef`.
- [x] «Макет шаблона»: общие настройки сайта, отдельные настройки и предпросмотр шапки компьютера и телефона, подвал из обычных секций. Исходный подвал сохранён, свои секции включаются явно; ссылки на документы и управление cookie остаются. В стилях исходные значения отмечены как унаследованные, ручная правка снимает галочку, её включение возвращает исходное значение выбранного стиля.
- [x] Макет и наследование выложены в `691727b`. 1218 PHP-тестов, 122 Twig-шаблона, пять сценариев в браузере на чистой сборке, 937 файлов на сервере и шесть HTTPS-ресурсов. Резервная копия: `backend/var/shopsbox-template-layout-release/backup.tar.gz`, SHA256 `552d9dcfe982d3327c7dbb78f1e92ad9eee8996471364565f15b7f5c4dc6916a`.
- [x] Сквозные позиции и прямой конструктор подвала выложены в `1515df0`. У боковой колонки есть ширина, сторона, отступ, разделитель и точка перестройки. Страницы показа назначаются секциям; существующий подвал не заменяется при правке другой части макета. База и настройки магазина при выкладке не менялись. Резервная копия: `backend/var/shopsbox-shared-positions-release/backup.tar.gz`, SHA256 `f3362e1acd67aa131d76e4a3d1e14279a99e531bc6e240ce078af472b38cdbba`.
- [x] Локально: контейнеры вложены в секции, без служебных подписей в дереве. Колонки имеют независимые вертикальные списки; один элемент растягивается на всю высоту колонки. Размеры взяты из `theme-joomla/assets/css/admin.css`: 21×21 у элемента, 18×15 у контейнера и секции. При наведении элемент слегка темнеет и видны его действия, действия контейнера справа и секции рядом с названием.
- [x] Локально: плюс в пустой колонке открывает выбор элемента именно для неё. Плюс под элементом вставляет после него, плюс на нижней кромке заполненной колонки добавляет в её конец, оторванный плюс справа добавляет пустой контейнер, ниже слева - секцию. Копирование отдельной кнопкой. [Референс YOOtheme](https://yootheme.com/docs/joomla/page-builder#actions).
- [x] Локально: активная сторона показывает свои действия; пассивная - только один синий контур без иконок и подписи. Мишени в обе стороны прокручивают до соответствующего элемента без открытия его настроек. При наведении прокрутки нет.
- [x] Локально: автоматический предпросмотр перевода старых блоков не включает обычное «Сохранить» и не вызывает подтверждение при выходе. Для переноса без редактирования есть отдельное «Применить перенос».
- [x] Приёмка и выкладка native-пакета `0e3d6da`: пять цветочных оформлений целиком из секций/строк/колонок/элементов, отдельная библиотека готового наполнения, чистое создание, синяя рамка одного уровня, разные desktop/mobile шапки и кнопки. Старые оформления на полке в архиве. 1208 PHP-тестов, локальный editor/24-type E2E и HTTPS Chrome/Firefox PASS. [Состав и QA](../releases/native-builder-20261210.md).
- [ ] Полный паритет элементов и настроек YOOtheme отслеживать по [инвентарю](builder-yootheme-parity.md), не объявлять закрытым по одному количеству элементов. Текущий picker содержит24 типа; несколько аналогов частичные.
- [x] Текущая тестовая страница открывается в новой native-структуре без сброса аккаунта/товаров и без публикации на GET. Применение только обычным сохранением, исходные legacy-данные сохраняются. Владелец подтвердил, что других магазинов пока нет.
- [x] Исправить подобранные пары имён и портретов в демо-отзывах; не назначать аватары случайно или по автоматическому определению пола имени. Данные источника исправлены, проверены все9 пар трёх наполненных тематик; сохранённые пользовательские отзывы не перезаписывались.

## Новый Запуск И Демо - Уточнение 10.12.2026

- [ ] Последнее решение владельца по конструктору, 10.12.2026: пересмотреть основу по предоставленному YOOtheme и мобильным демо https://yootheme.com/wordpress-themes. Допустима более сложная структура секция/строка/колонка/элемент ради гибкости; прежнее ограничение не переделывать баннерный компонент не является блокером. Нельзя сводить пять оформлений к одному hero с тремя обязательными слайдами. Hero на мобильном сохраняет выразительную высоту, фотография кадрируется через cover/точку фокуса, не сжимается с height:auto. Секции управляют фоном/медиа/высотой/шириной, сетка и элементы имеют свои настройки. Первая визуальная проба цветовочных оформлений v2 была отклонена. Её заменил опубликованный native-пакет `0e3d6da`, описанный выше; полный паритет YOOtheme остаётся открытой задачей. Все шесть предоставленных ZIP-демо изучены без запуска старого ядра, [разбор сохранён](yootheme-reference-audit-20261210.md). Локально добавлены фон/высота/ширина секций, фоновые и адаптивные колонки, видимость элементов и явная свободная композиция; это не завершение визуального редизайна. Сначала подтвердить фактическую композицию и мобильную подачу, затем переносить на остальные тематики. [Рабочая запись](../releases/flowers-compositions-v2-20261210.md).

- [x] Последнее решение заменяет трёхшаговый сценарий ниже: регистрация аккаунта отдельно; запуск магазина - только1) тематика/оформление/демо и2) название/поддомен/публикация. ФИО/email/телефон не переспрашиваются, аккаунт не меняется. Повторный demo-checkbox на публикации убран, выбор берётся из сохранённого первого этапа. Опубликовано015c45e,921runtimefiles,747PHPtests и полный Chrome1440/390/320+FF390 PASS. Уже выбранные оформление/демо и историю завершённых магазинов не сбрасывали. [Релиз](../releases/two-step-launch-20261210.md).
- [x] Стартовый тур удалён из сценария в host015c45e. SiteWidget выключил только26, сохранил историю;27 остался неактивным неиспользуемым draft. В host убраны кнопка/автовызов/claim/SSR-маркеры; обзор25 после публикации, помощь и юридическое напоминание остаются.
- [ ] Новое направление оформления: для каждой из35 тематик5 полноценных вариантов с собственной композицией, навигацией, баннерами и подачей товара, а цвета/шрифты дополнительно редактируются внутри варианта. Цель175 тематических оформлений на пяти структурных основах, не875 ручных сайтов. [Пять семейств по просмотренным демо inSales](template-interface-families.md): каталог, промо-витрина, брендовая витрина, коллекции, лендинг. Это исследование/направление, новые175 вариантов пока не реализованы. Скриншоты старта inSales сохранены как референсы, не задача добавлять несуществующие каналы продаж.
- [ ] На потом по референсу конструктора inSales: локальные Undo/Redo внутри открытого раздела для несохранённых изменений. Отделить от удалённой истории сохранённых версий; не возвращать её скрытно. Границы буфера при сохранении/выходе/смене раздела и совместимость с предупреждением о несохранённых изменениях проверить при реализации. В двухшаговый релиз не входит.
- [ ] Референсы inSales по последующим скринам сохранены [отдельными заметками](template-interface-families.md): «Контент/Дизайн», общие размеры/адаптивность, отдельный расширенный редактор компонента; оплата с подключёнными/доступными способами и отдельной кассой/подключением провайдера; смысловая группировка настроек магазина/заказа/сайта/товаров. Владелец сказал «просто возьми на заметку» - не буквальная копия и не команда реализовать всё сейчас.

- [x] Уточнение после проверки: опубликован account-first запуск07c51fb. Шаг1 - ФИО/email владельца и подтверждённый телефон; шаг2 - тематика/стиль/демо; шаг3 - название магазина/поддомен/публикация без повторных owner-полей. Публичное копирование контактов подтверждается отдельным флажком. Смена email атомарна, CSRF/уникальность/сессия проверены. Повторный адресный сброс тестового магазина выполнен после нового backup и восстановления-репетиции; телефон/вход/другие аккаунты сохранены, первый экран запрашивает данные заново. [Релиз и проверки](../releases/account-first-20261210.md).
- [x] Запуск не перегружен адресами и юридическими текстами. Адрес/реквизиты остаются в настройках после запуска. Демо/пользовательские тексты страниц не перетираются. Дублирующие поля доставки/оплаты убраны из формы настроек и заменены ссылками на системные страницы; старые значения в БД сохранены. Название и выбранные публичные контакты читаются привязанными блоками из магазина, не из личного профиля автоматически. Полноценный генератор юридических документов не заявляется.
- [x] Необязательное напоминание в конструкторе опубликовано: «Проверьте и заполните юридическую информацию магазина» со ссылкой /owner/store/pages, крестиком и store-scoped сохранением закрытия. Это не обязательный шаг и не отметка юридической готовности. Выбран согласованный с SiteWidget native-вариант, тур25/история не меняются.
- [ ] Несколько адресов: настройки «Точки магазина», повторяемые название/город/адрес/график/самовывоз. Публичный юридический адрес продавца - отдельный смысл. Не требовать физическую точку от интернет-магазина; текущий адрес убрать из стартовой формы. Полноценная множественность пока не реализована.

- [x] Дополнение по проверке владельца: отдельный сопровождающий тур 26 ТРЁХ первых шагов подключён и включён на проде. Подсветка текущего действия, продолжение только по сохранённому серверному состоянию, закрытие/пропуск не мешают запуску; повтор вручную. Обзор кабинета 25 предлагается на следующем посещении после публикации, без наложения туров. Прежняя история не очищалась. Host1546c4b, SiteWidget включил только26.is_active; [проверки и backup](../releases/launch-tour-20261210.md).

Этот сценарий заменяет прежний порядок из четырёх шагов ниже. Опубликован на проде: основной пакет `3b87ea5e48e360c4179dd8aa8323f55ae12a3086`, единая индексация в meta/header `6b23b1e4f8d58a4151992aa5857c481802cc4152`. [Проверки, backup и отдельный сброс аккаунта](../releases/guided-launch-20261210.md). Автомодерация контента остаётся незавершённой.

- [x] После подтверждения телефона единый запуск: 1) данные магазина с отмеченными обязательными полями и подтверждённым телефоном; 2) тематика, стиль и два независимых выбора демо; 3) публикация. Не отправлять в конструктор после выбора: «Сохранить и продолжить» возвращает к запуску.
- [x] До завершения запуска блокировать меню на всех экранах, а не только на выборе стиля. Доступны первые шаги, помощь, выход и действия текущего шага. Старые уже запущенные магазины не блокировать повторно.
- [x] Явная публикация открывает заполненный сайт на поддомене в новой вкладке и уведомляет модератора. Не путать публикацию оформления и включение магазина. Не публиковать демо на GET/при выборе стиля без подтверждения владельца.
- [x] После запуска необязательный короткий обзор: оформление, товары/категории и управление демо, данные магазина/телефон. Sitewidget включил отдельный тур 25, отключил старый 6; тур 5 и вся история сохранены. Геометрия настоящего SDK проверена в Chrome1440/390/320 и Firefox390.
- [x] Единичное скрытие демо оставляет обратное включение. Корзина отправляет скрытый пример в архив с подтверждением, не уничтожает историю. «Добавить демо-товары своей тематики» не заменяет свои товары/категории и не плодит дубликаты при повторе.
- [ ] Автомодерация последующих изменений: очередь, причины и ручная проверка, отдельно текст и изображения. ИИ не включён, поставщик и правила требуют отдельной реализации; не блокировать весь магазин по одному неопределённому результату.
- [x] Индексация отдельно от доступности: новый сайт опубликован по ссылке с noindex; владелец подаёт отдельную заявку на индексацию, модератор разрешает после проверки. Отказ по индексации не отключает магазин. Разрешение не гарантирует попадание в поиск и не заменяет модерацию контента.
- [x] Адресный полный сброс тестового магазина «Иван-Чай» / ruphp@mail.ru выполнен после backup и репетиции восстановления. Подтверждённый телефон, пароль, пользователь/роли/тариф сохранены. Каталог пуст, launch_setup.version=3; другие аккаунты и общие/физические файлы неизменны.
- [x] Текущие исправления: независимые фон/текст шапки и подвала, режим «Без фона», личные загрузки без демо-папок, цельные иконки замков, одна структура медиатеки в модалке и полном разделе с актуальными тематическими баннерами.

## Текущая Очередь: Замечания Владельца 10.12.2026

Это актуальные решения по конструктору, медиатеке и покупательскому меню из пользовательской проверки. При расхождении со старыми описаниями ниже действует этот раздел. Незакрытый пункт не считается выложенным на прод только потому, что его обсудили, внесли в код или проверили локально.

Обновление 10.12.2026: пакет интерфейса опубликован в `39150b8e5a1cd15559e211b9f768f1c02e48ab98`; дополнение общей медиатеки опубликовано в `7c5419b7c28dfdf39541687ace7ff888858bed15`. [Релиз и проверки](../releases/owner-feedback-20261210.md). SEO и тур из пункта 7 остаются отдельными незавершёнными задачами, не частью этой выкладки.

### Уже На Проде

- [x] Лёгкие подписи и значения полей конструктора, без наследования жирности; подпись ближе к своему полю, соседние настройки разделены отступом. Desktop/mobile QA, релиз `408c5ba047a07043510622a926568b2ec1fc2248`. [Проверка](../releases/editor-fields-20261210.md).
- [x] Многострочные поля общих форм, включая описание, адрес, юридическую информацию, доставку и оплату: полная ширина, общий шрифт/рамка/focus, изменение высоты только вертикально. Релиз `1aa8a35135cbc0f1df95e9d69c90a840c017b6df`, QA пяти полей на 1440/390/320 px.
- [x] «Фон по стилю» и «Цвет текста по стилю», не «по теме». Отключённые образцы показывают фактические цвета выбранного стиля из предпросмотра, а не условные белый/синий. Проверены собственный цвет, возврат к наследованию и автоматический контраст. Релиз `1aa8a35`.

### 1. Названия И Состав Разделов

- [x] «Макет» переименовать в «Элементы шаблона»: шапка, подвал, корзина, виджет связи и другие общие элементы. Не путать с названием следующего раздела: владелец отдельно уточнил, что «Элементы шаблона» относится к ПЕРВОМУ пункту.
- [x] «Шаблоны» переименовать в «Основные страницы»: главная, каталог, карточка товара. Перенести главную сюда из нынешних «Страниц»; её нельзя удалить или скрыть, содержимое редактируется.
- [x] Нынешние «Страницы» переименовать в «Информационные страницы». Внутри различать встроенные страницы с фиксированными URL и собственные страницы владельца, создаваемые с выбранным адресом. Не называть весь раздел «Пользовательские»: там также продавец/контакты, доставка, возвраты, условия, документы.
- [x] Название hero в структуре: «Главный блок (не удаляемый)». Варианты «Баннеры»/«Баннер-блок» для этой строки отменены владельцем. Локально строка изменена, ещё не выпущена.
- [x] Ранее: собственный компонент баннеров сохранялся как прямой выбор картинки, текста, кнопок, слайдов и мобильного вида. Последнее решение 10.12.2026 выше разрешает пересмотреть эту основу по YOOtheme; данный пункт не ограничивает новую архитектуру и не означает обязательность слайдера.

### 2. Сохранение И Шапка Левой Панели

- [x] «Сохранить» убрать с главного меню конструктора. Внутри разделов - компактная кнопка справа от заголовка, не отдельная полная строка. Длинный заголовок переносится, кнопка не перекрывает текст на телефоне.
- [x] Кнопка неактивна до изменений; возврат к исходным значениям снова её отключает. То же поведение для информационных страниц, без автосохранения.
- [x] При выходе из изменённого раздела в общее меню спросить «Выйти из раздела ... без сохранения?»: «Остаться» сохраняет редактируемое состояние, «Выйти без сохранения» действительно отменяет несохранённые изменения. Чистый раздел закрывается сразу. Проверить также переходы через breadcrumbs и правый предпросмотр, не только «Назад».
- [x] «Проверка» только в главном меню конструктора, не внутри каждого раздела. Где уже есть «Библиотека», перенести её на место проверки в шапке панели, без дублирования ниже в списке.
- Опубликовано в `39150b8`. `section-save-navigation.cjs` проверяет dirty/revert, stay/discard, реальный Save, библиотеку, проверку и 1440/390/320 px; более ранний `manual-page-save.cjs` проверяет ручное применение страницы. Старые browser-сценарии с названиями «Макет»/«Страницы» не считаются актуальной проверкой нового меню, их адаптация остаётся техническим follow-up.
- Ручное сохранение сразу применяет оформление/страницу. Не возвращать историю версий, автосохранение или промежуточный черновик оформления. Публикация/доступность всего магазина - независимая надстройка владельца/модератора, Save её не меняет.

### 3. Визуальная Медиатека

- [x] Вместо выбора картинки по имени в узкой панели: видимое превью выбранной картинки и большой визуальный picker с сеткой/списком, поиском, папками, загрузкой и явными «Выбрать»/«Отмена». Единообразно для баннеров/mobile, категорий, контентных картинок, логотипа, изображений элементов, преимуществ и отзывов.
- [x] Корень: одна папка «Системная» с замочком, рядом личные папки и файлы владельца без папки. Внутри системной: «Баннеры», «Логотипы», «Иконки», «Аватары», отдельная группа остальных изображений.
- [x] Внутри баннеров и других тематических изображений - папки тематик, например «Цветы», «Косметика и парфюмерия», «Подарки и товары для дома». Тематические логотипы также разделить; общие иконки/аватары не привязывать к чужой тематике искусственно. Не выводить всё вперемешку. Показывать путь и давать возврат к родителю.
- [x] Системные папки и файлы помечены замочком: только выбор, без загрузки, создания папок, переименования или удаления внутри них. Личные папки без замка. Общие файлы не копировать на магазин и не учитывать в пользовательской квоте; заменить/отвязать картинку у себя можно.
- [x] Проверить применение только после выбора/сохранения, отмену без изменения картинки, ошибки/повтор загрузки, собственную загрузку и папку, CSRF, привязку к магазину и изоляцию чужих файлов; мобильную прокрутку, длинные пути, доступность footer/close и реальные непустые изображения.
- Статус: picker и иерархия опубликованы в `39150b8`, `visual-media-workflow.cjs` прошёл E2E: реальные файлы, папки, private upload, авторизация/store/CSRF, ошибка и отмена, desktop/mobile. Дополнение `7c5419b` открывает иконки и аватары и в общем выборе, без пустых системных папок и дублирования. «Моя библиотека»/экспорт, внешние фотостоки и обязательные sublayout вне пакета; маркировка фотографий отменена.

### 4. Пользовательские Страницы В Демо

- [x] В демо-контенте каждой тематики создавать 1-2 примера обычных пользовательских страниц со своими URL и редактируемым содержимым. Пример пары: тематическое «О магазине» плюс «Как выбрать букет» для цветов, «Как подобрать уход» для косметики, «Как выбрать подарок» для подарков. Не размножать страницу о подарках на все темы.
- [x] Описывать примеры в данных конкретной тематики и проверять наличие/валидность для всех доступных и последующих тематик; не делать одно универсальное наполнение. Пять стилей одной темы используют согласованные тематические страницы.
- [x] Создавать только при согласии на демо-контент на явном первом POST. Отдельный выбор демо-товаров не включает страницы сам по себе. Повтор идемпотентен, существующие страницы/URL/тексты владельца не перезаписываются. Не дописывать страницы существующим магазинам на GET или при выкладке.
- [x] Примеры видны в информационных страницах, доступны для выбора в меню и имеют рабочие ссылки в публичных демках. Не выдавать их за юридические документы, не публиковать недозаполненные обязательные документы и не открывать весь магазин побочным эффектом.
- Статус: опубликовано в `39150b8`: две страницы в данных каждой из трёх тематик, общие для её пяти стилей. Поддержка публичных demo routes и ссылок footer; проверены все 30 demo pages, четыре режима наполнения, повтор и сохранность существующей страницы владельца.

### 5. Выбор Страниц В Меню

- [x] Использовать СУЩЕСТВУЮЩУЮ связку «Назначение: Страница магазина» -> «Адрес или страница». Новый дублирующий выбор не нужен: владелец показал, что контрол уже есть, но список пуст.
- [x] Проверить наполнение ранее созданными встроенными и пользовательскими страницами, включая демо-примеры; понятные названия/статусы и обновление после создания/изменения/удаления без перезагрузки редактора. Не создавать ссылку на заведомо недоступную публичную страницу молча; неопубликованные записи обозначать явно.
- [x] «Свой адрес» переименовать в «Внешняя ссылка», оставить для URL чужого ресурса. Владелец согласился: этот тип не удалять. Страницы своего магазина выбирать по внутренней ссылке, не заставлять копировать URL вручную.

### 6. Модуль Кнопки Покупателя

- [x] «Выйти из витрины» убрать из storefront-шаблона полностью. Это не навигация магазина и не пункт меню покупателя; служебный возврат владельца находится снаружи витрины/в панели конструктора. Локально строка удалена, на проде это ещё не подтверждено.
- [x] Кнопка для ПОКУПАТЕЛЯ, не владельца: иконка пользователя слева, рядом «Войти» для гостя или имя вошедшего покупателя; клик открывает его меню. Не подставлять имя/email владельца и не показывать его кабинет в шаблоне, который он настраивает для покупателей.
- [x] Видимость привязана к регистрации/кабинету покупателей. Отключён - кнопки нет. Включён - гость видит вход, авторизованный покупатель своё имя/меню. Аккаунт владельца и store-scoped сессии покупателей независимы; выход покупателя не завершает вход владельца.
- [x] Логика в «Покупатели -> Настройки»: существующие режимы без регистрации, регистрация по желанию с гостевым заказом, регистрация обязательна. Не дублировать бизнес-переключатель в редакторе и не менять правила checkout обходным способом.
- [x] В конструкторе «Элементы шаблона -> Шапка -> Кнопки пользователя» - внешний вид: иконка, подпись, показ имени; ссылка к настройкам регистрации, если отключена. Предпросмотр «Гость / Покупатель» без настоящего входа, отправки кода, выхода, заказа или изменений аккаунта.
- [x] Минимальный доступ покупателя: собственный профиль/контакты, собственные заказы и статусы, выход. Избранное может работать без регистрации. Чужие заказы, цены и админка недоступны всегда; отмена заказа/возвраты/новые роли не обещаются без отдельной реализации.
- Статус: опубликовано в `39150b8`, переиспользованы действующие BuyerAccounts и политика checkout. Настройки подписи/имени и предпросмотр находятся в «Элементы шаблона -> Шапка -> Кнопки магазина», рядом с корзиной; ссылка ведёт в настройки регистрации. Проверены настоящий локальный вход по тестовому коду без отправки, профиль, выход, независимость owner session, отсутствие кнопки при отключённой регистрации и отсутствие реального аккаунта в preview.

### 7. Смежные Незакрытые Пункты

- [ ] Довести SEO-поля товаров/категорий, Product/Offer и sitemap магазина по разделу «SEO Storefront Release 2026-12-09» ниже. Локальные файлы/миграция не означают выкладку. Автоматически использовать фактические цены, доступность, фото и описания; не выдавать вымышленные оценки за реальные отзывы магазина.
- [ ] Новый короткий тур после применения темы/стиля: левая панель, выбор/изменение/скрытие блока справа, смена телефона, ручное сохранение. Пропуск и повтор через помощь, без обязательной блокировки. Старые формулировки тура о черновике/отдельной публикации оформления заменить; внешний SiteWidget и его данные не править исподтишка.
- [ ] Перепроверить центровку крестиков/иконок и прокрутку модалок во всех изменённых окнах. Разобрать замечания проверки формы/квиза: отсутствующие ссылки на опубликованные политику и согласие должны объясняться и вести к нужной настройке; не устранять предупреждение фиктивной публикацией документов.
- [ ] Перед production release: изолировать незавершённые SEO/медиатеку от проверенного пакета; учесть новые runtime-иконки, backup/rollback, cache keys, Twig/PHP lint, отсутствие чужих изменений и browser QA. После выкладки обновить статусы здесь с фактическим commit/receipt. Не отмечать весь список выполненным одной общей фразой.

## Active Sequence: Native Storefront Components, Then 35 x 5 Kits

Production update 2026-12-09: constructor, common section library, both five-style themes, storefront components, quota/branding changes and public template gallery are published as `fd438ab791ffba60333c179d85c5761d8d97d5c3`. Five additive migrations applied, 60 total; 857 runtime files verified. Existing business data preserved; actual owner pages checked READ ONLY. [Publication record](../releases/template-library-production-20261209.md). The next gate is the owner's production/user test, followed by registry topic 03 Cosmetics/Perfume.

Mobile carousels default to one full card plus a next-card hint, with an independent per-block 1..4 mobile-column setting. Desktop columns remain separate. [Implementation and QA](../releases/carousel-mobile-columns-20261209.md). Included in the production release above.

Second complete local theme: [Gifts And Homeware - Five Styles](../releases/gifts-five-styles-20261209.md). Five styles/15 banners, 10 cards/14 buyable positions, two-property packaging combinations, corporate gift inquiry, thematic logo/favicon, shared library and original recovery. Next gate is the owner's requested production/user test, not immediate unreviewed mass rollout. After this gate, continue the registry from 03 Cosmetics/Perfume downward; do not skip around or silently claim 35 kits ready.

Native favorites, forms/quiz, coupons/promotion/delivery progress, catalog search, product badges/previous prices/related products, quick view and consent-gated merchant analytics are included in the release above. Flowers has 10 products and five complete native demo styles, three distinct photo banners each. [Scope and checks](../releases/storefront-flower-styles-and-merchandising-20261209.md). Appearance selection is available; safe thematic product seeding and revised onboarding remain pending.

Branding follow-up, local: dedicated logo selection/upload in the native editor; one thematic SVG with identical logo/favicon files, colored by style; mandatory final footer credit on effective Free, hidden on active paid plans. [Rules and QA](../releases/storefront-branding-20261209.md). No arbitrary user favicon customization or uploaded SVG execution.

Latest owner direction, 2026-12-08: [Frontend Components And 35 x 5 Plan](storefront-components-35x5-plan.md) is the current sequencing and scope reference. This supersedes the earlier 25-theme/three-palette production estimate, not the underlying market evidence.

- [x] Audit existing storefront blocks and competitor-facing conversion patterns. Existing hero slider, categories, collections, benefits, editorial content, manual reviews and FAQ must be reused, not counted as missing.
- [x] Extend the agreed native editor component library: forms/callbacks, merchant contact widget, promotions/coupons, real-deadline timers, consent-gated analytics, popups and linear guided selection. Broader analytics/counters and advanced components remain separate work.
- [x] Ship the minimum receiving/configuration backend required by these working components; advanced CRM, campaigns, channel integrations and unrelated back-office work remain deferred.
- [ ] Revise the appearance onboarding step: choose theme and one of five styles, optionally populate demo products/content with a recommended explanation, or choose no demo content. Examples/defaults do not complete the four steps.
- Latest sequencing correction 2026-12-09: finish the agreed shared landing elements, then ALL FIVE Flowers styles and their checks before continuing Gifts/Home. Preserve the earlier second-theme pilot without expanding it now. Keep all four onboarding steps unchanged.
- [x] Local pilot of both confirmed themes: 10 product cards, three photographic banners, categories/curated blocks, real demo coupon, quiz, callback, FAQ, editable native settings. [Scope and provenance](../releases/storefront-kits-pilot-20261209.md). Not deployed or wired into default store creation; no new onboarding completion flags.
- [x] Local Flowers pilot: five populated styles, one shared source catalog, 15 distinct banners, native editor draft/publish and desktop/mobile checks. No automatic changes to merchant stores.
- [ ] Expand to 35 themes x 5 styles = 175 kits, each with three banners = 525 banner compositions. Reuse one demo catalog/content base per theme across its five styles, with meaningful layout/type/photo differences and safe store-scoped adoption.
- [ ] Add components to the editor as configurable, optional native blocks/widgets, not just fixed elements embedded in demos. Public kit selection/demos and adoption must match what the editor can actually produce.

All unchecked items remain planned. The agreed constructor/first-theme baseline is covered by [Constructor And Flowers Baseline](../releases/constructor-flower-baseline-20261209.md) and included in the production release above. Automatic thematic product seeding, onboarding, remaining themes and broader components are not implied complete. No legal guarantee is implied.

### Local Implementation: Forms And Inquiries

- [x] Add one native form element with inquiry/question/callback modes and editor settings, preview protection, draft persistence and published-store submission gates.
- [x] Add store-isolated owner inquiries with bounded listing and new/processing/closed status handling.
- [x] Add CSRF, bounded input/rates, honeypot, receipt deduplication and separate published policy/consent snapshots with unchecked consent.
- [x] Publish the form package after the owner's explicit release authorization, migration/backup checks and production verification. Included in `fd438ab`.
- [x] Add manual popup placement and a store-wide merchant contact widget locally, using this receiving mechanism rather than the platform SiteWidget embed. Native dialog enhancement, no-JS disclosure fallback, preserved drafts/focus and cookie/cart spacing are included; not deployed.
- [ ] Add direct product association for product-question forms; this package retains the source URL only.
- [ ] Add retention/deletion workflows before broader CRM/history expansion; storage is not automatically purged by this package.

Implementation notes: [Storefront Lead Forms](../releases/storefront-lead-forms-20261208.md). Paid bot connections and replies remain separate backlog items.

## Foundational Competitor Gaps - 2026-12-08

### Local Implementation: Coupons And Promotion Block - 2026-12-09

- [x] Ordinary-cart percent/fixed RUB coupons, expiry/start/minimum, global created-order limit, store-scoped owner CRUD and stale-revision protection.
- [x] Server pricing, immutable order discount snapshots, atomic usage/redemption with stock rollback and same-receipt retry; exhausted-code cart clearing uses the reviewed base signature.
- [x] Native editor promotion block with an actual store coupon, copy feedback, configurable CTA and a countdown bound to its true expiry. Public dynamic offer responses are not cached.
- [ ] Production release after a separate backup/migration/runtime/HTTPS gate; local QA is not production availability.
- [x] Independent coupon entry in quick orders, local draft preservation, quote/checkout retry and no ordinary-cart mutation.
- [x] Optional real own-courier free-delivery indicator in header/cart/quick order, with editor draft/publication and no artificial threshold.
- [x] Native linear quiz inquiry: bounded question/answer editor, inline/manual popup, HTML fallback, frozen answer history and existing receipt/consent safeguards. Local QA only.
- [x] Native catalog literal search, same-variant price/availability filters and stable sorting/pagination/history, with owner opt-in and HTML fallback. Local QA only.
- [ ] Attribute/option facets, category-specific filters, fuzzy/full-text search and autocomplete, separate from the completed base catalog controls.
- [ ] Quiz branching/scoring and actual catalog/variant recommendation rules, distinct from the completed linear inquiry flow.
- [ ] Per-customer rules, combinations, fiscal line allocation and tested 1C discount export.
- [ ] Preserve unsent checkout contact drafts across coupon/cart updates without sending PII before the customer submits the order.

Contract and QA: [Storefront Promotions](../releases/storefront-promotions-20261209.md). The broader dynamic-discount and marketing workstreams below remain planned.

Status: planned following the competitor audit. These items complement, not replace, the growth workstreams below. Prioritize a reliable ordinary sale before advanced automation; no runtime or pricing changes are implied.

- [ ] Registration/onboarding reliability: actionable verification failures, accurate delivery states and a recoverable launch flow. Provider acceptance must not be presented as delivery to the merchant's phone.
- [ ] Online payment by card/SBP through a supported provider: server-confirmed payment state, verified callbacks, idempotency, cancellation/refund reconciliation and receipt/fiscalization integration boundaries. Current payment instructions are not online acquiring.
- [ ] Self-service own-domain connection: ownership/DNS verification, TLS, canonical routing, clear pending/error states and safe disconnection. Existing subdomains continue to work; current support-assisted domain terms are not a completed self-service workflow.
- [ ] Storefront search, relevant filters and sorting: name/SKU queries, price, availability and applicable product/variant properties, with mobile controls and understandable empty results.
- [ ] Complete the delivery lifecycle beyond existing ApiShip quotes/PVZ: create shipments, obtain labels, expose tracking/status changes and handle cancellation/retries without duplicating shipments.
- [ ] Product trust/retention: genuine customer reviews with moderation and clear provenance; assess favorites separately after the essential discovery/purchase flow. Never populate merchant kits with invented real testimonials.

Later integration-platform research: assess a documented, scoped merchant API/webhooks after stable payment/order/catalog contracts exist. Do not equate internal endpoints with a supported public API or promise all marketplace integrations in the first connector release.

## Commerce Growth And Plan Packaging - 2026-12-08

Status: planned, not shipped. The owner requested all workstreams below, with a competitor-based free minimum rather than a blanket paid section. Detailed scope, pricing evidence, uncertainties and release gates: [Commerce Growth Plan](commerce-growth-plan.md).

- [ ] Dynamic discounts and promotion rules.
- [ ] Multiple sales channels with shared catalog, stock and order handling.
- [ ] Marketplace connectors, offered as separate optional paid add-ons; prices and billing terms remain undecided.
- [ ] Marketing: coupons, related products, optional paid extras, abandoned-cart and back-in-stock flows.
- [ ] Catalog productivity: bounded bulk edits, duplication, completeness checks and full product import/export.
- [ ] Daily operations: order editing, payment/delivery lifecycle, returns, audit and staff workflows, preserving existing inventory/reservation behavior.
- [ ] Customer segments: basic groups/filters, then saved rules and automation.
- [ ] Bonus loyalty: accrual, redemption, ledger and return adjustments, then advanced campaigns.
- [ ] Complete the 1C exchange and decide module packaging separately from marketplace connectors. Existing Start/Business exchange access is unchanged by this plan.

Commercial rule: when comparable functionality is genuinely usable on at least one competitor's permanent free commercial store, target a useful Free minimum in ShopsBox. A trial, free source for development, free plugin requiring a paid host, conditional bank/turnover offer and fee-per-sale channel are different evidence categories. Unverified availability must not be presented as "paid everywhere". Exact quotas, paid tiers and prices require a separate decision before implementation. This entry does not change entitlements, publish pricing or enable integrations.

## Ready Thematic Storefront Kits - After Shared Frontend Components

### Library Scope And Style Adoption - 2026-12-09

Local constructor/Flowers baseline completed and verified separately: [Constructor And Flowers Baseline](../releases/constructor-flower-baseline-20261209.md). Large modal library with five original pages and 78 section records, general elements/presets, left-only structural drag, contextual insertion, reciprocal hover, section-source reset and full appearance reopening as an unpublished candidate. No sublayouts, personal-library UI/export or onboarding rewrite. Whole-page appearance selection does not seed products/legal documents or record factual production adoption. The broader adoption, version-retention and usage-count gates below remain separate, not silently marked shipped.

- [ ] System library: keep original ShopsBox storefronts, page/section compositions and element presets unchanged; insertion creates an independent editable copy on a merchant page, not a live synchronized reference. A designed landing section is itself a reusable system preset. Track stable source/theme/style/layout IDs and source version for reliable recovery, without overwriting existing merchant edits when system presets change.
- [ ] Safe recovery: reset a property/component style, restore an original section or restore the selected complete kit as separate operations. Snapshot the current state first, show a draft/preview and require explicit publication. Never reset products, orders, stock, owner/customer data, credentials or merchant legal documents as a side effect of restoring a design. Existing undo/history is not a permanent immutable kit baseline.
- [ ] Track real adoption by stable theme + style identity, with separate composition identity where applicable. Count distinct production stores that explicitly apply and save a kit, not clicks, previews, QA fixtures, platform demos or repeated/reset applications by the same store. Aggregate style versions consistently rather than making an updated version appear unused. User-visible wording must say stores, not people; do not expose merchant identities or URLs.
- [ ] In the kit chooser show factual labels such as "Выбрали 12 магазинов" or "Этот стиль ещё не выбирали. Станьте первым" when a complete measured zero is known. Add a least-used ordering/filter. No fake adoption counts, guaranteed exclusivity or "unique design" claim: templates are reusable and may be customized. Unknown/pre-tracking historical usage is unknown, not zero. Current usage and cumulative adoption must not be mixed under one label; publication-only counts, if added, need their own wording.
- [ ] Personal "Моя библиотека" of merchant-authored sections/elements/styles: BACKLOG ONLY, reserved for the highest paid tier by the owner's latest explicit decision. Do not implement/expand this commercial feature now, grant it to Free/other tiers, or silently change existing entitlements. Existing saved-section records must not be deleted to enforce this scope; assess their compatibility and UI handling before a future authorized rollout. Current focus is the system preset library and editing page copies, not saving merchant variants back to a personal library.

These are planned requirements, not implemented counters, reset controls or paid-plan gates. Style-adoption accounting belongs with the future guarded kit-adoption workflow; do not infer real production usage from local fixture stores. Reference patterns reviewed in official YOOtheme documentation: [Layout Library](https://yootheme.com/docs/joomla/layout-library), [Element Library](https://yootheme.com/docs/joomla/element-library), [Style Editor](https://yootheme.com/features/style-editor).

### Deferred Until All 35 Themes Are Created

- [ ] Optional native storefront video module. Owner explicitly deferred it on 2026-12-09 until AFTER creation of all 35 themes, not merely after the flower pilot or second theme. Do not include video in the current ready-section library or auto-fill demo storefronts with videos. Reassess demand and storage/traffic cost first; if approved later, cover merchant-owned media, posters, accessibility, no autoplay/preload by default, tenant isolation, quota/deletion protection and desktop/mobile QA. The local experimental runtime was removed from the current scope; prior video tests are not evidence of a shipped feature.

### Media Capacity Gate - 2026-12-09

- [ ] After all themes are complete, measure the largest complete kit and a realistic merchant catalog with product/variant photos. Provide at least 2x measured headroom in both file count and storage bytes; raise limits where needed before release, not arbitrary unlimited uploads.
- [x] Local: shared built-in kit assets do not consume merchant upload quotas by bytes or file count and cannot be deleted through merchant actions. Existing shared files are not copied per store. Merchants may detach demo images and replace them with their own. Production adoption remains separate.
- Owner reconfirmed this quota exclusion on 2026-12-09. Requested a read-only server capacity audit from the existing "Сервер: техштаб проектов" chat. At the current flower theme footprint, 35 complete themes x 5 styles project to 97,578,950 bytes (93.06 MiB), or 186.12 MiB with 2x headroom. This is a linear planning estimate for shared optimized images only, not a measured final collection or server capacity; originals, video, backups, database and merchant uploads require separate budgets.
- [x] Local quota accounting corrected: the trusted `system-kit/` storage-key namespace is excluded from both usage aggregates, including nonzero-size future references. Every style fixture still registers all 31 flower images, not just active ones, but these no longer consume merchant quotas.
- [x] Local Free catalog limit: 50 product cards including drafts/archived cards and demo products, variants not counted as separate cards. Serialize creation under a store row lock, preserve edits and existing over-limit catalogs, keep paid plans unchanged. Merchant uploads retain the independent 100-file / 100-MiB limits. Owner confirmed the intended example is 50 products x one 2-MiB photo; this is not a per-photo size guarantee or an extra storage allocation. See [Free Catalog Capacity](../releases/free-catalog-capacity-20261209.md).
- [ ] Assess bounded image optimization on upload, with safe decoding, dimensions, orientation and format handling. Current uploads retain their input size, allow at most 5 MiB per file, and share a 100-file / 100-MiB store limit.

Measured flower media, excluding shared application code/database records: 13 unique product photos = 1,224,864 bytes (1.17 MiB). One active style uses 17 unique photos including its three banners and the common story image: botanical 1,548,828 bytes; powder 1,680,066; gallery 1,598,852; garden 1,657,562; orchid 1,664,776. All 31 flower WebP files together = 2,787,970 bytes (2.66 MiB), stored once as shared static assets, not once per merchant. Reused photo references do not duplicate file bytes. These figures are storage footprints, not initial page transfer sizes or a promise about merchants' original uploads. Example: 100 products x 3 unique uploads x 300 KiB = 87.9 MiB but 300 files, already above the current file-count limit.

Status: requested; latest scope is 35 themes with five styles and three banners per style, following the shared-component stage and one-theme pilot. Do not start mass image generation or replace live merchant designs in this analysis task.

- Product goal: sell the complete storefront experience, not a banner pack. Provide impressive public demo stores with coherent products, content, pages and editable modules that merchants can adopt and adapt. See [Storefront Kits Plan](storefront-kits-plan.md) for composition, demo safety and Russian legal-review gates. Separate template pricing remains undecided.
- [x] Initial research expanded to 25 Russian retail themes with sourced numerical anchors, periods, scope and explicit parent-category proxies: [Russian Retail Niches](russian-retail-niches-20261208.md). This is a recommended kit portfolio, not a fabricated top-25 turnover ranking; narrow-market gaps and follow-up validation remain documented.
- [ ] Validate theme demand with real merchant interest/conversion and settle the final production order; retain the initial 25-theme evidence and the additional ten candidates in the current 35-theme registry.
- [ ] Replace the dated abstract-fold/wave visual direction with modern photographic subject-led compositions, comparable in quality to the ShopsBox homepage. Produce several distinct banner compositions and coordinated palettes per theme, not just recolored copies.
- [ ] Prepare three complementary banners per style, five styles per theme, with subjects placed on different sides and deliberate space for editable HTML copy. Keep copy outside bitmap assets. Support suitable image mirroring without flipping text/UI; do not mirror lettering, labels or asymmetric products incorrectly.
- [ ] Treat theme, color palette and demo content as separate choices. Preserve existing merchant-authored text, photos, published appearance and draft history; make kits explicit selectable replacements, not silent mass overwrites.
- [ ] Validate actual desktop/mobile crops, text contrast, CTA readability and image quality in the editor and public storefront before release. Generate project-bound bitmap assets through the image-generation workflow, optimize delivery and retain source/prompt metadata.

## Shipped 2026-12-08

- Header cart module: icon/count, expandable items/quantities/total, cart and checkout links, empty/error/retry states, ACK refresh, pulse/optional image flight, reduced-motion support and cookie-banner spacing. Existing Show Cart setting remains authoritative.
- Buy in one click: an isolated single-product/variant draft, explicit contact/delivery confirmation and the existing checkout/receipt/stock-reservation path. Does not clear the normal cart or collect payment. Uncertain replies retry the same payload and key.
- Custom image placeholder: Appearance > Style > Icons and Photos, authorized reusable media, preview/reset, catalog/PDP/cart/owner-thumbnail fallback and media deletion protection.
- Icon choices: fixed local Lucide cart/bag families, consistent cart actions and live preview. Arbitrary SVG uploads are not accepted.
- Variant selection remains explicit, even with one available variant; never silently choose the parent SKU.

Release details: [Storefront Tools](../releases/storefront-tools-20261208.md).

## Merchant Feedback Widget

## SEO Storefront Release 2026-12-09

- [ ] Отдельные SEO title/description товара и категории: хранение, защищённое редактирование владельцем, автоматические fallback без ручного заполнения.
- [ ] Серверная JSON-LD на основе реальных отображаемых данных: Product/Offer, варианты, текущая и старая цена без применения условных промокодов; BreadcrumbList, WebSite/Organization/CollectionPage там, где данные подтверждены. Не придумывать GTIN, отзывы, рейтинг, наличие, даты скидок, доставку и возвраты.
- [ ] Собственные sitemap/robots опубликованного магазина; никаких черновиков, чужих данных, preview и demo URL. Сохранить noindex демо и приватных страниц, проверить canonical публичного домена.
- [ ] Полный комплект трёх тематик: видимый телефон +777777777 в демо, ручное поле телефона в шапке, меню «Каталог», по три явно демонстрационных отзыва во всех стилях; не переносить примеры в AggregateRating.
- [ ] Проверка DTO/нормализации/тенантных ограничений, изолированная БД и миграция, SSR/JSON-LD/URL/XSS, desktop/mobile, backup и отдельная публикация.

Reference requirements: https://developers.google.com/search/docs/appearance/structured-data/merchant-listing and https://developers.google.com/search/docs/appearance/structured-data/product-variants/ . Structured data cannot guarantee a rich result.

## Merchant Feedback Widget

- Add an optional, lightweight storefront feedback widget for each merchant, simpler than the platform's SiteWidget support. Keep merchant/customer conversations separate from ShopsBox platform support and isolated by store and authorized staff.
- Store all customer inquiries and conversation history in the merchant admin, with an inbox, reply flow, unread state and clear conversation status. The admin remains the central history even when a messenger is connected.
- On a paid plan, allow the merchant to connect their own Telegram or MAX bot for customer-support conversations. Gate bot connection and operation by plan capability; the exact paid tier is to be agreed before implementation.
- Define message routing, visitor identity/consent, delivery status, retries, duplicate prevention and webhook verification before implementation. Store bot credentials only on the backend, never in storefront markup or browser storage. Do not connect bots or send messages merely by adding this backlog item.

The lightweight contact entry widget is now implemented locally with inquiry/callback/question forms and configured public phone/email links. It is not a two-way chat. Reply conversations, unread state, delivery notifications and paid Telegram/MAX connections remain backlog; no production widget or bot connection is implied.
