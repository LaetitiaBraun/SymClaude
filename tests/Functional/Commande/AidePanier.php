<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commande;

use App\Entity\Order;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Outils communs aux tests de commande. À utiliser dans une classe qui emploie aussi
 * `InteractsWithLiveComponents` (remplissage du panier par la vraie LiveAction, donc par la vraie session).
 */
trait AidePanier
{
    /**
     * Ajoute `$quantite` exemplaires au panier du client, par l'action « add » du composant Live.
     */
    private function remplirPanier(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        for ($i = 0; $i < $quantite; ++$i) {
            $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client)->call('add');
        }
    }

    private function nombreDeCommandes(): int
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count([]);
    }

    /**
     * Compte les articles affichés par le compteur d'en-tête sur la page courante du client.
     */
    private function compteurDuPanier(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/panier');

        return trim($crawler->filter('.nav-cart__count')->first()->text());
    }
}
