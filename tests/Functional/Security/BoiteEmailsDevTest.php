<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Le lien vers Mailpit est une aide de développement : il ne doit apparaître dans aucun autre environnement.
 */
#[CoversNothing]
final class BoiteEmailsDevTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function leLienEstAbsentHorsDeveloppement(): void
    {
        $client = static::createClient();

        $client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-boite-emails-dev]');

        $client->loginUser(UserFactory::new()->unverified()->create());
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-boite-emails-dev]');
    }

    #[Test]
    public function seulLEnvironnementDevRenseigneLAdresse(): void
    {
        $configuration = Yaml::parseFile(\dirname(__DIR__, 3).'/config/packages/twig.yaml');

        self::assertSame('', $configuration['twig']['globals']['boite_emails_dev']);
        self::assertSame('%env(MAILPIT_URL)%', $configuration['when@dev']['twig']['globals']['boite_emails_dev']);
        self::assertArrayNotHasKey('when@prod', $configuration);
    }

    #[Test]
    public function leLienEstAfficheQuandLAdresseEstRenseignee(): void
    {
        self::bootKernel();
        $html = self::getContainer()->get(Environment::class)
            ->render('_boite_emails_dev.html.twig', ['boite_emails_dev' => 'http://localhost:8025']);

        self::assertStringContainsString('href="http://localhost:8025"', $html);
        self::assertStringContainsString('Ouvrir Mailpit', $html);
    }
}
