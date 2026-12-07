<?php

declare(strict_types=1);

namespace App\Tests\Unit\Log;

use App\Log\MasqueJetonsProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MasqueJetonsProcessor::class)]
final class MasqueJetonsProcessorTest extends TestCase
{
    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $extra
     */
    private function traiter(string $message, array $context = [], array $extra = []): LogRecord
    {
        return (new MasqueJetonsProcessor())(new LogRecord(new \DateTimeImmutable(), 'request', Level::Info, $message, $context, $extra));
    }

    #[Test]
    public function leJetonDeReinitialisationDuCheminEstMasque(): void
    {
        $record = $this->traiter('Matched route "app_mot_de_passe_reinitialiser" : GET /mot-de-passe-oublie/reinitialiser/abcDEF123xyz');

        self::assertStringContainsString('/mot-de-passe-oublie/reinitialiser/***', $record->message);
        self::assertStringNotContainsString('abcDEF123xyz', $record->message);
    }

    #[Test]
    public function lesParametresSignatureTokenEtCsrfDeLUrlSontMasquesSansToucherAuReste(): void
    {
        $record = $this->traiter('GET /inscription/verifier?expires=1767225600&id=0198&signature=SECRETSIG&token=SECRETTOK&_token=CSRF1&page=2 fin');

        self::assertSame('GET /inscription/verifier?expires=1767225600&id=0198&signature=***&token=***&_token=***&page=2 fin', $record->message);
    }

    #[Test]
    public function uneUrlAbsolueEtUnMotCleSuffixeNeSontPasConfondus(): void
    {
        $record = $this->traiter('http://localhost:8000/x?mytoken=garde&token=cache');

        self::assertSame('http://localhost:8000/x?mytoken=garde&token=***', $record->message);
    }

    #[Test]
    public function leContexteEtLesDonneesExtraSontMasquesRecursivement(): void
    {
        $record = $this->traiter(
            'Connexion',
            [
                'token' => 'SECRET',
                '_csrf_token' => 'CSRF',
                'uri' => 'https://x.test/mot-de-passe-oublie/reinitialiser/SECRET2?signature=SIG',
                'requete' => ['password' => 'mdp', 'Signature' => 'SIG', 'page' => 3, 'nested' => ['lien' => '/reinitialiser/SECRET3']],
                'vide' => null,
                'compteur' => 4,
            ],
            ['url' => '/x?token=SECRET4'],
        );

        self::assertSame('***', $record->context['token']);
        self::assertSame('***', $record->context['_csrf_token']);
        self::assertSame('https://x.test/mot-de-passe-oublie/reinitialiser/***?signature=***', $record->context['uri']);
        self::assertSame('***', $record->context['requete']['password']);
        self::assertSame('***', $record->context['requete']['Signature']);
        self::assertSame(3, $record->context['requete']['page']);
        self::assertSame('/reinitialiser/***', $record->context['requete']['nested']['lien']);
        self::assertNull($record->context['vide']);
        self::assertSame(4, $record->context['compteur']);
        self::assertSame('/x?token=***', $record->extra['url']);
    }

    #[Test]
    public function unMessageSansSecretResteInchange(): void
    {
        $record = $this->traiter('Panier validé pour 2 pianos, route /reinitialiser sans jeton', ['id' => 5]);

        self::assertSame('Panier validé pour 2 pianos, route /reinitialiser sans jeton', $record->message);
        self::assertSame(['id' => 5], $record->context);
    }
}
