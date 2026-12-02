<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductImageRepository;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DoctrineProductImageRepository::class)]
#[ORM\Table(name: 'product_images')]
#[ORM\Index(name: 'idx_product_images_product', columns: ['product_id'])]
#[ORM\Index(name: 'idx_product_images_media_file', columns: ['media_file_id'])]
class ProductImage
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\ManyToOne(targetEntity: MediaFile::class)]
    #[ORM\JoinColumn(name: 'media_file_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private MediaFile $mediaFile;

    #[ORM\Column(name: 'storage_key', length: 500)]
    private string $key;

    #[ORM\Column(length: 700)]
    private string $publicUrl;

    #[ORM\Column(length: 120)]
    private string $mimeType;

    #[ORM\Column]
    private int $size;

    #[ORM\Column]
    private bool $primaryImage = false;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $id,
        Product $product,
        MediaFile $mediaFile,
    ) {
        $this->id = $id;
        $this->product = $product;
        $this->mediaFile = $mediaFile;
        $this->key = $mediaFile->key();
        $this->publicUrl = $mediaFile->publicUrl();
        $this->mimeType = $mediaFile->mimeType();
        $this->size = $mediaFile->size();
        $this->createdAt = new DateTimeImmutable();
    }

    public function id(): string
    {
        return $this->id;
    }

    public function product(): Product
    {
        return $this->product;
    }

    public function mediaFile(): MediaFile
    {
        return $this->mediaFile;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function publicUrl(): string
    {
        return $this->publicUrl;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function primaryImage(): bool
    {
        return $this->primaryImage;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function deletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function makePrimary(): void
    {
        $this->primaryImage = true;
    }

    public function makeSecondary(): void
    {
        $this->primaryImage = false;
    }

    public function changePosition(int $position): void
    {
        $this->position = $position;
    }

    public function delete(): void
    {
        $this->deletedAt = new DateTimeImmutable();
        $this->primaryImage = false;
    }
}
