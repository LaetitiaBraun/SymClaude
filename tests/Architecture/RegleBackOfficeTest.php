<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Règles d'architecture du back-office (ADR 0007, §§ 1 et 3).
 */
final class RegleBackOfficeTest extends TestCase
{
    private static function racine(): string
    {
        return \dirname(__DIR__, 2);
    }

    #[Test]
    public function chaqueControleurDAdministrationPorteIsGrantedRoleAdminEtConnexionComplete(): void
    {
        $fichiers = Finder::create()->files()->in(self::racine().'/src/Controller/Admin')->name('*.php');
        $classes = [];
        $fautifs = [];
        foreach ($fichiers as $fichier) {
            $classe = 'App\\Controller\\Admin\\'.$fichier->getBasename('.php');
            $reflexion = new \ReflectionClass($classe);
            if ($reflexion->isTrait()) {
                continue;
            }
            $classes[] = $classe;
            $attributs = $reflexion->getAttributes(IsGranted::class);
            $ok = false;
            $complet = false;
            foreach ($attributs as $attribut) {
                $ok = $ok || 'ROLE_ADMIN' === $attribut->newInstance()->attribute;
                $complet = $complet || 'IS_AUTHENTICATED_FULLY' === $attribut->newInstance()->attribute;
            }
            if (!$ok || !$complet) {
                $fautifs[] = $classe;
            }
        }

        self::assertGreaterThanOrEqual(5, \count($classes), 'Les cinq contrôleurs d\'administration doivent être trouvés.');
        self::assertSame([], $fautifs, 'Chaque contrôleur doit porter #[IsGranted(\'ROLE_ADMIN\')] et #[IsGranted(\'IS_AUTHENTICATED_FULLY\')] : '.implode(', ', $fautifs));
    }

    #[Test]
    public function seulLEntiteProductAppelleSetStockDansSrc(): void
    {
        $fautifs = [];
        foreach (Finder::create()->files()->in(self::racine().'/src')->name('*.php') as $fichier) {
            if ('Product.php' === $fichier->getFilename() && str_ends_with($fichier->getPath(), 'Entity')) {
                continue;
            }
            // Exception : l'installateur de démo fixe le stock initial d'un piano qu'il crée (jamais d'un piano existant).
            if ('Demo/InstallateurDeDemo.php' === $fichier->getRelativePathname()) {
                continue;
            }
            if (str_contains($fichier->getContents(), '->setStock(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Aucun ->setStock( dans src/ hors Product (stock modifié par SQL atomique). Fichiers : '.implode(', ', $fautifs));
    }

    #[Test]
    public function leStockEstDeclareNonModifiableParLOrm(): void
    {
        $attributs = (new \ReflectionProperty(\App\Entity\Product::class, 'stock'))->getAttributes(\Doctrine\ORM\Mapping\Column::class);

        self::assertCount(1, $attributs);
        self::assertFalse($attributs[0]->newInstance()->updatable, 'Product::$stock doit être `updatable: false` (ADR 0007).');
    }

    #[Test]
    public function aucuneRouteDeSuppressionDePianoNEstDeclareeDansLeControleur(): void
    {
        $source = (string) file_get_contents(self::racine().'/src/Controller/Admin/ProductCrudController.php');

        self::assertStringContainsString('Action::DELETE', $source);
        self::assertMatchesRegularExpression('/disable\([^)]*Action::DELETE/', $source, 'La suppression de piano doit être désactivée.');
    }
}
