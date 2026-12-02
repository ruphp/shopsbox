<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'customer_order_status_changes')]
#[ORM\Index(name: 'idx_order_status_changes_order', columns: ['order_id', 'created_at'])]
#[ORM\Index(name: 'idx_order_status_changes_actor', columns: ['actor_id'])]
class OrderStatusChange
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class, inversedBy: 'statusChanges')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $actor;

    #[ORM\Column(length: 120)]
    private string $actorName;

    #[ORM\Column(length: 32)]
    private string $fromStatus;

    #[ORM\Column(length: 32)]
    private string $toStatus;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(string $id, CustomerOrder $order, User $actor, string $fromStatus, string $toStatus, ?string $note)
    {
        $this->id = $id;
        $this->order = $order;
        $this->actor = $actor;
        $this->actorName = $actor->displayName();
        $this->fromStatus = $fromStatus;
        $this->toStatus = $toStatus;
        $this->note = $note;
        $this->createdAt = new DateTimeImmutable();
    }

    public function fromStatus(): string { return $this->fromStatus; }
    public function toStatus(): string { return $this->toStatus; }
    public function actorName(): string { return $this->actorName; }
    public function note(): ?string { return $this->note; }
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }
}
