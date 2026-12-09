# Первые Товары Цветочного Демо

Обновление 09.12.2026: ниже сохранён первичный срез из трёх товаров. Текущий каталог расширен до десяти карточек и собран вместе со второй темой в [два пилотных оформления](../releases/storefront-kits-pilot-20261209.md). Первые четыре шага по последнему решению пока не менялись.

Дата: 09.12.2026. Локальная контентная заготовка для будущего Flowers kit. Это не готовые пять стилей и не полный лендинг. Существующие магазины и автоматическое создание магазинов не изменены.

## Состав

Данные: `backend/resources/storefront-kits/flowers/catalog.json`. Три товара, четыре цветовых варианта и шесть фото. Розы и тюльпаны имеют общие галереи из двух цветовых фото и своё фото у каждого варианта. Сборный букет - общий и более крупный ракурс.

Цены демонстрационные: красные розы 3 990 ₽, белые 4 290 ₽, тюльпаны обоих цветов 4 390 ₽, сборный букет 4 790 ₽. Они не являются офертой или котировкой продавца. Точное число стеблей не обещаем по генеративной иллюстрации. Описания написаны заново, без копирования чужих рекламных текстов, отзывов, гарантий и условий доставки.

## Рыночные Ориентиры

Страницы просмотрены 09.12.2026; цены изменяются и зависят от города, сорта и акции. Это несколько ориентиров, не статистический срез рынка.

- [Русский Букет, Екатеринбург, 15 роз](https://ekaterinburg.rus-buket.ru/catalog/rozy/bukety-iz-15): в выдаче красные/белые букеты около 4 090 ₽ по акции; варианты премиум дороже. Не переносим акционные зачёркнутые цены в демо.
- [Цветочная долина, 25 тюльпанов](https://flowersvalley.ru/index.php/bukety-iz-25-roz/24/tyul-pany-krasnye-25sht-v-bumage-kraft): 4 100 ₽ в найденной карточке.
- [Элитбук, 25 тюльпанов](https://elitbuk.ru/buket_iz_tyulpanov__25_tyulpanov_.html): 4 490 ₽.
- [UltraFlowers, 25 тюльпанов](https://ekaterinburg.ultraflowers.ru/tcat/tyulpany/25-tyulpanov/): несколько цветовых букетов по 4 390 ₽.
- [Flowwow, Малина, гортензия и эустома в Екатеринбурге](https://flowwow.com/flowers/buket-syuzi/): найденная карточка 5 352 ₽. Состав и объём не считаем идентичными демо.

Чужие фото не скачивались. Фото ниже созданы встроенным ImageGen; это иллюстрации демо-ассортимента, не документальные фото наличия магазина.

## Ассеты И Промпты

Все финальные файлы находятся в `backend/public/assets/demo/flowers/`, ширина 1 000 px, WebP quality 86, суммарно около 503 KiB. PNG-оригиналы сохранены стандартным ImageGen вне репозитория; для сайта используются локальные WebP, без внешнего hotlink.

Общий prompt set: professional photorealistic ecommerce florist product photography; whole hand-tied bouquet centered on pale cool gray studio tabletop and seamless backdrop, front three-quarter view, soft left window light, natural botanical detail, inspectable crisp petals, matte pale gray paper and narrow matching ribbon, comfortable margins; no person/hands/vase/text/logo/watermark/frame/collage.

| Файл | Дополнение к промпту |
| --- | --- |
| roses-red.webp | Deep red roses, approximately fifteen stems, natural rose leaves, burgundy ribbon. |
| roses-white.webp | Ivory white roses, approximately fifteen stems, dark rose leaves, ivory ribbon, petals separated from backdrop. |
| tulips-pink.webp | Soft pink tulips, approximately twenty five stems, elongated green leaves, several buds gently open, pale pink ribbon. |
| tulips-yellow.webp | Sunny yellow tulips, approximately twenty five stems, elongated green leaves, muted yellow ribbon, restrained paper. |
| hydrangea.webp | One soft blue hydrangea head, three stems white and pale blush lisianthus, eucalyptus, dusty blue ribbon, airy asymmetric composition. |
| hydrangea-detail.webp | Edit previous image: preserve bouquet, flower quantity, materials, botanical colors, wrap/ribbon/light; slightly elevated side angle turning 25 degrees clockwise, closer flower-head framing including paper and top of ribbon. |

## Воспроизведение

`tests/Support/flower-catalog-fixture.php` разрешён только в dev с SHOPSBOX_LEADS_QA=1. Создаёт новый изолированный flowers-* магазин, не меняет существующие. Системные картинки общие, не занимают квоту загрузок; MediaFile и связи вариантов штатные. Папка в медиатеке по алиасу каждого товара, без лишней общей папки.

`tests/Browser/flower-catalog.cjs`: 1440/390/320, все картинки загружаются, цена и фото цвета переключаются в списке и PDP, второй ракурс работает, начальный выбор варианта пустой, избранное доступно. Реальные покупки/сообщения и внешние запросы не выполняются.

Следом: полный Flowers лендинг с тремя самостоятельными фотобаннерами, тематическими текстами и нативными формами/квизом, затем ещё четыре стиля того же набора. Массовое наполнение остальных 34 тем пока не запускалось.
