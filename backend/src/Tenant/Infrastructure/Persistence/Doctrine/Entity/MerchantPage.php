<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'store_merchant_pages')]
class MerchantPage
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Store::class)]
    #[ORM\JoinColumn(name: 'store_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Store $store;
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $slug;
    #[ORM\Column(type: 'guid')]
    private string $revision;
    #[ORM\Column(length: 180)]
    private string $draftTitle;
    #[ORM\Column(type: 'text')]
    private string $draftBody;
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $publishedTitle;
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $publishedBody;
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $publishedAt;
    #[ORM\Column]
    private DateTimeImmutable $updatedAt;
}
