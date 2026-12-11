<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Pianos droits et filtre par catégorie (ADR 0011, lot 1) : forme et slug des catégories.
 * Les catégories existantes prennent la forme `queue` (exact : démo « Pianos à queue ») et un slug
 * calculé depuis leur nom français (même règle que Category::completerLeSlug), suffixé en cas de collision.
 */
final class Version20261211103448 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Forme (queue par défaut) et slug unique des catégories (ADR 0011).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD forme VARCHAR(16) DEFAULT \'queue\' NOT NULL, ADD slug VARCHAR(100) DEFAULT NULL');

        $slugger = new AsciiSlugger('fr');
        $utilises = [];
        foreach ($this->connection->fetchAllAssociative('SELECT name FROM category ORDER BY name') as $ligne) {
            $nom = (string) $ligne['name'];
            $base = substr(strtolower($slugger->slug($nom)->toString()), 0, 100);
            if ('' === $base) {
                $base = 'categorie';
            }
            $slug = $base;
            for ($i = 2; isset($utilises[$slug]); ++$i) {
                $suffixe = '-'.$i;
                $slug = substr($base, 0, 100 - \strlen($suffixe)).$suffixe;
            }
            $utilises[$slug] = true;
            $this->addSql('UPDATE category SET slug = ? WHERE name = ?', [$slug, $nom]);
        }

        $this->addSql('ALTER TABLE category CHANGE slug slug VARCHAR(100) NOT NULL');
        $this->addSql('ALTER TABLE category ALTER forme DROP DEFAULT');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CATEGORY_SLUG ON category (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_CATEGORY_SLUG ON category');
        $this->addSql('ALTER TABLE category DROP slug, DROP forme');
    }
}
