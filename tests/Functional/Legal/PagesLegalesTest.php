<?php

declare(strict_types=1);

namespace App\Tests\Functional\Legal;

use App\Controller\LegalController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversClass(LegalController::class)]
final class PagesLegalesTest extends WebTestCase
{
    protected function tearDown(): void
    {
        // Retour aux valeurs par défaut de .env (hébergeur vide).
        foreach (['HEBERGEUR_NOM', 'HEBERGEUR_ADRESSE'] as $variable) {
            putenv($variable.'=');
            $_ENV[$variable] = $_SERVER[$variable] = '';
        }
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'mentions légales' => ['/mentions-legales'];
        yield 'données personnelles' => ['/donnees-personnelles'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function laPageRepondEnClairPourUnVisiteurAnonymeEtNommeLEditrice(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful('La page doit être publique.');
        $contenu = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Laetitia Braun', $contenu, 'Le nom de l\'éditrice doit figurer.');
        self::assertStringContainsString('laetitia.pianiste@gmail.com', $contenu, 'L\'email de contact doit figurer.');
    }

    #[Test]
    public function laPageDonneesPersonnellesCiteLAutoriteDeProtectionDesDonnees(): void
    {
        $client = static::createClient();
        $client->request('GET', '/donnees-personnelles');

        self::assertStringContainsString('APD', (string) $client->getResponse()->getContent(), 'L\'autorité de contrôle (APD) doit être citée.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function aucuneSessionNEstDemarree(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertSame([], $client->getCookieJar()->all(), 'Aucun cookie (de session ou autre) ne doit être posé.');
        self::assertCount(0, $client->getResponse()->headers->getCookies(), 'La réponse ne doit définir aucun cookie.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function sansHebergeurUnTexteProvisoireEstAffiche(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertStringContainsString('en cours de sélection', (string) $client->getResponse()->getContent(), 'Hébergeur vide : texte provisoire attendu.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function unHebergeurRenseigneEstAfficheAvecSonAdresse(string $url): void
    {
        putenv('HEBERGEUR_NOM=Hébergeur Testville');
        putenv('HEBERGEUR_ADRESSE=1 rue des Essais, 75000 Paris');
        $_ENV['HEBERGEUR_NOM'] = $_SERVER['HEBERGEUR_NOM'] = 'Hébergeur Testville';
        $_ENV['HEBERGEUR_ADRESSE'] = $_SERVER['HEBERGEUR_ADRESSE'] = '1 rue des Essais, 75000 Paris';

        $client = static::createClient();
        $client->request('GET', $url);

        $contenu = html_entity_decode((string) $client->getResponse()->getContent());
        self::assertStringContainsString('Hébergeur Testville', $contenu, 'Le nom de l\'hébergeur doit s\'afficher.');
        self::assertStringContainsString('1 rue des Essais, 75000 Paris', $contenu, 'L\'adresse de l\'hébergeur doit s\'afficher.');
        self::assertStringNotContainsString('en cours de sélection', $contenu, 'Le texte provisoire ne doit plus apparaître.');
    }

    #[Test]
    public function lePiedDePageDuCatalogueLieLesDeuxPages(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('footer a[href="/mentions-legales"]'), 'Lien vers les mentions légales attendu dans le pied de page.');
        self::assertCount(1, $crawler->filter('footer a[href="/donnees-personnelles"]'), 'Lien vers les données personnelles attendu dans le pied de page.');
    }

    #[Test]
    public function laPageDInscriptionLieLaPageDonneesPersonnelles(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(1, $crawler->filter('main a[href="/donnees-personnelles"], p.form-links a[href="/donnees-personnelles"]')->count(), 'L\'inscription doit renvoyer vers la page données personnelles.');
    }
}
