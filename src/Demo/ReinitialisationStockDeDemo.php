<?php

declare(strict_types=1);

namespace App\Demo;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Remet le stock des seuls pianos de démo (identifiants déterministes) à la valeur du catalogue de démo.
 * Les pianos créés dans le back-office ne sont pas touchés. UPDATE paramétré : la colonne `stock` n'est
 * jamais réécrite par l'ORM (`updatable: false`, ADR 0007).
 */
class ReinitialisationStockDeDemo
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return int nombre de lignes réellement modifiées (un piano déjà à son stock initial n'est pas compté)
     */
    public function reinitialiser(): int
    {
        $modifiees = 0;
        foreach (CatalogueDeDemo::pianos() as $piano) {
            $modifiees += (int) $this->connection->executeStatement(
                'UPDATE product SET stock = :stock WHERE id = :id AND stock <> :stock',
                ['stock' => $piano->stock, 'id' => $piano->id()],
                ['stock' => ParameterType::INTEGER, 'id' => UuidType::NAME],
            );
        }

        return $modifiees;
    }
}
