<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Form;

use App\Tenant\Application\Dto\UpdateStorePublicationInput;
use Symfony\Component\HttpFoundation\Request;

final readonly class UpdateStorePublicationForm
{
    public function fromRequest(Request $request, string $ownerEmail): UpdateStorePublicationInput
    {
        return new UpdateStorePublicationInput(
            $ownerEmail,
            (string) $request->request->get('owner_name', ''),
            (string) $request->request->get('publication_email', ''),
            (string) $request->request->get('publication_phone', ''),
            (string) $request->request->get('public_subdomain', ''),
            $request->request->getBoolean('terms'),
            $request->request->getBoolean('publish_demo_products'),
            $request->request->getString('store_name'),
            $request->request->getString('public_description'),
            $request->request->getBoolean('use_owner_contacts'),
        );
    }
}
