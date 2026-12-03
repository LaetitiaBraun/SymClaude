<?php

declare(strict_types=1);

namespace App\Tests\Unit\Routing;

use App\Routing\PasserelleSimulee;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PasserelleSimulee::class)]
final class PasserelleSimuleeTest extends TestCase
{
    #[Test]
    #[DataProvider('valeurs')]
    public function seulLaValeurFakeActiveLaSimulation(string $valeur, bool $attendu): void
    {
        self::assertSame($attendu, (new PasserelleSimulee($valeur))->estActive());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function valeurs(): iterable
    {
        yield 'fake' => ['fake', true];
        yield 'stripe' => ['stripe', false];
        yield 'vide' => ['', false];
        yield 'casse différente' => ['FAKE', false];
    }
}
