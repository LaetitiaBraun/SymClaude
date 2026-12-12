<?php

declare(strict_types=1);

namespace App\Story;

use App\DataFixtures\GardeEnvironnement;
use App\Demo\CatalogueDeDemo;
use App\Demo\IdentifiantDeDemo;
use App\Demo\ProductImageGenerator;
use App\Enum\Langue;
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
 * Contenu : noms et descriptions des pianos et noms des catégories en français, anglais et japonais (ADR 0010).
 * Commandes de démo : client1 en a quatre (en attente de paiement, payée, expédiée, annulée), client2 aucune
 * (historique vide), toutes en français (`locale` par défaut). Elles sont créées par `OrderFactory` : lignes par `Order::addItem()`, statuts par le
 * workflow `order_process`, jamais posés directement. Le stock des produits n'est volontairement pas
 * décrémenté : il l'est au paiement, par l'abonné de `completed.pay` (étape 10), pas par la fabrique.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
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

        // Deux catégories : pianos à queue et pianos droits.
        /** @var array<string, \App\Entity\Category> $categories indexées par slug */
        $categories = [];
        foreach (CatalogueDeDemo::categories() as $demo) {
            $categories[$demo->slug] = CategoryFactory::createOne([
                'name' => $demo->nom,
                'slug' => $demo->slug,
                'forme' => $demo->forme,
                'nameEn' => $demo->nom(Langue::Anglais),
                'nameJa' => $demo->nom(Langue::Japonais),
            ]);
        }

        /** @var array<string, \App\Entity\Product> $produits indexés par nom */
        $produits = [];
        foreach (CatalogueDeDemo::pianos() as $piano) {
            $attributes = [
                // Identifiant stable d'un rechargement à l'autre (force() : affectation par réflexion).
                'id' => force($piano->id()),
                'name' => $piano->nom,
                'nameEn' => $piano->nom(Langue::Anglais),
                'nameJa' => $piano->nom(Langue::Japonais),
                'description' => $piano->description(),
                'descriptionEn' => $piano->description(Langue::Anglais),
                'descriptionJa' => $piano->description(Langue::Japonais),
                'priceInCents' => $piano->prixEnCentimes,
                'stock' => $piano->stock,
                'active' => $piano->actif,
                'category' => $categories[CatalogueDeDemo::slugDeLaForme($piano->forme)],
            ];
            if ($withImages) {
                // Vich copie ce fichier temporaire dans public/uploads/products/ au flush.
                $attributes['imageFile'] = $this->imageGenerator->generate($piano->coteCm, $piano->finition, $piano->forme);
            }
            $produits[$piano->nom] = ProductFactory::createOne($attributes);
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
