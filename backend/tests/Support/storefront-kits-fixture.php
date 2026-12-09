<?php

declare(strict_types=1);

use App\Kernel;
use App\Catalog\Domain\{ProductStatus, ProductPricingMode};
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\{Product, ProductImage, ProductAttribute, ProductVariant, ProductOptionGroup, ProductOptionValue, ProductVariantOptionValue, Category};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant, Store, User, Role, UserRoleAssignment};
use App\Tenant\Application\Service\{StoreStylePresets, StoreChromeNormalizer, LayoutDocumentNormalizer, CommerceTemplateSettings};
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository;
use App\Sales\Domain\DeliverySettings;
use App\Commerce\Promotions\CouponService;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

$root = dirname(__DIR__, 2); require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA') !== '1' || ($_SERVER['APP_ENV'] ?? '') !== 'dev') throw new RuntimeException('Dedicated local storefront kit environment required');
$kernel = new Kernel('dev', false); $kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager(); $db = $em->getConnection();
$id = static fn (): string => Uuid::v7()->toRfc4122();
$role = $em->getRepository(Role::class)->findOneBy(['code'=>'store_owner','scope'=>'store']);
if (!$role) { $role = new Role($id(),'store_owner','Владелец','store',[]); $em->persist($role); $em->flush(); }
$result = []; $tag = bin2hex(random_bytes(4));
$selectedTheme=match($argv[1] ?? ''){'gift-styles'=>'gifts','cosmetics-styles'=>'cosmetics',default=>'flowers'};
$styles = \App\Tenant\Application\Service\StorefrontKitCatalog::styles($selectedTheme);
$entries = in_array($argv[1] ?? '',['flower-styles','gift-styles','cosmetics-styles'],true) ? array_fill_keys(array_keys($styles),$selectedTheme) : (isset(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES[$argv[1] ?? '']) ? [($argv[1])=>($argv[1])] : ['flowers'=>'flowers','gifts'=>'gifts']);
foreach ($entries as $entry => $key) {
    $directory = $root.'/resources/storefront-kits/'.$key;
    $kit = json_decode(file_get_contents($directory.'/kit.json'), true, 32, JSON_THROW_ON_ERROR);
    $catalog = json_decode(file_get_contents($directory.'/catalog.json'), true, 32, JSON_THROW_ON_ERROR);
    $kit += ['coupon'=>'','promotion_title'=>'Сезонная коллекция','content_image'=>$catalog['products'][0]['images'][0]];
    $slug = 'kit-'.$key.($entry !== $key ? '-'.$entry : '').'-'.$tag; $email = $slug.'@example.test';
    $tenant = new Tenant($id(), 'Storefront kit QA', 'active', $email);
    $store = new Store($id(), $tenant, $kit['name'], $slug, $slug.'.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
    $store->approvePublication(null);
    $owner = new User($id(), $tenant, $email, 'Demo owner', 'active', false);
    $owner->setPasswordHash(password_hash('Workflow-local-2026!', PASSWORD_BCRYPT, ['cost'=>4]));
    foreach ([$tenant, $store, $owner, new UserRoleAssignment($id(),$owner,$role,$tenant,$store)] as $entity) $em->persist($entity);
    $categories = [];
    foreach ($kit['categories'] as $categorySlug => $name) { $categories[$categorySlug] = new Category($id(), $tenant, $store, $name, $categorySlug); $em->persist($categories[$categorySlug]); }
    $media = [];
    foreach (glob($root.'/public/assets/demo/'.$key.'/*.webp') as $path) {
        $name = basename($path); $url = '/assets/demo/'.$key.'/'.$name;
        $file = new MediaFile($id(),$store,'system-kit/'.$store->id().'/'.$name,$url,$name,'image/webp',0);
        $em->persist($file); $media[$name] = $file;
    }
    $em->flush();
    $products = []; $variants = []; $folders = new DoctrineMediaFolderRepository($db);
    foreach ($catalog['products'] as $item) {
        $product = new Product($id(),$tenant,$store,$categories[$item['category']],$item['name'],$item['slug'],$item['description'],ProductStatus::ACTIVE,$item['price'],$item['variants'] ? ProductPricingMode::INDIVIDUAL : ProductPricingMode::SIMPLE);
        $product->changeSku($item['sku']); $product->approvePublication(null); $em->persist($product);
        foreach ($item['images'] as $position => $name) { $image = new ProductImage($id(),$product,$media[$name]); $image->changePosition($position); if ($position===0) $image->makePrimary(); $em->persist($image); }
        $position = 0;
        foreach ($item['attributes'] as $name => $value) $em->persist(new ProductAttribute($id(),$tenant,$store,$product,'attr-'.$position,$name,$value,$position++));
        if ($item['variants']) {
            $optionValues=[];
            if(isset($item['options'])){
                foreach($item['options'] as $code=>$option){$group=new ProductOptionGroup($id(),$tenant,$store,$product,$code,$option['name'],count($optionValues));$em->persist($group);foreach($option['values'] as $valueCode=>$label){$value=new ProductOptionValue($id(),$tenant,$store,$group,$valueCode,$label,count($optionValues[$code] ?? []));$em->persist($value);$optionValues[$code][$valueCode]=$value;}}
            }else{$group = new ProductOptionGroup($id(),$tenant,$store,$product,'choice',$item['option'],0); $em->persist($group);}
            foreach ($item['variants'] as $position => $variantData) {
                $variant = new ProductVariant($id(),$tenant,$store,$product,$variantData['name'],$variantData['sku'],'0.00',true); $variant->setPrice($variantData['price']);
                $variant->updateGallery(['media_ids'=>array_map(static fn(string $name):string=>$media[$name]->id(),$variantData['images'])]);
                $em->persist($variant);
                if(isset($item['options']))foreach($variantData['selection'] as $code=>$valueCode)$em->persist(new ProductVariantOptionValue($id(),$variant,$optionValues[$code][$valueCode]));
                else{$value = new ProductOptionValue($id(),$tenant,$store,$group,$variantData['code'],$variantData['name'],$position);$em->persist($value);$em->persist(new ProductVariantOptionValue($id(),$variant,$value));}
                $variants[$item['slug']][$variantData['code']] = $variant->id();
            }
        }
        $em->flush();
        $folder = $folders->forProduct($store->id(),$tenant->id(),$product->id());
        foreach ($item['images'] as $name) $folders->move($store->id(),$tenant->id(),$media[$name]->id(),$folder['id'],'image');
        $products[$item['slug']] = $product->id();
    }
    if (isset(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES[$key])) {
        foreach (array_keys($products) as $position => $productSlug) {
            $entity = $em->find(Product::class, $products[$productSlug]);
            $entity->changeMerchandising(['badge'=>$position === 0 ? 'bestseller' : ($position === 2 ? 'new' : ''), 'previous_price'=>!$entity->usesVariants() && $position === 2 ? number_format((float)$entity->price() + 500,2,'.','') : '', 'related_ids'=>array_values(array_slice(array_diff(array_values($products),[$entity->id()]),0,3))]);
        }
    }
    $theme = StoreStylePresets::initialTheme($kit['name'],$kit['preset']);
    $theme['configured'] = true;
    $theme['hero_autoplay'] = false;
    $theme['hero_slides'] = array_map(static fn(array $slide):array=>[
        'eyebrow'=>$slide['eyebrow'],'title'=>$slide['title'],'text'=>$slide['text'],'button_label'=>$slide['button_label'],'button_url'=>'',
        'secondary_label'=>'Помочь выбрать','secondary_url'=>'#section-kit-selection','alignment'=>$slide['alignment'],'mobile_layout'=>'below',
        'vertical_alignment'=>'center','content_width'=>'narrow','height'=>'regular','image_position'=>'center','text_tone'=>'dark',
        'button_style'=>'accent','content_order'=>'text-first','overlay'=>0,'image_id'=>$media[$slide['image']]->id(),'image_url'=>$media[$slide['image']]->publicUrl(),
    ],$kit['slides']);
    $theme['hero_image_id'] = $theme['hero_slides'][0]['image_id']; $theme['hero_image_url'] = $theme['hero_slides'][0]['image_url'];
    $theme['hero_title'] = $theme['hero_slides'][0]['title']; $theme['hero_text'] = $theme['hero_slides'][0]['text'];
    $theme['sections'] = ['hero','benefits','product:kit-featured','categories','content','layout:kit-promotion','product:kit-collection','layout:kit-selection','faq','layout:kit-contact'];
    $theme['product_blocks'] = [];
    foreach (['featured','collection'] as $pick) $theme['product_blocks'][] = ['id'=>'kit-'.$pick,'title'=>$kit[$pick.'_title'],'source'=>'manual','product_ids'=>array_map(static fn(string $slug):string=>$products[$slug],$kit[$pick]),'columns'=>3,'limit'=>count($kit[$pick]),'layout'=>$pick==='featured'?'grid':'carousel','show_description'=>false,'autoplay'=>false,'interval'=>5];
    $theme['category_images'] = [];
    foreach ($kit['category_images'] as $category => $name) $theme['category_images'][$category] = ['image_id'=>$media[$name]->id(),'image_url'=>$media[$name]->publicUrl()];
    foreach (['benefits_title','benefits','content_title','content_text','faq_title','faqs'] as $field) $theme[$field] = $kit[$field];
    $theme['content_image_id'] = $media[$kit['content_image']]->id(); $theme['content_image_url'] = $media[$kit['content_image']]->publicUrl(); $theme['content_image_position'] = 'right';
    $theme['content_button_label'] = 'Помочь с выбором'; $theme['content_button_url'] = '#section-kit-selection';
    $theme['commerce_templates'] = (new CommerceTemplateSettings())->normalize(['catalog'=>['columns'=>3,'mobile_columns'=>1,'image_fit'=>'contain','search_enabled'=>true,'filters_enabled'=>true,'sort_enabled'=>true,'favorites_enabled'=>true]]);
    $theme['commerce_templates']['catalog']['quick_view_enabled'] = true;
    $theme['storefront_tools'] = ['delivery_progress'=>true,'feedback'=>\App\Commerce\Leads\ContactWidgetSettings::normalize(['enabled'=>true,'title'=>$kit['contact_title'],'consent_slug'=>'data-consent'])];
    $theme['chrome'] = ['header'=>array_replace(StoreChromeNormalizer::HEADER,['brand_text'=>$kit['name'],'links'=>[
        ['label'=>'Главная','type'=>'home','target'=>'','new_tab'=>false],['label'=>'Каталог','type'=>'catalog','target'=>'','new_tab'=>false],['label'=>'Доставка и оплата','type'=>'page','target'=>'delivery','new_tab'=>false],
    ]]),'footer'=>array_replace(StoreChromeNormalizer::FOOTER,['layout'=>'columns','show_domain'=>false,'text'=>'Демонстрационная коллекция. Цены примерные, заказы не исполняются.','links'=>[
        ['label'=>'Каталог','type'=>'catalog','target'=>'','new_tab'=>false],['label'=>'Доставка и оплата','type'=>'page','target'=>'delivery','new_tab'=>false],['label'=>'Политика данных','type'=>'page','target'=>'privacy','new_tab'=>false],
    ]])];
    $section = static fn(string $name,array $elements):array=>['id'=>'kit-'.$name,'label'=>match($name){'selection'=>'Подбор','promotion'=>'Промокод','corporate'=>'Корпоративные подарки',default=>'Связаться'},'rows'=>[['id'=>'row-'.$name,'columns'=>[['id'=>'column-'.$name,'span'=>12,'elements'=>$elements]]]]];
    $document = ['version'=>1,'sections'=>[
        $section('promotion',[['id'=>'kit-coupon','type'=>'promotion','title'=>$kit['promotion_title'],'text'=>$kit['promotion_text'],'coupon_code'=>$kit['coupon'],'button_label'=>'Выбрать в каталоге','show_timer'=>true]]),
        $section('selection',[['id'=>'kit-quiz','type'=>'quiz','title'=>$kit['quiz_title'],'description'=>$kit['quiz_description'],'submit_label'=>'Передать пожелания','questions'=>$kit['quiz_questions'],'privacy_slug'=>'privacy','consent_slug'=>'data-consent']]),
        $section('contact',[['id'=>'contact-title','type'=>'heading','text'=>$kit['contact_title'],'level'=>2],['id'=>'contact-copy','type'=>'text','text'=>$kit['contact_text']],['id'=>'kit-callback','type'=>'form','kind'=>'callback','title'=>'Заказать обратный звонок','description'=>'','display'=>'popup','trigger_label'=>'Обсудить с нами','submit_label'=>'Жду звонка','privacy_slug'=>'privacy','consent_slug'=>'data-consent']]),
    ]];
    if($key==='gifts')$document['sections'][]=$section('corporate',[
        ['id'=>'corporate-title','type'=>'heading','text'=>$kit['corporate_title'],'level'=>2],['id'=>'corporate-copy','type'=>'text','text'=>$kit['corporate_text']],
        ['id'=>'corporate-inquiry','type'=>'form','kind'=>'inquiry','title'=>'Обсудить подарочную партию','description'=>'Укажите количество, бюджет и желаемую дату. Это запрос на согласование, не подтверждённый заказ.','display'=>'popup','trigger_label'=>'Обсудить партию','submit_label'=>'Передать пожелания','privacy_slug'=>'privacy','consent_slug'=>'data-consent'],
    ]);
    $theme['layout_document'] = (new LayoutDocumentNormalizer())->normalize($document,[],['kit-featured','kit-collection']);
    if (isset($styles[$entry])) $theme = \App\Tenant\Application\Service\StorefrontKitStyle::apply($theme,$styles[$entry],$media,$key);
    if ($key==='cosmetics') $theme = \App\Tenant\Application\Service\StorefrontKitBlueprint::build($theme,$kit['name'],$key,isset($styles[$entry])?$entry:array_key_first(\App\Tenant\Application\Service\StorefrontKitCatalog::styles($key)));
    $store->updateThemeSettings($theme); $em->flush();
    $pages = ['privacy'=>['Политика обработки данных','Это документ изолированной локальной демонстрации. Не вводите реальные персональные данные. В рабочем магазине продавец должен указать собственного оператора, цели, основания и сроки обработки.'],
        'data-consent'=>['Согласие на обработку данных','Тестовое согласие для проверки формы демонстрационного магазина. Не юридический шаблон и не разрешение на реальную обработку данных.'],
        'delivery'=>['Доставка и оплата','Это демонстрационная витрина. Реальные покупки и доставка не выполняются. Для проверки интерфейса доступны самовывоз, пример курьерского расчёта и согласование с магазином.']];
    foreach ($pages as $pageSlug => [$title,$body]) $db->insert('store_merchant_pages',['store_id'=>$store->id(),'slug'=>$pageSlug,'revision'=>$id(),'draft_title'=>$title,'draft_body'=>$body,'published_title'=>$title,'published_body'=>$body,'published_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
    (new DoctrineDeliverySettingsRepository($db))->saveForOwner($email,$store->id(),new DeliverySettings(true,'Екатеринбург, демонстрационный пункт','10:00-19:00','',true,'Демонстрационная зона курьера',35000,500000,true,'Условия согласуются с магазином.'));
    if ($kit['coupon']!=='') (new CouponService($db))->save($store->id(),'Asia/Yekaterinburg',['code'=>$kit['coupon'],'kind'=>'percent','value'=>'10.00','minimum'=>'2000.00','enabled'=>'1','max_orders'=>'','ends_at'=>(new DateTimeImmutable('+7 days',new DateTimeZone('Asia/Yekaterinburg')))->format('Y-m-d\TH:i')]);
    $result[$entry] = ['store'=>$store->id(),'slug'=>$slug,'email'=>$email,'products'=>$products,'variants'=>$variants,'coupon'=>$kit['coupon'],'style'=>isset($styles[$entry])?$styles[$entry]['name']:null];
}
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
