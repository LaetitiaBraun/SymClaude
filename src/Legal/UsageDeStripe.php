<?php

declare(strict_types=1);

namespace App\Legal;

use App\Payment\Passerelle;
use App\Repository\OrderRepository;
use App\Routing\PasserelleStripe;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Dit si les pages légales doivent parler de Stripe : la passerelle est active, ou au moins une commande a été
 * payée par Stripe (ses identifiants restent alors conservés, même si Stripe n'est plus actif).
 * La requête n'est faite que sur les pages légales, et son résultat est gardé quelques minutes.
 */
final class UsageDeStripe
{
    private const CLE_CACHE = 'legal.commande_stripe_existe';
    private const DUREE_CACHE = 300;

    private ?bool $dejaCalcule = null;

    public function __construct(
        private readonly PasserelleStripe $passerelle,
        private readonly OrderRepository $commandes,
        private readonly CacheInterface $cache,
    ) {
    }

    public function estConcerne(): bool
    {
        if ($this->passerelle->estActive()) {
            return true;
        }

        return $this->dejaCalcule ??= $this->cache->get(self::CLE_CACHE, function (ItemInterface $item): bool {
            $item->expiresAfter(self::DUREE_CACHE);

            return $this->commandes->existeAvecPasserelle(Passerelle::Stripe);
        });
    }
}
