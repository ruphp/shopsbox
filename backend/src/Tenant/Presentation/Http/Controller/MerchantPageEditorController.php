<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Exception\MerchantPageConflict;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\MerchantPageLayout;
use App\Tenant\Application\UseCase\ManageMerchantPagesUseCase;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Domain\MerchantPageDraft;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

#[Route('/owner/store/page-editor')]
final readonly class MerchantPageEditorController
{
    public function __construct(private ShowStoreSettingsUseCase $stores, private ManageMerchantPagesUseCase $pages, private CsrfTokenManagerInterface $tokens, private Environment $twig, private \App\Storefront\Application\Service\MerchantPageProductBlocks $products) {}

    #[Route('', name: 'owner_page_editor_list', methods: ['GET'])]
    public function listing(Request $request): Response
    {
        return $this->forOwner($request, function (string $email, StoreSettingsView $store): Response {
            $listing = $this->pages->listing($email, $store->storeId);
            return new JsonResponse(array_map(fn (array $items): array => array_map(fn (array $page): array => $this->pageView($page, $store, false), $items), array_intersect_key($listing, array_flip(['required', 'custom']))));
        });
    }

    #[Route('/{documentSlug}', name: 'owner_page_editor_document', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET', 'POST'])]
    public function document(Request $request, string $documentSlug): Response
    {
        return $this->forOwner($request, function (string $email, StoreSettingsView $store) use ($request, $documentSlug): Response {
            $page = $this->pages->edit($email, $store->storeId, $documentSlug);
            if ($request->isMethod('POST')) {
                if (!$this->validToken($request)) return $this->error('Обновите страницу перед продолжением.', 403);
                $action = $request->request->getString('action', 'save');
                $input = [
                    'slug' => $documentSlug, 'title' => $request->request->getString('title', $page['draft_title'] ?? ''),
                    'body' => $request->request->getString('body', $page['draft_body'] ?? ''),
                    'revision' => $request->request->getString('revision'), 'action' => $action,
                ];
                if (in_array($action, ['unpublish', 'delete'], true) && $page !== null) {
                    $input['title'] = $page['draft_title']; $input['body'] = $page['draft_body'];
                } elseif ($request->request->has('layout_document')) $input['layout'] = \App\Tenant\Application\Service\MerchantPageLayout::decode($request->request->getString('layout_document'));
                $this->pages->save($email, $store->storeId, $input);
                if ($action === 'delete') return new JsonResponse(['deleted' => true, 'slug' => $documentSlug]);
                $page = $this->pages->edit($email, $store->storeId, $documentSlug);
            }
            return $page === null ? $this->error('Страница не найдена.', 404) : new JsonResponse($this->pageView($page, $store));
        });
    }

    #[Route('/{documentSlug}/canvas', name: 'owner_page_editor_canvas', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['POST'])]
    public function canvas(Request $request, string $documentSlug): Response
    {
        return $this->forOwner($request, function (string $email, StoreSettingsView $settings) use ($request, $documentSlug): Response {
            if (!$this->validToken($request)) return $this->error('Обновите страницу перед продолжением.', 403);
            if ($this->pages->edit($email, $settings->storeId, $documentSlug) === null) return $this->error('Страница не найдена.', 404);
            $input = ['slug' => $documentSlug, 'title' => $request->request->getString('title'), 'body' => $request->request->getString('body')];
            $input['layout'] = $request->request->has('layout_document') ? \App\Tenant\Application\Service\MerchantPageLayout::decode($request->request->getString('layout_document')) : ($this->pages->edit($email, $settings->storeId, $documentSlug)['draft_layout'] ?? \App\Tenant\Application\Service\MerchantPageLayout::EMPTY);
            $draft = $this->pages->draft($email, $settings->storeId, $input);
            $theme = $settings->themeSettings['appearance_draft'] ?? $settings->themeSettings;
            $store = new StorefrontStoreView($settings->storeId, $settings->tenantId, $settings->name, $settings->slug, $settings->previewDomain(), $theme, $settings->defaultCurrency, $settings->contactEmail, $settings->contactPhone, $settings->contactCity, $settings->contactAddress);
            $response = new Response($this->twig->render('tenant/merchant_page_canvas.html.twig', [
                'store' => $store, 'page' => ['title' => $draft->title, 'body' => $draft->body, 'layout' => MerchantPageLayout::withContentSection($draft->layout ?? MerchantPageLayout::EMPTY)],
                'layoutProductBlocks' => $this->products->forStore(new StorefrontStoreView($settings->storeId, $settings->tenantId, $settings->name, $settings->slug, $settings->previewDomain(), $settings->themeSettings, $settings->defaultCurrency), $draft->layout),
                'canonicalPath' => MerchantPageDraft::publicPath($documentSlug, $settings->slug, false),
                'appearancePreview' => true, 'appearanceCanvas' => true,
            ]));
            $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' https: data:; font-src 'self'; frame-src 'self'; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'");
            return $response;
        });
    }

    private function pageView(array $page, StoreSettingsView $store, bool $body = true): array
    {
        $published = $page['published_title'] !== null;
        $systemDefault = !$published && isset(MerchantPageDraft::OPTIONAL[$page['slug']]);
        $changed = $published && ($page['draft_title'] !== $page['published_title'] || $page['draft_body'] !== $page['published_body'] || ($page['draft_layout'] ?? \App\Tenant\Application\Service\MerchantPageLayout::EMPTY) !== ($page['published_layout'] ?? \App\Tenant\Application\Service\MerchantPageLayout::EMPTY));
        $view = [
            'slug' => $page['slug'], 'title' => $page['draft_title'], 'revision' => $page['revision'],
            'published' => $published, 'changed' => $changed, 'systemDefault' => $systemDefault,
            'publicTitle' => $page['published_title'],
            'storePublished' => $store->publicationStatus === 'published',
            'status' => $published ? ($changed ? 'Есть черновик' : 'Опубликовано') : ($page['revision'] === '' ? ($systemDefault ? 'Шаблон платформы' : 'Не заполнено') : 'Черновик'),
            'publicPath' => 'https://'.($store->publicSubdomain ?: $store->slug).'.shopsbox.ru'.MerchantPageDraft::publicPath($page['slug'], $store->slug, true),
            'hostPath' => MerchantPageDraft::publicPath($page['slug'], $store->slug, true),
        ];
        if ($body) {
            $blocks = $store->themeSettings['product_blocks'] ?? [];
            if ($blocks === []) $blocks = [['id' => 'featured', 'title' => $store->themeSettings['featured_title'] ?? 'Популярное']];
            $view += ['body' => $page['draft_body'], 'layout' => MerchantPageLayout::withContentSection($page['draft_layout'] ?? MerchantPageLayout::EMPTY), 'hint' => MerchantPageDraft::hint($page['slug']), 'productBlocks' => array_map(static fn (array $block): array => ['id' => $block['id'], 'title' => $block['title']], $blocks)];
        }
        return $view;
    }

    private function forOwner(Request $request, callable $action): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        try {
            $response = !is_string($email) || $email === '' ? $this->error('Сессия завершена. Войдите снова.', 401) : $action($email, $this->stores->execute($email));
        } catch (StoreSettingsAccessDenied) { $response = $this->error('Страницы магазина недоступны.', 403); }
        catch (MerchantPageConflict $error) { $response = $this->error($error->getMessage(), 409); }
        catch (\InvalidArgumentException $error) { $response = $this->error($error->getMessage(), 422); }
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        return $response;
    }

    private function validToken(Request $request): bool { return $this->tokens->isTokenValid(new CsrfToken('merchant_pages', $request->request->getString('_token'))); }
    private function error(string $message, int $status): JsonResponse { return new JsonResponse(['error' => $message], $status); }
}
