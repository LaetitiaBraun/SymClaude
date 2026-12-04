<?php

declare(strict_types=1);

namespace App\Tests\Functional\Securite;

use App\Controller\RapportCspController;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversClass(RapportCspController::class)]
final class RapportCspTest extends WebTestCase
{
    private const RAPPORT = '{"csp-report":{"document-uri":"http://localhost:8000/verification?signature=SECRET","effective-directive":"img-src","violated-directive":"img-src","blocked-uri":"https://evil.example/i.png?x=SECRET","script-sample":"alert(1)","line-number":3}}';

    #[Before]
    protected function viderLeLimiteur(): void
    {
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    #[Test]
    public function unRapportValideRepond204EtEstJournalise(): void
    {
        $client = static::createClient();
        $this->envoyer($client, self::RAPPORT);

        self::assertResponseStatusCodeSame(204);
        $enregistrements = $this->journal()->getRecords();
        self::assertCount(1, $enregistrements);
        $contexte = $enregistrements[0]->context;
        self::assertSame('/verification', $contexte['document']);
        self::assertSame('https://evil.example', $contexte['ressource_bloquee']);
        $texte = json_encode([$enregistrements[0]->message, $contexte], \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('SECRET', $texte);
        self::assertStringNotContainsString('script-sample', $texte);
        self::assertStringNotContainsString('alert(1)', $texte);
    }

    #[Test]
    public function laReponseNeContientNiCookieNiSession(): void
    {
        $client = static::createClient();
        $this->envoyer($client, self::RAPPORT);

        self::assertCount(0, $client->getResponse()->headers->getCookies(), 'Aucune session ne doit être démarrée.');
    }

    #[Test]
    public function unCorpsDePlusDeHuitKioRepond413(): void
    {
        $client = static::createClient();
        $this->envoyer($client, '{"csp-report":{"document-uri":"'.str_repeat('a', 9000).'"}}');

        self::assertResponseStatusCodeSame(413);
        self::assertCount(0, $this->journal()->getRecords());
    }

    #[Test]
    public function unJsonInvalideRepond204SansJournal(): void
    {
        $client = static::createClient();
        $this->envoyer($client, '{pas du json');

        self::assertResponseStatusCodeSame(204);
        self::assertCount(0, $this->journal()->getRecords());
    }

    #[Test]
    public function laMethodeGetEstRefusee(): void
    {
        $client = static::createClient();
        $client->request('GET', '/csp-rapport');

        self::assertResponseStatusCodeSame(405);
    }

    #[Test]
    public function auDelaDeTrenteRapportsParMinuteLesSuivantsSontIgnoresSansJournal(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        for ($i = 0; $i < 30; ++$i) {
            $this->envoyer($client, self::RAPPORT);
            self::assertResponseStatusCodeSame(204);
            // Le journal en mémoire est remis à zéro après chaque requête (kernel.reset) : on le lit à chaque tour.
            self::assertCount(1, $this->journal()->getRecords(), \sprintf('Le rapport %d doit être journalisé.', $i + 1));
        }

        $this->envoyer($client, self::RAPPORT);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(0, $this->journal()->getRecords(), 'Le trente-et-unième rapport ne doit pas être journalisé.');
    }

    #[Test]
    public function leFormatApplicationJsonEstAccepte(): void
    {
        $client = static::createClient();
        $client->request('POST', '/csp-rapport', server: ['CONTENT_TYPE' => 'application/reports+json'], content: '[{"type":"csp-violation","body":{"documentURL":"http://localhost/x?y=1","effectiveDirective":"img-src"}}]');

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->journal()->getRecords());
    }

    private function envoyer(KernelBrowser $client, string $corps): void
    {
        $client->request('POST', '/csp-rapport', server: ['CONTENT_TYPE' => 'application/csp-report'], content: $corps);
    }

    private function journal(): TestHandler
    {
        /** @var object $handler */
        $handler = static::getContainer()->get('monolog.handler.csp');
        self::assertInstanceOf(TestHandler::class, $handler);

        return $handler;
    }
}
