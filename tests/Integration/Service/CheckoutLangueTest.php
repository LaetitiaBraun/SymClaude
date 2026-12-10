<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Order;
use App\Enum\Langue;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\QuotaDemoService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Langue de la commande (ADR 0010 § 2) : posée à la création depuis la langue de la requête, snapshot des lignes
 * dans cette langue, persistance (`refresh()`), empreinte du panier indépendante de la langue.
 */
#[CoversClass(CheckoutService::class)]
final class CheckoutLangueTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;
    private RequestStack $requestStack;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($session);
        $requete->cookies->set($session->getName(), 'abc');
        $this->requestStack = new RequestStack();
        $this->requestStack->push($requete);
    }

    private function panier(): CartService
    {
        return new CartService($this->requestStack, self::getContainer()->get(ProductRepository::class));
    }

    private function service(CartService $panier, string $locale): CheckoutService
    {
        $traducteur = self::getContainer()->get('translator');
        $traducteur->setLocale($locale);

        return new CheckoutService($panier, self::getContainer()->get(QuotaDemoService::class), $this->em, self::getContainer()->get('state_machine.order_process'), $traducteur);
    }

    /**
     * @return iterable<string, array{string, Langue, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['fr', Langue::Francais, 'Grand queue'];
        yield 'en' => ['en', Langue::Anglais, 'Concert grand'];
        yield 'ja' => ['ja', Langue::Japonais, 'コンサートグランド'];
    }

    #[Test]
    #[DataProvider('langues')]
    public function laCommandePrendLaLangueDeLaRequeteEtCopieLeNomDansCetteLangue(string $locale, Langue $attendue, string $nom): void
    {
        $cliente = UserFactory::createOne();
        $piano = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => 'Grand queue',
            'nameEn' => 'Concert grand',
            'nameJa' => 'コンサートグランド',
            'stock' => 3,
        ]);
        $panier = $this->panier();
        $panier->add($piano, 1);

        $commande = $this->service($panier, $locale)->passerCommande($cliente, $panier->getEmpreinte());

        self::assertSame($attendue, $commande->getLocale());
        self::assertSame($nom, $commande->getItems()->first()->getProductName());

        // Relecture depuis la base : la langue et le snapshot survivent à `refresh()` (ADR 0005).
        $this->em->refresh($commande);
        self::assertSame($attendue, $commande->getLocale());
        $this->em->clear();
        $relue = $this->em->find(Order::class, $commande->getId());
        self::assertSame($attendue, $relue->getLocale());
        self::assertSame($nom, $relue->getItems()->first()->getProductName());
    }

    #[Test]
    public function leSnapshotRepliSurLeFrancaisSansTraduction(): void
    {
        $cliente = UserFactory::createOne();
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Sans traduction', 'stock' => 3]);
        $panier = $this->panier();
        $panier->add($piano, 1);

        $commande = $this->service($panier, 'ja')->passerCommande($cliente, $panier->getEmpreinte());

        self::assertSame(Langue::Japonais, $commande->getLocale());
        self::assertSame('Sans traduction', $commande->getItems()->first()->getProductName());
    }

    #[Test]
    public function uneLocaleInconnueDonneLeFrancais(): void
    {
        $cliente = UserFactory::createOne();
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'stock' => 3]);
        $panier = $this->panier();
        $panier->add($piano, 1);

        $commande = $this->service($panier, 'de')->passerCommande($cliente, $panier->getEmpreinte());

        self::assertSame(Langue::Francais, $commande->getLocale());
    }

    #[Test]
    public function lEmpreinteDuPanierNeDependPasDeLaLangue(): void
    {
        $piano = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => 'Grand queue',
            'nameEn' => 'Concert grand',
            'nameJa' => 'コンサートグランド',
            'stock' => 3,
        ]);
        $panier = $this->panier();
        $panier->add($piano, 2);

        $empreinteFr = $panier->getEmpreinte();
        self::getContainer()->get('translator')->setLocale('ja');
        $empreinteJa = $this->panier()->getEmpreinte();

        self::assertSame($empreinteFr, $empreinteJa, 'Changer de langue entre le récapitulatif et la validation ne casse pas l\'empreinte.');

        // Et la validation réussit : récapitulatif vu en français, validation depuis la page japonaise.
        $commande = $this->service($this->panier(), 'ja')->passerCommande(UserFactory::createOne(), $empreinteFr);
        self::assertSame(Langue::Japonais, $commande->getLocale());
    }
}
