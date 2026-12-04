<?php

declare(strict_types=1);

namespace App\DataFixtures;

/**
 * Garde des données de démo : elles contiennent des comptes aux mots de passe connus
 * (dont un administrateur) et ne doivent jamais exister hors développement et test.
 */
final class GardeEnvironnement
{
    private const ENVIRONNEMENTS_AUTORISES = ['dev', 'test'];

    /**
     * @throws \LogicException hors des environnements `dev` et `test`
     */
    public static function verifier(string $environnement): void
    {
        if (!\in_array($environnement, self::ENVIRONNEMENTS_AUTORISES, true)) {
            throw new \LogicException(sprintf(
                'Chargement des données de démo refusé dans l\'environnement « %s » : il est réservé à « dev » et « test » (comptes de démonstration aux mots de passe connus).',
                $environnement,
            ));
        }
    }
}
