<?php
declare(strict_types=1);
namespace App\Storefront\Presentation\Http;
use App\Storefront\Application\Dto\CatalogCriteria;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
final class CatalogCriteriaInput
{
    public static function fromRequest(Request $request): CatalogCriteria
    {
        try {return CatalogCriteria::fromArray($request->query->all());}
        catch(\InvalidArgumentException $error){throw new BadRequestHttpException($error->getMessage(),$error);}
    }
}
