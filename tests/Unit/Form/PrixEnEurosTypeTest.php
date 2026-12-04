<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Form\Type\PrixEnEurosType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Form\Test\TypeTestCase;

#[CoversClass(PrixEnEurosType::class)]
#[AllowMockObjectsWithoutExpectations]
final class PrixEnEurosTypeTest extends TypeTestCase
{
    #[Test]
    public function laSoumissionConvertitLesEurosEnCentimesEntiers(): void
    {
        $formulaire = $this->factory->create(PrixEnEurosType::class);

        $formulaire->submit("16\u{00A0}500,50");

        self::assertTrue($formulaire->isSynchronized());
        self::assertSame(1_650_050, $formulaire->getData());
    }

    #[Test]
    public function uneSaisieInvalideDesynchroniseLeFormulaireAvecLeMessage(): void
    {
        $formulaire = $this->factory->create(PrixEnEurosType::class);

        $formulaire->submit('12,345');

        self::assertFalse($formulaire->isSynchronized());
        self::assertStringContainsString('Saisissez un prix en euros', (string) $formulaire->getTransformationFailure()?->getInvalidMessage());
    }

    #[Test]
    public function lAffichageMontreLesCentimesEnEurosAvecVirgule(): void
    {
        $formulaire = $this->factory->create(PrixEnEurosType::class, 1_650_050);

        self::assertSame('16500,50', $formulaire->createView()->vars['value']);
        self::assertSame('decimal', $formulaire->createView()->vars['attr']['inputmode']);
    }

    #[Test]
    public function uneSaisieVideDonneNull(): void
    {
        $formulaire = $this->factory->create(PrixEnEurosType::class);

        $formulaire->submit('');

        self::assertNull($formulaire->getData());
    }
}
