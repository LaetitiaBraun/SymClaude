<?php

declare(strict_types=1);

namespace App\Tests\Unit\Routing;

use App\Routing\PasserelleStripe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PasserelleStripe::class)]
final class PasserelleStripeTest extends TestCase
{
    #[Test]
    #[DataProvider('valeurs')]
    public function seulLaValeurStripeActiveLaPasserelle(string $valeur, bool $attendu): void
    {
        self::assertSame($attendu, (new PasserelleStripe($valeur))->estActive());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function valeurs(): iterable
    {
        yield 'stripe' => ['stripe', true];
        yield 'fake' => ['fake', false];
        yield 'vide' => ['', false];
        yield 'casse différente' => ['STRIPE', false];
    }
}
