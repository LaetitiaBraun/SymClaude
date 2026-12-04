<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes d'une utilisatrice, les plus récentes d'abord (UUIDv7 : l'id suit l'ordre chronologique).
     *
     * @return Paginator<Order>
     */
    public function findForUserPaginated(User $user, int $page, int $perPage): Paginator
    {
        $query = $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->orderBy('o.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        return new Paginator($query, false);
    }

    /**
     * @return list<Order>
     */
    public function findLatestForUser(User $user, int $limit = 5): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->orderBy('o.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Nombre de commandes par statut (les statuts absents valent 0).
     *
     * @return array<string, int> clé : valeur de OrderStatus
     */
    public function countByStatus(): array
    {
        $comptes = array_fill_keys(array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()), 0);

        $lignes = $this->createQueryBuilder('o')
            ->select('o.status AS statut, COUNT(o.id) AS nombre')
            ->groupBy('o.status')
            ->getQuery()
            ->getArrayResult();

        foreach ($lignes as $ligne) {
            $statut = $ligne['statut'] instanceof OrderStatus ? $ligne['statut']->value : (string) $ligne['statut'];
            $comptes[$statut] = (int) $ligne['nombre'];
        }

        return $comptes;
    }

    /**
     * Nombre de commandes d'un compte, tous statuts confondus (détail d'un compte en administration).
     */
    public function countForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.user = :user')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
