<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\UserRepository;
use Symfony\Component\Clock\Clock;

/**
 * Supprime les comptes dont l'email n'a jamais été confirmé après un délai (ADR 0009 § 8, données personnelles).
 * Ne touche jamais un compte ayant des commandes ni un administrateur (voir UserRepository).
 */
class PurgeComptesNonConfirmes
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * @param int  $jours      âge minimal du compte, en jours (au moins 1)
     * @param bool $simulation compte sans supprimer
     *
     * @return int nombre de comptes supprimés (ou qui le seraient en simulation)
     */
    public function purger(int $jours, bool $simulation = false): int
    {
        if ($jours < 1) {
            throw new \InvalidArgumentException('Le délai doit être d\'au moins 1 jour.');
        }

        $avant = Clock::get()->now()->modify(\sprintf('-%d days', $jours));

        return $simulation
            ? $this->users->countNonConfirmesPurgeables($avant)
            : $this->users->supprimerNonConfirmesPurgeables($avant);
    }
}
