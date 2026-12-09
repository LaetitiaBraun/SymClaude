<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(OrderStatus::class)]
final class OrderStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function libelles(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, 'Panier'];
        yield 'pending_payment' => [OrderStatus::PendingPayment, 'En attente de paiement'];
        yield 'paid' => [OrderStatus::Paid, 'Payée'];
        yield 'shipped' => [OrderStatus::Shipped, 'Expédiée'];
        yield 'cancelled' => [OrderStatus::Cancelled, 'Annulée'];
        yield 'refunded' => [OrderStatus::Refunded, 'Remboursée'];
    }

    /** Traducteur réel, alimenté par le fichier français du projet (domaine `messages`, ICU). */
    private static function traducteur(): Translator
    {
        $traducteur = new Translator('fr');
        $traducteur->addLoader('yaml', new YamlFileLoader());
        $traducteur->addResource('yaml', \dirname(__DIR__, 3).'/translations/messages+intl-icu.fr.yaml', 'fr', 'messages+intl-icu');

        return $traducteur;
    }

    #[Test]
    #[DataProvider('libelles')]
    public function chaqueEtatAUnLibelleFrancais(OrderStatus $etat, string $attendu): void
    {
        self::assertSame($attendu, $etat->trans(self::traducteur()), \sprintf('Libellé inattendu pour « %s ».', $etat->value));
    }

    #[Test]
    public function tousLesEtatsSontCouvertsParLeFournisseurDeLibelles(): void
    {
        $couverts = array_map(static fn (array $cas): OrderStatus => $cas[0], iterator_to_array(self::libelles(), false));

        self::assertCount(\count(OrderStatus::cases()), $couverts, 'Chaque état de l\'enum doit avoir un libellé testé.');
    }

    #[Test]
    public function lesLibellesSontTousDistincts(): void
    {
        $traducteur = self::traducteur();
        $libelles = array_map(static fn (OrderStatus $e): string => $e->trans($traducteur), OrderStatus::cases());

        self::assertSame($libelles, array_unique($libelles), 'Deux états ne doivent pas partager le même libellé.');
    }
}
