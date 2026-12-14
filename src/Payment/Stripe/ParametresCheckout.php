<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Entity\Order;
use App\Enum\Langue;
use App\Exception\PaiementIndisponibleException;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Construit les paramètres de la session Checkout d'une commande (ADR 0013 § 1).
 *
 * Les lignes viennent du seul snapshot `OrderItem` (nom dans la langue de la commande, prix unitaire en centimes).
 * Aucune donnée de la cliente n'est transmise : l'UUID de la commande est la seule métadonnée, l'email n'est pas
 * envoyé (Stripe le demande lui-même). Les adresses de retour sont construites sur `DEFAULT_URI`, jamais sur l'hôte
 * de la requête.
 */
final class ParametresCheckout
{
    /** Plafond de Stripe pour un paiement en euros : 999 999,99 € (ADR 0013 § 1). */
    public const PLAFOND_EN_CENTIMES = 99_999_999;

    /** Durée de validité de la session : 1 heure (minimum de Stripe : 30 minutes). */
    public const VALIDITE_EN_SECONDES = 3600;

    /** Longueur maximale du nom d'une ligne acceptée par Stripe. */
    private const LONGUEUR_MAX_NOM = 250;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'DEFAULT_URI')]
        private readonly string $uriDeBase,
    ) {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PaiementIndisponibleException montant supérieur au plafond de Stripe
     * @throws \LogicException               commande sans ligne ou somme des lignes différente du total
     */
    public function construire(Order $order): array
    {
        if ($order->getTotalInCents() > self::PLAFOND_EN_CENTIMES) {
            throw new PaiementIndisponibleException();
        }

        $lignes = [];
        $somme = 0;
        foreach ($order->getItems() as $item) {
            $lignes[] = [
                'quantity' => $item->getQuantity(),
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $item->getUnitPriceInCents(),
                    'product_data' => ['name' => mb_substr($item->getProductName(), 0, self::LONGUEUR_MAX_NOM)],
                ],
            ];
            $somme += $item->getUnitPriceInCents() * $item->getQuantity();
        }

        if ([] === $lignes || $somme !== $order->getTotalInCents()) {
            throw new \LogicException('La somme des lignes de la commande ne correspond pas à son total.');
        }

        $uuid = $order->getId()->toRfc4122();

        return [
            'mode' => 'payment',
            'locale' => self::localeStripe($order->getLocale()),
            'client_reference_id' => $uuid,
            'metadata' => ['commande' => $uuid],
            'expires_at' => $this->clock->now()->getTimestamp() + self::VALIDITE_EN_SECONDES,
            'line_items' => $lignes,
            'payment_intent_data' => [
                'capture_method' => 'manual',
                'metadata' => ['commande' => $uuid],
            ],
            'success_url' => $this->adresse('app_commande_paiement_termine', $order).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->adresse('app_commande_paiement_interrompu', $order),
        ];
    }

    /** Locale de la page hébergée : fr, en-GB (anglais britannique du site) ou ja. */
    public static function localeStripe(Langue $langue): string
    {
        return match ($langue) {
            Langue::Francais => 'fr',
            Langue::Anglais => 'en-GB',
            Langue::Japonais => 'ja',
        };
    }

    private function adresse(string $route, Order $order): string
    {
        $chemin = $this->urlGenerator->generate(
            $route,
            ['id' => $order->getId()->toRfc4122(), '_locale' => $order->getLocale()->value],
            UrlGeneratorInterface::ABSOLUTE_PATH,
        );

        return rtrim($this->uriDeBase, '/').$chemin;
    }
}
