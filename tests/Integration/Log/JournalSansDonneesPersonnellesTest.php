<?php

declare(strict_types=1);

namespace App\Tests\Integration\Log;

use Monolog\Handler\TestHandler;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le journal réel de l'application (processeurs enregistrés par le conteneur) ne laisse passer aucune adresse email,
 * même quand le message d'une exception en contient une ou qu'un espace réservé « {…} » la réinjecterait.
 */
final class JournalSansDonneesPersonnellesTest extends KernelTestCase
{
    #[Test]
    public function uneExceptionContenantUneAdresseNApparaitPasDansLeJournal(): void
    {
        self::bootKernel();
        /** @var LoggerInterface $logger */
        $logger = self::getContainer()->get('logger');
        $gestionnaire = new TestHandler();
        // Comme les gestionnaires à « process_psr_3_messages » : exécuté après les processeurs du journal.
        $gestionnaire->pushProcessor(new PsrLogMessageProcessor());
        $logger->pushHandler($gestionnaire); // @phpstan-ignore method.notFound

        $logger->error('Échec pour {destinataire}.', [
            'destinataire' => 'cliente@example.com',
            'exception' => new \RuntimeException('Refusé pour cliente@example.com'),
            'error' => 'Refusé pour cliente@example.com',
        ]);

        self::assertCount(1, $gestionnaire->getRecords());
        $record = $gestionnaire->getRecords()[0];
        $texte = $record->message.json_encode($record->context, \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('cliente@example.com', $texte);
        self::assertSame(\RuntimeException::class, $record->context['exception']);
    }
}
