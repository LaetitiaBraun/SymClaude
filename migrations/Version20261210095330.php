<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Internationalisation (ADR 0010, lot 4) : traductions facultatives des pianos et des catégories, langue des commandes.
 * Colonnes nullables ou avec défaut : compatible avec un déploiement par bascule (ADR 0009). Les commandes
 * existantes prennent `fr`, ce qui est exact.
 */
final class Version20261210095330 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Traductions des pianos et des catégories (anglais, japonais) et langue des commandes (ADR 0010).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD name_en VARCHAR(100) DEFAULT NULL, ADD name_ja VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE customer_order ADD locale VARCHAR(2) DEFAULT \'fr\' NOT NULL');
        $this->addSql('ALTER TABLE product ADD name_en VARCHAR(255) DEFAULT NULL, ADD name_ja VARCHAR(255) DEFAULT NULL, ADD description_en LONGTEXT DEFAULT NULL, ADD description_ja LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP name_en, DROP name_ja');
        $this->addSql('ALTER TABLE customer_order DROP locale');
        $this->addSql('ALTER TABLE product DROP name_en, DROP name_ja, DROP description_en, DROP description_ja');
    }
}
