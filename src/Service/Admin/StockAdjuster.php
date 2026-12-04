<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Product;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Ajustement du stock par variation signée, en une seule requête atomique (ADR 0007, § 3) :
 * commutatif avec le décrément du paiement et la remise en stock du remboursement.
 */
class StockAdjuster
{
    public const STOCK_MAXIMUM = 2_147_483_647;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param string $administrateur UUID (RFC 4122) de l'administrateur, pour le journal : jamais son email
     *
     * @return int|null nouveau stock, ou null si l'ajustement est refusé (stock négatif ou hors bornes) ou le produit inexistant
     */
    public function ajuster(Product $product, int $delta, string $administrateur = ''): ?int
    {
        $id = $product->getId();

        // Calcul dans la base : bornes testées sur la valeur courante, sans float ni débordement PHP.
        $modifiees = $this->connection->executeStatement(
            'UPDATE product SET stock = stock + :delta WHERE id = :id AND stock + :delta >= 0 AND stock + :delta <= :maximum',
            ['delta' => $delta, 'id' => $id, 'maximum' => self::STOCK_MAXIMUM],
            ['delta' => ParameterType::INTEGER, 'id' => UuidType::NAME, 'maximum' => ParameterType::INTEGER],
        );

        if (1 !== $modifiees) {
            $this->logger->warning('Ajustement du stock refusé : produit {produit}, variation {delta}.', [
                'produit' => $id->toRfc4122(),
                'delta' => $delta,
                'administrateur' => $administrateur,
            ]);

            return null;
        }

        $stock = $this->connection->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $id], ['id' => UuidType::NAME]);
        if (false === $stock) {
            return null;
        }

        $this->logger->info('Stock ajusté : produit {produit}, variation {delta}, nouveau stock {stock}.', [
            'produit' => $id->toRfc4122(),
            'delta' => $delta,
            'stock' => (int) $stock,
            'administrateur' => $administrateur,
        ]);

        return (int) $stock;
    }
}
