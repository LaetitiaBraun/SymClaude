<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Faille H1 : l'en-tête Host non contrôlé servait à fabriquer les liens des emails
 * (empoisonnement du lien de réinitialisation). `trusted_hosts` doit le bloquer.
 */
final class HotesApprouvesTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function leNomDHoteLocalhostEstAccepte(): void
    {
        $client = static::createClient();

        $client->request('GET', 'http://localhost/connexion');

        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function lAdresseIpDeBoucleLocaleEstAcceptee(): void
    {
        $client = static::createClient();

        $client->request('GET', 'http://127.0.0.1/connexion');

        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function unHoteNonApprouveEstRefuseAvecUn400(): void
    {
        $client = static::createClient();

        $client->request('GET', '/connexion', [], [], ['HTTP_HOST' => 'attaquant.example']);

        self::assertResponseStatusCodeSame(400, 'Un hôte hors liste doit être rejeté.');
    }

    #[Test]
    public function uneDemandeDeReinitialisationAvecUnHoteEmpoisonneNEnvoieAucunEmail(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        // Formulaire récupéré légitimement, puis soumis avec un Host falsifié.
        $client->request('GET', '/mot-de-passe-oublie');
        $valeurs = $client->getCrawler()->selectButton('Envoyer le lien')->form([
            'password_reset_request_form[email]' => $email,
        ])->getPhpValues();
        $client->request('POST', '/mot-de-passe-oublie', $valeurs, [], ['HTTP_HOST' => 'attaquant.example']);

        self::assertResponseStatusCodeSame(400);
        self::assertEmailCount(0, null, 'Aucun email ne doit partir avec un Host empoisonné.');

        // Demande légitime : le lien pointe vers l'hôte approuvé, jamais vers l'attaquant.
        $client->request('GET', 'http://localhost/mot-de-passe-oublie');
        $client->submitForm('Envoyer le lien', ['password_reset_request_form[email]' => $email]);
        self::assertEmailCount(1);
        foreach (self::getMailerMessages() as $message) {
            self::assertInstanceOf(Email::class, $message);
            self::assertStringNotContainsString('attaquant.example', (string) $message->getTextBody());
            self::assertStringNotContainsString('attaquant.example', (string) $message->getHtmlBody());
            self::assertStringContainsString('http://localhost/', (string) $message->getTextBody());
        }
    }
}
