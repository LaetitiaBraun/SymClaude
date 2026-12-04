<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\DashboardController;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Contrôle d'accès du back-office : anonyme redirigé, client refusé (403), identifiant mal formé en 404.
 */
#[CoversClass(DashboardController::class)]
final class AccesAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    /**
     * Chemins protégés ; {piano}, {categorie}, {commande}, {compte} sont remplacés par de vrais identifiants.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function routesProtegees(): iterable
    {
        foreach ([
            'dashboard' => '/admin',
            'index pianos' => '/admin/pianos',
            'index catégories' => '/admin/categories',
            'index commandes' => '/admin/commandes',
            'index comptes' => '/admin/comptes',
            'détail piano' => '/admin/pianos/{piano}',
            'création piano' => '/admin/pianos/new',
            'édition piano' => '/admin/pianos/{piano}/edit',
            'détail commande' => '/admin/commandes/{commande}',
            'détail compte' => '/admin/comptes/{compte}',
            'création catégorie' => '/admin/categories/new',
            'ajuster le stock' => '/admin/pianos/{piano}/ajuster-stock',
            'expédier' => '/admin/commandes/{commande}/expedier',
            'rembourser' => '/admin/commandes/{commande}/rembourser',
            'annuler' => '/admin/commandes/{commande}/annuler',
            'accorder admin' => '/admin/comptes/{compte}/accorder-admin',
            'retirer admin' => '/admin/comptes/{compte}/retirer-admin',
            'marquer vérifié' => '/admin/comptes/{compte}/marquer-verifie',
        ] as $nom => $chemin) {
            yield $nom.' (GET)' => ['GET', $chemin];
            if (str_contains($chemin, '/{piano}/') || str_contains($chemin, '/{commande}/') || str_contains($chemin, '/{compte}/') || str_ends_with($chemin, '/new') || str_ends_with($chemin, '/edit')) {
                yield $nom.' (POST)' => ['POST', $chemin];
            }
        }
        yield 'suppression catégorie (POST)' => ['POST', '/admin/categories/{categorie}/delete'];
    }

    /** @return array<string, string> */
    private function remplacements(): array
    {
        $piano = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create();

        return [
            '{piano}' => $piano->getId()->toRfc4122(),
            '{categorie}' => CategoryFactory::createOne()->getId()->toRfc4122(),
            '{commande}' => $commande->getId()->toRfc4122(),
            '{compte}' => UserFactory::createOne()->getId()->toRfc4122(),
        ];
    }

    #[Test]
    #[DataProvider('routesProtegees')]
    public function unAnonymeEstRedirigeVersLaConnexion(string $methode, string $chemin): void
    {
        $client = static::createClient();
        $url = strtr($chemin, $this->remplacements());

        $client->request($methode, $url);

        self::assertResponseRedirects('/connexion', 302, \sprintf('Un anonyme doit être renvoyé vers la connexion (%s %s).', $methode, $url));
    }

    #[Test]
    #[DataProvider('routesProtegees')]
    public function uneClienteSansRoleAdministrateurRecoitUn403(string $methode, string $chemin): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $url = strtr($chemin, $this->remplacements());

        $client->request($methode, $url);

        self::assertResponseStatusCodeSame(403, \sprintf('Une cliente doit être refusée (%s %s).', $methode, $url));
    }

    #[Test]
    public function uneClienteNeModifiePasUnComptePar403(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);

        $client->request('POST', '/admin/comptes/'.$cliente->getId()->toRfc4122().'/accorder-admin', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->rolesDe($cliente), 'Le rôle ne doit pas changer.');
    }

    #[Test]
    public function unAdministrateurAccedeAuDashboardEtAuxIndex(): void
    {
        $client = static::createClient();
        $this->connecterAdministrateur($client);

        foreach (['/admin', '/admin/pianos', '/admin/categories', '/admin/commandes', '/admin/comptes'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful('Accès administrateur attendu : '.$url);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function routesAvecIdentifiant(): iterable
    {
        foreach ([
            '/admin/pianos/{id}', '/admin/pianos/{id}/edit', '/admin/pianos/{id}/ajuster-stock',
            '/admin/commandes/{id}', '/admin/commandes/{id}/expedier', '/admin/commandes/{id}/rembourser', '/admin/commandes/{id}/annuler',
            '/admin/comptes/{id}', '/admin/comptes/{id}/accorder-admin', '/admin/comptes/{id}/retirer-admin', '/admin/comptes/{id}/marquer-verifie',
            '/admin/categories/{id}', '/admin/categories/{id}/edit',
        ] as $chemin) {
            foreach (['pas-un-uuid', '123'] as $mauvais) {
                yield $chemin.' avec « '.$mauvais.' »' => [str_replace('{id}', $mauvais, $chemin)];
            }
        }
    }

    #[Test]
    #[DataProvider('routesAvecIdentifiant')]
    public function unIdentifiantMalFormeDonneUne404(string $url): void
    {
        $client = static::createClient();
        $this->connecterAdministrateur($client);

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(404, 'Identifiant mal formé : 404 attendue pour '.$url);
    }

    #[Test]
    public function unIdentifiantBienFormeMaisInconnuDonneUne404(): void
    {
        $client = static::createClient();
        $this->connecterAdministrateur($client);

        $client->request('GET', '/admin/commandes/0190b1c0-0000-7000-8000-000000000000/expedier');

        self::assertResponseStatusCodeSame(404);
    }
}
