<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Passerelle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Passerelle::class)]
final class PasserelleTest extends TestCase
{
    #[Test]
    #[DataProvider('valeurs')]
    public function lesValeursSontCellesDeLaVariableDEnvironnement(string $valeur, Passerelle $attendue): void
    {
        self::assertSame($attendue, Passerelle::from($valeur));
    }

    /**
     * @return iterable<string, array{string, Passerelle}>
     */
    public static function valeurs(): iterable
    {
        yield 'fake' => ['fake', Passerelle::Simulee];
        yield 'stripe' => ['stripe', Passerelle::Stripe];
    }

    #[Test]
    public function uneValeurInconnueEstRefusee(): void
    {
        $this->expectException(\ValueError::class);

        Passerelle::from('paypal');
    }
}
