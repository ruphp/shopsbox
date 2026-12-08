<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionGroup;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionValue;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariantOptionValue;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class StoreStarterContent
{
    public function __construct(private EntityManagerInterface $em, private DoctrineMediaFolderRepository $folders) {}

    /** Called only by creation, or the explicitly targeted operator command. Never on GET. */
    public function seed(Store $store, bool $existingStore = false): array
    {
        if (isset($store->themeSettings()['starter_product_ids'])) return [];

        return $this->em->wrapInTransaction(function () use ($store, $existingStore): array {
            if ($existingStore) {
                $this->em->refresh($store, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                if (isset($store->themeSettings()['starter_product_ids'])) return [];
            }
            $items = [
                ['Кружка керамическая', 'ceramic-mug', '890.00', 'Фактурная керамика, удобная ручка и спокойный светлый оттенок.', 'mug-1.jpg'],
                ['Кружка классическая', 'classic-mug', '590.00', 'Лаконичная белая кружка для любимого чая или кофе.', 'mug-2.jpg'],
                ['Подарочный набор', 'gift-set', '1490.00', 'Коробка, бумага, наполнитель и открытка для красивого подарка.', 'starter-kit-1.jpg'],
                ['Набор для упаковки', 'wrapping-set', '690.00', 'Крафтовая бумага, конверты, наклейки и шпагат для аккуратной упаковки.', 'starter-kit-2.jpg'],
            ];
            $products = []; $media = [];
            foreach ($items as $index => [$name, $slug, $price, $description, $photo]) {
                $slug = 'example-'.$slug;
                if ($existingStore) {
                    $base = $slug; $suffix = 2;
                    while ($this->em->getRepository(Product::class)->findOneBy(['store' => $store, 'slug' => $slug]) !== null) $slug = $base.'-'.$suffix++;
                }
                $product = new Product(Uuid::v7()->toRfc4122(), $store->tenant(), $store, null, $name, $slug, $description, ProductStatus::DRAFT, $price);
                $product->changeSku('EXAMPLE-'.substr(str_replace('-', '', $product->id()), -12));
                // Shared, immutable system photos have no merchant storage cost.
                $file = new MediaFile(Uuid::v7()->toRfc4122(), $store, 'system-starter/'.$store->id().'/'.$photo, '/assets/demo/'.$photo, $name.'.jpg', 'image/jpeg', 0);
                $image = new ProductImage(Uuid::v7()->toRfc4122(), $product, $file);
                $image->makePrimary();
                $this->em->persist($product); $this->em->persist($file); $this->em->persist($image);
                $products[] = $product; $media[] = $file;
                if ($index === 2) {
                    $group = new ProductOptionGroup(Uuid::v7()->toRfc4122(), $store->tenant(), $store, $product, 'size', 'Размер набора', 0);
                    $this->em->persist($group);
                    foreach (['Стандартный', 'Большой'] as $position => $label) {
                        $value = new ProductOptionValue(Uuid::v7()->toRfc4122(), $store->tenant(), $store, $group, 'size-'.$position, $label, $position);
                        $variant = new ProductVariant(Uuid::v7()->toRfc4122(), $store->tenant(), $store, $product, $label, $product->sku().'-'.$position, $position === 0 ? '0.00' : '500.00', true);
                        $this->em->persist($value); $this->em->persist($variant);
                        $this->em->persist(new ProductVariantOptionValue(Uuid::v7()->toRfc4122(), $variant, $value));
                    }
                }
            }
            $ids = array_map(static fn (Product $product): string => $product->id(), $products);
            $theme = $store->themeSettings();
            $theme['starter_product_ids'] = $ids;
            if ($existingStore) {
                $draft = is_array($theme['appearance_draft'] ?? null) ? $theme['appearance_draft'] : $theme;
                unset($draft['appearance_draft']);
                $theme['appearance_draft'] = $this->fillTheme($draft, $ids, true);
            } else $theme = $this->fillTheme($theme, $ids, false);
            $store->updateThemeSettings($theme);
            $this->em->flush();
            foreach ($products as $index => $product) {
                $folder = $this->folders->forProduct($store->id(), $store->tenant()->id(), $product->id());
                $this->folders->move($store->id(), $store->tenant()->id(), $media[$index]->id(), $folder['id'], 'image');
            }
            return $ids;
        });
    }

    private function fillTheme(array $theme, array $ids, bool $preserve): array
    {
        $block = ['id' => 'starter-examples', 'title' => 'Небольшие вещи для приятных моментов', 'source' => 'manual', 'product_ids' => $ids, 'columns' => 4, 'limit' => 4, 'layout' => 'grid', 'show_description' => true];
        if ($preserve) {
            $theme['product_blocks'] ??= [['id' => 'featured', 'title' => $theme['featured_title'] ?? 'Популярное', 'source' => $theme['featured_source'] ?? 'latest', 'columns' => 4, 'limit' => 6, 'layout' => 'grid']];
            $theme['product_blocks'][] = $block;
            $theme['sections'] ??= ['hero', 'featured'];
            $theme['sections'][] = 'product:starter-examples';
        } else {
            $text = 'Вещи для дома, тёплых встреч и небольших подарков.';
            $theme['hero_text'] = $text;
            $theme['hero_slides'][0]['text'] = $text;
            $block['source'] = 'latest';
            $theme['product_blocks'] = [$block];
            $theme['sections'] = ['hero', 'product:starter-examples', 'benefits', 'content', 'faq'];
        }
        $defaults = [
            'benefits_title' => 'Всё начинается с деталей',
            'benefits' => [
                ['title' => 'Для повседневных ритуалов', 'text' => 'Любимая кружка, неспешное утро и время для себя.', 'icon' => 'quality'],
                ['title' => 'Для тёплых встреч', 'text' => 'Небольшие вещи, которые создают настроение.', 'icon' => 'gift'],
                ['title' => 'Для особенных моментов', 'text' => 'Подарок начинается с внимания к деталям.', 'icon' => 'custom'],
            ],
            'content_title' => 'Маленькие радости каждый день',
            'content_text' => 'Мы собрали небольшую коллекцию вещей для дома и подарков. Спокойные оттенки, простые формы и приятные детали помогают сделать обычный день чуть уютнее.',
            'faq_title' => 'Перед покупкой',
            'faqs' => [
                ['question' => 'Как выбрать подходящий вариант?', 'answer' => 'Откройте карточку товара и выберите нужный размер или комплектацию. Цена выбранного варианта отображается рядом.'],
                ['question' => 'Где посмотреть состав набора?', 'answer' => 'Состав и особенности указаны в описании товара. Если остались вопросы, свяжитесь с магазином по контактам на витрине.'],
            ],
        ];
        foreach ($defaults as $key => $value) if (!$preserve || empty($theme[$key])) $theme[$key] = $value;
        if ($preserve) foreach (['benefits', 'content', 'faq'] as $section) if (!in_array($section, $theme['sections'], true)) $theme['sections'][] = $section;
        return $theme;
    }
}
