<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

/**
 * Outils communs aux tests fonctionnels du back-office. Les lectures de l'état passent par SQL direct :
 * elles ne dépendent pas du cache de l'EntityManager du test.
 */
trait AideAdministration
{
    private static function connexionSql(): Connection
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function connecterAdministrateur(KernelBrowser $client, ?User $admin = null): User
    {
        $admin ??= UserFactory::new()->admin()->create(['email' => 'admin-'.bin2hex(random_bytes(5)).'@example.com']);
        $client->loginUser($admin);

        return $admin;
    }

    private function statutDe(Order $commande): string
    {
        return (string) self::connexionSql()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function stockDe(Product $produit): int
    {
        return (int) self::connexionSql()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    /** @return list<string> */
    private function rolesDe(User $compte): array
    {
        return json_decode((string) self::connexionSql()->fetchOne('SELECT roles FROM app_user WHERE id = :id', ['id' => $compte->getId()->toBinary()]), true, 512, \JSON_THROW_ON_ERROR);
    }

    private function estVerifie(User $compte): bool
    {
        return (bool) self::connexionSql()->fetchOne('SELECT is_verified FROM app_user WHERE id = :id', ['id' => $compte->getId()->toBinary()]);
    }

    private function nombreDeCategories(): int
    {
        return (int) self::connexionSql()->fetchOne('SELECT COUNT(*) FROM category');
    }

    private function existeCategorie(Category $categorie): bool
    {
        return 0 !== (int) self::connexionSql()->fetchOne('SELECT COUNT(*) FROM category WHERE id = :id', ['id' => $categorie->getId()->toBinary()]);
    }

    private static function url(string $chemin, Uuid $id, string $suffixe = ''): string
    {
        return \sprintf('/admin/%s/%s%s', $chemin, $id->toRfc4122(), $suffixe);
    }

    /**
     * Lit le jeton CSRF du formulaire de la page de confirmation (GET), dans la session du client.
     */
    private function lireJeton(KernelBrowser $client, string $url): string
    {
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful('La page de confirmation doit s\'afficher : '.$url);

        return (string) $crawler->filter('input[name="_token"]')->attr('value');
    }
}
