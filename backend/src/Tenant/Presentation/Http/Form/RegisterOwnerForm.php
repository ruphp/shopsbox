<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Form;

use App\Tenant\Application\Dto\RegisterOwnerInput;
use Symfony\Component\HttpFoundation\Request;

final readonly class RegisterOwnerForm
{
    public function fromRequest(Request $request, string $verifiedPhone): RegisterOwnerInput
    {
        return new RegisterOwnerInput(
            (string) $request->request->get('owner_name', ''),
            (string) $request->request->get('email', ''),
            $verifiedPhone,
            (string) $request->request->get('store_name', ''),
            (string) $request->request->get('store_slug', ''),
            (string) $request->request->get('timezone', 'Asia/Yekaterinburg'),
            (string) $request->request->get('password', ''),
            (string) $request->request->get('password_confirmation', ''),
            $request->request->has('public_description') ? $request->request->getString('public_description') : null,
            $request->request->getString('contact_city'),
            $request->request->getString('contact_address'),
            $request->request->getString('seller_legal_name'),
            $request->request->getString('seller_inn'),
            $request->request->getString('delivery_text'),
            $request->request->getString('payment_text'),
            !$request->request->has('store_name') && !$request->request->has('store_slug'),
        );
    }
}
