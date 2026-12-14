<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Controller\FakePaymentController;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\OrderPaymentService;
use App\Tests\Functional\Commande\AidePanier;
use App\Tests\Functional\Security\AideAuthentification;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(FakePaymentController::class)]
#[CoversClass(OrderPaymentService::class)]
final class PaiementFactifTest extends WebTestCase
{
    use AideAuthentification;
    use AidePanier;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const MESSAGE_DEJA_TRAITEE = 'Cette commande a déjà été traitée.';

    /**
     * Crée une commande en attente de paiement (sans effets) et connecte sa propriétaire.
     *
     * @param list<array{0: Product, 1: int}> $lignes
     */
    private function commandeEnAttente(KernelBrowser $client, array $lignes, ?User $cliente = null): Order
    {
        $cliente ??= UserFactory::createOne();
        $client->loginUser($cliente);

        return OrderFactory::new()->avecLignes($lignes)->enAttenteDePaiement()->create(['user' => $cliente]);
    }

    /**
     * Lit les trois jetons CSRF depuis la page de paiement.
     *
     * @return array{succes: string, echec: string, abandon: string}
     */
    private function jetons(KernelBrowser $client, Order $commande): array
    {
        $crawler = $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $jetons = [];
        foreach (['succes', 'echec', 'abandon'] as $action) {
            $jetons[$action] = $crawler->filter(\sprintf('form[action$="/%s"] input[name="_token"]', $action))->attr('value');
        }

        return $jetons;
    }

    private function poster(KernelBrowser $client, Order $commande, string $action, string $jeton): void
    {
        $client->request('POST', \sprintf('/paiement/%s/%s', $commande->getId()->toRfc4122(), $action), ['_token' => $jeton]);
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    private function assertFlash(KernelBrowser $client, string $attendu, string $message): void
    {
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', $attendu, $message);
    }

    #[Test]
    public function unSuccesPayeLaCommandeDecrementeLeStockEnvoieUnEmailEtRedirigeVersLeDetail(): void
    {
        $client = static::createClient();
        $client->enableProfiler();
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]);
        $commande = $this->commandeEnAttente($client, [[$produit, 2]], $cliente);
        $jetons = $this->jetons($client, $commande);

        $client->enableProfiler();
        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303, 'Redirection 303 vers le détail.');
        self::assertSame('paid', $this->statut($commande), 'La commande doit être payée.');
        self::assertSame(3, $this->stock($produit), 'Le stock doit baisser de la quantité commandée.');
        self::assertEmailCount(1, message: 'Un email de confirmation doit être envoyé.');
        self::assertEmailAddressContains(self::getMailerMessage(), 'To', (string) $cliente->getEmail());
        $this->assertFlash($client, 'Paiement accepté', 'Un flash de succès est attendu.');
    }

    #[Test]
    public function unDoubleSuccesNeDecrementeNiNEnvoieDeuxFois(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 2]]);
        $jetons = $this->jetons($client, $commande);

        $this->poster($client, $commande, 'succes', $jetons['succes']);
        $client->followRedirect(); // consomme le flash du premier paiement
        $client->enableProfiler();
        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertSame(3, $this->stock($produit), 'Le stock ne doit être décrémenté qu\'une fois.');
        self::assertEmailCount(0, message: 'Aucun second email.');
        $this->assertFlash($client, 'déjà été traitée', 'Le message « déjà traitée » est attendu.');
    }

    #[Test]
    public function unStockInsuffisantAnnuleLaCommandeSansDecrementNiEmail(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 2]]);
        $jetons = $this->jetons($client, $commande);
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE product SET stock = 1');

        $client->enableProfiler();
        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('cancelled', $this->statut($commande), 'La commande doit être annulée.');
        self::assertSame(1, $this->stock($produit), 'Le stock doit rester inchangé.');
        self::assertEmailCount(1, message: 'Seul l\'email d\'annulation part (rupture de stock), jamais la confirmation.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'a été annulée');
        $this->assertFlash($client, 'plus disponible', 'Un flash d\'erreur est attendu.');
    }

    #[Test]
    public function unProduitDesactivePendantLAttenteAnnuleLaCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE product SET active = 0');

        $client->enableProfiler();
        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertSame('cancelled', $this->statut($commande), 'Un produit désactivé ne doit plus être payable.');
        self::assertSame(5, $this->stock($produit), 'Le stock doit rester inchangé.');
        self::assertEmailCount(1, message: 'Seul l\'email d\'annulation part, jamais la confirmation.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'a été annulée');
    }

    #[Test]
    public function unProduitSupprimePendantLAttenteAnnuleLaCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM product');

        $client->enableProfiler();
        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertSame('cancelled', $this->statut($commande), 'Un lien produit nul doit faire échouer le paiement.');
        self::assertEmailCount(1, message: 'Seul l\'email d\'annulation part, jamais la confirmation.');
        self::assertEmailSubjectContains(self::getMailerMessage(0), 'a été annulée');
    }

    #[Test]
    public function uneLigneInsuffisanteNeLaissePasDeDecrementPartiel(): void
    {
        $client = static::createClient();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$a, 2], [$b, 2]]);
        $jetons = $this->jetons($client, $commande);
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('UPDATE product SET stock = 0 WHERE id = :id', ['id' => $b->getId()->toBinary()]);

        $this->poster($client, $commande, 'succes', $jetons['succes']);

        self::assertSame(5, $this->stock($a), 'La ligne valide ne doit pas être décrémentée (atomicité).');
        self::assertSame(0, $this->stock($b));
        self::assertSame('cancelled', $this->statut($commande));
    }

    #[Test]
    public function unEchecLaisseLaCommandeEnAttenteEtRenvoieVersLePaiement(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);

        $this->poster($client, $commande, 'echec', $jetons['echec']);

        self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('pending_payment', $this->statut($commande), 'Le statut ne doit pas changer.');
        self::assertSame(5, $this->stock($produit));
        $this->assertFlash($client, 'fonds insuffisants', 'Le flash d\'erreur est attendu.');
    }

    #[Test]
    public function unEchecSurCommandeDejaPayeeDonneUnMessageNeutreVersLeDetail(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);
        $this->poster($client, $commande, 'succes', $jetons['succes']);
        $client->followRedirect(); // consomme le flash du premier paiement

        $this->poster($client, $commande, 'echec', $jetons['echec']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('paid', $this->statut($commande));
        $this->assertFlash($client, self::MESSAGE_DEJA_TRAITEE, 'Message neutre attendu.');
    }

    #[Test]
    public function unAbandonAnnuleLaCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);

        $this->poster($client, $commande, 'abandon', $jetons['abandon']);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame('cliente', static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT cancellation_reason FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]), 'L\'abandon doit enregistrer le motif « cliente ».');
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0, message: 'Aucun email quand la cliente abandonne elle-même.');
        $this->assertFlash($client, 'abandonné', 'Le flash d\'abandon est attendu.');
    }

    #[Test]
    public function unAbandonSurCommandePayeeLaLaisseePayee(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);
        $this->poster($client, $commande, 'succes', $jetons['succes']);
        $client->followRedirect(); // consomme le flash du premier paiement

        $this->poster($client, $commande, 'abandon', $jetons['abandon']);

        self::assertSame('paid', $this->statut($commande), 'Une commande payée ne peut plus être annulée par abandon.');
        $this->assertFlash($client, self::MESSAGE_DEJA_TRAITEE, 'Message neutre attendu.');
    }

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 2]), 1]])->enAttenteDePaiement()->create();
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', '/paiement/'.$id);
        self::assertResponseRedirects('/connexion', 302, 'GET : redirection vers la connexion.');

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $client->request('POST', \sprintf('/paiement/%s/%s', $id, $action), ['_token' => 'x']);
            self::assertResponseRedirects('/connexion', 302, \sprintf('POST %s : redirection vers la connexion.', $action));
        }
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function uneAutreClienteRecoitUne404PartoutEtRienNeChange(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);
        $jetons = $this->jetons($client, $commande);
        $client->loginUser(UserFactory::createOne());
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', '/paiement/'.$id);
        self::assertResponseStatusCodeSame(404, 'La page de paiement d\'autrui doit répondre 404.');

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $client->request('POST', \sprintf('/paiement/%s/%s', $id, $action), ['_token' => $jetons[$action]]);
            self::assertResponseStatusCodeSame(404, \sprintf('POST %s sur la commande d\'autrui : 404.', $action));
        }
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
    }

    #[Test]
    public function laPageDePaiementRepond404PourUneCommandeNonEnAttente(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 2]), 1]])->payee()->create(['user' => $cliente]);

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, 'Une commande payée n\'a plus de page de paiement.');
    }

    #[Test]
    public function unJetonCsrfInvalideNeDeclencheAucuneTransition(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = $this->commandeEnAttente($client, [[$produit, 1]]);

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $this->poster($client, $commande, $action, 'jeton-invalide');
            self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122(), 303, \sprintf('Jeton invalide sur %s.', $action));
            self::assertSame('pending_payment', $this->statut($commande), 'Aucune transition avec un jeton invalide.');
        }
        self::assertSame(5, $this->stock($produit));
    }

    #[Test]
    public function unJetonDUneAutreActionEstRefuse(): void
    {
        $client = static::createClient();
        $commande = $this->commandeEnAttente($client, [[ProductFactory::createOne(['stock' => 5]), 1]]);
        $jetons = $this->jetons($client, $commande);

        $this->poster($client, $commande, 'succes', $jetons['abandon']);

        self::assertSame('pending_payment', $this->statut($commande), 'Le jeton est propre à chaque action.');
    }

    #[Test]
    public function leJetonDUneAutreCommandeDeLaMemeClienteEstRefuse(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $a = $this->commandeEnAttente($client, [[$produit, 1]], $cliente);
        $b = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $jetonsB = $this->jetons($client, $b);

        $this->poster($client, $a, 'succes', $jetonsB['succes']);
        self::assertResponseRedirects('/paiement/'.$a->getId()->toRfc4122(), 303, 'Jeton d\'une autre commande refusé.');

        $this->poster($client, $a, 'abandon', $jetonsB['abandon']);
        self::assertResponseRedirects('/paiement/'.$a->getId()->toRfc4122(), 303);

        self::assertSame('pending_payment', $this->statut($a), 'Aucune transition sur la commande visée.');
        self::assertSame('pending_payment', $this->statut($b), 'Aucune transition sur la commande du jeton.');
        self::assertSame(5, $this->stock($produit));
    }

    #[Test]
    public function uneCommandePayeeParLaFabriqueNeTouchePasAuStockNiAuxEmails(): void
    {
        $client = static::createClient();
        $client->enableProfiler();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $cliente = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create(['user' => $cliente]);

        self::assertSame('paid', $this->statut($commande));
        self::assertSame(5, $this->stock($produit), 'Le contexte sans effets ne décrémente pas le stock.');
        self::assertCount(0, static::getContainer()->get('mailer.message_logger_listener')->getEvents()->getMessages(), 'Aucun email.');
    }

    #[Test]
    public function leBoutonPayerNEstVisibleQueSurUneCommandeEnAttente(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $produit = ProductFactory::createOne(['stock' => 5]);
        $enAttente = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $payee = OrderFactory::new()->avecLignes([[$produit, 1]])->payee()->create(['user' => $cliente]);

        $client->request('GET', '/compte/commandes/'.$enAttente->getId()->toRfc4122());
        // Un formulaire POST (jeton CSRF) et non plus un lien calculé à l'affichage (ADR 0013 § 2).
        self::assertSelectorExists('form[action$="/commande/'.$enAttente->getId()->toRfc4122().'/payer"] button', 'Le bouton Payer doit être visible.');
        self::assertSelectorNotExists('a[href^="/paiement/"]', 'Plus de lien direct vers la page de paiement.');

        $client->request('GET', '/compte/commandes/'.$payee->getId()->toRfc4122());
        self::assertSelectorNotExists('form[action$="/payer"]', 'Aucun bouton Payer sur une commande payée.');
    }
}
