<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Langue;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\Transporteur;
use App\Payment\PaiementAutorise;
use App\Payment\Passerelle;
use App\Payment\Remboursement;
use App\Repository\OrderRepository;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\ReadableCollection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

/**
 * Commande. Le statut ne change que par le workflow `order_process` (marking store).
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\Index(name: 'IDX_CUSTOMER_ORDER_STATUS', columns: ['status'])]
#[ORM\UniqueConstraint(name: 'UNIQ_CUSTOMER_ORDER_TRACKING', columns: ['tracking_number'])]
#[ORM\UniqueConstraint(name: 'UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE', columns: ['payment_reference'])]
class Order
{
    /**
     * UUIDv7 immuable par encapsulation (aucun setter). Pas de `readonly` : Doctrine
     * réécrit l'identifiant en initialisant un objet paresseux natif (ADR 0001, amendement).
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private User $user;

    #[ORM\Column(length: 32, enumType: OrderStatus::class)]
    private OrderStatus $status;

    /** Somme des lignes en centimes, recalculée uniquement par addItem(). */
    #[ORM\Column]
    private int $totalInCents = 0;

    /**
     * @var Collection<int, OrderItem>
     */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $items;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /**
     * Date du paiement réel, posée une seule fois par le workflow (transition `pay`). Reste nul pour une commande
     * jamais payée et pour les données de démo (contexte `sans_effets`) : seul le quota de la démo la lit.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /**
     * Données posées une seule fois par le workflow (setMarking), jamais par un setter : expédition
     * (transition `ship`), remboursement (`refund`) et annulation (`cancel`), ADR 0012. Nulles pour les
     * commandes qui n'ont pas franchi l'étape (et pour celles antérieures à la migration).
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(length: 32, nullable: true, enumType: Transporteur::class)]
    private ?Transporteur $carrier = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $trackingNumber = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $refundReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 32, nullable: true, enumType: MotifAnnulation::class)]
    private ?MotifAnnulation $cancellationReason = null;

    /**
     * Passerelle qui a encaissé la commande et référence du paiement chez elle (`pi_…` pour Stripe), ADR 0013 § 6.
     * Nulles pour une commande non payée, de démo ou payée avant la migration (considérée comme simulée). Posées
     * une seule fois par le workflow (setMarking de `pay`, contexte `OrderContext::PAIEMENT`), jamais par un setter.
     */
    #[ORM\Column(length: 16, nullable: true, enumType: Passerelle::class)]
    private ?Passerelle $paymentGateway = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentReference = null;

    /**
     * Langue de la requête à la création : celle que la cliente a vue. Sert au snapshot des lignes et aux emails
     * envoyés hors requête (ADR 0010 § 5). Posée au constructeur, sans setter ; pas de `readonly` (ADR 0005).
     */
    #[ORM\Column(length: 2, enumType: Langue::class, options: ['default' => 'fr'])]
    private Langue $locale;

    public function __construct(User $user, Langue $locale = Langue::Francais)
    {
        $this->id = new UuidV7();
        $this->user = $user;
        $this->locale = $locale;
        $this->status = OrderStatus::Cart;
        $this->items = new ArrayCollection();
        $this->createdAt = Clock::get()->now();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getLocale(): Langue
    {
        return $this->locale;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Lecture du marking par le workflow `order_process`.
     */
    public function getMarking(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservée au marking store du workflow order_process.
     *
     * @param array<string, mixed> $context
     */
    public function setMarking(OrderStatus $marking, array $context = []): void
    {
        $this->status = $marking;
        $this->updatedAt = Clock::get()->now();

        if (OrderStatus::Paid === $marking && null === $this->paidAt && true !== ($context[OrderContext::SANS_EFFETS] ?? false)) {
            $this->paidAt = $this->updatedAt;
        }

        match ($marking) {
            OrderStatus::Paid => $this->poserPaiement($context),
            OrderStatus::Shipped => $this->poserExpedition($context),
            OrderStatus::Refunded => $this->poserRemboursement($context),
            OrderStatus::Cancelled => $this->poserAnnulation($context),
            default => null,
        };
    }

    /**
     * Passerelle et référence du paiement, posées une seule fois depuis le contexte (ADR 0013 § 6). Sans paiement dans
     * le contexte (fabriques de démo et de test, anciennes commandes), les colonnes restent nulles : paiement simulé.
     *
     * @param array<string, mixed> $context
     */
    private function poserPaiement(array $context): void
    {
        $paiement = $context[OrderContext::PAIEMENT] ?? null;
        if (null !== $this->paymentGateway || !$paiement instanceof PaiementAutorise) {
            return;
        }

        if ($paiement->montantEnCentimes !== $this->totalInCents || '' === $paiement->reference) {
            throw new \LogicException('Le paiement autorisé ne correspond pas à la commande (montant ou référence).');
        }

        $this->paymentGateway = $paiement->passerelle;
        $this->paymentReference = $paiement->reference;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function poserExpedition(array $context): void
    {
        if (null !== $this->shippedAt) {
            return;
        }

        $donnees = $context[OrderContext::EXPEDITION] ?? null;
        if (!$donnees instanceof DonneesExpedition) {
            throw new \LogicException('La transition « ship » exige les données d\'expédition dans le contexte du workflow.');
        }

        $this->shippedAt = $this->updatedAt;
        $this->carrier = $donnees->transporteur;
        $this->trackingNumber = $donnees->numeroDeSuivi;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function poserRemboursement(array $context): void
    {
        if (null !== $this->refundedAt) {
            return;
        }

        $remboursement = $context[OrderContext::REMBOURSEMENT] ?? null;
        if (!$remboursement instanceof Remboursement) {
            throw new \LogicException('La transition « refund » exige le remboursement dans le contexte du workflow.');
        }

        $this->refundedAt = $this->updatedAt;
        $this->refundReference = $remboursement->reference;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function poserAnnulation(array $context): void
    {
        if (null !== $this->cancelledAt) {
            return;
        }

        $motif = $context[OrderContext::MOTIF_ANNULATION] ?? null;
        if (!$motif instanceof MotifAnnulation) {
            throw new \LogicException('La transition « cancel » exige un motif d\'annulation dans le contexte du workflow.');
        }

        $this->cancelledAt = $this->updatedAt;
        $this->cancellationReason = $motif;
    }

    /**
     * Ajoute une ligne (snapshot du produit) et met à jour le total.
     *
     * @throws \LogicException si la commande n'est plus un panier ou si le produit est déjà présent
     */
    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException("Une ligne ne peut être ajoutée qu'à une commande à l'état « cart ».");
        }

        foreach ($this->items as $existing) {
            if ($existing->getProduct()?->getId()->equals($product->getId())) {
                throw new \LogicException('Ce produit est déjà présent dans la commande.');
            }
        }

        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);
        $this->totalInCents += $item->getLineTotalInCents();
        $this->updatedAt = Clock::get()->now();

        return $item;
    }

    /**
     * @return ReadableCollection<int, OrderItem>
     */
    public function getItems(): ReadableCollection
    {
        return $this->items;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function getCarrier(): ?Transporteur
    {
        return $this->carrier;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getRefundReference(): ?string
    {
        return $this->refundReference;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCancellationReason(): ?MotifAnnulation
    {
        return $this->cancellationReason;
    }

    public function getPaymentGateway(): ?Passerelle
    {
        return $this->paymentGateway;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
