<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ManageMerchantPagesUseCase;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Domain\MerchantPageDraft;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class OwnerMerchantPagesController
{
    public function __construct(private ShowStoreSettingsUseCase $stores, private ManageMerchantPagesUseCase $pages, private CsrfTokenManagerInterface $tokens, private Environment $twig)
    {
    }

    #[Route('/owner/store/pages', name: 'owner_merchant_pages', methods: ['GET', 'POST'])]
    public function listing(Request $request): Response
    {
        $email = $this->email($request);
        if ($email === null) return $this->protect(new RedirectResponse('/auth/login'));
        try {
            $store = $this->stores->execute($email);
            $view = $this->pages->listing($email, $store->storeId);
            $error = null;
            $new = ['slug' => '', 'title' => ''];
            if ($request->isMethod('POST')) {
                $this->requireToken($request);
                $new = ['slug' => strtolower(trim($request->request->getString('slug'))), 'title' => trim($request->request->getString('title'))];
                try {
                    $this->pages->save($email, $store->storeId, $new + ['body' => '', 'revision' => '', 'action' => 'save']);
                    return $this->protect(new RedirectResponse('/owner/store/pages/' . rawurlencode($new['slug']), 303));
                } catch (InvalidArgumentException $exception) { $error = $exception->getMessage(); }
            }
            return $this->protect(new Response($this->twig->render('tenant/merchant_pages.html.twig', ['settings' => $store, 'view' => $view, 'error' => $error, 'newPage' => $new]), $error === null ? 200 : 422));
        } catch (StoreSettingsAccessDenied) { throw new AccessDeniedHttpException('Страницы магазина недоступны.'); }
    }

    #[Route('/owner/store/pages/{documentSlug}', name: 'owner_merchant_page_edit', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $documentSlug): Response
    {
        $email = $this->email($request);
        if ($email === null) return $this->protect(new RedirectResponse('/auth/login'));
        try {
            $store = $this->stores->execute($email);
            $page = $this->pages->edit($email, $store->storeId, $documentSlug);
            if ($page === null) throw new NotFoundHttpException('Страница не найдена.');
            $error = null;
            if ($request->isMethod('POST')) {
                $this->requireToken($request);
                $action = $request->request->getString('action', 'save');
                $title = $request->request->getString('title', $page['draft_title']);
                $body = $request->request->getString('body', $page['draft_body']);
                try {
                    $this->pages->save($email, $store->storeId, ['slug' => $documentSlug, 'title' => $title, 'body' => $body, 'revision' => $request->request->getString('revision'), 'action' => $action]);
                    $request->getSession()->getFlashBag()->add('merchant_page_success', match ($action) {
                        'publish' => 'Страница опубликована. Если магазин еще не опубликован, она появится после публикации магазина.',
                        'unpublish' => 'Страница снята с публикации.', 'delete' => 'Страница удалена.', default => 'Черновик сохранен. Публичная версия не изменена.',
                    });
                    return $this->protect(new RedirectResponse($action === 'delete' ? '/owner/store/pages' : '/owner/store/pages/' . rawurlencode($documentSlug), 303));
                } catch (InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                    $page['draft_title'] = $title;
                    $page['draft_body'] = $body;
                }
            }
            return $this->protect(new Response($this->twig->render('tenant/merchant_page_edit.html.twig', ['settings' => $store, 'page' => $page, 'hint' => MerchantPageDraft::hint($documentSlug), 'publicPath' => MerchantPageDraft::publicPath($documentSlug, $store->slug, false), 'hostPath' => MerchantPageDraft::publicPath($documentSlug, $store->slug, true), 'error' => $error]), $error === null ? 200 : 422));
        } catch (StoreSettingsAccessDenied) { throw new AccessDeniedHttpException('Страницы магазина недоступны.'); }
    }

    #[Route('/owner/store/pages/{documentSlug}/preview', name: 'owner_merchant_page_preview', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET'])]
    public function preview(Request $request, string $documentSlug): Response
    {
        $email = $this->email($request);
        if ($email === null) return $this->protect(new RedirectResponse('/auth/login'));
        try {
            $store = $this->stores->execute($email);
            $page = $this->pages->edit($email, $store->storeId, $documentSlug);
            if ($page === null || $page['revision'] === '') throw new NotFoundHttpException('Сначала сохраните черновик страницы.');
            return $this->protect(new Response($this->twig->render('tenant/merchant_page_preview.html.twig', ['settings' => $store, 'page' => $page])));
        } catch (StoreSettingsAccessDenied) { throw new AccessDeniedHttpException('Страницы магазина недоступны.'); }
    }

    private function email(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        return is_string($email) && $email !== '' ? $email : null;
    }

    private function requireToken(Request $request): void
    {
        if (!$this->tokens->isTokenValid(new CsrfToken('merchant_pages', $request->request->getString('_token')))) throw new AccessDeniedHttpException('Недействительный защитный токен.');
    }

    private function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
