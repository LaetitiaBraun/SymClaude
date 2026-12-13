<?php

declare(strict_types=1);

namespace App\Tests\Unit\Log;

use App\Log\MasqueDonneesPersonnellesProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MasqueDonneesPersonnellesProcessor::class)]
final class MasqueDonneesPersonnellesProcessorTest extends TestCase
{
    /**
     * @param array<string, mixed> $context
     */
    private function traiter(string $message, array $context = []): LogRecord
    {
        return (new MasqueDonneesPersonnellesProcessor())(new LogRecord(new \DateTimeImmutable(), 'app', Level::Error, $message, $context));
    }

    #[Test]
    public function unThrowableDuContexteDevientSaSeuleClasse(): void
    {
        $record = $this->traiter('Échec.', ['exception' => new \RuntimeException('Pas d\'envoi à marie@example.com'), 'imbrique' => ['e' => new \LogicException('x')]]);

        self::assertSame(\RuntimeException::class, $record->context['exception']);
        self::assertSame(\LogicException::class, $record->context['imbrique']['e']);
    }

    #[Test]
    public function lesValeursDesClesSensiblesSontMasquees(): void
    {
        $record = $this->traiter('Message.', [
            'error' => 'Connexion de marie@example.com refusée',
            'username' => 'marie@example.com',
            'user' => 'marie',
            'token' => 'abc',
            'email' => 'marie@example.com',
            'Email' => 'autre@example.com',
        ]);

        foreach (['error', 'username', 'user', 'token', 'email', 'Email'] as $cle) {
            self::assertSame(MasqueDonneesPersonnellesProcessor::MASQUE, $record->context[$cle], $cle);
        }
    }

    #[Test]
    public function unIdentifiantUuidDeCompteReste(): void
    {
        $uuid = '019b1b1e-3c4d-7a5b-8c9d-0e1f2a3b4c5d';

        self::assertSame($uuid, $this->traiter('Demande ignorée.', ['user' => $uuid])->context['user']);
    }

    #[Test]
    public function uneAdresseDansLeMessageOuLeContexteEstMasquee(): void
    {
        $record = $this->traiter('Échec pour marie.dupont+x@example.co.uk, réessayez.', ['detail' => 'envoi à a@b.fr', 'liste' => ['c@d.org']]);

        self::assertSame('Échec pour [email masqué], réessayez.', $record->message);
        self::assertSame('envoi à [email masqué]', $record->context['detail']);
        self::assertSame(['[email masqué]'], $record->context['liste']);
    }

    #[Test]
    public function unEnregistrementNeutreResteInchange(): void
    {
        $contexte = ['order' => '019b1b1e-3c4d-7a5b-8c9d-0e1f2a3b4c5d', 'nature' => 'expédition', 'quantite' => 3, 'nul' => null];
        $record = $this->traiter('Commande {order} expédiée.', $contexte);

        self::assertSame('Commande {order} expédiée.', $record->message);
        self::assertSame($contexte, $record->context);
    }
}
