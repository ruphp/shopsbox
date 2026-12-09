# Две Пилотные Тематики

Дата: 09.12.2026. Только локальные демо. Владелец подтвердил «Цветы» и «Подарки и товары для дома»; первые четыре шага пока не переделывать.

Исторический снимок первого пилота. Следующий пакет завершает пять стилей только «Цветов»: [стили и общие элементы](storefront-flower-styles-and-merchandising-20261209.md). Владелец уточнил порядок: полный комплект одной темы до перехода к следующей. Подарки пока не расширяются.

## Готово Локально

- «Мастерская цветов»: 10 карточек, 4 цветовых варианта у двух товаров, 12 покупаемых позиций; 3 категории, 13 товарных фото и 3 фотобаннера.
- «Лист и дом»: 10 карточек, 2 размерных варианта подушки, 11 покупаемых позиций; 3 категории, 10 товарных фото и 3 фотобаннера.
- На каждой главной: переключаемые вручную 3 баннера, преимущества, подборка из 6 товаров, категории, текстово-фотографический блок, действительный промокод, карусель ещё 4 товаров, линейный квиз, 5 FAQ и форма обратного звонка. Есть отдельный каталог, PDP, варианты, избранное, корзина/быстрый заказ и виджет связи.
- Всё собрано существующими Twig-компонентами и документом нативного макета. Нет отдельного HTML-конструктора, вложенных iframe, внешнего чата или сторонних скриптов для демонстрации блоков. Редактор открывает, сохраняет черновик и публикует эти данные штатным способом.
- Промокоды FLOWERS10/HOME10 создаются в соответствующем локальном магазине, 10% от 2 000 ₽. Дедлайн записывается один раз при создании fixture, через 7 дней, не продлевается при каждом просмотре. Подробности скидки выводятся из правила, а не дублируются в рекламном тексте.
- Футер предупреждает о демонстрационном характере коллекции, примерных ценах и отсутствии исполнения заказов. Страницы согласия/политики помечены тестовыми, не юридическими шаблонами для реальной торговли. Реальные контакты в формы не отправлялись.

## Общие Доработки Компонентов

- Баннер получил необязательное `mobile_image_id` и `mobile_layout` (`background` / `below`). Настройки находятся в штатной карточке слайда: отдельная картинка для узкого экрана и размещение изображения под текстом. URL картинки вычисляется только из медиатеки этого магазина. Без новых настроек старый фон остаётся прежним.
- В двух пилотах на телефоне используется фото под текстом внутри одного неоформленного в карточку баннера. На десктопе текст остаётся поверх полной фоновой фотографии. Стрелки на мобильном смещаются в область фото, не в абзац текста. Основная палитра и кнопки наследуются от оформления.
- Старый payload сохраняет мобильные поля только при совпадении позиции, основного изображения и заголовка; явно пустое мобильное изображение очищает выбор. Не переносим фото соседнего слайда при изменении его идентичности. Сохранённый черновик учитывается отдельно от опубликованной темы.
- Настройка количества мобильных колонок теперь применяется и к товарным блокам главной, не только каталогу. Карусель сохраняет горизонтальную прокрутку; при одной колонке карточка занимает доступную ширину.
- Мобильная картинка слайда включена в «Где используется» и запрет удаления используемого файла, отдельно для опубликованной темы и черновика. Изолированная проверка `storefront-kit-media-check.php` использует реальный repository и откатывает всю временную транзакцию.
- Нативные секции макета получили стабильный якорь `section-<section.id>` для ссылок с баннера на подбор и другие блоки. Верхний отступ учитывает липкую шапку.

## Данные И Применение

`backend/resources/storefront-kits/{flowers,gifts}/catalog.json` - каталог; `kit.json` - тексты и состав главной. Ссылки на товары разрешаются в ID только при создании конкретного демо-магазина. Медиа регистрируются в его собственной библиотеке; товарные фото складываются в папки по алиасу товара. Системные файлы физически общие, повторных копий на каждый магазин и расхода квоты загрузок нет.

`tests/Support/storefront-kits-fixture.php` работает только в dev с `SHOPSBOX_LEADS_QA=1`, всегда создаёт новые kit-* магазины. Не меняет существующие магазины, обычное создание магазина, публичную витрину владельца, шаблоны запусков или `store_launch_state`. При публикации оформления остаётся существующий переход запуска; тест не заставляет новые четыре шага выглядеть завершёнными.

Публичной галереи выбора/применения тем ещё нет. По одному светлому пилотному стилю каждой темы готовы для оценки; остальные восемь стилей, массовая библиотека 175 витрин, механизм безопасного применения темы и новая редакция четырёх шагов остаются следующими задачами.

## Фото И Промпты

Финальные файлы: `backend/public/assets/demo/flowers/*.webp` (16 файлов, 1 576 016 B) и `backend/public/assets/demo/gifts/*.webp` (13 файлов, 1 263 548 B). Это весь набор, не объём первого экрана. Товарные картинки шириной 1 000 px, баннеры 1 920 px; WebP quality 86. Первые 6 цветочных фото - из предыдущего этапа; 19 новых изображений созданы встроенным ImageGen, а 4 фото кружек/упаковки повторно использованы из уже имеющихся ассетов проекта. Чужие фотографии не скачивались и не подключались hotlink.

Общий промпт товарных фото: photorealistic standalone premium ecommerce catalog photo, entire object centered on cool pale gray studio tabletop with light gray seamless backdrop, soft left daylight, inspectable realistic material/botanical detail, gentle shadow, square composition and generous margins; no person, logo, words, watermark, frame or collage.

| Файл | Предмет / уточнение промпта |
| --- | --- |
| flowers/spray-roses.webp | Pale peach spray roses, eucalyptus, matte gray paper, apricot ribbon. |
| flowers/peonies.webp | Blush pink peonies, ruffled petals, dark leaves, gray paper and blush ribbon. |
| flowers/alstroemeria.webp | Coral and creamy white alstroemeria, natural speckled inner petals, coral ribbon. |
| flowers/chrysanthemums.webp | Small white daisy spray chrysanthemums, lime centers, gray paper and sage ribbon. |
| flowers/hatbox.webp | Ivory round hatbox, blush roses, white lisianthus, burgundy scabiosa and eucalyptus. |
| flowers/dried.webp | Lagurus, pale wheat, bleached ruscus, dusty lavender statice, linen ribbon, no vase. |
| flowers/sunflowers.webp | Sunflowers, blue eryngium, eucalyptus, gray paper and mustard ribbon. |
| gifts/candle.webp | Unlit wax candle in plain forest green glass, centered cotton wick, matching lid. |
| gifts/vase.webp | Empty clear ribbed cylindrical glass vase, realistic refraction, no flowers. |
| gifts/cushion.webp | Square sage textured cotton cushion, plump shape, neat plain seam. |
| gifts/notebook.webp | Charcoal A5 fabric hardcover notebook, elastic and bookmark, cream paper edges. |
| gifts/bowl.webp | Dusty blue speckled glazed ceramic breakfast bowl, empty, rounded foot. |
| gifts/gift-box.webp | Open light gray gift box, ivory speckled mug, green candle, blank card and filler. |

Общий промпт баннеров: extra-wide panoramic 2.5:1 full-bleed premium editorial product photograph; cool white/gray real tabletop/interior, soft daylight, clear product and real shadows; 55% calm light negative space for dark website copy; no lettering, brands, people, frames, collage, gradients or abstract shapes.

| Файл | Композиция / референс |
| --- | --- |
| flowers/hero-one.webp | Bouquet of blush roses, white lisianthus, blue hydrangea and eucalyptus on right, scissors, light wall. |
| flowers/hero-two.webp | Pink/yellow tulips in clear vase on left; quiet right side for text. |
| flowers/hero-three.webp | Hatbox from generated product reference on right, blank envelope and ribbon nearby. |
| gifts/hero-one.webp | Gift box from generated product reference on right, slate-blue ribbon, white table. |
| gifts/hero-two.webp | Dusty blue bowl, ivory mug and sage napkin on left; quiet right side. |
| gifts/hero-three.webp | Sage cushion on gray sofa and glass vase/eucalyptus on right, light wall on left. |

## Цены И Тексты

Описания написаны заново. Цена - пример для демонстрации разницы ассортимента, не предложение реального продавца и не статистическая средняя. Первые цветочные ориентиры: [источники предыдущего этапа](../product/flowers-demo-content-20261209.md).

Дополнительно просмотрены 09.12.2026:

- [Русский Букет, сухоцветы](https://ekaterinburg.rus-buket.ru/suhotsvety): в выдаче есть букеты и композиции примерно от 3 180 ₽, различающиеся составом. Компактный демо-букет не считаем идентичным им.
- [Цветочная долина, кустовые розы](https://flowersvalley.ru/index.php/kustovye-rozy-2?page=3): разные размеры и способы оформления, не единая цена всех кустовых роз.
- [Рифлёная ваза SOFFLA](https://market.yandex.ru/card/vaza-dlya-tsvetov-i-sukhotsvetov-steklyannaya-20-sm/4681579219): отображалась цена 1 411 ₽; [ваза ONIX](https://www.wildberries.ru/catalog/505989601/detail.aspx) - 417 ₽. Это разные предложения, а не один ценовой стандарт.
- [Flowwow, стеклянная ваза](https://flowwow.com/decoration/vaza-steklo-riflenaya/) - 2 200 ₽ в найденной карточке; [INMYROOM, подушка](https://www.inmyroom.ru/products/535820-dekorativnaya-podushka-45h45) - последняя цена продажи 3 540 ₽, не подтверждение текущего наличия.

Не переносились чужие отзывы, бренды, рейтинги, рекламные гарантии, сроки жизни цветов или обещания круглогодичного наличия. Сезонность в карточках оговорена.

## Проверки

Финальный прогон: 702 PHPUnit-теста, 2 585 проверок; синтаксис всех 110 Twig-шаблонов корректен. Отдельная транзакционная проверка `tests/Support/storefront-kit-media-check.php` подтверждает учёт мобильного баннера в использовании медиатеки и запрет удаления для опубликованного оформления и черновика; данные проверки откатываются.

`StorefrontKitsDataTest`, `FlowerCatalogDataTest`, тесты мобильных полей `UpdateStoreAppearanceUseCaseTest`, `tests/Browser/storefront-kits.cjs` и `flower-catalog.cjs`. Проверяются обе темы на 1440/390/320, баннеры/изображения, геометрия текста относительно фото, категории/каталог/варианты, квиз вперёд/назад, callback, FAQ, быстрый заказ без отправки, сохранение мобильной картинки через обычный редактор и публичные локальные поддомены на 320 x 568. Внешние запросы заблокированы; реальные заказы/обращения/сообщения не отправлялись.
