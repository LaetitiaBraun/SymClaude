<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Quota d'exemplaires payés par compte et par période glissante de la démonstration dépassé (ADR 0009 § 8).
 * Levée à la validation (contrôle préalable) et au paiement (dans la transaction de `pay`, qu'elle annule).
 * `$affichable` (clé `demo.quota_depasse`) est traduit par l'appelant ; `getMessage()` garde une phrase technique en français.
 */
final class QuotaDemoDepasseException extends \DomainException
{
    public readonly TranslatableMessage $affichable;

    public function __construct(public readonly int $quota)
    {
        $this->affichable = new TranslatableMessage('demo.quota_depasse', ['quota' => $quota]);
        parent::__construct(\sprintf('Site de démonstration : %d exemplaire(s) au plus par période de 24 heures.', $quota));
    }
}
