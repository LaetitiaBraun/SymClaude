<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Quota d'exemplaires payés par compte et par période glissante de la démonstration dépassé (ADR 0009 § 8).
 * Levée à la validation (contrôle préalable) et au paiement (dans la transaction de `pay`, qu'elle annule).
 * Le message est affichable tel quel.
 */
final class QuotaDemoDepasseException extends \DomainException
{
    public function __construct(public readonly int $quota)
    {
        parent::__construct(\sprintf('Site de démonstration : %d exemplaire(s) au plus par période de 24 heures.', $quota));
    }
}
