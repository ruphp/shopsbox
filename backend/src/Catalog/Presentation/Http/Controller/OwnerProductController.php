<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Controller;

use App\Catalog\Application\Contracts\CategoryRepository;
use App\Catalog\Application\Contracts\EntityFlusher;
use App\Catalog\Application\Contracts\ProductImageRepository;
use App\Catalog\Application\Contracts\ProductStructureRepository;
use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Contracts\UuidGenerator;
use App\Catalog\Application\Dto\ChangeProductStatusInput;
use App\Catalog\Application\Dto\CreateProductInput;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Application\Dto\UpdateProductInput;
use App\Catalog\Application\Dto\UploadProductImageInput;
use App\Catalog\Application\Exception\InvalidProductImageInput;
use App\Catalog\Application\Exception\InvalidProductInput;
use App\Catalog\Application\Exception\InvalidProductStatusTransition;
use App\Catalog\Application\Exception\ProductNotFound;
use App\Catalog\Application\UseCase\ChangeProductStatusUseCase;
use App\Catalog\Application\UseCase\CreateProductUseCase;
use App\Catalog\Application\UseCase\ListProductsUseCase;
use App\Catalog\Application\UseCase\UpdateProductUseCase;
use App\Catalog\Application\UseCase\UploadProductImageUseCase;
use App\Catalog\Application\Service\VariantGalleryNormalizer;
use App\FileStorage\Application\UseCase\UploadStoreMediaFileUseCase;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

#[Route('/owner/products')]
final readonly class OwnerProductController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private ListProductsUseCase $listProducts,
        private CreateProductUseCase $createProduct,
        private UpdateProductUseCase $updateProduct,
        private ChangeProductStatusUseCase $changeProductStatus,
        private UploadProductImageUseCase $uploadProductImage,
        private UploadStoreMediaFileUseCase $uploadStoreMediaFile,
        private CategoryRepository $categoryRepository,
        private ProductImageRepository $productImageRepository,
        private ProductStructureRepository $productStructureRepository,
        private EntityFlusher $entityFlusher,
        private StoreMediaLibraryRepository $mediaLibraryRepository,
        private UuidGenerator $uuidGenerator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private ProductRepository $productRepository,
        private StoreLaunchFlow $launch,
        private \App\FileStorage\Application\Contracts\MediaFolderRepository $mediaFolders,
        private ?\App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent $starterContent = null,
    ) {
    }

    #[Route('', name: 'owner_products', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }

        return new Response($this->twig->render('tenant/products.html.twig', [
            'settings' => $settings,
            'products' => $this->listProducts->execute($settings->storeId),
            'notice' => $request->query->getString('notice'),
        ]));
    }

    #[Route('/new', name: 'owner_product_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }

        return $this->renderForm($settings);
    }

    #[Route('/demo/{action}', name: 'owner_products_demo', methods: ['POST'], priority: 100)]
    public function demo(Request $request, string $action): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) return $settings;
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('store_demo_'.$settings->storeId, $request->request->getString('_token')))) return new Response('Обновите страницу перед продолжением.', 403);
        if ($this->starterContent === null || !in_array($action, ['hide','show','restore','archive'], true)) return new Response('Действие недоступно.', 404);
        $id = $request->request->getString('product_id') ?: null;
        if ($id !== null && !in_array($id, $settings->themeSettings['starter_product_ids'] ?? [], true)) return new Response('Товар недоступен.', 404);
        try {
            if ($action === 'restore') {
                $setup = $settings->themeSettings['launch_setup'] ?? [];
                $this->starterContent->applyKit($settings->storeId, $settings->tenantId, $setup['theme'] ?? '', $setup['style'] ?? '', true, false, true);
                $this->starterContent->setDemoVisible($settings->storeId, $settings->tenantId, true);
            } elseif ($action === 'archive') {
                if ($id === null) return new Response('Выберите товар.', 422);
                $this->starterContent->setDemoVisible($settings->storeId, $settings->tenantId, false, $id);
                $this->changeProductStatus->execute(new ChangeProductStatusInput($settings->storeId, $id, 'archived'));
            } else $this->starterContent->setDemoVisible($settings->storeId, $settings->tenantId, $action === 'show', $id);
        } catch (\InvalidArgumentException $error) {return new Response($error->getMessage(), 422);}
        return new RedirectResponse('/owner/products?notice=demo', 303);
    }

    #[Route('/article', name: 'owner_product_article_generate', methods: ['POST'])]
    public function generateArticle(Request $request): Response
    {
        $settings=$this->settings($request);
        if(!$settings instanceof StoreSettingsView) return $settings;
        $headers=['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer'];
        if(!$this->validCsrf($request,'owner_product_article_'.$settings->storeId)) return new JsonResponse(['error'=>'invalid_token'],403,$headers);
        try {return new JsonResponse(['article'=>$this->productRepository->nextSku($settings->storeId)],200,$headers);}
        catch(InvalidArgumentException) {return new JsonResponse(['error'=>'article_unavailable'],422,$headers);}
    }

    #[Route('/new', name: 'owner_product_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }
        if (!$this->validCsrf($request, 'owner_product_create')) {
            return $this->renderForm($settings, null, 'Форма устарела. Обновите страницу и повторите сохранение.', $request);
        }

        try {
            $product = $this->createProduct->execute(new CreateProductInput(
                $settings->tenantId,
                $settings->storeId,
                $request->request->getString('name'),
                $this->submittedSlug($request),
                $this->nullable($request->request->getString('category_id')),
                $this->nullable($request->request->getString('description')),
                'draft',
                $request->request->getString('price'),
                $request->request->getString('weight'),
                $request->request->getString('weight_unit', 'g'),
                $request->request->getString('sku'),
                $this->submittedPricingMode($request),
            ));
        } catch (InvalidProductInput $exception) {
            return $this->renderForm($settings, null, $this->productError($exception), $request);
        }

        return new RedirectResponse('/owner/products/'.$product->id.'?notice=created');
    }

    #[Route('/{productId}', name: 'owner_product_edit', methods: ['GET'])]
    public function edit(Request $request, string $productId): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }

        $product = $this->ownedProduct($settings->storeId, $productId);
        if (!$product instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }

        return $this->renderForm($settings, $product, null, null, $request->query->getString('notice'), variantPage: $request->query->getInt('variant_page',1));
    }

    #[Route('/{productId}', name: 'owner_product_update', methods: ['POST'])]
    public function update(Request $request, string $productId): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }

        $product = $this->ownedProduct($settings->storeId, $productId);
        if (!$product instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }
        if (!$this->validCsrf($request, 'owner_product_update_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу и повторите сохранение.', $request);
        }

        $pricingMode = $this->submittedPricingMode($request, $product->pricingMode);
        try {
            $this->updateProduct->execute(new UpdateProductInput(
                $settings->storeId,
                $productId,
                $request->request->getString('name'),
                $this->submittedSlug($request),
                $this->nullable($request->request->getString('category_id')),
                $this->nullable($request->request->getString('description')),
                $pricingMode === 'individual' ? $product->price : $request->request->getString('price'),
                $request->request->has('weight') ? $request->request->getString('weight') : null,
                $request->request->getString('weight_unit', 'g'),
                $request->request->has('sku') ? $request->request->getString('sku') : null,
                $pricingMode,
            ));
        } catch (InvalidProductInput $exception) {
            return $this->renderForm($settings, $product, $this->productError($exception), $request);
        } catch (ProductNotFound) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }

        return new RedirectResponse('/owner/products/'.$productId.'?notice=saved');
    }

    #[Route('/{productId}/status/{status}', name: 'owner_product_status', methods: ['POST'])]
    public function status(Request $request, string $productId, string $status): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }
        if (!$this->ownedProduct($settings->storeId, $productId) instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }
        if (!$this->validCsrf($request, 'owner_product_status_'.$productId)) {
            return new Response('Форма устарела. Обновите страницу.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $before = $this->launch->forSettings($settings);
            $this->changeProductStatus->execute(new ChangeProductStatusInput($settings->storeId, $productId, $status));
        } catch (InvalidProductInput|InvalidProductStatusTransition $exception) {
            return $this->renderForm(
                $settings,
                $this->ownedProduct($settings->storeId, $productId),
                $exception instanceof InvalidProductStatusTransition
                    ? 'Из архива товар восстановить нельзя.'
                    : 'Неизвестный статус товара.',
            );
        } catch (ProductNotFound) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }

        $destination = $this->launch->afterStep((string) $request->getSession()->get('shopsbox_auth_email'), $before, 'products');
        return new RedirectResponse($destination ?? '/owner/products/'.$productId.'?notice=status', Response::HTTP_SEE_OTHER);
    }

    #[Route('/{productId}/images', name: 'owner_product_image_upload', methods: ['POST'])]
    public function uploadImage(Request $request, string $productId): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }
        $product = $this->ownedProduct($settings->storeId, $productId);
        if (!$product instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }
        if (!$this->validCsrf($request, 'owner_product_images_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу и повторите загрузку.');
        }

        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->renderForm($settings, $product, 'Выберите изображение для загрузки.');
        }

        try {
            $contents = file_get_contents($file->getPathname());
            $this->uploadProductImage->execute(new UploadProductImageInput(
                $settings->storeId,
                $productId,
                $file->getClientOriginalName(),
                (string) $file->getMimeType(),
                $file->getSize(),
                is_string($contents) ? $contents : '',
            ));
        } catch (InvalidProductImageInput $exception) {
            return $this->renderForm($settings, $product, $this->imageError($exception));
        }

        return new RedirectResponse('/owner/products/'.$productId.'?notice=image');
    }

    #[Route('/{productId}/images/from-media', name: 'owner_product_image_attach', methods: ['POST'])]
    public function attachImage(Request $request, string $productId): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) { return $settings; }
        $product = $this->ownedProduct($settings->storeId, $productId);
        if (!$product instanceof ProductView) { return new Response('Товар не найден.', Response::HTTP_NOT_FOUND); }
        if (!$this->validCsrf($request, 'owner_product_images_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу.');
        }
        $file = $this->mediaLibraryRepository->findByStore($settings->storeId, $request->request->getString('media_file_id'));
        if ($file === null || $file->mediaType !== 'image') {
            return $this->renderForm($settings, $product, 'Выберите изображение из медиатеки.');
        }
        $this->productImageRepository->persist($this->uuidGenerator->generate(), $productId, $file->id);
        $this->entityFlusher->flush();
        return new RedirectResponse('/owner/products/'.$productId.'?notice=image');
    }

    #[Route('/{productId}/images/{imageId}/primary', name: 'owner_product_image_primary', methods: ['POST'])]
    public function primaryImage(Request $request, string $productId, string $imageId): Response
    {
        return $this->changeImage($request, $productId, $imageId, false);
    }

    #[Route('/{productId}/images/{imageId}/delete', name: 'owner_product_image_remove', methods: ['POST'])]
    public function removeImage(Request $request, string $productId, string $imageId): Response
    {
        return $this->changeImage($request, $productId, $imageId, true);
    }

    #[Route('/{productId}/attributes', name: 'owner_product_attribute_create', methods: ['POST'])]
    #[Route('/{productId}/attributes/{attributeId}', name: 'owner_product_attribute_update', methods: ['POST'])]
    public function attribute(Request $request, string $productId, ?string $attributeId = null): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) {
            return $context;
        }
        [$settings, $product] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу.');
        }

        $name = trim($request->request->getString('name'));
        $value = trim($request->request->getString('value'));
        if ($attributeId !== null && $request->request->getBoolean('_delete')) {
            $changed = $this->productStructureRepository->deleteAttribute($settings->storeId, $productId, $attributeId);
        } elseif ($name === '' || $this->textLength($name) > 120 || $value === '') {
            return $this->renderForm($settings, $product, 'Укажите название и значение характеристики.');
        } elseif ($attributeId === null) {
            $this->productStructureRepository->createAttribute($settings->tenantId, $settings->storeId, $productId, $name, $value);
            $changed = true;
        } else {
            $changed = $this->productStructureRepository->updateAttribute($settings->storeId, $productId, $attributeId, $name, $value);
        }

        return $this->finishStructureChange($settings, $product, $changed, 'Характеристика не найдена.', 'characteristics');
    }

    #[Route('/{productId}/options', name: 'owner_product_option_group_create', methods: ['POST'])]
    #[Route('/{productId}/options/{groupId}', name: 'owner_product_option_group_update', methods: ['POST'])]
    public function optionGroup(Request $request, string $productId, ?string $groupId = null): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) {
            return $context;
        }
        [$settings, $product] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу.');
        }

        $name = trim($request->request->getString('name'));
        if ($groupId !== null && $request->request->getBoolean('_delete')) {
            $changed = $this->productStructureRepository->deleteOptionGroup($settings->storeId, $productId, $groupId);
        } elseif ($name === '' || $this->textLength($name) > 120) {
            return $this->renderForm($settings, $product, 'Укажите свойство варианта, например «Длина», «Размер» или «Цвет».');
        } elseif ($groupId === null) {
            $this->productStructureRepository->createOptionGroup($settings->tenantId, $settings->storeId, $productId, $name);
            $changed = true;
        } else {
            $changed = $this->productStructureRepository->updateOptionGroup($settings->storeId, $productId, $groupId, $name);
        }

        return $this->finishStructureChange($settings, $product, $changed, 'Свойство варианта не найдено.', 'options');
    }

    #[Route('/{productId}/options/{groupId}/values', name: 'owner_product_option_value_create', methods: ['POST'])]
    #[Route('/{productId}/options/{groupId}/values/{valueId}', name: 'owner_product_option_value_update', methods: ['POST'])]
    public function optionValue(Request $request, string $productId, string $groupId, ?string $valueId = null): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) {
            return $context;
        }
        [$settings, $product] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) {
            return $this->renderForm($settings, $product, 'Форма устарела. Обновите страницу.');
        }

        $value = trim($request->request->getString('value'));
        if ($valueId !== null && $request->request->getBoolean('_delete')) {
            $changed = $this->productStructureRepository->deleteOptionValue($settings->storeId, $productId, $valueId);
        } elseif ($value === '' || $this->textLength($value) > 120) {
            return $this->renderForm($settings, $product, 'Укажите значение свойства, например «10 см», «M» или «Красный».');
        } elseif ($valueId === null) {
            $changed = $this->productStructureRepository->createOptionValue($settings->tenantId, $settings->storeId, $productId, $groupId, $value);
        } else {
            $changed = $this->productStructureRepository->updateOptionValue($settings->storeId, $productId, $valueId, $value);
        }

        return $this->finishStructureChange($settings, $product, $changed, 'Значение свойства не найдено.', 'options');
    }

    #[Route('/{productId}/variants', name: 'owner_product_variant_create', methods: ['POST'])]
    #[Route('/{productId}/variants/{variantId}', name: 'owner_product_variant_update', methods: ['POST'])]
    public function variant(Request $request, string $productId, ?string $variantId = null): Response
    {
        $variantPage = max(1,$request->query->getInt('variant_page',1));
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) {
            return $context;
        }
        [$settings, $product] = $context;
        $renderError = fn(string $message): Response => $this->renderForm($settings, $product, $message, variantPage: $variantPage);
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) {
            return $renderError('Форма устарела. Обновите страницу.');
        }

        if ($variantId !== null && $request->request->getBoolean('_delete')) {
            try { $changed = $this->productStructureRepository->deleteVariant($settings->storeId, $productId, $variantId); }
            catch (\DomainException $e) { return $renderError($e->getMessage()); }

            return $this->finishStructureChange($settings, $product, $changed, 'Вариант не найден.', 'variants', $variantPage);
        }

        $name = trim($request->request->getString('name'));
        $sku = trim($request->request->getString('sku'));
        $priceAdjustment = str_replace(',', '.', trim($request->request->getString('price_adjustment')));
        $price = $request->request->has('price') ? str_replace(',', '.', trim($request->request->getString('price'))) : null;
        $useCommonPrice = $request->request->getBoolean('use_common_price');
        if ($useCommonPrice && $product->pricingMode !== 'shared') return $renderError('Для этого товара не включена общая цена вариантов.');
        if (!$useCommonPrice && $price === null && !$request->request->has('price_adjustment')) return $renderError('Укажите цену варианта или включите использование общей цены.');
        if ($name === '' || $this->textLength($name) > 120 || strlen($sku) > 120) {
            return $renderError('Укажите название варианта и артикул.');
        }
        if($sku==='') $sku=$this->productRepository->nextSku($settings->storeId);
        if (!$useCommonPrice && $price !== null && !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $price)) {
            return $renderError('Укажите цену варианта: неотрицательное число, не более двух знаков после запятой.');
        }
        if ($price === null && $priceAdjustment !== '' && !preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/', $priceAdjustment)) {
            return $renderError('Наценка должна быть числом, например 500 или -200.');
        }
        $normalizedAdjustment = $priceAdjustment === '' ? null : number_format((float) $priceAdjustment, 2, '.', '');
        $valueIds = array_values(array_filter($request->request->all('option_values'), 'is_string'));

        try {
            $gallery = $request->request->has('gallery_present') ? (new VariantGalleryNormalizer())->normalize(
                $request->request->all('gallery_media_ids'),
                $this->mediaLibraryRepository->listByStore($settings->storeId, 'image'),
            ) : null;
            if ($variantId === null) {
                $this->productStructureRepository->createVariant(
                    $settings->tenantId,
                    $settings->storeId,
                    $productId,
                    $name,
                    $sku,
                    $normalizedAdjustment,
                    $request->request->getBoolean('active'),
                    $valueIds,
                    $gallery,
                    $price,
                    $useCommonPrice,
                );
                $changed = true;
            } else {
                $changed = $this->productStructureRepository->updateVariant(
                    $settings->storeId,
                    $productId,
                    $variantId,
                    $name,
                    $sku,
                    $normalizedAdjustment,
                    $request->request->getBoolean('active'),
                    $valueIds,
                    $gallery,
                    $price,
                    $useCommonPrice,
                );
            }
        } catch (InvalidArgumentException $exception) {
            return $renderError($exception->getMessage());
        }

        return $this->finishStructureChange($settings, $product, $changed, 'Вариант не найден.', 'variants', $variantPage);
    }

    #[Route('/{productId}/variants/{variantId}/visibility', name: 'owner_product_variant_visibility', methods: ['POST'], priority: 20)]
    public function variantVisibility(Request $request, string $productId, string $variantId): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) return $context;
        [$settings] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) return new JsonResponse(['error' => 'Форма устарела. Обновите страницу.'], 403);
        if (!\Symfony\Component\Uid\Uuid::isValid($variantId)) return new JsonResponse(['error' => 'Вариант не найден.'], 404);
        if (!\Symfony\Component\Uid\Uuid::isValid($variantId)) return new JsonResponse(['error' => 'Вариант не найден.'], 404);
        $value = $request->request->get('active');
        if (!in_array($value, ['0', '1'], true)) return new JsonResponse(['error' => 'Некорректный статус варианта.'], 422);
        if (!$this->productStructureRepository->setVariantActive($settings->storeId, $productId, $variantId, $value === '1')) return new JsonResponse(['error' => 'Вариант не найден.'], 404);
        return new JsonResponse(['variantId' => $variantId, 'active' => $value === '1']);
    }

    #[Route('/{productId}/variants/save-all', name: 'owner_product_variants_save_all', methods: ['POST'], priority: 20)]
    public function saveVariants(Request $request, string $productId): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) return $context;
        [$settings, $product] = $context;
        if (strlen($request->getContent()) > 131072) return new JsonResponse(['error' => 'Слишком много данных. Сохраните варианты по отдельности.'], 413);
        $request->request->replace($request->toArray());
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) return new JsonResponse(['error' => 'Форма устарела. Обновите страницу.'], 403);
        $rows = $request->request->all('variants');
        if ($rows === [] || count($rows) > 20) return new JsonResponse(['error' => 'За один раз можно сохранить от 1 до 20 вариантов.'], 422);
        $media = $this->mediaLibraryRepository->listByStore($settings->storeId, 'image');
        $updates = [];
        foreach ($rows as $id => $row) {
            if (!is_string($id) || !\Symfony\Component\Uid\Uuid::isValid($id) || !is_array($row)) return new JsonResponse(['error' => 'Некорректный список вариантов.'], 422);
            try {
                $fields = new \Symfony\Component\HttpFoundation\InputBag($row);
                $name = trim($fields->getString('name'));
                $sku = trim($fields->getString('sku'));
                $common = $fields->getBoolean('use_common_price');
                $price = $common ? null : str_replace(',', '.', trim($fields->getString('price')));
                if ($name === '' || $this->textLength($name) > 120 || strlen($sku) > 120) throw new InvalidArgumentException('Укажите название варианта и артикул.');
                if ($common && $product->pricingMode !== 'shared') throw new InvalidArgumentException('У товара не включена общая цена вариантов.');
                if (!$common && !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $price)) throw new InvalidArgumentException('Укажите цену варианта: неотрицательное число, не более двух знаков после запятой.');
                $gallery = $fields->getBoolean('gallery_present') ? (new VariantGalleryNormalizer())->normalize($fields->all('gallery_media_ids'), $media) : null;
                $updates[$id] = ['name' => $name, 'sku' => $sku, 'priceAdjustment' => null, 'active' => $fields->getBoolean('active'), 'optionValueIds' => array_values(array_filter($fields->all('option_values'), 'is_string')), 'gallerySettings' => $gallery, 'price' => $price, 'useCommonPrice' => $common];
            } catch (InvalidArgumentException $exception) {
                return new JsonResponse(['error' => $exception->getMessage(), 'variantId' => $id], 422);
            }
        }
        try {
            $this->productStructureRepository->updateVariants($settings->storeId, $productId, $updates);
        } catch (InvalidProductInput $exception) {
            return new JsonResponse(['error' => $exception->getMessage(), 'variantId' => $exception->field], 422);
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }
        $page = max(1, $request->query->getInt('variant_page', 1));
        return new JsonResponse(['redirect' => '/owner/products/'.$productId.'?notice=structure'.($page > 1 ? '&variant_page='.$page : '').'#variants']);
    }

    #[Route('/{productId}/variants/{variantId}/gallery', name: 'owner_product_variant_gallery', methods: ['POST'])]
    public function variantGallery(Request $request, string $productId, string $variantId): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) return $context;
        [$settings] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) return new JsonResponse(['error' => 'Форма устарела. Обновите страницу.'], 403);
        try {
            $media = $this->mediaLibraryRepository->listByStore($settings->storeId, 'image');
            $gallery = (new VariantGalleryNormalizer())->normalize($request->request->all('media_ids'), $media);
            if (!$this->productStructureRepository->updateVariantGallery($settings->storeId, $productId, $variantId, $gallery)) return new JsonResponse(['error' => 'Вариант не найден.'], 404);
            $this->entityFlusher->flush();
            $images = [];
            foreach ($gallery['media_ids'] as $id) foreach ($media as $image) if ($image->id === $id) $images[] = ['id' => $id, 'url' => $image->publicUrl, 'name' => $image->originalName];
            return new JsonResponse(['variantId' => $variantId, 'images' => $images], 200, ['Cache-Control' => 'private, no-store', 'Vary' => 'Cookie']);
        } catch (InvalidArgumentException $exception) { return new JsonResponse(['error' => $exception->getMessage()], 422); }
    }

    #[Route('/{productId}/variants/{variantId}/image', name: 'owner_product_variant_image_upload', methods: ['POST'])]
    public function uploadVariantImage(Request $request, string $productId, string $variantId): Response
    {
        $json = str_contains($request->headers->get('Accept', ''), 'application/json');
        $variantPage = max(1,$request->query->getInt('variant_page',1));
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) return $context;
        [$settings, $product] = $context;
        $failure = fn (string $message, int $status = 422): Response => $json ? new JsonResponse(['error' => $message], $status, ['Cache-Control' => 'private, no-store']) : ($status === 403 || $status === 404 ? new Response($message, $status) : $this->renderForm($settings, $product, $message));
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) return $failure('Форма устарела. Обновите страницу.', 403);
        $variant = null;
        foreach ($this->productStructureRepository->view($settings->storeId, $productId)->variants as $item) if ($item['id'] === $variantId) $variant = $item;
        if ($variant === null) return $failure('Вариант не найден.', 404);
        $gallery = $variant['gallerySettings'];
        $ids = $gallery['media_ids'] ?? [];
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile || !$file->isValid()) return $failure('Выберите фотографию варианта.');
        if ($file->getSize() < 1 || $file->getSize() > 5_242_880) return $failure('Размер изображения должен быть от 1 байта до 5 МБ.');
        if (!in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return $failure('Этот формат изображения не поддерживается.');
        $contents = file_get_contents($file->getPathname());
        if (!is_string($contents) || $contents === '') return $failure('Не удалось прочитать фотографию.');
        $requestId = $request->request->getString('request_id');
        $fingerprint = hash('sha256', $productId.':'.$variantId.':'.$contents);
        $receiptKey = 'shopsbox_variant_photo_receipts_'.$settings->storeId;
        $receipts = $request->getSession()->get($receiptKey, []);
        if ($json) {
            if (!\Symfony\Component\Uid\Uuid::isValid($requestId)) return $failure('Обновите страницу и повторите загрузку.');
            if (isset($receipts[$requestId])) return $receipts[$requestId]['fingerprint'] === $fingerprint ? new JsonResponse($receipts[$requestId]['result'], 200, ['Cache-Control' => 'private, no-store']) : $failure('Повторный запрос содержит другой файл.', 409);
        }
        if (count($ids) >= 12) return $failure('У варианта может быть не больше 12 фотографий.');
        try {
            $folder = $this->mediaFolders->forProduct($settings->storeId, $settings->tenantId, $productId);
            $saved = $this->uploadStoreMediaFile->execute((string) $request->getSession()->get('shopsbox_auth_email'), $file->getClientOriginalName(), (string) $file->getMimeType(), $file->getSize(), is_string($contents) ? $contents : '');
            $this->mediaFolders->move($settings->storeId, $settings->tenantId, $saved->id, $folder['id'], 'image');
            if ($json) {
                $gallery = $this->productStructureRepository->prependVariantImage($settings->storeId, $productId, $variantId, $saved->id);
                if ($gallery === null) return $failure('Вариант не найден.', 404);
                $result = ['variantId' => $variantId, 'image' => ['id' => $saved->id, 'url' => $saved->publicUrl, 'name' => $saved->originalName], 'media_ids' => $gallery['media_ids']];
                $receipts[$requestId] = ['fingerprint' => $fingerprint, 'result' => $result];
                $request->getSession()->set($receiptKey, array_slice($receipts, -20, null, true));
                return new JsonResponse($result, 200, ['Cache-Control' => 'private, no-store', 'Vary' => 'Cookie']);
            }
            $ids[] = $saved->id;
            $gallery = (new VariantGalleryNormalizer())->normalize($ids, $this->mediaLibraryRepository->listByStore($settings->storeId, 'image'));
            $changed = $this->productStructureRepository->updateVariantGallery($settings->storeId, $productId, $variantId, $gallery);
        } catch (InvalidArgumentException $exception) { return $failure($exception->getMessage()); }
        return $this->finishStructureChange($settings, $product, $changed, 'Вариант не найден.', 'variants', $variantPage);
    }

    private function changeImage(Request $request, string $productId, string $imageId, bool $delete): Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }
        if (!$this->ownedProduct($settings->storeId, $productId) instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }
        if (!$this->validCsrf($request, 'owner_product_images_'.$productId)) {
            return new Response('Форма устарела. Обновите страницу.', Response::HTTP_BAD_REQUEST);
        }

        $changed = $delete
            ? $this->productImageRepository->delete($settings->storeId, $productId, $imageId)
            : $this->productImageRepository->setPrimary($settings->storeId, $productId, $imageId) !== null;
        if (!$changed) {
            return new Response('Изображение не найдено.', Response::HTTP_NOT_FOUND);
        }
        $this->entityFlusher->flush();

        return new RedirectResponse('/owner/products/'.$productId.'?notice='.($delete ? 'image_deleted' : 'primary'));
    }

    #[Route('/{productId}/variants/generate', name: 'owner_product_variant_generate', methods: ['POST'], priority: 10)]
    public function generateVariants(Request $request, string $productId): Response
    {
        $context = $this->structureContext($request, $productId);
        if ($context instanceof Response) return $context;
        [$settings, $product] = $context;
        if (!$this->validCsrf($request, 'owner_product_structure_'.$productId)) return new Response('Форма устарела. Обновите страницу.', Response::HTTP_BAD_REQUEST);
        try {
            $raw = str_replace(',', '.', trim($request->request->getString('generation_price')));
            if ($raw !== '' && !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) throw new InvalidArgumentException('Укажите неотрицательную цену, не более двух знаков после запятой.');
            $count = $this->productStructureRepository->generateVariantCombinations($settings->storeId, $productId, $raw === '' ? null : $raw);
            return new RedirectResponse('/owner/products/'.$productId.'?notice='.($count > 0 ? 'generated' : 'combinations_current').'&generated='.$count.'#variants');
        } catch (InvalidArgumentException $exception) {
            return $this->renderForm($settings, $product, $exception->getMessage());
        }
    }

    private function submittedSlug(Request $request): string
    {
        return $request->request->getBoolean('auto_slug') ? '' : $request->request->getString('slug');
    }

    private function submittedPricingMode(Request $request, string $fallback = 'simple'): string
    {
        $mode = $request->request->getString('pricing_mode', $fallback);
        if ($mode !== 'variants') return $mode;
        return trim($request->request->getString('price')) === '' ? 'individual' : 'shared';
    }

    private function renderForm(
        StoreSettingsView $settings,
        ?ProductView $product = null,
        ?string $error = null,
        ?Request $request = null,
        string $notice = '',
        int $variantPage = 1,
    ): Response {
        return new Response($this->twig->render('tenant/product_form.html.twig', [
            'settings' => $settings,
            'product' => $product,
            'categories' => $this->categoryRepository->listByStore($settings->storeId),
            'images' => $product instanceof ProductView
                ? $this->productImageRepository->listByStoreAndProduct($settings->storeId, $product->id)
                : [],
            'mediaFiles' => $product instanceof ProductView
                ? $this->mediaLibraryRepository->listByStore($settings->storeId, 'image')
                : [],
            'structure' => $product instanceof ProductView
                ? $this->productStructureRepository->view($settings->storeId, $product->id, $variantPage, 20)
                : null,
            'form' => $request instanceof Request ? $request->request->all() : [],
            'error' => $error,
            'notice' => $notice,
        ]), $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function settings(Request $request): StoreSettingsView|Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return new RedirectResponse('/auth/login');
        }

        try {
            return $this->showStoreSettings->execute($email);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }
    }

    /** @return array{StoreSettingsView, ProductView}|Response */
    private function structureContext(Request $request, string $productId): array|Response
    {
        $settings = $this->settings($request);
        if (!$settings instanceof StoreSettingsView) {
            return $settings;
        }
        $product = $this->ownedProduct($settings->storeId, $productId);
        if (!$product instanceof ProductView) {
            return new Response('Товар не найден.', Response::HTTP_NOT_FOUND);
        }

        return [$settings, $product];
    }

    private function finishStructureChange(StoreSettingsView $settings, ProductView $product, bool $changed, string $notFound, string $anchor, int $variantPage = 1): Response
    {
        if (!$changed) {
            return $this->renderForm($settings, $product, $notFound);
        }
        $this->entityFlusher->flush();

        return new RedirectResponse('/owner/products/'.$product->id.'?notice=structure'.($variantPage > 1 ? '&variant_page='.$variantPage : '').'#'.$anchor);
    }

    private function ownedProduct(string $storeId, string $productId): ?ProductView
    {
        foreach ($this->listProducts->execute($storeId) as $product) {
            if ($product->id === $productId) {
                return $product;
            }
        }

        return null;
    }

    private function validCsrf(Request $request, string $id): bool
    {
        return $this->csrfTokenManager->isTokenValid(new CsrfToken($id, $request->request->getString('_token')));
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function textLength(string $value): int
    {
        preg_match_all('/./us', $value, $characters);

        return count($characters[0]);
    }

    private function productError(InvalidProductInput $exception): string
    {
        return match ($exception->field) {
            'name' => 'Укажите название товара длиной до 180 символов.',
            'slug' => str_contains($exception->getMessage(), 'already used')
                ? 'Такая ссылка на товар уже занята.'
                : 'В ссылке на товар используйте только латинские буквы в нижнем регистре, цифры и дефисы.',
            'category_id' => 'Выбранная категория не принадлежит этому магазину.',
            'price' => 'Укажите цену числом, не более двух знаков после запятой.',
            'weight' => $exception->getMessage(),
            'sku' => $exception->getMessage(),
            'catalog_limit' => $exception->getMessage(),
            default => 'Проверьте заполненные поля.',
        };
    }

    private function imageError(InvalidProductImageInput $exception): string
    {
        return match ($exception->field) {
            'mime_type' => 'Поддерживаются изображения JPG, PNG, WebP и GIF.',
            'image' => str_contains($exception->getMessage(), 'too large')
                ? 'Размер изображения не должен превышать 5 МБ.'
                : 'Не удалось загрузить изображение или исчерпан лимит медиатеки.',
            default => 'Не удалось загрузить изображение.',
        };
    }
}
