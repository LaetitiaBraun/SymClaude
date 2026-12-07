<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Dto\NewPasswordData;
use App\Dto\RegistrationData;
use App\Validator\MotDePasseRobuste;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Mapping\ClassMetadataInterface;
use Symfony\Component\Validator\Validation;

final class MotDePasseRobusteTest extends TestCase
{
    #[Test]
    public function la_contrainte_comprend_notcompromisedpassword_en_ignorant_les_pannes_du_service(): void
    {
        $nonCompromis = array_values(array_filter(
            (new MotDePasseRobuste())->constraints,
            static fn ($c): bool => $c instanceof NotCompromisedPassword,
        ));

        self::assertCount(1, $nonCompromis);
        self::assertTrue($nonCompromis[0]->skipOnError);
    }

    /**
     * @param class-string $classe
     */
    #[Test]
    #[DataProvider('dto')]
    public function les_dto_de_mot_de_passe_portent_la_contrainte(string $classe): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $metadonnees = $validateur->getMetadataFor($classe);
        self::assertInstanceOf(ClassMetadataInterface::class, $metadonnees);
        $contraintes = $metadonnees->getPropertyMetadata('plainPassword')[0]->getConstraints();

        self::assertContains(MotDePasseRobuste::class, array_map(static fn ($c): string => $c::class, $contraintes));
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function dto(): iterable
    {
        yield 'inscription' => [RegistrationData::class];
        yield 'nouveau mot de passe' => [NewPasswordData::class];
    }

    #[Test]
    public function un_mot_de_passe_court_ou_faible_est_refuse(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertGreaterThan(0, \count($validateur->validate('court', new MotDePasseRobuste())));
        self::assertGreaterThan(0, \count($validateur->validate('aaaaaaaaaaaaaaaa', new MotDePasseRobuste())));
    }
}
