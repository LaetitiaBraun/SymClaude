<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\AccountController;
use App\Entity\User;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(AccountController::class)]
final class LimitationRenvoiVerificationTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private function renvoyer(KernelBrowser $client): void
    {
        $client->request('GET', '/compte');
        $client->submit($client->getCrawler()->selectButton('Renvoyer l\'email de confirmation')->form());
    }

    private function nonVerifie(): User
    {
        return UserFactory::new()->unverified()->create(['email' => self::emailUnique()]);
    }

    #[Test]
    public function laQuatriemeDemandeDeRenvoiEstRefuseeSansEmail(): void
    {
        $client = static::createClient();
        $client->loginUser($this->nonVerifie());

        for ($i = 1; $i <= 3; ++$i) {
            $this->renvoyer($client);
            self::assertResponseRedirects('/compte');
            self::assertEmailCount(1, null, \sprintf('Le renvoi n°%d doit envoyer un email.', $i));
        }

        $this->renvoyer($client);

        self::assertResponseRedirects('/compte');
        self::assertEmailCount(0, null, 'Le 4e renvoi ne doit envoyer aucun email.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Trop de demandes d’email de confirmation.');
    }

    #[Test]
    public function laLimiteEstParUtilisateur(): void
    {
        $client = static::createClient();
        $client->loginUser($this->nonVerifie());
        for ($i = 1; $i <= 4; ++$i) {
            $this->renvoyer($client);
        }
        self::assertEmailCount(0, null, 'Le premier utilisateur est bloqué au 4e renvoi.');

        $client->loginUser($this->nonVerifie());
        $this->renvoyer($client);

        self::assertResponseRedirects('/compte');
        self::assertEmailCount(1, null, 'Un autre utilisateur doit encore pouvoir renvoyer.');
    }
}
