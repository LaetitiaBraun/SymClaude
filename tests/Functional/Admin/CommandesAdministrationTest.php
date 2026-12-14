<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Order;
use App\Entity\Product;
use App\Exception\RemboursementRefuseException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentGatewayInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Transitions de commande du back-office : expédier, rembourser, annuler (ADR 0007, § 5).
 */
#[CoversClass(OrderCrudController::class)]
final class CommandesAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->connecterAdministrateur($this->client);
    }

    /**
     * @return array{0: Order, 1: Product}
     */
    private function commande(string $etat, int $stock = 5, int $quantite = 2): array
    {
        $piano = ProductFactory::createOne(['stock' => $stock]);
        $fabrique = OrderFactory::new()->avecLignes([[$piano, $quantite]]);
        $fabrique = match ($etat) {
            'attente' => $fabrique->enAttenteDePaiement(),
            'payee' => $fabrique->payee(),
            'expediee' => $fabrique->expediee(),
            'annulee' => $fabrique->annulee(),
            'remboursee' => $fabrique->remboursee(),
            default => throw new \InvalidArgumentException(\sprintf('État de commande inconnu : %s.', $etat)),
        };

        return [$fabrique->create(), $piano];
    }

    private function poster(Order $commande, string $action, string $jeton): void
    {
        $this->client->request('POST', self::url('commandes', $commande->getId(), '/'.$action), ['_token' => $jeton]);
    }

    private function assertMessage(string $attendu, string $explication): void
    {
        self::assertSelectorTextContains('body', $attendu, $explication);
    }

    #[Test]
    public function expedierUneCommandePayeeLaPasseAExpediee(): void
    {
        [$commande, $piano] = $this->commande('payee');
        $url = self::url('commandes', $commande->getId(), '/expedier');
        $jeton = $this->lireJeton($this->client, $url);

        $this->poster($commande, 'expedier', $jeton);

        self::assertResponseRedirects(self::url('commandes', $commande->getId()), 303);
        self::assertSame('shipped', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano), 'L\'expédition ne touche pas au stock.');
        self::assertEmailCount(1, message: 'L\'expédition envoie un email à la cliente.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'expédiée');
        $this->client->followRedirect();
        $this->assertMessage('Transition appliquée', 'Un flash de succès est attendu.');
    }

    #[Test]
    public function rembourserUneCommandePayeeRemetLeStockEnVente(): void
    {
        [$commande, $piano] = $this->commande('payee', 5, 2);
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, 'rembourser', $jeton);

        self::assertResponseRedirects(null, 303);
        self::assertSame('refunded', $this->statutDe($commande));
        self::assertSame(7, $this->stockDe($piano), 'Les 2 pianos doivent être remis en stock.');
        self::assertEmailCount(1, message: 'Le remboursement envoie un email à la cliente.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'remboursée');
    }

    #[Test]
    public function laConfirmationDeRemboursementAnnonceLaPasserelleQuiAEncaisse(): void
    {
        [$simulee] = $this->commande('payee');
        $this->client->request('GET', self::url('commandes', $simulee->getId(), '/rembourser'));
        self::assertSelectorTextContains('body', 'simulée : aucun mouvement d\'argent');
        self::assertSelectorTextNotContains('body', 'Stripe');

        [$stripe] = $this->commande('payee');
        static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->getConnection()->executeStatement(
            "UPDATE customer_order SET payment_gateway = 'stripe', payment_reference = 'pi_test_1' WHERE id = :id",
            ['id' => $stripe->getId()->toBinary()],
        );
        $this->client->request('GET', self::url('commandes', $stripe->getId(), '/rembourser'));
        self::assertSelectorTextContains('body', 'remboursement réel est demandé à Stripe (mode test');
        self::assertSelectorTextNotContains('body', 'simulée');
    }

    #[Test]
    public function rembourserUneCommandeExpedieeNeChangePasLeStock(): void
    {
        [$commande, $piano] = $this->commande('expediee', 5, 2);
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, 'rembourser', $jeton);

        self::assertSame('refunded', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano), 'Une commande expédiée n\'est pas remise en stock.');
        self::assertEmailCount(1, message: 'Le remboursement d\'une commande expédiée envoie aussi un email.');
    }

    #[Test]
    public function annulerUneCommandeEnAttenteLaPasseAAnnulee(): void
    {
        [$commande, $piano] = $this->commande('attente');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/annuler'));

        $this->poster($commande, 'annuler', $jeton);

        self::assertResponseRedirects(null, 303);
        self::assertSame('cancelled', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
        self::assertEmailCount(1, message: 'L\'annulation par l\'administration envoie un email à la cliente.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'annulée');
    }

    #[Test]
    public function lesBoutonsSontAbsentsQuandLaTransitionEstImpossible(): void
    {
        [$attente] = $this->commande('attente');
        [$payee] = $this->commande('payee');
        [$expediee] = $this->commande('expediee');
        [$annulee] = $this->commande('annulee');
        [$remboursee] = $this->commande('remboursee');

        // [commande, expédier, rembourser, annuler]
        $attendus = [
            [$attente, false, false, true],
            [$payee, true, true, false],
            [$expediee, false, true, false],
            [$annulee, false, false, false],
            [$remboursee, false, false, false],
        ];
        foreach ($attendus as [$commande, $expedier, $rembourser, $annuler]) {
            $crawler = $this->client->request('GET', self::url('commandes', $commande->getId()));
            self::assertResponseIsSuccessful();
            $statut = $this->statutDe($commande);
            self::assertSame($expedier, $crawler->filter('a[href*="/expedier"]')->count() > 0, 'Bouton Expédier, statut '.$statut);
            self::assertSame($rembourser, $crawler->filter('a[href*="/rembourser"]')->count() > 0, 'Bouton Rembourser, statut '.$statut);
            self::assertSame($annuler, $crawler->filter('a[href*="/annuler"]')->count() > 0, 'Bouton Annuler, statut '.$statut);
        }
    }

    #[Test]
    public function uneTransitionImpossibleParUrlDirecteEstSansEffet(): void
    {
        [$commande] = $this->commande('annulee');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/expedier'));

        $this->poster($commande, 'expedier', $jeton);

        self::assertResponseRedirects(null, 303);
        self::assertSame('cancelled', $this->statutDe($commande));
        $this->client->followRedirect();
        $this->assertMessage('déjà été traitée', 'Le flash « déjà traitée » est attendu.');
    }

    #[Test]
    public function unDoublePostDeRemboursementNeRemetQuUneFoisEnStock(): void
    {
        [$commande, $piano] = $this->commande('payee', 5, 2);
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, 'rembourser', $jeton);
        $this->poster($commande, 'rembourser', $jeton);

        self::assertResponseRedirects(null, 303);
        self::assertSame('refunded', $this->statutDe($commande));
        self::assertSame(7, $this->stockDe($piano), 'Une seule remise en stock est permise.');
        $this->client->followRedirect();
        $this->assertMessage('déjà été traitée', 'Le second POST doit annoncer que la commande est déjà traitée.');
    }

    #[Test]
    public function laPageDeConfirmationAnnonceLaRemiseEnStock(): void
    {
        [$commande] = $this->commande('payee');

        $this->client->request('GET', self::url('commandes', $commande->getId(), '/rembourser'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.admin-confirmation', 'seront remis en stock');
        self::assertSelectorTextContains('.admin-confirmation', 'aucun mouvement d\'argent');
    }

    #[Test]
    public function laPageDeConfirmationAnnonceQueLesPianosExpediesNeSontPasRemisEnStock(): void
    {
        [$commande] = $this->commande('expediee');

        $this->client->request('GET', self::url('commandes', $commande->getId(), '/rembourser'));

        self::assertSelectorTextContains('.admin-confirmation', 'ne sont pas remis en stock');
    }

    #[Test]
    public function laPageDeConfirmationAnnonceLaLigneSansProduit(): void
    {
        [$commande, $piano] = $this->commande('payee');
        // Une première requête redémarre le noyau : sinon l'EntityManager du test (entités en mémoire) servirait la page.
        $this->client->request('GET', '/admin');
        self::connexionSql()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $piano->getId()->toBinary()]);

        $this->client->request('GET', self::url('commandes', $commande->getId(), '/rembourser'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.admin-confirmation', '1 ligne(s) ne seront pas remises en stock');
    }

    #[Test]
    public function rembourserAvecUnProduitSupprimeEstAccepteSansErreur(): void
    {
        [$commande, $piano] = $this->commande('payee');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));
        self::connexionSql()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $piano->getId()->toBinary()]);

        $this->poster($commande, 'rembourser', $jeton);

        self::assertResponseRedirects(null, 303);
        self::assertSame('refunded', $this->statutDe($commande));
    }

    #[Test]
    public function lePostSansJetonNeChangeRien(): void
    {
        [$commande, $piano] = $this->commande('payee');

        $this->client->request('POST', self::url('commandes', $commande->getId(), '/rembourser'));

        self::assertResponseRedirects(self::url('commandes', $commande->getId()), 303);
        self::assertSame('paid', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
        $this->client->followRedirect();
        $this->assertMessage('Jeton de sécurité invalide', 'Un flash d\'erreur est attendu.');
    }

    #[Test]
    public function lePostAvecUnJetonFauxNeChangeRien(): void
    {
        [$commande, $piano] = $this->commande('payee');

        $this->poster($commande, 'rembourser', 'faux-jeton');

        self::assertResponseRedirects(null, 303);
        self::assertSame('paid', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
        $this->client->followRedirect();
        $this->assertMessage('Jeton de sécurité invalide', 'Un flash d\'erreur est attendu.');
    }

    #[Test]
    public function lePostAvecUnJetonVideEstRefuseEtNeChangeRien(): void
    {
        [$commande, $piano] = $this->commande('payee');

        $this->poster($commande, 'rembourser', '');

        // Même réponse qu'un jeton faux : flash d'erreur et redirection 303, aucune modification.
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        $this->assertMessage('Jeton de sécurité invalide', 'Un jeton vide donne le même flash qu\'un jeton faux.');
        self::assertSame('paid', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
    }

    #[Test]
    public function lesRoutesDeCreationEditionEtSuppressionDeCommandeSontRefuseesEtNeChangentRien(): void
    {
        [$commande, $piano] = $this->commande('payee');
        $id = $commande->getId();

        foreach ([
            ['GET', '/admin/commandes/new', 403],
            ['POST', '/admin/commandes/new', 403],
            ['GET', self::url('commandes', $id, '/edit'), 403],
            ['POST', self::url('commandes', $id, '/edit'), 403],
            ['PATCH', self::url('commandes', $id, '/edit'), 403],
            ['POST', self::url('commandes', $id, '/delete'), 403],
            ['POST', '/admin/commandes/batch-delete', 400],
        ] as [$methode, $url, $code]) {
            $this->client->request($methode, $url, ['token' => 'x', 'batchActionEntityIds' => [$id->toRfc4122()]]);
            self::assertResponseStatusCodeSame($code, $methode.' '.$url);
        }

        self::assertSame('paid', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
        self::assertSame(1, (int) self::connexionSql()->fetchOne('SELECT COUNT(*) FROM customer_order'));
    }

    #[Test]
    public function unJetonDUneAutreCommandeOuDUneAutreActionEstRefuse(): void
    {
        [$cible, $piano] = $this->commande('payee');
        [$autre] = $this->commande('payee');
        $jetonAutreCommande = $this->lireJeton($this->client, self::url('commandes', $autre->getId(), '/rembourser'));
        $jetonAutreAction = $this->lireJeton($this->client, self::url('commandes', $cible->getId(), '/expedier'));

        $this->poster($cible, 'rembourser', $jetonAutreCommande);
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        $this->assertMessage('Jeton de sécurité invalide', 'Jeton d\'une autre commande : refus attendu.');

        $this->poster($cible, 'rembourser', $jetonAutreAction);
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        $this->assertMessage('Jeton de sécurité invalide', 'Jeton d\'une autre action : refus attendu.');

        self::assertSame('paid', $this->statutDe($cible));
        self::assertSame('paid', $this->statutDe($autre));
        self::assertSame(5, $this->stockDe($piano));
    }

    #[Test]
    public function leDetailAfficheLesLignesDuSnapshotMemeSiLePianoChange(): void
    {
        [$commande, $piano] = $this->commande('payee');
        $nomInitial = (string) $piano->getName();
        self::connexionSql()->executeStatement('UPDATE product SET name = :n, price_in_cents = 1 WHERE id = :id', ['n' => 'Nom modifié ensuite', 'id' => $piano->getId()->toBinary()]);

        $this->client->request('GET', self::url('commandes', $commande->getId()));

        self::assertSelectorTextContains('table', $nomInitial);
        self::assertSelectorTextNotContains('table', 'Nom modifié ensuite');
    }

    #[Test]
    public function lIndexListeLesCommandesAvecLeStatut(): void
    {
        [$commande] = $this->commande('payee');
        $cliente = UserFactory::createOne(['email' => 'cliente-visible@example.com']);
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->payee()->create(['user' => $cliente]);

        $this->client->request('GET', '/admin/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commande->getId()->toRfc4122());
        self::assertSelectorTextContains('body', 'cliente-visible@example.com');
    }

    #[Test]
    public function expedierAffichePuisConserveTransporteurEtNumeroDeSuiviAuDetail(): void
    {
        [$commande] = $this->commande('payee');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/expedier'));

        $this->poster($commande, 'expedier', $jeton);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Transports Pianissimo');
        $numero = (string) self::connexionSql()->fetchOne('SELECT tracking_number FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        self::assertMatchesRegularExpression('/^PN-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', $numero);
        self::assertSelectorTextContains('body', $numero, 'Le numéro de suivi doit apparaître au détail.');
    }

    #[Test]
    public function laPageDeConfirmationDExpeditionAnnonceLeTransporteurEtLeNumeroAutomatiques(): void
    {
        [$commande] = $this->commande('payee');

        $this->client->request('GET', self::url('commandes', $commande->getId(), '/expedier'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Un transporteur et un numéro de suivi sont attribués automatiquement');
    }

    #[Test]
    public function rembourserAfficheLeFlashEtLaReferenceDuRemboursementAuDetail(): void
    {
        [$commande] = $this->commande('payee');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, 'rembourser', $jeton);
        $this->client->followRedirect();

        $this->assertMessage('Transition appliquée', 'Un flash de succès est attendu.');
        $reference = 'SIMU-RB-'.$commande->getId()->toRfc4122();
        self::assertSelectorTextContains('body', $reference, 'La référence du remboursement doit apparaître au détail.');
        self::assertSame($reference, self::connexionSql()->fetchOne('SELECT refund_reference FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]));
    }

    #[Test]
    public function unRefusDeLaPasserelleAfficheUneErreurEtLaisseLaCommandeInchangee(): void
    {
        $this->client->disableReboot();
        [$commande, $piano] = $this->commande('payee');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));
        $passerelle = $this->createStub(PaymentGatewayInterface::class);
        $passerelle->method('refund')->willThrowException(new RemboursementRefuseException('Refusé.'));
        static::getContainer()->set(PaymentGatewayInterface::class, $passerelle);

        $this->poster($commande, 'rembourser', $jeton);

        self::assertResponseRedirects(self::url('commandes', $commande->getId()), 303);
        self::assertSame('paid', $this->statutDe($commande), 'L\'état ne doit pas changer après un refus.');
        self::assertSame(5, $this->stockDe($piano), 'Le stock ne doit pas changer après un refus.');
        self::assertEmailCount(0, message: 'Aucun email quand la passerelle refuse le remboursement.');
        self::assertNull(self::connexionSql()->fetchOne('SELECT refund_reference FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]));
        $this->client->followRedirect();
        $this->assertMessage('La passerelle de paiement a refusé le remboursement', 'Le message de refus est attendu.');
    }

    #[Test]
    public function annulerEnregistreLeMotifAdministrationEtLAfficheAuDetail(): void
    {
        [$commande] = $this->commande('attente');
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/annuler'));

        $this->poster($commande, 'annuler', $jeton);
        $this->client->followRedirect();

        self::assertSame('administration', self::connexionSql()->fetchOne('SELECT cancellation_reason FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]));
        self::assertSelectorTextContains('body', 'Annulée par la boutique');
    }

    #[Test]
    public function laPageDeConfirmationDeRemboursementAnnonceLAppelALaPasserelle(): void
    {
        [$commande] = $this->commande('payee');

        $this->client->request('GET', self::url('commandes', $commande->getId(), '/rembourser'));

        self::assertSelectorTextContains('.admin-confirmation', 'demandé à la passerelle');
    }
}
