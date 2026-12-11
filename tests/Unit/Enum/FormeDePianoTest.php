<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\FormeDePiano;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormeDePiano::class)]
final class FormeDePianoTest extends TestCase
{
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('valeursEnBase')]
    public function lesValeursSeConvertissent(string $valeur, ?FormeDePiano $attendue): void
    {
        self::assertSame($attendue, FormeDePiano::tryFrom($valeur), 'Les valeurs sont stockées en base : elles ne doivent pas changer ; une forme inconnue est refusée.');
    }

    /**
     * @return iterable<string, array{string, ?FormeDePiano}>
     */
    public static function valeursEnBase(): iterable
    {
        yield 'queue' => ['queue', FormeDePiano::Queue];
        yield 'droit' => ['droit', FormeDePiano::Droit];
        yield 'inconnue' => ['inconnue', null];
    }

    #[Test]
    public function chaqueFormeADunLibelleFrancais(): void
    {
        self::assertSame('Piano à queue', FormeDePiano::Queue->libelle());
        self::assertSame('Piano droit', FormeDePiano::Droit->libelle());
    }
}
