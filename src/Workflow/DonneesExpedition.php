<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Enum\Transporteur;

/**
 * Données d'expédition transmises à Order::setMarking() par le contexte `OrderContext::EXPEDITION`.
 */
final readonly class DonneesExpedition
{
    public function __construct(
        public Transporteur $transporteur,
        public string $numeroDeSuivi,
    ) {
    }
}
