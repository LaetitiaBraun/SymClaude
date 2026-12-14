<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Controller\CommandePaiementController;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\Langue;
use App\Exception\StripeApiException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\DemarragePaiementService;
use App\Tests\Functional\Commande\AidePanier;
use App\Tests\Functional\Security\AideAuthentification;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Bouton « Payer » (POST), pages de retour et contrat de redirection (ADR 0013 § 2, § 5 et § 10).
 * L'API Stripe est doublée : aucun appel réseau.
 */
#[CoversClass(CommandePaiementController::class)]
#[CoversClass(DemarragePaiementService::class)]
final class DemarrageDuPaiementTest extends WebTestCase
{
    use AideAuthentification;
    use AidePanier;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    /** @var array<string, string|null> */
    private array $variablesInitiales = [];

    #[After]
    protected function restaurerLEnvironnement(): void
    {
        DoublureStripeApi::reinitialiser();
        foreach ($this->variablesInitiales as $nom => $valeur) {
            if (null === $valeur) {
                unset($_SERVER[$nom], $_ENV[$nom]);
            } else {
                $_SERVER[$nom] = $_ENV[$nom] = $valeur;
            }
        }
        $this->variablesInitiales = [];
    }

    private function definir(string $nom, string $valeur): void
    {
        $this->variablesInitiales[$nom] ??= $_SERVER[$nom] ?? null;
        $_SERVER[$nom] = $_ENV[$nom] = $valeur;
    }

    /**
     * Client avec la passerelle choisie ; `StripeApi` est la doublure statique du conteneur de test (configuration de l'environnement de test).
     *
     * @return array{0: KernelBrowser, 1: class-string<DoublureStripeApi>}
     */
    private function demarrer(string $passerelle): array
    {
        DoublureStripeApi::reinitialiser();
        $this->definir('PAYMENT_GATEWAY', $passerelle);

        return [static::createClient(), DoublureStripeApi::class];
    }

    private function commande(KernelBrowser $client, Langue $langue = Langue::Francais, int $quantite = 1, ?User $cliente = null): Order
    {
        $cliente ??= UserFactory::createOne();
        $client->loginUser($cliente);

        return OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), $quantite]])
            ->enAttenteDePaiement()
            ->create(['user' => $cliente, 'locale' => $langue]);
    }

    /** Lit le jeton du formulaire « Payer » dans le détail de la commande. */
    private function jeton(KernelBrowser $client, Order $commande, string $prefixe = ''): string
    {
        $crawler = $client->request('GET', $prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('form[action$="/payer"] input[name="_token"]')->attr('value');
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    #[Test]
    public function avecStripeLeBoutonRedirigeEn303VersLaPageHebergeeSansChangerLEtat(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $commande = $this->commande($client);
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jeton($client, $commande);

        $client->request('POST', \sprintf('/commande/%s/payer', $id), ['_token' => $jeton]);

        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_test_doublure', 303);
        self::assertCount(1, $stripe::$appels);
        self::assertSame($id, $stripe::$appels[0]['parametres']['metadata']['commande']);
        self::assertSame('manual', $stripe::$appels[0]['parametres']['payment_intent_data']['capture_method']);
        self::assertSame(1_650_000, $stripe::$appels[0]['parametres']['line_items'][0]['price_data']['unit_amount']);
        self::assertSame('pending_payment', $this->statut($commande), 'Démarrer le paiement ne change pas l\'état.');
    }

    #[Test]
    public function enSimulationLeBoutonRedirigeVersLaPageDePaiementSimule(): void
    {
        [$client, $stripe] = $this->demarrer('fake');
        $commande = $this->commande($client);
        $jeton = $this->jeton($client, $commande);

        $client->request('POST', '/commande/'.$commande->getId()->toRfc4122().'/payer', ['_token' => $jeton]);

        self::assertResponseRedirects('/paiement/'.$commande->getId()->toRfc4122(), 303);
        self::assertSame([], $stripe::$appels, 'Aucun appel à Stripe en simulation.');
    }

    #[Test]
    public function afficherLeDetailNAppelleJamaisLaPasserelle(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $commande = $this->commande($client);

        $this->jeton($client, $commande);
        $this->jeton($client, $commande);

        self::assertSame([], $stripe::$appels, 'Un GET ne crée pas de session de paiement.');
    }

    #[Test]
    public function unJetonFauxOuAbsentRamenePar303AuDetailSansAppelerLaPasserelle(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $commande = $this->commande($client);
        $id = $commande->getId()->toRfc4122();

        foreach ([['_token' => 'faux'], ['_token' => ''], ['autre' => 'x']] as $donnees) {
            $client->request('POST', \sprintf('/commande/%s/payer', $id), $donnees);
            self::assertResponseRedirects('/compte/commandes/'.$id, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash', 'Requête invalide');
        }

        self::assertSame([], $stripe::$appels);
    }

    #[Test]
    public function unJetonDUneAutreCommandeEstRefuse(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $cliente = UserFactory::createOne();
        $premiere = $this->commande($client, cliente: $cliente);
        $seconde = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $jeton = $this->jeton($client, $premiere);

        $client->request('POST', \sprintf('/commande/%s/payer', $seconde->getId()->toRfc4122()), ['_token' => $jeton]);

        self::assertResponseRedirects('/compte/commandes/'.$seconde->getId()->toRfc4122(), 303);
        self::assertSame([], $stripe::$appels);
    }

    #[Test]
    public function laCommandeDUneAutreClienteRepond404(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $proprietaire]);
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', \sprintf('/commande/%s/payer', $commande->getId()->toRfc4122()), ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $stripe::$appels);
    }

    #[Test]
    public function uneCommandeDejaPayeeRepond404EtLeDetailNAffichePlusLeBouton(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create(['user' => $cliente]);

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertSelectorNotExists('form[action$="/payer"]');

        $client->request('POST', \sprintf('/commande/%s/payer', $commande->getId()->toRfc4122()), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $stripe::$appels);
    }

    #[Test]
    public function unCookieRememberMeSeulExigeLaReconnexion(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $cliente = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();
        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD, true);
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        // Le détail propose la reconnexion au lieu du bouton.
        $client->request('GET', '/compte/commandes/'.$id);
        self::assertSelectorNotExists('form[action$="/payer"]');
        self::assertSelectorExists('a[href^="/connexion"]');

        $client->request('POST', \sprintf('/commande/%s/payer', $id), ['_token' => 'x']);

        self::assertResponseRedirects('/connexion', 302);
        self::assertSame([], $stripe::$appels);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function leQuotaDeLaDemoEstControleAvantDeRedirigerVersLaPasserelle(): void
    {
        $this->definir('DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR', '1');
        [$client, $stripe] = $this->demarrer('stripe');
        $commande = $this->commande($client, quantite: 2);
        $jeton = $this->jeton($client, $commande);

        $client->request('POST', \sprintf('/commande/%s/payer', $commande->getId()->toRfc4122()), ['_token' => $jeton]);

        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Site de démonstration');
        self::assertSame([], $stripe::$appels, 'Pas de session de paiement quand le quota serait dépassé.');
    }

    #[Test]
    public function unStripeInjoignableLaisseLaCommandePayableAvecUnMessage(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $stripe::$echec = new StripeApiException(503);
        $commande = $this->commande($client);
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jeton($client, $commande);

        $client->request('POST', \sprintf('/commande/%s/payer', $id), ['_token' => $jeton]);

        self::assertResponseRedirects('/compte/commandes/'.$id, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', 'n\'a pas pu être démarré');
        self::assertSelectorExists('form[action$="/payer"]', 'La commande reste payable.');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function laValidationDeLaCommandeInterceptePaiementIndisponibleEtRamenneAuDetail(): void
    {
        [$client] = $this->demarrer('stripe');
        DoublureStripeApi::$echec = new StripeApiException(0);
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 5]));
        $formulaire = $client->request('GET', '/commande')->filter('form.checkout-form');
        $client->request('POST', '/commande/valider', [
            '_token' => $formulaire->filter('input[name="_token"]')->attr('value'),
            'empreinte' => $formulaire->filter('input[name="empreinte"]')->attr('value'),
        ]);

        $commande = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($commande, 'La commande est créée même si le paiement ne peut pas démarrer.');
        self::assertResponseRedirects('/compte/commandes/'.$commande->getId()->toRfc4122(), 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'n\'a pas pu être démarré');
        self::assertSelectorExists('form[action$="/payer"]', 'La cliente peut réessayer depuis le détail.');
    }

    #[Test]
    public function limiteDeVingtDemarragesParHeureEtParCompte(): void
    {
        [$client] = $this->demarrer('stripe');
        $commande = $this->commande($client);
        $id = $commande->getId()->toRfc4122();

        for ($i = 0; $i < 20; ++$i) {
            $client->request('POST', \sprintf('/commande/%s/payer', $id), ['_token' => 'faux']);
            self::assertResponseRedirects('/compte/commandes/'.$id, 303);
        }
        $client->request('POST', \sprintf('/commande/%s/payer', $id), ['_token' => 'faux']);

        self::assertResponseStatusCodeSame(429);
    }

    #[Test]
    #[DataProvider('langues')]
    public function leParcoursEstDisponibleDansLesTroisLanguesEtStripeRecoitLaLocaleDeLaCommande(Langue $langue, string $prefixe, string $localeStripe): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $commande = $this->commande($client, $langue);
        $id = $commande->getId()->toRfc4122();
        $jeton = $this->jeton($client, $commande, $prefixe);

        $client->request('POST', \sprintf('%s/commande/%s/payer', $prefixe, $id), ['_token' => $jeton]);

        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_test_doublure', 303);
        self::assertSame($localeStripe, $stripe::$appels[0]['parametres']['locale']);
        self::assertStringContainsString(\sprintf('%s/commande/%s/paiement-termine?session_id={CHECKOUT_SESSION_ID}', $prefixe, $id), $stripe::$appels[0]['parametres']['success_url']);
        self::assertStringContainsString(\sprintf('%s/commande/%s/paiement-interrompu', $prefixe, $id), $stripe::$appels[0]['parametres']['cancel_url']);

        // Jeton faux : message dans la langue de la page.
        $client->request('POST', \sprintf('%s/commande/%s/payer', $prefixe, $id), ['_token' => 'faux']);
        self::assertResponseRedirects($prefixe.'/compte/commandes/'.$id, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', ['fr' => 'Requête invalide', 'en' => 'Invalid request', 'ja' => 'リクエストが無効です'][$langue->value]);
    }

    /**
     * @return iterable<string, array{Langue, string, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => [Langue::Francais, '', 'fr'];
        yield 'en' => [Langue::Anglais, '/en', 'en-GB'];
        yield 'ja' => [Langue::Japonais, '/ja', 'ja'];
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function laPageDInterruptionRamenePar303AuDetailAvecUnMessageSansChangerLEtat(Langue $langue, string $prefixe): void
    {
        [$client] = $this->demarrer('stripe');
        $commande = $this->commande($client, $langue);
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', \sprintf('%s/commande/%s/paiement-interrompu', $prefixe, $id));

        self::assertResponseRedirects($prefixe.'/compte/commandes/'.$id, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', ['fr' => 'Paiement interrompu', 'en' => 'Payment interrupted', 'ja' => 'お支払いは中断されました'][$langue->value]);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    /**
     * @return iterable<string, array{Langue, string}>
     */
    public static function prefixes(): iterable
    {
        yield 'fr' => [Langue::Francais, ''];
        yield 'en' => [Langue::Anglais, '/en'];
        yield 'ja' => [Langue::Japonais, '/ja'];
    }

    #[Test]
    public function laPageDInterruptionDUneAutreClienteRepond404(): void
    {
        [$client] = $this->demarrer('stripe');
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', \sprintf('/commande/%s/paiement-interrompu', $commande->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function laPageDeFinAffichePaiementEnCoursOuConfirmeSansRienChanger(): void
    {
        [$client, $stripe] = $this->demarrer('stripe');
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $enAttente = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $payee = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create(['user' => $cliente]);

        $client->request('GET', \sprintf('/commande/%s/paiement-termine?session_id=cs_test_x', $enAttente->getId()->toRfc4122()));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertSame('pending_payment', $this->statut($enAttente), 'Session inconnue de Stripe : rien n\'est cru sur parole.');

        $client->request('GET', \sprintf('/en/commande/%s/paiement-termine', $payee->getId()->toRfc4122()));
        self::assertSelectorTextContains('[role=status]', 'payment is confirmed');
        self::assertSame([], $stripe::$appels);
    }

    #[Test]
    public function laPageDeFinNExisteQueAvecStripeEtPourLaProprietaire(): void
    {
        [$client] = $this->demarrer('fake');
        $commande = $this->commande($client);
        $client->request('GET', \sprintf('/commande/%s/paiement-termine', $commande->getId()->toRfc4122()));
        self::assertResponseStatusCodeSame(404, 'Route inactive en simulation.');
    }

    #[Test]
    public function laPageDeFinDUneAutreClienteRepond404(): void
    {
        [$client] = $this->demarrer('stripe');
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', \sprintf('/commande/%s/paiement-termine', $commande->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function lEnTeteCspAutoriseLaRedirectionVersCheckoutStripeEtRienDAutre(): void
    {
        [$client] = $this->demarrer('stripe');
        $commande = $this->commande($client);

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        $csp = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertMatchesRegularExpression('/form-action \'self\' https:\/\/checkout\.stripe\.com(;|$)/', $csp);
        self::assertStringNotContainsString('stripe', (string) preg_replace('/form-action[^;]*;?/', '', $csp), 'Seule la directive form-action nomme Stripe.');
    }
}
