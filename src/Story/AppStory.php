<?php

declare(strict_types=1);

namespace App\Story;

use App\DataFixtures\ProductImageGenerator;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo (chargées par `doctrine:fixtures:load -n` grâce à #[AsFixture]).
 *
 * Comptes de DÉVELOPPEMENT (mot de passe commun `password`, réservé au dev, jamais en production) :
 *  - admin@example.com  (ROLE_ADMIN)
 *  - client1@example.com, client2@example.com  (ROLE_USER)
 *
 * Pas de commandes de démo ici : `OrderItem` n'est créé que par `Order::addItem()` et un statut
 * autre que `cart` exige le workflow `order_process` (`setMarking()` lui est réservé). Les commandes
 * de démo viendront à l'étape 9, une fois le workflow en place.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    /**
     * Catalogue : [nom, type, longueur en cm, finition, prix en centimes, stock, actif].
     * Marques fictives uniquement.
     */
    private const PIANOS = [
        ['Maison Valdorne Petit Crapaud', 'Crapaud', 148, 'noir laqué brillant', 1_650_000, 4, true],
        ['Atelier Kerlouan K155', 'Crapaud', 155, 'noyer satiné', 1_890_000, 3, true],
        ['Montclair M175', 'Quart de queue', 175, 'noir laqué brillant', 2_790_000, 2, true],
        ['Harmonia Bellevue HB185', 'Quart de queue', 185, 'acajou verni', 3_250_000, 5, true],
        ['Orfèvre & Fils Opale 188', 'Quart de queue', 188, 'blanc laqué', 3_890_000, 0, true],
        ['Maison Valdorne Cadence 200', 'Demi-queue', 200, 'noir laqué brillant', 5_490_000, 2, true],
        ['Atelier Kerlouan K212', 'Demi-queue', 212, 'palissandre poli', 6_950_000, 1, true],
        ['Montclair M226', 'Trois-quarts de queue', 226, 'acajou de Cuba verni', 8_900_000, 1, true],
        ['Harmonia Bellevue HB235', 'Trois-quarts de queue', 235, 'noyer ancien satiné', 10_400_000, 3, true],
        ['Orfèvre & Fils Prestige 275', 'Grand queue de concert', 275, 'noir laqué brillant', 14_800_000, 1, true],
        ['Maison Valdorne Concerto 280', 'Grand queue de concert', 280, 'ébène poli', 18_000_000, 1, true],
        ['Montclair M170 Héritage (série épuisée)', 'Quart de queue', 170, 'acajou ciré', 2_450_000, 0, false],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        private readonly ProductImageGenerator $imageGenerator,
    ) {
    }

    public function build(): void
    {
        // En test, on ne touche pas aux images de dev : ni purge, ni génération.
        $withImages = 'test' !== $this->environment;
        if ($withImages) {
            $this->purgeGeneratedImages();
        }

        // Une seule catégorie.
        $category = CategoryFactory::createOne(['name' => 'Pianos à queue']);

        foreach (self::PIANOS as [$name, $type, $length, $finish, $price, $stock, $active]) {
            $attributes = [
                'name' => $name,
                'description' => sprintf(
                    '%s de %d cm, finition %s. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans.',
                    $type,
                    $length,
                    $finish,
                ),
                'priceInCents' => $price,
                'stock' => $stock,
                'active' => $active,
                'category' => $category,
            ];
            if ($withImages) {
                // Vich copie ce fichier temporaire dans public/uploads/products/ au flush.
                $attributes['imageFile'] = $this->imageGenerator->generate($name, sprintf('%s - %d cm', $type, $length));
            }
            ProductFactory::createOne($attributes);
        }

        UserFactory::new()->admin()->create(['email' => 'admin@example.com']);
        UserFactory::createOne(['email' => 'client1@example.com']);
        UserFactory::createOne(['email' => 'client2@example.com']);
    }

    /**
     * La purge SQL de `doctrine:fixtures:load` ne déclenche pas la suppression des fichiers par Vich :
     * sans ce nettoyage, chaque rechargement laisserait des images orphelines.
     * Tout `public/uploads/products/` est vidé, sauf `.gitkeep`.
     */
    private function purgeGeneratedImages(): void
    {
        $directory = $this->projectDir.'/public/uploads/products';
        if (!is_dir($directory)) {
            return;
        }

        $files = Finder::create()->files()->in($directory)->ignoreDotFiles(false)->notName('.gitkeep');
        (new Filesystem())->remove(iterator_to_array($files));
    }
}
