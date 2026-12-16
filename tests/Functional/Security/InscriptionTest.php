<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\AccountController;
use App\Controller\Security\RegistrationController;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(RegistrationController::class)]
#[CoversClass(AccountController::class)]
final class InscriptionTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE_SOLIDE = 'Piano-Clavier-2026!x';

    private const PREFIXE_LIEN = 'http://localhost/inscription/verifier?';

    /**
     * @param array<string, mixed> $surcharge champs supplémentaires fusionnés dans le formulaire (test d'injection)
     */
    private function soumettreInscription(KernelBrowser $client, string $email, string $mdp, ?string $confirmation = null, array $surcharge = []): void
    {
        $client->request('GET', '/inscription');
        $formulaire = $client->getCrawler()->selectButton('Créer mon compte')->form([
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => $mdp,
            'registration_form[plainPassword][second]' => $confirmation ?? $mdp,
        ]);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['registration_form'] = array_merge($valeurs['registration_form'], $surcharge);
        $client->request('POST', '/inscription', $valeurs);
    }

    private function chercherUtilisateur(string $email): ?User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    private function emailEnvoye(): Email
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        return $message;
    }

    #[Test]
    public function uneInscriptionValideCreeUnUtilisateurNonVerifieAuMotDePasseHache(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);

        self::assertResponseRedirects('/connexion');
        $utilisateur = $this->chercherUtilisateur($email);
        self::assertNotNull($utilisateur, 'L\'utilisateur doit être créé en base.');
        self::assertFalse($utilisateur->isVerified(), 'Le compte doit être non vérifié.');
        self::assertNotSame(self::MOT_DE_PASSE_SOLIDE, $utilisateur->getPassword(), 'Le mot de passe ne doit pas être en clair.');
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($utilisateur, self::MOT_DE_PASSE_SOLIDE), 'Le hash doit correspondre au mot de passe saisi.');
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles(), 'Seul ROLE_USER doit être attribué.');
    }

    #[Test]
    public function uneInscriptionEnvoieUnEmailDeVerificationAvecUnLienSigne(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);

        self::assertEmailCount(1);
        $message = $this->emailEnvoye();
        self::assertSame($email, $message->getTo()[0]->getAddress());
        self::assertSame('no-reply@maison-clavier.example', $message->getFrom()[0]->getAddress());
        self::assertStringStartsWith(self::PREFIXE_LIEN, self::extraireLien($message, self::PREFIXE_LIEN));
    }

    #[Test]
    public function uneAdressePriseDonneLaMemeReponseQuUneAdresseLibreSansCreerDeCompte(): void
    {
        $client = static::createClient();
        $libre = self::emailUnique();
        $prise = self::emailUnique();
        UserFactory::createOne(['email' => $prise]);

        $this->soumettreInscription($client, $libre, self::MOT_DE_PASSE_SOLIDE);
        $statutLibre = $client->getResponse()->getStatusCode();
        $redirectionLibre = $client->getResponse()->headers->get('Location');
        $flashLibre = self::sessionAvecFlashes($client)->getFlashBag()->peekAll();
        self::assertEmailCount(1);
        self::getMailerMessage();

        $this->soumettreInscription($client, strtoupper($prise), self::MOT_DE_PASSE_SOLIDE);
        $flashPris = self::sessionAvecFlashes($client)->getFlashBag()->peekAll();

        self::assertSame($statutLibre, $client->getResponse()->getStatusCode());
        self::assertSame($redirectionLibre, $client->getResponse()->headers->get('Location'));
        self::assertResponseRedirects('/connexion');
        self::assertSame($flashLibre, $flashPris, 'Le message flash doit être identique.');
        self::assertStringContainsString('Si cette adresse peut être utilisée', $flashPris['success'][0]);
        self::assertSame(1, static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->count(['email' => $prise]));
    }

    #[Test]
    public function uneAdressePriseEnvoieUnEmailInformatifAuTitulaire(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);

        self::assertEmailCount(1);
        $message = $this->emailEnvoye();
        self::assertSame($email, $message->getTo()[0]->getAddress());
        self::assertSame('no-reply@maison-clavier.example', $message->getFrom()[0]->getAddress());
        self::assertStringContainsString('Quelqu\'un a tenté de créer un compte Maison Clavier', (string) $message->getTextBody());
        self::assertStringContainsString('http://localhost/mot-de-passe-oublie', (string) $message->getTextBody());
        self::assertStringNotContainsString('/inscription/verifier', (string) $message->getTextBody(), 'Aucun lien de confirmation pour une adresse prise.');
    }

    #[Test]
    public function desMotsDePasseDifferentsSontRefuses(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE, 'Autre-Phrase-2026!y');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Les deux mots de passe ne correspondent pas.');
        self::assertNull($this->chercherUtilisateur($email));
    }

    #[Test]
    public function unMotDePasseDeMoinsDeDouzeCaracteresEstRefuse(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();

        $this->soumettreInscription($client, $email, 'Court-1!ab');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe doit contenir au moins 12 caractères.');
        self::assertNull($this->chercherUtilisateur($email));
    }

    #[Test]
    #[DataProvider('aidesDuMotDePasse')]
    public function lAideDuMotDePasseEstTraduite(string $chemin, string $aide): void
    {
        static::createClient()->request('GET', $chemin);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#registration_form_plainPassword_first_help', $aide);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function aidesDuMotDePasse(): iterable
    {
        yield 'français' => ['/inscription', '12 caractères minimum. Le plus simple : une phrase de plusieurs mots.'];
        yield 'anglais' => ['/en/inscription', 'At least 12 characters. The easiest way: a phrase of several words.'];
        yield 'japonais' => ['/ja/inscription', '12文字以上で入力してください。複数の単語を並べたフレーズにすると簡単です。'];
    }

    /** Douze caractères variés ne suffisent pas : le message doit dire d'allonger le mot de passe. */
    #[Test]
    public function unMotDePasseTropFacileADevinerEstRefuseAvecUnConseilUtile(): void
    {
        $client = static::createClient();

        $this->soumettreInscription($client, 'faible@example.com', 'Xk7!pQ2#vR9z');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ce mot de passe est trop facile à deviner : allongez-le');
        self::assertNull($this->chercherUtilisateur('faible@example.com'));
    }

    #[Test]
    public function aucunRoleNEstInjectableParLeFormulaire(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE, null, ['roles' => ['ROLE_ADMIN']]);

        $utilisateur = $this->chercherUtilisateur($email);
        self::assertTrue(null === $utilisateur || ['ROLE_USER'] === $utilisateur->getRoles(), 'Le rôle injecté doit être ignoré ou la requête rejetée.');
        self::assertNotContains('ROLE_ADMIN', $utilisateur?->getRoles() ?? []);
    }

    #[Test]
    public function leLienDeVerificationRendLUtilisateurVerifie(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);
        $lien = self::extraireLien($this->emailEnvoye(), self::PREFIXE_LIEN);

        $client->request('GET', $lien);

        self::assertResponseRedirects('/connexion');
        self::assertTrue($this->chercherUtilisateur($email)?->isVerified(), 'Le compte doit être vérifié après le clic sur le lien.');
    }

    #[Test]
    public function unLienDontLaSignatureEstAltereeResteSansEffet(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);
        $lien = self::extraireLien($this->emailEnvoye(), self::PREFIXE_LIEN);
        $lienAltere = preg_replace('/signature=([^&]+)/', 'signature=altere$1', $lien);
        self::assertNotSame($lien, $lienAltere);

        $client->request('GET', $lienAltere);
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'invalide');
        self::assertFalse($this->chercherUtilisateur($email)?->isVerified(), 'Un lien altéré ne doit pas vérifier le compte.');
    }

    #[Test]
    public function leRenvoiDeVerificationEnvoieUnEmailAvecJeton(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::new()->unverified()->create(['email' => self::emailUnique()]);
        $client->loginUser($utilisateur);

        $client->request('GET', '/compte');
        $client->submit($client->getCrawler()->selectButton('Renvoyer l\'email de confirmation')->form());

        self::assertResponseRedirects('/compte');
        self::assertEmailCount(1);
        self::assertSame($utilisateur->getEmail(), $this->emailEnvoye()->getTo()[0]->getAddress());
    }

    #[Test]
    public function leRenvoiDeVerificationSansJetonCsrfEstRefuse(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->unverified()->create(['email' => self::emailUnique()]));

        $client->request('POST', '/compte/verification/renvoyer');
        $client->followRedirect();

        self::assertEmailCount(0);
        self::assertSelectorTextContains('.flash--error', 'Requête invalide');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adressesRefuseesParLaNormeProvider(): iterable
    {
        yield 'deux points consécutifs' => ['a..b@example.com'];
        yield 'point initial' => ['.a@example.com'];
        yield 'point avant l\'arobase' => ['a.@example.com'];
    }

    #[Test]
    #[DataProvider('adressesRefuseesParLaNormeProvider')]
    public function uneAdresseContraireALaNormeEstRefuseeEn422SansCreerDeCompte(string $adresse): void
    {
        $client = static::createClient();

        $this->soumettreInscription($client, $adresse, self::MOT_DE_PASSE_SOLIDE);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->chercherUtilisateur($adresse));
        self::assertEmailCount(0);
    }

    private static function sessionAvecFlashes(KernelBrowser $client): FlashBagAwareSessionInterface
    {
        $session = $client->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);

        return $session;
    }
}
