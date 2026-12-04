<?php

declare(strict_types=1);

namespace App\Story;

use App\DataFixtures\GardeEnvironnement;
use App\DataFixtures\IdentifiantDeDemo;
use App\DataFixtures\ProductImageGenerator;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\force;

/**
 * Données de démo (chargées par `doctrine:fixtures:load -n` grâce à #[AsFixture]).
 *
 * Comptes de DÉVELOPPEMENT (mot de passe commun `password`, réservé au dev, jamais en production) :
 *  - admin@example.com  (ROLE_ADMIN)
 *  - client1@example.com, client2@example.com  (ROLE_USER)
 *
 * Identifiants : ceux des pianos et des commandes de client1 sont déterministes (`IdentifiantDeDemo`), pour que
 * les adresses `/piano/{uuid}` et `/compte/commandes/{uuid}` survivent aux rechargements.
 *
 * Commandes de démo : client1 en a quatre (en attente de paiement, payée, expédiée, annulée), client2 aucune
 * (historique vide). Elles sont créées par `OrderFactory` : lignes par `Order::addItem()`, statuts par le
 * workflow `order_process`, jamais posés directement. Le stock des produits n'est volontairement pas
 * décrémenté : il l'est au paiement, par l'abonné de `completed.pay` (étape 10), pas par la fabrique.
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
        GardeEnvironnement::verifier($this->environment);

        // En test, on ne touche pas aux images de dev : ni purge, ni génération.
        $withImages = 'test' !== $this->environment;
        if ($withImages) {
            $this->purgeGeneratedImages();
        }

        // Une seule catégorie.
        $category = CategoryFactory::createOne(['name' => 'Pianos à queue']);

        /** @var array<string, \App\Entity\Product> $produits indexés par nom */
        $produits = [];
        foreach (self::PIANOS as $rang => [$name, $type, $length, $finish, $price, $stock, $active]) {
            $attributes = [
                // Identifiant stable d'un rechargement à l'autre (force() : affectation par réflexion).
                'id' => force(IdentifiantDeDemo::uuidV7($name, $rang)),
                'name' => $name,
                'description' => \sprintf(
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
                $attributes['imageFile'] = $this->imageGenerator->generate($length, $finish);
            }
            $produits[$name] = ProductFactory::createOne($attributes);
        }

        UserFactory::new()->admin()->create(['email' => 'admin@example.com']);
        $client1 = UserFactory::createOne(['email' => 'client1@example.com']);
        UserFactory::createOne(['email' => 'client2@example.com']);

        // Du plus ancien au plus récent (l'historique trie par identifiant UUIDv7 décroissant).
        OrderFactory::new()
            ->avecLignes([[$produits['Harmonia Bellevue HB185'], 1]])
            ->expediee()
            ->create(['id' => force(IdentifiantDeDemo::uuidV7('commande-1-expediee', 0)), 'user' => $client1]);
        OrderFactory::new()
            ->avecLignes([[$produits['Montclair M175'], 1], [$produits['Maison Valdorne Petit Crapaud'], 2]])
            ->payee()
            ->create(['id' => force(IdentifiantDeDemo::uuidV7('commande-2-payee', 1)), 'user' => $client1]);
        OrderFactory::new()
            ->avecLignes([[$produits['Maison Valdorne Cadence 200'], 1]])
            ->annulee()
            ->create(['id' => force(IdentifiantDeDemo::uuidV7('commande-3-annulee', 2)), 'user' => $client1]);
        OrderFactory::new()
            ->avecLignes([[$produits['Atelier Kerlouan K155'], 1]])
            ->enAttenteDePaiement()
            ->create(['id' => force(IdentifiantDeDemo::uuidV7('commande-4-en-attente', 3)), 'user' => $client1]);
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
