<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

/**
 * Ligne de commande : archive immuable (snapshot du produit au moment de l'achat).
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_item')]
#[ORM\UniqueConstraint(name: 'UNIQ_ORDER_ITEM_ORDER_PRODUCT', columns: ['order_id', 'product_id'])]
final class OrderItem
{
    /**
     * UUIDv7 immuable par encapsulation (aucun setter). Pas de `readonly` : Doctrine
     * réécrit l'identifiant en initialisant un objet paresseux natif (ADR 0001, amendement).
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private Order $order;

    /** Lien de navigation seulement : l'affichage de la ligne n'en dépend jamais. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private ?Product $product;

    #[ORM\Column(length: 255)]
    private readonly string $productName;

    #[ORM\Column(length: 255, nullable: true)]
    private readonly ?string $productImage;

    #[ORM\Column]
    private readonly int $unitPriceInCents;

    #[ORM\Column]
    private readonly int $quantity;

    /**
     * @internal Utiliser Order::addItem().
     */
    public function __construct(Order $order, Product $product, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être au moins égale à 1.');
        }
        if ($product->getPriceInCents() < 0) {
            throw new \InvalidArgumentException('Le prix unitaire ne peut pas être négatif.');
        }
        // Snapshot dans la langue de la commande (ce que la cliente a vu), repli sur le français.
        $name = $product->getLocalizedName($order->getLocale());
        if (null === $name) {
            throw new \InvalidArgumentException('Le produit doit avoir un nom.');
        }

        $this->id = new UuidV7();
        $this->order = $order;
        $this->product = $product;
        $this->productName = $name;
        $this->productImage = $product->getImageFilename();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->quantity = $quantity;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
