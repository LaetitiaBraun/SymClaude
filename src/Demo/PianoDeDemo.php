<?php

declare(strict_types=1);

namespace App\Demo;

use Symfony\Component\Uid\Uuid;

/**
 * Un piano du catalogue de démo : données pures, prix en centimes (jamais de float).
 */
final readonly class PianoDeDemo
{
    public function __construct(
        public string $nom,
        public string $type,
        public int $longueurCm,
        public string $finition,
        public int $prixEnCentimes,
        public int $stock,
        public bool $actif,
        /** Rang dans le catalogue : sert à l'identifiant déterministe. */
        public int $rang,
    ) {
    }

    /** UUIDv7 déterministe : la même adresse `/piano/{uuid}` d'une installation à l'autre. */
    public function id(): Uuid
    {
        return IdentifiantDeDemo::uuidV7($this->nom, $this->rang);
    }

    public function description(): string
    {
        return \sprintf(
            '%s de %d cm, finition %s. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans.',
            $this->type,
            $this->longueurCm,
            $this->finition,
        );
    }
}
