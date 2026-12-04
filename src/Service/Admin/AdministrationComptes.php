<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use App\Enum\ResultatAdministrationCompte;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Actions d'administration sur les comptes : rôle administrateur et email vérifié (ADR 0007, § 6).
 * Les refus sont des valeurs de retour (une exception dans wrapInTransaction() fermerait l'EntityManager).
 */
class AdministrationComptes
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function accorderRoleAdministrateur(User $administrateur, User $cible): ResultatAdministrationCompte
    {
        if (!$cible->isVerified()) {
            return ResultatAdministrationCompte::EmailNonVerifie;
        }
        if ($cible->isAdministrateur()) {
            return ResultatAdministrationCompte::DejaDansCetEtat;
        }

        $cible->accorderRoleAdministrateur();
        $this->entityManager->flush();
        $this->journaliser('rôle administrateur accordé', $administrateur, $cible);

        return ResultatAdministrationCompte::Effectue;
    }

    public function retirerRoleAdministrateur(User $administrateur, User $cible): ResultatAdministrationCompte
    {
        if ($administrateur->getId()->equals($cible->getId())) {
            return ResultatAdministrationCompte::AutoRetrogradation;
        }

        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            // Verrouille tous les administrateurs : deux retraits croisés simultanés sont sérialisés.
            $connexion->fetchAllAssociative("SELECT id FROM app_user WHERE JSON_CONTAINS(roles, '\"ROLE_ADMIN\"') FOR UPDATE");

            // Relit l'état réel sous verrou (la copie en mémoire peut être périmée).
            $this->entityManager->refresh($cible);

            if (!$cible->isAdministrateur()) {
                $connexion->rollBack();

                return ResultatAdministrationCompte::DejaDansCetEtat;
            }

            $restants = (int) $connexion->fetchOne(
                "SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, '\"ROLE_ADMIN\"')",
            );
            if ($restants <= 1) {
                $connexion->rollBack();

                return ResultatAdministrationCompte::DernierAdministrateur;
            }

            $cible->retirerRoleAdministrateur();
            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $e) {
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }

            throw $e;
        }

        $this->journaliser('rôle administrateur retiré', $administrateur, $cible);

        return ResultatAdministrationCompte::Effectue;
    }

    public function marquerEmailVerifie(User $administrateur, User $cible): ResultatAdministrationCompte
    {
        if ($cible->isVerified()) {
            return ResultatAdministrationCompte::DejaDansCetEtat;
        }

        $cible->markAsVerified();
        $this->entityManager->flush();
        $this->journaliser('email marqué comme vérifié', $administrateur, $cible);

        return ResultatAdministrationCompte::Effectue;
    }

    private function journaliser(string $action, User $administrateur, User $cible): void
    {
        $this->logger->info('Administration des comptes : {action}.', [
            'action' => $action,
            'administrateur' => $administrateur->getId()->toRfc4122(),
            'compte' => $cible->getId()->toRfc4122(),
        ]);
    }
}
