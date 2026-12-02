<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'store_shipping_offers')]
#[ORM\Index(name: 'idx_shipping_offers_store_session', columns: ['store_id', 'session_hash', 'expires_at'])]
#[ORM\Index(name: 'idx_shipping_offers_expires', columns: ['expires_at'])]
class ShippingOffer
{
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Store::class)]
    #[ORM\JoinColumn(name: 'store_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Store $store;

    #[ORM\Column(length: 64)]
    private string $sessionHash;

    #[ORM\Column(length: 64)]
    private string $cartSignature;

    #[ORM\Column(type: 'guid')]
    private string $settingsRevision;

    #[ORM\Column(type: 'guid')]
    private string $connectionRevision;

    #[ORM\Column(type: 'json')]
    private array $snapshot;

    #[ORM\Column]
    private DateTimeImmutable $expiresAt;
}
