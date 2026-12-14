<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Payment\Passerelle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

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

    /**
     * Identifiants des commandes en attente de paiement créées avant une date (expiration, ADR 0012 § 4).
     *
     * @return list<string> identifiants au format RFC 4122
     */
    public function findIdsEnAttenteDePaiementCreeesAvant(\DateTimeImmutable $limite): array
    {
        return $this->idsRfc4122($this->createQueryBuilder('o')
            ->select('o.id')
            ->andWhere('o.status = :statut')
            ->andWhere('o.createdAt < :limite')
            ->setParameter('statut', OrderStatus::PendingPayment)
            ->setParameter('limite', $limite)
            ->orderBy('o.id', 'ASC')
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * Identifiants des commandes payées avant une date (expédition de démo) ; les commandes sans date de
     * paiement (démo posée sans effets) sont jugées sur leur dernière mise à jour.
     *
     * @return list<string> identifiants au format RFC 4122
     */
    public function findIdsPayeesAvant(\DateTimeImmutable $limite): array
    {
        return $this->idsRfc4122($this->createQueryBuilder('o')
            ->select('o.id')
            ->andWhere('o.status = :statut')
            ->andWhere('COALESCE(o.paidAt, o.updatedAt) < :limite')
            ->setParameter('statut', OrderStatus::Paid)
            ->setParameter('limite', $limite)
            ->orderBy('o.id', 'ASC')
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * @param list<array{id: Uuid}> $lignes
     *
     * @return list<string>
     */
    private function idsRfc4122(array $lignes): array
    {
        return array_map(static fn (array $ligne): string => $ligne['id']->toRfc4122(), $lignes);
    }

    /**
     * Au moins une commande a-t-elle été payée par cette passerelle ? (une seule ligne lue).
     */
    public function existeAvecPasserelle(Passerelle $passerelle): bool
    {
        return null !== $this->createQueryBuilder('o')
            ->select('o.id')
            ->andWhere('o.paymentGateway = :passerelle')
            ->setParameter('passerelle', $passerelle)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
