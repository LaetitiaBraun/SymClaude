<?php

declare(strict_types=1);

namespace App\Service;

use App\Cart\CartLine;
use App\Entity\Product;
use App\Exception\PanierException;
use App\Repository\ProductRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Panier du visiteur, stocké en session sous la forme [uuid RFC 4122 => quantité].
 *
 * La lecture ne démarre jamais de session pour un visiteur qui n'en a pas : pas de cookie inutile.
 * À chaque lecture, les produits inconnus ou inactifs sont retirés et les quantités ramenées au stock
 * et au plafond par ligne (limite de la démo : paramètre `app.panier.quantite_max_par_ligne`, ADR 0009 § 8).
 */
class CartService
{
    private const SESSION_KEY = 'panier';

    /** Plafond par défaut d'exemplaires d'un même piano dans une ligne (démo : le paiement simulé décrémente le vrai stock). */
    public const QUANTITE_MAX_PAR_LIGNE = 2;

    /** @var array<string, CartLine>|null */
    private ?array $lines = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
        #[Autowire('%app.panier.quantite_max_par_ligne%')]
        private readonly int $quantiteMaxParLigne = self::QUANTITE_MAX_PAR_LIGNE,
    ) {
    }

    public function getQuantiteMaxParLigne(): int
    {
        return $this->quantiteMaxParLigne;
    }

    /**
     * Ajoute des exemplaires (plafonnés au stock et au plafond par ligne) et renvoie la quantité réellement ajoutée (0 si le plafond était déjà atteint).
     *
     * @throws PanierException produit inactif, en rupture de stock ou quantité invalide
     */
    public function add(Product $product, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw new PanierException(new TranslatableMessage('panier.erreur.quantite_minimale'), "La quantité doit être d'au moins 1.");
        }
        if (!$product->isActive() || $product->getStock() < 1) {
            throw new PanierException(new TranslatableMessage('panier.erreur.indisponible'), "Ce piano n'est pas disponible à l'achat.");
        }

        $id = $product->getId()->toRfc4122();
        $cart = $this->rawCart();
        $current = $cart[$id] ?? 0;
        $target = min($current + $quantity, $product->getStock(), $this->quantiteMaxParLigne);

        if ($target > $current) {
            $cart[$id] = $target;
            $this->save($cart);
        }

        return $target - $current;
    }

    /**
     * Fixe la quantité d'une ligne existante (0 ou moins : retrait), plafonnée au stock. Ligne inconnue : ignorée.
     */
    public function setQuantity(string $id, int $quantity): void
    {
        $id = $this->normalizeId($id);
        if (null === $id) {
            return;
        }

        if ($quantity < 1) {
            $this->remove($id);

            return;
        }

        $line = $this->getLines()[$id] ?? null;
        if (null === $line) {
            return;
        }

        $cart = $this->rawCart();
        $cart[$id] = min($quantity, $line->product->getStock(), $this->quantiteMaxParLigne);
        $this->save($cart);
    }

    public function remove(string $id): void
    {
        $id = $this->normalizeId($id);
        if (null === $id) {
            return;
        }

        $cart = $this->rawCart();
        unset($cart[$id]);
        $this->save($cart);
    }

    public function clear(): void
    {
        $this->save([]);
    }

    /**
     * @return array<string, CartLine> indexées par uuid (ordre d'ajout conservé)
     */
    public function getLines(): array
    {
        if (null !== $this->lines) {
            return $this->lines;
        }

        $cart = $this->rawCart();
        if ([] === $cart) {
            return $this->lines = [];
        }

        $found = [];
        foreach ($this->products->findActiveByIds(array_keys($cart)) as $product) {
            $found[$product->getId()->toRfc4122()] = $product;
        }

        $lines = [];
        $clean = [];
        foreach ($cart as $id => $quantity) {
            $product = $found[$id] ?? null;
            if (null === $product || $product->getStock() < 1) {
                continue;
            }
            $quantity = min($quantity, $product->getStock(), $this->quantiteMaxParLigne);
            $lines[$id] = new CartLine($product, $quantity);
            $clean[$id] = $quantity;
        }

        // Nettoyage de la session si un produit a été retiré ou une quantité ramenée au stock.
        // Les entrées mal formées (déjà filtrées par rawCart()) ne sont réécrites qu'à la prochaine modification :
        // la session étant côté serveur, elles ne peuvent provenir que d'un ancien format, et sont ignorées à la lecture.
        if ($clean !== $cart) {
            $this->save($clean);
        }

        return $this->lines = $lines;
    }

    public function getTotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->lineTotalInCents, $this->getLines()));
    }

    /**
     * Empreinte SHA-256 du contenu exact du panier (uuid:quantité:prix, triés par uuid).
     * Sert à vérifier que la cliente valide ce qu'elle a vu.
     */
    public function getEmpreinte(): string
    {
        $lines = $this->getLines();
        ksort($lines);

        $parts = [];
        foreach ($lines as $id => $line) {
            $parts[] = \sprintf('%s:%d:%d', $id, $line->quantity, $line->product->getPriceInCents());
        }

        return hash('sha256', implode('|', $parts));
    }

    public function getItemCount(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->getLines()));
    }

    /**
     * Contenu brut de la session, débarrassé des identifiants mal formés et des quantités invalides.
     *
     * @return array<string, int>
     */
    private function rawCart(): array
    {
        $session = $this->readableSession();
        if (null === $session) {
            return [];
        }

        $stored = $session->get(self::SESSION_KEY, []);
        if (!\is_array($stored)) {
            return [];
        }

        $cart = [];
        foreach ($stored as $id => $quantity) {
            $id = $this->normalizeId((string) $id);
            if (null !== $id && \is_int($quantity) && $quantity >= 1) {
                $cart[$id] = $quantity;
            }
        }

        return $cart;
    }

    /**
     * @param array<string, int> $cart
     */
    private function save(array $cart): void
    {
        $this->lines = null;

        // Panier vide et aucune session ouverte : rien à écrire (pas de cookie pour rien).
        if ([] === $cart && null === $this->readableSession()) {
            return;
        }

        $session = $this->requestStack->getSession();
        if ([] === $cart) {
            $session->remove(self::SESSION_KEY);

            return;
        }

        $session->set(self::SESSION_KEY, $cart);
    }

    /**
     * Session existante uniquement : null si le visiteur n'en a pas (on ne la démarre pas en lecture).
     */
    private function readableSession(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        return $session->isStarted() || $request->hasPreviousSession() ? $session : null;
    }

    private function normalizeId(string $id): ?string
    {
        return Uuid::isValid($id) ? Uuid::fromString($id)->toRfc4122() : null;
    }
}
