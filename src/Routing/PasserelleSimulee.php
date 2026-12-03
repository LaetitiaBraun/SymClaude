<?php

declare(strict_types=1);

namespace App\Routing;

use Symfony\Bundle\FrameworkBundle\Routing\Attribute\AsRoutingConditionService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Condition de routage : les routes du paiement simulé n'existent que si `PAYMENT_GATEWAY=fake`.
 *
 * Symfony interdit `env()` dans une condition de route ; la valeur est donc lue ici, à chaque
 * requête, et la condition s'écrit `service('passerelle_simulee').estActive()`.
 */
#[AsRoutingConditionService(alias: 'passerelle_simulee')]
final class PasserelleSimulee
{
    public const VALEUR = 'fake';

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
