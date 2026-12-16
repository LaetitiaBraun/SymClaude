<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\ContactData;
use App\Enum\Langue;
use App\Enum\SujetContact;
use App\Service\ContactMailer;
use App\Service\EnvoyeurEmail;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

#[CoversClass(ContactMailer::class)]
final class ContactMailerTest extends TestCase
{
    private function donnees(): ContactData
    {
        $donnees = new ContactData();
        $donnees->nom = 'Clara Schumann';
        $donnees->email = 'clara@example.com';
        $donnees->sujet = SujetContact::Autre;
        $donnees->message = 'Un message secret de la visiteuse.';

        return $donnees;
    }

    #[Test]
    public function unEchecDEnvoiRenvoieFauxEtJournaliseLaClasseSeule(): void
    {
        $envoyeur = $this->createStub(EnvoyeurEmail::class);
        $envoyeur->method('envoyer')->willThrowException(new \RuntimeException('Refusé pour clara@example.com'));
        $gestionnaire = new TestHandler();
        $logger = new Logger('test', [$gestionnaire]);

        $mailer = new ContactMailer($envoyeur, new IdentityTranslator(), $logger, 'editrice@example.com');

        self::assertFalse($mailer->envoyer($this->donnees(), Langue::parDefaut()), 'L\'échec doit être signalé à l\'appelant.');
        self::assertCount(1, $gestionnaire->getRecords());
        $enregistrement = $gestionnaire->getRecords()[0];
        $texte = $enregistrement->message.json_encode($enregistrement->context, \JSON_THROW_ON_ERROR);
        self::assertSame(\RuntimeException::class, $enregistrement->context['exception'], 'Seule la classe de l\'exception est journalisée.');
        foreach (['clara@example.com', 'Clara', 'Schumann', 'secret'] as $interdit) {
            self::assertStringNotContainsString($interdit, $texte, \sprintf('« %s » ne doit pas figurer dans le journal.', $interdit));
        }
    }

    #[Test]
    public function desDonneesIncompletesLeventUneLogicException(): void
    {
        $mailer = new ContactMailer($this->createStub(EnvoyeurEmail::class), new IdentityTranslator(), new Logger('test'), 'editrice@example.com');

        $this->expectException(\LogicException::class);
        $mailer->envoyer(new ContactData(), Langue::parDefaut());
    }

    #[Test]
    public function uneAdresseContraireALaNormeRenvoieFauxSansLeverDExceptionNiJournaliserLAdresse(): void
    {
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::never())->method('envoyer');
        $gestionnaire = new TestHandler();
        $mailer = new ContactMailer($envoyeur, new IdentityTranslator(), new Logger('test', [$gestionnaire]), 'editrice@example.com');
        $donnees = $this->donnees();
        $donnees->email = 'a..b@example.com';

        self::assertFalse($mailer->envoyer($donnees, Langue::parDefaut()));
        self::assertCount(1, $gestionnaire->getRecords());
        $enregistrement = $gestionnaire->getRecords()[0];
        self::assertStringNotContainsString('a..b', $enregistrement->message.json_encode($enregistrement->context, \JSON_THROW_ON_ERROR));
    }
}
