<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\AccountController;
use App\Controller\Security\RegistrationController;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
    public function unEmailDejaPrisEstRefuse(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        $this->soumettreInscription($client, $email, self::MOT_DE_PASSE_SOLIDE);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette adresse email est déjà utilisée.');
        self::assertEmailCount(0);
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
}
