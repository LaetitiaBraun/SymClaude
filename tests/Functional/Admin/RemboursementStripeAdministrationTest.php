<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Order;
use App\Entity\Product;
use App\Exception\StripeApiException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Tests\Functional\Paiement\DoublureStripeApi;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Remboursement d'une commande encaissée par Stripe, depuis le back-office (ADR 0013 § 7) : double envoi, refus,
 * issue incertaine puis nouvel essai. L'API Stripe est doublée : aucun appel réseau.
 */
#[CoversClass(OrderCrudController::class)]
final class RemboursementStripeAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[Before]
    protected function preparer(): void
    {
        DoublureStripeApi::reinitialiser();
        $this->client = static::createClient();
        $this->connecterAdministrateur($this->client);
    }

    #[After]
    protected function nettoyer(): void
    {
        DoublureStripeApi::reinitialiser();
    }

    /**
     * @return array{0: Order, 1: Product}
     */
    private function commandeStripe(bool $expediee = false): array
    {
        $piano = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]);
        $fabrique = OrderFactory::new()->avecLignes([[$piano, 2]]);
        $commande = ($expediee ? $fabrique->expediee() : $fabrique->payee())->create();
        self::connexionSql()->executeStatement(
            "UPDATE customer_order SET payment_gateway = 'stripe', payment_reference = 'pi_test_1' WHERE id = :id",
            ['id' => $commande->getId()->toBinary()],
        );
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $commande->getTotalInCents());

        return [$commande, $piano];
    }

    private function poster(Order $commande, string $jeton): void
    {
        $this->client->request('POST', self::url('commandes', $commande->getId(), '/rembourser'), ['_token' => $jeton]);
    }

    #[Test]
    public function unDoubleEnvoiDuRemboursementStripeNAppelleStripeQuUneFois(): void
    {
        [$commande, $piano] = $this->commandeStripe();
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, $jeton);
        self::assertEmailCount(1, message: 'Un email au premier envoi.');
        $this->poster($commande, $jeton);

        self::assertCount(1, DoublureStripeApi::$remboursements, 'Le second POST trouve la commande déjà remboursée : aucun appel à Stripe.');
        self::assertSame('refunded', $this->statutDe($commande));
        self::assertSame(7, $this->stockDe($piano), 'Une seule remise en stock.');
        self::assertEmailCount(0, message: 'Le second envoi n\'envoie aucun email.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'déjà été traitée');
    }

    #[Test]
    public function unRemboursementStripeDepuisLeBackOfficeAfficheLaReferenceReDuRemboursement(): void
    {
        [$commande] = $this->commandeStripe(expediee: true);
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));

        $this->poster($commande, $jeton);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Transition appliquée');
        self::assertSelectorTextContains('body', 're_test_0');
        self::assertSame('refunded', $this->statutDe($commande));
    }

    #[Test]
    public function unRefusDeStripeAfficheLeFlashPuisLeNouvelEssaiReussitAvecLaMemeCle(): void
    {
        [$commande, $piano] = $this->commandeStripe();
        $jeton = $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser'));
        DoublureStripeApi::$echecRemboursement = new StripeApiException(503);

        $this->poster($commande, $jeton);

        self::assertResponseRedirects(self::url('commandes', $commande->getId()), 303);
        self::assertSame('paid', $this->statutDe($commande));
        self::assertSame(5, $this->stockDe($piano));
        self::assertEmailCount(0, message: 'Aucun email après un refus.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'La passerelle de paiement a refusé le remboursement');

        DoublureStripeApi::$echecRemboursement = null;
        $this->poster($commande, $this->lireJeton($this->client, self::url('commandes', $commande->getId(), '/rembourser')));

        self::assertSame('refunded', $this->statutDe($commande));
        self::assertSame(7, $this->stockDe($piano));
        self::assertCount(2, DoublureStripeApi::$remboursements);
        self::assertSame(DoublureStripeApi::$remboursements[0]['cle'], DoublureStripeApi::$remboursements[1]['cle']);
        self::assertEmailCount(1);
    }
}
