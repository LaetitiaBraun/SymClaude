<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mailer;

use App\Dto\RegistrationData;
use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\EmailVerifier;
use App\Service\EnvoyeurEmail;
use App\Service\OrderConfirmationMailer;
use App\Service\PasswordResetService;
use App\Service\RegistrationService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Mime\BodyRendererInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * ADR 0009, § 6 : en production, les emails sont mis en file (`async`) puis envoyés par le worker.
 * Le message mis en file ne doit contenir aucune entité, et l'insertion en file suit la transaction du `pay`.
 */
final class EmailsAsynchronesTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;

    private const FILE = 'test_emails_asynchrones';

    #[Test]
    public function chaque_email_de_l_application_se_serialise_sans_entite(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $client = UserFactory::createOne(['email' => 'cliente@exemple.test']);
        $commande = $this->commande($client);

        $conteneur->get(OrderConfirmationMailer::class)->send($commande);
        $conteneur->get(EmailVerifier::class)->sendVerification($client);
        $conteneur->get(PasswordResetService::class)->requestReset('cliente@exemple.test');
        $donnees = new RegistrationData();
        $donnees->email = 'cliente@exemple.test';
        $donnees->plainPassword = 'Un-Mot-De-Passe-2026-Solide!';
        $conteneur->get(RegistrationService::class)->inscrire($donnees);

        $messages = array_map(
            static fn ($evenement) => $evenement->getMessage(),
            array_values(array_filter(self::getMailerEvents(), static fn ($evenement): bool => !$evenement->isQueued())),
        );
        self::assertCount(4, $messages, 'Confirmation de commande, vérification, mot de passe oublié, adresse existante.');

        foreach ($messages as $message) {
            self::assertInstanceOf(TemplatedEmail::class, $message);
            self::assertTrue($message->isRendered(), 'Le corps doit être rendu avant l\'envoi.');
            self::assertSame([], $message->getContext(), 'Aucun contexte Twig (donc aucune entité) dans le message.');

            $serialise = serialize(new SendEmailMessage($message));
            self::assertStringNotContainsString('App\\Entity', $serialise);
            self::assertStringNotContainsString('Doctrine', $serialise);
            $relu = unserialize($serialise);
            self::assertInstanceOf(SendEmailMessage::class, $relu);
            $courriel = $relu->getMessage();
            self::assertInstanceOf(TemplatedEmail::class, $courriel);
            self::assertNotSame('', (string) $courriel->getHtmlBody());
            self::assertNotSame('', (string) $courriel->getTextBody());
        }
    }

    #[Test]
    public function en_production_le_message_est_mis_en_file_avec_la_transaction_et_sans_entite(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $client = UserFactory::createOne(['email' => 'cliente@exemple.test']);
        $commande = $this->commande($client);

        $transport = $this->transportAsynchrone();
        $transport->setup();
        $envoyeur = new EnvoyeurEmail(
            $this->mailerAsynchrone($transport),
            $conteneur->get(BodyRendererInterface::class),
        );
        $confirmation = new OrderConfirmationMailer($envoyeur, $conteneur->get('router'), 'http://localhost:8000', $conteneur->get('translator'));
        $connexion = $conteneur->get(Connection::class);

        // Transaction annulée : rien ne doit rester en file (donc rien ne sera envoyé).
        $connexion->beginTransaction();
        $confirmation->send($commande);
        $connexion->rollBack();
        self::assertSame(0, $this->messagesEnFile($connexion), 'Une transaction annulée ne laisse aucun email en file.');

        // Transaction validée : le message est en file, sans entité, et se relit sans EntityManager.
        $connexion->beginTransaction();
        $confirmation->send($commande);
        self::assertSame(1, $this->messagesEnFile($connexion), 'Mis en file dans la transaction, pas encore envoyé : seul le worker l\'enverra.');
        $connexion->commit();
        self::assertSame(1, $this->messagesEnFile($connexion));

        $envelopes = iterator_to_array($transport->get());
        self::assertCount(1, $envelopes);
        $message = $envelopes[0]->getMessage();
        self::assertInstanceOf(SendEmailMessage::class, $message);
        $courriel = $message->getMessage();
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertStringContainsString((string) $commande->getId(), (string) $courriel->getHtmlBody());
        $corps = $connexion->fetchOne('SELECT body FROM messenger_messages WHERE queue_name = :f', ['f' => self::FILE]);
        self::assertStringNotContainsString('App\\Entity', (string) $corps);
        self::assertStringNotContainsString('Proxies', (string) $corps);
        $transport->ack($envelopes[0]);
    }

    private function commande(object $client): Order
    {
        $piano = ProductFactory::createOne(['name' => 'Piano de test', 'stock' => 3]);

        return OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create(['user' => $client]);
    }

    private function transportAsynchrone(): DoctrineTransport
    {
        /** @var DoctrineTransport $transport */
        $transport = (new DoctrineTransportFactory(self::getContainer()->get('doctrine')))
            ->createTransport('doctrine://default?queue_name='.self::FILE, [], new PhpSerializer());

        return $transport;
    }

    /** Mailer routé comme en production : `SendEmailMessage` va dans la file `async`. */
    private function mailerAsynchrone(DoctrineTransport $transport): Mailer
    {
        $bus = new MessageBus([
            new SendMessageMiddleware(new SendersLocator(
                [SendEmailMessage::class => ['async']],
                new ServiceLocator(['async' => static fn () => $transport]),
            )),
        ]);

        return new Mailer(new NullTransport(), $bus);
    }

    private function messagesEnFile(Connection $connexion): int
    {
        return (int) $connexion->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :f', ['f' => self::FILE]);
    }
}
