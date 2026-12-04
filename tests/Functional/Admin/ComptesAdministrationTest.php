<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\UserCrudController;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Comptes du back-office : rôle administrateur et email vérifié (ADR 0007, § 6).
 */
#[CoversClass(UserCrudController::class)]
final class ComptesAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $moi;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->moi = $this->connecterAdministrateur($this->client);
    }

    private function poster(User $compte, string $action, string $jeton): void
    {
        $this->client->request('POST', self::url('comptes', $compte->getId(), '/'.$action), ['_token' => $jeton]);
    }

    /** Lit le jeton puis poste l'action ; renvoie le texte du flash de la page suivante. */
    private function executer(User $compte, string $action): string
    {
        $jeton = $this->lireJeton($this->client, self::url('comptes', $compte->getId(), '/'.$action));
        $this->poster($compte, $action, $jeton);
        self::assertResponseRedirects(self::url('comptes', $compte->getId()), 303);
        $crawler = $this->client->followRedirect();

        return $crawler->filter('body')->text();
    }

    #[Test]
    public function accorderLeRoleAdministrateurAUnCompteVerifie(): void
    {
        $cible = UserFactory::createOne();

        $texte = $this->executer($cible, 'accorder-admin');

        self::assertContains('ROLE_ADMIN', $this->rolesDe($cible));
        self::assertStringContainsString('Modification effectuée', $texte);
    }

    #[Test]
    public function accorderLeRoleAUnCompteNonVerifieEstRefuse(): void
    {
        $cible = UserFactory::new()->unverified()->create();

        $texte = $this->executer($cible, 'accorder-admin');

        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($cible));
        self::assertStringContainsString('email est vérifié', $texte);
    }

    #[Test]
    public function retirerLeRoleAdministrateurQuandIlEnResteUnAutre(): void
    {
        $cible = UserFactory::new()->admin()->create();

        $texte = $this->executer($cible, 'retirer-admin');

        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($cible));
        self::assertContains('ROLE_ADMIN', $this->rolesDe($this->moi), 'Mon rôle reste intact.');
        self::assertStringContainsString('Modification effectuée', $texte);
    }

    #[Test]
    public function lAutoRetrogradationEstRefusee(): void
    {
        UserFactory::new()->admin()->create();

        $texte = $this->executer($this->moi, 'retirer-admin');

        self::assertContains('ROLE_ADMIN', $this->rolesDe($this->moi));
        self::assertStringContainsString('propre rôle', $texte);
    }

    #[Test]
    public function apresUnRetraitIlResteToujoursUnAdministrateur(): void
    {
        // Le cas « dernier administrateur » pur est couvert en intégration (AdministrationComptes) :
        // ici, l'administrateur connecté ne peut de toute façon pas se retirer lui-même.
        $autre = UserFactory::new()->admin()->create();
        $this->executer($autre, 'retirer-admin');
        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($autre));

        $texte = $this->executer($this->moi, 'retirer-admin');

        self::assertContains('ROLE_ADMIN', $this->rolesDe($this->moi), 'Il doit toujours rester un administrateur.');
        self::assertStringContainsString('propre rôle', $texte);
    }

    #[Test]
    public function marquerLEmailCommeVerifie(): void
    {
        $cible = UserFactory::new()->unverified()->create();

        $texte = $this->executer($cible, 'marquer-verifie');

        self::assertTrue($this->estVerifie($cible));
        self::assertStringContainsString('Modification effectuée', $texte);
    }

    #[Test]
    public function lesBoutonsDependentDeLEtatDuCompte(): void
    {
        $verifie = UserFactory::createOne();
        $nonVerifie = UserFactory::new()->unverified()->create();
        $admin = UserFactory::new()->admin()->create();

        // [compte, accorder, retirer, vérifier]
        foreach ([[$verifie, true, false, false], [$nonVerifie, false, false, true], [$admin, false, true, false], [$this->moi, false, false, false]] as [$compte, $accorder, $retirer, $verifier]) {
            $crawler = $this->client->request('GET', self::url('comptes', $compte->getId()));
            self::assertResponseIsSuccessful();
            $nom = (string) $compte->getEmail();
            self::assertSame($accorder, $crawler->filter('a[href*="/accorder-admin"]')->count() > 0, 'Bouton Accorder pour '.$nom);
            self::assertSame($retirer, $crawler->filter('a[href*="/retirer-admin"]')->count() > 0, 'Bouton Retirer pour '.$nom);
            self::assertSame($verifier, $crawler->filter('a[href*="/marquer-verifie"]')->count() > 0, 'Bouton Vérifier pour '.$nom);
        }
    }

    #[Test]
    public function lePostSansJetonOuAvecUnJetonFauxNeChangeRien(): void
    {
        $cible = UserFactory::createOne();

        $this->client->request('POST', self::url('comptes', $cible->getId(), '/accorder-admin'));
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');

        $this->poster($cible, 'accorder-admin', 'faux');
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');

        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($cible));
    }

    #[Test]
    public function unJetonVideEstRefuseEtNeChangeRien(): void
    {
        $cible = UserFactory::createOne();

        $this->poster($cible, 'accorder-admin', '');

        self::assertResponseRedirects(self::url('comptes', $cible->getId()), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');
        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($cible));
    }

    #[Test]
    public function unJetonDUnAutreCompteOuDUneAutreActionEstRefuse(): void
    {
        $cible = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $jetonAutreCompte = $this->lireJeton($this->client, self::url('comptes', $autre->getId(), '/accorder-admin'));
        $jetonAutreAction = $this->lireJeton($this->client, self::url('comptes', $cible->getId(), '/marquer-verifie'));
        // Un compte non vérifié permet de tester aussi l'effet sur l'email.
        $nonVerifie = UserFactory::new()->unverified()->create();

        foreach ([$jetonAutreCompte, $jetonAutreAction] as $jeton) {
            $this->poster($cible, 'accorder-admin', $jeton);
            self::assertResponseRedirects(null, 303);
            $this->client->followRedirect();
            self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');
        }
        $this->poster($nonVerifie, 'marquer-verifie', $jetonAutreCompte);
        self::assertResponseRedirects(null, 303);

        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($cible));
        self::assertNotContains('ROLE_ADMIN', $this->rolesDe($autre));
        self::assertFalse($this->estVerifie($nonVerifie));
    }

    #[Test]
    public function leDetailAfficheLeNombreDeCommandes(): void
    {
        $cliente = UserFactory::createOne();
        $piano = ProductFactory::createOne();
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->annulee()->create(['user' => $cliente]);
        // Une commande d'une autre cliente ne compte pas.
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create();

        $crawler = $this->client->request('GET', self::url('comptes', $cliente->getId()));

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/Commandes\s*3\b/', preg_replace('/\s+/', ' ', $crawler->filter('.content-body, body')->first()->text()) ?? '', 'Le détail doit afficher 3 commandes.');
    }

    #[Test]
    public function aucuneRouteDeCreationEditionOuSuppressionDeCompte(): void
    {
        $cible = UserFactory::createOne();

        $this->client->request('GET', '/admin/comptes/new');
        self::assertResponseStatusCodeSame(403, 'Les actions désactivées d\'EasyAdmin répondent 403.');
        $this->client->request('GET', self::url('comptes', $cible->getId(), '/edit'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', self::url('comptes', $cible->getId(), '/delete'));
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(self::connexionSql()->fetchOne('SELECT id FROM app_user WHERE id = :id', ['id' => $cible->getId()->toBinary()]));
    }
}
