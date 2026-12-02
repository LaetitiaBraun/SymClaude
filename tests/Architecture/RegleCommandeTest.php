<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Entity\Order;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Règles d'architecture de l'étape 9 (ADR 0002, 0006) : le statut ne change que par le workflow.
 */
final class RegleCommandeTest extends TestCase
{
    private static function racine(): string
    {
        return \dirname(__DIR__, 2);
    }

    #[Test]
    public function seuleLEntiteOrderAppelleSetMarking(): void
    {
        $fautifs = [];
        $fichiers = Finder::create()->files()->in(self::racine().'/src')->name('*.php');
        foreach ($fichiers as $fichier) {
            if ('Order.php' === $fichier->getFilename() && str_ends_with($fichier->getPath(), 'Entity')) {
                continue;
            }
            if (str_contains($fichier->getContents(), '->setMarking(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Aucun appel direct à ->setMarking( hors de Order : utiliser le workflow. Fichiers : '.implode(', ', $fautifs));
    }

    #[Test]
    public function laCommandeNExposeAucunSetStatus(): void
    {
        self::assertFalse((new \ReflectionClass(Order::class))->hasMethod('setStatus'), 'Order ne doit pas avoir de setStatus().');
    }

    #[Test]
    public function aucuneSourceNAppelleSetStatusSurUneCommande(): void
    {
        $fautifs = [];
        foreach (Finder::create()->files()->in(self::racine().'/src')->name('*.php') as $fichier) {
            if (str_contains($fichier->getContents(), '->setStatus(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Aucun ->setStatus( dans src/. Fichiers : '.implode(', ', $fautifs));
    }

    #[Test]
    public function vichNeSupprimeJamaisLesImagesDesProduits(): void
    {
        $config = Yaml::parseFile(self::racine().'/config/packages/vich_uploader.yaml');
        $mapping = $config['vich_uploader']['mappings']['products'] ?? null;

        self::assertIsArray($mapping, 'Le mapping « products » doit exister.');
        self::assertFalse($mapping['delete_on_update'] ?? null, 'delete_on_update doit valoir false (images des commandes passées).');
        self::assertFalse($mapping['delete_on_remove'] ?? null, 'delete_on_remove doit valoir false (images des commandes passées).');
    }
}
