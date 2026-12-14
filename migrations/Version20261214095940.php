<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214095940 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commande : passerelle de paiement et référence du paiement (ADR 0013, colonnes nullables, référence unique).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD payment_gateway VARCHAR(16) DEFAULT NULL, ADD payment_reference VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE ON customer_order (payment_reference)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE ON customer_order');
        $this->addSql('ALTER TABLE customer_order DROP payment_gateway, DROP payment_reference');
    }
}
