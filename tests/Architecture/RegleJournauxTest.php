<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Journaux : jamais d'objet exception ni de message d'exception dans le contexte (le message peut contenir
 * une adresse email ou un jeton). Seule la classe est journalisée (audit court de l'étape 16, M1).
 */
final class RegleJournauxTest extends TestCase
{
    #[Test]
    public function aucuneExceptionNiMessageDExceptionNEstPasseAuJournal(): void
    {
        $fautifs = [];
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $fichier) {
            $lignes = explode("\n", $fichier->getContents());
            foreach ($lignes as $i => $ligne) {
                $objet = 1 === preg_match('/[\'"]exception[\'"]\s*=>\s*\$\w+\s*[,\]\)]/', $ligne) && 1 !== preg_match('/::class/', $ligne);
                $message = 1 === preg_match('/logger->\w+\(.*getMessage\(\)/', $ligne);
                if ($objet || $message) {
                    $fautifs[] = $fichier->getRelativePathname().':'.($i + 1);
                }
            }
        }

        self::assertSame([], $fautifs, 'Journaliser `$e::class`, jamais `$e` ni `$e->getMessage()`.');
    }
}
