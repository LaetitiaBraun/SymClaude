<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

/**
 * Piano du catalogue. Un produit retiré passe à `active = false` (jamais supprimé).
 */
#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product
{
    /**
     * UUIDv7 immuable par encapsulation (aucun setter). Pas de `readonly` : Doctrine
     * réécrit l'identifiant en initialisant un objet paresseux natif (ADR 0001, amendement).
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** Prix en centimes (jamais de float). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $priceInCents = 0;

    /**
     * Jamais réécrit par un UPDATE de l'ORM (`updatable: false`, ADR 0007) : après l'insertion, le stock
     * ne change que par des requêtes atomiques (paiement, remboursement, StockAdjuster).
     */
    #[ORM\Column(updatable: false, options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $stock = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** Nom du fichier dans public/uploads/products/, renseigné par Vich. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    // maxPixels borne la mémoire de décodage GD (Liip) ; le minimum correspond au filtre `product_card` (ADR 0007).
    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '4M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        minWidth: 400,
        minHeight: 300,
        maxWidth: 4000,
        maxHeight: 4000,
        maxPixels: 16_000_000,
        detectCorrupted: true,
    )]
    private ?File $imageFile = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Category $category = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = new UuidV7();
        $this->createdAt = Clock::get()->now();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    /**
     * Valeur initiale seulement (création, fabriques, fixtures) : sans effet en base après l'insertion,
     * la colonne étant `updatable: false`. Pour ajuster un stock existant, utiliser StockAdjuster.
     */
    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Vich ne traite l'upload que si Doctrine détecte une modification : on touche `updatedAt`.
     */
    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = Clock::get()->now();
        }

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }
}
