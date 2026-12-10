<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\PaymentOutcome;
use App\Exception\CommandeException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\OrderPaymentService;
use App\Service\QuotaDemoService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Quota de la démo : 3 exemplaires payés par compte et par 24 heures glissantes (ADR 0009 § 8), contrôlé à la
 * validation de la commande et revérifié au paiement. Désactivé par défaut en test (`.env.test`) : chaque test
 * fixe la variable d'environnement avant de démarrer le noyau.
 */
#[CoversClass(QuotaDemoService::class)]
final class QuotaDemoTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private ?string $quotaInitial = null;

    protected function setUp(): void
    {
        $this->quotaInitial = $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] ?? null;
        $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $_SERVER['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = '3';
        static::mockTime('2026-06-01 10:00:00');
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        $valeur = $this->quotaInitial ?? '0';
        $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $_SERVER['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $valeur;
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function enAttente(User $cliente, Product $produit, int $quantite): Order
    {
        // Après un clear() de l'EntityManager, on repart de références fraîches (les objets passés sont détachés).
        $produit = $this->em()->getReference(Product::class, $produit->getId());
        $cliente = $this->em()->getReference(User::class, $cliente->getId());

        return OrderFactory::new()->avecLignes([[$produit, $quantite]])->enAttenteDePaiement()->create(['user' => $cliente]);
    }

    private function payer(Order $commande): PaymentOutcome
    {
        $id = $commande->getId();
        $this->em()->clear();

        return self::getContainer()->get(OrderPaymentService::class)->payer($this->em()->find(Order::class, $id));
    }

    private function statut(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    /**
     * @param list<array{0: Product, 1: int}> $lignes
     */
    private function commander(User $cliente, array $lignes): Order
    {
        $cliente = $this->em()->getReference(User::class, $cliente->getId());
        $session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($session);
        $requete->cookies->set($session->getName(), 'abc');
        $pile = new RequestStack();
        $pile->push($requete);

        $panier = new CartService($pile, self::getContainer()->get(ProductRepository::class));
        foreach ($lignes as [$produit, $quantite]) {
            $panier->add($produit, $quantite);
        }
        $service = new CheckoutService($panier, self::getContainer()->get(QuotaDemoService::class), $this->em(), self::getContainer()->get('state_machine.order_process'), self::getContainer()->get('translator'));

        return $service->passerCommande($cliente, $panier->getEmpreinte());
    }

    #[Test]
    public function laValidationRefuseUneCommandeAuDelaDuQuotaSansRienCreer(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);

        try {
            $this->commander($cliente, [[$a, 2], [$b, 2]]);
            self::fail('CommandeException attendue.');
        } catch (CommandeException $e) {
            self::assertStringContainsString('Site de démonstration : 3 exemplaire(s) au plus par période de 24 heures', $e->getMessage());
        }
        self::assertSame(0, $this->em()->getRepository(Order::class)->count([]));
    }

    #[Test]
    public function laValidationAccepteExactementLeQuota(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);

        $commande = $this->commander($cliente, [[$a, 2], [$b, 1]]);

        self::assertSame('pending_payment', $commande->getStatus()->value);
    }

    #[Test]
    public function laValidationCompteLesExemplairesDejaPayesDansLaFenetre(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        self::assertSame(PaymentOutcome::Paid, $this->payer($this->enAttente($cliente, $a, 2)));

        try {
            $this->commander($cliente, [[$b, 2]]);
            self::fail('CommandeException attendue : 2 déjà payés + 2 dépassent 3.');
        } catch (CommandeException) {
            self::addToAssertionCount(1);
        }

        $commande = $this->commander($cliente, [[$b, 1]]);
        self::assertSame('pending_payment', $commande->getStatus()->value, '2 payés + 1 = 3 : accepté.');
    }

    #[Test]
    public function auPaiementLeQuotaCouvreDeuxCommandesEnAttenteCreeesAvantToutPaiement(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $premiere = $this->enAttente($cliente, $a, 2);
        $seconde = $this->enAttente($cliente, $b, 2);

        self::assertSame(PaymentOutcome::Paid, $this->payer($premiere));
        self::assertSame(PaymentOutcome::QuotaExceeded, $this->payer($seconde));

        self::assertSame('paid', $this->statut($premiere));
        self::assertSame('pending_payment', $this->statut($seconde), 'La commande refusée reste en attente (payable plus tard).');
        self::assertSame(3, $this->stock($a));
        self::assertSame(5, $this->stock($b), 'Aucun décrément pour la commande refusée.');
    }

    #[Test]
    public function laFenetreEstGlissanteSurVingtQuatreHeures(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $premiere = $this->enAttente($cliente, $a, 2);
        $seconde = $this->enAttente($cliente, $b, 2);
        self::assertSame(PaymentOutcome::Paid, $this->payer($premiere));

        static::mockTime('2026-06-02 09:59:00'); // 23 h 59 plus tard
        self::assertSame(PaymentOutcome::QuotaExceeded, $this->payer($seconde));

        static::mockTime('2026-06-02 10:01:00'); // 24 h 01 plus tard
        self::assertSame(PaymentOutcome::Paid, $this->payer($seconde));
        self::assertSame('paid', $this->statut($seconde));
    }

    #[Test]
    public function lesComptesSontIndependants(): void
    {
        $premiere = UserFactory::createOne();
        $seconde = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 10]);
        self::assertSame(PaymentOutcome::Paid, $this->payer($this->enAttente($premiere, $a, 2)));
        self::assertSame(PaymentOutcome::Paid, $this->payer($this->enAttente($premiere, $b, 1)));

        self::assertSame(PaymentOutcome::Paid, $this->payer($this->enAttente($seconde, $a, 2)), 'Le quota de l’autre compte ne compte pas.');
    }

    #[Test]
    public function lesCommandesRembourseesComptentToujoursDansLeQuota(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $payee = $this->enAttente($cliente, $a, 2);
        self::assertSame(PaymentOutcome::Paid, $this->payer($payee));
        $this->em()->getConnection()->executeStatement("UPDATE customer_order SET status = 'refunded' WHERE id = :id", ['id' => $payee->getId()->toBinary()]);

        self::assertSame(PaymentOutcome::QuotaExceeded, $this->payer($this->enAttente($cliente, $b, 2)));
    }

    #[Test]
    public function uneCommandeJamaisPayeeOuDeDemoNeCompteJamais(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 5]);
        OrderFactory::new()->avecLignes([[$a, 2]])->payee()->create(['user' => $cliente]); // démo : sans date de paiement
        $this->enAttente($cliente, $a, 2);

        self::assertSame(0, self::getContainer()->get(QuotaDemoService::class)->compterExemplairesPayes($cliente->getId()));
    }

    #[Test]
    public function unQuotaAZeroDesactiveLeControle(): void
    {
        $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $_SERVER['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = '0';
        self::ensureKernelShutdown();
        self::bootKernel();
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['stock' => 20]);

        self::assertSame(PaymentOutcome::Paid, $this->payer($this->enAttente($cliente, $a, 10)));
    }
}
