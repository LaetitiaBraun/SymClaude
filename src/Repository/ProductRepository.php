<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs, triés par nom puis par id (ordre total, donc pagination stable).
     *
     * @return Paginator<Product>
     */
    public function findActivePaginated(int $page, int $perPage): Paginator
    {
        $query = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.category', 'c')
            ->andWhere('p.active = true')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        return new Paginator($query);
    }

    /**
     * Un produit actif par identifiant (null si inconnu ou inactif).
     */
    public function findActiveById(string $id): ?Product
    {
        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.category', 'c')
            ->andWhere('p.id = :id')
            ->andWhere('p.active = true')
            ->setParameter('id', $id, UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Produits actifs parmi les identifiants donnés, en une seule requête (identifiants mal formés ignorés).
     *
     * @param list<string> $ids identifiants au format RFC 4122
     *
     * @return list<Product>
     */
    public function findActiveByIds(array $ids): array
    {
        $binaries = [];
        foreach ($ids as $id) {
            if (Uuid::isValid($id)) {
                $binaries[] = Uuid::fromString($id)->toBinary();
            }
        }
        if ([] === $binaries) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.category', 'c')
            ->andWhere('p.id IN (:ids)')
            ->andWhere('p.active = true')
            ->setParameter('ids', $binaries, ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();
    }
}
