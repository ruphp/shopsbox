<?php

declare(strict_types=1);

namespace App\Storefront\Application;

use App\Storefront\Application\Dto\StorefrontCategoryView;
use App\Storefront\Application\Dto\StorefrontHomeView;
use App\Storefront\Application\Dto\StorefrontProductAttributeView;
use App\Storefront\Application\Dto\StorefrontProductBlockView;
use App\Storefront\Application\Dto\StorefrontProductOptionGroupView;
use App\Storefront\Application\Dto\StorefrontProductOptionValueView;
use App\Storefront\Application\Dto\StorefrontProductVariantView;
use App\Storefront\Application\Dto\StorefrontProductView;
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Service\StorefrontKitBlueprint;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use Symfony\Component\Uid\Uuid;

/** Public examples are built from trusted assets, never from merchant records. */
final class TemplateDemoFactory
{
    public function catalog(): array
    {
        $result = [];
        foreach (StorefrontKitCatalog::THEMES as $theme => $name) {
            $kit = $this->manifest($theme, 'kit');
            $styles = [];
            foreach (StorefrontKitCatalog::styles($theme) as $id => $style) {
                $styles[] = ['id' => $id, 'name' => $style['name'], 'slug' => $theme.'--'.$id,
                    'preview' => '/assets/system-media/kit-previews/'.$theme.'/'.$id.'.webp'];
            }
            $result[] = ['id' => $theme, 'name' => $name, 'description' => $kit['slides'][0]['text'], 'styles' => $styles];
        }
        return $result;
    }

    public function selection(string $slug): array
    {
        $parts = explode('--', $slug);
        if (count($parts) !== 2 || !isset(StorefrontKitCatalog::THEMES[$parts[0]])) {
            throw new \InvalidArgumentException('Шаблон не найден.');
        }
        $styles = StorefrontKitCatalog::styles($parts[0], includeArchived: true);
        if (!isset($styles[$parts[1]])) throw new \InvalidArgumentException('Шаблон не найден.');
        $archived = !isset(StorefrontKitCatalog::styles($parts[0])[$parts[1]]);
        return ['theme' => $parts[0], 'style' => $parts[1], 'name' => $styles[$parts[1]]['name'].($archived ? ' (архивный стиль)' : ''), 'archived' => $archived];
    }

    public function home(string $slug): StorefrontHomeView
    {
        $selection = $this->selection($slug);
        $theme = $selection['theme'];
        $kit = $this->manifest($theme, 'kit');
        $appearance = StorefrontKitBlueprint::build([], $kit['name'], $theme, $selection['style']);
        // Demo navigation has no references to merchant legal pages or external sites.
        $links = [['type' => 'home', 'target' => '', 'label' => 'Главная', 'new_tab' => false], ['type' => 'catalog', 'target' => '', 'label' => 'Каталог', 'new_tab' => false]];
        $appearance['chrome']['header']['links'] = $links;
        $appearance['chrome']['header']['show_phone'] = true;
        $appearance['chrome']['header']['phone_number'] = '+777777777';
        $appearance['chrome']['footer']['links'] = array_merge($links, array_map(static fn(array $page):array=>['type'=>'page','target'=>$page['slug'],'label'=>$page['title'],'new_tab'=>false], StorefrontKitCatalog::pages($theme)));
        $appearance['chrome']['footer']['show_domain'] = false;
        $appearance['chrome']['footer']['text'] = 'Демонстрационная коллекция. Цены примерные, заказы не исполняются.';
        $storeId = $this->id('store:'.$slug);
        $categories = [];
        foreach ($kit['categories'] as $code => $name) {
            $categories[$code] = new StorefrontCategoryView($this->id($theme.':category:'.$code), $name, $code);
            $appearance['category_images'][$code] = ['image_url' => '/assets/demo/'.$theme.'/'.$kit['category_images'][$code]];
        }
        $store = new StorefrontStoreView($storeId, $this->id('tenant:'.$slug), $kit['name'], $slug, '', $appearance);
        $products = [];
        foreach ($this->manifest($theme, 'catalog')['products'] as $item) {
            $imageUrls = static fn(array $images): array => array_map(static fn(string $image): string => '/assets/demo/'.$theme.'/'.$image, $images);
            $options = [];
            foreach ($item['options'] ?? [] as $code => $option) {
                $values = [];
                foreach ($option['values'] as $key => $label) $values[] = new StorefrontProductOptionValueView($key, $label);
                $options[] = new StorefrontProductOptionGroupView($option['name'], $values, $code);
            }
            if ($options === [] && $item['variants'] !== []) {
                $options[] = new StorefrontProductOptionGroupView($item['option'] ?? 'Вариант', array_map(static fn(array $variant) => new StorefrontProductOptionValueView($variant['code'], $variant['name']), $item['variants']), 'variant');
            }
            $variants = [];
            foreach ($item['variants'] as $variant) {
                $codes = $variant['selection'] ?? ['variant' => $variant['code']];
                $details = [];
                foreach ($codes as $code => $value) $details[] = ['name' => $item['options'][$code]['name'] ?? ($item['option'] ?? 'Вариант'), 'value' => $item['options'][$code]['values'][$value] ?? $variant['name']];
                $variants[] = new StorefrontProductVariantView($this->id($theme.':'.$item['slug'].':'.$variant['code']), $variant['name'], $variant['sku'], null, array_column($details, 'value'), $imageUrls($variant['images']), array_values($codes), $details, $variant['price']);
            }
            $attributes = [];
            foreach ($item['attributes'] as $name => $value) $attributes[] = new StorefrontProductAttributeView($name, $value);
            $images = $imageUrls($item['images']);
            $products[$item['slug']] = new StorefrontProductView($this->id($theme.':product:'.$item['slug']), $storeId, $item['name'], $item['slug'], $item['description'], $categories[$item['category']], $images[0] ?? null, $attributes, $options, $variants, $item['price'], $images, $variants !== []);
        }
        $blocks = [];
        foreach ($appearance['product_blocks'] as $config) {
            $key = $config['id'] === 'kit-featured' ? 'featured' : 'collection';
            $selected = array_map(static fn(string $productSlug): StorefrontProductView => $products[$productSlug], $kit[$key]);
            $selected = array_slice($selected, 0, $config['limit']);
            $blocks[] = new StorefrontProductBlockView($config['id'], $config['title'], $config['columns'], $config['show_description'], $config['layout'], false, 5, $selected, $config['mobile_columns'] ?? 1);
        }
        return new StorefrontHomeView($store, array_values($products), array_values($categories), $blocks);
    }

    private function manifest(string $theme, string $file): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/storefront-kits/'.$theme.'/'.$file.'.json'), true, 32, JSON_THROW_ON_ERROR);
    }

    private function id(string $key): string
    {
        return Uuid::v5(Uuid::fromString('f04633f6-06e4-4aeb-a278-07b5143db677'), $key)->toRfc4122();
    }
}
