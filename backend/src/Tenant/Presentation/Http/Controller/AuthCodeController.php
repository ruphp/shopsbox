<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Tenant\Application\Exception\InvalidAuthCodeInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\UseCase\RequestAuthCodeUseCase;
use App\Tenant\Application\UseCase\VerifyAuthCodeUseCase;
use App\Tenant\Application\UseCase\ConfirmUserPhoneUseCase;
use App\Tenant\Presentation\Http\Form\RequestAuthCodeForm;
use App\Tenant\Presentation\Http\Form\VerifyAuthCodeForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;
use Twig\Environment;

#[Route('/auth/code')]
final readonly class AuthCodeController
{
    public function __construct(
        private Environment $twig,
        private RequestAuthCodeUseCase $requestAuthCode,
        private VerifyAuthCodeUseCase $verifyAuthCode,
        private RequestAuthCodeForm $requestAuthCodeForm,
        private VerifyAuthCodeForm $verifyAuthCodeForm,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private ConfirmUserPhoneUseCase $confirmUserPhone,
        private ShowStoreSettingsUseCase $storeSettings,
    ) {
    }

    #[Route('', name: 'auth_code_form', methods: ['GET'])]
    public function form(Request $request): Response
    {
        if (!$request->query->getBoolean('phone_required')) {
            return new RedirectResponse('/auth/login');
        }

        return $this->codePage($request, [
            'phoneRequired' => $request->query->getBoolean('phone_required'),
            'channel' => $request->query->getBoolean('phone_required') ? 'phone' : 'email',
        ]);
    }

    #[Route('/request', name: 'auth_code_request', methods: ['POST'])]
    public function requestCode(Request $request): Response
    {
        $phoneRequired = $request->request->getBoolean('phone_required');
        if (!$phoneRequired) {
            return new RedirectResponse('/auth/login');
        }
        $this->requireValidToken($request, 'registration_phone_request');

        $input = $this->requestAuthCodeForm->fromRequest($request);
        try {
            $result = $this->requestAuthCode->execute($input);
        } catch (InvalidAuthCodeInput $exception) {
            return $this->codePage($request, [
                'error' => $exception->getMessage(),
                'email' => $input->email,
                'phone' => $input->phone,
                'channel' => $input->channel,
                'phoneRequired' => $phoneRequired,
                'requested' => $exception->activeCodeExpiresAt !== null,
                'expiresAt' => $exception->activeCodeExpiresAt,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable) {
            return $this->codePage($request, [
                'error' => $phoneRequired
                    ? 'Не удалось передать SMS на отправку. Попробуйте немного позже.'
                    : 'Не удалось отправить код. Попробуйте немного позже.',
                'email' => $input->email,
                'phone' => $input->phone,
                'channel' => $input->channel,
                'phoneRequired' => $phoneRequired,
            ], Response::HTTP_BAD_GATEWAY);
        }

        return $this->codePage($request, [
            'email' => $result->email,
            'phone' => $result->phone,
            'channel' => $result->channel,
            'recipient' => $result->recipient,
            'requested' => true,
            'expiresAt' => $result->expiresAt,
            'phoneRequired' => $phoneRequired,
        ]);
    }

    #[Route('/verify', name: 'auth_code_verify', methods: ['POST'])]
    public function verifyCode(Request $request): Response
    {
        $phoneRequired = $request->request->getBoolean('phone_required');
        if (!$phoneRequired) {
            return new RedirectResponse('/auth/login');
        }
        $this->requireValidToken($request, 'registration_phone_verify');

        try {
            $result = $this->verifyAuthCode->execute($this->verifyAuthCodeForm->fromRequest($request));
        } catch (InvalidAuthCodeInput $exception) {
            return $this->codePage($request, [
                'error' => $exception->getMessage(),
                'email' => (string) $request->request->get('email', ''),
                'phone' => (string) $request->request->get('phone', ''),
                'channel' => $phoneRequired ? 'phone' : 'email',
                'requested' => true,
                'phoneRequired' => $phoneRequired,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($result->phone !== '') {
            $request->getSession()->set('shopsbox_auth_phone', $result->phone);
            $request->getSession()->set('shopsbox_auth_phone_verified_at', time());

            $ownerEmail = $request->getSession()->get('shopsbox_auth_email');
            if (is_string($ownerEmail) && $ownerEmail !== '' && $this->confirmUserPhone->execute(
                $ownerEmail,
                $result->phone,
                $request->getClientIp(),
                $request->headers->get('User-Agent'),
            )) {
                return new RedirectResponse('/owner');
            }
        }
        $request->getSession()->set('shopsbox_auth_channel', $result->channel);

        return new RedirectResponse('/owner/registration');
    }

    private function codePage(Request $request, array $data, int $status = 200): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (($data['phoneRequired'] ?? false) && is_string($email) && $email !== '') {
            try { $data['settings'] = $this->storeSettings->execute($email); $data['ownerNavigationSection'] = 'owner_store_publication'; }
            catch (StoreSettingsAccessDenied) {}
        }
        return new Response($this->twig->render('tenant/auth_code.html.twig', $data), $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    private function requireValidToken(Request $request, string $id): void
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($id, (string) $request->request->get('_token')))) {
            throw new AccessDeniedHttpException('Недействительный защитный токен. Обновите страницу.');
        }
    }
}
