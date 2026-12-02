<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'store_shipping_connections')]
class StoreShippingConnection
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Store::class)]
    #[ORM\JoinColumn(name: 'store_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Store $store;

    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $provider;

    #[ORM\Id]
    #[ORM\Column(length: 8)]
    private string $mode;

    #[ORM\Column(type: 'guid')]
    private string $revision;

    #[ORM\Column(type: 'text')]
    private string $encryptedToken;

    #[ORM\Column(type: 'json')]
    private array $providers;

    #[ORM\Column(length: 24)]
    private string $status;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $checkedAt;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $errorCode;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $lastRequestedAt;
}
