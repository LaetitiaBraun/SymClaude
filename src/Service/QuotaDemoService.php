<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Exception\QuotaDemoDepasseException;
use Doctrine\DBAL\Connection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Quota de la démonstration publique (ADR 0009 § 8) : nombre d'exemplaires payés par compte sur
 * 24 heures glissantes, pour qu'un seul compte ne vide pas le catalogue. Les administrateurs ne sont pas exemptés.
 *
 * Les exemplaires comptés sont ceux des commandes dont `paid_at` est dans la fenêtre : commandes payées,
 * expédiées et remboursées (un remboursement ne rend pas le quota, sinon le contournement serait trivial).
 * Une valeur de 0 désactive le quota.
 */
class QuotaDemoService
{
    private const FENETRE = '-24 hours';

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%app.demo.quota_exemplaires_par_jour%')]
        private readonly int $quota,
    ) {
    }

    public function estActif(): bool
    {
        return $this->quota > 0;
    }

    public function getQuota(): int
    {
        return $this->quota;
    }

    /**
     * Contrôle préalable à la validation : exemplaires déjà payés + ceux de la commande en cours.
     *
     * @throws QuotaDemoDepasseException
     */
    public function verifierCommande(User $user, int $exemplaires): void
    {
        if ($this->estActif() && $this->compterExemplairesPayes($user->getId()) + $exemplaires > $this->quota) {
            throw new QuotaDemoDepasseException($this->quota);
        }
    }

    /**
     * Revérification au paiement, DANS la transaction de `pay` : le compte est verrouillé (deux paiements
     * concurrents de commandes différentes sont sérialisés) et la somme est lue en lecture verrouillante
     * (pas de lecture d'un instantané antérieur). La commande en cours est exclue du décompte et ajoutée à part.
     *
     * @throws QuotaDemoDepasseException
     */
    public function verifierPaiement(User $user, Uuid $commandeId, int $exemplaires): void
    {
        if (!$this->estActif()) {
            return;
        }

        $this->connection->executeQuery(
            'SELECT id FROM app_user WHERE id = :id FOR UPDATE',
            ['id' => $user->getId()],
            ['id' => UuidType::NAME],
        );

        if ($this->compterExemplairesPayes($user->getId(), $commandeId, true) + $exemplaires > $this->quota) {
            throw new QuotaDemoDepasseException($this->quota);
        }
    }

    public function compterExemplairesPayes(Uuid $userId, ?Uuid $exclure = null, bool $verrou = false): int
    {
        $depuis = Clock::get()->now()->modify(self::FENETRE);

        $sql = 'SELECT COALESCE(SUM(i.quantity), 0) FROM order_item i
                INNER JOIN customer_order o ON o.id = i.order_id
                WHERE o.user_id = :user AND o.paid_at IS NOT NULL AND o.paid_at >= :depuis';
        $params = ['user' => $userId, 'depuis' => $depuis];
        $types = ['user' => UuidType::NAME, 'depuis' => 'datetime_immutable'];

        if (null !== $exclure) {
            $sql .= ' AND o.id <> :exclure';
            $params['exclure'] = $exclure;
            $types['exclure'] = UuidType::NAME;
        }
        if ($verrou) {
            $sql .= ' FOR UPDATE';
        }

        return (int) $this->connection->fetchOne($sql, $params, $types);
    }
}
