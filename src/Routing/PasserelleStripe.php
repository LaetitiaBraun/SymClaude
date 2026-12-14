<?php

declare(strict_types=1);

namespace App\Routing;

use Symfony\Bundle\FrameworkBundle\Routing\Attribute\AsRoutingConditionService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Condition de routage : la page de retour de Stripe n'existe que si `PAYMENT_GATEWAY=stripe` (ADR 0013 § 9).
 * Même mécanisme que {@see PasserelleSimulee} : `service('passerelle_stripe').estActive()`.
 */
#[AsRoutingConditionService(alias: 'passerelle_stripe')]
final class PasserelleStripe
{
    public const VALEUR = 'stripe';

    public function __construct(
        #[Autowire(env: 'PAYMENT_GATEWAY')]
        private readonly string $passerelle,
    ) {
    }

    public function estActive(): bool
    {
        return self::VALEUR === $this->passerelle;
    }
}
