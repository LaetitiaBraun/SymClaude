<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Exception\PanierException;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Choix : test d'intégration (KernelTestCase + base app_test + Foundry) plutôt qu'unitaire, car la
 * logique de nettoyage dépend du vrai chargement des produits (UUID binaires, jointure catégorie).
 * La session est une vraie Session sur MockArraySessionStorage, placée dans une RequestStack construite à la main.
 */
#[CoversClass(CartService::class)]
final class CartServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private RequestStack $requestStack;
    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->ouvrirRequete(avecSessionPrecedente: true);
    }

    /**
     * Simule une requête avec (ou sans) cookie de session précédent.
     */
    private function ouvrirRequete(bool $avecSessionPrecedente): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        if ($avecSessionPrecedente) {
            $requete->cookies->set($this->session->getName(), 'abc');
        }
        $this->requestStack = new RequestStack();
        $this->requestStack->push($requete);
    }

    private function panier(?ProductRepository $depot = null): CartService
    {
        // Plafond par ligne relevé : les tests historiques portent sur le stock ; le plafond de la démo a ses tests dédiés.
        return new CartService($this->requestStack, $depot ?? self::getContainer()->get(ProductRepository::class), 50);
    }

    private function panierDeLaDemo(): CartService
    {
        return new CartService($this->requestStack, self::getContainer()->get(ProductRepository::class));
    }

    private function enSession(): mixed
    {
        return $this->session->get('panier');
    }

    #[Test]
    public function ajouterUnProduitInactifLeveUneException(): void
    {
        $produit = ProductFactory::createOne(['active' => false, 'stock' => 3]);

        $this->expectException(PanierException::class);
        $this->panier()->add($produit);
    }

    #[Test]
    public function ajouterUnProduitSansStockLeveUneException(): void
    {
        $produit = ProductFactory::createOne(['stock' => 0]);

        $this->expectException(PanierException::class);
        $this->panier()->add($produit);
    }

    #[Test]
    public function ajouterUneQuantiteInferieureAUnLeveUneException(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);

        $this->expectException(PanierException::class);
        $this->panier()->add($produit, 0);
    }

    #[Test]
    public function ajouterPlafonneLaQuantiteAuStockEtRenvoieLaQuantiteReellementAjoutee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $panier = $this->panier();

        self::assertSame(2, $panier->add($produit, 2), 'Deux exemplaires doivent être ajoutés.');
        self::assertSame(1, $panier->add($produit, 5), 'Seul le dernier exemplaire disponible doit être ajouté.');
        self::assertSame(0, $panier->add($produit, 1), "Plafond atteint : rien n'est ajouté, la valeur de retour est 0.");
        self::assertSame(3, $panier->getItemCount(), 'Le panier ne peut pas dépasser le stock.');
    }

    #[Test]
    public function setQuantityFixeLaQuantitePlafonneeAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $panier = $this->panier();
        $panier->add($produit);

        $panier->setQuantity($produit->getId()->toRfc4122(), 3);
        self::assertSame(3, $panier->getItemCount());

        $panier->setQuantity($produit->getId()->toRfc4122(), 99);
        self::assertSame(4, $panier->getItemCount(), 'La quantité doit être plafonnée au stock.');
    }

    #[Test]
    public function setQuantityAZeroOuNegatifRetireLaLigne(): void
    {
        $a = ProductFactory::createOne(['stock' => 4]);
        $b = ProductFactory::createOne(['stock' => 4]);
        $panier = $this->panier();
        $panier->add($a);
        $panier->add($b);

        $panier->setQuantity($a->getId()->toRfc4122(), 0);
        self::assertArrayNotHasKey($a->getId()->toRfc4122(), $panier->getLines(), 'Quantité 0 : la ligne disparaît.');

        $panier->setQuantity($b->getId()->toRfc4122(), -3);
        self::assertSame([], $panier->getLines(), 'Quantité négative : la ligne disparaît.');
        self::assertNull($this->enSession(), 'Un panier vide ne laisse pas de clé en session.');
    }

    #[Test]
    public function setQuantityIgnoreUnIdentifiantInconnuOuMalForme(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $panier = $this->panier();
        $panier->add($produit);

        $panier->setQuantity('pas-un-uuid', 2);
        $panier->setQuantity((string) Uuid::v7(), 2);

        self::assertSame(1, $panier->getItemCount(), 'Les identifiants invalides ou inconnus ne modifient rien.');
        self::assertCount(1, $panier->getLines());
    }

    #[Test]
    public function removeEtClearVidentLePanier(): void
    {
        $a = ProductFactory::createOne(['stock' => 4]);
        $b = ProductFactory::createOne(['stock' => 4]);
        $panier = $this->panier();
        $panier->add($a);
        $panier->add($b, 2);

        $panier->remove($a->getId()->toRfc4122());
        $panier->remove('mal-forme');
        self::assertSame(2, $panier->getItemCount(), 'Seule la ligne visée est retirée.');

        $panier->clear();
        self::assertSame(0, $panier->getItemCount());
        self::assertNull($this->enSession(), 'clear() supprime la clé de session.');
    }

    #[Test]
    public function unProduitDevenuInactifEstRetireDeLaSession(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $this->panier()->add($produit);

        $produit->setActive(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame([], $this->panier()->getLines(), 'Un produit inactif ne doit plus figurer au panier.');
        self::assertNull($this->enSession(), 'La session doit être nettoyée.');
    }

    #[Test]
    public function unProduitSupprimeEstRetireDeLaSession(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        $this->panier()->add($produit);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($produit);
        $em->flush();

        self::assertSame([], $this->panier()->getLines(), 'Un produit supprimé ne doit plus figurer au panier.');
        self::assertNull($this->enSession());
    }

    #[Test]
    public function unStockReduitRameneLaQuantiteAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->panier()->add($produit, 4);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Le stock n'est plus modifiable par l'ORM (`updatable: false`) : UPDATE SQL puis relecture.
        $em->getConnection()->executeStatement('UPDATE product SET stock = :stock WHERE id = :id', ['stock' => 2, 'id' => $produit->getId()], ['id' => UuidType::NAME]);
        $em->refresh($produit);

        $panier = $this->panier();
        self::assertSame(2, $panier->getItemCount(), 'La quantité doit être ramenée au stock.');
        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->enSession(), 'La session doit refléter la quantité corrigée.');
    }

    #[Test]
    public function unStockEpuiseRetireLaLigne(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->panier()->add($produit, 2);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Le stock n'est plus modifiable par l'ORM (`updatable: false`) : UPDATE SQL puis relecture.
        $em->getConnection()->executeStatement('UPDATE product SET stock = :stock WHERE id = :id', ['stock' => 0, 'id' => $produit->getId()], ['id' => UuidType::NAME]);
        $em->refresh($produit);

        self::assertSame([], $this->panier()->getLines());
    }

    #[Test]
    public function lesClesMalFormeesEtValeursNonEntieresDeLaSessionSontIgnorees(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $autre = ProductFactory::createOne(['stock' => 5]);
        $this->session->set('panier', [
            $produit->getId()->toRfc4122() => 2,
            'pas-un-uuid' => 3,
            $autre->getId()->toRfc4122() => '2',
            (string) Uuid::v7() => 1.5,
        ]);

        $panier = $this->panier();

        self::assertSame([$produit->getId()->toRfc4122()], array_keys($panier->getLines()), 'Seule la ligne valide doit subsister.');
        self::assertSame(2, $panier->getItemCount());
        // Observation : les entrées invalides restent en session tant qu'aucune écriture n'a lieu (rawCart() les
        // filtre à la lecture, donc getLines() ne détecte aucun changement et ne réécrit pas). Sans effet fonctionnel.
    }

    #[Test]
    public function uneSessionQuiNEstPasUnTableauEstTraiteeCommeUnPanierVide(): void
    {
        $this->session->set('panier', 'n-importe-quoi');

        self::assertSame([], $this->panier()->getLines());
    }

    #[Test]
    public function leTotalEtLeNombreDArticlesSontExactsEnCentimes(): void
    {
        $a = ProductFactory::createOne(['priceInCents' => 1_890_000, 'stock' => 5]);
        $b = ProductFactory::createOne(['priceInCents' => 5_490_000, 'stock' => 5]);
        $panier = $this->panier();
        $panier->add($a);
        $panier->add($b, 2);

        self::assertSame(12_870_000, $panier->getTotalInCents(), '1 890 000 + 2 x 5 490 000 = 12 870 000 centimes.');
        self::assertSame(3, $panier->getItemCount());
    }

    #[Test]
    public function lePanierVideADesTotauxEntiersNuls(): void
    {
        $panier = $this->panier();

        self::assertSame(0, $panier->getTotalInCents());
        self::assertSame(0, $panier->getItemCount());
    }

    #[Test]
    public function lesProduitsDuPanierSontChargesParUnSeulAppelAuDepot(): void
    {
        $produits = ProductFactory::createMany(3, ['stock' => 5]);
        $panier = $this->panier();
        foreach ($produits as $produit) {
            $panier->add($produit);
        }

        // Limite assumée : on compte les appels au dépôt (dont l'implémentation est une unique requête
        // avec jointure sur la catégorie), pas les requêtes SQL elles-mêmes.
        $reel = self::getContainer()->get(ProductRepository::class);
        $espion = $this->getMockBuilder(ProductRepository::class)->disableOriginalConstructor()->onlyMethods(['findActiveByIds'])->getMock();
        $espion->expects(self::once())->method('findActiveByIds')->willReturnCallback($reel->findActiveByIds(...));

        $nouveau = $this->panier($espion);
        $nouveau->getLines();
        $nouveau->getTotalInCents();
        $nouveau->getItemCount();

        self::assertCount(3, $nouveau->getLines());
    }

    #[Test]
    public function lireLePanierNeDemarrePasDeSessionSansSessionPrecedente(): void
    {
        $this->ouvrirRequete(avecSessionPrecedente: false);
        $panier = $this->panier();

        self::assertSame([], $panier->getLines());
        self::assertSame(0, $panier->getItemCount());
        $panier->remove((string) Uuid::v7());
        $panier->clear();

        self::assertFalse($this->session->isStarted(), 'Lire ou vider un panier inexistant ne doit pas démarrer de session.');
    }

    #[Test]
    public function ajouterCreeLaSessionQuandElleNExistePasEncore(): void
    {
        $this->ouvrirRequete(avecSessionPrecedente: false);
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->panier()->add($produit);

        self::assertTrue($this->session->isStarted(), 'add() doit démarrer la session.');
        self::assertSame([$produit->getId()->toRfc4122() => 1], $this->enSession());
    }

    #[Test]
    public function lePlafondParDefautEstDeDeuxExemplairesParLigne(): void
    {
        self::assertSame(2, self::getContainer()->getParameter('app.panier.quantite_max_par_ligne'));
        self::assertSame(2, self::getContainer()->get(CartService::class)->getQuantiteMaxParLigne());
    }

    #[Test]
    public function addEtSetQuantityPlafonnentLaLigneAuMaximeDeLaDemoMemeAvecUnGrosStock(): void
    {
        $produit = ProductFactory::createOne(['active' => true, 'stock' => 10]);
        $id = $produit->getId()->toRfc4122();
        $panier = $this->panierDeLaDemo();

        self::assertSame(2, $panier->add($produit, 5), 'Seuls 2 exemplaires sont ajoutés.');
        self::assertSame(0, $panier->add($produit), 'Plafond atteint : rien n\'est ajouté.');
        self::assertSame(2, $panier->getLines()[$id]->quantity);

        $panier->setQuantity($id, 9);
        self::assertSame(2, $panier->getLines()[$id]->quantity);
    }

    #[Test]
    public function uneSessionDepassantLePlafondEstRamenee(): void
    {
        $produit = ProductFactory::createOne(['active' => true, 'stock' => 10]);
        $id = $produit->getId()->toRfc4122();
        $this->session->set('panier', [$id => 7]);

        self::assertSame(2, $this->panierDeLaDemo()->getLines()[$id]->quantity);
        self::assertSame([$id => 2], $this->enSession());
    }
}
