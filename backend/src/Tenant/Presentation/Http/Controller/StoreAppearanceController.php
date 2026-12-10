<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Catalog\Application\Contracts\CategoryRepository;
use App\Catalog\Application\UseCase\ListProductsUseCase;
use App\FileStorage\Application\UseCase\ListStoreMediaLibraryUseCase;
use App\FileStorage\Application\SystemMediaCatalog;
use App\Sales\Application\Dto\CartItemView;
use App\Sales\Application\Dto\CartView;
use App\Sales\Domain\DeliverySettings;
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\UseCase\UpdateStoreAppearanceUseCase;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Contracts\AppearanceRevisionRepository;
use App\Tenant\Application\Service\AppearanceVersion;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Presentation\Http\Form\UpdateStoreAppearanceForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Twig\Environment;

#[Route('/owner/store/appearance')]
final readonly class StoreAppearanceController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private UpdateStoreAppearanceUseCase $updateAppearance,
        private UpdateStoreAppearanceForm $form,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private ListStoreMediaLibraryUseCase $listMediaLibrary,
        private CategoryRepository $categoryRepository,
        private ListProductsUseCase $listProducts,
        private ShowStorefrontHomeUseCase $showStorefrontHome,
        private SystemMediaCatalog $systemMediaCatalog,
        private AppearanceRevisionRepository $revisions,
        private \App\Tenant\Application\Contracts\MerchantPagesRepository $merchantPages,
        private \App\Storefront\Application\Contracts\StorefrontProductRepository $storefrontProducts,
        private \App\Storefront\Application\UseCase\ListStorefrontProductsUseCase $storefrontCatalog,
        private \App\Tenant\Presentation\Http\AppearanceEditSession $editSessions,
        private StoreLaunchFlow $launch,
        private \App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent $starterContent,
    ) {
    }

    #[Route('/start', name: 'owner_store_start', methods: ['GET','POST'])]
    public function start(Request $request): Response
    {
        $email=$this->ownerEmail($request);
        if ($email===null) return new RedirectResponse('/auth/login');
        try {$settings=$this->showStoreSettings->execute($email);}
        catch (StoreSettingsAccessDenied $error) {return new Response($error->getMessage(),403);}
        $guided = ($settings->themeSettings['launch_setup']['version'] ?? 0) === 3;
        if (!in_array($settings->themeSettings['launch_setup']['version'] ?? 0,[2,3],true)) return new RedirectResponse('/owner/store/appearance');
        $error=null;$selected=$request->query->getString('kit');$style=$request->query->getString('kit_style');
        $withProducts=true;$withContent=true;
        if ($request->isMethod('POST')) {
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('store_start_'.$settings->storeId,$request->request->getString('_token')))) throw new AccessDeniedHttpException('Обновите страницу перед продолжением.');
            $selected=$request->request->getString('kit');$style=$request->request->getString('kit_style');
            $empty=$request->request->get('empty')==='1';
            $withProducts=!$empty && $request->request->get('demo_products')==='1';$withContent=!$empty && $request->request->get('demo_content')==='1';
            try {
                $this->starterContent->applyKit($settings->storeId,$settings->tenantId,$selected,$style,$withProducts,$withContent);
                return new RedirectResponse('/owner#launch-publication',303);
            } catch (\InvalidArgumentException $exception) {$error=$exception->getMessage();}
        } elseif (isset($settings->themeSettings['launch_setup']['theme'])) return new RedirectResponse('/owner');
        $themes=(new \App\Storefront\Application\TemplateDemoFactory())->catalog();
        usort($themes,static fn(array $a,array $b):int=>strcmp($a['name'],$b['name']));
        $theme=null;foreach ($themes as $item) if ($item['id']===$selected) $theme=$item;
        return $this->privateEditorResponse(new Response($this->twig->render('tenant/store_start.html.twig',[
            'settings'=>$settings,'themes'=>$themes,'selectedTheme'=>$theme,'selectedStyle'=>$style,'demoProducts'=>$withProducts,'demoContent'=>$withContent,'error'=>$error,
        ]),$error===null?200:422));
    }

    #[Route('', name: 'owner_store_appearance', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        if (in_array($settings->themeSettings['launch_setup']['version'] ?? 0,[2,3],true) && !isset($settings->themeSettings['launch_setup']['theme'])) {
            $query=array_filter(['kit'=>$request->query->getString('kit'),'kit_style'=>$request->query->getString('kit_style')]);
            return new RedirectResponse('/owner/store/appearance/start'.($query?'?'.http_build_query($query):''));
        }
        $theme = $this->appearanceTheme($settings->themeSettings);
        $kitId=$request->query->getString('kit');
        $openedKit = isset(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES[$kitId]);
        if ($openedKit) {
            try {
                $kitStyle = $request->query->getString('kit_style');
                $theme = \App\Tenant\Application\Service\StorefrontKitBlueprint::build($theme, $settings->name, $kitId, $kitStyle);
                $theme['design_style'] = "kit:$kitId:$kitStyle";
            }
            catch (\InvalidArgumentException $error) { return $this->privateEditorResponse(new Response($error->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY)); }
        }
        $mediaImages = array_merge($this->listMediaLibrary->execute($ownerEmail, 'image')->files, $this->systemMediaCatalog->bannerImages(), $this->systemMediaCatalog->kitImages(), $this->systemMediaCatalog->decorativeImages());
        $openedNative = false;
        $conversionError = null;
        $legacySections = array_filter($theme['sections'] ?? ['hero', 'featured'], static fn(mixed $key): bool => !is_string($key) || !str_starts_with($key, 'layout:'));
        if (!$openedKit && !$request->query->getBoolean('legacy') && ($legacySections !== [] || $request->query->getBoolean('native'))) {
            try {
                $images = [];
                foreach ($mediaImages as $image) $images[$image->id] = $image;
                $converted = (new \App\Tenant\Application\Service\LegacyThemeLayoutConverter())->convert($theme, $images, $settings->name);
                $openedNative = $converted !== $theme;
                $theme = $converted;
            } catch (\DomainException|InvalidTenantInput $error) {
                $conversionError = $error->getMessage();
            }
        }
        $theme = $this->withEditorFooter($settings, $theme, $mediaImages);
        $response = new Response($this->twig->render('tenant/store_appearance.html.twig', [
            'settings' => $settings,
            'appearanceTheme' => $theme,
            'appearanceVersion' => AppearanceVersion::token($settings->themeSettings),
            'editingToken' => $this->editSessions->begin($request->getSession(), $settings->storeId, $settings->tenantId, $settings->themeSettings),
            'openedRevision' => false,
            'openedKit' => $openedKit,
            'openedNative' => $openedNative,
            'conversionError' => $conversionError,
            'hasAppearanceDraft' => false,
            'draftSaved' => false,
            'published' => $request->query->getBoolean('published'),
            'previewMissing' => $request->query->getBoolean('preview_missing'),
            'mediaImages' => $mediaImages,
            'categories' => $this->categoryRepository->listByStore($settings->storeId),
            'products' => $this->listProducts->execute($settings->storeId),
            'navigationPages' => $this->navigationPages($ownerEmail, $settings->storeId),
            'previewProducts' => $this->storefrontProducts->listActiveByStore($settings->storeId, true),
            'designGroups' => \App\Tenant\Application\Service\StoreDesignTokens::GROUPS,
            'designValues' => (new \App\Tenant\Application\Service\StoreDesignTokens())->editorValues($theme),
            'stylePresets' => \App\Tenant\Application\Service\StoreStylePresets::all(),
            'systemBenefitIcons' => $this->systemMediaCatalog->benefitIcons(),
            'systemReviewAvatars' => $this->systemMediaCatalog->reviewAvatars(),
        ]));
        return $this->privateEditorResponse($response);
    }

    private function withEditorFooter(StoreSettingsView $settings, array $theme, array $mediaImages): array
    {
        $images = [];
        foreach (array_merge($mediaImages, $this->systemMediaCatalog->logoImages()) as $image) $images[$image->id] = $image;
        return (new \App\Tenant\Application\Service\LegacyThemeLayoutConverter())->withFooter($theme, $images, $settings->name, $settings->previewDomain());
    }

    #[Route('/canvas', name: 'owner_store_appearance_canvas', methods: ['GET', 'POST'])]
    public function canvas(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) {
            return $this->canvasError('Сессия завершена. Войдите снова.', Response::HTTP_UNAUTHORIZED);
        }
        if ($request->isMethod('POST') && !$this->csrfTokenManager->isTokenValid(new CsrfToken('store_appearance', $request->request->getString('_token')))) {
            return $this->canvasError('Обновите страницу перед продолжением.', Response::HTTP_FORBIDDEN);
        }
        try {
            if ($request->isMethod('POST')) {
                $preview = $this->updateAppearance->preview($this->form->fromRequest($request, $email));
                $settings = $preview->settings;
                $theme = $preview->theme;
            } else {
                $settings = $this->showStoreSettings->execute($email);
                $theme = $this->appearanceTheme($settings->themeSettings);
            }
            $store = $this->previewStore($settings, $theme);
            $surface = $request->query->getString('surface', 'home');
            $templates = ['home' => 'home', 'catalog' => 'products', 'product' => 'product', 'cart' => 'cart', 'footer' => 'home', 'top' => 'home', 'sidebar' => 'home', 'bottom' => 'home'];
            foreach (\App\Tenant\Application\Service\LayoutDocumentNormalizer::headerSurfaces() as $position => $label) $templates[$position] = 'home';
            if (!isset($templates[$surface])) throw InvalidTenantInput::forField('preview_surface', 'Выберите страницу предпросмотра.');
            $extra = ['editorSurface' => $surface];
            if ($surface === 'catalog') {
                $view = $this->storefrontCatalog->forStore($store, page: \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request), ownerPreview: true);
            } elseif ($surface === 'product') {
                $product = $this->storefrontProducts->findActiveByStoreAndSlug($store->id, $request->query->getString('product'), true);
                if ($product === null) return $this->canvasError('Выберите опубликованный товар своего магазина.', Response::HTTP_NOT_FOUND);
                $view = new \App\Storefront\Application\Dto\StorefrontProductPageView($store, $product);
            } elseif ($surface === 'cart') {
                $view = null;
                $extra += $this->cartPreview($store, $request->query->getString('cart_preview') === 'empty');
            } else {
                $view = $this->showStorefrontHome->forStore($store, true);
                $extra['footerEditorPreview'] = $surface === 'footer';
            }
            $response = new Response($this->twig->render('tenant/appearance_canvas.html.twig', $extra + [
                'view' => $view,
                'canvasTemplate' => 'storefront/'.$templates[$surface].'.html.twig',
                'appearancePreview' => true,
                'appearanceCanvas' => true,
            ]));
        } catch (StoreSettingsAccessDenied) {
            return $this->canvasError('Оформление магазина недоступно.', Response::HTTP_FORBIDDEN);
        } catch (InvalidTenantInput $exception) {
            return $this->canvasError(in_array($exception->field, ['layout_document', 'design_tokens', 'chrome', 'commerce_templates', 'collection_layouts'], true) ? $exception->getMessage() : 'Проверьте заполнение полей.', Response::HTTP_UNPROCESSABLE_ENTITY, $exception->field);
        } catch (\App\Storefront\Application\Exception\StorefrontPageNotFound|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            return $this->canvasError('Страница каталога не найдена.', Response::HTTP_NOT_FOUND);
        }
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $assetSource = $request->getSchemeAndHttpHost().'/assets/';
        $imageSource = $request->getSchemeAndHttpHost();
        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'self' {$assetSource}; style-src 'self' 'unsafe-inline' {$assetSource}; img-src 'self' {$imageSource} https: data:; font-src 'self' {$assetSource}; frame-src 'self'; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'");

        return $response;
    }

    private function canvasError(string $message, int $status, ?string $field = null): JsonResponse
    {
        return new JsonResponse(['error' => $message, 'field' => $field], $status, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    #[Route('/history', name: 'owner_store_appearance_history', methods: ['GET'])]
    public function history(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) return $this->canvasError('Войдите снова.', Response::HTTP_UNAUTHORIZED);
        try {
            $settings = $this->showStoreSettings->execute($email);
            return $this->canvasError('История оформления отключена.',Response::HTTP_GONE);
        } catch (StoreSettingsAccessDenied) { return $this->canvasError('Нет доступа.', Response::HTTP_FORBIDDEN); }
    }

    #[Route('/draft', name: 'owner_store_appearance_autosave', methods: ['POST'])]
    public function autosave(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) return $this->canvasError('Сессия завершена. Войдите снова.', Response::HTTP_UNAUTHORIZED);
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('store_appearance', $request->request->getString('_token')))) return $this->canvasError('Обновите страницу перед продолжением.', Response::HTTP_FORBIDDEN);
        return $this->canvasError('Автосохранение отключено. Обновите редактор и нажмите «Сохранить».',Response::HTTP_GONE);
    }

    #[Route('/discard', name: 'owner_store_appearance_discard', methods: ['POST'])]
    public function discard(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) return $this->canvasError('Сессия завершена. Войдите снова.', Response::HTTP_UNAUTHORIZED);
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('store_appearance', $request->request->getString('_token')))) return $this->canvasError('Обновите страницу перед продолжением.', Response::HTTP_FORBIDDEN);
        try {
            $settings = $this->showStoreSettings->execute($email);
            $token = $request->request->getString('editing_token');
            $edit = $this->editSessions->get($request->getSession(), $token, $settings->storeId, $settings->tenantId);
            if ($edit['autosaved']) $this->revisions->discardDraft($settings->storeId, $settings->tenantId, $edit['version'], $edit['draft'], $edit['revisions']);
            $this->editSessions->forget($request->getSession(), $token);
            return $this->privateEditorResponse(new JsonResponse(['result' => 'discarded']));
        } catch (AppearanceConflict $error) { return $this->canvasError($error->getMessage(), Response::HTTP_CONFLICT); }
        catch (StoreSettingsAccessDenied) { return $this->canvasError('Нет доступа.', Response::HTTP_FORBIDDEN); }
    }

    /** @param array<string, mixed> $theme */
    private function previewStore(StoreSettingsView $settings, array $theme): StorefrontStoreView
    {
        return new StorefrontStoreView(
            $settings->storeId, $settings->tenantId, $settings->name,
            $settings->slug, $settings->previewDomain(), $theme, $settings->defaultCurrency,
            $settings->contactEmail, $settings->contactPhone, $settings->contactCity, $settings->contactAddress,
        );
    }

    private function cartPreview(StorefrontStoreView $store, bool $empty): array
    {
        $items = [];
        $price = 0;
        if (!$empty) {
            $product = $this->storefrontCatalog->forStore($store, ownerPreview: true)->products[0] ?? null;
            $variant = $product?->variants[0] ?? null;
            $price = (int) round(100 * ($variant?->finalPrice($product->price) ?? (float) ($product?->price ?? '990')));
            $items[] = new CartItemView(
                'preview-item', $product?->id ?? 'preview-item', $variant?->id,
                $product?->name ?? 'Пример товара', $product?->slug ?? 'preview-item', $variant?->name,
                $variant?->imageUrls[0] ?? $product?->imageUrl, $price, 1, $price,
            );
        }
        $delivery = new DeliverySettings(courierEnabled: true, courierZone: 'Пример доставки', courierPriceMinor: 30000, freeFromMinor: 500000);
        $options = $delivery->options($price);
        return [
            'store' => $store, 'cart' => new CartView($store, $items, $price, $store->currency, $delivery),
            'deliveryOptions' => $options, 'selectedDelivery' => $options[0],
            'checkoutError' => null, 'customer' => [], 'shipping' => ['enabled' => false],
            'buyerPolicy' => ['account_enabled' => false, 'guest_allowed' => true],
        ];
    }

    #[Route('/preview', name: 'owner_store_appearance_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $draft = $settings->themeSettings['appearance_draft'] ?? null;
        if (!is_array($draft)) {
            return new RedirectResponse('/owner/store/appearance?preview_missing=1');
        }

        $store = new StorefrontStoreView(
            $settings->storeId,
            $settings->tenantId,
            $settings->name,
            $settings->slug,
            $settings->previewDomain(),
            $draft,
            $settings->defaultCurrency,
            $settings->contactEmail,
            $settings->contactPhone,
            $settings->contactCity,
            $settings->contactAddress,
        );
        $view = $this->showStorefrontHome->forStore($store, true);
        $response = new Response($this->twig->render('tenant/appearance_canvas.html.twig', [
            'view' => $view,
            'appearancePreview' => true,
        ]));
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    #[Route('', name: 'owner_store_appearance_update', methods: ['POST'])]
    public function update(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('store_appearance', $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Недействительный защитный токен. Обновите страницу.');
        }

        try {
            $before = $this->launch->progress($ownerEmail);
            if($request->request->getString('appearance_action')!=='publish')return $this->canvasError('Черновики отключены. Обновите редактор перед сохранением.',Response::HTTP_GONE);
            $input = $this->form->fromRequest($request, $ownerEmail);
            $saved = $this->updateAppearance->execute($input);
            $this->editSessions->forget($request->getSession(), $request->request->getString('editing_token'));
            $destination = $input->action === 'publish' ? $this->launch->afterStep($ownerEmail, $before, 'appearance') : null;
            if (str_contains($request->headers->get('Accept', ''), 'application/json')) return $this->privateEditorResponse(new JsonResponse(['version' => AppearanceVersion::token($saved->themeSettings), 'result' => $input->action, 'redirect' => $destination]));
        } catch (AppearanceConflict $exception) {
            return $this->canvasError($exception->getMessage(), Response::HTTP_CONFLICT);
        } catch (InvalidTenantInput $exception) {
            if (str_contains($request->headers->get('Accept', ''), 'application/json')) return $this->canvasError($exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, $exception->field);
            $settings = $this->showStoreSettings->execute($ownerEmail);
            $mediaImages = array_merge($this->listMediaLibrary->execute($ownerEmail, 'image')->files, $this->systemMediaCatalog->bannerImages(), $this->systemMediaCatalog->kitImages(), $this->systemMediaCatalog->decorativeImages());
            $theme = $this->withEditorFooter($settings, $this->appearanceTheme($settings->themeSettings), $mediaImages);
            return $this->privateEditorResponse(new Response($this->twig->render('tenant/store_appearance.html.twig', [
                'settings' => $settings,
                'appearanceTheme' => $theme,
                'appearanceVersion' => AppearanceVersion::token($settings->themeSettings),
                'editingToken' => $this->editSessions->begin($request->getSession(), $settings->storeId, $settings->tenantId, $settings->themeSettings),
                'hasAppearanceDraft' => false,
                'error' => $exception->getMessage(),
                'mediaImages' => $mediaImages,
                'categories' => $this->categoryRepository->listByStore($settings->storeId),
                'products' => $this->listProducts->execute($settings->storeId),
                'navigationPages' => $this->navigationPages($ownerEmail, $settings->storeId),
                'previewProducts' => $this->storefrontProducts->listActiveByStore($settings->storeId, true),
                'designGroups' => \App\Tenant\Application\Service\StoreDesignTokens::GROUPS,
                'designValues' => (new \App\Tenant\Application\Service\StoreDesignTokens())->editorValues($theme),
                'stylePresets' => \App\Tenant\Application\Service\StoreStylePresets::all(),
                'systemBenefitIcons' => $this->systemMediaCatalog->benefitIcons(),
                'systemReviewAvatars' => $this->systemMediaCatalog->reviewAvatars(),
            ]), Response::HTTP_UNPROCESSABLE_ENTITY));
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new RedirectResponse('/owner/store/appearance?saved=1', Response::HTTP_SEE_OTHER);
    }

    private function privateEditorResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' https://sitewidget.ru/static/lib.js; style-src 'self' 'unsafe-inline' https://sitewidget.ru/static/lib.css https://sitewidget.ru/custom/custom_14.css; img-src 'self' https: data:; connect-src 'self' https://sitewidget.ru/api/ wss://sitewidget.ru/ws-support; frame-src 'self'; form-action 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'self'");

        return $response;
    }

    private function navigationPages(string $email, string $storeId): array
    {
        return array_values(array_map(static fn (array $page): array => ['slug' => $page['slug'], 'title' => $page['published_title'] ?? $page['draft_title'], 'published'=>$page['published_title'] !== null], $this->merchantPages->listForOwner($email, $storeId)));
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * @param array<string, mixed> $themeSettings
     *
     * @return array<string, mixed>
     */
    private function appearanceTheme(array $themeSettings): array
    {
        unset($themeSettings['appearance_draft']);

        return $themeSettings;
    }
}
