<?php
declare(strict_types=1);
namespace App\Tenant\Presentation\Twig;
use Doctrine\DBAL\Connection;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class StoreBrandingExtension extends AbstractExtension
{
    public function __construct(private readonly Connection $db) {}
    public function getFunctions(): array { return [new TwigFunction('store_platform_branding',$this->required(...)),new TwigFunction('store_brand_icon',\App\FileStorage\Application\SystemMediaCatalog::brandIcon(...))]; }
    public function required(string $storeId): bool
    {
        $row=$this->db->fetchAssociative('SELECT plan,plan_expires_at FROM stores WHERE id=?',[$storeId]);
        if (!$row || !in_array($row['plan'],['start','business'],true)) return true;
        return $row['plan_expires_at'] !== null && new \DateTimeImmutable($row['plan_expires_at'],new \DateTimeZone('UTC')) <= new \DateTimeImmutable();
    }
}
