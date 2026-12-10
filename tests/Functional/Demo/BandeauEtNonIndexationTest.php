<?php

declare(strict_types=1);

namespace App\Tests\Functional\Demo;

use App\EventSubscriber\NonIndexationDemoSubscriber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mode démonstration (DEMO_BANDEAU=1, valeur de `.env`) : bandeau sur toutes les pages publiques et non-indexation.
 */
#[CoversClass(NonIndexationDemoSubscriber::class)]
final class BandeauEtNonIndexationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesPubliques(): iterable
    {
        yield 'catalogue' => ['/'];
        yield 'connexion' => ['/connexion'];
        yield 'inscription' => ['/inscription'];
        yield 'panier' => ['/panier'];
    }

    #[Test]
    #[DataProvider('pagesPubliques')]
    public function lesPagesAffichentLeBandeauEtDemandentLaNonIndexation(string $chemin): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $chemin, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSame('noindex, nofollow', $client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertSelectorTextContains('.demo-banner', 'Site de démonstration : aucun paiement réel, aucune livraison.');
        self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    #[Test]
    public function leBandeauPrecedeLEnTete(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertCount(1, $crawler->filter('.demo-banner'));
        $html = (string) $client->getResponse()->getContent();
        self::assertLessThan((int) strpos($html, 'site-header'), (int) strpos($html, 'demo-banner'));
    }
}
