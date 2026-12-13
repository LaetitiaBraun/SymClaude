<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commande;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\MotifAnnulation;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Chronologie de la page de détail d'une commande (ADR 0012 § 5), dans les trois langues.
 * Toutes les dates du workflow sont celles de l'horloge simulée : commande le 10 décembre 2026,
 * livraison estimée 5 jours après l'expédition, soit le 15.
 */
final class ChronologieDeLaCommandeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string, string, string}> préfixe, locale, date de la commande, date de livraison
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['', 'fr', '10 déc. 2026', '15 déc. 2026'];
        yield 'en' => ['/en', 'en', '10 Dec 2026', '15 Dec 2026'];
        yield 'ja' => ['/ja', 'ja', '2026/12/10', '2026/12/15'];
    }

    private function fabrique(): OrderFactory
    {
        return OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]]);
    }

    /**
     * @param array<string, mixed> $parametres
     */
    private function sql(string $requete, Order $commande, array $parametres = []): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement($requete, ['id' => $commande->getId()->toBinary()] + $parametres);
        // La requête SQL contourne l'ORM : on vide l'unité de travail pour que la page relise la base.
        $em->clear();
    }

    /**
     * @return array{string, Crawler}
     */
    private function chronologie(string $prefixe, User $cliente, Order $commande): array
    {
        $client = self::getClient();
        self::assertInstanceOf(KernelBrowser::class, $client);
        $client->loginUser($cliente);
        $crawler = $client->request('GET', $prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $liste = $crawler->filter('ol.timeline');
        self::assertCount(1, $liste, 'La chronologie doit être une liste ordonnée.');

        return [$liste->text(), $liste];
    }

    private function trad(string $cle, string $locale): string
    {
        $texte = static::getContainer()->get(TranslatorInterface::class)->trans($cle, [], 'messages', $locale);
        self::assertNotSame($cle, $texte, \sprintf('La clé « %s » doit être traduite en « %s ».', $cle, $locale));

        return $texte;
    }

    #[Test]
    #[DataProvider('langues')]
    public function uneCommandePayeeMontreLaPassationEtLePaiement(string $prefixe, string $locale, string $dateCommande, string $dateLivraison): void
    {
        static::createClient();
        Clock::set(new MockClock('2026-12-10 12:00:00 UTC'));
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->payee()->create(['user' => $cliente]);
        // La fabrique joue `pay` sans effets : la date de paiement réel n'est pas posée, on la fixe.
        $this->sql('UPDATE customer_order SET paid_at = \'2026-12-10 12:00:00\' WHERE id = :id', $commande);

        [$texte, $liste] = $this->chronologie($prefixe, $cliente, $commande);

        self::assertCount(2, $liste->filter('li'), 'Deux lignes : passée et payée.');
        self::assertCount(2, $liste->filter('time[datetime="2026-12-10"]'), 'Chaque date est dans un <time datetime>.');
        self::assertSame(2, substr_count($texte, $dateCommande), 'La date est formatée selon la langue.');
        self::assertStringNotContainsString('PN-', $texte, 'Pas d\'expédition pour une commande payée.');
        self::assertStringNotContainsString($dateLivraison, $texte, 'Pas de livraison estimée avant l\'expédition.');
        unset($locale);
    }

    #[Test]
    #[DataProvider('langues')]
    public function uneCommandeExpedieeMontreTransporteurSuiviEtLivraisonEstimee(string $prefixe, string $locale, string $dateCommande, string $dateLivraison): void
    {
        static::createClient();
        Clock::set(new MockClock('2026-12-10 12:00:00 UTC'));
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->expediee()->create(['user' => $cliente]);
        $this->sql('UPDATE customer_order SET paid_at = \'2026-12-10 12:00:00\' WHERE id = :id', $commande);
        $suivi = (string) $commande->getTrackingNumber();

        [$texte, $liste] = $this->chronologie($prefixe, $cliente, $commande);

        self::assertCount(3, $liste->filter('li'), 'Passée, payée, expédiée.');
        self::assertStringContainsString($this->trad('commande.transporteur.pianissimo', $locale), $texte, 'Transporteur traduit.');
        self::assertStringContainsString($suivi, $texte, 'Numéro de suivi affiché.');
        self::assertSame($suivi, $liste->filter('strong')->text(), 'Le numéro de suivi est mis en valeur.');
        self::assertStringContainsString($dateLivraison, $texte, 'Livraison estimée = expédition + 5 jours.');
        self::assertCount(1, $liste->filter('time[datetime="2026-12-15"]'), 'La date de livraison est dans un <time datetime>.');
    }

    #[Test]
    #[DataProvider('langues')]
    public function uneCommandeRembourseeMontreLaReference(string $prefixe, string $locale, string $dateCommande, string $dateLivraison): void
    {
        static::createClient();
        Clock::set(new MockClock('2026-12-10 12:00:00 UTC'));
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->remboursee()->create(['user' => $cliente]);
        $reference = (string) $commande->getRefundReference();
        self::assertNotSame('', $reference);

        [$texte] = $this->chronologie($prefixe, $cliente, $commande);

        self::assertStringContainsString($reference, $texte, 'Référence du remboursement affichée.');
        self::assertSame(1, substr_count($texte, $reference), 'La référence apparaît une seule fois.');
        unset($locale, $dateCommande, $dateLivraison);
    }

    /**
     * @return iterable<string, array{string, string, MotifAnnulation}>
     */
    public static function motifsParLangue(): iterable
    {
        foreach (['' => 'fr', '/en' => 'en', '/ja' => 'ja'] as $prefixe => $locale) {
            foreach (MotifAnnulation::cases() as $motif) {
                yield $locale.' '.$motif->value => [$prefixe, $locale, $motif];
            }
        }
    }

    #[Test]
    #[DataProvider('motifsParLangue')]
    public function uneCommandeAnnuleeMontreLeMotifTraduit(string $prefixe, string $locale, MotifAnnulation $motif): void
    {
        static::createClient();
        Clock::set(new MockClock('2026-12-10 12:00:00 UTC'));
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->annulee($motif)->create(['user' => $cliente]);

        [$texte, $liste] = $this->chronologie($prefixe, $cliente, $commande);

        self::assertCount(2, $liste->filter('li'), 'Passée et annulée.');
        self::assertStringContainsString($this->trad('commande.motif_annulation.'.$motif->value, $locale), $texte, 'Motif traduit.');
    }

    #[Test]
    public function uneCommandeAncienneAuxDatesNullesOmetLesLignesSansErreur(): void
    {
        static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->enAttenteDePaiement()->create(['user' => $cliente]);
        // Commandes antérieures à la migration : états de fin sans aucune des nouvelles données.
        foreach (['shipped', 'refunded', 'cancelled'] as $statut) {
            $this->sql(
                'UPDATE customer_order SET status = :statut, paid_at = NULL, shipped_at = NULL, carrier = NULL, tracking_number = NULL, refunded_at = NULL, refund_reference = NULL, cancelled_at = NULL, cancellation_reason = NULL WHERE id = :id',
                $commande,
                ['statut' => $statut],
            );

            [, $liste] = $this->chronologie('', $cliente, $commande);

            self::assertCount(1, $liste->filter('li'), \sprintf('État « %s » sans dates : seule la passation est affichée.', $statut));
        }
    }

    #[Test]
    public function lesValeursSaisiesRestentEchappeesDansLaChronologie(): void
    {
        static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->remboursee()->create(['user' => $cliente]);
        $this->sql(
            'UPDATE customer_order SET status = \'shipped\', shipped_at = NOW(), carrier = \'pianissimo\', tracking_number = :suivi, refund_reference = :ref WHERE id = :id',
            $commande,
            ['suivi' => '<b>PN-1</b>', 'ref' => '<b>RB-1</b>'],
        );

        [$texte, $liste] = $this->chronologie('', $cliente, $commande);

        self::assertCount(0, $liste->filter('b'), 'Aucune balise injectée par les valeurs saisies.');
        self::assertStringContainsString('<b>PN-1</b>', $texte, 'Le numéro de suivi est affiché tel quel, échappé.');

        $this->sql('UPDATE customer_order SET status = \'refunded\' WHERE id = :id', $commande);
        [$texte, $liste] = $this->chronologie('', $cliente, $commande);
        self::assertCount(0, $liste->filter('b'), 'Aucune balise injectée par la référence de remboursement.');
        self::assertStringContainsString('<b>RB-1</b>', $texte, 'La référence est affichée telle quelle, échappée.');
    }

    #[Test]
    public function leNumeroDeSuiviNEstPasDansLaListeDesCommandes(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = $this->fabrique()->expediee()->create(['user' => $cliente]);
        $client->loginUser($cliente);

        $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $commande->getTrackingNumber(), (string) $client->getResponse()->getContent(), 'Le suivi n\'est visible que sur le détail.');
    }
}
