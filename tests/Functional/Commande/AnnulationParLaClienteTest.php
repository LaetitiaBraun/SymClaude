<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commande;

use App\Controller\OrderCancelController;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\MotifAnnulation;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Annulation par la cliente d'une commande en attente de paiement (ADR 0012 § 5).
 */
#[CoversClass(OrderCancelController::class)]
final class AnnulationParLaClienteTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private function commandeEnAttente(User $cliente): Order
    {
        return OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])
            ->enAttenteDePaiement()
            ->create(['user' => $cliente]);
    }

    /**
     * @return array{status: string, cancelled_at: ?string, cancellation_reason: ?string}
     */
    private function etat(Order $commande): array
    {
        /** @var array{status: string, cancelled_at: ?string, cancellation_reason: ?string} $ligne */
        $ligne = static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchAssociative('SELECT status, cancelled_at, cancellation_reason FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);

        return $ligne;
    }

    /** Jeton lu dans le formulaire de la page de détail, comme le ferait un navigateur. */
    private function jetonDuFormulaire(KernelBrowser $client, string $prefixe, Order $commande): string
    {
        $crawler = $client->request('GET', $prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('form[action$="/annuler"] input[name="_token"]')->attr('value');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['', 'Votre commande est annulée.'];
        yield 'en' => ['/en', 'Your order has been cancelled.'];
        yield 'ja' => ['/ja', 'ご注文をキャンセルしました。'];
    }

    #[Test]
    #[DataProvider('langues')]
    public function laClienteAnnuleSaCommandeSansEmailEtRevientAuDetail(string $prefixe, string $flash): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($cliente);
        $jeton = $this->jetonDuFormulaire($client, $prefixe, $commande);

        $client->request('POST', \sprintf('%s/commande/%s/annuler', $prefixe, $id), ['_token' => $jeton]);

        self::assertResponseRedirects($prefixe.'/compte/commandes/'.$id, 303, 'Retour au détail par un 303.');
        $etat = $this->etat($commande);
        self::assertSame('cancelled', $etat['status'], 'La commande doit être annulée.');
        self::assertSame(MotifAnnulation::Cliente->value, $etat['cancellation_reason'], 'Le motif doit être « cliente ».');
        self::assertNotNull($etat['cancelled_at'], 'La date d\'annulation doit être posée.');
        self::assertEmailCount(0, null, 'Aucun email quand la cliente annule elle-même.');

        $crawler = $client->followRedirect();
        self::assertStringContainsString($flash, $crawler->filter('.flash--success')->text(), 'Message de succès dans la langue de la page.');
        self::assertCount(0, $crawler->filter('form[action$="/annuler"]'), 'Plus de bouton d\'annulation.');
    }

    #[Test]
    public function unDoubleEnvoiAffichePlutotUnMessageNeutreSansRienChanger(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($cliente);
        $jeton = $this->jetonDuFormulaire($client, '', $commande);

        $client->request('POST', '/commande/'.$id.'/annuler', ['_token' => $jeton]);
        $avant = $this->etat($commande);
        $client->request('POST', '/commande/'.$id.'/annuler', ['_token' => $jeton]);

        self::assertResponseRedirects('/compte/commandes/'.$id, 303);
        $crawler = $client->followRedirect();
        self::assertStringContainsString('Cette commande a déjà été traitée.', $crawler->filter('.flash--info')->text());
        self::assertSame($avant, $this->etat($commande), 'Le second envoi ne change rien.');
        self::assertEmailCount(0);
    }

    #[Test]
    public function unJetonFauxAfficheUneErreurEtLaisseLaCommandeIntacte(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($cliente);

        $client->request('POST', '/commande/'.$id.'/annuler', ['_token' => 'jeton-faux']);

        self::assertResponseRedirects('/compte/commandes/'.$id, 303);
        $crawler = $client->followRedirect();
        self::assertStringContainsString('Requête invalide', $crawler->filter('.flash--error')->text(), 'Message d\'erreur pour un jeton invalide.');
        self::assertSame('pending_payment', $this->etat($commande)['status'], 'La commande reste en attente de paiement.');
        self::assertNull($this->etat($commande)['cancelled_at']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function jetonsAbsentsOuVides(): iterable
    {
        yield 'absent (autre champ)' => [['autre' => 'x']];
        yield 'vide' => [['_token' => '']];
    }

    /**
     * Un jeton absent ou vide est traité comme un jeton faux : flash d'erreur et 303, jamais 422 ni 400.
     *
     * @param array<string, string> $champs
     */
    #[Test]
    #[DataProvider('jetonsAbsentsOuVides')]
    public function unJetonAbsentOuVideAfficheUneErreurEtRevientAuDetail(array $champs): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($cliente);

        $client->request('POST', '/commande/'.$id.'/annuler', $champs);

        self::assertResponseRedirects('/compte/commandes/'.$id, 303);
        $crawler = $client->followRedirect();
        self::assertCount(1, $crawler->filter('.flash--error'), 'Un flash d\'erreur est affiché.');
        self::assertSame('pending_payment', $this->etat($commande)['status'], 'La commande reste en attente de paiement.');
    }

    /**
     * @param array<string, string> $champs
     */
    #[Test]
    #[DataProvider('jetonsAbsentsOuVides')]
    public function unJetonAbsentOuVideNAnnuleJamaisLaCommande(array $champs): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $client->loginUser($cliente);

        $client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler', $champs);

        self::assertTrue($client->getResponse()->getStatusCode() >= 400 || $client->getResponse()->isRedirection(), 'La requête ne doit pas réussir.');
        self::assertSame('pending_payment', $this->etat($commande)['status'], 'La commande reste en attente de paiement.');
        self::assertEmailCount(0);
    }

    #[Test]
    public function uneRequeteSansAucunChampEstRefuseeSansAnnuler(): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $client->loginUser($cliente);

        $client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler');

        self::assertTrue($client->getResponse()->getStatusCode() >= 400 || $client->getResponse()->isRedirection(), 'Une requête vide ne doit pas réussir.');
        self::assertSame('pending_payment', $this->etat($commande)['status'], 'La commande reste en attente de paiement.');
    }

    #[Test]
    public function laCommandeDUneAutreClienteDonneUne404EtResteIntacte(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = $this->commandeEnAttente($proprietaire);
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->etat($commande)['status']);
    }

    #[Test]
    public function uneCommandePayeeSansBoutonEtUnPostForceAvecJetonValideDonneUne404(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($cliente);
        $jeton = $this->jetonDuFormulaire($client, '', $commande);

        // La commande est payée après l'affichage : le jeton reste valide, seul l'état doit refuser.
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE customer_order SET status = \'paid\' WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        $em->clear(); // La requête SQL contourne l'ORM : la page doit relire la base.

        $crawler = $client->request('GET', '/compte/commandes/'.$id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[action$="/annuler"]'), 'Pas de bouton d\'annulation pour une commande payée.');

        $client->request('POST', '/commande/'.$id.'/annuler', ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(404, 'Annulation forcée d\'une commande payée : refus en 404.');
        self::assertSame('paid', $this->etat($commande)['status'], 'La commande payée reste payée.');
        self::assertNull($this->etat($commande)['cancelled_at']);
    }

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexionEtUnGetDonne405(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();

        $client->request('POST', '/commande/'.$id.'/annuler', ['_token' => 'x']);
        self::assertResponseRedirects('/connexion', 302, 'Anonyme : redirigé vers la connexion.');

        $client->loginUser($cliente);
        $client->request('GET', '/commande/'.$id.'/annuler');
        self::assertResponseStatusCodeSame(405, 'Seul POST est accepté.');
        self::assertSame('pending_payment', $this->etat($commande)['status']);
    }

    #[Test]
    public function unCookieRememberMeSeulRenvoieVersLaConnexionSansAnnuler(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD, true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        $client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/annuler', ['_token' => 'x']);

        self::assertResponseRedirects('/connexion', 302, 'Remember-me seul : reconnexion exigée.');
        self::assertSame('pending_payment', $this->etat($commande)['status']);
    }

    #[Test]
    public function unCookieRememberMeSeulVoitUnLienDeReconnexionAuLieuDuBoutonDAnnulation(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->commandeEnAttente($cliente);
        $id = $commande->getId()->toRfc4122();
        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD, true);
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        $crawler = $client->request('GET', '/compte/commandes/'.$id);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[action$="/annuler"]'), 'Pas de bouton d\'annulation sans connexion complète.');
        // Deux liens de reconnexion : un pour payer (ADR 0013), un pour annuler.
        self::assertCount(2, $crawler->filter('a[href^="/connexion?"]'));
        $lien = $crawler->selectLink('Reconnectez-vous pour annuler cette commande');
        self::assertCount(1, $lien, 'Un lien de reconnexion est proposé pour annuler.');

        $connexion = $client->click($lien->link());
        self::assertSame('/compte/commandes/'.$id, $connexion->filter('input[name="_target_path"]')->attr('value'), 'Retour au détail après connexion.');
    }

    #[Test]
    public function laPageDeConnexionIgnoreUnRetourNonLocal(): void
    {
        $client = static::createClient();

        foreach (['https://exemple.test/', '//exemple.test/', '/\\exemple.test'] as $retour) {
            $crawler = $client->request('GET', '/connexion', ['_target_path' => $retour]);
            self::assertCount(0, $crawler->filter('input[name="_target_path"]'), 'Retour refusé : '.$retour);
        }
    }
}
