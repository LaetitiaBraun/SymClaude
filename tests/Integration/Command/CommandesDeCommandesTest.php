<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\ExpedierCommandesDeDemoCommand;
use App\Command\ExpirerCommandesCommand;
use App\Command\PurgerEchecsMessengerCommand;
use App\Entity\Order;
use App\Enum\Langue;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Expiration des commandes en attente, expédition de démo et purge des échecs Messenger (ADR 0012 lot 4).
 */
#[CoversClass(ExpirerCommandesCommand::class)]
#[CoversClass(ExpedierCommandesDeDemoCommand::class)]
#[CoversClass(PurgerEchecsMessengerCommand::class)]
final class CommandesDeCommandesTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function lancer(string $commande, array $options = []): CommandTester
    {
        $testeur = new CommandTester((new Application(self::bootKernel()))->find($commande));
        self::assertSame(Command::SUCCESS, $testeur->execute($options), $testeur->getDisplay());

        return $testeur;
    }

    private function commande(string $etat, string $creeeLe, Langue $langue = Langue::Francais): string
    {
        self::bootKernel();
        Clock::set(new MockClock($creeeLe));
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'name' => 'Grand queue', 'nameEn' => 'Concert grand', 'stock' => 5]);
        $fabrique = OrderFactory::new(['locale' => $langue])->avecLignes([[$piano, 1]]);
        $fabrique = match ($etat) {
            'attente' => $fabrique->enAttenteDePaiement(),
            'payee' => $fabrique->payee(),
            'expediee' => $fabrique->expediee(),
            'annulee' => $fabrique->annulee(),
            default => throw new \InvalidArgumentException($etat),
        };

        return $fabrique->create(['user' => UserFactory::createOne(['email' => 'cliente'.random_int(1, 999999).'@exemple.test'])])->getId()->toRfc4122();
    }

    private function statut(string $id): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => (new \Symfony\Component\Uid\UuidV7($id))->toBinary()]);
    }

    private function colonne(string $id, string $colonne): ?string
    {
        $valeur = $this->em()->getConnection()->fetchOne('SELECT '.$colonne.' FROM customer_order WHERE id = :id', ['id' => (new \Symfony\Component\Uid\UuidV7($id))->toBinary()]);

        return false === $valeur ? null : (null === $valeur ? null : (string) $valeur);
    }

    #[Test]
    public function lExpirationRespecteLeSeuilDe24HeuresExact(): void
    {
        $assezAncienne = $this->commande('attente', '2026-12-13 08:00:00 UTC');
        $pileAuSeuil = $this->commande('attente', '2026-12-13 08:00:01 UTC');
        $recente = $this->commande('attente', '2026-12-13 20:00:00 UTC');
        $payee = $this->commande('payee', '2026-12-12 08:00:00 UTC');
        Clock::set(new MockClock('2026-12-14 08:00:01 UTC'));

        $testeur = $this->lancer('app:commandes:expirer');

        self::assertSame('cancelled', $this->statut($assezAncienne));
        self::assertSame('expiration', $this->colonne($assezAncienne, 'cancellation_reason'));
        self::assertSame('pending_payment', $this->statut($pileAuSeuil), 'Créée à 24 h moins une seconde : conservée.');
        self::assertSame('pending_payment', $this->statut($recente));
        self::assertSame('paid', $this->statut($payee), 'Une commande payée n\'est jamais touchée.');
        self::assertStringContainsString('1 commande(s) annulée(s), 0 ignorée(s)', $testeur->getDisplay());
        self::assertStringNotContainsString('@', $testeur->getDisplay());
    }

    #[Test]
    public function lExpirationEnvoieLEmailDansLaLangueDeLaCommande(): void
    {
        $this->commande('attente', '2026-12-12 08:00:00 UTC', Langue::Anglais);
        Clock::set(new MockClock('2026-12-14 08:00:00 UTC'));

        $this->lancer('app:commandes:expirer');

        self::assertEmailCount(1);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertStringContainsString('cancelled', strtolower((string) $courriel->getSubject()));
        self::assertStringContainsString('Concert grand', (string) $courriel->getHtmlBody());
    }

    #[Test]
    public function lOptionHeuresEtLeDryRunSontRespectes(): void
    {
        $id = $this->commande('attente', '2026-12-13 08:00:00 UTC');
        Clock::set(new MockClock('2026-12-13 12:00:00 UTC'));

        $testeur = $this->lancer('app:commandes:expirer', ['--heures' => '3', '--dry-run' => true]);
        self::assertStringContainsString('1 commande(s) seraient annulée(s)', $testeur->getDisplay());
        self::assertSame('pending_payment', $this->statut($id));
        self::assertEmailCount(0);

        $this->lancer('app:commandes:expirer', ['--heures' => '3']);
        self::assertSame('cancelled', $this->statut($id));

        $testeur = new CommandTester((new Application(self::bootKernel()))->find('app:commandes:expirer'));
        self::assertSame(Command::INVALID, $testeur->execute(['--heures' => '0']));
    }

    #[Test]
    public function lExpeditionDeDemoPoseLesDonneesEtEnvoieLEmail(): void
    {
        $id = $this->commande('payee', '2026-12-13 08:00:00 UTC');
        $recente = $this->commande('payee', '2026-12-13 09:50:00 UTC');
        $attente = $this->commande('attente', '2026-12-13 07:00:00 UTC');
        $expediee = $this->commande('expediee', '2026-12-13 07:00:00 UTC');
        $annulee = $this->commande('annulee', '2026-12-13 07:00:00 UTC');
        $numeroDejaPose = $this->colonne($expediee, 'tracking_number');
        Clock::set(new MockClock('2026-12-13 10:00:00 UTC'));

        $testeur = $this->lancer('app:demo:expedier-commandes');

        self::assertSame('shipped', $this->statut($id));
        self::assertMatchesRegularExpression('/^PN-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', (string) $this->colonne($id, 'tracking_number'));
        self::assertNotNull($this->colonne($id, 'carrier'));
        self::assertSame('2026-12-13 10:00:00', $this->colonne($id, 'shipped_at'));
        self::assertSame('paid', $this->statut($recente), 'Payée il y a 10 minutes : conservée.');
        self::assertSame('pending_payment', $this->statut($attente));
        self::assertSame('shipped', $this->statut($expediee));
        self::assertSame($numeroDejaPose, $this->colonne($expediee, 'tracking_number'));
        self::assertSame('cancelled', $this->statut($annulee));
        self::assertEmailCount(1);
        self::assertStringContainsString('1 commande(s) expédiée(s), 0 ignorée(s)', $testeur->getDisplay());
        self::assertInstanceOf(Order::class, $this->em()->find(Order::class, new \Symfony\Component\Uid\UuidV7($id)));
    }

    #[Test]
    public function lExpeditionDeDemoAccepteUneAutreAnciennete(): void
    {
        $id = $this->commande('payee', '2026-12-13 09:50:00 UTC');
        Clock::set(new MockClock('2026-12-13 10:00:00 UTC'));

        $testeur = $this->lancer('app:demo:expedier-commandes', ['--minutes' => '5', '--dry-run' => true]);
        self::assertStringContainsString('1 commande(s) seraient expédiée(s)', $testeur->getDisplay());
        self::assertSame('paid', $this->statut($id));

        $this->lancer('app:demo:expedier-commandes', ['--minutes' => '5']);
        self::assertSame('shipped', $this->statut($id));
    }

    #[Test]
    public function laPurgeNeSupprimeQueLesEchecsAnciens(): void
    {
        self::bootKernel();
        Clock::set(new MockClock('2026-12-13 12:00:00 UTC'));
        $connexion = $this->em()->getConnection();
        $ajouter = static function (string $file, string $date) use ($connexion): void {
            $connexion->insert('messenger_messages', ['body' => 'corps', 'headers' => '{}', 'queue_name' => $file, 'created_at' => $date, 'available_at' => $date]);
        };
        $ajouter('failed', '2026-11-13 11:59:59');
        $ajouter('failed', '2026-11-13 12:00:01');
        $ajouter('failed', '2026-12-10 12:00:00');
        $ajouter('default', '2026-10-01 12:00:00');

        $testeur = $this->lancer('app:messenger:purger-echecs', ['--dry-run' => true]);
        self::assertStringContainsString('1 message(s) en échec seraient supprimé(s)', $testeur->getDisplay());
        self::assertSame(4, (int) $connexion->fetchOne('SELECT COUNT(*) FROM messenger_messages'));

        $testeur = $this->lancer('app:messenger:purger-echecs');
        self::assertStringContainsString('1 message(s) en échec supprimé(s)', $testeur->getDisplay());
        self::assertSame(2, (int) $connexion->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = \'failed\''), 'Échecs récents conservés.');
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = \'default\''), 'Autres files conservées.');

        $testeur = new CommandTester((new Application(self::bootKernel()))->find('app:messenger:purger-echecs'));
        self::assertSame(Command::INVALID, $testeur->execute(['--jours' => 'abc']));
    }
}
