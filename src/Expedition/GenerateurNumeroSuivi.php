<?php

declare(strict_types=1);

namespace App\Expedition;

/**
 * Produit les numéros de suivi des expéditions simulées (remplaçable en test).
 */
interface GenerateurNumeroSuivi
{
    /**
     * @return string numéro au format `PN-XXXX-XXXX-XXXX`
     */
    public function generer(): string;
}
