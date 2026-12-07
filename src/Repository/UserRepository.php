<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Remplace automatiquement le hash du mot de passe quand l'algorithme évolue.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Comptes « purgeables » : email jamais confirmé, créés avant `$avant`, sans aucune commande,
     * et qui ne sont pas administrateurs (ADR 0009 § 8). Même condition pour compter et supprimer.
     */
    public function countNonConfirmesPurgeables(\DateTimeImmutable $avant): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(u.id) FROM '.User::class.' u WHERE '.self::CONDITION_PURGE
        )->setParameter('avant', $avant)->setParameter('admin', '%ROLE_ADMIN%')->getSingleScalarResult();
    }

    /**
     * @return int nombre de comptes supprimés (les demandes de réinitialisation partent en cascade)
     */
    public function supprimerNonConfirmesPurgeables(\DateTimeImmutable $avant): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'DELETE FROM '.User::class.' u WHERE '.self::CONDITION_PURGE
        )->setParameter('avant', $avant)->setParameter('admin', '%ROLE_ADMIN%')->execute();
    }

    private const CONDITION_PURGE = 'u.isVerified = false AND u.createdAt < :avant AND u.roles NOT LIKE :admin'
        .' AND NOT EXISTS (SELECT o.id FROM '.Order::class.' o WHERE o.user = u)';
}
