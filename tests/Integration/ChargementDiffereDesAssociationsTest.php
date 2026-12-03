<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : initialisation des objets paresseux (lazy ghosts natifs PHP 8.4)
 * créés par Doctrine pour les associations chargées en différé.
 *
 * Doctrine crée un fantôme dont l'identifiant (objet Uuid) est déjà renseigné ;
 * à l'initialisation, l'hydratation réécrit l'identifiant avec une nouvelle
 * instance de Uuid. Si la propriété `$id` est `readonly`, `ReadonlyAccessor`
 * compare les deux objets par identité (`!==`) et lève
 * « Attempting to change readonly property ...::$id ».
 *
 * Chaque test vide l'EntityManager (`clear()`) pour forcer un vrai chargement
 * en différé, sans passer par la carte d'identité.
 */
final class ChargementDiffereDesAssociationsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function creerUtilisateur(): User
    {
        $user = new User();
        $user->setEmail('differe-'.bin2hex(random_bytes(4)).'@example.test');
        $user->setPassword('hash-factice');
        $this->em->persist($user);

        return $user;
    }

    private function creerProduit(): Product
    {
        $categorie = new Category();
        $categorie->setName('Pianos à queue');
        $this->em->persist($categorie);

        $produit = new Product();
        $produit->setName('Piano de test');
        $produit->setPriceInCents(1_500_000);
        $produit->setStock(2);
        $produit->setCategory($categorie);
        $this->em->persist($produit);

        return $produit;
    }

    /**
     * Enregistre puis vide l'EntityManager : les entités rechargées ensuite
     * auront leurs associations sous forme de fantômes non initialisés.
     */
    private function enregistrerEtOublier(): void
    {
        $this->em->flush();
        $this->em->clear();
    }

    #[Test]
    public function laCategorieDUnProduitSeChargeEnDiffere(): void
    {
        $id = $this->creerProduit()->getId();
        $this->enregistrerEtOublier();

        $produit = $this->em->find(Product::class, $id);
        self::assertNotNull($produit);
        $categorie = $produit->getCategory();
        self::assertNotNull($categorie);
        self::assertTrue($this->em->getUnitOfWork()->isUninitializedObject($categorie), 'La catégorie doit être un fantôme non initialisé.');

        // Initialisation du fantôme : ne doit pas lever d'exception.
        self::assertSame('Pianos à queue', $categorie->getName());
        self::assertFalse($this->em->getUnitOfWork()->isUninitializedObject($categorie));
    }

    #[Test]
    public function lUtilisateurDUneDemandeDeReinitialisationSeChargeEnDiffere(): void
    {
        $user = $this->creerUtilisateur();
        $email = $user->getEmail();
        $demande = new ResetPasswordRequest($user, new \DateTimeImmutable('+1 hour'), 'selecteur-test-01', 'jeton-hache');
        $this->em->persist($demande);
        $idDemande = $demande->getId();
        $this->enregistrerEtOublier();

        $demande = $this->em->find(ResetPasswordRequest::class, $idDemande);
        self::assertNotNull($demande);
        $utilisateur = $demande->getUser();
        self::assertTrue($this->em->getUnitOfWork()->isUninitializedObject($utilisateur));

        // Scénario de la réinitialisation : modification puis enregistrement.
        $utilisateur->setPassword('nouveau-hash');
        $this->em->flush();
        $this->em->clear();

        $recharge = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNotNull($recharge);
        self::assertSame('nouveau-hash', $recharge->getPassword());
    }

    #[Test]
    public function laCommandeEtLeProduitDUneLigneSeChargentEnDiffere(): void
    {
        $user = $this->creerUtilisateur();
        $produit = $this->creerProduit();
        $commande = new Order($user);
        $ligne = $commande->addItem($produit, 1);
        $this->em->persist($commande);
        $idLigne = $ligne->getId();
        $this->enregistrerEtOublier();

        $ligne = $this->em->find(OrderItem::class, $idLigne);
        self::assertNotNull($ligne);

        // OrderItem.order puis Order.user : deux niveaux de fantômes.
        self::assertSame($user->getEmail(), $ligne->getOrder()->getUser()->getEmail());
        self::assertSame('Piano de test', $ligne->getProduct()?->getName());
    }

    #[Test]
    public function uneReferenceObtenueParGetReferenceSInitialise(): void
    {
        $id = $this->creerUtilisateur()->getId();
        $email = $this->em->find(User::class, $id)?->getEmail();
        $this->enregistrerEtOublier();

        $reference = $this->em->getReference(User::class, Uuid::fromString((string) $id));
        self::assertNotNull($reference);
        self::assertSame($email, $reference->getEmail());
        self::assertTrue($id->equals($reference->getId()));
    }
}
