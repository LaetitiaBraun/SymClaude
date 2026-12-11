<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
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
     * Produits actifs (d'une catégorie si elle est donnée), triés par nom puis par id (ordre total, donc pagination stable).
     *
     * @return Paginator<Product>
     */
    public function findActivePaginated(int $page, int $perPage, ?Category $categorie = null): Paginator
    {
        $query = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.category', 'c')
            ->andWhere('p.active = true')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $categorie) {
            // Identifiant passé avec son type : une entité en paramètre serait liée comme chaîne RFC 4122 sur la colonne BINARY(16) (aucun résultat).
            $query->andWhere('p.category = :categorie')->setParameter('categorie', $categorie->getId(), UuidType::NAME);
        }

        $query = $query->getQuery();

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

    /**
     * Pianos actifs en rupture de stock.
     */
    public function countActiveOutOfStock(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.active = true')
            ->andWhere('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Nombre de pianos (actifs ou non) par catégorie.
     *
     * @return array<string, int> clé : identifiant RFC 4122 de la catégorie
     */
    public function countByCategory(): array
    {
        $lignes = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.category) AS categorie, COUNT(p.id) AS nombre')
            ->groupBy('p.category')
            ->getQuery()
            ->getArrayResult();

        $comptes = [];
        foreach ($lignes as $ligne) {
            $id = $ligne['categorie'];
            $cle = $id instanceof Uuid ? $id->toRfc4122() : (16 === \strlen((string) $id) ? Uuid::fromBinary((string) $id)->toRfc4122() : Uuid::fromString((string) $id)->toRfc4122());
            $comptes[$cle] = (int) $ligne['nombre'];
        }

        return $comptes;
    }
}
