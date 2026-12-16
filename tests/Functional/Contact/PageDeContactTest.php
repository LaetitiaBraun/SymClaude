<?php

declare(strict_types=1);

namespace App\Tests\Functional\Contact;

use App\Controller\ContactController;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(ContactController::class)]
final class PageDeContactTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private const MESSAGE_VALIDE = 'Bonjour, je voudrais des renseignements sur le piano.';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languesProvider(): iterable
    {
        yield 'français' => ['/contact', 'Nous contacter'];
        yield 'anglais' => ['/en/contact', 'Contact us'];
        yield 'japonais' => ['/ja/contact', ''];
    }

    /**
     * @param array<string, mixed> $remplacements
     *
     * @return array<string, mixed>
     */
    private static function champs(array $remplacements = []): array
    {
        return array_replace([
            'contact_form[nom]' => 'Clara Schumann',
            'contact_form[email]' => 'clara@example.com',
            'contact_form[sujet]' => 'piano',
            'contact_form[message]' => self::MESSAGE_VALIDE,
            'contact_form[site_web]' => '',
        ], $remplacements);
    }

    /**
     * @param array<string, mixed> $champs
     */
    private function soumettre(KernelBrowser $client, array $champs = [], string $url = '/contact'): void
    {
        $crawler = $client->request('GET', $url);
        $client->submit($crawler->filter('form.form button[type="submit"]')->form(self::champs($champs)));
    }

    /**
     * Soumission brute avec un jeton choisi (le formulaire HTML porte le jeton valide).
     *
     * @param array<string, mixed> $remplacements
     */
    private function soumettreAvecJeton(KernelBrowser $client, ?string $jeton, array $remplacements = []): void
    {
        $crawler = $client->request('GET', '/contact');
        $formulaire = $crawler->filter('form.form button[type="submit"]')->form(self::champs($remplacements));
        $valeurs = $formulaire->getPhpValues();
        if (null === $jeton) {
            unset($valeurs['contact_form']['_token']);
        } else {
            $valeurs['contact_form']['_token'] = $jeton;
        }
        $client->request('POST', '/contact', $valeurs);
    }

    private function emailRecu(): Email
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        return $message;
    }

    #[Test]
    #[DataProvider('languesProvider')]
    public function laPageSAffichePourChaqueLangue(string $url, string $titre): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful('La page de contact doit s\'afficher en 200.');
        self::assertSelectorExists('form input[name="contact_form[nom]"]');
        self::assertSelectorExists('form textarea[name="contact_form[message]"]');
        self::assertSelectorExists('form select[name="contact_form[sujet]"]');
        if ('' !== $titre) {
            self::assertSelectorTextContains('h1', $titre);
        }
    }

    #[Test]
    public function lEmailEstVidePourUneVisiteuseAnonyme(): void
    {
        $client = static::createClient();
        $client->request('GET', '/contact');

        self::assertSame('', $client->getCrawler()->filter('input[name="contact_form[email]"]')->attr('value') ?? '');
    }

    #[Test]
    public function lEmailEstPrerempliPourUnePersonneConnectee(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        $client->loginUser(UserFactory::createOne(['email' => $email]));
        $client->request('GET', '/contact');

        self::assertSame($email, $client->getCrawler()->filter('input[name="contact_form[email]"]')->attr('value'));
    }

    #[Test]
    public function unEnvoiValideRedirigeAfficheUnSuccesEtEnvoieUnSeulEmail(): void
    {
        $client = static::createClient();
        $this->soumettre($client);

        self::assertResponseRedirects('/contact', 303);
        self::assertEmailCount(1);
        $email = $this->emailRecu();
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre message a bien été pris en compte');

        self::assertSame('laetitia.pianiste@gmail.com', $email->getTo()[0]->getAddress(), 'Destinataire : l\'éditrice.');
        self::assertCount(1, $email->getTo());
        self::assertCount(1, $email->getReplyTo());
        self::assertSame('clara@example.com', $email->getReplyTo()[0]->getAddress());
        self::assertSame('Clara Schumann', $email->getReplyTo()[0]->getName());
        self::assertSame('no-reply@maison-clavier.example', $email->getFrom()[0]->getAddress(), 'From : celui du site, pas la visiteuse.');
        self::assertStringNotContainsString('clara@example.com', $email->getFrom()[0]->toString());
    }

    #[Test]
    #[DataProvider('languesProvider')]
    public function lEmailEstEnFrancaisQuelleQueSoitLaLangueDeLaPage(string $url, string $titre): void
    {
        $client = static::createClient();
        $this->soumettre($client, [], $url);

        self::assertEmailCount(1);
        $email = $this->emailRecu();
        self::assertSame('Maison Clavier — contact : Question sur un piano', $email->getSubject());
        self::assertStringContainsString('Message reçu par le formulaire de contact', (string) $email->getHtmlBody());
        self::assertStringContainsString('Message reçu par le formulaire de contact', (string) $email->getTextBody());
        self::assertStringContainsString('Nom :', (string) $email->getTextBody());
        self::assertStringContainsString(self::MESSAGE_VALIDE, (string) $email->getTextBody());
    }

    #[Test]
    public function laLangueDeLaPageEstIndiqueeALEditrice(): void
    {
        $client = static::createClient();
        $this->soumettre($client, [], '/en/contact');

        self::assertStringContainsString('anglais', (string) $this->emailRecu()->getTextBody());
    }

    #[Test]
    public function leContenuHtmlEstEchappe(): void
    {
        $client = static::createClient();
        $this->soumettre($client, [
            'contact_form[nom]' => '<b>Pirate</b>',
            'contact_form[message]' => '<script>alert(1)</script> & plus de dix caractères',
        ]);

        self::assertEmailCount(1);
        $html = (string) $this->emailRecu()->getHtmlBody();
        self::assertStringNotContainsString('<script>', $html, 'Le message ne doit pas être injecté tel quel.');
        self::assertStringNotContainsString('<b>Pirate</b>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('&lt;b&gt;Pirate&lt;/b&gt;', $html);
    }

    #[Test]
    public function aucunEmailNEstEnvoyeALaVisiteuse(): void
    {
        $client = static::createClient();
        $this->soumettre($client);

        self::assertEmailCount(1);
        foreach ($this->emailRecu()->getTo() as $adresse) {
            self::assertNotSame('clara@example.com', $adresse->getAddress());
        }
        self::assertCount(0, $this->emailRecu()->getCc());
        self::assertCount(0, $this->emailRecu()->getBcc());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function donneesInvalidesProvider(): iterable
    {
        yield 'nom vide' => [['contact_form[nom]' => '']];
        yield 'email vide' => [['contact_form[email]' => '']];
        yield 'email invalide' => [['contact_form[email]' => 'pas-un-email']];
        yield 'email avec deux points consécutifs' => [['contact_form[email]' => 'a..b@example.com']];
        yield 'email commençant par un point' => [['contact_form[email]' => '.a@example.com']];
        yield 'email avec point avant l\'arobase' => [['contact_form[email]' => 'a.@example.com']];
        yield 'email trop long' => [['contact_form[email]' => str_repeat('a', 175).'@ex.com']];
        yield 'sujet vide' => [['contact_form[sujet]' => '']];
        yield 'message vide' => [['contact_form[message]' => '']];
        yield 'message trop court' => [['contact_form[message]' => 'Court']];
        yield 'message trop long' => [['contact_form[message]' => str_repeat('a', 3001)]];
        yield 'nom trop long' => [['contact_form[nom]' => str_repeat('a', 101)]];
        yield 'nom avec saut de ligne' => [['contact_form[nom]' => "Clara\nBcc: pirate@example.com"]];
        yield 'nom avec retour chariot' => [['contact_form[nom]' => "Clara\r\nX"]];
        yield 'nom avec caractère de contrôle' => [['contact_form[nom]' => "Cla\x07ra"]];
        yield 'nom avec séparateur de ligne Unicode' => [['contact_form[nom]' => "Cla\u{2028}ra"]];
    }

    /**
     * @param array<string, string> $champs
     */
    #[Test]
    #[DataProvider('donneesInvalidesProvider')]
    public function desDonneesInvalidesDonnentUn422SansEmail(array $champs): void
    {
        $client = static::createClient();
        $this->soumettreAvecJeton($client, $this->jetonValide($client), $champs);

        self::assertResponseStatusCodeSame(422, 'Un formulaire invalide doit renvoyer 422.');
        self::assertEmailCount(0, null, 'Aucun email pour des données invalides.');
    }

    #[Test]
    public function unSujetHorsListeDonne422SansEmail(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/contact');
        $valeurs = $crawler->filter('form.form button[type="submit"]')->form(self::champs())->getPhpValues();
        $valeurs['contact_form']['sujet'] = 'pirate';
        $client->request('POST', '/contact', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    private function jetonValide(KernelBrowser $client): string
    {
        $client->request('GET', '/contact');
        $jeton = $client->getCrawler()->filter('input[name="contact_form[_token]"]')->attr('value');
        self::assertNotNull($jeton);

        return $jeton;
    }

    #[Test]
    public function lesEspacesEtSautsDeLigneEnBoutDeNomSontRognes(): void
    {
        $client = static::createClient();
        $this->soumettre($client, ['contact_form[nom]' => "Clara\n"]);

        self::assertEmailCount(1);
        self::assertSame('Clara', $this->emailRecu()->getReplyTo()[0]->getName());
    }

    #[Test]
    public function unJetonCsrfAbsentNEnvoieRien(): void
    {
        $client = static::createClient();
        $this->soumettreAvecJeton($client, null);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0, null, 'Sans jeton CSRF, aucun email.');
    }

    #[Test]
    public function unJetonCsrfFauxNEnvoieRien(): void
    {
        $client = static::createClient();
        $this->soumettreAvecJeton($client, 'jeton-falsifie');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0, null, 'Avec un faux jeton CSRF, aucun email.');
    }

    #[Test]
    public function lePotDeMielRempliRepondCommeUnSuccesSansEmail(): void
    {
        $client = static::createClient();
        $this->soumettre($client, ['contact_form[site_web]' => 'http://spam.example']);

        self::assertResponseRedirects('/contact', 303);
        self::assertEmailCount(0, null, 'Le robot n\'obtient aucun email.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre message a bien été pris en compte');
    }

    #[Test]
    public function lePotDeMielNeContournePasLaLimiteDesTentatives(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 20; ++$i) {
            $this->soumettre($client, ['contact_form[site_web]' => 'x']);
        }
        $this->soumettre($client, ['contact_form[site_web]' => 'x']);

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
    }

    #[Test]
    public function laSixiemeSoumissionValideEstRefuseeEn429SansEmail(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre($client);
            self::assertResponseRedirects('/contact', 303, \sprintf('L\'envoi n°%d doit passer.', $i));
            self::assertEmailCount(1, null, \sprintf('L\'envoi n°%d doit envoyer un email.', $i));
        }

        $this->soumettre($client);

        self::assertResponseStatusCodeSame(429, 'Le 6e envoi valide de l\'heure doit être refusé.');
        self::assertSelectorTextContains('.flash--error', 'Trop de messages');
        self::assertEmailCount(0, null, 'Aucun email pour le 6e envoi.');
    }

    #[Test]
    public function leSuccesNAffirmePasQueLEmailEstParti(): void
    {
        $client = static::createClient();
        $this->soumettre($client);
        $client->followRedirect();

        self::assertStringNotContainsString('envoyé', $client->getCrawler()->filter('.flash--success')->text());
    }

    #[Test]
    public function lePlafondGlobalDeCinquanteMessagesParJourRefuseLeSuivantEn429(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 50; ++$i) {
            // Une IP différente à chaque envoi : seule la limite globale peut bloquer.
            $client->setServerParameter('REMOTE_ADDR', \sprintf('10.0.%d.%d', intdiv($i, 200), $i % 200 + 1));
            $this->soumettre($client);
            self::assertResponseRedirects('/contact', 303, \sprintf('L\'envoi n°%d doit passer.', $i));
        }
        self::assertEmailCount(1);

        $client->setServerParameter('REMOTE_ADDR', '10.9.9.9');
        $this->soumettre($client);

        self::assertResponseStatusCodeSame(429, 'Le 51e message du jour doit être refusé, quelle que soit l\'IP.');
        self::assertSelectorTextContains('.flash--error', 'Trop de messages');
        self::assertEmailCount(0);
    }

    #[Test]
    public function auDelaDeLaLimiteDesTentativesLaSaisieNEstNiLueNiReaffichee(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 20; ++$i) {
            $this->soumettre($client, ['contact_form[message]' => 'Court']);
        }

        $this->soumettre($client, ['contact_form[nom]' => 'Saisie secrète', 'contact_form[message]' => 'Court']);

        self::assertResponseStatusCodeSame(429);
        $page = $client->getResponse()->getContent();
        self::assertStringNotContainsString('Saisie secrète', (string) $page, 'La saisie ne doit pas être réaffichée.');
        self::assertStringNotContainsString('Court', (string) $page);
        self::assertSame('', $client->getCrawler()->filter('input[name="contact_form[nom]"]')->attr('value') ?? '');
    }

    #[Test]
    public function lEmailRecuPrecisePourQuoiLAdresseNEstPasVerifiee(): void
    {
        $client = static::createClient();
        $this->soumettre($client);

        $email = $this->emailRecu();
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString('déclarée par l\'expéditrice', html_entity_decode($corps, \ENT_QUOTES));
            self::assertStringContainsString('n\'a pas été vérifiée', html_entity_decode($corps, \ENT_QUOTES));
            self::assertStringContainsString('avant toute action sur un compte', $corps);
        }
    }

    #[Test]
    public function laVingtEtUniemeSoumissionEstRefuseeEn429MemeInvalide(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 20; ++$i) {
            $this->soumettre($client, ['contact_form[message]' => 'Court']);
            self::assertResponseStatusCodeSame(422, \sprintf('La soumission n°%d invalide doit être traitée.', $i));
        }

        $this->soumettre($client, ['contact_form[message]' => 'Court']);

        self::assertResponseStatusCodeSame(429, 'La 21e soumission de l\'heure doit être refusée.');
        self::assertSelectorTextContains('.flash--error', 'Trop de messages');
        self::assertEmailCount(0);
    }

    #[Test]
    public function uneSoumissionValideApresLaLimiteDesTentativesNEnvoieRien(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 20; ++$i) {
            $this->soumettre($client, ['contact_form[message]' => 'Court']);
        }
        $this->soumettre($client);

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
    }

    #[Test]
    public function unEchecDEnvoiDonne503EtConserveLesSaisies(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $envoyeur = new class($this->createStub(\Symfony\Component\Mailer\MailerInterface::class), $this->createStub(\Symfony\Component\Mime\BodyRendererInterface::class)) extends \App\Service\EnvoyeurEmail {
            public function envoyer(\Symfony\Bridge\Twig\Mime\TemplatedEmail $email): void
            {
                throw new \RuntimeException('SMTP indisponible pour clara@example.com');
            }
        };
        static::getContainer()->set(\App\Service\EnvoyeurEmail::class, $envoyeur);

        $crawler = $client->request('GET', '/contact');
        $client->submit($crawler->filter('form.form button[type="submit"]')->form(self::champs()));

        self::assertResponseStatusCodeSame(503, 'Un échec d\'envoi ne doit pas être annoncé comme un succès.');
        self::assertSelectorTextContains('.flash--error', 'n\'a pas pu être envoyé');
        self::assertSelectorNotExists('.flash--success');
        self::assertSame('Clara Schumann', $client->getCrawler()->filter('input[name="contact_form[nom]"]')->attr('value'));
        self::assertEmailCount(0);
    }

    #[Test]
    public function lePiedDePageContientLeLienDeContactDansLaBonneLangue(): void
    {
        $client = static::createClient();
        foreach (['/mentions-legales' => '/contact', '/en/mentions-legales' => '/en/contact', '/ja/mentions-legales' => '/ja/contact'] as $page => $attendu) {
            $client->request('GET', $page);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists(\sprintf('footer a[href="%s"]', $attendu), \sprintf('Lien de contact attendu dans le pied de %s.', $page));
        }
    }

    #[Test]
    public function lAdresseDeLEditriceNEstPasDansLePiedDePage(): void
    {
        $client = static::createClient();
        foreach (['/contact', '/en/contact', '/ja/contact'] as $page) {
            $client->request('GET', $page);
            $pied = $client->getCrawler()->filter('footer')->html();
            self::assertStringNotContainsString('laetitia.pianiste@gmail.com', $pied, 'Adresse de l\'éditrice absente du pied de page ('.$page.').');
            self::assertStringNotContainsString('mailto:', $pied);
        }
    }
}
