<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Expédition simulée et remboursement (ADR 0012, lot 1) : données d'expédition, de remboursement et d'annulation
 * de la commande. Colonnes nullables, sans remplissage : les anciennes commandes restent à NULL.
 */
final class Version20261213091552 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Expédition, remboursement et annulation de la commande : dates, transporteur, numéro de suivi unique, référence, motif (ADR 0012).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD shipped_at DATETIME DEFAULT NULL, ADD carrier VARCHAR(32) DEFAULT NULL, ADD tracking_number VARCHAR(20) DEFAULT NULL, ADD refunded_at DATETIME DEFAULT NULL, ADD refund_reference VARCHAR(64) DEFAULT NULL, ADD cancelled_at DATETIME DEFAULT NULL, ADD cancellation_reason VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CUSTOMER_ORDER_TRACKING ON customer_order (tracking_number)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_CUSTOMER_ORDER_TRACKING ON customer_order');
        $this->addSql('ALTER TABLE customer_order DROP shipped_at, DROP carrier, DROP tracking_number, DROP refunded_at, DROP refund_reference, DROP cancelled_at, DROP cancellation_reason');
    }
}
