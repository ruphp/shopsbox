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

    public function initialize(Store $store): void
    {
        $theme = $store->themeSettings();
        $theme['launch_setup'] = ['version'=>3];
        $store->updateThemeSettings($theme);
    }

    public function setDemoVisible(string $storeId, string $tenantId, bool $visible, ?string $productId = null): void
    {
        $this->em->getConnection()->transactional(function () use ($storeId, $tenantId, $visible, $productId): void {
            $store = $this->em->find(Store::class, $storeId);
            if (!$store instanceof Store || $store->tenant()->id() !== $tenantId) throw new \InvalidArgumentException('Магазин недоступен.');
            $this->em->refresh($store, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $theme = $store->themeSettings();
            $ids = $theme['starter_product_ids'] ?? [];
            if ($productId !== null && !in_array($productId, $ids, true)) throw new \InvalidArgumentException('Демо-товар недоступен.');
            foreach ($productId === null ? $ids : [$productId] as $id) {
                $product = $this->em->find(Product::class, $id);
                if (!$product instanceof Product || $product->store()->id() !== $storeId) continue;
                if (in_array($product->publicationStatus()->value, ['blocked','rejected','pending_review'], true) || $product->status() === ProductStatus::ARCHIVED) continue;
                $product->changeStatus($visible ? ProductStatus::ACTIVE : ProductStatus::DRAFT);
                $hidden = array_values(array_diff($theme['starter_hidden_ids'] ?? [], [$id]));
                if (!$visible) $hidden[] = $id;
                $theme['starter_hidden_ids'] = $hidden;
            }
            $store->updateThemeSettings($theme);
            $this->em->flush();
        });
    }

    /** Explicit first-run POST only. A store row lock makes retries idempotent. */
    public function applyKit(string $storeId, string $tenantId, string $themeId, string $styleId, bool $withProducts, bool $withContent, bool $restoreProducts = false): void
    {
        $styles = \App\Tenant\Application\Service\StorefrontKitCatalog::styles($themeId);
        if (!isset($styles[$styleId])) throw new \InvalidArgumentException('Выберите доступный стиль.');
        $this->em->getConnection()->transactional(function () use ($storeId,$tenantId,$themeId,$styleId,$withProducts,$withContent,$restoreProducts): void {
            $store = $this->em->find(Store::class, $storeId);
            if (!$store instanceof Store || $store->tenant()->id() !== $tenantId) throw new \InvalidArgumentException('Магазин недоступен.');
            $this->em->refresh($store, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $current = $store->themeSettings();
            $setup = $current['launch_setup'] ?? [];
            if (!in_array($setup['version'] ?? 0, [2,3], true)) throw new \InvalidArgumentException('Стартовая настройка доступна только новому магазину.');
            if ($restoreProducts && ($setup['theme'] ?? null) !== $themeId) throw new \InvalidArgumentException('Можно добавить примеры только своей тематики.');
            if (!$restoreProducts && ($setup['version'] ?? 0) === 3 && empty($setup['account_saved']) && empty($setup['details_saved'])) throw new \InvalidArgumentException('Сначала сохраните данные владельца аккаунта.');
            $choice = array_replace($setup, ['theme'=>$themeId,'style'=>$styleId,'products'=>$withProducts,'content'=>$withContent]);
            if (!$restoreProducts && isset($setup['theme'])) {
                if ($setup == $choice) return;
                throw new \InvalidArgumentException('Стартовая настройка уже сохранена. Оформление можно изменить в конструкторе.');
            }
            if (!$restoreProducts && ($store->publicationStatus() !== 'draft' || isset($current['appearance_draft']) || (!empty($current['configured']) && empty($current['starter_preset'])))) throw new \InvalidArgumentException('В магазине уже есть изменения. Начальное наполнение не применено.');
            if (!$restoreProducts && $withProducts && ($this->em->getRepository(Product::class)->count(['store'=>$store]) > 0 || $this->em->getRepository(\App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category::class)->count(['store'=>$store]) > 0)) throw new \InvalidArgumentException('В каталоге уже есть данные. Демо-товары не добавлены, ваши данные сохранены.');
            $root = dirname(__DIR__,5).'/resources/storefront-kits/'.$themeId.'/';
            $kit = json_decode(file_get_contents($root.'kit.json'),true,32,JSON_THROW_ON_ERROR);
            $catalog = json_decode(file_get_contents($root.'catalog.json'),true,32,JSON_THROW_ON_ERROR);
            $products = []; $media = []; $categories = []; $created = [];
            $keys = $current['starter_product_keys'] ?? [];
            if ($keys === []) foreach ($catalog['products'] as $index=>$item) {
                if (isset($current['starter_product_ids'][$index])) $keys[$item['slug']] = $current['starter_product_ids'][$index];
            }
            if ($withProducts) {
                foreach ($kit['categories'] as $slug=>$name) {
                    $category = $restoreProducts ? $this->em->getRepository(\App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category::class)->findOneBy(['store'=>$store,'slug'=>$slug]) : null;
                    $category ??= new \App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$name,$slug);
                    $this->em->persist($category); $categories[$slug]=$category;
                }
                $image = function (string $name) use (&$media,$store,$themeId): MediaFile {
                    if (!isset($media[$name])) {
                        if (!preg_match('/^[a-z0-9-]+\.webp$/D',$name) || !is_file(dirname(__DIR__,5).'/public/assets/demo/'.$themeId.'/'.$name)) throw new \DomainException('Demo image missing');
                        $media[$name] = new MediaFile(Uuid::v7()->toRfc4122(),$store,'system-kit/'.$store->id().'/'.$themeId.'/'.$name,'/assets/demo/'.$themeId.'/'.$name,$name,'image/webp',0);
                        $this->em->persist($media[$name]);
                    }
                    return $media[$name];
                };
                foreach ($catalog['products'] as $item) {
                    $existing = isset($keys[$item['slug']]) ? $this->em->find(Product::class, $keys[$item['slug']]) : null;
                    if ($restoreProducts && $existing instanceof Product && $existing->store()->id() === $storeId && $existing->status() !== ProductStatus::ARCHIVED) {$products[$item['slug']]=$existing;continue;}
                    $slug = $item['slug']; $suffix = 2;
                    while ($this->em->getRepository(Product::class)->findOneBy(['store'=>$store,'slug'=>$slug])) $slug = $item['slug'].'-demo-'.$suffix++;
                    $product = new Product(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$categories[$item['category']],$item['name'],$slug,$item['description'],ProductStatus::DRAFT,$item['price'],$item['variants'] ? \App\Catalog\Domain\ProductPricingMode::INDIVIDUAL : \App\Catalog\Domain\ProductPricingMode::SIMPLE);
                    $created[$item['slug']]=$product;
                    $keys[$item['slug']]=$product->id();
                    $sku = $item['sku'];
                    if ($this->em->getRepository(Product::class)->findOneBy(['store'=>$store,'sku'=>$sku])) $sku .= '-D'.substr(str_replace('-','',$product->id()),-10);
                    $product->changeSku($sku); $this->em->persist($product); $products[$item['slug']]=$product;
                    foreach ($item['images'] as $position=>$name) {
                        $link = new ProductImage(Uuid::v7()->toRfc4122(),$product,$image($name));$link->changePosition($position);if ($position===0) $link->makePrimary();$this->em->persist($link);
                    }
                    $position=0;
                    foreach ($item['attributes'] as $name=>$value) $this->em->persist(new \App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductAttribute(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$product,'attr-'.$position,$name,$value,$position++));
                    $options = $item['options'] ?? ($item['variants'] ? ['choice'=>['name'=>$item['option'],'values'=>array_column($item['variants'],'name','code')]] : []);
                    $values=[];
                    foreach ($options as $code=>$option) {
                        $group=new ProductOptionGroup(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$product,$code,$option['name'],count($values));$this->em->persist($group);
                        foreach ($option['values'] as $valueCode=>$label) {$value=new ProductOptionValue(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$group,$valueCode,$label,count($values[$code] ?? []));$this->em->persist($value);$values[$code][$valueCode]=$value;}
                    }
                    foreach ($item['variants'] as $variantData) {
                        $sku = $variantData['sku'];
                        if ($this->em->getRepository(ProductVariant::class)->findOneBy(['store'=>$store,'sku'=>$sku])) $sku .= '-D'.substr(str_replace('-','',$product->id()),-10);
                        $variant = new ProductVariant(Uuid::v7()->toRfc4122(),$store->tenant(),$store,$product,$variantData['name'],$sku,'0.00',true);$variant->setPrice($variantData['price']);
                        $variant->updateGallery(['media_ids'=>array_map(static fn(string $name):string=>$image($name)->id(),$variantData['images'])]);$this->em->persist($variant);
                        foreach ($variantData['selection'] ?? ['choice'=>$variantData['code']] as $code=>$valueCode) $this->em->persist(new ProductVariantOptionValue(Uuid::v7()->toRfc4122(),$variant,$values[$code][$valueCode]));
                    }
                }
                $this->em->flush();
                foreach ($created as $slug=>$product) {
                    $folder=$this->folders->forProduct($store->id(),$tenantId,$product->id());
                    $item=array_values(array_filter($catalog['products'],static fn(array $p):bool=>$p['slug']===$slug))[0];
                    $names=$item['images'];foreach ($item['variants'] as $variant) $names=array_merge($names,$variant['images']);
                    foreach (array_unique($names) as $name) $this->folders->move($store->id(),$tenantId,$media[$name]->id(),$folder['id'],'image');
                }
            }
            if ($restoreProducts) {
                $current['starter_product_ids']=array_values(array_unique(array_merge($current['starter_product_ids'] ?? [],array_map(static fn(Product $p):string=>$p->id(),array_values($products)))));
                $current['starter_product_keys']=$keys;
                $store->updateThemeSettings($current);$this->em->flush();
                return;
            }
            $theme = \App\Tenant\Application\Service\StorefrontKitBlueprint::build($current,$store->name(),$themeId,$styleId);
            $theme['starter_product_ids']=array_map(static fn(Product $p):string=>$p->id(),array_values($products));
            $theme['starter_product_keys']=$keys;
            $theme['category_images']=[];
            if ($withProducts) {
                foreach ($kit['category_images'] as $slug=>$name) $theme['category_images'][$slug]=['image_id'=>'system-kit:'.$themeId.':'.$name,'image_url'=>'/assets/demo/'.$themeId.'/'.$name];
                foreach ($theme['product_blocks'] as &$block) {$pick=$block['id']==='kit-featured'?'featured':'collection';$block['source']='manual';$block['product_ids']=array_map(static fn(string $slug):string=>$products[$slug]->id(),$kit[$pick]);$block['limit']=count($kit[$pick]);}unset($block);
            }
            if (!$withContent) {
                $theme['hero_slides']=[];$theme['hero_title']=mb_substr($store->name(),0,120);$theme['hero_text']='';$theme['hero_image_id']=null;$theme['hero_image_url']=null;
                $theme['sections']=$withProducts?['product:kit-featured','categories','product:kit-collection']:['featured'];
                foreach (['benefits','faqs'] as $key) $theme[$key]=[];
                $theme['content_title']='О магазине';$theme['content_text']='';$theme['content_button_label']='';$theme['content_button_url']='';$theme['content_image_id']=null;$theme['content_image_url']=null;
                $theme['layout_document']=['version'=>1,'sections'=>[]];$theme['storefront_tools']['feedback']['enabled']=false;
                if (!$withProducts) $theme['product_blocks']=[];
            } elseif (!$withProducts) {
                $theme['sections']=array_values(array_filter($theme['sections'],static fn(string $section):bool=>$section!=='categories'&&!str_starts_with($section,'product:')));
                $theme['product_blocks']=[];
            }
            $theme['starter_preset']=true;$theme['configured']=false;$theme['launch_setup']=$choice;
            if ($withContent) {
                $db = $this->em->getConnection();
                $db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:lock, 0))', ['lock'=>'merchant-pages:'.$storeId]);
                $links = [];
                foreach (\App\Tenant\Application\Service\StorefrontKitCatalog::pages($themeId) as $page) {
                    if ((int) $db->fetchOne('SELECT count(*) FROM store_merchant_pages WHERE store_id=?', [$storeId]) >= 30) break;
                    $inserted = $db->executeStatement('INSERT INTO store_merchant_pages (store_id,slug,revision,draft_title,draft_body,draft_layout,published_title,published_body,published_layout,published_at,updated_at) VALUES (:store,:slug,:revision,:title,:body,CAST(:layout AS jsonb),:title,:body,CAST(:layout AS jsonb),CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT (store_id,slug) DO NOTHING', ['store'=>$storeId,'slug'=>$page['slug'],'revision'=>Uuid::v7()->toRfc4122(),'title'=>$page['title'],'body'=>$page['body'],'layout'=>json_encode(\App\Tenant\Application\Service\MerchantPageLayout::EMPTY,JSON_THROW_ON_ERROR)]);
                    if ($inserted) $links[] = ['type'=>'page','target'=>$page['slug'],'label'=>$page['title'],'new_tab'=>false];
                }
                if (empty($theme['chrome']['footer']['links'])) $theme['chrome']['footer']['links'] = $links;
            }
            $store->updateThemeSettings($theme);$this->em->flush();
        });
    }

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
